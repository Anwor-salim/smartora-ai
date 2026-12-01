<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\CatalogItem;
use App\Models\Company;
use App\Models\Conversation;
use App\Models\Order;
use App\Models\SystemNotification;
use App\Services\ChannelMessageService;
use App\Support\CatalogSettings;
use App\Support\OrderSettings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class StorefrontController extends Controller
{
    protected function resolveActiveStore(string $slug): ?Company
    {
        $company = Company::where('slug', trim($slug))->first();
        if (!$company || !$company->isSubscriptionActive()) {
            return null;
        }
        if (!$company->hasModule('catalog') || !$company->hasModule('orders')) {
            return null;
        }

        return $company;
    }

    public function show(string $slug): JsonResponse
    {
        $company = $this->resolveActiveStore($slug);
        if (!$company) {
            return response()->json(['message' => 'المتجر غير متاح أو غير نشط حالياً.'], 404);
        }

        $catalogCfg = CatalogSettings::forCompany($company);
        $orderCfg = OrderSettings::forCompany($company);

        $items = CatalogItem::where('company_id', $company->id)
            ->where('is_available', true)
            ->where(function ($q) {
                $q->whereNull('stock_quantity')->orWhere('stock_quantity', '>', 0);
            })
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get()
            ->map(fn (CatalogItem $item) => [
                'id' => $item->id,
                'name' => $item->name,
                'category' => $item->category,
                'sku' => $item->sku,
                'price' => (float) $item->price,
                'currency' => $item->currency ?: $catalogCfg['default_currency'],
                'description' => $item->description,
                'image_url' => $item->image_url,
                'gallery_urls' => $item->gallery_urls ?? [],
                'stock_quantity' => $item->stock_quantity,
                'variants' => $item->variants ?? ['colors' => [], 'sizes' => []],
                'extra_fields' => $item->extra_fields ?? [],
            ])
            ->values();

        $categories = $items->pluck('category')
            ->filter(fn ($c) => is_string($c) && trim($c) !== '')
            ->unique()
            ->values();

        return response()->json([
            'company' => [
                'id' => $company->id,
                'name' => $company->name,
                'slug' => $company->slug,
                'industry_type' => $company->industry_type,
                'address' => $company->address,
                'working_hours' => $company->working_hours,
                'phone' => $company->support_phone ?: ($company->phone ?: $company->whatsapp_number),
                'whatsapp_number' => $company->whatsapp_number,
                'instagram_username' => $company->instagram_username,
                'default_currency' => $catalogCfg['default_currency'],
                'welcome_message' => $orderCfg['welcome_message'],
            ],
            'categories' => $categories,
            'items' => $items,
        ]);
    }

    public function checkout(Request $request, string $slug, ChannelMessageService $channelMsg): JsonResponse
    {
        $company = $this->resolveActiveStore($slug);
        if (!$company) {
            return response()->json(['message' => 'المتجر غير متاح أو غير نشط حالياً.'], 404);
        }

        $validated = $request->validate([
            'customer_name' => 'required|string|max:120',
            'customer_phone' => 'required|string|max:60',
            'delivery_type' => 'required|in:delivery,pickup',
            'delivery_address' => 'nullable|string|max:1000',
            'payment_method' => 'nullable|string|max:120',
            'notes' => 'nullable|string|max:1000',
            'items' => 'required|array|min:1|max:50',
            'items.*.catalog_item_id' => 'required|integer',
            'items.*.quantity' => 'required|integer|min:1|max:99',
            'items.*.variant_choice' => 'nullable|string|max:120',
        ]);

        $deliveryType = $validated['delivery_type'];
        $addressText = trim((string) ($validated['delivery_address'] ?? ''));
        if ($deliveryType === 'delivery' && $addressText === '') {
            return response()->json([
                'message' => 'يرجى إدخال عنوان التوصيل أو اختيار الاستلام من المتجر.',
            ], 422);
        }
        $finalAddress = $deliveryType === 'pickup' ? 'استلام من المتجر' : $addressText;

        // Merge duplicate item+variant rows cleanly
        $grouped = [];
        foreach ($validated['items'] as $row) {
            $id = (int) $row['catalog_item_id'];
            $qty = max(1, (int) $row['quantity']);
            $variant = trim((string) ($row['variant_choice'] ?? ''));
            $key = $id . '::' . mb_strtolower($variant);
            if (isset($grouped[$key])) {
                $grouped[$key]['quantity'] += $qty;
            } else {
                $grouped[$key] = [
                    'catalog_item_id' => $id,
                    'quantity' => $qty,
                    'variant_choice' => $variant !== '' ? $variant : null,
                ];
            }
        }

        try {
            $order = DB::transaction(function () use ($company, $validated, $grouped, $finalAddress, $deliveryType) {
                $lineItems = [];
                $total = 0.0;
                $totalQty = 0;
                $currency = 'ر.س';

                foreach ($grouped as $reqItem) {
                    $catItem = CatalogItem::where('company_id', $company->id)
                        ->lockForUpdate()
                        ->find($reqItem['catalog_item_id']);

                    if (!$catItem || !$catItem->is_available) {
                        throw new \RuntimeException("المنتج غير متوفر حالياً.");
                    }

                    $reqQty = $reqItem['quantity'];
                    if ($catItem->stock_quantity !== null && $catItem->stock_quantity < $reqQty) {
                        throw new \RuntimeException("الكمية المطلوبة من «{$catItem->name}» غير متوفرة (المتبقي بالمخزون: {$catItem->stock_quantity}).");
                    }

                    $unit = round((float) $catItem->price, 2);
                    $sub = round($unit * $reqQty, 2);
                    $currency = $catItem->currency ?: $currency;

                    $lineItems[] = [
                        'catalog_item_id' => $catItem->id,
                        'name' => $catItem->name,
                        'sku' => $catItem->sku,
                        'category' => $catItem->category,
                        'unit_price' => $unit,
                        'quantity' => $reqQty,
                        'subtotal' => $sub,
                        'variant_choice' => $reqItem['variant_choice'],
                        'currency' => $currency,
                    ];

                    $total += $sub;
                    $totalQty += $reqQty;

                    if ($catItem->stock_quantity !== null) {
                        $newQty = max(0, $catItem->stock_quantity - $reqQty);
                        $catItem->update([
                            'stock_quantity' => $newQty,
                            'is_available' => $newQty > 0 ? $catItem->is_available : false,
                        ]);
                    }
                }

                $itemsSummary = implode(' + ', array_map(
                    fn ($li) => $li['name'] . (!empty($li['variant_choice']) ? " ({$li['variant_choice']})" : '') . " × {$li['quantity']}",
                    $lineItems
                ));

                $phone = trim($validated['customer_phone']);
                $conv = Conversation::where('company_id', $company->id)
                    ->where('customer_phone', $phone)
                    ->latest('id')
                    ->first();

                $order = Order::create([
                    'company_id' => $company->id,
                    'catalog_item_id' => $lineItems[0]['catalog_item_id'] ?? null,
                    'conversation_id' => $conv?->id,
                    'order_code' => Order::generateCode($company->id),
                    'channel' => $conv?->channel ?: 'whatsapp',
                    'source' => 'storefront',
                    'customer_name' => trim($validated['customer_name']),
                    'customer_phone' => $phone,
                    'items_summary' => $itemsSummary,
                    'line_items' => $lineItems,
                    'quantity' => $totalQty,
                    'variant_choice' => $lineItems[0]['variant_choice'] ?? null,
                    'delivery_address' => $finalAddress,
                    'payment_method' => !empty($validated['payment_method']) ? trim($validated['payment_method']) : null,
                    'notes' => !empty($validated['notes']) ? trim($validated['notes']) : null,
                    'custom_fields' => [
                        ['key' => 'delivery_type', 'label' => 'طريقة الاستلام', 'value' => $deliveryType === 'pickup' ? 'استلام من المتجر' : 'توصيل'],
                    ],
                    'estimated_total' => round($total, 2),
                    'status' => 'new',
                ]);

                SystemNotification::create([
                    'company_id' => $company->id,
                    'title' => "طلب من المتجر الإلكتروني ({$order->order_code})",
                    'message' => "طلب جديد من {$order->customer_name}: {$order->items_summary}",
                    'type' => 'info',
                ]);

                return $order;
            });
        } catch (\RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        // Best-effort confirmation notification to WhatsApp if connected and not an IG handle
        try {
            $phone = $order->customer_phone;
            if (!str_starts_with($phone, 'ig:') && !str_starts_with($phone, 'fb:') && $company->isWhatsAppConnected()) {
                $msg = "✅ تم استلام طلبك من متجر {$company->name} بنجاح!\n"
                    . "• رقم الطلب: {$order->order_code}\n"
                    . "• الطلب: {$order->items_summary}\n"
                    . "• الإجمالي: {$order->estimated_total}\n"
                    . "• الاستلام / العنوان: {$order->delivery_address}";
                $channelMsg->sendToCustomer($company, $phone, $msg, 'whatsapp', $order->conversation);
            }
        } catch (\Throwable) {
        }

        return response()->json([
            'message' => 'تم إرسال طلبك بنجاح!',
            'order' => [
                'id' => $order->id,
                'order_code' => $order->order_code,
                'customer_name' => $order->customer_name,
                'customer_phone' => $order->customer_phone,
                'items_summary' => $order->items_summary,
                'line_items' => $order->line_items,
                'estimated_total' => $order->estimated_total,
                'currency' => $order->line_items[0]['currency'] ?? 'ر.س',
                'delivery_address' => $order->delivery_address,
                'payment_method' => $order->payment_method,
                'status' => $order->status,
                'status_label' => $order->statusLabelArabic(),
            ],
        ], 201);
    }
}
