<?php

namespace App\Services;

use App\Models\CatalogItem;
use App\Models\Company;
use App\Models\Complaint;
use App\Models\Conversation;
use App\Models\CustomerFeedback;
use App\Models\InstagramPost;
use App\Models\Lead;
use App\Models\Message;
use App\Models\Order;
use App\Models\SystemNotification;
use App\Support\BookingSettings;
use App\Support\ComplaintSettings;
use App\Support\OrderSettings;
use Carbon\Carbon;
use DateTimeZone;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

class AiChatService
{
    /**
     * Process an incoming message for a company from a customer on WhatsApp, Instagram, or Messenger.
     */
    public function handleCustomerMessage(
        Company $company,
        string $customerPhone,
        string $incomingMessage,
        string $channel = 'whatsapp',
        ?string $customerName = null,
        ?array $mediaAttachment = null,
        ?array $channelContext = null
    ): array {
        // 1. Check Subscription Status
        if (!$company->isSubscriptionActive()) {
            return [
                'status' => 'suspended',
                'reply' => 'عذراً، خدمة الرد الآلي متوقفة حالياً لدى هذه المنشأة. يرجى التواصل مع الإدارة مباشرة.',
                'company' => $company->name,
            ];
        }

        // 2. Find or Create Conversation
        $isNewCustomer = false;
        $defaultCustomerName = $customerName ?: match ($channel) {
            'instagram' => 'عميل انستقرام',
            'tiktok' => 'عميل تيك توك',
            'facebook' => 'عميل فيسبوك',
            'messenger' => 'عميل ماسنجر',
            default => 'عميل واتساب (' . substr($customerPhone, -4) . ')',
        };

        $conversation = Conversation::firstOrCreate(
            [
                'company_id' => $company->id,
                'customer_phone' => $customerPhone,
            ],
            [
                'channel' => $channel,
                'customer_name' => $defaultCustomerName,
                'status' => 'active',
                'conversation_state' => 'browsing',
            ]
        );

        $convUpdates = [];
        if (empty($conversation->channel)) {
            $convUpdates['channel'] = $channel;
        }
        if (empty($conversation->conversation_state)) {
            $convUpdates['conversation_state'] = 'browsing';
        }
        if ($customerName && (in_array($conversation->customer_name, ['عميل انستقرام', 'عميل ماسنجر'], true) || empty($conversation->customer_name))) {
            $convUpdates['customer_name'] = $customerName;
        }
        if (!empty($convUpdates)) {
            $conversation->update($convUpdates);
        }

        if ($conversation->wasRecentlyCreated) {
            $isNewCustomer = true;
            $channelLabel = match ($channel) {
                'instagram' => 'انستقرام',
                'tiktok' => 'تيك توك',
                'facebook' => 'فيسبوك',
                'messenger' => 'ماسنجر فيسبوك',
                default => 'واتساب',
            };
            SystemNotification::create([
                'company_id' => $company->id,
                'title' => "عميل جديد يتواصل عبر {$channelLabel}",
                'message' => "تواصل عميل جديد ({$defaultCustomerName} - {$customerPhone}) مع شركة ({$company->name}) عبر {$channelLabel}",
                'type' => 'new_customer',
                'data' => [
                    'channel' => $channel,
                    'phone' => $customerPhone,
                    'company_id' => $company->id,
                    'first_message' => $incomingMessage,
                ],
            ]);
        }

        $freshSettings = Company::whereKey($company->id)->value('settings');
        if (is_string($freshSettings)) {
            $freshSettings = json_decode($freshSettings, true) ?: [];
        }
        $knowledgeCutoffMsgId = max(
            (int) ($company->settings['knowledge_cutoff_message_id'] ?? 0),
            (int) (is_array($freshSettings) ? ($freshSettings['knowledge_cutoff_message_id'] ?? 0) : 0)
        );

        // Determine if this is a fresh session before persisting the new incoming message
        $hasPriorBotReply = $conversation->messages()
            ->where('sender', 'bot')
            ->when($knowledgeCutoffMsgId > 0, fn($q) => $q->where('id', '>', $knowledgeCutoffMsgId))
            ->exists();
        $isSessionStart = $isNewCustomer
            || !$hasPriorBotReply
            || !$conversation->last_interaction_at
            || $conversation->last_interaction_at->lt(Carbon::now()->subHours(6));

        // Save incoming customer message
        $incomingMsgRecord = Message::create([
            'conversation_id' => $conversation->id,
            'sender' => 'customer',
            'message' => $incomingMessage,
        ]);

        if (is_array($channelContext) && !empty($channelContext)) {
            $ctx = is_array($conversation->context_data) ? $conversation->context_data : [];
            if (!empty($channelContext['catalog_item_id'])) {
                $ctx['active_catalog_item_id'] = (int) $channelContext['catalog_item_id'];
            }
            if (!empty($channelContext['instagram_post_id'])) {
                $ctx['active_instagram_post_id'] = (int) $channelContext['instagram_post_id'];
            }
            if (!empty($channelContext['instagram_media_id'])) {
                $ctx['active_instagram_media_id'] = (string) $channelContext['instagram_media_id'];
            }
            $conversation->update(['context_data' => $ctx]);
        }

        // 3. Respect manual / handoff AI pause
        if ($conversation->isAiPaused()) {
            $conversation->update([
                'last_message' => $incomingMessage,
                'last_interaction_at' => Carbon::now(),
            ]);

            return [
                'status' => 'paused',
                'reply' => null,
                'is_new_customer' => $isNewCustomer,
                'conversation_id' => $conversation->id,
                'conversation_state' => $conversation->conversation_state ?: 'browsing',
            ];
        }

        // 4. Detect explicit request to speak with a human agent
        if ($this->detectHumanHandoffRequest($incomingMessage)) {
            $channelLabel = match ($channel) {
                'instagram' => 'انستقرام',
                'tiktok' => 'تيك توك',
                'facebook' => 'فيسبوك',
                'messenger' => 'ماسنجر فيسبوك',
                default => 'واتساب',
            };
            $displayCustomer = $conversation->customer_name ?: $customerPhone;

            SystemNotification::create([
                'company_id' => $company->id,
                'title' => 'طلب تحويل لموظف بشري',
                'message' => "طلب العميل ({$displayCustomer} - {$customerPhone}) التحدث مع موظف بشري عبر {$channelLabel}. الرسالة: \"{$incomingMessage}\"",
                'type' => 'human_handoff',
                'data' => [
                    'channel' => $channel,
                    'phone' => $customerPhone,
                    'company_id' => $company->id,
                    'conversation_id' => $conversation->id,
                    'reason' => $incomingMessage,
                ],
            ]);

            $contextData = is_array($conversation->context_data) ? $conversation->context_data : [];
            $contextData['last_intent'] = 'human_handoff';
            $contextData['handoff_reason'] = $incomingMessage;
            $contextData['handoff_at'] = Carbon::now()->toIso8601String();
            $contextData['turns_count'] = ((int) ($contextData['turns_count'] ?? 0)) + 1;
            $contextData['last_engine'] = 'handoff_router';

            $handoffUpdate = [
                'conversation_state' => 'human_handoff',
                'context_data' => $contextData,
                'last_message' => $incomingMessage,
                'last_interaction_at' => Carbon::now(),
            ];

            if (!empty($company->settings['auto_pause_on_handoff'])) {
                $handoffUpdate['ai_paused'] = true;
                $handoffUpdate['ai_paused_at'] = Carbon::now();
            }

            $conversation->update($handoffUpdate);

            $supportContact = $company->support_phone ?: ($company->phone ?: $company->whatsapp_number);
            $handoffReply = "بكل سرور! تم إرسال طلبك وتنبيه فريق الدعم في {$company->name} للتواصل معك في أقرب وقت.";
            if ($supportContact) {
                $handoffReply .= "\n📞 وللتواصل المباشر الفوري: {$supportContact}";
            }

            Message::create([
                'conversation_id' => $conversation->id,
                'sender' => 'bot',
                'message' => $handoffReply,
                'metadata' => [
                    'engine' => 'handoff_router',
                    'intent' => 'human_handoff',
                    'has_knowledge_base' => $company->documents()->count() > 0,
                ],
            ]);

            return [
                'status' => 'success',
                'reply' => $handoffReply,
                'is_new_customer' => $isNewCustomer,
                'conversation_id' => $conversation->id,
                'conversation_state' => 'human_handoff',
                'engine' => 'handoff_router',
            ];
        }

        // 4a. Customer Feedback Rating Capture (when feedback module is enabled)
        if ($company->hasModule('feedback')) {
            $feedbackResult = $this->handleFeedbackFlowIfActive($company, $conversation, $incomingMessage);
            if ($feedbackResult !== null) {
                return $this->persistModuleFlowReply($company, $conversation, $incomingMessage, $feedbackResult, $channel, 'feedback_engine', $isNewCustomer);
            }
        }

        // 4b-dental. Dental Patient Treatment Plan & Next Session Lookup
        if ($company->hasModule('dental_records') || $company->industry_type === 'dental') {
            $dentalResult = $this->handleDentalSessionInquiryIfActive($company, $conversation, $incomingMessage);
            if ($dentalResult !== null) {
                return $this->persistModuleFlowReply($company, $conversation, $incomingMessage, $dentalResult, $channel, 'dental_records_engine', $isNewCustomer);
            }
        }

        // 4b-stadium. Dedicated Stadium Hourly / Consecutive 2h / Recurring Monthly Bot Engine
        if ($company->hasModule('stadium_booking') || $company->industry_type === 'stadium') {
            $stadiumResult = $this->handleStadiumBookingFlowIfActive($company, $conversation, $incomingMessage, $channel);
            if ($stadiumResult !== null) {
                return $this->persistModuleFlowReply($company, $conversation, $incomingMessage, $stadiumResult, $channel, 'stadium_booking_engine', $isNewCustomer);
            }
        }

        // 4b. Dynamic Google Sheets-Driven Booking Coordinator (when appointments module + booking_enabled)
        if ($this->isBookingEnabled($company)) {
            $bookingResult = $this->handleBookingFlowIfActive($company, $conversation, $incomingMessage, $channel, $mediaAttachment);
            if ($bookingResult !== null) {
                return $this->persistModuleFlowReply($company, $conversation, $incomingMessage, $bookingResult, $channel, 'booking_engine', $isNewCustomer);
            }
        }

        // 4b-store. Instagram/Store Product Inquiry, Linked Post/Story Context & Screenshot Search
        if ($company->hasModule('catalog')) {
            $productResult = $this->handleInstagramProductInquiryIfActive(
                $company,
                $conversation,
                $incomingMessage,
                $channel,
                $mediaAttachment,
                $channelContext
            );
            if ($productResult !== null) {
                return $this->persistModuleFlowReply($company, $conversation, $incomingMessage, $productResult, $channel, 'catalog_commerce_engine', $isNewCustomer);
            }
        }

        $isPublicBufferComment = ($channelContext['source'] ?? '') === 'buffer_comment';

        // 4c. Orders Coordinator (when orders module is enabled for company; skipped on public social comments to protect PII)
        if (!$isPublicBufferComment && $company->hasModule('orders')) {
            $orderResult = $this->handleOrderFlowIfActive($company, $conversation, $incomingMessage, $channel, $channelContext);
            if ($orderResult !== null) {
                return $this->persistModuleFlowReply($company, $conversation, $incomingMessage, $orderResult, $channel, 'orders_engine', $isNewCustomer);
            }
        }

        // 4d. Complaints & Support Tickets Coordinator (when complaints module is enabled)
        if (!$isPublicBufferComment && $company->hasModule('complaints')) {
            $complaintResult = $this->handleComplaintFlowIfActive($company, $conversation, $incomingMessage, $channel);
            if ($complaintResult !== null) {
                return $this->persistModuleFlowReply($company, $conversation, $incomingMessage, $complaintResult, $channel, 'complaints_engine', $isNewCustomer);
            }
        }

        // 4e. Leads / Sales Quotes Coordinator (when leads module is enabled)
        if (!$isPublicBufferComment && $company->hasModule('leads')) {
            $leadResult = $this->handleLeadFlowIfActive($company, $conversation, $incomingMessage, $channel);
            if ($leadResult !== null) {
                return $this->persistModuleFlowReply($company, $conversation, $incomingMessage, $leadResult, $channel, 'leads_engine', $isNewCustomer);
            }
        }

        // 5. Load Recent Conversation Memory
        $memoryLimit = max(4, min(20, (int) ($company->settings['memory_messages_limit'] ?? 12)));
        $history = $conversation->getRecentHistory(
            $memoryLimit,
            24,
            $incomingMsgRecord->id,
            $knowledgeCutoffMsgId > 0 ? $knowledgeCutoffMsgId : null
        );

        // 6. Assemble Dynamic Knowledge Context
        $knowledgeContext = $this->buildKnowledgeContext($company, $incomingMessage, $conversation, $history);

        if ($isPublicBufferComment) {
            $baseAppUrl = rtrim((string) config('app.url', 'https://smartora.orderssoft.com'), '/');
            $storeUrl = !empty($company->slug) ? "{$baseAppUrl}/store/{$company->slug}" : null;
            $cleanWa = preg_replace('/\D+/', '', (string) ($company->whatsapp_number ?? ''));
            $waUrl = strlen($cleanWa) >= 8 ? "https://wa.me/{$cleanWa}" : null;
            $postSnippet = trim((string) ($channelContext['buffer_post_text'] ?? ''));

            $knowledgeContext .= "\n\n[تعليمات القناة — تعليق عام عبر Buffer]\n"
                . "- هذا تعليق عام على منصة التواصل الاجتماعي يراه الجميع.\n"
                . "- اجعل ردك ودوداً ومختصراً وواضحاً (2 إلى 4 أسطر فقط) وبدون رموز تنسيق **.\n"
                . "- أجب بدقة من قاعدة المعرفة وكتالوج المنتجات (بما في ذلك الأسعار والتفاصيل).\n"
                . "- لا تطلب أبداً رقم الجوال أو العنوان الشخصي في التعليق العام حفاظاً على خصوصية العميل.\n"
                . ($postSnippet !== '' ? "- نص المنشور الذي علّق عليه العميل: \"{$postSnippet}\"\n" : '')
                . ($storeUrl ? "- إن رغب العميل بالطلب أو الاستفسار أكثر، ادعه للطلب المباشر عبر رابط المتجر: {$storeUrl}\n" : '')
                . ($waUrl ? "- أو التواصل عبر واتساب المتجر: {$waUrl}\n" : '');
        }

        // 7. Generate Context-Aware AI Response
        $generated = $this->generateResponse(
            $company,
            $incomingMessage,
            $knowledgeContext,
            $conversation,
            $history,
            $isSessionStart
        );

        $reply = $this->formatForChannel($generated['reply'], $channel);
        $engine = $generated['engine'];
        $meta = $generated['meta'] ?? [];
        $sideOrderQuickReplies = null;

        // If the customer asked a side question while an order/cart draft is active, smoothly remind them to continue!
        $liveCtxAfterAi = is_array($conversation->fresh()?->context_data) ? $conversation->fresh()->context_data : [];
        if (!empty($liveCtxAfterAi['order_draft']) && is_array($liveCtxAfterAi['order_draft']) && !$isPublicBufferComment) {
            $activeDraft = $liveCtxAfterAi['order_draft'];
            $hasCartItems = !empty($activeDraft['cart']) || !empty($activeDraft['values']['items']);
            if ($hasCartItems) {
                if (!empty($activeDraft['awaiting_confirmation'])) {
                    $reply .= "\n\n──────────\n🧾 طلبك جاهز للتأكيد متى ما كنت مستعداً — اضغط «تأكيد الطلب ✅» أو أخبرني بأي تعديل تحبه.";
                    $sideOrderQuickReplies = $channel === 'instagram' ? [
                        ['title' => 'تأكيد الطلب ✅', 'payload' => 'CONFIRM_ORDER'],
                        ['title' => 'إضافة منتج آخر ➕', 'payload' => 'ADD_ANOTHER_ITEM'],
                        ['title' => 'إلغاء الطلب ❌', 'payload' => 'CLEAR_CART'],
                    ] : null;
                } elseif (!empty($activeDraft['adding_more']) || ($activeDraft['cart_stage'] ?? '') === 'browsing_cart') {
                    $reply .= "\n\n──────────\n🛒 سلتك محفوظة — أرسل اسم أو رقم منتج لإضافته، أو اضغط «إتمام الطلب ✅».";
                    $sideOrderQuickReplies = $channel === 'instagram' ? [
                        ['title' => 'إتمام الطلب ✅', 'payload' => 'CHECKOUT_CART'],
                        ['title' => 'إضافة منتج آخر ➕', 'payload' => 'ADD_ANOTHER_ITEM'],
                        ['title' => 'عرض السلة 🛒', 'payload' => 'VIEW_CART'],
                    ] : null;
                } elseif (!empty($activeDraft['last_asked'])) {
                    $oCfg = OrderSettings::forCompany($company);
                    $askedField = collect($oCfg['fields'])->firstWhere('key', $activeDraft['last_asked']);
                    if ($askedField) {
                        $shortAsk = $this->friendlyShortFieldReminder((string) $activeDraft['last_asked'], (string) $askedField['label']);
                        $reply .= "\n\n──────────\n🛒 سلتك محفوظة — {$shortAsk}";
                        $sideOrderQuickReplies = $this->quickRepliesForOrderField((string) $activeDraft['last_asked'], $channel);
                    }
                }
            }
        } elseif ($channel === 'instagram' && $company->hasModule('catalog') && !$isPublicBufferComment) {
            $sideOrderQuickReplies = [
                ['title' => 'عرض الكتالوج 📋', 'payload' => 'BROWSE_CATALOG'],
            ];
        }

        // 8. Persist Updated Conversation Context, State & Rolling Summary
        $updatedState = $this->updateConversationContext(
            $conversation,
            $company,
            $incomingMessage,
            $reply,
            $engine,
            $meta
        );

        if ($company->hasModule('appointments')) {
            /** @var AppointmentBookingService $ctxBookingSvc */
            $ctxBookingSvc = app(AppointmentBookingService::class);
            if ($ctxBookingSvc->isDoctorScheduleEnabled($company)) {
                $isPureNum = (bool) preg_match('/^(?:رقم\s*)?[0-9٠-٩]{1,2}$/u', trim($incomingMessage));
                if (!$isPureNum) {
                    $mentionedDoc = $ctxBookingSvc->matchDoctorFromMessage($company, $incomingMessage);
                    if ($mentionedDoc) {
                        $freshCtx = is_array($conversation->context_data) ? $conversation->context_data : [];
                        $freshCtx['last_mentioned_doctor'] = $mentionedDoc['name'];
                        $conversation->update(['context_data' => $freshCtx]);
                    }
                }
            }
        }

        // Save outgoing bot reply
        Message::create([
            'conversation_id' => $conversation->id,
            'sender' => 'bot',
            'message' => $reply,
            'metadata' => [
                'engine' => $engine,
                'intent' => $meta['intent'] ?? ($conversation->context_data['last_intent'] ?? null),
                'has_knowledge_base' => $company->documents()->count() > 0,
            ],
        ]);

        // Update conversation last interaction
        $conversation->update([
            'last_message' => $incomingMessage,
            'last_interaction_at' => Carbon::now(),
        ]);

        return [
            'status' => 'success',
            'reply' => $reply,
            'is_new_customer' => $isNewCustomer,
            'conversation_id' => $conversation->id,
            'conversation_state' => $updatedState,
            'engine' => $engine,
            'instagram_quick_replies' => $sideOrderQuickReplies,
        ];
    }

    protected function persistModuleFlowReply(
        Company $company,
        Conversation $conversation,
        string $incomingMessage,
        array $flowResult,
        string $channel,
        string $engine,
        bool $isNewCustomer
    ): array {
        $formattedReply = $this->formatForChannel($flowResult['reply'], $channel);

        Message::create([
            'conversation_id' => $conversation->id,
            'sender' => 'bot',
            'message' => $formattedReply,
            'metadata' => [
                'engine' => $engine,
                'intent' => $flowResult['intent'] ?? $engine,
                'has_knowledge_base' => $company->documents()->count() > 0,
            ],
        ]);

        $conversation->update([
            'last_message' => $incomingMessage,
            'last_interaction_at' => Carbon::now(),
        ]);

        return [
            'status' => 'success',
            'reply' => $formattedReply,
            'is_new_customer' => $isNewCustomer,
            'conversation_id' => $conversation->id,
            'conversation_state' => $flowResult['conversation_state'] ?? ($conversation->conversation_state ?: 'browsing'),
            'engine' => $engine,
            'instagram_product_card_item_id' => $flowResult['instagram_product_card_item_id'] ?? null,
            'instagram_carousel_item_ids' => $flowResult['instagram_carousel_item_ids'] ?? null,
            'instagram_quick_replies' => $flowResult['instagram_quick_replies'] ?? null,
        ];
    }

    protected function isBookingEnabled(Company $company): bool
    {
        if ($company->industry_type === 'stadium') {
            return false;
        }

        return $company->hasModule('appointments')
            && (bool) ($company->settings['booking_enabled'] ?? false);
    }

    /**
     * Coordinate dynamic Google Sheets-driven booking, duplicate checks, capacity rollover, and cancellation.
     *
     * @return array{reply: string, conversation_state: string, intent: string}|null
     */
    protected function handleBookingFlowIfActive(
        Company $company,
        Conversation $conversation,
        string $incomingMessage,
        string $channel,
        ?array $mediaAttachment = null
    ): ?array {
        $contextData = is_array($conversation->context_data) ? $conversation->context_data : [];
        $hasActiveDraft = !empty($contextData['booking_draft']) && is_array($contextData['booking_draft']);

        // Auto-expire abandoned booking drafts after 45 minutes so returning customers are never trapped
        if ($hasActiveDraft) {
            $draftUpdatedAtRaw = $contextData['booking_draft']['updated_at'] ?? null;
            try {
                $draftTimestamp = $draftUpdatedAtRaw
                    ? Carbon::parse((string) $draftUpdatedAtRaw)
                    : $conversation->last_interaction_at;
            } catch (\Throwable) {
                $draftTimestamp = $conversation->last_interaction_at;
            }

            if (!$draftTimestamp || $draftTimestamp->lt(Carbon::now()->subMinutes(45))) {
                unset($contextData['booking_draft']);
                $conversation->update([
                    'conversation_state' => 'browsing',
                    'context_data' => $contextData,
                ]);
                $hasActiveDraft = false;
            }
        }

        if (!$hasActiveDraft && (
            $this->expireModuleDraftIfStale($conversation, $contextData, 'complaint_draft')
            || $this->expireModuleDraftIfStale($conversation, $contextData, 'order_draft')
            || $this->expireModuleDraftIfStale($conversation, $contextData, 'lead_draft')
        )) {
            return null;
        }

        $normMsg = $this->normalizeArabic($incomingMessage);
        $rawTrim = trim($incomingMessage);
        $hasActiveModify = !empty($contextData['booking_modify']);
        $hasPendingPrevious = !empty($contextData['pending_previous_data']);

        $isCancelExisting = (bool) preg_match('/(الغاء الحجز|الغي الحجز|الغاء الموعد|الغي الموعد|cancel booking|cancel appointment)/ui', $normMsg . ' ' . $rawTrim);
        $isExplicitComplaint = $company->hasModule('complaints')
            && (bool) preg_match('/(عندي شكوي|ابغي اشتكي|ابغا اشتكي|تقديم شكوي|شكوي|بشتكي|اشتكي|complaint)/ui', $normMsg);
        $isPreviousDataIntent = !$isExplicitComplaint
            && (bool) preg_match('/(سبق\s*(?:و)?(?:ارفقت|ارسلت|اعطيت|سجلت|قدمت|ذكرت|كتبت)|نفس\s*البيانات|البيانات\s*السابق|بياناتي\s*السابق|بياناتي\s*القديم|نفس\s*بياناتي|استخدم\s*نفس|البيانات\s*(?:اللي|التي)\s*(?:قبل|سبق)|previous\s*data|same\s*(?:details|info|data))/ui', $normMsg);
        $isModifyBookingIntent = !$isExplicitComplaint && !$isCancelExisting
            && (bool) preg_match('/(تعديل|عدل|اغير|تغيير|غير|تبديل|بدل|استبدل|تاجيل|اجل|تقديم|لا ابغا|لا ابغي|ابغا الوقت|ابغي الوقت|modify|change|reschedule|edit|update)/ui', $normMsg . ' ' . $rawTrim);
        $isBookingTrigger = !$isExplicitComplaint
            && (bool) preg_match('/(احجز|حجز|موعد|ابغي احجز|ابغا احجز|ابي احجز|اريد احجز|كيف احجز|اسجل|سجلني|تسجيل|\bbook\b|\bappointment\b|\breserve\b)/ui', $normMsg . ' ' . $rawTrim);
        $isAskingAvailableDays = !$isExplicitComplaint && (bool) (
            preg_match('/(?:ما\s*هي|ماهي|وش|ايش|ما|اذكر|اعرض|عرض|كم|متي|متى|هل)\s*(?:هي\s*)?(?:الايام|ايام|اوقات|الاوقات|المواعيد|التواريخ)\s*(?:المتاح|المتوفر|العمل|للحجز|الحجز|عندكم|الممكن)/ui', $normMsg)
            || preg_match('/(?:الايام|ايام\s+العمل)\s*(?:المتاح|المتوفر|للحجز)/ui', $normMsg)
            || preg_match('/\b(available\s+days|working\s+days|open\s+days|which\s+days)\b/i', $rawTrim)
        );

        /** @var AppointmentBookingService $bookingService */
        $bookingService = app(AppointmentBookingService::class);
        $tz = $bookingService->getCompanyTimezone($company);
        $existing = $bookingService->findActiveAppointment($company, $conversation->customer_phone);

        $isQuestionMsg = (bool) preg_match('/^(?:كم|وين|اين|هل|ما\s*هي|ماهي|ايش|وش)\b|[?؟]$/u', $normMsg);
        $hasFieldEditSignal = $existing !== null && !$isExplicitComplaint && !$isCancelExisting && !$isQuestionMsg && (bool) preg_match(
            '/(?:^|\s)(?:الاسم|اسمي|العمر|عمري|سني|التاريخ|اليوم|الوقت|للمغرب|للعصر|للعشاء|للظهر|للصباح|للمساء|المغرب|العصر|العشاء|الظهر)(?:\s*[:\-]?\s*|\s+|$)/ui',
            $normMsg . ' ' . $rawTrim
        );

        $lastBotMessage = null;
        $botOfferedModify = false;
        $isBookingFollowUp = false;
        if (!$hasActiveDraft && !$hasActiveModify && !$hasPendingPrevious && !$isCancelExisting) {
            $lastBotMessage = $conversation->messages()
                ->where('sender', 'bot')
                ->latest('id')
                ->first();

            $botOfferedBooking = false;
            if (
                $lastBotMessage
                && ($lastBotMessage->metadata['engine'] ?? null) !== 'booking_engine'
                && (!$lastBotMessage->created_at || $lastBotMessage->created_at->gte(Carbon::now()->subHours(6)))
            ) {
                $normBotMsg = $this->normalizeArabic((string) $lastBotMessage->message);
                $botOfferedModify = (bool) preg_match(
                    '/(هل\s+(?:ترغب|تود|تحب|تريد).{0,60}(?:تعديل|تغيير)|تعديل\s*(?:موعدك|الحجز|الموعد)|ليصبح\s*(?:في|يوم)|بدلا\s*من)/ui',
                    $normBotMsg
                );
                $botOfferedBooking = (bool) preg_match(
                    '/(هل\s+(?:ترغب|تود|تحب|تريد).{0,60}(?:حجز|موعد)|(?:ترغب|تود|تحب)\s+في\s+حجز|لحجز\s*(?:الموعد|موعد)|لترتيب\s*(?:الموعد|موعد)|لاتمام\s*(?:الحجز|حجزك)|تزويدي\s*بالاسم|book\s+an?\s+appointment|would\s+you\s+like\s+to\s+book)/ui',
                    $normBotMsg
                );
            }

            if ($botOfferedBooking || $botOfferedModify) {
                $eastern = ['٠', '١', '٢', '٣', '٤', '٥', '٦', '٧', '٨', '٩'];
                $western = ['0', '1', '2', '3', '4', '5', '6', '7', '8', '9'];
                $cleanTrim = str_replace($eastern, $western, $rawTrim);

                $isQuestionOrInquiry = (bool) preg_match(
                    '/(كم\s*(?:السعر|الكشف|سعر)|وين|اين|موقع|عنوان|دكتور|طبيب|دوام|ساعات|هل\s+يوجد|ما\s*هي|ماهي|ايش|وش|\?|؟)/u',
                    $normMsg . ' ' . $rawTrim
                );
                $isAffirmativeReply = (bool) preg_match(
                    '/^(نعم|ايوه|ايوا|ايه|اي|اجل|اكيد|طبعا|بالتاكيد|تمام|موافق|طيب|حاضر|ممتاز|ابغي|ابغا|ابي|اريد|ممكن|ياريت|يا ليت|اوكي|اوك|yes|yeah|yep|sure|ok|okay)(?:\s+(?:اريد|ابغي|ابغا|ابي|احجز|حجز|موعد|لو سمحت|من فضلك|شكرا|ان شاء الله|please))*$/ui',
                    $normMsg
                );
                $startsWithAffirmative = (bool) preg_match(
                    '/^(نعم|ايوه|ايوا|ايه|اي|اكيد|تمام|موافق|طيب|yes|ok)\b/ui',
                    $normMsg
                );
                $hasTimeSignal = (bool) (
                    preg_match('/(?:الساع[ةه]\s*)?\d{1,2}(?::\d{2})?\s*(?:صباحاً|صباحا|مساءً|مساء|عصراً|عصرا|ظهراً|ظهرا|ليلاً|ليلا|ص|م|am|pm)/ui', $cleanTrim)
                    || preg_match('/الساع[ةه]\s*\d{1,2}(?::\d{2})?/u', $cleanTrim)
                    || preg_match('/(?:^|[\s،,:;\-])(صباحاً|صباحا|الصباح|مساءً|مساء|المساء|عصراً|عصرا|العصر|ظهراً|ظهرا|الظهر|المغرب|العشاء|ليلاً|ليلا)(?=$|[\s،,:;\.\!\?؟])/u', $cleanTrim)
                );
                $hasBookingDataSignals = !$isQuestionOrInquiry && (
                    preg_match('/(?:^|\s)(?:اسمي|الاسم)\s*[:\-]?\s*[^\s]/u', $cleanTrim)
                    || $bookingService->parseArabicDate($rawTrim, $tz) !== null
                    || $hasTimeSignal
                );

                $isBookingFollowUp = !$isQuestionOrInquiry && ($isAffirmativeReply || $startsWithAffirmative || $hasBookingDataSignals);
            }
        }

        if (!$hasActiveDraft && !$hasActiveModify && !$hasPendingPrevious && !$isCancelExisting && !$isBookingTrigger && !$isBookingFollowUp && !$isModifyBookingIntent && !$isPreviousDataIntent && !$hasFieldEditSignal && !$isAskingAvailableDays) {
            return null;
        }

        if ($isAskingAvailableDays) {
            $directDoctorBooking = $bookingService->isDoctorScheduleEnabled($company)
                && $isBookingTrigger
                && $bookingService->matchDoctorFromMessage($company, $incomingMessage) !== null;

            if (!$directDoctorBooking) {
                return $this->buildAvailableDaysReply(
                    $company,
                    $conversation,
                    $contextData,
                    $bookingService,
                    $hasActiveDraft,
                    $incomingMessage
                );
            }
        }

        // Allow abandoning an in-progress booking draft
        $hasSuggestedDate = !empty($contextData['booking_draft']['suggested_date']);
        if ($hasActiveDraft && !$isCancelExisting && $this->isBookingAbandonmentMessage($normMsg, $hasSuggestedDate)) {
            unset($contextData['booking_draft']);
            $contextData['last_intent'] = 'booking_draft_cancelled';
            $conversation->update([
                'conversation_state' => 'browsing',
                'context_data' => $contextData,
            ]);

            return [
                'reply' => 'تم إلغاء خطوة الحجز. كيف يمكنني مساعدتك الآن؟',
                'conversation_state' => 'browsing',
                'intent' => 'booking_draft_cancelled',
            ];
        }

        // Step-by-step booking modification: ask for booking code first, verify active & non-expired, show details, then ask what to edit
        $hasAwaitingModifyCode = !empty($contextData['booking_modify_awaiting_code']);
        $hasExplicitBookingCode = (bool) preg_match('/\b((?:BK-)?\d{1,4}-\d{4}-\d{2}(?:-[A-Z0-9]+)?|BK-[A-Z0-9-]+)\b/i', $rawTrim, $codeMatches);

        if ($hasAwaitingModifyCode) {
            if (preg_match('/^(لا|تراجع|الغاء|إلغاء|خلاص|cancel|no)$/ui', $normMsg)) {
                unset($contextData['booking_modify_awaiting_code']);
                $conversation->update(['conversation_state' => 'browsing', 'context_data' => $contextData]);
                return [
                    'reply' => 'حسناً، تم إلغاء طلب التعديل.',
                    'conversation_state' => 'browsing',
                    'intent' => 'booking_modify_cancelled',
                ];
            }

            // If the user changed topic or replied with a non-code message (e.g. "نعم", "حجز", "أوقات الدوام"), exit awaiting-code mode
            if (!$hasExplicitBookingCode && !preg_match('/\d/', $rawTrim)) {
                unset($contextData['booking_modify_awaiting_code']);
                $conversation->update(['context_data' => $contextData]);
            } else {
                $lookupCode = $hasExplicitBookingCode ? strtoupper($codeMatches[1]) : strtoupper(trim($rawTrim));
                if ($lookupCode !== '' && !str_starts_with($lookupCode, 'BK-') && preg_match('/^\d{1,4}-\d{4}-\d{2}/', $lookupCode)) {
                    $lookupCode = 'BK-' . $lookupCode;
                }
                $todayStr = Carbon::now($tz)->toDateString();
                $foundAppt = \App\Models\Appointment::where('company_id', $company->id)
                    ->where(function ($q) use ($lookupCode) {
                        $q->where('booking_code', $lookupCode)
                            ->orWhere('booking_code', 'BK-' . ltrim($lookupCode, 'BK-'));
                    })
                    ->whereIn('status', \App\Models\Appointment::ACTIVE_STATUSES)
                    ->whereDate('appointment_date', '>=', $todayStr)
                    ->first();

                if (!$foundAppt) {
                    return [
                        'reply' => 'لم يتم العثور على حجز نشط بهذا الرقم، أو أن موعد الحجز قد انتهى بالفعل. يرجى التأكد من رقم الحجز وإرساله مرة أخرى (أو أرسل «إلغاء» للتراجع).',
                        'conversation_state' => 'booking',
                        'intent' => 'booking_modify_code_not_found',
                    ];
                }

                unset($contextData['booking_modify_awaiting_code']);
                $contextData['booking_modify'] = ['appointment_id' => $foundAppt->id];
                $conversation->update(['conversation_state' => 'booking', 'context_data' => $contextData]);

                return [
                    'reply' => "📋 **بيانات موعدك الحالي:**\n"
                        . implode("\n", $this->formatAppointmentDetailsLines($foundAppt, $bookingService))
                        . "\n\nما الذي ترغب بتعديله بالضبط؟ (مثل: التاريخ، الفترة/الوقت، الطبيب، أو الاسم)",
                    'conversation_state' => 'booking',
                    'intent' => 'booking_modify_ask_field',
                ];
            }
        }

        if (!$hasActiveDraft && !$hasActiveModify && $isModifyBookingIntent && !$hasExplicitBookingCode) {
            $contextData['booking_modify_awaiting_code'] = true;
            $conversation->update(['conversation_state' => 'booking', 'context_data' => $contextData]);
            return [
                'reply' => 'بالتأكيد! يرجى تزويدي برقم الحجز الخاص بك (مثال: `BK-11-1202-03`) للتحقق من موعدك أولاً.',
                'conversation_state' => 'booking',
                'intent' => 'booking_modify_ask_code',
            ];
        }

        if ($hasActiveModify && !empty($contextData['booking_modify']['appointment_id'])) {
            $todayStr = Carbon::now($tz)->toDateString();
            $verifiedAppt = \App\Models\Appointment::where('company_id', $company->id)
                ->where('id', (int) $contextData['booking_modify']['appointment_id'])
                ->whereIn('status', \App\Models\Appointment::ACTIVE_STATUSES)
                ->whereDate('appointment_date', '>=', $todayStr)
                ->first();
            if ($verifiedAppt) {
                $existing = $verifiedAppt;
            }
        }

        // Duplicate protection, self-service cancellation, & partial/full modification for active appointments
        if ($existing) {
            $doctorScheduleOn = $bookingService->isDoctorScheduleEnabled($company);

            if ($isCancelExisting) {
                $bookingService->cancelAppointment($existing, 'customer');
                unset($contextData['booking_draft'], $contextData['booking_modify'], $contextData['pending_previous_data']);
                $contextData['last_intent'] = 'appointment_cancelled';
                $conversation->update([
                    'conversation_state' => 'browsing',
                    'context_data' => $contextData,
                ]);

                $dateStr = $existing->appointment_date?->toDateString() ?? '';
                return [
                    'reply' => "✅ تم إلغاء حجزك رقم **{$existing->booking_code}** بتاريخ **{$dateStr}** وإتاحة المقعد. يمكنك إرسال (حجز) لطلب موعد جديد في أي وقت.",
                    'conversation_state' => 'browsing',
                    'intent' => 'appointment_cancelled',
                ];
            }

            if (!$hasActiveDraft && ($hasActiveModify || $isModifyBookingIntent || (!$doctorScheduleOn && $hasFieldEditSignal) || ($botOfferedModify && $isBookingFollowUp) || $hasPendingPrevious || $isPreviousDataIntent)) {
                return $this->handleActiveAppointmentModification(
                    $company,
                    $conversation,
                    $existing,
                    $incomingMessage,
                    $rawTrim,
                    $normMsg,
                    $contextData,
                    $bookingService,
                    $tz,
                    $lastBotMessage,
                    $botOfferedModify,
                    $isPreviousDataIntent
                );
            }

            if (!$doctorScheduleOn) {
                unset($contextData['booking_draft']);
                $contextData['last_intent'] = 'duplicate_booking';
                $conversation->update([
                    'conversation_state' => 'browsing',
                    'context_data' => $contextData,
                ]);

                $details = $this->formatAppointmentDetailsLines($existing, $bookingService);

                return [
                    'reply' => "أهلاً بك! أنت مسجّل مسبقاً لدينا في **{$company->name}** ولا يمكن تكرار الحجز.\n\n"
                        . implode("\n", $details)
                        . "\n\n💡 يمكنك **تعديل الموعد** (مثل: «تعديل الوقت إلى المغرب» أو «تعديل التاريخ») أو **إلغاء الحجز** بكتابة: **إلغاء الحجز**",
                    'conversation_state' => 'browsing',
                    'intent' => 'duplicate_booking',
                ];
            }
        }

        if ($isCancelExisting) {
            if ($hasActiveDraft) {
                unset($contextData['booking_draft']);
                $contextData['last_intent'] = 'booking_draft_cancelled';
                $conversation->update([
                    'conversation_state' => 'browsing',
                    'context_data' => $contextData,
                ]);

                return [
                    'reply' => 'تم إلغاء خطوة الحجز. كيف يمكنني مساعدتك الآن؟',
                    'conversation_state' => 'browsing',
                    'intent' => 'booking_draft_cancelled',
                ];
            }

            return [
                'reply' => 'لا يوجد لديك حالياً أي حجز نشط لإلغائه.',
                'conversation_state' => 'browsing',
                'intent' => 'no_active_booking',
            ];
        }

        // Registration open/closed time window gate (allowing per-doctor overrides when active)
        $windowStatus = $bookingService->getRegistrationWindowStatus($company);
        $hasDoctorOverrideOpen = $bookingService->isDoctorScheduleEnabled($company)
            && $bookingService->hasAnyOpenDoctorRegistrationWindow($company);
        if (!$windowStatus['open'] && !$hasDoctorOverrideOpen && (!$hasActiveDraft || ($windowStatus['reason'] ?? '') === 'force_closed')) {
            unset($contextData['booking_draft']);
            $contextData['last_intent'] = 'booking_window_closed';
            $conversation->update([
                'conversation_state' => 'browsing',
                'context_data' => $contextData,
            ]);

            return [
                'reply' => (string) $windowStatus['message'],
                'conversation_state' => 'browsing',
                'intent' => 'booking_window_closed',
            ];
        }

        // Load dynamic columns from Google Sheet (or structured BookingSettings)
        $bookingCfg = BookingSettings::forCompany($company);
        $depositCfg = $bookingCfg['deposit'];
        $schema = $bookingService->refreshSheetHeaders($company);
        $customerFields = $schema['customer_fields'] ?? [];

        $draft = $hasActiveDraft
            ? $contextData['booking_draft']
            : [
                'collected' => [],
                'parsed_date' => null,
                'parsed_time' => null,
                'suggested_date' => null,
                'doctor_name' => null,
                'clinic_specialty' => null,
                'shift' => null,
                'doctor_slot_capacity' => null,
                'last_asked_field' => null,
                'awaiting_deposit' => false,
                'missed_turns' => 0,
                'updated_at' => Carbon::now()->toIso8601String(),
            ];

        // Handle "البيانات سبق وارفقتها لك" recall & confirmation during new booking
        if ($isPreviousDataIntent || $hasPendingPrevious) {
            $prevHandled = $this->handlePreviousDataRecallForNewBooking(
                $company,
                $conversation,
                $incomingMessage,
                $normMsg,
                $contextData,
                $draft,
                $isPreviousDataIntent
            );
            if ($prevHandled['reply'] !== null) {
                return $prevHandled['reply'];
            }
            $draft = $prevHandled['draft'];
            $contextData = $prevHandled['context_data'];
            $hasActiveDraft = true;
        }

        $hasImageAttachment = $mediaAttachment !== null && ($mediaAttachment['type'] ?? '') === 'image' && !empty($mediaAttachment['path']);
        $depositPayload = null;

        // If we already collected booking data and are waiting for the customer's deposit proof
        if ($hasActiveDraft && !empty($draft['awaiting_deposit']) && !empty($depositCfg['enabled'])) {
            $depType = $depositCfg['type'] ?? 'receipt_image';
            $hasValidRef = mb_strlen($rawTrim) >= 3
                && $rawTrim !== '[مرفق صورة إيصال]'
                && !$this->isBookingGreetingMessage($normMsg)
                && !$this->isBookingInterruptMessage($rawTrim, $normMsg);

            if ($depType === 'receipt_image') {
                if (!$hasImageAttachment) {
                    $draft['updated_at'] = Carbon::now()->toIso8601String();
                    $contextData['booking_draft'] = $draft;
                    $conversation->update(['conversation_state' => 'booking', 'context_data' => $contextData]);

                    return [
                        'reply' => "لم يتم إرفاق صورة الإيصال بعد 📄\nيرجى إرسال **صورة إيصال الحجز/التحويل** الآن ليتم مراجعتها من الإدارة وتأكيد موعدك.\n_(أو أرسل \"إلغاء\" لإلغاء الحجز)_",
                        'conversation_state' => 'booking',
                        'intent' => 'booking_awaiting_deposit_receipt',
                    ];
                }

                $depositPayload = [
                    'required' => true,
                    'type' => $depType,
                    'amount' => $depositCfg['amount'],
                    'currency' => $depositCfg['currency'],
                    'status' => 'submitted',
                    'reference' => $hasValidRef ? mb_substr($rawTrim, 0, 180) : null,
                    'receipt_path' => $mediaAttachment['path'],
                    'receipt_mime' => $mediaAttachment['mime'] ?? 'image/jpeg',
                ];
            } elseif ($depType === 'transfer_reference') {
                if (!$hasValidRef) {
                    $draft['updated_at'] = Carbon::now()->toIso8601String();
                    $contextData['booking_draft'] = $draft;
                    $conversation->update(['conversation_state' => 'booking', 'context_data' => $contextData]);

                    return [
                        'reply' => "يرجى إرسال **رقم الحوالة / المرجع البنكي** (واسم المحوّل) الآن لمراجعة العربون وتأكيد موعدك.\n_(أو أرسل \"إلغاء\" لإلغاء الحجز)_",
                        'conversation_state' => 'booking',
                        'intent' => 'booking_awaiting_deposit_reference',
                    ];
                }

                $depositPayload = [
                    'required' => true,
                    'type' => $depType,
                    'amount' => $depositCfg['amount'],
                    'currency' => $depositCfg['currency'],
                    'status' => 'submitted',
                    'reference' => mb_substr($rawTrim, 0, 180),
                    'receipt_path' => $hasImageAttachment ? $mediaAttachment['path'] : null,
                    'receipt_mime' => $hasImageAttachment ? ($mediaAttachment['mime'] ?? 'image/jpeg') : null,
                ];
            } else {
                // receipt_or_reference
                if (!$hasImageAttachment && !$hasValidRef) {
                    $draft['updated_at'] = Carbon::now()->toIso8601String();
                    $contextData['booking_draft'] = $draft;
                    $conversation->update(['conversation_state' => 'booking', 'context_data' => $contextData]);

                    return [
                        'reply' => "يرجى إرفاق **صورة إيصال التحويل** أو كتابة **رقم الحوالة** الآن لإتمام إرسال الطلب للمراجعة.\n_(أو أرسل \"إلغاء\" لإلغاء الحجز)_",
                        'conversation_state' => 'booking',
                        'intent' => 'booking_awaiting_deposit',
                    ];
                }

                $depositPayload = [
                    'required' => true,
                    'type' => $depType,
                    'amount' => $depositCfg['amount'],
                    'currency' => $depositCfg['currency'],
                    'status' => 'submitted',
                    'reference' => $hasValidRef ? mb_substr($rawTrim, 0, 180) : null,
                    'receipt_path' => $hasImageAttachment ? $mediaAttachment['path'] : null,
                    'receipt_mime' => $hasImageAttachment ? ($mediaAttachment['mime'] ?? 'image/jpeg') : null,
                ];
            }
        }

        if ($depositPayload === null) {
            // Pre-fill clinic/service field from prior chat topic on initial booking trigger
            if (!$hasActiveDraft && !empty($contextData['last_matched_title'])) {
                $topicTitle = trim((string) $contextData['last_matched_title']);
                if (!$this->isGenericDocumentSectionTitle($topicTitle)) {
                    foreach ($customerFields as $f) {
                        if (
                            $f['type'] === 'text'
                            && empty($draft['collected'][$f['label']])
                            && preg_match('/(عياده|قسم|خدمه|تخصص|clinic|service|department)/u', $this->normalizeArabic($f['label']))
                        ) {
                            $draft['collected'][$f['label']] = $topicTitle;
                            break;
                        }
                    }
                }
            }

            $newlyParsedDate = null;
            $handledSuggestedDate = false;

            if ($bookingService->isDoctorScheduleEnabled($company)) {
                $docHandled = $this->handleWeeklyDoctorSlotStep(
                    $company,
                    $conversation,
                    $bookingService,
                    $incomingMessage,
                    $rawTrim,
                    $normMsg,
                    $customerFields,
                    $draft,
                    $contextData,
                    $tz,
                    $hasActiveDraft
                );
                if ($docHandled['reply'] !== null) {
                    return $docHandled['reply'];
                }
                $draft = $docHandled['draft'];
                $contextData = $docHandled['context_data'];
            }

            // Handle affirmative/negative reply to a suggested rollover date
            if (!empty($draft['suggested_date'])) {
                if (preg_match('/^(نعم|ايوه|ايه|اي|تمام|موافق|طيب|سجلني|سجل|اوكي|اوك|مناسب|yes|ok|sure)$/ui', $normMsg)) {
                    $suggestedCarbon = Carbon::parse((string) $draft['suggested_date'], $tz)->startOfDay();
                    $newlyParsedDate = $suggestedCarbon;
                    $draft['suggested_date'] = null;
                    $handledSuggestedDate = true;
                } elseif (preg_match('/^(لا|ما يناسب|لا يناسب|يوم ثاني|تاريخ ثاني|no)$/ui', $normMsg)) {
                    $draft['suggested_date'] = null;
                    $draft['missed_turns'] = 0;
                    $draft['updated_at'] = Carbon::now()->toIso8601String();
                    $contextData['booking_draft'] = $draft;
                    $conversation->update([
                        'conversation_state' => 'booking',
                        'context_data' => $contextData,
                    ]);

                    return [
                        'reply' => 'حسناً، ما هو اليوم أو التاريخ المناسب لك لكي أفحص لك المقاعد المتاحة؟',
                        'conversation_state' => 'booking',
                        'intent' => 'booking_ask_date',
                    ];
                }
            }

            // Extract field values from the customer's message
            $extracted = $this->extractBookingFieldsFromMessage(
                $company,
                $incomingMessage,
                $customerFields,
                $draft,
                $bookingService,
                $tz
            );

            foreach ($extracted['fields'] as $label => $val) {
                if (trim((string) $val) !== '') {
                    $draft['collected'][$label] = trim((string) $val);
                }
            }
            if ($extracted['parsed_time'] !== null) {
                $draft['parsed_time'] = $extracted['parsed_time'];
            }
            if ($newlyParsedDate === null && $extracted['parsed_date'] !== null) {
                $newlyParsedDate = $extracted['parsed_date'];
            }

            $extractedAnyData = !empty($extracted['fields'])
                || $extracted['parsed_date'] !== null
                || $extracted['parsed_time'] !== null
                || $newlyParsedDate !== null
                || $handledSuggestedDate;

            if ($extractedAnyData) {
                $draft['missed_turns'] = 0;
            }

            // Validate date capacity & auto-rollover if a date was provided in this message
            if ($newlyParsedDate !== null) {
                $remaining = $bookingService->getRemainingSlots($company, $newlyParsedDate);
                $horizonRange = $bookingService->getAllowedBookingDateRange($company);
                $isOutsideHorizon = ($horizonRange['mode'] ?? 'unlimited') !== 'unlimited'
                    && !$bookingService->isDateWithinHorizon($company, $newlyParsedDate);
                $requestedDay = $bookingService->arabicDayName($newlyParsedDate);
                $requestedDateStr = $newlyParsedDate->toDateString();

                if ($remaining <= 0 || $isOutsideHorizon) {
                    $isPastDate = $bookingService->isPastDate($company, $newlyParsedDate);
                    $isSameDayBlocked = $bookingService->isSameDayBlocked($company, $newlyParsedDate);
                    $isBeyondCurrentWeek = $isOutsideHorizon || $bookingService->isDateBeyondCurrentWeek($company, $newlyParsedDate);
                    $isWorking = $bookingService->isWorkingDay($company, $newlyParsedDate);
                    $next = ($isPastDate || $isSameDayBlocked || $isBeyondCurrentWeek)
                        ? $bookingService->findNextAvailableDate($company, $horizonRange['min_date'] ?? Carbon::now($tz)->startOfDay())
                        : $bookingService->findNextAvailableDate($company, $newlyParsedDate->copy()->addDay());

                    $draft['parsed_date'] = null;
                    foreach ($customerFields as $f) {
                        if ($f['type'] === 'date') {
                            unset($draft['collected'][$f['label']]);
                        }
                    }
                    $draft['suggested_date'] = $next['date_string'] ?? null;
                    $draft['missed_turns'] = 0;
                    $draft['updated_at'] = Carbon::now()->toIso8601String();
                    $contextData['booking_draft'] = $draft;
                    $contextData['last_intent'] = $isPastDate
                        ? 'booking_past_date'
                        : ($isSameDayBlocked
                            ? 'booking_same_day_blocked'
                            : ($isBeyondCurrentWeek ? 'booking_next_week_blocked' : 'booking_day_full'));
                    $conversation->update([
                        'conversation_state' => 'booking',
                        'context_data' => $contextData,
                    ]);

                    if ($isPastDate) {
                        $availList = $this->formatAvailableDaysShortList($bookingService, $company, 5);
                        $suggestLine = $next
                            ? "\n💡 أقرب يوم متاح للحجز هو **{$next['arabic_day']} ({$next['date_string']})** (متبقي {$next['remaining']} مقاعد).{$availList}\n\nهل تريد أن أسجّلك في هذا اليوم؟"
                            : '';

                        return [
                            'reply' => "نعتذر، تاريخ **{$requestedDay} ({$requestedDateStr})** قد مضى ولا يمكن الحجز في تاريخ سابق.{$suggestLine}",
                            'conversation_state' => 'booking',
                            'intent' => 'booking_past_date',
                        ];
                    }

                    if ($isSameDayBlocked) {
                        $availList = $this->formatAvailableDaysShortList($bookingService, $company, 5);
                        $suggestLine = $next
                            ? "\n💡 أقرب يوم متاح هو **{$next['arabic_day']} ({$next['date_string']})** (متبقي {$next['remaining']} مقاعد).{$availList}\n\nهل تريد أن أسجّلك في هذا اليوم؟"
                            : ' ولا تتوفر أيام أخرى متاحة في الأسبوع الحالي.';

                        return [
                            'reply' => "نعتذر، الحجز لنفس اليوم (**{$requestedDay} {$requestedDateStr}**) مغلق أو غير متاح حالياً.{$suggestLine}",
                            'conversation_state' => 'booking',
                            'intent' => 'booking_same_day_blocked',
                        ];
                    }

                    if ($isBeyondCurrentWeek) {
                        $weekBounds = $bookingService->getCurrentWeekBounds($company);
                        $weekEndDay = $bookingService->arabicDayName($weekBounds['end']);
                        $weekEndStr = $weekBounds['end']->toDateString();

                        $mentionedPassedWeekday = !preg_match('/(الجاي|القادم|المقبل|next)/ui', $normMsg)
                            && (bool) preg_match('/(السبت|الاحد|الاثنين|الثلاثاء|الاربعاء|الخميس|الجمعه)/ui', $normMsg);
                        $leadIn = $mentionedPassedWeekday
                            ? "نعتذر، يوم **{$requestedDay}** في هذا الأسبوع قد مضى (أو خارج الأسبوع الحالي) ولا يمكن الحجز فيه، كما أن الحجز للأسبوع القادم غير متاح حالياً (متاح حتى **{$weekEndDay} {$weekEndStr}**)."
                            : "نعتذر، الحجز متاح حالياً لأيام العمل ضمن **الأسبوع الحالي فقط** (حتى يوم **{$weekEndDay} {$weekEndStr}**) ولا يمكن الحجز للأسبوع القادم.";

                        if ($next) {
                            $availList = $this->formatAvailableDaysShortList($bookingService, $company, 5);

                            return [
                                'reply' => "{$leadIn}\n"
                                    . "💡 أقرب يوم متاح هذا الأسبوع هو **{$next['arabic_day']} ({$next['date_string']})** (متبقي {$next['remaining']} مقاعد).{$availList}\n\n"
                                    . 'هل تريد أن أسجّلك في هذا اليوم؟',
                                'conversation_state' => 'booking',
                                'intent' => 'booking_next_week_blocked',
                            ];
                        }

                        return [
                            'reply' => "{$leadIn}\nوقد اكتملت أو انتهت المواعيد المتاحة هذا الأسبوع.",
                            'conversation_state' => 'booking',
                            'intent' => 'booking_next_week_blocked',
                        ];
                    }

                    $reasonText = $isWorking
                        ? "اكتمل العدد المحدد ليوم **{$requestedDay} ({$requestedDateStr})**"
                        : "يوم **{$requestedDay} ({$requestedDateStr})** يوم إجازة ولا تتوفر فيه حجوزات";

                    if ($next) {
                        $skippedFullNote = '';
                        $fullSkipped = array_values(array_filter(
                            $next['skipped_days'] ?? [],
                            fn($d) => ($d['reason'] ?? '') === 'full'
                        ));
                        if (!empty($fullSkipped)) {
                            $names = array_map(fn($d) => "{$d['day']} ({$d['date']})", array_slice($fullSkipped, 0, 3));
                            $skippedFullNote = ' (وكذلك ' . implode(' و ', $names) . ' مكتمل)';
                        }

                        return [
                            'reply' => "نعتذر منك، {$reasonText}{$skippedFullNote}.\n"
                                . "💡 أقرب يوم متاح حالياً هو **{$next['arabic_day']} ({$next['date_string']})** (متبقي {$next['remaining']} مقاعد).\n\n"
                                . 'هل تريد أن أسجّلك في هذا اليوم؟',
                            'conversation_state' => 'booking',
                            'intent' => 'booking_day_full',
                        ];
                    }

                    return [
                        'reply' => "نعتذر منك، {$reasonText} ولا تتوفر مقاعد متاحة خلال الأيام القادمة. يرجى ذكر تاريخ آخر أو التواصل مع الإدارة.",
                        'conversation_state' => 'booking',
                        'intent' => 'booking_day_full',
                    ];
                }

                // Date is available — lock it and populate date field(s)
                $draft['parsed_date'] = $requestedDateStr;
                $draft['suggested_date'] = null;
                $formattedDateVal = "{$requestedDay} {$requestedDateStr}";
                foreach ($customerFields as $f) {
                    if ($f['type'] === 'date') {
                        $draft['collected'][$f['label']] = $formattedDateVal;
                    }
                }
            }

            // Check which required dynamic fields are still missing
            $missingFields = [];
            foreach ($customerFields as $f) {
                $isReq = array_key_exists('required', $f) ? (bool) $f['required'] : true;
                if (!$isReq) {
                    continue;
                }
                $val = trim((string) ($draft['collected'][$f['label']] ?? ''));
                if ($val === '') {
                    $missingFields[] = $f;
                }
            }

            $needsDate = empty($draft['parsed_date']);

            if (!empty($missingFields) || $needsDate) {
                if ($hasActiveDraft && empty($draft['suggested_date']) && !$extractedAnyData) {
                    $isInterrupt = $this->isBookingInterruptMessage($rawTrim, $normMsg);
                    $isGreeting = $this->isBookingGreetingMessage($normMsg);
                    $hasAnyCollectedSoFar = !empty($draft['collected']) || !empty($draft['parsed_date']) || !empty($draft['parsed_time']);
                    $missedTurns = ((int) ($draft['missed_turns'] ?? 0)) + 1;
                    $draft['missed_turns'] = $missedTurns;

                    if ($isInterrupt || $missedTurns >= 2 || (!$hasAnyCollectedSoFar && !$isBookingTrigger && !$isBookingFollowUp)) {
                        if ($missedTurns >= 2 || !$hasAnyCollectedSoFar || $isGreeting) {
                            unset($contextData['booking_draft']);
                            $contextData['last_intent'] = 'booking_interrupted';
                            $conversation->update([
                                'conversation_state' => 'browsing',
                                'context_data' => $contextData,
                            ]);
                        } else {
                            $draft['updated_at'] = Carbon::now()->toIso8601String();
                            $contextData['booking_draft'] = $draft;
                            $conversation->update([
                                'conversation_state' => 'booking',
                                'context_data' => $contextData,
                            ]);
                        }

                        return null;
                    }
                }

                $collectionMode = $bookingCfg['collection_mode'] ?? 'all_at_once';
                $customWelcome = trim((string) ($bookingCfg['welcome_message'] ?? ''));

                if ($collectionMode === 'step_by_step' && !empty($missingFields)) {
                    $nextField = $missingFields[0];
                    $draft['last_asked_field'] = $nextField['label'];
                    $draft['updated_at'] = Carbon::now()->toIso8601String();
                    $contextData['booking_draft'] = $draft;
                    $contextData['last_intent'] = 'booking_collecting';
                    $conversation->update([
                        'conversation_state' => 'booking',
                        'context_data' => $contextData,
                    ]);

                    $hint = !empty($nextField['prompt']) ? "\n_({$nextField['prompt']})_" : '';
                    $intro = !$hasActiveDraft
                        ? ($customWelcome !== '' ? "{$customWelcome}\n\n" : "بكل سرور! لبدء حجزك في **{$company->name}**:\n")
                        : '';

                    return [
                        'reply' => "{$intro}يرجى تزويدي بـ **{$nextField['label']}**:{$hint}",
                        'conversation_state' => 'booking',
                        'intent' => 'booking_collecting',
                    ];
                }

                $missingLabels = array_map(function ($f) {
                    $hint = !empty($f['prompt']) ? " _({$f['prompt']})_" : '';

                    return "• **{$f['label']}**{$hint}";
                }, $missingFields);
                if ($needsDate && empty(array_filter($missingFields, fn($f) => $f['type'] === 'date'))) {
                    $missingLabels[] = '• **اليوم أو التاريخ المناسب**';
                }

                $draft['last_asked_field'] = count($missingFields) === 1 ? $missingFields[0]['label'] : null;
                $draft['updated_at'] = Carbon::now()->toIso8601String();
                $contextData['booking_draft'] = $draft;
                $contextData['last_intent'] = 'booking_collecting';
                $conversation->update([
                    'conversation_state' => 'booking',
                    'context_data' => $contextData,
                ]);

                $rawTopicTitle = trim((string) ($contextData['last_matched_title'] ?? ''));
                $topicHint = (!$hasActiveDraft && $rawTopicTitle !== '' && !$this->isGenericDocumentSectionTitle($rawTopicTitle))
                    ? " (بخصوص **{$rawTopicTitle}**)"
                    : '';

                $bullets = implode("\n", $missingLabels);
                if (!$hasActiveDraft) {
                    $prefix = $customWelcome !== ''
                        ? $customWelcome
                        : "بكل سرور! لإتمام حجزك في **{$company->name}**{$topicHint} يرجى تزويدي بالبيانات التالية:";
                    $footer = '';
                } elseif ($extractedAnyData) {
                    $prefix = 'شكراً لك! لإتمام الحجز، يرجى تزويدي بالبيانات المتبقية التالية:';
                    $footer = '';
                } else {
                    $prefix = 'لم أتمكن من التقاط باقي بيانات الحجز. لإتمام الحجز يرجى تزويدي بالبيانات المتبقية التالية:';
                    $footer = "\n\n_(أو أرسل \"إلغاء\" للعودة للمحادثة العادية)_";
                }

                return [
                    'reply' => "{$prefix}\n{$bullets}{$footer}",
                    'conversation_state' => 'booking',
                    'intent' => 'booking_collecting',
                ];
            }

            // All required fields & valid date collected! Check if deposit is required before creating appointment
            if (!empty($depositCfg['enabled'])) {
                if ($hasImageAttachment && in_array($depositCfg['type'], ['receipt_image', 'receipt_or_reference'], true)) {
                    $depositPayload = [
                        'required' => true,
                        'type' => $depositCfg['type'],
                        'amount' => $depositCfg['amount'],
                        'currency' => $depositCfg['currency'],
                        'status' => 'submitted',
                        'reference' => null,
                        'receipt_path' => $mediaAttachment['path'],
                        'receipt_mime' => $mediaAttachment['mime'] ?? 'image/jpeg',
                    ];
                } else {
                    $draft['awaiting_deposit'] = true;
                    $draft['last_asked_field'] = null;
                    $draft['missed_turns'] = 0;
                    $draft['updated_at'] = Carbon::now()->toIso8601String();
                    $contextData['booking_draft'] = $draft;
                    $contextData['last_intent'] = 'booking_awaiting_deposit';
                    $conversation->update([
                        'conversation_state' => 'booking',
                        'context_data' => $contextData,
                    ]);

                    return [
                        'reply' => BookingSettings::formatDepositPrompt($company),
                        'conversation_state' => 'booking',
                        'intent' => 'booking_awaiting_deposit',
                    ];
                }
            }
        }

        // All required dynamic fields & valid date (and deposit proof if enabled) collected -> create appointment!
        $targetDate = Carbon::parse((string) $draft['parsed_date'], $tz)->startOfDay();
        $timeVal = $draft['parsed_time'];
        $nameVal = null;
        foreach ($customerFields as $f) {
            if ($f['type'] === 'time' && empty($timeVal) && !empty($draft['collected'][$f['label']])) {
                $timeVal = (string) $draft['collected'][$f['label']];
            }
            if ($f['type'] === 'name' && empty($nameVal) && !empty($draft['collected'][$f['label']])) {
                $nameVal = (string) $draft['collected'][$f['label']];
            }
        }

        $doctorSlotPayload = (!empty($draft['doctor_name']) && !empty($draft['shift'])) ? [
            'doctor_name' => $draft['doctor_name'],
            'clinic_specialty' => $draft['clinic_specialty'] ?? '',
            'shift' => $draft['shift'],
            'capacity' => $draft['doctor_slot_capacity'] ?? null,
        ] : null;

        $createRes = $bookingService->createAppointment(
            $company,
            $conversation,
            $draft['collected'],
            $targetDate,
            $timeVal,
            $nameVal,
            $depositPayload,
            $doctorSlotPayload
        );

        if (!$createRes['ok']) {
            if (in_array(($createRes['reason'] ?? ''), ['customer_daily_limit', 'customer_shift_conflict'], true)) {
                $conflictReply = $this->formatCustomerDailyShiftConflictMessage($createRes);
                unset($contextData['booking_draft'], $contextData['last_mentioned_doctor']);
                $contextData['last_intent'] = $createRes['reason'];
                $conversation->update([
                    'conversation_state' => 'browsing',
                    'context_data' => $contextData,
                ]);

                return [
                    'reply' => $conflictReply,
                    'conversation_state' => 'browsing',
                    'intent' => $createRes['reason'],
                ];
            }

            if (($createRes['reason'] ?? '') === 'doctor_slot_full') {
                $draft['parsed_date'] = null;
                $draft['shift'] = null;
                $draft['parsed_time'] = null;
                $draft['doctor_slot_capacity'] = null;
                $contextData['booking_draft'] = $draft;
                $conversation->update([
                    'conversation_state' => 'booking',
                    'context_data' => $contextData,
                ]);

                return [
                    'reply' => "نعتذر، اكتمل العدد في فترة **{$draft['doctor_name']}** المختارة للتو. يرجى إرسال اسم الطبيب أو رقم موعد آخر متاح.",
                    'conversation_state' => 'booking',
                    'intent' => 'booking_doctor_slot_full',
                ];
            }

            if (($createRes['reason'] ?? '') === 'outside_horizon') {
                $maxStr = isset($createRes['max_date']) ? $createRes['max_date']->toDateString() : '';
                $draft['parsed_date'] = null;
                $contextData['booking_draft'] = $draft;
                $conversation->update([
                    'conversation_state' => 'booking',
                    'context_data' => $contextData,
                ]);

                return [
                    'reply' => 'نعتذر، الحجز متاح فقط ضمن نطاق الأسبوع الحالي المسموح به' . ($maxStr ? " (حتى {$maxStr})" : '') . '. يرجى اختيار موعد ضمن الفترة المتاحة.',
                    'conversation_state' => 'booking',
                    'intent' => 'booking_outside_horizon',
                ];
            }

            if (($createRes['reason'] ?? '') === 'day_full') {
                $next = $createRes['next_available'] ?? null;
                $draft['parsed_date'] = null;
                $draft['suggested_date'] = $next['date_string'] ?? null;
                $contextData['booking_draft'] = $draft;
                $conversation->update([
                    'conversation_state' => 'booking',
                    'context_data' => $contextData,
                ]);

                if ($next) {
                    return [
                        'reply' => "نعتذر، اكتمل العدد في اليوم المطلوب للتو. أقرب يوم متاح هو **{$next['arabic_day']} ({$next['date_string']})** (متبقي {$next['remaining']} مقاعد). هل تريد أن أسجّلك فيه؟",
                        'conversation_state' => 'booking',
                        'intent' => 'booking_day_full',
                    ];
                }
            }

            return [
                'reply' => 'نعتذر، تعذر إتمام الحجز حالياً. يرجى المحاولة مرة أخرى.',
                'conversation_state' => 'browsing',
                'intent' => 'booking_error',
            ];
        }

        /** @var \App\Models\Appointment $appointment */
        $appointment = $createRes['appointment'];

        unset($contextData['booking_draft'], $contextData['pending_previous_data'], $contextData['last_mentioned_doctor']);
        $contextData['last_intent'] = 'appointment_created';
        $contextData['last_booking_code'] = $appointment->booking_code;
        $contextData['last_submitted_booking'] = [
            'form_data' => $appointment->form_data ?? $draft['collected'],
            'parsed_date' => $appointment->appointment_date?->toDateString(),
            'parsed_time' => $appointment->appointment_time,
            'customer_name' => $appointment->customer_name,
        ];
        $conversation->update([
            'conversation_state' => 'browsing',
            'context_data' => $contextData,
            'summary' => mb_substr("تم تسجيل حجز ({$appointment->booking_code}) بتاريخ {$appointment->appointment_date?->toDateString()} - الحالة: {$appointment->statusLabelArabic()}", 0, 500),
        ]);

        $dayName = $bookingService->arabicDayName($targetDate);
        $summaryLines = [
            "• رقم الطلب: **{$appointment->booking_code}**",
        ];
        if ($appointment->doctor_name) {
            $summaryLines[] = "• الطبيب / العيادة: **{$appointment->doctor_name}**"
                . ($appointment->clinic_specialty ? " ({$appointment->clinic_specialty})" : '');
        }
        if ($appointment->shiftLabelArabic()) {
            $summaryLines[] = "• الفترة: **{$appointment->shiftLabelArabic()}**";
        }
        $summaryLines[] = "• اليوم والتاريخ: **{$dayName} ({$targetDate->toDateString()})**";
        $summaryLines[] = "• رقم الدور: **#{$appointment->queue_number}**";
        foreach ($draft['collected'] as $k => $v) {
            if (!preg_match('/(تاريخ|يوم|date|day)/u', $this->normalizeArabic((string) $k))) {
                $summaryLines[] = "• {$k}: **{$v}**";
            }
        }

        $statusFooter = $appointment->deposit_required
            ? "\n\n🧾 **تم استلام طلب الحجز مع إثبات العربون بنجاح!**\n⏳ الطلب الآن قيد المراجعة لدى الإدارة، وسيصلك التأكيد (أو سبب الرفض إن وُجد) فور مراجعته."
            : ($appointment->status === 'pending'
                ? "\n\n⏳ **طلبك الآن قيد المراجعة لدى الاستقبال**، وسيصلك تأكيد فوري عبر الواتساب بمجرد قبوله."
                : "\n\n✅ **تم تأكيد حجزك مباشرة**! يسعدنا استقبالك في الموعد المحدد.");

        return [
            'reply' => "✅ **تم تسجيل طلب حجزك بنجاح في {$company->name}!**\n\n"
                . implode("\n", $summaryLines)
                . $statusFooter,
            'conversation_state' => 'browsing',
            'intent' => 'appointment_created',
        ];
    }

    /**
     * Guide customer through doctor & weekly morning/evening shift selection when schedule mode is active.
     */
    protected function handleWeeklyDoctorSlotStep(
        Company $company,
        Conversation $conversation,
        AppointmentBookingService $bookingService,
        string $incomingMessage,
        string $rawTrim,
        string $normMsg,
        array $customerFields,
        array $draft,
        array $contextData,
        string $tz,
        bool $hasActiveDraft
    ): array {
        if (!empty($draft['doctor_name']) && !empty($draft['parsed_date']) && !empty($draft['shift'])) {
            if (preg_match('/(تغيير|غير|تبديل)\s+(?:الدكتور|الطبيب|الموعد|الفتر[ةه]|العياد[ةه])/u', $normMsg)) {
                $draft['doctor_name'] = null;
                $draft['clinic_specialty'] = null;
                $draft['parsed_date'] = null;
                $draft['shift'] = null;
                $draft['parsed_time'] = null;
                $draft['doctor_slot_capacity'] = null;
            } else {
                return ['reply' => null, 'draft' => $draft, 'context_data' => $contextData];
            }
        }

        $doctors = $bookingService->getActiveDoctors($company);
        $justSelectedDoctorByNumber = false;
        $trimmedDigits = strtr($rawTrim, [
            '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4',
            '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
        ]);
        $isPureNumber = (bool) preg_match('/^(?:رقم\s*)?(\d{1,2})$/u', trim($trimmedDigits));

        // Phase A: select doctor if not selected yet
        if (empty($draft['doctor_name'])) {
            $matchedDoc = $bookingService->matchDoctorFromMessage($company, $incomingMessage);
            if (!$matchedDoc && !$isPureNumber && !empty($contextData['last_mentioned_doctor'])) {
                $hasDateOrShiftOrConfirm = $bookingService->parseArabicDate($rawTrim, $tz) !== null
                    || $bookingService->parseShiftFromMessage($incomingMessage) !== null
                    || (bool) preg_match('/(السبت|الاحد|الاثنين|الثلاثاء|الاربعاء|الخميس|الجمعه|احجز|حجز|نعم|ايوه|تمام|موافق)/u', $normMsg);
                if ($hasDateOrShiftOrConfirm) {
                    foreach ($doctors as $doc) {
                        if ($doc['name'] === $contextData['last_mentioned_doctor']) {
                            $matchedDoc = $doc;
                            break;
                        }
                    }
                }
            }

            if (!$matchedDoc) {
                $docLines = [];
                foreach ($doctors as $idx => $doc) {
                    $num = $idx + 1;
                    $spec = !empty($doc['specialty']) ? " — _{$doc['specialty']}_" : '';
                    $docOpen = !empty($bookingService->getDoctorRegistrationWindowStatus($company, $doc)['open']);
                    $closedTag = $docOpen ? '' : ' _(التسجيل مغلق حالياً)_';
                    $docLines[] = "{$num}. **{$doc['name']}**{$spec}{$closedTag}";
                }

                $draft['updated_at'] = Carbon::now()->toIso8601String();
                $contextData['booking_draft'] = $draft;
                $contextData['last_intent'] = 'booking_select_doctor';
                $conversation->update([
                    'conversation_state' => 'booking',
                    'context_data' => $contextData,
                ]);

                $range = $bookingService->getAllowedBookingDateRange($company);
                $horizonNote = ($range['mode'] ?? '') === 'current_week_sat_thu' && !empty($range['week_end'])
                    ? "\n🗓️ *(الحجز متاح لأسبوع العيادات الحالي فقط حتى {$bookingService->arabicDayName($range['week_end'])} {$range['week_end']->toDateString()})*\n"
                    : "\n";

                return [
                    'reply' => [
                        'reply' => "أهلاً بك في خدمة حجز العيادات في **{$company->name}**!{$horizonNote}\n"
                            . "يرجى اختيار الطبيب المطلوب بإرسال **رقمه أو اسمه**:\n"
                            . implode("\n", $docLines),
                        'conversation_state' => 'booking',
                        'intent' => 'booking_select_doctor',
                    ],
                    'draft' => $draft,
                    'context_data' => $contextData,
                ];
            }

            $draft['doctor_name'] = $matchedDoc['name'];
            $draft['clinic_specialty'] = $matchedDoc['specialty'] ?? '';
            $contextData['last_mentioned_doctor'] = $matchedDoc['name'];
            $justSelectedDoctorByNumber = $isPureNumber;
        } elseif (!$isPureNumber) {
            // Allow switching doctor if customer explicitly names a different active doctor
            $switchedDoc = $bookingService->matchDoctorFromMessage($company, $incomingMessage);
            if ($switchedDoc && $switchedDoc['name'] !== $draft['doctor_name']) {
                $draft['doctor_name'] = $switchedDoc['name'];
                $draft['clinic_specialty'] = $switchedDoc['specialty'] ?? '';
                $contextData['last_mentioned_doctor'] = $switchedDoc['name'];
                $draft['parsed_date'] = null;
                $draft['shift'] = null;
                $draft['parsed_time'] = null;
                $draft['doctor_slot_capacity'] = null;
            }
        }

        // Phase B: resolve doctor object & pick available weekly shift slot
        $selectedDoc = null;
        foreach ($doctors as $doc) {
            if ($doc['name'] === $draft['doctor_name']) {
                $selectedDoc = $doc;
                break;
            }
        }
        if (!$selectedDoc) {
            $draft['doctor_name'] = null;
            return ['reply' => null, 'draft' => $draft, 'context_data' => $contextData];
        }

        $docWinStatus = $bookingService->getDoctorRegistrationWindowStatus($company, $selectedDoc);
        if (empty($docWinStatus['open'])) {
            $draft['doctor_name'] = null;
            $draft['clinic_specialty'] = null;
            $draft['parsed_date'] = null;
            $draft['shift'] = null;
            $draft['parsed_time'] = null;
            $draft['doctor_slot_capacity'] = null;
            $draft['updated_at'] = Carbon::now()->toIso8601String();
            $contextData['booking_draft'] = $draft;
            $contextData['last_intent'] = 'booking_doctor_window_closed';
            $conversation->update([
                'conversation_state' => 'booking',
                'context_data' => $contextData,
            ]);

            $otherOpen = array_values(array_filter(
                $doctors,
                fn (array $d) => $d['name'] !== $selectedDoc['name'] && !empty($bookingService->getDoctorRegistrationWindowStatus($company, $d)['open'])
            ));
            $otherHint = !empty($otherOpen)
                ? "\n\nيمكنك اختيار طبيب آخر متاح للتسجيل الآن أو إرسال «إلغاء»."
                : "\n\n_(أو أرسل «إلغاء» للعودة للمحادثة العادية)_";

            return [
                'reply' => [
                    'reply' => trim((string) $docWinStatus['message']) . $otherHint,
                    'conversation_state' => 'booking',
                    'intent' => 'booking_doctor_window_closed',
                ],
                'draft' => $draft,
                'context_data' => $contextData,
            ];
        }

        $availableSlots = $bookingService->getAvailableSlotsForDoctor($company, $selectedDoc, null, true);
        $allSlots = $bookingService->getAvailableSlotsForDoctor($company, $selectedDoc, null, false);

        $validSlots = array_values(array_filter(
            $availableSlots,
            fn (array $s) => $bookingService->checkCustomerDailyShiftConflict(
                $company,
                $conversation->customer_phone,
                $s['date_string'],
                $s['shift']
            ) === null
        ));

        if (empty($availableSlots)) {
            $docName = $selectedDoc['name'];
            $draft['doctor_name'] = null;
            $draft['clinic_specialty'] = null;
            $draft['updated_at'] = Carbon::now()->toIso8601String();
            $contextData['booking_draft'] = $draft;
            $conversation->update([
                'conversation_state' => 'booking',
                'context_data' => $contextData,
            ]);

            return [
                'reply' => [
                    'reply' => "نعتذر، اكتملت جميع المواعيد المتاحة للطبيب **{$docName}** خلال الأسبوع الحالي.\nيمكنك إرسال اسم طبيب آخر لحجز موعد بديل أو إلغاء الحجز.",
                    'conversation_state' => 'booking',
                    'intent' => 'booking_doctor_full',
                ],
                'draft' => $draft,
                'context_data' => $contextData,
            ];
        }

        if (empty($validSlots)) {
            $docName = $selectedDoc['name'];
            $draft['doctor_name'] = null;
            $draft['clinic_specialty'] = null;
            $draft['updated_at'] = Carbon::now()->toIso8601String();
            $contextData['booking_draft'] = $draft;
            $contextData['last_intent'] = 'customer_shift_conflict';
            $conversation->update([
                'conversation_state' => 'booking',
                'context_data' => $contextData,
            ]);

            return [
                'reply' => [
                    'reply' => "⚠️ جميع المواعيد المتاحة حالياً للطبيب **{$docName}** تتعارض مع حجزك المسجل مسبقاً.\n"
                        . "• يُسمح للمريض بـ **حجزين كحد أقصى في اليوم الواحد** بشرط اختلاف الفترة (واحد صباحي والآخر مسائي).\n\n"
                        . "يمكنك إرسال اسم **طبيب آخر** يعمل في الفترة المقابلة أو يوم آخر، أو كتابة **إلغاء**.",
                    'conversation_state' => 'booking',
                    'intent' => 'customer_shift_conflict',
                ],
                'draft' => $draft,
                'context_data' => $contextData,
            ];
        }

        $matchedSlot = null;

        // 1. Numeric slot choice (only if number was NOT just used to select the doctor in this same turn)
        if (!$justSelectedDoctorByNumber && preg_match('/^(?:رقم\s*)?(\d{1,2})$/u', trim($trimmedDigits), $sm)) {
            $slotIdx = (int) $sm[1] - 1;
            if ($slotIdx >= 0 && isset($validSlots[$slotIdx])) {
                $matchedSlot = $validSlots[$slotIdx];
            }
        }

        // 2. Date/weekday + shift matching
        $parsedDt = $bookingService->parseArabicDate($rawTrim, $tz);
        $parsedShift = $bookingService->parseShiftFromMessage($incomingMessage);
        $dayKeyWordMap = [
            'السبت' => 'sat', 'سبت' => 'sat',
            'الاحد' => 'sun', 'احد' => 'sun',
            'الاثنين' => 'mon', 'اثنين' => 'mon',
            'الثلاثاء' => 'tue', 'ثلاثاء' => 'tue',
            'الاربعاء' => 'wed', 'اربعاء' => 'wed',
            'الخميس' => 'thu', 'خميس' => 'thu',
            'الجمعه' => 'fri', 'جمعه' => 'fri',
        ];
        $matchedDayKey = null;
        foreach ($dayKeyWordMap as $arWord => $dk) {
            if (preg_match('/(?:^|\s)' . preg_quote($arWord, '/') . '(?:\s|$)/u', $normMsg)) {
                $matchedDayKey = $dk;
                break;
            }
        }

        if (!$matchedSlot && $parsedDt !== null && !$bookingService->isDateWithinHorizon($company, $parsedDt)) {
            $slotLines = $this->formatDoctorSlotsList($availableSlots);
            $range = $bookingService->getAllowedBookingDateRange($company);
            $maxStr = !empty($range['max_date']) ? $range['max_date']->toDateString() : '';

            $draft['updated_at'] = Carbon::now()->toIso8601String();
            $contextData['booking_draft'] = $draft;
            $conversation->update(['conversation_state' => 'booking', 'context_data' => $contextData]);

            return [
                'reply' => [
                    'reply' => "نعتذر، التسجيل متاح لأسبوع العيادات الحالي فقط"
                        . ($maxStr ? " (حتى **{$maxStr}**)" : '')
                        . " ولا يمكن الحجز لتاريخ خارج هذا الأسبوع.\n\n"
                        . "📅 المواعيد المتاحة للطبيب **{$selectedDoc['name']}** هذا الأسبوع:\n"
                        . implode("\n", $slotLines)
                        . "\n\nيرجى إرسال رقم الموعد المناسب:",
                    'conversation_state' => 'booking',
                    'intent' => 'booking_outside_horizon',
                ],
                'draft' => $draft,
                'context_data' => $contextData,
            ];
        }

        if (!$matchedSlot && ($parsedDt !== null || $matchedDayKey !== null || $parsedShift !== null)) {
            $candidates = array_values(array_filter($availableSlots, function (array $s) use ($parsedDt, $matchedDayKey, $parsedShift) {
                if ($parsedDt !== null && $s['date_string'] !== $parsedDt->toDateString()) {
                    return false;
                }
                if ($parsedDt === null && $matchedDayKey !== null && $s['day_key'] !== $matchedDayKey) {
                    return false;
                }
                if ($parsedShift !== null && $s['shift'] !== $parsedShift) {
                    return false;
                }
                return true;
            }));

            if (count($candidates) === 1 && ($parsedDt !== null || $matchedDayKey !== null || count($availableSlots) === 1)) {
                $matchedSlot = $candidates[0];
            } elseif (count($candidates) > 1 && ($parsedDt !== null || $matchedDayKey !== null) && $parsedShift === null) {
                $slotLines = $this->formatDoctorSlotsList($candidates);
                $draft['updated_at'] = Carbon::now()->toIso8601String();
                $contextData['booking_draft'] = $draft;
                $conversation->update(['conversation_state' => 'booking', 'context_data' => $contextData]);

                return [
                    'reply' => [
                        'reply' => "يتوفر للطبيب **{$selectedDoc['name']}** فترتان في هذا اليوم، أيهما تفضل؟\n"
                            . implode("\n", $slotLines)
                            . "\n\nيرجى إرسال **الصباحية** أو **المسائية** (أو رقم الموعد):",
                        'conversation_state' => 'booking',
                        'intent' => 'booking_select_shift',
                    ],
                    'draft' => $draft,
                    'context_data' => $contextData,
                ];
            }
        }

        if ($matchedSlot !== null) {
            $slotConflict = $bookingService->checkCustomerDailyShiftConflict(
                $company,
                $conversation->customer_phone,
                $matchedSlot['date_string'],
                $matchedSlot['shift']
            );
            if ($slotConflict !== null) {
                $conflictMsg = $this->formatCustomerDailyShiftConflictMessage($slotConflict);
                $validSlotLines = $this->formatDoctorSlotsList($validSlots);
                $draft['parsed_date'] = null;
                $draft['shift'] = null;
                $draft['parsed_time'] = null;
                $draft['doctor_slot_capacity'] = null;
                $draft['updated_at'] = Carbon::now()->toIso8601String();
                $contextData['booking_draft'] = $draft;
                $contextData['last_intent'] = $slotConflict['reason'];
                $conversation->update([
                    'conversation_state' => 'booking',
                    'context_data' => $contextData,
                ]);

                return [
                    'reply' => [
                        'reply' => "{$conflictMsg}\n\n📅 المواعيد المتاحة لك مع **{$selectedDoc['name']}** بدون تعارض:\n"
                            . implode("\n", $validSlotLines)
                            . "\n\nيرجى اختيار رقم الموعد المناسب (أو اسم طبيب آخر):",
                        'conversation_state' => 'booking',
                        'intent' => $slotConflict['reason'],
                    ],
                    'draft' => $draft,
                    'context_data' => $contextData,
                ];
            }

            $draft['parsed_date'] = $matchedSlot['date_string'];
            $draft['shift'] = $matchedSlot['shift'];
            $draft['parsed_time'] = $matchedSlot['default_time'];
            $draft['doctor_slot_capacity'] = $matchedSlot['capacity'];

            $formattedDate = "{$matchedSlot['arabic_day']} {$matchedSlot['date_string']}";
            $formattedTime = "{$matchedSlot['shift_label']} ({$matchedSlot['default_time']})";
            foreach ($customerFields as $f) {
                if ($f['type'] === 'date') {
                    $draft['collected'][$f['label']] = $formattedDate;
                } elseif ($f['type'] === 'time') {
                    $draft['collected'][$f['label']] = $formattedTime;
                }
            }

            return ['reply' => null, 'draft' => $draft, 'context_data' => $contextData];
        }

        // Did customer mention a full/closed day for this doctor?
        $fullNotice = '';
        if ($parsedDt !== null || $matchedDayKey !== null) {
            $matchingClosed = array_values(array_filter($allSlots, function (array $s) use ($parsedDt, $matchedDayKey, $parsedShift) {
                if ($parsedDt !== null && $s['date_string'] !== $parsedDt->toDateString()) {
                    return false;
                }
                if ($parsedDt === null && $matchedDayKey !== null && $s['day_key'] !== $matchedDayKey) {
                    return false;
                }
                if ($parsedShift !== null && $s['shift'] !== $parsedShift) {
                    return false;
                }
                return $s['remaining'] <= 0;
            }));
            $fullNotice = !empty($matchingClosed)
                ? "⚠️ نعتذر، اكتمل العدد في هذا الموعد للطبيب **{$selectedDoc['name']}**.\n\n"
                : "⚠️ الطبيب **{$selectedDoc['name']}** غير مناوب في اليوم/الفترة المطلوبة.\n\n";
        }

        $slotLines = $this->formatDoctorSlotsList($validSlots);
        $conflictHint = count($validSlots) < count($availableSlots)
            ? "\n_(ℹ️ تم استبعاد الفترات المتعارضة مع حجزك الحالي — يُسمح بحجزين في اليوم بشرط اختلاف الفترة بين صباح ومساء)_"
            : '';
        $draft['updated_at'] = Carbon::now()->toIso8601String();
        $contextData['booking_draft'] = $draft;
        $contextData['last_intent'] = 'booking_select_slot';
        $conversation->update([
            'conversation_state' => 'booking',
            'context_data' => $contextData,
        ]);

        $specNote = !empty($selectedDoc['specialty']) ? " ({$selectedDoc['specialty']})" : '';
        return [
            'reply' => [
                'reply' => "{$fullNotice}👨‍⚕️ مواعيد **{$selectedDoc['name']}**{$specNote} المتاحة هذا الأسبوع:\n"
                    . implode("\n", $slotLines)
                    . $conflictHint
                    . "\n\nيرجى اختيار رقم الموعد المناسب (أو كتابة اليوم والفترة):",
                'conversation_state' => 'booking',
                'intent' => 'booking_select_slot',
            ],
            'draft' => $draft,
            'context_data' => $contextData,
        ];
    }

    /**
     * Format clear Arabic conflict explanation when customer tries to book the same shift or >2 appointments in one day.
     */
    protected function formatCustomerDailyShiftConflictMessage(array $conflict): string
    {
        /** @var \App\Models\Appointment|null $existing */
        $existing = $conflict['existing'] ?? null;
        $dateStr = $existing?->appointment_date?->toDateString() ?? (isset($conflict['requested_date']) ? $conflict['requested_date']->toDateString() : '');

        if (($conflict['reason'] ?? '') === 'customer_daily_limit') {
            return "⚠️ نعتذر، لديك بالفعل **حجزان مسجلان** بتاريخ **{$dateStr}** (في الفترتين الصباحية والمسائية).\n"
                . "• الحد الأقصى المسموح به للمريض هو **حجزان فقط في اليوم الواحد** (حجز صباحي + حجز مسائي).\n"
                . "يمكنك اختيار **يوم آخر** للحجز.";
        }

        $shiftLabel = ($conflict['shift'] ?? $existing?->shift) === 'morning' ? 'الفترة الصباحية' : 'الفترة المسائية';
        $docNote = $existing?->doctor_name ? " عند **{$existing->doctor_name}**" : '';
        $codeNote = $existing?->booking_code ? " (كود: `{$existing->booking_code}`)" : '';

        return "⚠️ نعتذر، لديك بالفعل حجز في **{$shiftLabel}** بتاريخ **{$dateStr}**{$docNote}{$codeNote}، ولا يمكن حجز موعدين في نفس الفترة.\n"
            . "• يمكنك الحجز في **الفترة المقابلة** من نفس اليوم (مسائية بدل صباحية أو العكس) أو اختيار **يوم آخر**.";
    }

    /**
     * Format weekly doctor slots for WhatsApp/simulator selection prompt.
     */
    protected function formatDoctorSlotsList(array $slots): array
    {
        $lines = [];
        foreach ($slots as $idx => $s) {
            $num = $idx + 1;
            $hours = (!empty($s['start_time']) && !empty($s['end_time']))
                ? " ({$s['start_time']} - {$s['end_time']})"
                : '';
            $lines[] = "{$num}. **{$s['arabic_day']} ({$s['date_string']})** — {$s['shift_label']}{$hours} (متبقي {$s['remaining']} مقعد)";
        }
        return $lines;
    }

    /**
     * Build a formatted list of upcoming available booking days without disturbing an active booking draft.
     */
    protected function buildAvailableDaysReply(
        Company $company,
        Conversation $conversation,
        array $contextData,
        AppointmentBookingService $bookingService,
        bool $hasActiveDraft,
        string $incomingMessage = ''
    ): array {
        if ($bookingService->isDoctorScheduleEnabled($company)) {
            $doctors = $bookingService->getActiveDoctors($company);
            $targetDoc = $incomingMessage !== '' ? $bookingService->matchDoctorFromMessage($company, $incomingMessage) : null;

            if (!$targetDoc && !empty($contextData['booking_draft']['doctor_name'])) {
                foreach ($doctors as $doc) {
                    if ($doc['name'] === $contextData['booking_draft']['doctor_name']) {
                        $targetDoc = $doc;
                        break;
                    }
                }
            }
            if (!$targetDoc && !empty($contextData['last_mentioned_doctor'])) {
                foreach ($doctors as $doc) {
                    if ($doc['name'] === $contextData['last_mentioned_doctor']) {
                        $targetDoc = $doc;
                        break;
                    }
                }
            }

            if ($targetDoc) {
                $contextData['last_mentioned_doctor'] = $targetDoc['name'];
                $docWin = $bookingService->getDoctorRegistrationWindowStatus($company, $targetDoc);
                $slots = $bookingService->getAvailableSlotsForDoctor($company, $targetDoc, null, true);
                $specNote = !empty($targetDoc['specialty']) ? " ({$targetDoc['specialty']})" : '';

                if (empty($slots)) {
                    $conversation->update(['context_data' => $contextData]);
                    return [
                        'reply' => "نعتذر، لا توجد مواعيد متاحة حالياً للطبيب **{$targetDoc['name']}**{$specNote} ضمن نطاق هذا الأسبوع.\nيمكنك كتابة اسم طبيب آخر للاستفسار أو الحجز.",
                        'conversation_state' => $hasActiveDraft ? 'booking' : 'browsing',
                        'intent' => 'booking_doctor_available_slots',
                    ];
                }

                $slotLines = $this->formatDoctorSlotsList($slots);
                if (!empty($docWin['open'])) {
                    $validSlots = array_values(array_filter(
                        $slots,
                        fn (array $s) => $bookingService->checkCustomerDailyShiftConflict(
                            $company,
                            $conversation->customer_phone,
                            $s['date_string'],
                            $s['shift']
                        ) === null
                    ));
                    if (empty($validSlots)) {
                        $conversation->update(['context_data' => $contextData]);
                        return [
                            'reply' => "⚠️ جميع مواعيد **{$targetDoc['name']}**{$specNote} المتاحة هذا الأسبوع تتعارض مع حجزك الحالي (يُسمح بـ حجزين كحد أقصى في اليوم بفترتين مختلفتين: صباحية ومسائية).",
                            'conversation_state' => 'browsing',
                            'intent' => 'customer_shift_conflict',
                        ];
                    }
                    $slotLines = $this->formatDoctorSlotsList($validSlots);
                    $existingDraft = is_array($contextData['booking_draft'] ?? null) ? $contextData['booking_draft'] : [];
                    $contextData['booking_draft'] = array_merge([
                        'collected' => [],
                        'parsed_date' => null,
                        'parsed_time' => null,
                        'suggested_date' => null,
                        'doctor_name' => null,
                        'clinic_specialty' => null,
                        'shift' => null,
                        'doctor_slot_capacity' => null,
                        'last_asked_field' => null,
                        'awaiting_deposit' => false,
                        'missed_turns' => 0,
                    ], $existingDraft, [
                        'doctor_name' => $targetDoc['name'],
                        'clinic_specialty' => $targetDoc['specialty'] ?? '',
                        'updated_at' => Carbon::now()->toIso8601String(),
                    ]);
                    $contextData['last_intent'] = 'booking_doctor_available_slots';
                    $conversation->update([
                        'conversation_state' => 'booking',
                        'context_data' => $contextData,
                    ]);

                    return [
                        'reply' => "👨‍⚕️ الأوقات المتاحة للطبيب **{$targetDoc['name']}**{$specNote} هذا الأسبوع:\n"
                            . implode("\n", $slotLines)
                            . "\n\nللحجز مباشرة، أرسل **رقم الموعد** (أو اكتب اليوم والفترة مثل: **صباح الثلاثاء**).",
                        'conversation_state' => 'booking',
                        'intent' => 'booking_doctor_available_slots',
                    ];
                }

                $conversation->update(['context_data' => $contextData]);
                return [
                    'reply' => "👨‍⚕️ مواعيد دوام **{$targetDoc['name']}**{$specNote} هذا الأسبوع:\n"
                        . implode("\n", $slotLines)
                        . "\n\n⏰ **حالة التسجيل الآن:** " . trim((string) $docWin['message']),
                    'conversation_state' => 'browsing',
                    'intent' => 'booking_doctor_available_slots',
                ];
            }

            $docLines = [];
            foreach ($doctors as $idx => $doc) {
                $num = $idx + 1;
                $spec = !empty($doc['specialty']) ? " — _{$doc['specialty']}_" : '';
                $docLines[] = "{$num}. **{$doc['name']}**{$spec}";
            }

            $range = $bookingService->getAllowedBookingDateRange($company);
            $scopeLine = ($range['mode'] ?? '') === 'current_week_sat_thu' && !empty($range['week_end'])
                ? "🗓️ *(الحجز متاح لأسبوع العيادات الحالي فقط حتى {$bookingService->arabicDayName($range['week_end'])} {$range['week_end']->toDateString()})*\n\n"
                : '';

            return [
                'reply' => "👨‍⚕️ **الأطباء المتاحون في {$company->name}:**\n{$scopeLine}"
                    . implode("\n", $docLines)
                    . "\n\nأرسل **اسم الطبيب أو رقمه** لعرض أوقات دوامه المتاحة والحجز معه مباشرة.",
                'conversation_state' => $hasActiveDraft ? 'booking' : 'browsing',
                'intent' => 'booking_available_days',
            ];
        }

        $available = $bookingService->getAvailableDatesSummary($company, 7);
        $dayLabelsMap = [
            'sat' => 'السبت',
            'sun' => 'الأحد',
            'mon' => 'الإثنين',
            'tue' => 'الثلاثاء',
            'wed' => 'الأربعاء',
            'thu' => 'الخميس',
            'fri' => 'الجمعة',
        ];
        $workingLabels = array_map(fn($d) => $dayLabelsMap[$d] ?? $d, $bookingService->getWorkingDays($company));
        $scopeNote = $bookingService->isNextWeekAllowed($company) ? 'الأسبوع الحالي والقادم' : 'الأسبوع الحالي فقط';
        $sameDayNote = $bookingService->isSameDayAllowed($company) ? '' : ' • حجز نفس اليوم مغلق';

        $lines = [
            "📅 **الأيام المتاحة للحجز في {$company->name}:**",
            '_(أيام العمل: ' . implode('، ', $workingLabels) . " • {$scopeNote}{$sameDayNote})_",
            '',
        ];

        if (empty($available)) {
            $lines[] = 'نعتذر، لا توجد أيام متاحة للحجز حالياً ضمن النطاق المحدد.';
        } else {
            foreach ($available as $d) {
                $lines[] = "• **{$d['arabic_day']} ({$d['date_string']})** — متبقي {$d['remaining']} مقاعد";
            }
        }

        if ($hasActiveDraft && !empty($contextData['booking_draft']['last_asked_field'])) {
            $askedField = (string) $contextData['booking_draft']['last_asked_field'];
            $lines[] = "\nللمتابعة، اختر اليوم المناسب أو زوّدني بـ **{$askedField}**.";
            $state = 'booking';
        } else {
            $lines[] = "\nللحجز، أرسل اسم اليوم الذي يناسبك (مثلاً: **أبغى أحجز يوم الإثنين**).";
            $state = $hasActiveDraft ? 'booking' : 'browsing';
        }

        return [
            'reply' => implode("\n", $lines),
            'conversation_state' => $state,
            'intent' => 'booking_available_days',
        ];
    }

    protected function formatAvailableDaysShortList(AppointmentBookingService $bookingService, Company $company, int $limit = 5): string
    {
        $days = $bookingService->getAvailableDatesSummary($company, $limit);
        if (count($days) <= 1) {
            return '';
        }

        $labels = array_map(fn($d) => "{$d['arabic_day']} ({$d['date_string']})", $days);

        return "\n📅 الأيام المتاحة: " . implode('، ', $labels) . '.';
    }

    /**
     * Format an appointment's details as bullet lines for display.
     *
     * @return string[]
     */
    protected function formatAppointmentDetailsLines(\App\Models\Appointment $appointment, AppointmentBookingService $bookingService): array
    {
        $dateStr = $appointment->appointment_date?->toDateString() ?? '';
        $dayName = $appointment->appointment_date ? $bookingService->arabicDayName($appointment->appointment_date) : '';
        $details = [
            "• رقم الحجز: **{$appointment->booking_code}**",
            "• الحالة: **{$appointment->statusLabelArabic()}**",
            "• التاريخ: **{$dayName} ({$dateStr})**",
            "• رقم الدور: **#{$appointment->queue_number}**",
        ];
        if ($appointment->appointment_time) {
            $details[] = "• الوقت: **{$appointment->appointment_time}**";
        }
        if (is_array($appointment->form_data)) {
            foreach ($appointment->form_data as $k => $v) {
                if (trim((string) $v) !== '' && !preg_match('/(تاريخ|يوم|وقت|ساعه|date|day|time)/u', $this->normalizeArabic((string) $k))) {
                    $details[] = "• {$k}: {$v}";
                }
            }
        }

        return $details;
    }

    /**
     * Look up the customer's most recent saved booking data from context or past appointments.
     */
    protected function resolvePreviousCustomerBookingData(Company $company, Conversation $conversation, array $contextData): ?array
    {
        if (!empty($contextData['last_submitted_booking']['form_data']) && is_array($contextData['last_submitted_booking']['form_data'])) {
            return $contextData['last_submitted_booking'];
        }

        if (empty($conversation->customer_phone)) {
            return null;
        }

        $prev = \App\Models\Appointment::where('company_id', $company->id)
            ->where('customer_phone', $conversation->customer_phone)
            ->latest('id')
            ->first();

        if (!$prev) {
            return null;
        }

        $formData = is_array($prev->form_data) ? $prev->form_data : [];
        if ($prev->customer_name && empty($formData['الاسم'])) {
            $hasNameKey = false;
            foreach ($formData as $k => $v) {
                if (preg_match('/(اسم|name)/ui', $this->normalizeArabic((string) $k)) && trim((string) $v) !== '') {
                    $hasNameKey = true;
                    break;
                }
            }
            if (!$hasNameKey) {
                $formData['الاسم'] = $prev->customer_name;
            }
        }

        if (empty($formData) && !$prev->appointment_date && !$prev->appointment_time) {
            return null;
        }

        return [
            'form_data' => $formData,
            'parsed_date' => $prev->appointment_date?->toDateString(),
            'parsed_time' => $prev->appointment_time,
            'customer_name' => $prev->customer_name,
        ];
    }

    /**
     * Handle "البيانات سبق وأرفقتها لك" recall and confirmation during a new booking flow.
     *
     * @return array{reply: ?array, draft: array, context_data: array}
     */
    protected function handlePreviousDataRecallForNewBooking(
        Company $company,
        Conversation $conversation,
        string $incomingMessage,
        string $normMsg,
        array $contextData,
        array $draft,
        bool $isPreviousDataIntent
    ): array {
        $isYes = (bool) preg_match('/^(نعم|ايوه|ايوا|ايه|اي|اجل|اكيد|طبعا|صح|صحيح|تمام|موافق|طيب|اوكي|اوك|yes|ok|sure|confirm)$/ui', $normMsg);
        $isNo = (bool) preg_match('/^(لا|غيرها|مو هي|لا غير|no|nope)$/ui', $normMsg);

        if (!empty($contextData['pending_previous_data'])) {
            $pending = $contextData['pending_previous_data'];
            if ($isYes) {
                unset($contextData['pending_previous_data']);
                foreach (($pending['form_data'] ?? []) as $k => $v) {
                    if (trim((string) $v) !== '' && empty($draft['collected'][$k])) {
                        $draft['collected'][$k] = trim((string) $v);
                    }
                }
                if (empty($draft['parsed_time']) && !empty($pending['parsed_time'])) {
                    $draft['parsed_time'] = $pending['parsed_time'];
                }
                if (empty($draft['parsed_date']) && !empty($pending['parsed_date'])) {
                    try {
                        $tz = app(AppointmentBookingService::class)->getCompanyTimezone($company);
                        $candDate = Carbon::parse((string) $pending['parsed_date'], $tz)->startOfDay();
                        if ($candDate->gte(Carbon::now($tz)->startOfDay())) {
                            $draft['parsed_date'] = $candDate->toDateString();
                        }
                    } catch (\Throwable) {
                    }
                }
                $draft['updated_at'] = Carbon::now()->toIso8601String();
                $contextData['booking_draft'] = $draft;

                return ['reply' => null, 'draft' => $draft, 'context_data' => $contextData];
            }

            unset($contextData['pending_previous_data']);
            if ($isNo) {
                $draft['updated_at'] = Carbon::now()->toIso8601String();
                $contextData['booking_draft'] = $draft;
                $conversation->update(['conversation_state' => 'booking', 'context_data' => $contextData]);

                return [
                    'reply' => [
                        'reply' => 'حسناً، تفضل بكتابة بياناتك الجديدة (الاسم وبقية الحقول المطلوبة) وسأسجّلها لك فوراً.',
                        'conversation_state' => 'booking',
                        'intent' => 'booking_previous_data_declined',
                    ],
                    'draft' => $draft,
                    'context_data' => $contextData,
                ];
            }

            return ['reply' => null, 'draft' => $draft, 'context_data' => $contextData];
        }

        if ($isPreviousDataIntent) {
            $prev = $this->resolvePreviousCustomerBookingData($company, $conversation, $contextData);
            if (!$prev) {
                $conversation->update(['conversation_state' => 'booking', 'context_data' => $contextData]);

                return [
                    'reply' => [
                        'reply' => 'لم أجد بيانات سابقة محفوظة لك لدينا. يرجى تزويدي ببياناتك الآن وسأسجّلها لك فوراً.',
                        'conversation_state' => 'booking',
                        'intent' => 'booking_previous_data_not_found',
                    ],
                    'draft' => $draft,
                    'context_data' => $contextData,
                ];
            }

            $contextData['pending_previous_data'] = $prev;
            $contextData['booking_draft'] = $draft;
            $conversation->update(['conversation_state' => 'booking', 'context_data' => $contextData]);

            $lines = [];
            foreach (($prev['form_data'] ?? []) as $k => $v) {
                if (trim((string) $v) !== '') {
                    $lines[] = "• {$k}: **{$v}**";
                }
            }
            if (!empty($prev['parsed_date'])) {
                $lines[] = "• التاريخ السابق: **{$prev['parsed_date']}**";
            }
            if (!empty($prev['parsed_time'])) {
                $lines[] = "• الوقت السابق: **{$prev['parsed_time']}**";
            }

            return [
                'reply' => [
                    'reply' => "هل تقصد هذه البيانات المسجّلة لدينا مسبقاً؟\n\n"
                        . implode("\n", $lines)
                        . "\n\nأرسل **«نعم»** لتأكيد المتابعة بها، أو اكتب البيانات الجديدة التي ترغب بتعديلها.",
                    'conversation_state' => 'booking',
                    'intent' => 'booking_confirm_previous_data',
                ],
                'draft' => $draft,
                'context_data' => $contextData,
            ];
        }

        return ['reply' => null, 'draft' => $draft, 'context_data' => $contextData];
    }

    /**
     * Handle partial or full modification of an existing active appointment.
     */
    protected function handleActiveAppointmentModification(
        Company $company,
        Conversation $conversation,
        \App\Models\Appointment $existing,
        string $incomingMessage,
        string $rawTrim,
        string $normMsg,
        array $contextData,
        AppointmentBookingService $bookingService,
        string $tz,
        ?\App\Models\Message $lastBotMessage,
        bool $botOfferedModify,
        bool $isPreviousDataIntent
    ): array {
        $schema = $bookingService->refreshSheetHeaders($company);
        $customerFields = $schema['customer_fields'] ?? [];

        $isYes = (bool) preg_match('/^(نعم|ايوه|ايوا|ايه|اي|اجل|اكيد|طبعا|صح|تمام|موافق|طيب|اوكي|اوك|yes|ok|sure)$/ui', $normMsg);
        $isCancelModify = (bool) preg_match('/^(لا|تراجع|الغاء التعديل|خلاص|cancel|no)$/ui', $normMsg);

        if ($isCancelModify && !empty($contextData['booking_modify'])) {
            unset($contextData['booking_modify'], $contextData['pending_previous_data']);
            $conversation->update(['conversation_state' => 'browsing', 'context_data' => $contextData]);

            return [
                'reply' => "حسناً، تم الإبقاء على موعدك الحالي رقم **{$existing->booking_code}** دون تغيير.",
                'conversation_state' => 'browsing',
                'intent' => 'booking_modify_cancelled',
            ];
        }

        // Handle "البيانات سبق وارفقتها لك" while modifying an existing appointment
        if ($isPreviousDataIntent || !empty($contextData['pending_previous_data'])) {
            if (!empty($contextData['pending_previous_data'])) {
                $pending = $contextData['pending_previous_data'];
                unset($contextData['pending_previous_data']);
                if ($isYes) {
                    $merged = array_merge(is_array($existing->form_data) ? $existing->form_data : [], $pending['form_data'] ?? []);
                    $updateRes = $bookingService->updateAppointment(
                        $existing,
                        null,
                        $pending['parsed_time'] ?? null,
                        $merged,
                        $pending['customer_name'] ?? null
                    );
                    unset($contextData['booking_modify']);
                    $conversation->update(['conversation_state' => 'browsing', 'context_data' => $contextData]);
                    $updatedAppt = $updateRes['appointment'] ?? $existing->fresh();

                    return [
                        'reply' => "✅ **تم تحديث بيانات حجزك بنجاح!**\n\n" . implode("\n", $this->formatAppointmentDetailsLines($updatedAppt, $bookingService)),
                        'conversation_state' => 'browsing',
                        'intent' => 'appointment_modified',
                    ];
                }
                $conversation->update(['conversation_state' => 'booking', 'context_data' => $contextData]);

                return [
                    'reply' => 'حسناً، أرسل لي البيانات الجديدة التي ترغب بتعديلها على موعدك.',
                    'conversation_state' => 'booking',
                    'intent' => 'booking_modify_prompt',
                ];
            }

            $prev = $this->resolvePreviousCustomerBookingData($company, $conversation, $contextData);
            if ($prev) {
                $contextData['pending_previous_data'] = $prev;
                $contextData['booking_modify'] = ['appointment_id' => $existing->id];
                $conversation->update(['conversation_state' => 'booking', 'context_data' => $contextData]);

                $lines = [];
                foreach (($prev['form_data'] ?? []) as $k => $v) {
                    if (trim((string) $v) !== '') {
                        $lines[] = "• {$k}: **{$v}**";
                    }
                }

                return [
                    'reply' => "هل تقصد هذه البيانات المسجّلة لدينا مسبقاً؟\n\n"
                        . implode("\n", $lines)
                        . "\n\nأرسل **«نعم»** لتأكيدها على حجزك، أو اكتب ما تريد تعديله.",
                    'conversation_state' => 'booking',
                    'intent' => 'booking_confirm_previous_data',
                ];
            }
        }

        // Handle affirmative confirmation to a bot modification offer (e.g. "هل ترغب في تعديل... ليصبح المغرب بدلاً من العصر؟" -> "نعم")
        $sourceTextForExtraction = $incomingMessage;
        if ($isYes && $botOfferedModify) {
            $prevCustMsg = $conversation->messages()
                ->where('sender', 'customer')
                ->orderByDesc('id')
                ->skip(1)
                ->first();
            if ($prevCustMsg && trim((string) $prevCustMsg->message) !== '') {
                $sourceTextForExtraction = (string) $prevCustMsg->message;
            } elseif ($lastBotMessage) {
                $botText = (string) $lastBotMessage->message;
                if (preg_match('/ليصبح\s*(.+?)\s*(?:بدلاً|بدلا)/u', $botText, $bm)) {
                    $sourceTextForExtraction = $bm[1];
                } else {
                    $sourceTextForExtraction = $botText;
                }
            }
        }

        // Extract only the changed fields (partial or full)
        $cleanDraft = ['collected' => [], 'parsed_date' => null, 'parsed_time' => null, 'last_asked_field' => null];
        $extracted = $this->extractBookingFieldsFromMessage(
            $company,
            $sourceTextForExtraction,
            $customerFields,
            $cleanDraft,
            $bookingService,
            $tz
        );

        $newDate = $extracted['parsed_date'];
        $newTime = $extracted['parsed_time'];
        $changedFields = $extracted['fields'] ?? [];

        // If the customer replied with a single value while in booking_modify prompt, still support explicit single-field labels
        $hasAnyChange = $newDate !== null || $newTime !== null || !empty($changedFields);
        if (!$hasAnyChange) {
            $contextData['booking_modify'] = [
                'appointment_id' => $existing->id,
                'updated_at' => Carbon::now()->toIso8601String(),
            ];
            $conversation->update(['conversation_state' => 'booking', 'context_data' => $contextData]);

            $details = $this->formatAppointmentDetailsLines($existing, $bookingService);

            return [
                'reply' => "بالتأكيد! يمكنك تعديل حجزك الحالي جزئياً (مثل: «الوقت المغرب» أو «التاريخ بكرة» أو «الاسم ...») أو تعديل جميع البيانات معاً.\n\n"
                    . implode("\n", $details)
                    . "\n\nما هي التعديلات التي ترغب بإجرائها؟",
                'conversation_state' => 'booking',
                'intent' => 'booking_modify_prompt',
            ];
        }

        $mergedFormData = is_array($existing->form_data) ? $existing->form_data : [];
        foreach ($changedFields as $lbl => $val) {
            if (trim((string) $val) !== '') {
                $mergedFormData[$lbl] = trim((string) $val);
            }
        }

        $newCustomerName = null;
        foreach ($customerFields as $f) {
            if ($f['type'] === 'time' && $newTime !== null) {
                $mergedFormData[$f['label']] = $newTime;
            }
            if ($f['type'] === 'date' && $newDate !== null) {
                $mergedFormData[$f['label']] = $newDate->toDateString();
            }
            if ($f['type'] === 'name' && !empty($changedFields[$f['label']])) {
                $newCustomerName = trim((string) $changedFields[$f['label']]);
            }
        }

        $updateRes = $bookingService->updateAppointment(
            $existing,
            $newDate,
            $newTime,
            $mergedFormData,
            $newCustomerName
        );

        if (empty($updateRes['ok'])) {
            $reason = $updateRes['reason'] ?? '';
            if (in_array($reason, ['past_date', 'same_day_blocked', 'next_week_blocked'], true)) {
                $next = $updateRes['next_available'] ?? null;
                $suggestNote = $next ? " أقرب يوم متاح هو **{$next['arabic_day']} ({$next['date_string']})**." : '';
                $msg = match ($reason) {
                    'past_date' => "نعتذر، التاريخ المطلوب قد مضى ولا يمكن التعديل إليه.{$suggestNote}",
                    'same_day_blocked' => "نعتذر، الحجز أو التعديل لنفس اليوم مغلق حالياً.{$suggestNote}",
                    default => "نعتذر، التعديل متاح فقط لأيام العمل ضمن **الأسبوع الحالي** ولا يمكن التعديل لموعد في الأسبوع القادم.{$suggestNote}",
                };

                return [
                    'reply' => $msg,
                    'conversation_state' => 'booking',
                    'intent' => 'booking_modify_' . $reason,
                ];
            }

            if ($reason === 'day_full') {
                $next = $updateRes['next_available'] ?? null;
                $reqDateStr = $updateRes['requested_date']?->toDateString() ?? '';
                $suggestNote = $next ? " أقرب يوم متاح هو **{$next['arabic_day']} ({$next['date_string']})**." : '';

                return [
                    'reply' => "نعتذر، اليوم المطلوب ({$reqDateStr}) غير متاح أو مكتمل العدد.{$suggestNote} يرجى اختيار يوم آخر للتعديل.",
                    'conversation_state' => 'booking',
                    'intent' => 'booking_modify_day_full',
                ];
            }

            return [
                'reply' => 'تعذر تعديل الموعد حالياً، يرجى المحاولة مرة أخرى.',
                'conversation_state' => 'browsing',
                'intent' => 'booking_modify_error',
            ];
        }

        /** @var \App\Models\Appointment $updated */
        $updated = $updateRes['appointment'];
        unset($contextData['booking_modify'], $contextData['booking_draft'], $contextData['pending_previous_data']);
        $contextData['last_intent'] = 'appointment_modified';
        $contextData['last_submitted_booking'] = [
            'form_data' => $updated->form_data ?? $mergedFormData,
            'parsed_date' => $updated->appointment_date?->toDateString(),
            'parsed_time' => $updated->appointment_time,
            'customer_name' => $updated->customer_name,
        ];
        $conversation->update([
            'conversation_state' => 'browsing',
            'context_data' => $contextData,
        ]);

        return [
            'reply' => "✅ **تم تعديل حجزك بنجاح!**\n\n"
                . implode("\n", $this->formatAppointmentDetailsLines($updated, $bookingService)),
            'conversation_state' => 'browsing',
            'intent' => 'appointment_modified',
        ];
    }

    /**
     * Detect whether the customer wants to abandon an in-progress booking draft.
     */
    protected function isBookingAbandonmentMessage(string $normMsg, bool $hasSuggestedDate): bool
    {
        if (preg_match('/^(الغاء|الغي|بطلت|تراجع|لا شكرا|خلاص|وقف|توقف|انهاء|انهي|كفايه|مو لازم|ما ابي|ما ابغي|ما ابغا|مش عايز|لا اريد|cancel|stop|exit|quit|never mind)$/ui', $normMsg)) {
            return true;
        }

        if (preg_match('/(ما\s*(?:ابي|ابغي|ابغا|اريد)\s*(?:احجز|حجز|موعد)|لا\s*اريد\s*(?:الحجز|حجز|موعد)|بطلت\s*(?:احجز|الحجز)|(?:الغي|الغاء)\s*(?:الطلب|الحجز|الموعد))/ui', $normMsg)) {
            return true;
        }

        if (!$hasSuggestedDate && preg_match('/^(لا|no|nope)$/ui', $normMsg)) {
            return true;
        }

        return false;
    }

    /**
     * Check whether a normalized message is a greeting or short conversational opener.
     */
    protected function isBookingGreetingMessage(string $normMsg): bool
    {
        return (bool) preg_match(
            '/^(الو+|هلو+|اهلا|اهلين|هلا|مرحبا|السلام عليكم|سلام عليكم|سلام|صباح الخير|مساء الخير|هاي|hi|hello|hey)(?:\s+.{0,25})?$/ui',
            trim($normMsg)
        );
    }

    /**
     * Detect questions, confusion, or greetings that should escape the booking loop and be answered by the main AI.
     */
    protected function isBookingInterruptMessage(string $rawMsg, string $normMsg): bool
    {
        if (
            preg_match('/(?:الاسم|اسمي|العمر|عمري|التاريخ|اليوم|الوقت|الطلب|تفاصيل\s+الطلب|العنوان|الموضوع|التفاصيل|الاهتمام)\s*:/ui', $rawMsg)
            || preg_match('/(?:^|\s)(?:اسمي|عمري)\s+[^\s]/u', $normMsg)
        ) {
            return false;
        }

        if ($this->isBookingGreetingMessage($normMsg)) {
            return true;
        }

        if (str_contains($rawMsg, '?') || str_contains($rawMsg, '؟')) {
            return true;
        }

        return (bool) preg_match(
            '/(?:من\s+معي|من\s+انتم|من\s+انت|تبع\s+من|حق\s+ايش|حجز\s+وين|وين\s+|اين\s+|فين\s+|موقع|عنوان|كم\s+|سعر|اسعار|ايش\s+|وش\s+|شو\s+|ماهي|ما\s+هي|هل\s+|كيف\s+|متى\s+|افهمني|افهم|ما\s+فهمت|ايش\s+تقصد|ليش|لماذا|^(?:من|وين|اين|فين|ايش|وش|شو|كيف|كم)$)/ui',
            $normMsg
        );
    }

    protected function expireModuleDraftIfStale(Conversation $conversation, array &$contextData, string $draftKey): bool
    {
        if (empty($contextData[$draftKey]) || !is_array($contextData[$draftKey])) {
            return false;
        }

        $rawTs = $contextData[$draftKey]['updated_at'] ?? null;
        try {
            $ts = $rawTs ? Carbon::parse((string) $rawTs) : $conversation->last_interaction_at;
        } catch (\Throwable) {
            $ts = $conversation->last_interaction_at;
        }

        if (!$ts || $ts->lt(Carbon::now()->subMinutes(45))) {
            unset($contextData[$draftKey]);
            $conversation->update([
                'conversation_state' => 'browsing',
                'context_data' => $contextData,
            ]);

            return false;
        }

        return true;
    }

    protected function resolveKnownCustomerName(Conversation $conversation): ?string
    {
        $name = trim((string) ($conversation->customer_name ?? ''));
        if ($name === '' || preg_match('/^(عميل واتساب|عميل انستقرام|عميل ماسنجر|محاكي|test)/ui', $name)) {
            return null;
        }

        return $name;
    }

    /**
     * Capture customer satisfaction rating (1-5) when awaiting feedback for this conversation.
     *
     * @return array{reply: string, conversation_state: string, intent: string}|null
     */
    protected function handleFeedbackFlowIfActive(
        Company $company,
        Conversation $conversation,
        string $incomingMessage
    ): ?array {
        $contextData = is_array($conversation->context_data) ? $conversation->context_data : [];
        $feedbackId = (int) ($contextData['pending_feedback_id'] ?? 0);
        if ($feedbackId <= 0) {
            return null;
        }

        $requestedAt = $contextData['pending_feedback_at'] ?? null;
        if (is_string($requestedAt)) {
            try {
                if (Carbon::parse($requestedAt)->lt(Carbon::now()->subHours(24))) {
                    unset($contextData['pending_feedback_id'], $contextData['pending_feedback_at']);
                    $conversation->update(['conversation_state' => 'browsing', 'context_data' => $contextData]);

                    return null;
                }
            } catch (\Throwable) {
                // ignore invalid date
            }
        }

        $feedback = CustomerFeedback::where('company_id', $company->id)->find($feedbackId);
        if (!$feedback || $feedback->submitted_at !== null) {
            unset($contextData['pending_feedback_id'], $contextData['pending_feedback_at']);
            $conversation->update(['conversation_state' => 'browsing', 'context_data' => $contextData]);

            return null;
        }

        $rawTrim = trim($incomingMessage);
        $asciiTrim = strtr($rawTrim, ['٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9']);
        $normMsg = $this->normalizeArabic($asciiTrim);

        $rating = null;
        $comment = null;

        if (preg_match('/^(?:تقييم(?:ي)?\s*[:\-]?\s*)?([1-5])(?:\s*\/\s*5|\s*من\s*5|\s*نجوم)?(?:\s*[-:،]?\s*(.+))?$/us', $asciiTrim, $m)) {
            $rating = (int) $m[1];
            $extra = trim((string) ($m[2] ?? ''));
            $comment = $extra !== '' ? $extra : null;
        } elseif (substr_count($rawTrim, '⭐') >= 1 && substr_count($rawTrim, '⭐') <= 5) {
            $rating = substr_count($rawTrim, '⭐');
            $extra = trim(str_replace('⭐', '', $rawTrim));
            $comment = $extra !== '' ? $extra : null;
        } elseif (preg_match('/\b([1-5])\s*(?:\/\s*5|من\s*5|نجوم|نجمة)\b/u', $asciiTrim, $m)) {
            $rating = (int) $m[1];
            $comment = $rawTrim;
        } elseif (preg_match('/^(ممتاز|رائع|روعه|بطل|فخم|مبدع|excellent|amazing|great)\b/ui', $normMsg)) {
            $rating = 5;
            $comment = $rawTrim;
        } elseif (preg_match('/^(جيد جدا|كويس جدا|حلو|very good)\b/ui', $normMsg)) {
            $rating = 4;
            $comment = $rawTrim;
        } elseif (preg_match('/^(جيد|مقبول|لا باس|عادي|ok|good)\b/ui', $normMsg)) {
            $rating = 3;
            $comment = $rawTrim;
        } elseif (preg_match('/^(سيئ|ضعيف|ما عجبني|ممتعض|bad|poor|terrible)\b/ui', $normMsg)) {
            $rating = 1;
            $comment = $rawTrim;
        }

        if ($rating === null) {
            unset($contextData['pending_feedback_id'], $contextData['pending_feedback_at']);
            $conversation->update(['conversation_state' => 'browsing', 'context_data' => $contextData]);

            return null;
        }

        $settings = is_array($company->settings) ? $company->settings : [];
        $minGoogle = max(1, min(5, (int) ($settings['feedback_min_rating_for_google'] ?? 4)));
        $googleUrl = trim((string) ($settings['feedback_google_review_url'] ?? $company->google_maps_url ?? ''));

        unset($contextData['pending_feedback_id'], $contextData['pending_feedback_at']);
        $contextData['last_intent'] = 'feedback_submitted';
        $conversation->update([
            'conversation_state' => 'browsing',
            'context_data' => $contextData,
        ]);

        if ($rating >= $minGoogle) {
            $feedback->update([
                'rating' => $rating,
                'comment' => $comment,
                'status' => 'submitted',
                'google_review_sent' => $googleUrl !== '',
                'submitted_at' => Carbon::now(),
            ]);

            $reply = "شكراً جزيلاً على تقييمك الرائع ({$rating}/5) لـ **{$company->name}**! 💚\nسعدنا جداً بخدمتك.";
            if ($googleUrl !== '') {
                $reply .= "\n\n⭐ يسعدنا جداً مشاركة تقييمك على خرائط قوقل لدعمنا:\n{$googleUrl}";
            }

            return [
                'reply' => $reply,
                'conversation_state' => 'browsing',
                'intent' => 'feedback_positive',
            ];
        }

        $feedback->update([
            'rating' => $rating,
            'comment' => $comment,
            'status' => 'alerted',
            'google_review_sent' => false,
            'submitted_at' => Carbon::now(),
        ]);

        $custLabel = $feedback->customer_name ?: $feedback->customer_phone;
        SystemNotification::create([
            'company_id' => $company->id,
            'title' => "⚠️ تنبيه تقييم منخفض ({$rating}/5)",
            'message' => "قيّم العميل ({$custLabel} - {$feedback->customer_phone}) تجربته بـ {$rating}/5."
                . ($feedback->reference_code ? " مرجع: {$feedback->reference_code}." : '')
                . ($comment ? " الملاحظة: \"{$comment}\"" : ''),
            'type' => 'warning',
        ]);

        return [
            'reply' => "نقدّر صراحتك ونعتذر إذا لم تكن التجربة على المستوى المطلوب (تقييمك {$rating}/5).\nتم رفع ملاحظتك فوراً لإدارة **{$company->name}** للمتابعة والتواصل معك وتحسين الخدمة.",
            'conversation_state' => 'browsing',
            'intent' => 'feedback_alerted',
        ];
    }

    /**
     * Format enabled catalog products/services for prompts and local lookup.
     */
    protected function buildCatalogPromptSection(Company $company): string
    {
        if (!$company->hasModule('catalog')) {
            return '';
        }

        $items = CatalogItem::where('company_id', $company->id)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->limit(60)
            ->get();

        if ($items->isEmpty()) {
            return '';
        }

        $customFieldLabels = [];
        foreach (\App\Support\CatalogSettings::customFields($company) as $cf) {
            $customFieldLabels[$cf['key']] = $cf['label'];
        }

        $lines = ["\n--- كتالوج المنتجات والخدمات والأسعار المعتمد ---"];
        foreach ($items as $item) {
            $cat = $item->category ? "[{$item->category}] " : '';
            $avail = $item->isInStock()
                ? ('متوفر' . ($item->stock_quantity !== null ? " - مخزون: {$item->stock_quantity}" : ''))
                : 'نفد من المخزون / غير متوفر حالياً';
            $price = rtrim(rtrim(number_format((float) $item->price, 2, '.', ''), '0'), '.');
            $desc = $item->description ? " — {$item->description}" : '';
            $extraParts = [];
            if (is_array($item->variants)) {
                if (!empty($item->variants['colors'])) {
                    $extraParts[] = 'الألوان: ' . implode('، ', (array) $item->variants['colors']);
                }
                if (!empty($item->variants['sizes'])) {
                    $extraParts[] = 'المقاسات: ' . implode('، ', (array) $item->variants['sizes']);
                }
            }
            if (is_array($item->extra_fields)) {
                foreach ($item->extra_fields as $ek => $ev) {
                    if (trim((string) $ev) !== '') {
                        $elbl = $customFieldLabels[$ek] ?? $ek;
                        $extraParts[] = "{$elbl}: {$ev}";
                    }
                }
            }
            $extraStr = !empty($extraParts) ? ' (' . implode(' | ', $extraParts) . ')' : '';
            $lines[] = "- {$cat}{$item->name}: {$price} {$item->currency} ({$avail}){$extraStr}{$desc}";
        }

        return implode("\n", $lines);
    }

    /**
     * Estimate order total from matched catalog items and quantities in customer's items description.
     *
     * @return array{total: float|null, currency: string, matched: string[]}
     */
    protected function estimateOrderTotalFromCatalog(Company $company, string $itemsText): array
    {
        if (!$company->hasModule('catalog')) {
            return ['total' => null, 'currency' => 'ر.س', 'matched' => []];
        }

        $items = CatalogItem::where('company_id', $company->id)
            ->where('is_available', true)
            ->get();

        if ($items->isEmpty()) {
            return ['total' => null, 'currency' => 'ر.س', 'matched' => []];
        }

        $ascii = strtr($itemsText, ['٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9']);
        $normText = $this->normalizeArabic($ascii);

        $sorted = $items->sortByDesc(fn(CatalogItem $it) => mb_strlen($this->normalizeArabic($it->name)));

        $total = 0.0;
        $currency = (string) ($items->first()?->currency ?: 'ر.س');
        $matched = [];
        $workingNorm = $normText;

        foreach ($sorted as $item) {
            $normName = trim($this->normalizeArabic($item->name));
            if ($normName === '' || mb_strlen($normName) < 2) {
                continue;
            }

            if (mb_strpos($workingNorm, $normName) !== false) {
                $qty = 1;
                $escaped = preg_quote($normName, '/');
                if (preg_match('/(\d{1,3})\s*(?:x|×|حبه|حبات|علبه|علب|قطعه|قطع|عدد)?\s*' . $escaped . '/u', $workingNorm, $m)) {
                    $qty = max(1, (int) $m[1]);
                } elseif (preg_match('/' . $escaped . '\s*(?:عدد|كميه|x|×|:)?\s*(\d{1,3})/u', $workingNorm, $m)) {
                    $qty = max(1, (int) $m[1]);
                }

                $total += ((float) $item->price) * $qty;
                $currency = $item->currency ?: $currency;
                if (!isset($primaryItemId)) {
                    $primaryItemId = $item->id;
                    $primaryQuantity = $qty;
                }
                $matched[] = "{$item->name} × {$qty}";
                $workingNorm = str_replace($normName, ' ', $workingNorm);
            }
        }

        if (empty($matched)) {
            return ['total' => null, 'currency' => $currency, 'matched' => [], 'primary_item_id' => null, 'primary_quantity' => 1];
        }

        return [
            'total' => round($total, 2),
            'currency' => $currency,
            'matched' => $matched,
            'primary_item_id' => $primaryItemId ?? null,
            'primary_quantity' => $primaryQuantity ?? 1,
        ];
    }

    /**
     * Handle Instagram/Store product-specific inquiries: quick replies, linked post/story lookups,
     * multi-item cart additions, catalog Carousel browsing, out-of-stock alternatives, and Gemini Vision matching.
     */
    protected function handleInstagramProductInquiryIfActive(
        Company $company,
        Conversation $conversation,
        string $incomingMessage,
        string $channel,
        ?array $mediaAttachment = null,
        ?array $channelContext = null
    ): ?array {
        $rawTrim = trim($incomingMessage);
        $normMsg = $this->normalizeArabic($rawTrim);
        $contextData = is_array($conversation->context_data) ? $conversation->context_data : [];

        // 1. Quick-reply: customer clicked "المقاسات والألوان"
        if (preg_match('/^VARIANTS_ITEM:(\d+)$/', $rawTrim, $vm)) {
            $item = CatalogItem::where('company_id', $company->id)->find((int) $vm[1]);
            if ($item) {
                return $this->buildCatalogItemDetailsReply($company, $conversation, $contextData, $item, true);
            }
        }

        // 1b. Quick-reply: "أضف للسلة" -> add item into structured multi-item cart and offer Cross-Sell
        if (preg_match('/^ADD_TO_CART:(\d+)$/', $rawTrim, $cm) && $company->hasModule('orders')) {
            $item = CatalogItem::where('company_id', $company->id)->find((int) $cm[1]);
            if ($item) {
                if (!$item->isInStock()) {
                    return $this->buildOutOfStockAlternativesReply($company, $item);
                }

                $this->expireModuleDraftIfStale($conversation, $contextData, 'order_draft');
                $draft = is_array($contextData['order_draft'] ?? null) ? $contextData['order_draft'] : $this->makeFreshOrderDraft($conversation, $channelContext);
                $draft['cart'] = $this->upsertCartItems($draft['cart'] ?? [], [$this->buildCartItemEntry(
                    $item,
                    1,
                    null,
                    $contextData['active_instagram_post_id'] ?? ($channelContext['instagram_post_id'] ?? null),
                    $contextData['active_instagram_media_id'] ?? ($channelContext['instagram_media_id'] ?? null)
                )]);
                $this->syncCartDraftState($draft, $company);

                $variants = is_array($item->variants) ? $item->variants : [];
                $variantList = array_filter([
                    !empty($variants['colors']) ? 'الألوان: ' . implode('، ', (array) $variants['colors']) : null,
                    !empty($variants['sizes']) ? 'المقاسات: ' . implode('، ', (array) $variants['sizes']) : null,
                ]);
                if (!empty($variantList)) {
                    $draft['last_asked'] = 'variant_choice';
                    $draft['pending_variant_item_id'] = $item->id;
                } else {
                    $draft['last_asked'] = null;
                    unset($draft['pending_variant_item_id']);
                }

                $draft['updated_at'] = Carbon::now()->toIso8601String();
                $contextData['active_catalog_item_id'] = $item->id;
                $contextData['order_draft'] = $draft;
                $conversation->update(['conversation_state' => 'ordering', 'context_data' => $contextData]);

                $cartBlock = $this->formatCartSummaryBlock($draft['cart'], $item->currency ?: 'ر.س');
                $crossSell = $this->findCrossSellRecommendations($company, $draft['cart'], 2);

                $lines = [
                    "🛒 تمت إضافة **{$item->name}** إلى سلتك!",
                    '',
                    $cartBlock,
                ];
                if (!empty($variantList)) {
                    $lines[] = "\n🎨 الخيارات المتوفرة لـ ({$item->name}): " . implode(' | ', $variantList) . "\nأرسل اللون/المقاس المطلوب، أو أضف منتجات أخرى:";
                }
                if ($crossSell->isNotEmpty()) {
                    $lines[] = "\n✨ **أكمل طلبك مع:**";
                    foreach ($crossSell as $rec) {
                        $recPrice = $this->formatPriceNumber($rec->price);
                        $lines[] = "• **{$rec->name}** — {$recPrice} {$rec->currency}";
                    }
                }
                $lines[] = "\nأرسل **«أضف [اسم المنتج]»** لإضافة صنف آخر، أو أرسل **«إتمام الطلب»** للمتابعة.";

                return [
                    'reply' => implode("\n", $lines),
                    'conversation_state' => 'ordering',
                    'intent' => 'order_cart_updated',
                    'instagram_quick_replies' => [
                        ['title' => 'إتمام الطلب ✅', 'payload' => 'CHECKOUT_CART'],
                        ['title' => 'إضافة منتج آخر ➕', 'payload' => 'ADD_ANOTHER_ITEM'],
                        ['title' => 'عرض السلة 🛒', 'payload' => 'VIEW_CART'],
                    ],
                ];
            }
        }

        // 2. Quick-reply: customer clicked "اطلب الآن" -> seed order_draft if orders enabled
        if (preg_match('/^ORDER_ITEM:(\d+)$/', $rawTrim, $om)) {
            $item = CatalogItem::where('company_id', $company->id)->find((int) $om[1]);
            if ($item && $company->hasModule('orders')) {
                if (!$item->isInStock()) {
                    return $this->buildOutOfStockAlternativesReply($company, $item);
                }

                $contextData['active_catalog_item_id'] = $item->id;
                $draft = $this->makeFreshOrderDraft($conversation, $channelContext);
                $draft['cart'] = [$this->buildCartItemEntry(
                    $item,
                    1,
                    null,
                    $contextData['active_instagram_post_id'] ?? ($channelContext['instagram_post_id'] ?? null),
                    $contextData['active_instagram_media_id'] ?? ($channelContext['instagram_media_id'] ?? null)
                )];
                $this->syncCartDraftState($draft, $company);

                $variants = is_array($item->variants) ? $item->variants : [];
                $variantList = array_filter([
                    !empty($variants['colors']) ? 'الألوان: ' . implode('، ', (array) $variants['colors']) : null,
                    !empty($variants['sizes']) ? 'المقاسات: ' . implode('، ', (array) $variants['sizes']) : null,
                ]);
                if (!empty($variantList)) {
                    $draft['last_asked'] = 'variant_choice';
                    $draft['pending_variant_item_id'] = $item->id;
                    $contextData['order_draft'] = $draft;
                    $conversation->update(['conversation_state' => 'ordering', 'context_data' => $contextData]);

                    return [
                        'reply' => "رائع! اخترت **{$item->name}** 🛍️\n"
                            . "• الخيارات المتوفرة — " . implode(' | ', $variantList) . "\n\n"
                            . "يرجى إرسال **اللون / المقاس المطلوب** (أو اكتب أي خيار مع اسمك وعنوان التوصيل، ويمكنك قول «أضف [منتج]» لإضافة أصناف أخرى):",
                        'conversation_state' => 'ordering',
                        'intent' => 'order_selecting_variant',
                    ];
                }

                $orderConfig = OrderSettings::forCompany($company);
                $missingRequired = array_values(array_filter(
                    $orderConfig['fields'],
                    fn ($f) => ($f['required'] ?? true) && trim((string) ($draft['values'][$f['key']] ?? '')) === ''
                ));
                $nextField = $missingRequired[0] ?? ['key' => 'address', 'label' => 'العنوان أو حي التوصيل', 'prompt' => ''];
                $draft['last_asked'] = $nextField['key'];
                $contextData['order_draft'] = $draft;
                $conversation->update(['conversation_state' => 'ordering', 'context_data' => $contextData]);

                return [
                    'reply' => "تم اختيار **{$item->name}** في سلة طلبك! 🛒\nيرجى تزويدي بـ **{$nextField['label']}** للمتابعة (أو أرسل «أضف [اسم المنتج]» لإضافة صنف آخر).",
                    'conversation_state' => 'ordering',
                    'intent' => 'order_collecting',
                ];
            }
        }

        // 3. Screenshot / Visual Product Search on Instagram or Stores
        if ($mediaAttachment !== null && ($mediaAttachment['purpose'] ?? '') === 'product_inquiry') {
            $visionItem = $this->matchCatalogItemFromImage($company, $mediaAttachment);
            if ($visionItem) {
                $contextData['active_catalog_item_id'] = $visionItem->id;
                $conversation->update(['context_data' => $contextData]);
                return $this->buildCatalogItemDetailsReply($company, $conversation, $contextData, $visionItem, true, '📸 تعرّفنا على هذا المنتج من الصورة:');
            }
        }

        // 4. Full-catalog / storefront browsing takes priority over any previously viewed single product!
        $wantsStoreLinkOrCatalog = trim($incomingMessage) === 'BROWSE_CATALOG'
            || (bool) preg_match('/(رابط\s*(?:ال)?متجر|رابط\s*(?:ال)?كتالوج|رابط\s*(?:ال)?كاتلوج|رابط\s*(?:ال)?طلب|موقع\s*(?:ال)?متجر|تصفح\s*(?:ال)?منتجات|عرض\s*(?:ال)?كتالوج|عرض\s*(?:ال)?كاتلوج|عرض\s*(?:كل\s*)?(?:ال)?منتجات|كل\s*(?:ال)?منتجات|اعرض\s*(?:لي\s*)?(?:ال)?كتالوج|اعرض\s*(?:لي\s*)?(?:ال)?كاتلوج|اعرض\s*(?:لي\s*)?(?:ال)?منتجات|قائمه\s*(?:ال)?اسعار|قائمه\s*(?:ال)?منتجات|وش\s*عندكم(?:\s*منتجات)?|ايش\s*عندكم(?:\s*منتجات)?|عندكم\s*اكواب|ما\s*هي\s*(?:ال)?(?:منتجات|خدمات|منتجاتكم|خدماتكم)|ماهي\s*(?:ال)?(?:منتجات|خدمات|منتجاتكم|خدماتكم)|وش\s*(?:ال)?(?:خدمات|منتجات)(?:كم)?|ايش\s*(?:ال)?(?:خدمات|منتجات)(?:كم)?|^(?:ال)?(?:كتالوج|كاتلوج|منتجات|منتجاتكم|خدمات|خدماتكم|اسعار|الاسعار)[\s📋🛍️!؟?]*$)/ui', $normMsg);
        if ($wantsStoreLinkOrCatalog && empty($contextData['order_draft']) && !$this->isOrderTriggerMessage($normMsg)) {
            unset($contextData['active_catalog_item_id']);
            return $this->buildCatalogBrowseResponse($company, $normMsg, $channel, false, $conversation, $contextData);
        }

        // 5. Linked Post Comment, Story Reply, Share, or follow-up inquiry referencing active catalog item
        $activeItemId = $channelContext['catalog_item_id'] ?? $contextData['active_catalog_item_id'] ?? null;
        $isDirectSource = in_array(($channelContext['source'] ?? ''), ['instagram_comment', 'instagram_story_reply', 'instagram_share', 'buffer_comment'], true);
        $isPriceOrStockQuery = (bool) preg_match('/(بكم|كم\s*(?:ال)?سعر|السعر|الاسعار|الأسعار|سعر|تفاصيل|متوفر|باقي|كم\s*باقي|الوان|ألوان|مقاس|مقاسات|عروض|خصم|تخفيض|معلومات|هذا\s*المنتج|هذا\s*الصنف)/u', $normMsg);
        $isGeneralCatalogPriceQuery = (bool) preg_match('/^(?:السلام\s*عليكم\s*)?(?:بكم(?:\s*السعر)?|كم\s*(?:ال)?سعر|السعر|الاسعار|الأسعار|تفاصيل|التفاصيل|كم|بكم\s*الاكواب|بكم\s*المنتجات|اسعاركم|أسعاركم)[\s؟?؟!]*$/u', $normMsg);

        $alreadyShowedThisCard = ($contextData['last_intent'] ?? '') === 'catalog_product_info'
            && (int) ($contextData['active_catalog_item_id'] ?? 0) === (int) $activeItemId;
        if ($activeItemId && ($isDirectSource || (!$alreadyShowedThisCard && $isPriceOrStockQuery && !$isGeneralCatalogPriceQuery && !$this->isOrderTriggerMessage($normMsg)))) {
            $item = CatalogItem::where('company_id', $company->id)->find((int) $activeItemId);
            if ($item) {
                return $this->buildCatalogItemDetailsReply($company, $conversation, $contextData, $item, $channel === 'instagram');
            }
        }

        // 6. Specific product mention (exact, partial/fuzzy, or catalog number) + price/availability/details OR browsing selection
        $listedIds = is_array($contextData['last_catalog_list_ids'] ?? null) ? $contextData['last_catalog_list_ids'] : null;
        if (empty($contextData['order_draft']) && !$this->isOrderTriggerMessage($normMsg)) {
            $parsedBrowse = $this->parseCatalogCartItemsFromText($company, trim($incomingMessage), null, null, $listedIds);
            if (!empty($parsedBrowse['items']) && count($parsedBrowse['items']) === 1) {
                $matchedItem = CatalogItem::where('company_id', $company->id)->find((int) $parsedBrowse['items'][0]['catalog_item_id']);
                if ($matchedItem) {
                    $contextData['active_catalog_item_id'] = $matchedItem->id;
                    $conversation->update(['context_data' => $contextData]);
                    return $this->buildCatalogItemDetailsReply($company, $conversation, $contextData, $matchedItem, $channel === 'instagram');
                }
            } elseif (!empty($parsedBrowse['out_of_stock']) && empty($parsedBrowse['items'])) {
                return $this->buildOutOfStockAlternativesReply($company, $parsedBrowse['out_of_stock'][0]);
            }
        }

        // 7. General price/comment inquiry without a specific product -> show FULL catalog
        $isCommentWithoutLinkedProduct = $isDirectSource && !$activeItemId && ($channelContext['source'] ?? '') !== 'buffer_comment';
        if (($isGeneralCatalogPriceQuery || $isCommentWithoutLinkedProduct) && empty($contextData['order_draft']) && !$this->isOrderTriggerMessage($normMsg)) {
            return $this->buildCatalogBrowseResponse($company, $normMsg, $channel, false, $conversation, $contextData, $isCommentWithoutLinkedProduct ? 'أهلاً بك! 🌷 وصلنا تعليقك على منشورنا — إليك كامل منتجاتنا وأسعارنا الحالية:' : null);
        }

        return null;
    }

    protected function isOrderTriggerMessage(string $normMsg): bool
    {
        return (bool) preg_match('/(ابغي اطلب|ابغا اطلب|ابي اطلب|اريد اطلب|اريد طلب|اطلب منكم|طلب شراء|اريد شراء|ابغي اشتري|ابغا اشتري|سجل لي طلب|سجل طلب|توصيل طلب|ممكن اطلب|تاخذ طلبي|خذ طلبي|سوي لي طلب|سويلي طلب|اعمل لي طلب|اريد ان تكتب|اريد ان تطبع|تكتب اسمي|تطبع اسمي|place order|i want to order)/ui', $normMsg);
    }

    protected function buildOutOfStockAlternativesReply(Company $company, CatalogItem $item): array
    {
        $alternatives = CatalogItem::where('company_id', $company->id)
            ->where('id', '!=', $item->id)
            ->where('is_available', true)
            ->where(function ($q) {
                $q->whereNull('stock_quantity')->orWhere('stock_quantity', '>', 0);
            })
            ->when($item->category, fn ($q) => $q->where('category', $item->category))
            ->limit(3)
            ->get();

        $msg = "نعتذر منك، منتج **{$item->name}** نفدت كميته حالياً 😔.";
        if ($alternatives->isNotEmpty()) {
            $lines = $alternatives->map(function (CatalogItem $alt) {
                $p = rtrim(rtrim(number_format((float) $alt->price, 2, '.', ''), '0'), '.');
                return "• **{$alt->name}** — {$p} {$alt->currency}";
            })->implode("\n");
            $msg .= "\n\n✨ إليك بدائل متوفرة حالياً قد تناسبك:\n{$lines}\n\nأرسل اسم المنتج الذي يناسبك أو اكتب «أبغى أطلب» وسنجهزه لك!";
        }

        return [
            'reply' => $msg,
            'conversation_state' => 'browsing',
            'intent' => 'catalog_out_of_stock',
        ];
    }

    protected function buildCatalogItemDetailsReply(
        Company $company,
        Conversation $conversation,
        array $contextData,
        CatalogItem $item,
        bool $attachCard = false,
        ?string $leadIn = null
    ): array {
        if (!$item->isInStock()) {
            return $this->buildOutOfStockAlternativesReply($company, $item);
        }

        $price = rtrim(rtrim(number_format((float) $item->price, 2, '.', ''), '0'), '.');
        $lines = [];
        if ($leadIn) {
            $lines[] = $leadIn;
        }
        $lines[] = "🛍️ **{$item->name}**";
        $lines[] = "• السعر: **{$price} {$item->currency}**";
        if ($item->stock_quantity !== null) {
            $lines[] = "• المتوفر بالمخزون: **{$item->stock_quantity} قطعة**";
        } else {
            $lines[] = "• الحالة: **متوفر للطلب الآن ✅**";
        }
        if (is_array($item->variants)) {
            if (!empty($item->variants['colors'])) {
                $lines[] = '• الألوان المتاحة: ' . implode('، ', (array) $item->variants['colors']);
            }
            if (!empty($item->variants['sizes'])) {
                $lines[] = '• المقاسات المتاحة: ' . implode('، ', (array) $item->variants['sizes']);
            }
        }
        if (is_array($item->extra_fields) && !empty($item->extra_fields)) {
            $customLabels = [];
            foreach (\App\Support\CatalogSettings::customFields($company) as $cf) {
                $customLabels[$cf['key']] = $cf['label'];
            }
            foreach ($item->extra_fields as $ek => $ev) {
                if (trim((string) $ev) !== '') {
                    $elbl = $customLabels[$ek] ?? $ek;
                    $lines[] = "• {$elbl}: {$ev}";
                }
            }
        }
        if ($item->description) {
            $lines[] = "• الوصف: {$item->description}";
        }
        $lines[] = "\n🛒 للإضافة إلى سلتك اضغط **«أضف للسلة 🛒»** أو اكتب **«نعم»** (ولطلب كمية اكتب مثلاً: **أبغى 2 {$item->name}**).";

        $contextData['active_catalog_item_id'] = $item->id;
        $conversation->update(['context_data' => $contextData]);

        return [
            'reply' => implode("\n", $lines),
            'conversation_state' => 'browsing',
            'intent' => 'catalog_product_info',
            'instagram_product_card_item_id' => $attachCard ? $item->id : null,
            'instagram_quick_replies' => $attachCard ? [
                ['title' => 'أضف للسلة 🛒', 'payload' => "ADD_ITEM:{$item->id}"],
                ['title' => 'عرض الكتالوج 📋', 'payload' => 'BROWSE_CATALOG'],
                ['title' => 'عرض السلة 🛒', 'payload' => 'VIEW_CART'],
            ] : null,
        ];
    }

    protected function matchCatalogItemFromImage(Company $company, array $mediaAttachment): ?CatalogItem
    {
        $items = CatalogItem::where('company_id', $company->id)->orderBy('sort_order')->limit(40)->get();
        if ($items->isEmpty()) {
            return null;
        }

        $geminiKey = trim((string) ($this->resolveApiKey('GEMINI_API_KEY', $company->settings['gemini_api_key'] ?? null) ?? ''));
        if ($geminiKey === '') {
            return null;
        }

        $base64 = $mediaAttachment['base64'] ?? null;
        $mime = $mediaAttachment['mime'] ?? 'image/jpeg';
        if (empty($base64) && !empty($mediaAttachment['path']) && Storage::disk('local')->exists($mediaAttachment['path'])) {
            $base64 = base64_encode((string) Storage::disk('local')->get($mediaAttachment['path']));
        }
        if (empty($base64)) {
            return null;
        }

        $catalogList = $items->map(fn (CatalogItem $it) => "ID={$it->id}: {$it->name} ({$it->category}) - {$it->description}")->implode("\n");
        $prompt = "انظر إلى صورة المنتج المرفقة وطابقها مع أقرب منتج في قائمة المتجر التالية.\n"
            . "أجب بـ JSON فقط بالشكل: {\"catalog_item_id\": <number|null>}\n\n"
            . $catalogList;

        $visionModel = $company->settings['gemini_model'] ?? 'models/gemini-flash-lite-latest';
        if (!str_starts_with($visionModel, 'models/')) {
            $visionModel = 'models/' . $visionModel;
        }

        try {
            $resp = Http::timeout(10)->connectTimeout(3.0)->post(
                "https://generativelanguage.googleapis.com/v1beta/{$visionModel}:generateContent?key={$geminiKey}",
                [
                    'contents' => [[
                        'parts' => [
                            ['text' => $prompt],
                            ['inline_data' => ['mime_type' => $mime, 'data' => $base64]],
                        ],
                    ]],
                    'generationConfig' => ['temperature' => 0.1, 'maxOutputTokens' => 80],
                ]
            );
            if ($resp->successful()) {
                $rawText = (string) data_get($resp->json(), 'candidates.0.content.parts.0.text', '');
                if (preg_match('/\{[^}]*\}/u', $rawText, $jm)) {
                    $decoded = json_decode($jm[0], true);
                    $id = (int) ($decoded['catalog_item_id'] ?? 0);
                    if ($id > 0) {
                        return $items->firstWhere('id', $id);
                    }
                }
            }
        } catch (\Throwable $e) {
            Log::warning('Gemini product vision match failed: ' . $e->getMessage());
        }

        return null;
    }

    /**
     * Coordinate automated order intake & order status tracking when the `orders` module is enabled.
     *
     * @return array{reply: string, conversation_state: string, intent: string}|null
     */
    protected function formatPriceNumber(float $price): string
    {
        return rtrim(rtrim(number_format($price, 2, '.', ''), '0'), '.');
    }

    protected function buildStorefrontUrl(Company $company): ?string
    {
        $slug = trim((string) ($company->slug ?? ''));
        if ($slug === '') {
            return null;
        }
        $base = rtrim((string) (env('FRONTEND_URL') ?: config('app.url') ?: url('/')), '/');
        return "{$base}/store/{$slug}";
    }

    protected function makeFreshOrderDraft(Conversation $conversation, ?array $channelContext = null, string $channel = 'whatsapp'): array
    {
        $ctx = is_array($conversation->context_data) ? $conversation->context_data : [];
        $knownName = $this->resolveKnownCustomerName($conversation);
        // On Instagram/Messenger, do NOT auto-fill @username handles as customer's real full name
        if (is_string($knownName) && (str_starts_with(trim($knownName), '@') || in_array(mb_strtolower(trim($knownName)), ['عميل', 'عميل تجريبي', 'عميل إنستقرام', 'عميل ماسنجر تجريبي'], true))) {
            $knownName = null;
        }

        return [
            'values' => [],
            'cart' => [],
            'name' => $knownName,
            'items' => null,
            'address' => null,
            'last_asked' => null,
            'asked_overview' => false,
            'missed_turns' => 0,
            'source' => $channelContext['source'] ?? $channel,
            'instagram_post_id' => $channelContext['instagram_post_id'] ?? ($ctx['active_instagram_post_id'] ?? null),
            'instagram_media_id' => $channelContext['instagram_media_id'] ?? ($ctx['active_instagram_media_id'] ?? null),
            'updated_at' => Carbon::now()->toIso8601String(),
        ];
    }

    protected function buildCartItemEntry(
        CatalogItem $item,
        int $qty = 1,
        ?string $variantChoice = null,
        ?int $postId = null,
        ?string $mediaId = null
    ): array {
        $qty = max(1, $qty);
        $unitPrice = round((float) $item->price, 2);
        return [
            'catalog_item_id' => $item->id,
            'name' => $item->name,
            'sku' => $item->sku,
            'category' => $item->category,
            'unit_price' => $unitPrice,
            'quantity' => $qty,
            'subtotal' => round($unitPrice * $qty, 2),
            'variant_choice' => $variantChoice ? trim($variantChoice) : null,
            'currency' => $item->currency ?: 'ر.س',
            'instagram_post_id' => $postId,
            'instagram_media_id' => $mediaId,
        ];
    }

    protected function upsertCartItems(array $cart, array $newEntries): array
    {
        foreach ($newEntries as $entry) {
            if (!is_array($entry) || empty($entry['catalog_item_id'])) {
                continue;
            }
            $merged = false;
            $newVar = mb_strtolower(trim((string) ($entry['variant_choice'] ?? '')));
            foreach ($cart as $idx => $existing) {
                if ((int) ($existing['catalog_item_id'] ?? 0) === (int) $entry['catalog_item_id']) {
                    $exVar = mb_strtolower(trim((string) ($existing['variant_choice'] ?? '')));
                    if ($exVar === $newVar || ($exVar === '' && $newVar !== '')) {
                        $cart[$idx]['quantity'] = max(1, (int) $existing['quantity'] + (int) ($entry['quantity'] ?? 1));
                        if ($exVar === '' && $newVar !== '') {
                            $cart[$idx]['variant_choice'] = $entry['variant_choice'];
                        }
                        if (empty($cart[$idx]['instagram_post_id']) && !empty($entry['instagram_post_id'])) {
                            $cart[$idx]['instagram_post_id'] = $entry['instagram_post_id'];
                            $cart[$idx]['instagram_media_id'] = $entry['instagram_media_id'] ?? null;
                        }
                        $cart[$idx]['subtotal'] = round((float) $cart[$idx]['unit_price'] * (int) $cart[$idx]['quantity'], 2);
                        $merged = true;
                        break;
                    }
                }
            }
            if (!$merged) {
                $cart[] = $entry;
            }
        }
        return array_values($cart);
    }

    protected function syncCartDraftState(array &$draft, Company $company): void
    {
        $cart = is_array($draft['cart'] ?? null) ? array_values($draft['cart']) : [];
        if (empty($cart)) {
            $draft['catalog_item_id'] = null;
            $draft['quantity'] = 1;
            return;
        }

        $parts = [];
        $totalQty = 0;
        foreach ($cart as $ci) {
            $varNote = !empty($ci['variant_choice']) ? " ({$ci['variant_choice']})" : '';
            $q = max(1, (int) ($ci['quantity'] ?? 1));
            $parts[] = "{$ci['name']}{$varNote} × {$q}";
            $totalQty += $q;
        }

        $summary = implode(' + ', $parts);
        $draft['values']['items'] = $summary;
        $draft['items'] = $summary;
        $draft['catalog_item_id'] = (int) ($cart[0]['catalog_item_id'] ?? 0) ?: null;
        $draft['quantity'] = $totalQty;
        $draft['variant_choice'] = $cart[0]['variant_choice'] ?? ($draft['variant_choice'] ?? null);
        if (empty($draft['instagram_post_id']) && !empty($cart[0]['instagram_post_id'])) {
            $draft['instagram_post_id'] = $cart[0]['instagram_post_id'];
            $draft['instagram_media_id'] = $cart[0]['instagram_media_id'] ?? null;
        }
    }

    /**
     * Extract all matching catalog items, quantities, SKUs, and inline variants from customer message.
     *
     * @return array{items: array<int, array>, out_of_stock: CatalogItem[], matched_any: bool}
     */
    protected function parseCatalogCartItemsFromText(
        Company $company,
        string $text,
        ?int $postId = null,
        ?string $mediaId = null,
        ?array $listedItemIds = null
    ): array {
        if (!$company->hasModule('catalog') || trim($text) === '') {
            return ['items' => [], 'out_of_stock' => [], 'matched_any' => false];
        }

        $allItems = CatalogItem::where('company_id', $company->id)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();
        if ($allItems->isEmpty()) {
            return ['items' => [], 'out_of_stock' => [], 'matched_any' => false];
        }

        $ascii = strtr($text, ['٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9']);
        $normText = $this->normalizeArabic($ascii);
        $lowerRaw = mb_strtolower($ascii);

        $sorted = $allItems->sortByDesc(fn (CatalogItem $it) => mb_strlen($this->normalizeArabic((string) $it->name)));
        $workingNorm = $normText;
        $matchedEntries = [];
        $outOfStock = [];

        foreach ($sorted as $item) {
            $normName = trim($this->normalizeArabic((string) $item->name));
            $skuLower = trim(mb_strtolower((string) ($item->sku ?? '')));
            $matchedName = $normName !== '' && mb_strlen($normName) >= 3 && mb_strpos($workingNorm, $normName) !== false;
            $matchedSku = $skuLower !== '' && mb_strlen($skuLower) >= 3 && (bool) preg_match('/\b' . preg_quote($skuLower, '/') . '\b/iu', $lowerRaw);

            if (!$matchedName && !$matchedSku) {
                continue;
            }

            $qty = 1;
            if ($matchedName) {
                $escaped = preg_quote($normName, '/');
                if (preg_match('/(\d{1,3})\s*(?:x|×|حبه|حبات|علبه|علب|قطعه|قطع|كوب|أكواب|اكواب|بوكس|عدد)?\s*' . $escaped . '/u', $workingNorm, $m)) {
                    $qty = max(1, (int) $m[1]);
                } elseif (preg_match('/' . $escaped . '\s*(?:عدد|كميه|x|×|:)?\s*(\d{1,3})/u', $workingNorm, $m)) {
                    $qty = max(1, (int) $m[1]);
                }
                $workingNorm = str_replace($normName, ' ', $workingNorm);
            } elseif ($matchedSku) {
                $escSku = preg_quote($skuLower, '/');
                if (preg_match('/(\d{1,3})\s*(?:x|×)?\s*' . $escSku . '\b/iu', $lowerRaw, $m)) {
                    $qty = max(1, (int) $m[1]);
                } elseif (preg_match('/\b' . $escSku . '\s*(?:x|×|عدد)?\s*(\d{1,3})/iu', $lowerRaw, $m)) {
                    $qty = max(1, (int) $m[1]);
                }
            }

            if (!$item->isInStock()) {
                $outOfStock[] = $item;
                continue;
            }

            $variantChoice = null;
            $variants = is_array($item->variants) ? $item->variants : [];
            $chosenParts = [];
            foreach (array_merge((array) ($variants['colors'] ?? []), (array) ($variants['sizes'] ?? [])) as $opt) {
                $optStr = trim((string) $opt);
                if ($optStr !== '' && mb_strpos($normText, $this->normalizeArabic($optStr)) !== false) {
                    $chosenParts[] = $optStr;
                }
            }
            if (!empty($chosenParts)) {
                $variantChoice = implode(' - ', array_unique($chosenParts));
            }

            $matchedEntries[] = $this->buildCartItemEntry($item, $qty, $variantChoice, $postId, $mediaId);
        }

        // Fallback 1: Numbered catalog selection ("1", "١", "رقم 2", "ابغى رقم 3", "2 حبة من رقم 1", "الاول", "الثاني")
        if (empty($matchedEntries) && empty($outOfStock)) {
            $orderedList = collect();
            if (is_array($listedItemIds) && !empty($listedItemIds)) {
                $byId = $allItems->keyBy('id');
                foreach ($listedItemIds as $lid) {
                    if ($byId->has((int) $lid)) {
                        $orderedList->push($byId->get((int) $lid));
                    }
                }
            }
            if ($orderedList->isEmpty()) {
                $orderedList = $allItems->filter(fn (CatalogItem $it) => $it->is_available && ($it->stock_quantity === null || $it->stock_quantity > 0))->values();
            }

            $pickedIndex = null;
            $pickedQty = 1;
            $ordinals = [
                'الاول' => 1, 'اول' => 1, 'الأول' => 1,
                'الثاني' => 2, 'ثاني' => 2,
                'الثالث' => 3, 'ثالث' => 3,
                'الرابع' => 4, 'رابع' => 4,
                'الخامس' => 5, 'خامس' => 5,
            ];

            if (preg_match('/^(?:رقم\s*)?(\d{1,2})$/u', trim($normText), $nm)) {
                $pickedIndex = (int) $nm[1];
            } elseif (preg_match('/(\d{1,2})\s*(?:حبه|حبات|قطعه|قطع|عدد|x|×)\s*(?:من\s*)?(?:رقم|صنف|منتج)\s*(\d{1,2})/u', $normText, $nm)) {
                $pickedQty = max(1, (int) $nm[1]);
                $pickedIndex = (int) $nm[2];
            } elseif (preg_match('/(?:ابغي|ابغا|ابي|اريد|اختار|اخترت|اضف|اضافه|باخذ|بغيت|اطلب|عطني|اعطني|رقم|صنف|منتج)\s*(?:رقم\s*)?(\d{1,2})(?:\s*(?:حبه|حبات|قطعه|قطع|عدد)\s*(\d{1,2}))?$/u', $normText, $nm)) {
                $pickedIndex = (int) $nm[1];
                if (!empty($nm[2])) {
                    $pickedQty = max(1, (int) $nm[2]);
                }
            } else {
                foreach ($ordinals as $word => $ordIdx) {
                    if (preg_match('/(?:^|\s)(?:المنتج\s+|الصنف\s+|ابغي\s+|ابغا\s+|ابي\s+|اريد\s+|اختار\s+)?' . preg_quote($this->normalizeArabic($word), '/') . '(?:\s|$)/u', $normText)) {
                        $pickedIndex = $ordIdx;
                        break;
                    }
                }
            }

            if ($pickedIndex !== null && $pickedIndex >= 1 && $pickedIndex <= $orderedList->count()) {
                /** @var CatalogItem $numItem */
                $numItem = $orderedList->get($pickedIndex - 1);
                if (!$numItem->isInStock()) {
                    $outOfStock[] = $numItem;
                } else {
                    $matchedEntries[] = $this->buildCartItemEntry($numItem, $pickedQty, null, $postId, $mediaId);
                }
            }
        }

        // Fallback 2: Smart partial Arabic token matching (e.g. "كوب زجاجي" -> "كوب زجاجي دبل جلاس عازل للحرارة")
        if (empty($matchedEntries) && empty($outOfStock)) {
            $stopWords = [
                'ابغي', 'ابغا', 'ابي', 'اريد', 'بغيت', 'باخذ', 'اطلب', 'اشتري', 'ممكن', 'لو', 'سمحت',
                'بكم', 'كم', 'سعر', 'السعر', 'الاسعار', 'اسعار', 'تفاصيل', 'التفاصيل', 'متوفر', 'عندكم',
                'حبه', 'حبات', 'قطعه', 'قطع', 'عدد', 'من', 'في', 'علي', 'على', 'هذا', 'هذه', 'توصيل',
                'استلام', 'المتجر', 'الفرع', 'عرض', 'اضف', 'اضافه', 'اضيف', 'ارسل', 'لي', 'مع', 'او',
                'طلب', 'طلبيه', 'منتج', 'صنف', 'المنتج', 'الصنف', 'وش', 'ايش', 'هل', 'ما', 'عن', 'في',
            ];
            $rawTokens = preg_split('/[\s،,.\-!؟?()\[\]\/]+/u', $normText) ?: [];
            $queryTokens = [];
            foreach ($rawTokens as $tk) {
                $tk = trim($tk);
                if ($tk === '' || is_numeric($tk) || mb_strlen($tk) < 3) {
                    continue;
                }
                if (in_array($tk, $stopWords, true)) {
                    continue;
                }
                $stem = str_starts_with($tk, 'ال') && mb_strlen($tk) >= 5 ? mb_substr($tk, 2) : $tk;
                if (!in_array($stem, $stopWords, true)) {
                    $queryTokens[] = $stem;
                }
            }
            $queryTokens = array_values(array_unique($queryTokens));

            if (!empty($queryTokens)) {
                $scores = [];
                foreach ($allItems as $item) {
                    $itemNorm = $this->normalizeArabic((string) $item->name . ' ' . (string) ($item->category ?? ''));
                    $itemNameOnly = $this->normalizeArabic((string) $item->name);
                    $score = 0;
                    foreach ($queryTokens as $qt) {
                        if (mb_strpos($itemNameOnly, $qt) !== false) {
                            $score += 2;
                        } elseif (mb_strpos($itemNorm, $qt) !== false) {
                            $score += 1;
                        }
                    }
                    // Contiguous 2-word phrase bonus (e.g. "كوب سيراميك" matches "كوب سيراميك يدوي" over "طقم كوب إسبريسو سيراميك")
                    $qCount = count($queryTokens);
                    for ($qi = 0; $qi < $qCount - 1; $qi++) {
                        $bigram = $queryTokens[$qi] . ' ' . $queryTokens[$qi + 1];
                        if (mb_strpos($itemNameOnly, $bigram) !== false) {
                            $score += 4;
                            if (str_starts_with($itemNameOnly, $bigram)) {
                                $score += 2;
                            }
                            break;
                        }
                    }
                    if ($score > 0) {
                        $scores[] = ['item' => $item, 'score' => $score];
                    }
                }

                usort($scores, fn ($a, $b) => $b['score'] <=> $a['score']);
                if (!empty($scores)) {
                    $top = $scores[0];
                    $secondScore = $scores[1]['score'] ?? 0;
                    $isClearWinner = ($top['score'] >= 4 && $top['score'] > $secondScore)
                        || ($top['score'] >= 2 && $secondScore === 0);

                    if ($isClearWinner) {
                        /** @var CatalogItem $bestItem */
                        $bestItem = $top['item'];
                        $fuzzyQty = 1;
                        if (preg_match('/(?:^|\s)(\d{1,2})\s*(?:حبه|حبات|قطعه|قطع|كوب|اكواب|مج|بوكس|شمعه|فازه|صينيه)?/u', $normText, $qm)) {
                            $fuzzyQty = max(1, (int) $qm[1]);
                        }
                        if (!$bestItem->isInStock()) {
                            $outOfStock[] = $bestItem;
                        } else {
                            $matchedEntries[] = $this->buildCartItemEntry($bestItem, $fuzzyQty, null, $postId, $mediaId);
                        }
                    }
                }
            }
        }

        return [
            'items' => $matchedEntries,
            'out_of_stock' => $outOfStock,
            'matched_any' => !empty($matchedEntries) || !empty($outOfStock),
        ];
    }

    protected function formatCartSummaryBlock(array $cart, string $defaultCurrency = 'ر.س'): string
    {
        if (empty($cart)) {
            return 'السلة فارغة حالياً.';
        }
        $total = 0.0;
        $currency = $defaultCurrency;
        $lines = ['🛒 ملخص السلة:'];
        foreach ($cart as $idx => $ci) {
            $num = $idx + 1;
            $qty = max(1, (int) ($ci['quantity'] ?? 1));
            $sub = round((float) ($ci['subtotal'] ?? ((float) $ci['unit_price'] * $qty)), 2);
            $currency = (string) ($ci['currency'] ?? $currency);
            $varNote = !empty($ci['variant_choice']) ? " ({$ci['variant_choice']})" : '';
            $lines[] = "{$num}) {$ci['name']}{$varNote} × {$qty} — " . $this->formatPriceNumber($sub) . " {$currency}";
            $total += $sub;
        }
        $lines[] = '💰 الإجمالي: ' . $this->formatPriceNumber(round($total, 2)) . " {$currency}";

        return implode("\n", $lines);
    }

    protected function findCrossSellRecommendations(Company $company, array $cart, int $limit = 2): Collection
    {
        $inCartIds = array_values(array_filter(array_map(fn ($ci) => (int) ($ci['catalog_item_id'] ?? 0), $cart)));
        $inCartCategories = array_values(array_unique(array_filter(array_map(fn ($ci) => trim((string) ($ci['category'] ?? '')), $cart))));

        $candidates = CatalogItem::where('company_id', $company->id)
            ->where('is_available', true)
            ->where(function ($q) {
                $q->whereNull('stock_quantity')->orWhere('stock_quantity', '>', 0);
            })
            ->when(!empty($inCartIds), fn ($q) => $q->whereNotIn('id', $inCartIds))
            ->orderBy('sort_order')
            ->get();

        if ($candidates->isEmpty()) {
            return collect();
        }

        // Prioritize complementary items from other categories first (e.g. coasters/trays/candles with mugs)
        $complementary = $candidates->filter(fn (CatalogItem $it) => !empty($it->category) && !in_array($it->category, $inCartCategories, true));
        $rest = $candidates->reject(fn (CatalogItem $it) => $complementary->contains('id', $it->id));

        return $complementary->concat($rest)->take($limit)->values();
    }

    protected function buildCatalogBrowseResponse(
        Company $company,
        string $normMsg,
        string $channel,
        bool $inCart,
        ?Conversation $conversation = null,
        ?array $contextData = null,
        ?string $leadIn = null
    ): array {
        $all = CatalogItem::where('company_id', $company->id)
            ->where('is_available', true)
            ->where(function ($q) {
                $q->whereNull('stock_quantity')->orWhere('stock_quantity', '>', 0);
            })
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        if ($all->isEmpty()) {
            return [
                'reply' => "لا توجد منتجات متوفرة في كتالوج **{$company->name}** حالياً.",
                'conversation_state' => $inCart ? 'ordering' : 'browsing',
                'intent' => 'catalog_empty',
            ];
        }

        // Filter by category keyword if mentioned
        $filtered = $all->filter(function (CatalogItem $it) use ($normMsg) {
            $catNorm = $this->normalizeArabic((string) ($it->category ?? ''));
            return $catNorm !== '' && mb_strlen($catNorm) >= 3 && (
                str_contains($normMsg, $catNorm)
                || (str_contains($normMsg, 'اكواب') && str_contains($catNorm, 'اكواب'))
                || (str_contains($normMsg, 'مقتنيات') && str_contains($catNorm, 'مقتنيات'))
            );
        });
        $list = ($filtered->isNotEmpty() ? $filtered : $all)->take(10)->values();

        if ($conversation !== null) {
            $ctx = is_array($contextData) ? $contextData : (is_array($conversation->context_data) ? $conversation->context_data : []);
            $ctx['last_catalog_list_ids'] = $list->pluck('id')->map(fn ($id) => (int) $id)->values()->all();
            if (!$inCart) {
                unset($ctx['active_catalog_item_id']);
            }
            $conversation->update(['context_data' => $ctx]);
        }

        $lines = [];
        if ($leadIn) {
            $lines[] = $leadIn;
            $lines[] = '';
        }
        $lines[] = $inCart ? "🛍️ **أضف منتجاً آخر لسلتك من منتجات {$company->name}:**" : "🛍️ **منتجات {$company->name} المتوفرة حالياً:**";
        foreach ($list as $idx => $it) {
            $p = $this->formatPriceNumber((float) $it->price);
            $skuTag = $it->sku ? " (`{$it->sku}`)" : '';
            $lines[] = ($idx + 1) . ". **{$it->name}**{$skuTag} — **{$p} {$it->currency}**";
        }
        $storeUrl = $this->buildStorefrontUrl($company);
        if ($storeUrl) {
            $lines[] = "\n🌐 **لتصفح جميع الصور وإضافة عدة منتجات للسلة بسهولة:**\n{$storeUrl}";
        }
        $lines[] = $inCart
            ? "\nأرسل **رقم المنتج** أو **«أضف [اسم المنتج]»** لإضافته للسلة، أو **«إتمام الطلب»** للمتابعة."
            : "\nلطلب منتج أرسل **رقمه (مثلاً: 1 أو 2)** أو اسمه (مثلاً: **أبغى 2 {$list->first()->name}**)، أو افتح رابط المتجر أعلاه.";

        $quickReplies = $inCart
            ? [
                ['title' => 'إتمام الطلب ✅', 'payload' => 'CHECKOUT_CART'],
                ['title' => 'عرض السلة 🛒', 'payload' => 'VIEW_CART'],
                ['title' => 'تواصل مع موظف', 'payload' => 'HUMAN_HANDOFF'],
            ]
            : [
                ['title' => 'اطلب الآن 🛒', 'payload' => "ORDER_ITEM:{$list->first()->id}"],
                ['title' => 'عرض السلة 🛒', 'payload' => 'VIEW_CART'],
                ['title' => 'تواصل مع موظف', 'payload' => 'HUMAN_HANDOFF'],
            ];

        return [
            'reply' => implode("\n", $lines),
            'conversation_state' => $inCart ? 'ordering' : 'browsing',
            'intent' => 'catalog_browse',
            'instagram_carousel_item_ids' => $channel === 'instagram' ? $list->pluck('id')->all() : null,
            'instagram_quick_replies' => $channel === 'instagram' ? $quickReplies : null,
        ];
    }

    /**
     * Coordinate automated multi-item cart, OrderSettings collection, cross-sell & order status tracking.
     *
     * @return array{reply: string, conversation_state: string, intent: string}|null
     */
    protected function handleOrderFlowIfActive(
        Company $company,
        Conversation $conversation,
        string $incomingMessage,
        string $channel,
        ?array $channelContext = null
    ): ?array {
        $contextData = is_array($conversation->context_data) ? $conversation->context_data : [];
        $hasDraft = $this->expireModuleDraftIfStale($conversation, $contextData, 'order_draft');
        if (!$hasDraft && (
            $this->expireModuleDraftIfStale($conversation, $contextData, 'complaint_draft')
            || $this->expireModuleDraftIfStale($conversation, $contextData, 'lead_draft')
        )) {
            return null;
        }
        $normMsg = $this->normalizeArabic($incomingMessage);
        $rawTrim = trim($incomingMessage);

        // 1. Order status tracking
        $hasOrderCode = (bool) preg_match('/\b(ORD-[A-Z0-9-]+)\b/i', $rawTrim, $codeMatch);
        $isTrackQuery = $hasOrderCode || (bool) preg_match('/(وين طلبي|حالة طلبي|تتبع الطلب|تتبع طلبي|طلبي وين|وش صار بطلبي|order status|track order)/ui', $normMsg);
        if ($isTrackQuery && !$hasDraft) {
            $latestOrder = $hasOrderCode
                ? Order::where('company_id', $company->id)->whereRaw('UPPER(order_code) = ?', [strtoupper($codeMatch[1])])->first()
                : Order::where('company_id', $company->id)->where('customer_phone', $conversation->customer_phone)->latest('id')->first();

            if (!$latestOrder) {
                return [
                    'reply' => 'لا يوجد طلب مسجّل بهذا الرقم حالياً. يمكنك إرسال «أبغى أطلب» مع تفاصيل طلبك وسنسعد بتجهيزه لك.',
                    'conversation_state' => 'browsing',
                    'intent' => 'order_not_found',
                ];
            }

            $storeLines = [];
            if (is_array($latestOrder->line_items) && !empty($latestOrder->line_items)) {
                foreach ($latestOrder->line_items as $li) {
                    $varNote = !empty($li['variant_choice']) ? " ({$li['variant_choice']})" : '';
                    $storeLines[] = "  - {$li['name']}{$varNote} × {$li['quantity']}";
                }
            }

            return [
                'reply' => "📦 **تفاصيل طلبك لدى {$company->name}:**\n"
                    . "• رقم الطلب: **{$latestOrder->order_code}**\n"
                    . "• الحالة: **{$latestOrder->statusLabelArabic()}**\n"
                    . (!empty($storeLines) ? "• الأصناف:\n" . implode("\n", $storeLines) : "• المنتجات: {$latestOrder->items_summary}")
                    . ($latestOrder->estimated_total !== null ? "\n• الإجمالي التقديري: **{$latestOrder->estimated_total}**" : '')
                    . ($latestOrder->delivery_address ? "\n• الاستلام / العنوان: {$latestOrder->delivery_address}" : ''),
                'conversation_state' => 'browsing',
                'intent' => 'order_tracking',
            ];
        }

        // Pre-parse any catalog items mentioned in this message
        $postIdCtx = $channelContext['instagram_post_id'] ?? ($contextData['active_instagram_post_id'] ?? null);
        $mediaIdCtx = $channelContext['instagram_media_id'] ?? ($contextData['active_instagram_media_id'] ?? null);
        $listedIdsCtx = is_array($contextData['last_catalog_list_ids'] ?? null) ? $contextData['last_catalog_list_ids'] : null;
        $parsedCart = $this->parseCatalogCartItemsFromText($company, $rawTrim, $postIdCtx, $mediaIdCtx, $listedIdsCtx);

        $isExplicitOrderPhrase = (bool) preg_match('/(ابغي اطلب|ابغا اطلب|ابي اطلب|اريد اطلب|اريد طلب|اطلب منكم|طلب شراء|اريد شراء|ابغي اشتري|ابغا اشتري|سجل لي طلب|سجل طلب|توصيل طلب|ممكن اطلب|ممكن تاخذ طلبي|تاخذ طلبي|خذ طلبي|تقدر تاخذ طلبي|سوي لي طلب|سويلي طلب|اعمل لي طلب|ابغا هذا|ابغي هذا|ابي هذا|باخذ هذا|بغيت هذا|اخترت هذا|ابغا اطلبه|ابغي اطلبه|ابي اطلبه|اطلب الان|اطلب الآن|اضف للسله|أضف للسلة|اضافه للسله|place order|i want to order|order this|buy this)/ui', $normMsg);
        $isOrderVerb = (bool) preg_match('/(ابغي|ابغا|ابي|اريد|بغيت|باخذ|اخذ|تاخذ|خذ|اختار|اخترت|اطلب|طلبي|طلب|اشتري|احجز|سجل|سوي|توصيل|استلام|اضف|اضافه|تكتب|تطبع|اطبع|اكتب|order|buy|purchase)/ui', $normMsg);
        $isPoliteOrderStart = (bool) preg_match('/^(?:هل\s+)?(?:ممكن|تقدر|اقدر|ينفع)\s+(?:تاخذ|تأخذ|تسوي|تعمل|تجهز|تسجل|اطلب|تكتب|تطبع)/ui', $normMsg);
        $isOrderQuestion = !$isPoliteOrderStart && !$isExplicitOrderPhrase && (bool) preg_match('/^(?:كم|وين|اين|هل|ما\s*هي|ماهي|ايش|وش|متي|كيف|عندكم)\b|[?؟]$/u', $normMsg);
        $isProductSelectionTrigger = !empty($parsedCart['items']) && $isOrderVerb && !$isOrderQuestion;
        $isAddToCartTap = (bool) preg_match('/^(?:ADD_ACTIVE_ITEM|ADD_ITEM:\d+)$/', $rawTrim)
            || (bool) preg_match('/^(?:اضف\s*للسله|اضافه\s*للسله|ضيفه\s*للسله|اضفه\s*للسله|اضف\s*الي\s*السله|اطلب\s*الان)[\s🛒✅➕!]*$/ui', $normMsg);
        $isCartShortcut = in_array($rawTrim, ['ADD_ANOTHER_ITEM', 'VIEW_CART', 'CHECKOUT_CART', 'CLEAR_CART', 'CONFIRM_ORDER'], true)
            || $isAddToCartTap
            || (bool) preg_match('/^REMOVE_ITEM:(\d+)$/', $rawTrim)
            || (bool) preg_match('/^(?:عرض\s*السله|السله|وش\s*في\s*سلتي|محتويات\s*السله|تفريغ\s*السله|اضافه\s*منتج\s*اخر|اتمام\s*الطلب|تاكيد\s*الطلب)[\s🛒✅➕🗑️❌!]*$/ui', $normMsg);
        $isContextAffirmativeOrder = !$hasDraft
            && !empty($contextData['active_catalog_item_id'])
            && ($contextData['last_intent'] ?? '') === 'catalog_product_info'
            && (bool) preg_match('/^(?:نعم|ايوه|ايوا|ايه|اي|اكيد|اطلب|ابغاه|ابغيه|ابيه|ابغا\s*اطلبه|ابغي\s*اطلبه|ابي\s*اطلبه|yes|yeah|sure|ok)$/ui', $normMsg);
        $isOrderTrigger = $isExplicitOrderPhrase || $isProductSelectionTrigger || $isCartShortcut || $isContextAffirmativeOrder;

        if (!$hasDraft && !$isOrderTrigger) {
            // If they tried ordering an out-of-stock product directly with order verb
            if (!empty($parsedCart['out_of_stock']) && $isOrderVerb && !$isOrderQuestion) {
                return $this->buildOutOfStockAlternativesReply($company, $parsedCart['out_of_stock'][0]);
            }
            return null;
        }

        if ($hasDraft && ($this->isBookingAbandonmentMessage($normMsg, false) || $rawTrim === 'CLEAR_CART' || (bool) preg_match('/^(?:تفريغ\s*السله|امسح\s*السله|الغاء\s*السله|الغاء\s*الطلب|تعديل\s*\/\s*الغاء|clear\s*cart)[\s🗑️❌!]*$/ui', $normMsg))) {
            unset($contextData['order_draft'], $contextData['active_catalog_item_id']);
            $contextData['last_intent'] = 'order_cancelled';
            $conversation->update(['conversation_state' => 'browsing', 'context_data' => $contextData]);

            return [
                'reply' => "تم إلغاء الطلب وتفريغ السلة بنجاح ✅\n\nمتى ما حبيت تتصفح أو تطلب من جديد، أنا حاضر لخدمتك!",
                'conversation_state' => 'browsing',
                'intent' => 'order_cancelled',
                'instagram_quick_replies' => $channel === 'instagram' ? [
                    ['title' => 'عرض الكتالوج 📋', 'payload' => 'BROWSE_CATALOG'],
                ] : null,
            ];
        }

        $orderConfig = OrderSettings::forCompany($company);
        $fields = $orderConfig['fields'];
        $collectionMode = $orderConfig['collection_mode'];
        $welcomeMsg = $orderConfig['welcome_message'];

        $isFreshStart = !$hasDraft;
        $draft = $hasDraft ? $contextData['order_draft'] : $this->makeFreshOrderDraft($conversation, $channelContext, $channel);

        if (!isset($draft['values']) || !is_array($draft['values'])) {
            $draft['values'] = [];
        }
        if (!isset($draft['cart']) || !is_array($draft['cart'])) {
            $draft['cart'] = [];
        }
        foreach (['items' => 'items', 'customer_name' => 'name', 'address' => 'address'] as $valKey => $legacyKey) {
            if (empty($draft['values'][$valKey]) && !empty($draft[$legacyKey])) {
                $draft['values'][$valKey] = trim((string) $draft[$legacyKey]);
            }
        }
        // Backfill cart if a legacy draft had catalog_item_id without cart[]
        if (empty($draft['cart']) && !empty($draft['catalog_item_id'])) {
            $legacyItem = CatalogItem::where('company_id', $company->id)->find((int) $draft['catalog_item_id']);
            if ($legacyItem) {
                $draft['cart'] = [$this->buildCartItemEntry(
                    $legacyItem,
                    max(1, (int) ($draft['quantity'] ?? 1)),
                    $draft['variant_choice'] ?? null,
                    $draft['instagram_post_id'] ?? null,
                    $draft['instagram_media_id'] ?? null
                )];
            }
        }

        // Cart utility actions during active draft (understand both button taps and natural human Arabic)
        if ($hasDraft && ($rawTrim === 'ADD_ANOTHER_ITEM' || (bool) preg_match('/(?:اضافه\s*منتج\s*اخر|منتج\s*اخر|منتج\s*ثاني|شي\s*ثاني|ابغي\s*اضيف|ابغا\s*اضيف|ابي\s*اضيف|بضيف\s*منتج|اضف\s*منتج|تصفح\s*المنتجات)/ui', $normMsg))) {
            $draft['adding_more'] = true;
            $draft['awaiting_confirmation'] = false;
            $draft['updated_at'] = Carbon::now()->toIso8601String();
            $contextData['order_draft'] = $draft;
            $conversation->update(['conversation_state' => 'ordering', 'context_data' => $contextData]);
            return $this->buildCatalogBrowseResponse($company, $normMsg, $channel, true, $conversation, $contextData);
        }

        if ($rawTrim === 'VIEW_CART' || (bool) preg_match('/^(?:عرض\s*السله|السله|وش\s*في\s*سلتي|محتويات\s*السله|فحص\s*السله|view\s*cart)[\s🛒!]*$/ui', $normMsg)) {
            if (empty($draft['cart'])) {
                return $this->buildCatalogBrowseResponse($company, $normMsg, $channel, false, $conversation, $contextData);
            }
            $this->syncCartDraftState($draft, $company);
            $draft['adding_more'] = false;
            $draft['updated_at'] = Carbon::now()->toIso8601String();
            $contextData['order_draft'] = $draft;
            $conversation->update(['conversation_state' => 'ordering', 'context_data' => $contextData]);

            $cartBlock = $this->formatCartSummaryBlock($draft['cart']);
            $crossSell = $this->findCrossSellRecommendations($company, $draft['cart'], 2);
            $lines = [$cartBlock];
            if ($crossSell->isNotEmpty()) {
                $lines[] = "\n✨ **مقترحات مكملة لطلبك:**";
                foreach ($crossSell as $rec) {
                    $lines[] = "• **{$rec->name}** — " . $this->formatPriceNumber((float) $rec->price) . " {$rec->currency}";
                }
            }
            $lines[] = "\nاضغط **«إتمام الطلب ✅»** للمتابعة، أو **«إضافة منتج آخر ➕»**، أو اكتب **«حذف [اسم المنتج]»** للتعديل.";

            return [
                'reply' => implode("\n", $lines),
                'conversation_state' => 'ordering',
                'intent' => 'order_cart_viewed',
                'instagram_quick_replies' => $channel === 'instagram' ? [
                    ['title' => 'إتمام الطلب ✅', 'payload' => 'CHECKOUT_CART'],
                    ['title' => 'إضافة منتج آخر ➕', 'payload' => 'ADD_ANOTHER_ITEM'],
                    ['title' => 'تفريغ السلة 🗑️', 'payload' => 'CLEAR_CART'],
                ] : null,
            ];
        }

        // Remove item from cart by quick-reply or command ("حذف كوب سيراميك" / "شيل قاعدة رخام")
        if ($hasDraft && (preg_match('/^REMOVE_ITEM:(\d+)$/', $rawTrim, $rmId) || preg_match('/^(?:احذف|حذف|شيل|ازل|ازاله)\s+(.+)$/ui', $normMsg, $rmText))) {
            $removedName = null;
            if (!empty($rmId[1])) {
                $targetId = (int) $rmId[1];
                $draft['cart'] = array_values(array_filter($draft['cart'], function ($ci) use ($targetId, &$removedName) {
                    if ((int) $ci['catalog_item_id'] === $targetId && $removedName === null) {
                        $removedName = $ci['name'];
                        return false;
                    }
                    return true;
                }));
            } elseif (!empty($rmText[1])) {
                $needle = trim($rmText[1]);
                $draft['cart'] = array_values(array_filter($draft['cart'], function ($ci) use ($needle, &$removedName) {
                    $cNorm = $this->normalizeArabic((string) $ci['name']);
                    if ($removedName === null && (str_contains($cNorm, $needle) || str_contains($needle, $cNorm))) {
                        $removedName = $ci['name'];
                        return false;
                    }
                    return true;
                }));
            }

            if ($removedName !== null) {
                $this->syncCartDraftState($draft, $company);
                if (empty($draft['cart'])) {
                    unset($draft['values']['items'], $draft['items']);
                }
                $draft['updated_at'] = Carbon::now()->toIso8601String();
                $contextData['order_draft'] = $draft;
                $conversation->update(['conversation_state' => 'ordering', 'context_data' => $contextData]);

                return [
                    'reply' => "🗑️ تم حذف **{$removedName}** من سلتك.\n\n"
                        . $this->formatCartSummaryBlock($draft['cart'])
                        . "\n\nأرسل **«أضف [اسم المنتج]»** لإضافة منتج أو **«إتمام الطلب»** للمتابعة.",
                    'conversation_state' => 'ordering',
                    'intent' => 'order_cart_updated',
                ];
            }
        }

        // Mid-flow add-to-cart (either explicit "أضف ..." OR customer tapped "إضافة منتج آخر ➕" / "أضف للسلة 🛒" and picked item/number)
        $isAddMoreCommand = ($hasDraft && !empty($draft['adding_more']) && !empty($parsedCart['items']))
            || ($hasDraft && (bool) preg_match('/^(?:اضف|اضافه|وكمان|كمان|وزيد|زيد|بعد\s*ابغي|بعد\s*ابغا|معه|اضيف|بضيف)\b/ui', $normMsg))
            || $isAddToCartTap;

        if ($isAddMoreCommand) {
            $itemsToAdd = $parsedCart['items'];
            if (empty($itemsToAdd) && !empty($parsedCart['out_of_stock'])) {
                return $this->buildOutOfStockAlternativesReply($company, $parsedCart['out_of_stock'][0]);
            }
            if (empty($itemsToAdd) && $isAddToCartTap) {
                $targetItemId = null;
                if (preg_match('/^ADD_ITEM:(\d+)$/', $rawTrim, $addIdM)) {
                    $targetItemId = (int) $addIdM[1];
                } elseif (!empty($contextData['active_catalog_item_id'])) {
                    $targetItemId = (int) $contextData['active_catalog_item_id'];
                }
                if ($targetItemId) {
                    $picked = CatalogItem::where('company_id', $company->id)->find($targetItemId);
                    if ($picked) {
                        if (!$picked->isInStock()) {
                            return $this->buildOutOfStockAlternativesReply($company, $picked);
                        }
                        $itemsToAdd = [$this->buildCartItemEntry($picked, 1, null, $postIdCtx, $mediaIdCtx)];
                    }
                }
            }

            if (!empty($itemsToAdd)) {
                $draft['cart'] = $this->upsertCartItems($draft['cart'], $itemsToAdd);
                $this->syncCartDraftState($draft, $company);
                $draft['adding_more'] = false;
                $draft['cart_stage'] = 'browsing_cart';
                $draft['awaiting_confirmation'] = false;
                $draft['last_asked'] = null;
                $draft['updated_at'] = Carbon::now()->toIso8601String();
                $contextData['order_draft'] = $draft;
                $conversation->update(['conversation_state' => 'ordering', 'context_data' => $contextData]);

                $addedNames = implode('، ', array_map(fn ($x) => "{$x['name']} × {$x['quantity']}", $itemsToAdd));
                $crossSell = $this->findCrossSellRecommendations($company, $draft['cart'], 1);

                $lines = [
                    "✅ تمت إضافة **{$addedNames}** إلى سلتك!",
                    '',
                    $this->formatCartSummaryBlock($draft['cart']),
                ];
                if ($crossSell->isNotEmpty()) {
                    $rec = $crossSell->first();
                    $lines[] = "\n✨ **اقتراح مكمل:** {$rec->name} (" . $this->formatPriceNumber((float) $rec->price) . " {$rec->currency})";
                }
                $lines[] = "\nتقدر تكتب **«كمل الطلب»** أو **«تم»** لإكمال بيانات التوصيل، أو ترسل اسم/رقم أي منتج ثاني تضيفه لسلتك 🛍️.";

                return [
                    'reply' => implode("\n", $lines),
                    'conversation_state' => 'ordering',
                    'intent' => 'order_cart_updated',
                    'instagram_quick_replies' => $channel === 'instagram' ? [
                        ['title' => 'إتمام الطلب ✅', 'payload' => 'CHECKOUT_CART'],
                        ['title' => 'إضافة منتج آخر ➕', 'payload' => 'ADD_ANOTHER_ITEM'],
                        ['title' => 'عرض السلة 🛒', 'payload' => 'VIEW_CART'],
                        ['title' => 'تفريغ السلة 🗑️', 'payload' => 'CLEAR_CART'],
                    ] : null,
                ];
            }
        }

        // Handle customer explicitly OR naturally signaling checkout completion after building cart
        // e.g. "خلاص سوي اتمام الطلب", "يلا كمل الطلب", "ابغى اخلص الطلب", "تمام نكمل", "بس كذا", "خلاص"
        $isCheckoutProceed = $hasDraft && (
            $rawTrim === 'CHECKOUT_CART'
            || (bool) preg_match('/(?:اتمام\s*الطلب|اتمم\s*الطلب|اخلص\s*الطلب|نخلص\s*الطلب|سوي\s*(?:لي\s*)?(?:اتمام\s*)?(?:ال)?طلب|كمل\s*(?:لي\s*)?(?:ال)?طلب|نكمل\s*(?:ال)?طلب|اكمل\s*(?:ال)?طلب|ثبت\s*(?:ال)?طلب|تاكيد\s*السله|خلصني|يلا\s*نكمل|تمام\s*نكمل|checkout)/ui', $normMsg)
            || (($draft['cart_stage'] ?? '') === 'browsing_cart' && (bool) preg_match('/^(?:خلاص(?:\s*كذا)?|بس(?:\s*كذا|\s*هذي|\s*هذا)?|يكفي|كفايه|لا\s*شكرا|لا\s*بس|كمل|نكمل|تم|تمام|يلا|اعتمد|موافق|نعم|ايوه|ايوا)[\s✅!.]*$/ui', $normMsg))
        );
        $isOrderConfirmTap = $hasDraft && !empty($draft['awaiting_confirmation']) && (
            $rawTrim === 'CONFIRM_ORDER'
            || (bool) preg_match('/(?:تاكيد\s*الطلب|اكد\s*الطلب|اكده|اعتمد|توكل\s*علي\s*الله|سوي\s*الطلب|اتمام\s*الطلب|صحيح|صحيحه|موافق|confirm)/ui', $normMsg)
            || (bool) preg_match('/^(?:نعم|ايوه|ايوا|ايه|اي|اكيد|تم|تمام|صح|ممتاز|اوكي|اوك|خلاص|yes|ok)[\s✅!.]*$/ui', $normMsg)
        );

        if ($isCheckoutProceed) {
            $draft['cart_stage'] = 'collecting_info';
            $draft['adding_more'] = false;
        }

        $captured = $isCheckoutProceed || $isOrderConfirmTap;

        // Mid-flow side question (e.g. "كم يوم التوصيل؟" / "عندكم توصيل للدمام؟") -> let Gemini answer WITHOUT deleting the cart!
        if ($hasDraft && !$captured && !$isOrderTrigger && !$isAddMoreCommand && ($isOrderQuestion || $this->isBookingInterruptMessage($rawTrim, $normMsg))) {
            $draft['updated_at'] = Carbon::now()->toIso8601String();
            $contextData['order_draft'] = $draft;
            $conversation->update(['context_data' => $contextData]);

            return null;
        }

        // Seed cart from fresh multi-item or single-item trigger message, or from active_catalog_item_id context (e.g. Comment-to-DM -> "ابغا اطلب")
        if ($isFreshStart && !empty($parsedCart['items'])) {
            $draft['cart'] = $this->upsertCartItems($draft['cart'], $parsedCart['items']);
            $this->syncCartDraftState($draft, $company);
            $captured = true;
        } elseif ($isFreshStart && empty($draft['cart']) && empty($draft['values']['items']) && !empty($contextData['active_catalog_item_id'])) {
            $ctxItem = CatalogItem::where('company_id', $company->id)->find((int) $contextData['active_catalog_item_id']);
            if ($ctxItem) {
                if (!$ctxItem->isInStock()) {
                    return $this->buildOutOfStockAlternativesReply($company, $ctxItem);
                }
                $draft['cart'] = [$this->buildCartItemEntry($ctxItem, 1, null, $postIdCtx, $mediaIdCtx)];
                $this->syncCartDraftState($draft, $company);
                $captured = true;
            }
        }

        // 1. Parse labeled lines AND capture an unlabeled leading variant/field line when mixed with labeled lines
        $nonLabeledLines = [];
        foreach (preg_split('/\r?\n/u', $rawTrim) ?: [] as $line) {
            $lineTrim = trim($line);
            if ($lineTrim === '') {
                continue;
            }
            if (!str_contains($lineTrim, ':')) {
                $nonLabeledLines[] = $lineTrim;
                continue;
            }
            [$k, $v] = array_pad(explode(':', $lineTrim, 2), 2, '');
            $nk = $this->normalizeArabic($k);
            $val = trim($v);
            if ($val === '') {
                continue;
            }

            $matchedFieldKey = null;
            foreach ($fields as $f) {
                $labelNorm = $this->normalizeArabic((string) $f['label']);
                if ($labelNorm !== '' && (str_contains($nk, $labelNorm) || str_contains($labelNorm, $nk))) {
                    $matchedFieldKey = $f['key'];
                    break;
                }
            }

            if ($matchedFieldKey !== null) {
                $draft['values'][$matchedFieldKey] = $val;
                $captured = true;
            } elseif (preg_match('/(اسم|الاسم)/u', $nk)) {
                $draft['values']['customer_name'] = $val;
                $captured = true;
            } elseif (preg_match('/(طلب|الطلب|منتج|صنف|تفاصيل|كمي)/u', $nk)) {
                $draft['values']['items'] = $val;
                $captured = true;
            } elseif (preg_match('/(استلام|توصيل|طريقه)/u', $nk)) {
                $draft['values']['delivery_type'] = $val;
                $captured = true;
            } elseif (preg_match('/(عنوان|العنوان|موقع|حي|مدين)/u', $nk)) {
                $draft['values']['address'] = $val;
                $captured = true;
            } elseif (preg_match('/(جوال|هاتف|رقم|تواصل)/u', $nk)) {
                $draft['values']['customer_phone'] = $val;
                $captured = true;
            } elseif (preg_match('/(دفع|سداد)/u', $nk)) {
                $draft['values']['payment_method'] = $val;
                $captured = true;
            } elseif (preg_match('/(ملاحظ)/u', $nk)) {
                $draft['values']['notes'] = $val;
                $captured = true;
            }

            if (($matchedFieldKey === 'items' || preg_match('/(طلب|الطلب|منتج|صنف|تفاصيل|كمي)/u', $nk))) {
                $labeledParsed = $this->parseCatalogCartItemsFromText($company, $val, $postIdCtx, $mediaIdCtx);
                if (!empty($labeledParsed['out_of_stock']) && empty($labeledParsed['items'])) {
                    return $this->buildOutOfStockAlternativesReply($company, $labeledParsed['out_of_stock'][0]);
                }
                if (!empty($labeledParsed['items'])) {
                    $draft['cart'] = $labeledParsed['items'];
                    $this->syncCartDraftState($draft, $company);
                }
            }
        }

        // Handle leading unlabeled line mixed with labeled lines (e.g. "100ml\nالاسم: سارة...\nالعنوان: ...")
        if ($hasDraft && !empty($draft['last_asked']) && !empty($nonLabeledLines) && $captured) {
            $firstUnlabeled = $nonLabeledLines[0];
            if ($draft['last_asked'] === 'variant_choice') {
                $draft['variant_choice'] = $firstUnlabeled;
                if (!empty($draft['cart'][0])) {
                    $draft['cart'][0]['variant_choice'] = $firstUnlabeled;
                    $this->syncCartDraftState($draft, $company);
                }
                $draft['last_asked'] = null;
            }
        }

        // 1b. Natural free-form multi-field extraction & mid-review field edits
        // (e.g., "اسمي انور سالم", "عدلي الاسم انور سالم", "غير العنوان لحي العليا", "اسمي خالد وجوالي 055...")
        $wasAwaitingConfirm = !empty($draft['awaiting_confirmation']);
        $updatedFieldDuringReview = false;
        if ($this->extractInlineOrderFieldsFromNaturalText($rawTrim, $normMsg, $fields, $draft, $wasAwaitingConfirm)) {
            $captured = true;
            $draft['cart_stage'] = 'collecting_info';
            if ($wasAwaitingConfirm) {
                $updatedFieldDuringReview = true;
                $isOrderConfirmTap = false;
            }
        }

        $hasCatalogProducts = $company->hasModule('catalog')
            && CatalogItem::where('company_id', $company->id)->where('is_available', true)->exists();

        // Mid-flow catalog browse / storefront link request while draft is open (do not overwrite delivery_type/address)
        if ($hasDraft && $company->hasModule('catalog') && empty($parsedCart['items']) && preg_match('/(?:كاتلوج|كتالوج|منتجات|وش\s*عندكم|ايش\s*عندكم|رابط\s*المتجر)/ui', $normMsg)) {
            return $this->buildCatalogBrowseResponse($company, $normMsg, $channel, !empty($draft['cart']));
        }

        // 2. Single-field answer capture or inline trigger capture
        $genericOrderWordsPattern = '/^(?:منتج|منتجات|منتجاتكم|منتجاتك|صنف|اصناف|غرض|اغراض|شي|حاجه|منكم|هذا|هذه|طلب|طلبيه|بعض\s*المنتجات|product|products|item|items|something)$/ui';
        $fieldValidationError = null;
        if (!$captured && $hasDraft && !empty($draft['last_asked'])) {
            $target = $draft['last_asked'];
            if ($target === 'name') {
                $target = 'customer_name';
            }
            if ($target === 'variant_choice') {
                $draft['variant_choice'] = $rawTrim;
                if (!empty($draft['cart'][0])) {
                    $draft['cart'][0]['variant_choice'] = $rawTrim;
                    $this->syncCartDraftState($draft, $company);
                }
                $draft['last_asked'] = null;
                $captured = true;
            } elseif ($target === 'items') {
                if (preg_match($genericOrderWordsPattern, $normMsg)) {
                    $fieldValidationError = 'يرجى تحديد **اسم المنتج أو رقمه** من الكتالوج (أو إرسال «عرض الكتالوج» لمشاهدة المنتجات).';
                } elseif ($hasCatalogProducts) {
                    $singleParsed = $this->parseCatalogCartItemsFromText($company, $rawTrim, $postIdCtx, $mediaIdCtx, $listedIdsCtx);
                    if (!empty($singleParsed['out_of_stock']) && empty($singleParsed['items'])) {
                        return $this->buildOutOfStockAlternativesReply($company, $singleParsed['out_of_stock'][0]);
                    }
                    if (!empty($singleParsed['items'])) {
                        $draft['cart'] = $this->upsertCartItems($draft['cart'], $singleParsed['items']);
                        $this->syncCartDraftState($draft, $company);
                        $captured = true;
                    } else {
                        $browseRes = $this->buildCatalogBrowseResponse($company, $normMsg, $channel, !empty($draft['cart']), $conversation, $contextData);
                        $browseRes['reply'] = "⚠️ لم أجد منتجاً بهذا الاسم في الكتالوج. يرجى اختيار منتج برقمه أو اسمه من القائمة أدناه:\n\n" . $browseRes['reply'];
                        $browseRes['conversation_state'] = 'ordering';
                        return $browseRes;
                    }
                } else {
                    $draft['values']['items'] = $rawTrim;
                    $captured = true;
                }
            } elseif ($target === 'customer_phone') {
                $phoneDigits = preg_replace('/\D/', '', strtr($rawTrim, ['٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9'])) ?? '';
                if (strlen($phoneDigits) < 7) {
                    $fieldValidationError = 'يرجى كتابة **رقم جوال صحيح** للتواصل وتأكيد الطلب (مثال: 05xxxxxxxx أو 77xxxxxxx).';
                } else {
                    $draft['values']['customer_phone'] = $phoneDigits;
                    $captured = true;
                }
            } elseif ($target === 'customer_name' && (
                preg_match('/^\d+$/', strtr($rawTrim, ['٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9']))
                || mb_strlen($normMsg) < 2
                || preg_match('/^(?:لا(?:\s*هذا)?(?:\s*فقط)?|بس(?:\s*هذا|\s*كذا)?|فقط|خلاص|نعم|ايوه|ايوا|ايه|تمام|موافق|اكيد|يكفي|كفايه|توصيل|استلام|كاش|تحويل|بكم|السعر)[\s!؟?]*$/ui', $normMsg)
            )) {
                $fieldValidationError = 'يرجى كتابة **اسمك الكامل** (مثلاً: أنور سالم) لإتمام تسجيل الطلب.';
            } elseif ($target === 'delivery_type' && !preg_match('/(توصيل|توصل|شحن|ديليفري|استلام|اتسلام|تسليم|متجر|فرع|بنفسي|حضوري|delivery|pickup|store)/ui', $normMsg)) {
                $fieldValidationError = 'يرجى تحديد طريقة الاستلام بوضوح: اكتب **توصيل** أو **استلام من المتجر**.';
            } elseif ($target === 'address' && (mb_strlen($normMsg) < 3 || preg_match('/^(.)\1{1,}$/u', preg_replace('/\s+/u', '', $normMsg)))) {
                $fieldValidationError = 'يرجى كتابة **العنوان أو الحي** بشكل واضح لإتمام التوصيل.';
            } elseif (!$isOrderTrigger || mb_strlen($rawTrim) <= 80) {
                $draft['values'][$target] = $rawTrim;
                $captured = true;
            }
        } elseif (!$hasDraft && !$captured && empty($draft['values']['items']) && !$hasCatalogProducts) {
            $inline = trim((string) preg_replace('/^(?:السلام عليكم\s*)?(?:ابغى|أبغى|ابغا|أبغا|ابي|أبي|اريد|أريد|ممكن|بغيت)?\s*(?:اطلب|أطلب|شراء|طلب شراء|توصيل طلب|اشتري|أشتري)\s*/ui', '', $rawTrim));
            $inlineNorm = $this->normalizeArabic($inline);
            if (mb_strlen($inline) >= 4 && !preg_match($genericOrderWordsPattern, $inlineNorm)) {
                $draft['values']['items'] = $inline;
                $captured = true;
            }
        }

        // 3. Smart delivery_type <-> address resolution (pickup needs no delivery address; address implies delivery)
        $deliveryTypeVal = trim((string) ($draft['values']['delivery_type'] ?? ''));
        $addressVal = trim((string) ($draft['values']['address'] ?? ''));
        if ($deliveryTypeVal !== '' && $addressVal === '' && preg_match('/(استلام|اتسلام|من المتجر|من الفرع|بنفسي|حضوري|pickup|store)/ui', $this->normalizeArabic($deliveryTypeVal))) {
            $draft['values']['address'] = 'استلام من المتجر';
        } elseif ($addressVal !== '' && $deliveryTypeVal === '') {
            $draft['values']['delivery_type'] = preg_match('/(استلام|اتسلام|من المتجر|من الفرع|pickup)/ui', $this->normalizeArabic($addressVal))
                ? 'استلام من المتجر'
                : 'توصيل';
        }

        // Keep legacy keys synced
        $draft['items'] = $draft['values']['items'] ?? $draft['items'];
        $draft['name'] = $draft['values']['customer_name'] ?? $draft['name'];
        $draft['address'] = $draft['values']['address'] ?? $draft['address'];

        $missingRequired = array_values(array_filter(
            $fields,
            fn ($f) => ($f['required'] ?? true) && trim((string) ($draft['values'][$f['key']] ?? '')) === ''
        ));

        if (!empty($missingRequired)) {
            $nextField = $missingRequired[0];
            $draft['last_asked'] = $nextField['key'];
            $draft['missed_turns'] = $captured || $isFreshStart ? 0 : (((int) ($draft['missed_turns'] ?? 0)) + 1);
            $draft['updated_at'] = Carbon::now()->toIso8601String();

            $cartSummaryLine = '';
            if (!empty($draft['cart']) && ($isFreshStart || count($draft['cart']) > 1)) {
                $cartSummaryLine = $this->formatCartSummaryBlock($draft['cart']) . "\n";
                if (!empty($draft['values']['notes'])) {
                    $cartSummaryLine .= "📝 ملاحظة التخصيص: {$draft['values']['notes']}\n";
                }
                $cartSummaryLine .= "\n";
            }

            $crossSellHint = '';
            if ($isFreshStart && !empty($draft['cart']) && count($draft['cart']) === 1) {
                $rec = $this->findCrossSellRecommendations($company, $draft['cart'], 1)->first();
                if ($rec) {
                    $crossSellHint = "\n\n💡 مقترح إضافي: {$rec->name} (" . $this->formatPriceNumber((float) $rec->price) . " {$rec->currency}) — اكتب «أضف» إذا حاب تضيفه.";
                }
            }

            if ($isFreshStart && $collectionMode === 'all_at_once') {
                $draft['asked_overview'] = true;
                $welcome = $welcomeMsg !== '' ? $welcomeMsg : "أبشر! يسعدنا تجهيز طلبك من {$company->name} ✨";
                $listLines = array_map(
                    fn ($f) => "• {$f['label']}" . (!empty($f['prompt']) ? " ({$f['prompt']})" : ''),
                    $missingRequired
                );
                $reply = $cartSummaryLine . $welcome . "\n\nلإتمام الطلب أرسل لي البيانات التالية:\n" . implode("\n", $listLines) . $crossSellHint;
            } else {
                $draft['asked_overview'] = false;
                if ($fieldValidationError !== null) {
                    $reply = $fieldValidationError;
                } else {
                    $stepIntro = $isFreshStart
                        ? ($welcomeMsg !== '' ? ($welcomeMsg . "\n\n") : "أبشر! يسعدنا تجهيز طلبك ✨\n\n")
                        : "ممتاز! 👍\n\n";
                    $stepQuestion = $this->friendlyOrderFieldQuestion($nextField, $channel);
                    $reply = "{$stepIntro}{$cartSummaryLine}{$stepQuestion}{$crossSellHint}";
                }
            }

            $contextData['order_draft'] = $draft;
            $conversation->update(['conversation_state' => 'ordering', 'context_data' => $contextData]);

            return [
                'reply' => $reply,
                'conversation_state' => 'ordering',
                'intent' => 'order_collecting',
                'instagram_quick_replies' => $this->quickRepliesForOrderField((string) $nextField['key'], $channel),
            ];
        }

        // Final Order Review & Confirmation Card before persisting (on Instagram/Messenger) so customer can verify or add items
        if (in_array($channel, ['instagram', 'messenger'], true) && !$isOrderConfirmTap && empty($draft['confirmed_ready'])) {
            $draft['awaiting_confirmation'] = true;
            $draft['last_asked'] = null;
            $draft['updated_at'] = Carbon::now()->toIso8601String();
            $contextData['order_draft'] = $draft;
            $conversation->update(['conversation_state' => 'ordering', 'context_data' => $contextData]);

            $reviewHeader = !empty($updatedFieldDuringReview)
                ? "✅ **تم تحديث بياناتك! إليك مراجعة تفاصيل طلبك قبل التأكيد:**"
                : "🧾 **مراجعة تفاصيل طلبك قبل التأكيد:**";
            $reviewLines = [$reviewHeader, ''];
            if (!empty($draft['cart'])) {
                $reviewLines[] = $this->formatCartSummaryBlock($draft['cart']);
            } else {
                $reviewLines[] = '🛍️ **الطلب:** ' . trim((string) ($draft['values']['items'] ?? $draft['items'] ?? ''));
            }
            $reviewLines[] = '';
            $rName = trim((string) ($draft['values']['customer_name'] ?? $draft['name'] ?? ''));
            if ($rName !== '') {
                $reviewLines[] = "👤 الاسم: **{$rName}**";
            }
            $rPhone = trim((string) ($draft['values']['customer_phone'] ?? ''));
            if ($rPhone !== '') {
                $reviewLines[] = "📱 الجوال: {$rPhone}";
            }
            $rDel = trim((string) ($draft['values']['delivery_type'] ?? ''));
            $rAddr = trim((string) ($draft['values']['address'] ?? $draft['address'] ?? ''));
            if ($rDel !== '' || $rAddr !== '') {
                $delText = ($rDel !== '' && $rAddr !== '' && $rDel !== $rAddr) ? "{$rDel} — {$rAddr}" : ($rAddr ?: $rDel);
                $reviewLines[] = "🚚 الاستلام: {$delText}";
            }
            $rPay = trim((string) ($draft['values']['payment_method'] ?? ''));
            if ($rPay !== '') {
                $reviewLines[] = "💳 الدفع: {$rPay}";
            }
            $rNotes = trim((string) ($draft['values']['notes'] ?? ''));
            if ($rNotes !== '') {
                $reviewLines[] = "📝 ملاحظات: {$rNotes}";
            }
            $reviewLines[] = "\nهل البيانات صحيحة؟ اكتب **«تأكيد»** أو **«نعم»** لتسجيل الطلب فوراً (أو أضف منتج آخر لسلتك).";

            return [
                'reply' => implode("\n", $reviewLines),
                'conversation_state' => 'ordering',
                'intent' => 'order_review',
                'instagram_quick_replies' => $channel === 'instagram' ? [
                    ['title' => 'تأكيد الطلب ✅', 'payload' => 'CONFIRM_ORDER'],
                    ['title' => 'إضافة منتج آخر ➕', 'payload' => 'ADD_ANOTHER_ITEM'],
                    ['title' => 'إلغاء الطلب ❌', 'payload' => 'CLEAR_CART'],
                ] : null,
            ];
        }

        // All required fields collected -> build final structured line_items, validate stock, & persist ONE atomic Order
        $itemsSummary = trim((string) ($draft['values']['items'] ?? $draft['items'] ?? 'طلب عميل'));
        $customerName = trim((string) ($draft['values']['customer_name'] ?? $draft['name'] ?? ''))
            ?: ($this->resolveKnownCustomerName($conversation) ?: 'عميل');
        $addressText = trim((string) ($draft['values']['address'] ?? $draft['address'] ?? ''));
        $paymentMethod = trim((string) ($draft['values']['payment_method'] ?? '')) ?: null;
        $notesText = trim((string) ($draft['values']['notes'] ?? '')) ?: null;

        $customFieldsList = [];
        foreach ($fields as $f) {
            $v = trim((string) ($draft['values'][$f['key']] ?? ''));
            if ($v !== '') {
                $customFieldsList[] = [
                    'key' => $f['key'],
                    'label' => $f['label'],
                    'value' => $v,
                ];
            }
        }

        $lineItems = [];
        if (!empty($draft['cart'])) {
            foreach ($draft['cart'] as $ci) {
                $catItem = CatalogItem::where('company_id', $company->id)->find((int) ($ci['catalog_item_id'] ?? 0));
                if (!$catItem) {
                    continue;
                }
                $reqQty = max(1, (int) ($ci['quantity'] ?? 1));
                if (!$catItem->isInStock()) {
                    unset($contextData['order_draft']);
                    $conversation->update(['conversation_state' => 'browsing', 'context_data' => $contextData]);
                    return $this->buildOutOfStockAlternativesReply($company, $catItem);
                }
                if ($catItem->stock_quantity !== null && $catItem->stock_quantity < $reqQty) {
                    $contextData['order_draft'] = $draft;
                    $conversation->update(['conversation_state' => 'ordering', 'context_data' => $contextData]);
                    return [
                        'reply' => "عذراً، المتوفر حالياً من **{$catItem->name}** هو **{$catItem->stock_quantity}** قطعة فقط. يمكنك إرسال «تفريغ السلة» أو «حذف {$catItem->name}» لتعديل الطلب.",
                        'conversation_state' => 'ordering',
                        'intent' => 'order_insufficient_stock',
                    ];
                }
                $unit = round((float) $catItem->price, 2);
                $lineItems[] = [
                    'catalog_item_id' => $catItem->id,
                    'name' => $catItem->name,
                    'sku' => $catItem->sku,
                    'category' => $catItem->category,
                    'unit_price' => $unit,
                    'quantity' => $reqQty,
                    'subtotal' => round($unit * $reqQty, 2),
                    'variant_choice' => $ci['variant_choice'] ?? null,
                    'currency' => $catItem->currency ?: 'ر.س',
                    'instagram_post_id' => $ci['instagram_post_id'] ?? null,
                    'instagram_media_id' => $ci['instagram_media_id'] ?? null,
                ];
            }
        }

        $catalogEstimate = ['total' => null, 'currency' => 'ر.س'];
        if (!empty($lineItems)) {
            $catalogEstimate['total'] = round(array_sum(array_column($lineItems, 'subtotal')), 2);
            $catalogEstimate['currency'] = $lineItems[0]['currency'] ?? 'ر.س';
            $itemsSummary = implode(' + ', array_map(
                fn ($li) => $li['name'] . (!empty($li['variant_choice']) ? " ({$li['variant_choice']})" : '') . " × {$li['quantity']}",
                $lineItems
            ));
        } else {
            $fallbackEst = $this->estimateOrderTotalFromCatalog($company, $itemsSummary);
            $catalogEstimate['total'] = $fallbackEst['total'];
            $catalogEstimate['currency'] = $fallbackEst['currency'];
        }

        $resolvedItemId = !empty($lineItems[0]['catalog_item_id'])
            ? (int) $lineItems[0]['catalog_item_id']
            : (!empty($draft['catalog_item_id']) ? (int) $draft['catalog_item_id'] : (!empty($contextData['active_catalog_item_id']) ? (int) $contextData['active_catalog_item_id'] : null));
        $resolvedQty = !empty($lineItems)
            ? array_sum(array_column($lineItems, 'quantity'))
            : max(1, (int) ($draft['quantity'] ?? 1));
        $resolvedPostId = !empty($lineItems[0]['instagram_post_id'])
            ? (int) $lineItems[0]['instagram_post_id']
            : (!empty($draft['instagram_post_id']) ? (int) $draft['instagram_post_id'] : (!empty($contextData['active_instagram_post_id']) ? (int) $contextData['active_instagram_post_id'] : null));
        $resolvedMediaId = !empty($lineItems[0]['instagram_media_id'])
            ? (string) $lineItems[0]['instagram_media_id']
            : (!empty($draft['instagram_media_id']) ? (string) $draft['instagram_media_id'] : (!empty($contextData['active_instagram_media_id']) ? (string) $contextData['active_instagram_media_id'] : null));

        $order = DB::transaction(function () use (
            $company,
            $conversation,
            $channel,
            $draft,
            $customerName,
            $itemsSummary,
            $lineItems,
            $addressText,
            $paymentMethod,
            $notesText,
            $customFieldsList,
            $catalogEstimate,
            $resolvedItemId,
            $resolvedQty,
            $resolvedPostId,
            $resolvedMediaId
        ) {
            $order = Order::create([
                'company_id' => $company->id,
                'catalog_item_id' => $resolvedItemId,
                'instagram_post_id' => $resolvedPostId,
                'instagram_media_id' => $resolvedMediaId,
                'conversation_id' => $conversation->id,
                'order_code' => Order::generateCode($company->id),
                'channel' => $channel,
                'source' => $draft['source'] ?? $channel,
                'customer_phone' => $conversation->customer_phone,
                'customer_name' => $customerName,
                'items_summary' => $itemsSummary . (empty($lineItems) && !empty($draft['variant_choice']) ? " ({$draft['variant_choice']})" : ''),
                'line_items' => !empty($lineItems) ? $lineItems : null,
                'quantity' => $resolvedQty,
                'variant_choice' => $lineItems[0]['variant_choice'] ?? ($draft['variant_choice'] ?? null),
                'delivery_address' => $addressText !== '' ? $addressText : null,
                'payment_method' => $paymentMethod,
                'notes' => $notesText,
                'custom_fields' => $customFieldsList,
                'estimated_total' => $catalogEstimate['total'],
                'status' => 'new',
            ]);

            if (!empty($lineItems)) {
                $postRevenues = [];
                foreach ($lineItems as $li) {
                    $catItem = CatalogItem::where('company_id', $company->id)->lockForUpdate()->find((int) $li['catalog_item_id']);
                    if ($catItem && $catItem->stock_quantity !== null) {
                        $newQty = max(0, $catItem->stock_quantity - (int) $li['quantity']);
                        $catItem->update([
                            'stock_quantity' => $newQty,
                            'is_available' => $newQty > 0 ? $catItem->is_available : false,
                        ]);
                    }
                    if (!empty($li['instagram_post_id'])) {
                        $pid = (int) $li['instagram_post_id'];
                        $postRevenues[$pid] = ($postRevenues[$pid] ?? 0.0) + (float) $li['subtotal'];
                    }
                }
                foreach ($postRevenues as $pid => $rev) {
                    $igPost = InstagramPost::where('company_id', $company->id)->lockForUpdate()->find($pid);
                    if ($igPost) {
                        $igPost->update([
                            'orders_count' => $igPost->orders_count + 1,
                            'orders_revenue' => round((float) $igPost->orders_revenue + $rev, 2),
                        ]);
                    }
                }
            } else {
                if ($resolvedItemId) {
                    $catItem = CatalogItem::where('company_id', $company->id)->lockForUpdate()->find($resolvedItemId);
                    if ($catItem && $catItem->stock_quantity !== null) {
                        $newQty = max(0, $catItem->stock_quantity - $resolvedQty);
                        $catItem->update([
                            'stock_quantity' => $newQty,
                            'is_available' => $newQty > 0 ? $catItem->is_available : false,
                        ]);
                    }
                }
                if ($resolvedPostId) {
                    $igPost = InstagramPost::where('company_id', $company->id)->lockForUpdate()->find($resolvedPostId);
                    if ($igPost) {
                        $igPost->update([
                            'orders_count' => $igPost->orders_count + 1,
                            'orders_revenue' => round((float) $igPost->orders_revenue + (float) ($catalogEstimate['total'] ?? 0), 2),
                        ]);
                    }
                }
            }

            return $order;
        });

        SystemNotification::create([
            'company_id' => $company->id,
            'title' => "طلب شراء جديد ({$order->order_code})",
            'message' => "طلب جديد من {$order->customer_name}: {$order->items_summary}",
            'type' => 'info',
        ]);

        unset($contextData['order_draft'], $contextData['active_catalog_item_id']);
        $contextData['last_intent'] = 'order_created';
        $conversation->update([
            'customer_name' => ($customerName !== 'عميل' ? $customerName : null) ?: $conversation->customer_name,
            'conversation_state' => 'browsing',
            'context_data' => $contextData,
        ]);

        $totalLine = $catalogEstimate['total'] !== null
            ? "\n💰 الإجمالي: {$catalogEstimate['total']} {$catalogEstimate['currency']}"
            : '';
        $phoneVal = trim((string) ($draft['values']['customer_phone'] ?? ''));
        $phoneLine = $phoneVal !== '' ? "\n📱 الجوال: {$phoneVal}" : '';
        $addressLine = $order->delivery_address ? "\n🚚 الاستلام: {$order->delivery_address}" : '';
        $paymentLine = $order->payment_method ? "\n💳 الدفع: {$order->payment_method}" : '';
        $notesLine = $order->notes ? "\n📝 ملاحظات: {$order->notes}" : '';

        return [
            'reply' => "✅ تم تأكيد وتسجيل طلبك بنجاح!\n"
                . "──────────\n"
                . "🔖 رقم الطلب: {$order->order_code}\n"
                . "👤 الاسم: {$order->customer_name}{$phoneLine}\n"
                . "🛍️ الطلب: {$order->items_summary}{$totalLine}{$addressLine}{$paymentLine}{$notesLine}\n"
                . "──────────\n"
                . '📦 سيصلك تحديث فوري هنا أول ما يجهز طلبك.',
            'conversation_state' => 'browsing',
            'intent' => 'order_created',
            'instagram_quick_replies' => $channel === 'instagram' ? [
                ['title' => 'تتبع طلبي 📦', 'payload' => "تتبع الطلب {$order->order_code}"],
                ['title' => 'عرض الكتالوج 📋', 'payload' => 'BROWSE_CATALOG'],
            ] : null,
        ];
    }

    /**
     * Warm, mobile-friendly Arabic question for each order collection step.
     */
    protected function friendlyOrderFieldQuestion(array $field, string $channel): string
    {
        $key = (string) ($field['key'] ?? '');
        $label = trim((string) ($field['label'] ?? 'البيانات المطلوبة'));
        $isRichChannel = $channel === 'instagram';

        return match ($key) {
            'delivery_type' => $isRichChannel
                ? "🚚 كيف تفضل استلام طلبك؟\nاختر من الأزرار بالأسفل 👇"
                : "🚚 كيف تفضل استلام طلبك؟ (توصيل أو استلام من المتجر)",
            'address' => "📍 ما المدينة والحي (أو عنوان التوصيل)؟",
            'customer_name' => "👤 ما الاسم الكريم لتسجيل الطلب باسمك؟",
            'customer_phone' => "📱 ما رقم جوالك للتواصل عند التجهيز والتوصيل؟",
            'payment_method' => $isRichChannel
                ? "💳 كيف تفضل الدفع؟\nاختر الطريقة المناسبة من الأسفل 👇"
                : "💳 كيف تفضل الدفع؟ (عند الاستلام أو تحويل بنكي)",
            'items' => $isRichChannel
                ? "🛍️ ما المنتجات التي تحب تطلبها؟\nاكتب اسم المنتج أو رقمه، أو اضغط «عرض الكتالوج 📋» بالأسفل."
                : "🛍️ ما المنتجات التي تحب تطلبها؟ اكتب اسم المنتج والكمية وسأجهزه لك فوراً.",
            'notes' => "📝 هل عندك أي ملاحظة خاصة (مثل كتابة اسم أو تغليف هدية)؟\nأرسلها الآن أو اكتب «لا» للمتابعة.",
            default => "تفضل بتزويدي بـ {$label} للمتابعة:" . (!empty($field['prompt']) ? "\n({$field['prompt']})" : ''),
        };
    }

    protected function friendlyShortFieldReminder(string $fieldKey, string $label): string
    {
        return match ($fieldKey) {
            'delivery_type' => 'اختر طريقة الاستلام بالأسفل (توصيل أو استلام من المتجر) لنكمل طلبك 👇',
            'address' => 'أرسل عنوان التوصيل (المدينة والحي) لنكمل طلبك 📍',
            'customer_name' => 'أرسل اسمك الكريم لنكمل تسجيل طلبك 👤',
            'customer_phone' => 'أرسل رقم جوالك لنكمل تسجيل طلبك 📱',
            'payment_method' => 'اختر طريقة الدفع المناسبة بالأسفل لنكمل طلبك 💳',
            default => "أرسل {$label} لنكمل طلبك فوراً.",
        };
    }

    /**
     * Build contextual Quick Reply buttons for the currently requested Order Settings field.
     *
     * @return array<int, array{title: string, payload: string}>|null
     */
    protected function quickRepliesForOrderField(string $fieldKey, string $channel): ?array
    {
        if ($channel !== 'instagram') {
            return null;
        }

        return match ($fieldKey) {
            'delivery_type' => [
                ['title' => 'توصيل 🚚', 'payload' => 'توصيل'],
                ['title' => 'استلام من المتجر 🏪', 'payload' => 'استلام من المتجر'],
                ['title' => 'عرض السلة 🛒', 'payload' => 'VIEW_CART'],
            ],
            'payment_method' => [
                ['title' => 'عند الاستلام 💵', 'payload' => 'عند الاستلام'],
                ['title' => 'تحويل بنكي 🏦', 'payload' => 'تحويل بنكي'],
                ['title' => 'إلغاء الطلب ❌', 'payload' => 'CLEAR_CART'],
            ],
            'items' => [
                ['title' => 'عرض الكتالوج 📋', 'payload' => 'BROWSE_CATALOG'],
                ['title' => 'إلغاء الطلب ❌', 'payload' => 'CLEAR_CART'],
            ],
            default => [
                ['title' => 'عرض السلة 🛒', 'payload' => 'VIEW_CART'],
                ['title' => 'إضافة منتج آخر ➕', 'payload' => 'ADD_ANOTHER_ITEM'],
                ['title' => 'إلغاء الطلب ❌', 'payload' => 'CLEAR_CART'],
            ],
        };
    }

    /**
     * Extract (or update) order fields naturally from a free-form Arabic sentence (without requiring "label: value" format).
     */
    protected function extractInlineOrderFieldsFromNaturalText(
        string $rawTrim,
        string $normMsg,
        array $fields,
        array &$draft,
        bool $allowOverwrite = false
    ): bool {
        $fieldKeys = array_column($fields, 'key');
        $ascii = strtr($rawTrim, ['٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9']);
        $hasEditVerb = (bool) preg_match('/(?:عدل|عدلي|تعديل|غير|غيري|تغيير|صحح|بدل|خلي|خليه|اسمي|الاسم|جوالي|رقمي|عنواني|العنوان)/u', $normMsg);
        $canOverwrite = $allowOverwrite || $hasEditVerb;
        $extracted = false;

        // 1. Inline phone number (e.g. "جوالي 0551234567" or "غير الرقم 055...")
        if (in_array('customer_phone', $fieldKeys, true) && (empty($draft['values']['customer_phone']) || $canOverwrite)) {
            if (preg_match('/(?<!\d)(?:\+?\d[\d\s\-]{7,15}\d)(?!\d)/', $ascii, $pm)) {
                $digits = preg_replace('/\D/', '', $pm[0]) ?? '';
                if (strlen($digits) >= 8 && strlen($digits) <= 15) {
                    $draft['values']['customer_phone'] = $digits;
                    $extracted = true;
                }
            }
        }

        // 2. Inline customer name (e.g. "اسمي انور سالم", "الاسم انور سالم", "عدلي الاسم انور سالم", "غير الاسم الى انور سالم")
        // Avoid false match on customization phrases like "تكتب اسمي علا كوب سيراميك"
        if (in_array('customer_name', $fieldKeys, true) && (empty($draft['values']['customer_name']) || $canOverwrite)) {
            if (preg_match('/(?<!تكتب\s)(?<!يكتب\s)(?<!اكتب\s)(?<!تطبع\s)(?<!يطبع\s)(?<!اطبع\s)(?:(?:عدل|عدلي|غير|غيري|صحح|خلي|خليه)\s+)?(?:اسمي|الاسم(?:\s*الكامل)?|اسم\s*العميل)\s*(?:هو|الى|إلى|لـ|:)?\s*([\p{Arabic}A-Za-z\s]{2,50}?)(?=\s+(?:و?جوال|و?رقم|و?هاتف|و?توصيل|و?استلام|و?عنوان|و?في|و?حي|و?الرياض|و?جده|و?الدمام|\d{7,})|$|[،,\n])/u', $rawTrim, $nm)) {
                $cleanName = trim((string) preg_replace('/^(?:هو|الى|إلى|لـ)\s+/u', '', trim($nm[1])));
                $cleanNameNorm = $this->normalizeArabic($cleanName);
                $isCustomizationTarget = (bool) preg_match('/^(?:علا|علي|على|فوق)\b|\b(?:كوب|مج|سيراميك|زجاجي|فازه|صينيه|شمعه|بوكس|هديه|منتج)\b/u', $cleanNameNorm);
                if (mb_strlen($cleanName) >= 2 && !$isCustomizationTarget) {
                    $draft['values']['customer_name'] = $cleanName;
                    $draft['name'] = $cleanName;
                    $extracted = true;
                }
            }
        }

        // 3. Inline delivery_type + address together (e.g. "توصيل لحي العليا بالرياض" or "استلام من المتجر")
        if (in_array('delivery_type', $fieldKeys, true) && (empty($draft['values']['delivery_type']) || $canOverwrite)) {
            if (preg_match('/(استلام\s*(?:من\s*)?(?:المتجر|الفرع)|استلمها?\s*بنفسي|حضوري|pickup)/ui', $normMsg)) {
                $draft['values']['delivery_type'] = 'استلام من المتجر';
                $draft['values']['address'] = 'استلام من المتجر';
                $draft['address'] = 'استلام من المتجر';
                $extracted = true;
            } elseif (preg_match('/(توصيل|توصل|وصلها|شحن|ديليفري|delivery)/ui', $normMsg)) {
                $draft['values']['delivery_type'] = 'توصيل';
                if (($draft['values']['address'] ?? '') === 'استلام من المتجر') {
                    $draft['values']['address'] = '';
                    $draft['address'] = null;
                }
                $extracted = true;
            }
        }

        if (in_array('address', $fieldKeys, true) && (empty($draft['values']['address']) || $canOverwrite)) {
            if (preg_match('/(?:توصيل|توصل|وصلها|شحن|عنواني|العنوان)\s*(?:الى|إلى|لـ|ل|في|على|:)?\s*([\p{Arabic}A-Za-z0-9\s،,\-]{4,120})/u', $rawTrim, $am)) {
                $addrCandidate = trim((string) preg_replace('/^(?:لو\s*سمحت|من\s*فضلك|الرجاء|ابي|ابغى|ابغا|هو)\s*/u', '', trim($am[1])));
                $addrCandidate = trim((string) preg_replace('/(?:\s+(?:و?جوال|و?رقم|و?هاتف|و?دفع|و?الدفع|و?تحويل|و?كاش).*)$/u', '', $addrCandidate));
                if (mb_strlen($addrCandidate) >= 4 && !preg_match('/^(?:توصيل|شحن|من\s*المتجر|الطلب|المتجر)$/ui', $this->normalizeArabic($addrCandidate))) {
                    $draft['values']['address'] = $addrCandidate;
                    $draft['address'] = $addrCandidate;
                    $extracted = true;
                }
            }
        }

        // 4. Inline payment method (e.g. "الدفع عند الاستلام" / "تحويل بنكي" / "كاش")
        if (in_array('payment_method', $fieldKeys, true) && (empty($draft['values']['payment_method']) || $canOverwrite)) {
            if (preg_match('/(عند\s*الاستلام|كاش|نقد|cod)/ui', $normMsg)) {
                $draft['values']['payment_method'] = 'الدفع عند الاستلام';
                $extracted = true;
            } elseif (preg_match('/(تحويل\s*بنكي|تحويل|حواله|بنكي)/ui', $normMsg)) {
                $draft['values']['payment_method'] = 'تحويل بنكي';
                $extracted = true;
            } elseif (preg_match('/(مدي|بطاقه|تابي|تمارا|شبكه)/ui', $normMsg, $payM)) {
                $draft['values']['payment_method'] = trim($payM[1]);
                $extracted = true;
            }
        }

        // 5. Inline customization / special notes (e.g. "تكتب اسمي على الكوب", "تطبع عليه عبارة ...", "تغليف هدية")
        if (empty($draft['values']['notes']) || $canOverwrite) {
            if (preg_match('/((?:تكتب|يكتب|اكتب|كتابه|تطبع|يطبع|اطبع|طباعه|تنقش|نقش|تغليف\s*هدي[هة]|عباره|عبارة|مكتوب\s*عليه|تخصيص)\s*[^\n،,]{2,100})/ui', $rawTrim, $noteM)) {
                $noteClean = trim($noteM[1]);
                if (mb_strlen($noteClean) >= 4) {
                    $draft['values']['notes'] = $noteClean;
                    $extracted = true;
                }
            }
        }

        return $extracted;
    }

    /**
     * Coordinate automated complaint/ticket capture when the `complaints` module is enabled.
     *
     * @return array{reply: string, conversation_state: string, intent: string}|null
     */
    protected function handleComplaintFlowIfActive(
        Company $company,
        Conversation $conversation,
        string $incomingMessage,
        string $channel
    ): ?array {
        $contextData = is_array($conversation->context_data) ? $conversation->context_data : [];
        $hasDraft = $this->expireModuleDraftIfStale($conversation, $contextData, 'complaint_draft');
        $normMsg = $this->normalizeArabic($incomingMessage);
        $rawTrim = trim($incomingMessage);

        $hasTicketCode = (bool) preg_match('/\b(TKT-[A-Z0-9-]+)\b/i', $rawTrim, $tktMatch);
        $isTicketTrack = $hasTicketCode || (bool) preg_match('/(حالة الشكوي|وين شكوتي|تتبع التذكره|حالة التذكره|متابعه الشكوي|وش صار في شكوتي|ticket status)/ui', $normMsg);
        if ($isTicketTrack && !$hasDraft) {
            $ticketLookup = null;
            if ($hasTicketCode) {
                $ticketLookup = Complaint::where('company_id', $company->id)
                    ->whereRaw('UPPER(ticket_code) = ?', [strtoupper($tktMatch[1])])
                    ->first();
            }
            if (!$ticketLookup && !$hasTicketCode) {
                $ticketLookup = Complaint::where('company_id', $company->id)
                    ->where('customer_phone', $conversation->customer_phone)
                    ->latest('id')
                    ->first();
            }

            if (!$ticketLookup) {
                return [
                    'reply' => 'لم نجد تذكرة شكوى مسجلة بهذا الرقم حالياً. يمكنك إرسال «عندي شكوى» وسنفتح لك تذكرة فورية.',
                    'conversation_state' => 'browsing',
                    'intent' => 'complaint_not_found',
                ];
            }

            return [
                'reply' => "🎫 **متابعة تذكرة الشكوى لدى {$company->name}:**\n"
                    . "• رقم التذكرة: **{$ticketLookup->ticket_code}**\n"
                    . "• الحالة الحالية: **{$ticketLookup->statusLabelArabic()}**\n"
                    . "• الموضوع: {$ticketLookup->subject}"
                    . ($ticketLookup->resolution_note ? "\n• رد الإدارة: {$ticketLookup->resolution_note}" : ''),
                'conversation_state' => 'browsing',
                'intent' => 'complaint_tracking',
            ];
        }

        $isComplaintTrigger = (bool) preg_match('/(عندي شكوي|ابغي اشتكي|ابغا اشتكي|اريد اشتكي|اقدم شكوي|تقديم شكوي|ارفع شكوي|رفع شكوي|فتح شكوي|تذكره شكوي|اشتكي|بشتكي|شكوي|منتج تالف|الطلب ناقص|تاخر الطلب|استرجاع|استبدال|سوء خدمه|complaint|report issue)/ui', $normMsg);

        if (!$hasDraft && !$isComplaintTrigger) {
            return null;
        }

        if ($hasDraft && $this->isBookingAbandonmentMessage($normMsg, false)) {
            unset($contextData['complaint_draft']);
            $conversation->update(['conversation_state' => 'browsing', 'context_data' => $contextData]);

            return [
                'reply' => 'تم إلغاء فتح تذكرة الشكوى. كيف يمكنني مساعدتك؟',
                'conversation_state' => 'browsing',
                'intent' => 'complaint_cancelled',
            ];
        }

        $cfg = ComplaintSettings::forCompany($company);
        $fields = $cfg['fields'];
        $collectionMode = $cfg['collection_mode'];
        $welcomeMsg = $cfg['welcome_message'];

        $strippedTrigger = trim((string) preg_replace(
            '/^(?:السلام\s+عليكم\s*|مرحبا\s*|اهلا\s*)?(?:كيف\s*|ممكن\s*)?(?:عندي\s*|ابغى\s*|ابغي\s*|ابغا\s*|اريد\s*|ممكن\s*)?(?:اقدم\s*|تقديم\s*|ارفع\s*|رفع\s*|فتح\s*|تفاصيل\s*)?(?:تذكرة\s*)?(?:الشكوى|شكوى|شكوي|أشتكي|اشتكي|بشتكي|complaint|report\s+issue)\s*[:\-،]?\s*/ui',
            '',
            $rawTrim
        ));
        $isBareTrigger = $isComplaintTrigger && $this->isBareComplaintIntent($normMsg);
        $isFreshStart = !$hasDraft || $isBareTrigger;

        if ($isFreshStart) {
            unset($contextData['booking_draft']);
            $draft = [
                'values' => [],
                'last_asked' => null,
                'asked_overview' => false,
                'updated_at' => Carbon::now()->toIso8601String(),
            ];
        } else {
            $draft = $contextData['complaint_draft'];
            if (!isset($draft['values']) || !is_array($draft['values'])) {
                $draft['values'] = [];
                if (!empty($draft['details'])) {
                    $draft['values']['details'] = $draft['details'];
                }
                if (!empty($draft['name'])) {
                    $draft['values']['customer_name'] = $draft['name'];
                }
            }
        }

        // Only auto-fill customer name when using default (non-customized) complaint fields
        $hasNameField = collect($fields)->contains(fn($f) => $f['key'] === 'customer_name');
        if (!($cfg['is_customized'] ?? false) && $hasNameField && empty($draft['values']['customer_name'])) {
            $knownName = $this->resolveKnownCustomerName($conversation);
            if ($knownName) {
                $draft['values']['customer_name'] = $knownName;
            }
        }

        if ($hasDraft && !$isFreshStart && empty($draft['values']) && $this->isBookingGreetingMessage($normMsg)) {
            unset($contextData['complaint_draft']);
            $conversation->update(['conversation_state' => 'browsing', 'context_data' => $contextData]);

            return null;
        }

        $missingBefore = array_values(array_filter(
            $fields,
            fn($f) => trim((string) ($draft['values'][$f['key']] ?? '')) === ''
        ));

        $textToParse = ($isComplaintTrigger && $strippedTrigger !== '') ? $strippedTrigger : $rawTrim;

        if ($isFreshStart) {
            $extracted = $this->extractComplaintFieldsFromMessage($rawTrim, $fields, $missingBefore, false);
            foreach ($extracted as $k => $v) {
                $draft['values'][$k] = $v;
            }

            if (
                !($cfg['is_customized'] ?? false)
                && empty($extracted)
                && !$isBareTrigger
                && mb_strlen($strippedTrigger) >= 12
            ) {
                $hasDetailsField = collect($fields)->contains(fn($f) => $f['key'] === 'details');
                $hasSubjectField = collect($fields)->contains(fn($f) => $f['key'] === 'subject');

                if ($hasDetailsField && empty($draft['values']['details'])) {
                    $draft['values']['details'] = $rawTrim;
                } elseif ($hasSubjectField && empty($draft['values']['subject'])) {
                    $draft['values']['subject'] = $strippedTrigger;
                }
            }
        } elseif (!$isBareTrigger) {
            $extracted = $this->extractComplaintFieldsFromMessage(
                $textToParse,
                $fields,
                $missingBefore,
                (bool) ($draft['asked_overview'] ?? false)
            );
            foreach ($extracted as $k => $v) {
                $draft['values'][$k] = $v;
            }

            if (
                empty($extracted)
                && !empty($draft['last_asked'])
                && trim((string) ($draft['values'][$draft['last_asked']] ?? '')) === ''
            ) {
                $draft['values'][$draft['last_asked']] = ($isComplaintTrigger && $strippedTrigger !== '')
                    ? $strippedTrigger
                    : $rawTrim;
            }
        }

        $missingRequired = array_values(array_filter(
            $fields,
            fn($f) => ($f['required'] ?? true) && trim((string) ($draft['values'][$f['key']] ?? '')) === ''
        ));

        if (!empty($missingRequired)) {
            $nextField = $missingRequired[0];
            $draft['last_asked'] = $nextField['key'];
            $draft['updated_at'] = Carbon::now()->toIso8601String();

            $welcome = $welcomeMsg !== '' ? $welcomeMsg : "نأسف جداً لأي إزعاج واجهته مع **{$company->name}**.";

            if ($isFreshStart && $collectionMode === 'all_at_once') {
                $draft['asked_overview'] = true;
                $listLines = array_map(
                    fn($f) => "• **{$f['label']}**" . (!empty($f['prompt']) ? " ({$f['prompt']})" : ''),
                    $missingRequired
                );
                $reply = $welcome . "\nلفتح تذكرة الشكوى، يرجى تزويدي بالمعلومات التالية:\n"
                    . implode("\n", $listLines);
            } else {
                $draft['asked_overview'] = false;
                $prefix = $isFreshStart ? ($welcome . "\n") : 'شكراً لك. ';
                $promptHint = !empty($nextField['prompt']) ? "\n({$nextField['prompt']})" : '';
                $reply = "{$prefix}يرجى تزويدي بـ **{$nextField['label']}** للمتابعة.{$promptHint}";
            }

            $contextData['complaint_draft'] = $draft;
            $conversation->update(['conversation_state' => 'complaint', 'context_data' => $contextData]);

            return [
                'reply' => $reply,
                'conversation_state' => 'complaint',
                'intent' => 'complaint_ask_' . $nextField['key'],
            ];
        }

        $customFieldsList = [];
        $allValueText = '';
        $summaryLines = [];
        $detailLines = [];

        foreach ($fields as $f) {
            $val = trim((string) ($draft['values'][$f['key']] ?? ''));
            if ($val === '') {
                continue;
            }
            $customFieldsList[] = [
                'key' => $f['key'],
                'label' => $f['label'],
                'value' => $val,
            ];
            $allValueText .= ' ' . $val;
            $summaryLines[] = "• **{$f['label']}:** {$val}";
            if ($f['key'] !== 'customer_name') {
                $detailLines[] = "{$f['label']}: {$val}";
            }
        }

        $customerName = trim((string) ($draft['values']['customer_name'] ?? ''))
            ?: ($this->resolveKnownCustomerName($conversation) ?: 'عميل');

        $detailsText = trim((string) ($draft['values']['details'] ?? ''));
        if ($detailsText === '') {
            $detailsText = !empty($detailLines) ? implode("\n", $detailLines) : $rawTrim;
        } elseif (count($detailLines) > 1) {
            $detailsText = implode("\n", $detailLines);
        }

        $subjectText = trim((string) ($draft['values']['subject'] ?? ''));
        if ($subjectText === '') {
            $firstNonName = collect($customFieldsList)->first(fn($x) => $x['key'] !== 'customer_name');
            $subjectText = mb_substr((string) ($firstNonName['value'] ?? $detailsText), 0, 80);
        }

        $priority = preg_match('/(عاجل|مستعجل|طارئ|تالف|مكسور|سيئ جدا|فورا)/ui', $normMsg . ' ' . $allValueText)
            ? 'urgent'
            : 'normal';

        $ticket = Complaint::create([
            'company_id' => $company->id,
            'conversation_id' => $conversation->id,
            'ticket_code' => Complaint::generateCode($company->id),
            'channel' => $channel,
            'customer_phone' => $conversation->customer_phone,
            'customer_name' => $customerName,
            'subject' => mb_substr($subjectText, 0, 180),
            'details' => $detailsText,
            'custom_fields' => $customFieldsList,
            'priority' => $priority,
            'status' => 'open',
        ]);

        SystemNotification::create([
            'company_id' => $company->id,
            'title' => "تذكرة شكوى جديدة ({$ticket->ticket_code})",
            'message' => "تذكرة من {$ticket->customer_name}: {$ticket->subject}",
            'type' => 'warning',
        ]);

        unset($contextData['complaint_draft']);
        $isCleanCustomerName = $customerName !== 'عميل'
            && mb_strlen($customerName) <= 45
            && !preg_match('/(شكوى|شكوي|مشكلة|مشكله|تأخر|تاخر|المفروض|تردون|تذكير|حجز|موعد|\?|؟)/u', $customerName);

        $contextData['last_intent'] = 'complaint_created';
        $conversation->update([
            'customer_name' => $isCleanCustomerName ? $customerName : $conversation->customer_name,
            'conversation_state' => 'browsing',
            'context_data' => $contextData,
        ]);

        return [
            'reply' => "🎫 **تم تسجيل تذكرتك ورفعها للإدارة المختصة في {$company->name}**\n\n"
                . "• رقم التذكرة: **{$ticket->ticket_code}**\n"
                . "• الحالة: **مفتوحة للمعالجة**\n"
                . (!empty($summaryLines) ? "\n" . implode("\n", $summaryLines) . "\n\n" : "\n")
                . 'نقدّر تواصلك وسيصلك الرد أو الحل هنا في أقرب وقت.',
            'conversation_state' => 'browsing',
            'intent' => 'complaint_created',
        ];
    }

    /**
     * Detect intent-only complaint phrases ("كيف ممكن اقدم شكوى", "ابغا اقدم شكوى", "عندي شكوى")
     * that carry no actual complaint details yet.
     */
    protected function isBareComplaintIntent(string $normMsg): bool
    {
        $filler = [
            'السلام',
            'عليكم',
            'مرحبا',
            'اهلا',
            'لو',
            'سمحت',
            'من',
            'فضلك',
            'كيف',
            'ممكن',
            'ابي',
            'ابغي',
            'ابغا',
            'اريد',
            'ودي',
            'بدي',
            'محتاج',
            'احتاج',
            'عندي',
            'اقدم',
            'تقديم',
            'ارفع',
            'رفع',
            'اسجل',
            'تسجيل',
            'افتح',
            'فتح',
            'اعمل',
            'اسوي',
            'اشتكي',
            'بشتكي',
            'شكوي',
            'الشكوي',
            'تذكره',
            'تفاصيل',
            'مشكله',
            'علي',
            'الي',
            'في',
            'عن',
            'لكم',
            'عندكم',
            'يا',
            'هلا',
            'complaint',
            'report',
            'issue',
            'submit',
            'open',
            'ticket',
            'how',
            'can',
            'i',
            'want',
            'to',
            'a',
            'an',
        ];

        $tokens = preg_split('/\s+/u', trim($normMsg), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $remaining = array_values(array_diff($tokens, $filler));
        $joined = implode(' ', $remaining);

        return mb_strlen($joined) < 8 || count($remaining) < 2;
    }

    /**
     * Extract configured complaint fields from labeled lines or ordered multi-line answers.
     */
    protected function extractComplaintFieldsFromMessage(
        string $rawMsg,
        array $fields,
        array $missingFields,
        bool $allowPositionalLines = false
    ): array {
        $extracted = [];
        $lines = preg_split('/\r?\n/u', trim($rawMsg)) ?: [];
        $lines = array_values(array_filter(array_map('trim', $lines), fn($l) => $l !== ''));

        $synonyms = [
            'subject' => ['عنوان المشكله', 'عنوان الشكوي', 'العنوان', 'الموضوع', 'سبب الشكوي'],
            'details' => ['شرح المشكله', 'تفاصيل المشكله', 'تفاصيل الشكوي', 'الشرح', 'التفاصيل'],
            'incident_time' => ['وقت المشكله', 'وقت حدوث المشكله', 'تاريخ المشكله', 'الوقت', 'متى'],
            'incident_location' => ['اين واجهتك المشكله', 'اين واجهتك', 'مكان المشكله', 'المكان', 'الموقع', 'الفرع', 'القسم'],
            'reference_number' => ['رقم الطلب', 'رقم الموعد', 'رقم الحجز', 'المرجع'],
            'customer_name' => ['الاسم الكريم', 'الاسم', 'اسمي'],
        ];

        $matchFieldKey = function (string $normLabel) use ($fields, $synonyms): ?string {
            // 1. Exact match on configured field label
            foreach ($fields as $f) {
                if ($normLabel === $this->normalizeArabic((string) $f['label'])) {
                    return $f['key'];
                }
            }
            // 2. Exact match on synonyms
            foreach ($fields as $f) {
                if (in_array($normLabel, $synonyms[$f['key']] ?? [], true)) {
                    return $f['key'];
                }
            }
            // 3. Substring match on configured field label
            foreach ($fields as $f) {
                $normFieldLabel = $this->normalizeArabic((string) $f['label']);
                if ($normFieldLabel !== '' && (str_contains($normFieldLabel, $normLabel) || str_contains($normLabel, $normFieldLabel))) {
                    return $f['key'];
                }
            }
            // 4. Substring match on specific synonyms
            foreach ($fields as $f) {
                foreach (($synonyms[$f['key']] ?? []) as $syn) {
                    if ($syn !== '' && str_contains($normLabel, $syn)) {
                        return $f['key'];
                    }
                }
            }

            return null;
        };

        $currentKey = null;
        foreach ($lines as $line) {
            $cleanedLine = trim((string) preg_replace('/^[•\-\*]\s*/u', '', $line));
            if (preg_match('/^([^:：]{2,60})\s*[:：]\s*(.+)$/u', $cleanedLine, $m)) {
                $normLabel = $this->normalizeArabic(trim($m[1]));
                $val = trim($m[2]);
                $matchedKey = $matchFieldKey($normLabel);

                if ($matchedKey !== null && $val !== '') {
                    $extracted[$matchedKey] = $val;
                    $currentKey = $matchedKey;
                    continue;
                }
            }

            if ($currentKey !== null && isset($extracted[$currentKey])) {
                $extracted[$currentKey] .= "\n" . $cleanedLine;
            }
        }

        if (empty($extracted) && $allowPositionalLines && count($lines) >= 2 && count($missingFields) >= 2) {
            if (count($lines) <= count($missingFields)) {
                foreach ($lines as $idx => $line) {
                    $val = trim((string) preg_replace('/^(?:\d+[\.\-\)]\s*|[•\-\*]\s*)/u', '', $line));
                    if ($val !== '' && isset($missingFields[$idx])) {
                        $extracted[$missingFields[$idx]['key']] = $val;
                    }
                }
            }
        }

        return $extracted;
    }

    /**
     * Coordinate automated lead & quote capture when the `leads` module is enabled.
     *
     * @return array{reply: string, conversation_state: string, intent: string}|null
     */
    protected function handleLeadFlowIfActive(
        Company $company,
        Conversation $conversation,
        string $incomingMessage,
        string $channel
    ): ?array {
        $contextData = is_array($conversation->context_data) ? $conversation->context_data : [];
        $hasDraft = $this->expireModuleDraftIfStale($conversation, $contextData, 'lead_draft');
        $normMsg = $this->normalizeArabic($incomingMessage);
        $rawTrim = trim($incomingMessage);

        $isLeadTrigger = (bool) preg_match('/(عرض سعر|طلب عرض سعر|تسعيره|تسعيرة|ابغي استشاره|ابغا استشارة|مهتم ب|اريد التسجيل في|سجلني في الدوره|شراء عقار|طلب معاينه|price quote|request quote)/ui', $normMsg);

        if (!$hasDraft && !$isLeadTrigger) {
            return null;
        }

        if ($hasDraft && $this->isBookingAbandonmentMessage($normMsg, false)) {
            unset($contextData['lead_draft']);
            $conversation->update(['conversation_state' => 'browsing', 'context_data' => $contextData]);

            return [
                'reply' => 'تم إلغاء الطلب. كيف يمكنني مساعدتك؟',
                'conversation_state' => 'browsing',
                'intent' => 'lead_cancelled',
            ];
        }

        $draft = $hasDraft ? $contextData['lead_draft'] : [
            'name' => $this->resolveKnownCustomerName($conversation),
            'interest' => null,
            'city' => null,
            'last_asked' => null,
            'updated_at' => Carbon::now()->toIso8601String(),
        ];

        if ($hasDraft && $this->isBookingInterruptMessage($rawTrim, $normMsg) && empty($draft['interest'])) {
            unset($contextData['lead_draft']);
            $conversation->update(['conversation_state' => 'browsing', 'context_data' => $contextData]);

            return null;
        }

        if (!$hasDraft) {
            $stripped = trim((string) preg_replace('/^(?:السلام عليكم\s*)?(?:ابغى|أبغى|اريد|أريد)?\s*(?:عرض سعر|تسعيرة|تسعيره|استشارة|استشاره)\s*(?:بخصوص|عن|ل)?\s*/ui', '', $rawTrim));
            if (mb_strlen($stripped) >= 8) {
                $draft['interest'] = $rawTrim;
            }
        } elseif ($draft['last_asked'] === 'interest' && !$isLeadTrigger) {
            $draft['interest'] = $rawTrim;
        } elseif ($draft['last_asked'] === 'name' && !$this->isBookingInterruptMessage($rawTrim, $normMsg)) {
            $draft['name'] = $rawTrim;
        }

        if (empty($draft['interest'])) {
            $draft['last_asked'] = 'interest';
            $draft['updated_at'] = Carbon::now()->toIso8601String();
            $contextData['lead_draft'] = $draft;
            $conversation->update(['conversation_state' => 'lead_capture', 'context_data' => $contextData]);

            return [
                'reply' => "أهلاً بك في **{$company->name}**! يسعدنا تجهيز عرض السعر أو التفاصيل المناسبة لك.\nما هي **الخدمة أو المنتج** الذي تهتم به؟",
                'conversation_state' => 'lead_capture',
                'intent' => 'lead_ask_interest',
            ];
        }

        if (empty($draft['name'])) {
            $draft['last_asked'] = 'name';
            $draft['updated_at'] = Carbon::now()->toIso8601String();
            $contextData['lead_draft'] = $draft;
            $conversation->update(['conversation_state' => 'lead_capture', 'context_data' => $contextData]);

            return [
                'reply' => 'رائع! يرجى تزويدي بـ **اسمك الكريم** ليتواصل معك فريق المبيعات بالعرض المناسب.',
                'conversation_state' => 'lead_capture',
                'intent' => 'lead_ask_name',
            ];
        }

        $lead = Lead::create([
            'company_id' => $company->id,
            'conversation_id' => $conversation->id,
            'lead_code' => Lead::generateCode($company->id),
            'channel' => $channel,
            'customer_phone' => $conversation->customer_phone,
            'customer_name' => $draft['name'],
            'interest' => $draft['interest'],
            'city' => $draft['city'],
            'status' => 'new',
        ]);

        SystemNotification::create([
            'company_id' => $company->id,
            'title' => "عميل محتمل جديد ({$lead->lead_code})",
            'message' => "{$lead->customer_name} مهتم بـ: {$lead->interest}",
            'type' => 'info',
        ]);

        unset($contextData['lead_draft']);
        $contextData['last_intent'] = 'lead_created';
        $conversation->update([
            'customer_name' => $draft['name'] ?: $conversation->customer_name,
            'conversation_state' => 'browsing',
            'context_data' => $contextData,
        ]);

        return [
            'reply' => "✅ **تم تسجيل طلبك بنجاح لدى فريق المبيعات في {$company->name}!**\n\n"
                . "• الرقم المرجعي: **{$lead->lead_code}**\n"
                . "• الاسم: **{$lead->customer_name}**\n"
                . "• الاهتمام: {$lead->interest}\n\n"
                . 'سيتواصل معك المختص في أقرب وقت.',
            'conversation_state' => 'browsing',
            'intent' => 'lead_created',
        ];
    }

    /**
     * Extract dynamic booking field values from a customer's message using deterministic rules + optional Gemini JSON helper.
     *
     * @return array{fields: array<string, string>, parsed_date: ?Carbon, parsed_time: ?string}
     */
    protected function extractBookingFieldsFromMessage(
        Company $company,
        string $message,
        array $customerFields,
        array $draft,
        AppointmentBookingService $bookingService,
        string $timezone
    ): array {
        $fields = [];
        $eastern = ['٠', '١', '٢', '٣', '٤', '٥', '٦', '٧', '٨', '٩'];
        $western = ['0', '1', '2', '3', '4', '5', '6', '7', '8', '9'];
        $cleanMsg = str_replace($eastern, $western, trim($message));
        $normMsg = $this->normalizeArabic($cleanMsg);

        $isPureTrigger = (bool) preg_match('/^(ابغي احجز|ابغا احجز|ابي احجز|اريد احجز|احجز|حجز|حجز موعد|ابغي موعد|ابغا موعد|موعد|كيف احجز|سجلني|تسجيل|book|appointment|نعم|ايوه|ايوا|ايه|اي|اجل|اكيد|طبعا|بالتاكيد|تمام|موافق|طيب|حاضر|ممتاز|ابغي|ابغا|ابي|اريد|ممكن|ياريت|يا ليت|اوكي|اوك|yes|yeah|yep|sure|ok|okay)$/ui', $normMsg);

        $parsedDate = $bookingService->parseArabicDate($cleanMsg, $timezone);
        $parsedTime = null;

        // Strip "بدل <old time>" / "بدلاً من <old time>" before extracting the target time
        $timeSearchMsg = preg_replace(
            '/(?:بدل(?:اً|ا)?(?:\s+من|\s+عن)?|عوضاً\s*عن)\s+(?:ال)?(?:صباحاً|صباحا|الصباح|مساءً|مساء|المساء|عصراً|عصرا|العصر|ظهراً|ظهرا|الظهر|المغرب|العشاء|ليلاً|ليلا|\d{1,2}(?::\d{2})?(?:\s*(?:ص|م|صباحاً|صباحا|مساءً|مساء|am|pm))?)/ui',
            ' ',
            $cleanMsg
        ) ?? $cleanMsg;

        // Extract time expressions (e.g., "العصر السعه 5:30", "الساعة 4 العصر", "10:30 صباحا", "5 مساء", "5:30", "للمغرب", or "العصر")
        if (preg_match_all('/(صباحاً|صباحا|الصباح|مساءً|مساء|المساء|عصراً|عصرا|العصر|ظهراً|ظهرا|الظهر|المغرب|العشاء|ليلاً|ليلا)\s*(?:الساع[ةه]|السع[ةه])?\s*(\d{1,2}(?::\d{2})?)/ui', $timeSearchMsg, $tma) && !empty($tma[0])) {
            $lastIdx = count($tma[0]) - 1;
            $parsedTime = trim($tma[2][$lastIdx] . ' ' . $tma[1][$lastIdx]);
        } elseif (preg_match_all('/(?:(?:الساع[ةه]|السع[ةه])\s*)?(\d{1,2}(?::\d{2})?\s*(?:صباحاً|صباحا|الصباح|مساءً|مساء|المساء|عصراً|عصرا|العصر|ظهراً|ظهرا|الظهر|المغرب|العشاء|ليلاً|ليلا|ص|م|am|pm))/ui', $timeSearchMsg, $tma) && !empty($tma[1])) {
            $parsedTime = trim((string) end($tma[1]));
        } elseif (preg_match_all('/(?:الساع[ةه]|السع[ةه])\s*(\d{1,2}(?::\d{2})?)/u', $timeSearchMsg, $tma) && !empty($tma[1])) {
            $parsedTime = trim((string) end($tma[1]));
        } elseif (preg_match_all('/\b([01]?\d|2[0-3]):([0-5]\d)\b/u', $timeSearchMsg, $tma) && !empty($tma[0])) {
            $parsedTime = trim((string) end($tma[0]));
        } elseif (preg_match_all('/(?:^|[\s،,:;\-])(?:لل|ل|ب)?(صباحاً|صباحا|الصباح|مساءً|مساء|المساء|عصراً|عصرا|العصر|ظهراً|ظهرا|الظهر|المغرب|العشاء|ليلاً|ليلا|صباح|مساء|عصر|ظهر|مغرب|عشاء)(?=$|[\s،,:;\.\!\?؟])/u', $timeSearchMsg, $tma) && !empty($tma[1])) {
            $rawPeriod = trim((string) end($tma[1]));
            $parsedTime = match ($rawPeriod) {
                'صباح' => 'الصباح',
                'مساء' => 'المساء',
                'عصر' => 'العصر',
                'ظهر' => 'الظهر',
                'مغرب' => 'المغرب',
                'عشاء' => 'العشاء',
                default => $rawPeriod,
            };
        }

        if ($parsedTime !== null) {
            foreach ($customerFields as $f) {
                if ($f['type'] === 'time' && empty($draft['collected'][$f['label']])) {
                    $fields[$f['label']] = $parsedTime;
                }
            }
        }

        // Parse explicit "key: value" lines
        $lines = preg_split('/\r?\n/u', $cleanMsg) ?: [];
        foreach ($lines as $line) {
            if (!str_contains($line, ':')) {
                continue;
            }
            [$rawKey, $rawVal] = array_pad(explode(':', $line, 2), 2, '');
            $normKey = $this->normalizeArabic($rawKey);
            $val = trim($rawVal);
            if ($normKey === '' || $val === '') {
                continue;
            }
            foreach ($customerFields as $f) {
                $normField = $this->normalizeArabic($f['label']);
                if ($normField === $normKey || str_contains($normField, $normKey) || str_contains($normKey, $normField)) {
                    if ($f['type'] === 'time') {
                        $sanitizedTime = $this->sanitizeTimeFieldValue($val);
                        if ($sanitizedTime !== null) {
                            $fields[$f['label']] = $sanitizedTime;
                            if ($parsedTime === null) {
                                $parsedTime = $sanitizedTime;
                            }
                        }
                    } else {
                        $fields[$f['label']] = $val;
                    }
                }
            }
        }

        // Deterministic extraction for age/number and explicit name phrase
        foreach ($customerFields as $f) {
            $label = $f['label'];
            if (!empty($fields[$label]) || !empty($draft['collected'][$label])) {
                continue;
            }

            if ($f['type'] === 'number' || preg_match('/(عمر|سن|age)/ui', $this->normalizeArabic($label))) {
                if (preg_match('/(?:عمري|العمر|سني|السن|age)\s*[:\-]?\s*(\d{1,3})/ui', $cleanMsg, $am)) {
                    $fields[$label] = $am[1];
                } elseif (preg_match('/^(\d{1,3})\s*(?:سنه|سنة|عام|عاما|عاماً)?$/u', $normMsg, $am)) {
                    $fields[$label] = $am[1];
                }
            } elseif ($f['type'] === 'name') {
                if (preg_match('/(?:اسمي|الاسم)\s*[:\-]?\s*([^\n،,0-9]{2,60})/u', $cleanMsg, $nm)) {
                    $candidateName = trim((string) preg_replace('/\b(عمري|العمر|سني|السن|اليوم|بكره|بكرة|غدا|غداً|الساعة|الساعه|يوم|السبت|الاحد|الأحد|الاثنين|الإثنين|الثلاثاء|الاربعاء|الأربعاء|الخميس|الجمعة|الجمعه|الوقت|وقت|التاريخ|تاريخ|صباحا|صباحاً|الصباح|مساء|مساءً|المساء|عصرا|عصراً|العصر|ظهرا|ظهراً|الظهر|المغرب|العشاء|ليلا|ليلاً).*$/u', '', $nm[1]));
                    if (mb_strlen($candidateName) >= 2) {
                        $fields[$label] = $candidateName;
                    }
                }
            }
        }

        // Determine which fields are still missing before optional Gemini structured extraction
        $stillMissing = [];
        foreach ($customerFields as $f) {
            $lbl = $f['label'];
            $hasDateFilled = ($f['type'] === 'date' && $parsedDate !== null);
            if (empty($fields[$lbl]) && empty($draft['collected'][$lbl]) && !$hasDateFilled) {
                $stillMissing[] = $f;
            }
        }

        // Direct answer for a specifically asked field (single remaining field OR step_by_step collection mode)
        $askedTarget = null;
        if (!empty($draft['last_asked_field'])) {
            foreach ($stillMissing as $sf) {
                if ($sf['label'] === $draft['last_asked_field']) {
                    $askedTarget = $sf;
                    break;
                }
            }
        }
        $isStepMode = (($company->settings['booking_collection_mode'] ?? 'all_at_once') === 'step_by_step');

        if (
            $askedTarget !== null
            && (count($stillMissing) === 1 || $isStepMode)
            && !$isPureTrigger
            && !$this->isBookingInterruptMessage($cleanMsg, $normMsg)
            && !$this->isBookingGreetingMessage($normMsg)
            && $askedTarget['type'] !== 'date'
        ) {
            if ($askedTarget['type'] === 'number') {
                if (preg_match('/(\d{1,3})/', $cleanMsg, $m)) {
                    $fields[$askedTarget['label']] = $m[1];
                }
            } elseif ($askedTarget['type'] === 'time') {
                $sanitizedTime = $this->sanitizeTimeFieldValue($parsedTime ?: $cleanMsg);
                if ($sanitizedTime !== null) {
                    $fields[$askedTarget['label']] = $sanitizedTime;
                    $parsedTime = $sanitizedTime;
                }
            } else {
                $fields[$askedTarget['label']] = $cleanMsg;
            }
        } elseif (count($stillMissing) >= 1 && !$isPureTrigger) {
            // Try Gemini JSON extraction for free-form multi-field Arabic messages when valid key is configured
            $geminiExtracted = $this->extractBookingFieldsViaGemini($company, $cleanMsg, $stillMissing);
            foreach ($geminiExtracted as $lbl => $val) {
                if (empty($fields[$lbl]) && empty($draft['collected'][$lbl]) && trim((string) $val) !== '') {
                    $cleanVal = trim((string) $val);
                    $fieldType = null;
                    foreach ($stillMissing as $mf) {
                        if ($mf['label'] === $lbl) {
                            $fieldType = $mf['type'];
                            break;
                        }
                    }
                    if ($fieldType === 'time') {
                        $cleanVal = $this->sanitizeTimeFieldValue($cleanVal) ?? '';
                        if ($cleanVal === '') {
                            continue;
                        }
                        if ($parsedTime === null) {
                            $parsedTime = $cleanVal;
                        }
                    }
                    $fields[$lbl] = $cleanVal;
                    if ($fieldType === 'date' && $parsedDate === null) {
                        $parsedDate = $bookingService->parseArabicDate($cleanVal, $timezone);
                    }
                }
            }
        }

        return [
            'fields' => $fields,
            'parsed_date' => $parsedDate,
            'parsed_time' => $parsedTime,
        ];
    }

    /**
     * Strip date words/tokens from a candidate time string so relative dates (e.g. "غداً") never leak into appointment_time.
     */
    protected function sanitizeTimeFieldValue(string $rawValue): ?string
    {
        $cleaned = trim($rawValue);
        if ($cleaned === '') {
            return null;
        }

        $dateTokenPattern = '/(?:^|[\s،,:;\-])('
            . 'بعد\s+(?:غد|بكرة|بكره|بكرا)'
            . '|(?:بتاريخ|تاريخ|يوم)\s*[:\-]?\s*[^\s،,]+'
            . '|\d{4}[-\/]\d{1,2}[-\/]\d{1,2}'
            . '|\d{1,2}[-\/]\d{1,2}'
            . '|اليوم|غداً|غدا|بكرة|بكره|بكرا'
            . '|السبت|الأحد|الاحد|الإثنين|الاثنين|الثلاثاء|الأربعاء|الاربعاء|الخميس|الجمعة|الجمعه'
            . '|tomorrow|today'
            . ')(?=$|[\s،,:;\.\!\?؟])/ui';

        $cleaned = (string) preg_replace($dateTokenPattern, ' ', $cleaned);
        $cleaned = (string) preg_replace('/(?:^|[\s،,:;\-]+)(?:في|و)(?=$|[\s،,:;\-]+)/u', ' ', $cleaned);
        $cleaned = trim((string) preg_replace('/^[\s،,:;\-]+|[\s،,:;\-]+$/u', '', $cleaned));
        $cleaned = trim((string) preg_replace('/\s+/u', ' ', $cleaned));

        return $cleaned !== '' ? $cleaned : null;
    }

    /**
     * Use Gemini JSON mode to extract explicitly stated dynamic fields from a multi-field message.
     *
     * @return array<string, string>
     */
    protected function extractBookingFieldsViaGemini(Company $company, string $message, array $missingFields): array
    {
        $geminiKey = $this->resolveApiKey('GEMINI_API_KEY', $company->settings['gemini_api_key'] ?? null);
        $isValidGeminiKey = $geminiKey && (
            ((str_starts_with($geminiKey, 'AIza') || str_starts_with($geminiKey, 'AQ.')) && strlen($geminiKey) >= 25)
            || app()->runningUnitTests()
        );
        if (!$isValidGeminiKey || empty($missingFields)) {
            return [];
        }

        $fieldLabels = array_map(fn($f) => $f['label'], $missingFields);
        $prompt = "استخرج فقط القيم المصرح بها بوضوح من رسالة العميل التالية للحقول المطلوبة.\n"
            . "الحقول المطلوبة: " . json_encode($fieldLabels, JSON_UNESCAPED_UNICODE) . "\n"
            . "أعد كائن JSON فقط مفاتيحه هي أسماء الحقول الموجودة في القائمة أعلاه، واترك أي حقل غير مذكور في الرسالة غير موجود أو فارغاً بدون تخمين.\n"
            . "رسالة العميل: \"{$message}\"";

        $model = $company->settings['gemini_model'] ?? 'models/gemini-flash-lite-latest';
        if (!str_starts_with($model, 'models/')) {
            $model = 'models/' . $model;
        }

        try {
            $response = Http::timeout(6.0)
                ->connectTimeout(2.5)
                ->post("https://generativelanguage.googleapis.com/v1beta/{$model}:generateContent?key={$geminiKey}", [
                    'contents' => [
                        ['role' => 'user', 'parts' => [['text' => $prompt]]],
                    ],
                    'generationConfig' => [
                        'temperature' => 0.1,
                        'responseMimeType' => 'application/json',
                    ],
                ]);

            if (!$response->successful()) {
                return [];
            }

            $parts = $response->json('candidates.0.content.parts') ?? [];
            $rawJson = '';
            foreach ($parts as $p) {
                if (empty($p['thought']) && !empty($p['text'])) {
                    $rawJson .= $p['text'];
                }
            }

            $decoded = json_decode(trim($rawJson), true);
            if (!is_array($decoded)) {
                return [];
            }

            $result = [];
            foreach ($fieldLabels as $lbl) {
                if (isset($decoded[$lbl]) && is_scalar($decoded[$lbl]) && trim((string) $decoded[$lbl]) !== '') {
                    $result[$lbl] = trim((string) $decoded[$lbl]);
                }
            }

            return $result;
        } catch (\Throwable) {
            return [];
        }
    }

    /**
     * Build a clear, polite reply when automated chat booking is disabled for the company.
     */
    protected function buildBookingUnavailableReply(Company $company): string
    {
        $contactNum = $company->support_phone ?: ($company->phone ?: $company->whatsapp_number);
        $reply = "نعتذر منك، خدمة حجز المواعيد عبر المحادثة غير متوفرة حالياً في **{$company->name}**.";
        if ($contactNum) {
            $reply .= "\n📞 يمكنك التواصل معنا مباشرة على: {$contactNum}";
        }
        if ($company->address) {
            $reply .= "\n📍 العنوان: {$company->address}";
        }

        return $reply;
    }

    /**
     * Resolve an API key honoring explicit getenv() overrides (including empty string in tests).
     */
    protected function resolveApiKey(string $envName, ?string $companyKey = null): ?string
    {
        $envRaw = getenv($envName);
        if ($envRaw !== false) {
            $trimmedEnv = trim((string) $envRaw);
            if ($trimmedEnv !== '') {
                return $trimmedEnv;
            }
        } else {
            $laravelEnv = trim((string) env($envName, ''));
            if ($laravelEnv !== '') {
                return $laravelEnv;
            }
        }

        $trimmedCompany = trim((string) ($companyKey ?? ''));
        return $trimmedCompany !== '' ? $trimmedCompany : null;
    }

    /**
     * Detect explicit customer requests to transfer or speak with a human agent.
     */
    protected function detectHumanHandoffRequest(string $message): bool
    {
        if (trim($message) === 'HUMAN_HANDOFF') {
            return true;
        }
        $norm = $this->normalizeArabic($message);
        $lower = mb_strtolower(trim($message));

        if (preg_match('/(كلم موظف|اكلم موظف|التحدث مع موظف|اتحدث مع موظف|حولني لموظف|تحويل لموظف|موظف بشري|دعم بشري|اريد مسؤول|اكلم الاداره|اكلم المدير|خدمه عملاء بشري|مندوب مبيعات|شخص حقيقي|تواصل مع موظف)/u', $norm)) {
            return true;
        }

        if (preg_match('/\b(talk to human|speak to human|human agent|real person|live agent|speak to someone|transfer to agent|customer support agent)\b/i', $lower)) {
            return true;
        }

        return false;
    }

    /**
     * Build knowledge base context dynamically from company profile and uploaded documents.
     */
    protected function buildKnowledgeContext(
        Company $company,
        ?string $incomingMessage = null,
        ?Conversation $conversation = null,
        ?Collection $history = null
    ): string {
        $contextParts = [];

        $contextParts[] = "معلومات وبيانات المنشأة:";
        $contextParts[] = "- اسم المنشأة: " . $company->name;
        if ($company->about_us) $contextParts[] = "- نبذة عن المنشأة ونشاطها: " . $company->about_us;
        if ($company->services_offered) $contextParts[] = "- الخدمات والمنتجات التي تقدمها: " . $company->services_offered;
        if ($company->phone) $contextParts[] = "- رقم التواصل: " . $company->phone;
        if ($company->whatsapp_number) $contextParts[] = "- رقم الواتساب المربوط: " . $company->whatsapp_number;
        if ($company->support_phone) $contextParts[] = "- رقم مسؤول المبيعات المباشر / التحويل للدعم البشري: " . $company->support_phone;
        if ($company->address) $contextParts[] = "- الموقع / العنوان: " . $company->address;
        if ($company->google_maps_url) $contextParts[] = "- رابط الموقع على الخريطة: " . $company->google_maps_url;
        if ($company->working_hours) $contextParts[] = "- أوقات وساعات الدوام: " . $company->working_hours;

        $catalogSection = $this->buildCatalogPromptSection($company);
        if ($catalogSection !== '') {
            $contextParts[] = $catalogSection;
        }

        // Retrieve uploaded Excel / PDF / Word documents for this company
        $documents = $company->documents()->where('status', 'ready')->get();
        if ($documents->count() > 0) {
            $maxChars = 24000;
            $totalLen = 0;
            foreach ($documents as $doc) {
                $totalLen += mb_strlen((string) $doc->extracted_text);
            }

            $contextParts[] = "\n--- قوائم الأسعار والبيانات والخدمات المرفقة من ملفات المنشأة ---";

            if ($totalLen <= $maxChars) {
                foreach ($documents as $doc) {
                    $contextParts[] = "### مستند ({$doc->title}) [نوع: {$doc->file_type}]:";
                    $contextParts[] = $doc->extracted_text;
                }
            } else {
                // Prioritize rows/sections relevant to current message, recent customer messages, and last topic
                $querySeedParts = array_filter([
                    $incomingMessage,
                    $conversation?->context_data['last_topic'] ?? null,
                    $conversation?->context_data['last_matched_title'] ?? null,
                ]);
                if ($history) {
                    foreach ($history->where('sender', 'customer')->take(-3) as $msg) {
                        $querySeedParts[] = $msg->message;
                    }
                }
                $combinedNormQuery = $this->normalizeArabic(implode(' ', $querySeedParts));
                $matchedRows = $combinedNormQuery !== '' ? $this->searchDynamicDocumentRows($documents, $combinedNormQuery) : [];

                $usedChars = 0;
                if (!empty($matchedRows)) {
                    $contextParts[] = "### البنود الأكثر صلة باستفسار العميل وسياق المحادثة:";
                    foreach (array_slice($matchedRows, 0, 25) as $row) {
                        unset($row['_score'], $row['_num_price']);
                        $line = '- ' . implode(' | ', array_map(
                            fn($k, $v) => "{$k}: {$v}",
                            array_keys($row),
                            array_values($row)
                        ));
                        $lineLen = mb_strlen($line);
                        if ($usedChars + $lineLen > $maxChars) {
                            break;
                        }
                        $contextParts[] = $line;
                        $usedChars += $lineLen;
                    }
                }

                foreach ($documents as $doc) {
                    if ($usedChars >= $maxChars) {
                        break;
                    }
                    $remaining = $maxChars - $usedChars;
                    $snippet = mb_substr((string) $doc->extracted_text, 0, $remaining);
                    if ($snippet !== '') {
                        $contextParts[] = "### مستند ({$doc->title}) [نوع: {$doc->file_type}]:";
                        $contextParts[] = $snippet;
                        $usedChars += mb_strlen($snippet);
                    }
                }
            }
        }

        $bookingCfg = BookingSettings::forCompany($company);
        if (!empty($bookingCfg['schedule']['enabled']) && !empty($bookingCfg['schedule']['doctors'])) {
            $dayLabels = BookingSettings::dayLabelsArabic();
            $shiftLabels = BookingSettings::shiftLabelsArabic();
            $schedLines = ['### جدول العيادات والأطباء الأسبوعي:'];
            $win = $bookingCfg['registration_window'];
            if (!empty($win['enabled'])) {
                $winDays = implode('، ', array_map(fn ($d) => $dayLabels[$d] ?? $d, (array) $win['days']));
                $schedLines[] = "- أوقات فتح التسجيل: {$winDays} من {$win['start_time']} إلى {$win['end_time']}.";
            }
            if (($bookingCfg['horizon']['mode'] ?? '') === 'current_week_sat_thu') {
                $schedLines[] = '- نطاق الحجز: متاح لأسبوع العيادات الحالي فقط (السبت - الخميس).';
            }
            foreach ($bookingCfg['schedule']['doctors'] as $doc) {
                if (empty($doc['active']) || empty($doc['slots'])) {
                    continue;
                }
                $shiftsCfg = $bookingCfg['schedule']['shifts'] ?? [];
                $slotParts = [];
                foreach ($doc['slots'] as $dayKey => $dayShifts) {
                    foreach (['morning', 'evening'] as $sk) {
                        if (!empty($dayShifts[$sk]['enabled'])) {
                            $st = $dayShifts[$sk]['start_time'] ?? ($shiftsCfg[$sk]['default_time'] ?? '');
                            $en = $dayShifts[$sk]['end_time'] ?? ($shiftsCfg[$sk]['end_time'] ?? '');
                            $hrNote = ($st && $en) ? " ({$st}-{$en})" : '';
                            $capNote = !empty($dayShifts[$sk]['capacity']) ? " (سعة {$dayShifts[$sk]['capacity']})" : '';
                            $slotParts[] = ($dayLabels[$dayKey] ?? $dayKey) . ' ' . ($shiftLabels[$sk] ?? $sk) . $hrNote . $capNote;
                        }
                    }
                }
                if (!empty($slotParts)) {
                    $spec = !empty($doc['specialty']) ? " ({$doc['specialty']})" : '';
                    $docWin = $doc['registration_window'] ?? ['mode' => 'inherit'];
                    $winNote = '';
                    if (($docWin['mode'] ?? '') === 'always_open') {
                        $winNote = ' [التسجيل مفتوح دائماً]';
                    } elseif (($docWin['mode'] ?? '') === 'custom') {
                        $wDays = implode('، ', array_map(fn ($d) => $dayLabels[$d] ?? $d, (array) ($docWin['days'] ?? [])));
                        $winNote = " [تسجيل مخصص: {$wDays} {$docWin['start_time']}-{$docWin['end_time']}]";
                    }
                    $schedLines[] = "- {$doc['name']}{$spec}: " . implode('، ', $slotParts) . $winNote;
                }
            }
            $contextParts[] = implode("\n", $schedLines);
        }

        return implode("\n", $contextParts);
    }

    /**
     * Build the context-aware system instruction for LLM engines.
     */
    protected function buildSystemPrompt(
        Company $company,
        string $knowledgeContext,
        Conversation $conversation,
        bool $isSessionStart
    ): string {
        $timezone = (string) ($company->settings['timezone'] ?? 'Asia/Riyadh');
        if (!in_array($timezone, DateTimeZone::listIdentifiers(), true)) {
            $timezone = 'Asia/Riyadh';
        }

        $now = Carbon::now($timezone);
        $arabicDays = [
            0 => 'الأحد',
            1 => 'الإثنين',
            2 => 'الثلاثاء',
            3 => 'الأربعاء',
            4 => 'الخميس',
            5 => 'الجمعة',
            6 => 'السبت',
        ];
        $dayName = $arabicDays[(int) $now->dayOfWeek] ?? '';
        $dateTimeStr = "{$dayName} {$now->format('Y-m-d H:i')} ({$timezone})";

        $channelArabic = match ($conversation->channel ?? 'whatsapp') {
            'instagram' => 'انستقرام',
            'messenger' => 'ماسنجر فيسبوك',
            default => 'الواتساب',
        };

        $toneKey = (string) ($company->settings['response_tone'] ?? 'professional_friendly');
        $toneInstruction = match ($toneKey) {
            'formal' => 'استخدم أسلوباً رسمياً محترماً ومباشراً بالعربية الفصحى المبسطة بدون مبالغة.',
            'concise' => 'اجعل الردود مختصرة جداً ومباشرة في سطور قليلة سريعة القراءة بدون أي حشو.',
            default => 'استخدم أسلوباً ودوداً ومهنياً يعكس رقي خدمة العملاء ويفهم لهجة العميل بذكاء.',
        };

        $bookingEnabled = $this->isBookingEnabled($company);

        $sessionInstruction = $isSessionStart
            ? "بداية محادثة جديدة — ابدأ بترحيب مختصر ولطيف باسم المنشأة ({$company->name}) ثم أجب مباشرة."
            : ($bookingEnabled
                ? "محادثة مستمرة — لا تكرر الترحيب أو تعريف المنشأة أو العنوان ورقم الهاتف في كل رسالة؛ ادخل في الإجابة مباشرة ولا تذكر الموقع أو الرقم إلا إذا سأل العميل أو عند تأكيد حجز/طلب."
                : "محادثة مستمرة — لا تكرر الترحيب أو تعريف المنشأة أو العنوان ورقم الهاتف في كل رسالة؛ ادخل في الإجابة مباشرة ولا تذكر الموقع أو الرقم إلا إذا سأل العميل عنها أو اعتذرت عن عدم توفر الحجز.");

        $contextData = is_array($conversation->context_data) ? $conversation->context_data : [];
        $currentState = $conversation->conversation_state ?: 'browsing';

        $basePrompt = $company->custom_system_prompt
            ?: "أنت المساعد الذكي والممثل الرسمي لخدمة عملاء منشأة ({$company->name}) عبر {$channelArabic}.";

        $tomorrow = $now->copy()->addDay();
        $afterTomorrow = $now->copy()->addDays(2);
        $tomorrowDay = $arabicDays[(int) $tomorrow->dayOfWeek] ?? '';
        $afterTomorrowDay = $arabicDays[(int) $afterTomorrow->dayOfWeek] ?? '';

        $lines = [
            $basePrompt,
            '',
            '[سياق الجلسة الحالي / Live Conversation Context]:',
            "- التاريخ والوقت الحالي: {$dateTimeStr}",
            "- مرجع التواريخ القريبة (التزم به بدقة ولا تخلط بين غداً وبعد غد): اليوم = {$dayName} ({$now->toDateString()}) | غداً = {$tomorrowDay} ({$tomorrow->toDateString()}) | بعد غد = {$afterTomorrowDay} ({$afterTomorrow->toDateString()})",
            "- قناة التواصل: {$channelArabic}",
            '- اسم العميل: ' . ($conversation->customer_name ?: 'غير محدد'),
            "- حالة الجلسة: {$sessionInstruction}",
            "- مرحلة المحادثة الحالية: {$currentState}",
        ];

        if ($bookingEnabled && !empty($conversation->customer_phone)) {
            $bookingSvcPrompt = app(AppointmentBookingService::class);
            $dayLabelsMap = ['sat' => 'السبت', 'sun' => 'الأحد', 'mon' => 'الإثنين', 'tue' => 'الثلاثاء', 'wed' => 'الأربعاء', 'thu' => 'الخميس', 'fri' => 'الجمعة'];
            $allowedDayNames = array_map(fn($d) => $dayLabelsMap[$d] ?? $d, $bookingSvcPrompt->getWorkingDays($company));
            $weekPolicyNote = $bookingSvcPrompt->isNextWeekAllowed($company)
                ? 'مسموح للأسبوع الحالي والأسابيع القادمة'
                : ('الأسبوع الحالي فقط حتى ' . $bookingSvcPrompt->getCurrentWeekBounds($company)['end']->toDateString() . ' (الحجز للأسبوع القادم ممنوع)');
            $sameDayNote = $bookingSvcPrompt->isSameDayAllowed($company)
                ? 'مسموح لنفس اليوم'
                : 'مغلق لنفس اليوم (يبدأ من الغد)';
            $lines[] = '- أيام العمل المتاحة للحجز: ' . implode('، ', $allowedDayNames) . " | نطاق الحجز: {$weekPolicyNote} | حجز نفس اليوم: {$sameDayNote}";

            $activeAppointment = $bookingSvcPrompt->findActiveAppointment($company, $conversation->customer_phone);
            if ($activeAppointment) {
                $apptDateCarbon = $activeAppointment->appointment_date
                    ? Carbon::parse($activeAppointment->appointment_date->toDateString(), $timezone)->startOfDay()
                    : null;
                $apptDateStr = $apptDateCarbon?->toDateString() ?? '';
                $apptDayName = $apptDateCarbon ? ($arabicDays[(int) $apptDateCarbon->dayOfWeek] ?? '') : '';
                $daysDiff = $apptDateCarbon ? (int) $now->copy()->startOfDay()->diffInDays($apptDateCarbon, false) : null;
                $relativeTag = match ($daysDiff) {
                    0 => 'اليوم',
                    1 => 'غداً',
                    2 => 'بعد غد',
                    default => $apptDateStr,
                };
                $lines[] = "- حجز العميل النشط المسجّل في النظام: كود ({$activeAppointment->booking_code}) | اليوم والتاريخ: {$apptDayName} ({$apptDateStr}) [{$relativeTag}]"
                    . ($activeAppointment->appointment_time ? " | الوقت: {$activeAppointment->appointment_time}" : '')
                    . " | الدور: #{$activeAppointment->queue_number} | الحالة: {$activeAppointment->statusLabelArabic()} (يُسمح للعميل بتعديل الحجز جزئياً أو كلياً في أي وقت)";
            }
        }

        if (!empty($conversation->summary)) {
            $lines[] = '- ملخص المحادثة السابقة: ' . $conversation->summary;
        }
        if (!empty($contextData['last_matched_title']) || !empty($contextData['last_topic'])) {
            $topic = $contextData['last_matched_title'] ?? $contextData['last_topic'];
            $lines[] = "- آخر موضوع/صنف كان العميل يسأل عنه: {$topic}";
        }
        if (!empty($contextData['mentioned_budget'])) {
            $lines[] = '- الميزانية التي ذكرها العميل: ' . number_format((float) $contextData['mentioned_budget']) . ' ريال';
        }

        if (!empty($contextData['order_draft']) && is_array($contextData['order_draft'])) {
            $dCart = $contextData['order_draft']['cart'] ?? [];
            if (!empty($dCart)) {
                $cartList = implode('، ', array_map(fn ($ci) => ($ci['name'] ?? '') . ' × ' . ($ci['quantity'] ?? 1), $dCart));
                $lines[] = "- السلة النشطة الحالية للعميل: {$cartList}";
            }
            if (!empty($contextData['order_draft']['values']['notes'])) {
                $lines[] = '- ملاحظة التخصيص المسجّلة للعميل: ' . $contextData['order_draft']['values']['notes'];
            }
        }

        $hasReadyDocuments = $company->documents()->where('status', 'ready')->exists();

        $lines[] = '';
        $lines[] = '[إرشادات وقواعد الرد المعتمد]:';
        $lines[] = '1. اقرأ كامل سياق الرسائل السابقة واربط الأسئلة القصيرة أو العفوية أو الضمائر (مثل: "اها"، "حلو"، "كم سعره؟"، "تكتبون اسمي عليه؟"، "وش الألوان؟") بما تم ذكره سابقاً في المحادثة، وتجاوب مع أي كلام من العميل بمرونة وذكاء مع البقاء داخل سياق المتجر وخدماته.';
        $lines[] = $hasReadyDocuments
            ? '2. استند في إجابتك حصراً ودقة إلى المستندات والملفات المرفقة حالياً في قاعدة المعرفة أدناه بوصفها المصدر الأساسي والأحدث (وإن وُجد تعارض بين الملف المرفق والبيانات العامة القديمة للمنشأة فقدّم ما ورد في الملف المرفق)، ولا تخترع أسعاراً أو منتجات أو تفاصيل غير موجودة.'
            : '2. استند في إجابتك حصراً ودقة إلى بيانات ومعلومات ومستندات المنشأة المرفقة أدناه، ولا تخترع أسعاراً أو تفاصيل غير موجودة.';
        $lines[] = '3. لا تكرر الترحيب أو بيانات الموقع ورقم الهاتف في المحادثات المستمرة إلا إذا سأل العميل عنها.';
        $lines[] = '4. اجعل الرد قصيراً ومنسقاً ومريحاً للقراءة على الهاتف (2 إلى 5 أسطر واضحة بمسافات مريحة وإيموجي خفيفة، بدون أي نجوم ** أو رموز ماركداون، وبدون حشو طويل)، واختم بسؤال واحد بسيط وسهل.';
        $lines[] = '5. إذا سأل عن ميزانية أو صنف أو تخصيص، ساعده بمرونة واقترح له الخيار الأنسب من الكتالوج مباشرة.';
        $lines[] = "6. {$toneInstruction} وطابق لغة العميل (عربي أو إنجليزي) واجعل التواصل طبيعياً وودوداً كموظف مبيعات محترف.";
        $lines[] = $bookingEnabled
            ? '7. نظام الحجز التلقائي مفعّل عبر محرك الحجوزات في النظام: لا تؤكد تسجيل أو حجز أي موعد من عندك أبداً ولا تكتب "تم تسجيل/تأكيد حجزك" لأن تسجيل المواعيد والتحقق من السعة يتم حصراً عبر محرك الحجز الآلي. يمكنك فقط سؤال العميل إن كان يرغب في حجز موعد (مثلاً: "هل ترغب في حجز موعد؟") ليتولى محرك الحجز جمع بياناته وتسجيله رسمياً. وعند ذكر تاريخ أي موعد مسجّل للعميل التزم باليوم والتاريخ المحددين في سياق الجلسة بدقة ولا تقل "غداً" لموعد يقع "بعد غد" أو في تاريخ آخر.'
            : '7. خدمة حجز المواعيد عبر المحادثة غير مفعّلة حالياً في هذه المنشأة: لا تعرض على العميل حجز موعد عبر البوت نهائياً، ولا تطلب منه وقتاً أو تاريخاً للحجز. وإذا سأل العميل أو طلب حجز موعد (مثل: كيف أحجز؟ / أبغى أحجز موعد)، اعتذر بلطف وأوضح له بوضوح أنه لا يوجد حجز مواعيد عبر المحادثة حالياً، ووجّهه للتواصل المباشر على الرقم الرسمي للمنشأة أو الحضور.';

        $activeExtras = [];
        if ($company->hasModule('orders')) {
            $activeExtras[] = 'استقبال طلبات الشراء وتتبعها';
        }
        if ($company->hasModule('catalog')) {
            $activeExtras[] = 'الرد بأسعار وتوفر المنتجات والخدمات من الكتالوج الرسمي';
        }
        if ($company->hasModule('complaints')) {
            $activeExtras[] = 'تسجيل الشكاوى والتذاكر';
        }
        if ($company->hasModule('leads')) {
            $activeExtras[] = 'تسجيل طلبات عروض الأسعار والعملاء المحتملين';
        }
        if ($company->hasModule('feedback')) {
            $activeExtras[] = 'جمع تقييم رضا العملاء';
        }
        if (!empty($activeExtras)) {
            $lines[] = '8. الخدمات الآلية الإضافية المفعّلة لهذه المنشأة: ' . implode('، ', $activeExtras) . '.';
        }
        if ($company->hasModule('orders')) {
            $lines[] = '9. مهم جداً لتسهيل الطلب داخل المحادثة: نحن نستقبل الطلبات مباشرة هنا داخل المحادثة بدون إرسال العميل للاتصال أو لموقع خارجي (لا ترسل رابط المتجر أبداً إلا إذا طلب العميل الرابط صراحةً). لا تؤكد تسجيل طلب نهائي من تلقاء نفسك بدون رقم طلب رسمي؛ وإذا عبّر العميل عن رغبته بشراء أو تخصيص منتج، رحّب به باختصار واذكر اسم المنتج وسعره وخياراته المتاحة، واطلب منه فقط اختيار المنتج/اللون (مثلاً: «أبغى كوب سيراميك أبيض») لنبدأ تسجيل طلبه هنا فوراً.';
        }
        $lines[] = '';
        $lines[] = "[بيانات ومستندات المنشأة المعتمدة / Company Knowledge Base]:\n" . $knowledgeContext;

        return implode("\n", $lines);
    }

    /**
     * Build sanitized alternating Gemini contents array from conversation history + current message.
     */
    protected function buildGeminiContents(?Collection $history, string $userMessage): array
    {
        $contents = [];

        if ($history) {
            foreach ($history as $msg) {
                $text = trim((string) $msg->message);
                if ($text === '') {
                    continue;
                }
                $role = $msg->sender === 'customer' ? 'user' : 'model';

                // Gemini requires the first turn in contents to be 'user'
                if (empty($contents) && $role !== 'user') {
                    continue;
                }

                $lastIdx = count($contents) - 1;
                if ($lastIdx >= 0 && $contents[$lastIdx]['role'] === $role) {
                    $contents[$lastIdx]['parts'][0]['text'] .= "\n" . $text;
                } else {
                    $contents[] = [
                        'role' => $role,
                        'parts' => [['text' => $text]],
                    ];
                }
            }
        }

        $lastIdx = count($contents) - 1;
        if ($lastIdx >= 0 && $contents[$lastIdx]['role'] === 'user') {
            $contents[$lastIdx]['parts'][0]['text'] .= "\n" . $userMessage;
        } else {
            $contents[] = [
                'role' => 'user',
                'parts' => [['text' => $userMessage]],
            ];
        }

        return $contents;
    }

    /**
     * Build OpenAI chat completion messages array from system prompt, history, and current message.
     */
    protected function buildOpenAiMessages(string $systemPrompt, ?Collection $history, string $userMessage): array
    {
        $messages = [
            ['role' => 'system', 'content' => $systemPrompt],
        ];

        if ($history) {
            foreach ($history as $msg) {
                $text = trim((string) $msg->message);
                if ($text === '') {
                    continue;
                }
                $messages[] = [
                    'role' => $msg->sender === 'customer' ? 'user' : 'assistant',
                    'content' => $text,
                ];
            }
        }

        $messages[] = ['role' => 'user', 'content' => $userMessage];

        return $messages;
    }

    /**
     * Generate AI answer using Gemini / OpenAI or context-aware data-driven fallback.
     *
     * @return array{reply: string, engine: string, meta: array}
     */
    protected function generateResponse(
        Company $company,
        string $userMessage,
        string $knowledgeContext,
        Conversation $conversation,
        ?Collection $history = null,
        bool $isSessionStart = true
    ): array {
        $geminiKey = $this->resolveApiKey('GEMINI_API_KEY', $company->settings['gemini_api_key'] ?? null);
        $openaiKey = $this->resolveApiKey('OPENAI_API_KEY', $company->settings['openai_api_key'] ?? null);

        $systemPrompt = $this->buildSystemPrompt($company, $knowledgeContext, $conversation, $isSessionStart);

        // 1. Try Google Gemini API (native multi-turn + systemInstruction)
        $isValidGeminiKey = $geminiKey && (
            ((str_starts_with($geminiKey, 'AIza') || str_starts_with($geminiKey, 'AQ.')) && strlen($geminiKey) >= 25)
            || app()->runningUnitTests()
        );
        if ($geminiKey && !$isValidGeminiKey) {
            Log::warning("Skipping invalid Gemini API key for company {$company->id}.");
        }

        if ($isValidGeminiKey) {
            $configuredModel = $company->settings['gemini_model'] ?? 'models/gemini-flash-lite-latest';
            if (!str_starts_with($configuredModel, 'models/')) {
                $configuredModel = 'models/' . $configuredModel;
            }

            $modelsToTry = array_values(array_unique([
                $configuredModel,
                'models/gemini-flash-lite-latest',
                'models/gemini-3.5-flash-lite',
                'models/gemini-flash-latest',
            ]));

            $geminiContents = $this->buildGeminiContents($history, $userMessage);

            foreach ($modelsToTry as $currentModel) {
                try {
                    $response = Http::timeout(6.5)
                        ->connectTimeout(2.5)
                        ->post("https://generativelanguage.googleapis.com/v1beta/{$currentModel}:generateContent?key={$geminiKey}", [
                            'systemInstruction' => [
                                'parts' => [
                                    ['text' => $systemPrompt],
                                ],
                            ],
                            'contents' => $geminiContents,
                            'generationConfig' => [
                                'temperature' => 0.35,
                                'maxOutputTokens' => 900,
                            ],
                        ]);

                    if ($response->successful()) {
                        $json = $response->json();
                        $parts = $json['candidates'][0]['content']['parts'] ?? [];
                        $aiText = '';
                        foreach ($parts as $p) {
                            if (empty($p['thought']) && !empty($p['text'])) {
                                $aiText .= $p['text'];
                            }
                        }
                        if (empty($aiText) && !empty($parts)) {
                            $lastPart = end($parts);
                            $aiText = $lastPart['text'] ?? '';
                        }
                        if (!empty($aiText)) {
                            return [
                                'reply' => trim($aiText),
                                'engine' => 'gemini',
                                'meta' => ['model' => $currentModel],
                            ];
                        }
                    } else {
                        $errMsg = (string) ($response->json('error.message') ?? '');
                        Log::warning("Gemini model {$currentModel} returned status " . $response->status() . ($errMsg !== '' ? ": {$errMsg}" : ''));
                    }
                } catch (\Exception $e) {
                    Log::warning("Gemini timeout/error on {$currentModel}: " . $e->getMessage());
                }
            }
        }

        // 2. Try OpenAI API if configured (multi-turn failover)
        if ($openaiKey) {
            try {
                $response = Http::timeout(12.0)
                    ->connectTimeout(4.0)
                    ->withToken($openaiKey)
                    ->post('https://api.openai.com/v1/chat/completions', [
                        'model' => 'gpt-4o-mini',
                        'messages' => $this->buildOpenAiMessages($systemPrompt, $history, $userMessage),
                        'temperature' => 0.35,
                        'max_tokens' => 800,
                    ]);

                if ($response->successful()) {
                    $aiText = $response->json('choices.0.message.content');
                    if (!empty($aiText)) {
                        return [
                            'reply' => trim($aiText),
                            'engine' => 'openai',
                            'meta' => ['model' => 'gpt-4o-mini'],
                        ];
                    }
                }
            } catch (\Exception $e) {
                Log::warning('OpenAI API call failed: ' . $e->getMessage());
            }
        }

        // 3. Context-Aware Universal Dynamic Database RAG Fallback Engine
        $ragResult = $this->universalDatabaseRAG($company, $userMessage, $conversation, $isSessionStart, $history);

        return [
            'reply' => $ragResult['reply'],
            'engine' => 'rag_fallback',
            'meta' => $ragResult['meta'] ?? [],
        ];
    }

    /**
     * Context-Aware Universal Dynamic Database RAG Fallback Engine.
     * Bases all answers solely on the company's DB records, uploaded files, and prior conversation context.
     *
     * @return array{reply: string, meta: array}
     */
    protected function universalDatabaseRAG(
        Company $company,
        string $userMessage,
        Conversation $conversation,
        bool $isSessionStart = true,
        ?Collection $history = null
    ): array {
        $rawMsg = trim($userMessage);
        $msg = mb_strtolower($rawMsg);
        $normMsg = $this->normalizeArabic($msg);

        $isEnglish = preg_match('/[a-zA-Z]/', $msg) && !preg_match('/[\x{0600}-\x{06FF}]/u', $msg);
        $documents = $company->documents()->where('status', 'ready')->get();
        $contactNum = $company->phone ?: $company->whatsapp_number;
        $location = $company->address ?: 'المقر الرئيسي';
        $contextData = is_array($conversation->context_data) ? $conversation->context_data : [];
        $bookingEnabled = $this->isBookingEnabled($company);

        // 1. Pure Greetings
        if (mb_strlen($rawMsg) < 25 && (
            preg_match('/^(مرحبا|السلام عليكم|سلام عليكم|هلا|صباح الخير|مساء الخير|اهلين|سلام|الو|ألو|مساء الورد|يا هلا)$/u', $normMsg) ||
            ($isEnglish && preg_match('/^(hi|hello|hey|good morning|good evening)$/i', $rawMsg))
        )) {
            $configuredGreeting = trim((string) ($company->settings['greeting_message'] ?? ''));
            if ($isSessionStart) {
                $greeting = $configuredGreeting !== '' ? $configuredGreeting : "أهلاً وسهلاً بك في {$company->name}! يسعدنا خدمتك.";
                $hasQuestion = str_contains($greeting, '؟') || str_contains($greeting, '?');
                $suffix = $hasQuestion
                    ? ' تفضل بطلبك أو استفسارك وسأجيبك فوراً.'
                    : ' كيف يمكننا مساعدتك اليوم؟ تفضل بطلبك أو استفسارك وسأجيبك فوراً.';
                return [
                    'reply' => $greeting . $suffix,
                    'meta' => ['intent' => 'greeting'],
                ];
            }

            return [
                'reply' => 'أهلاً بك من جديد! تفضل بسؤالك أو الخدمة التي تبحث عنها وسأفيدك مباشرة.',
                'meta' => ['intent' => 'greeting'],
            ];
        }

        // 1b. Structured Catalog Price & Availability Q&A (when catalog module is enabled)
        if ($company->hasModule('catalog')) {
            $catalogItems = CatalogItem::where('company_id', $company->id)
                ->orderBy('sort_order')
                ->orderBy('id')
                ->get();

            if ($catalogItems->isNotEmpty()) {
                $matchedCatalog = $catalogItems->filter(function (CatalogItem $item) use ($normMsg) {
                    $normName = trim($this->normalizeArabic($item->name));
                    $normCat = trim($this->normalizeArabic((string) $item->category));

                    return ($normName !== '' && mb_strpos($normMsg, $normName) !== false)
                        || ($normCat !== '' && mb_strlen($normCat) >= 3 && mb_strpos($normMsg, $normCat) !== false);
                })->values();

                $isCatalogAsk = (bool) preg_match('/(اسعار|الاسعار|كم سعر|سعر|قائمه|قائمة|منيو|المنتجات|الخدمات|الكتالوج|وش عندكم|ايش عندكم|متوفر|menu|catalog|price)/ui', $normMsg);

                if ($matchedCatalog->isNotEmpty() || $isCatalogAsk) {
                    $toShow = $matchedCatalog->isNotEmpty() ? $matchedCatalog->take(10) : $catalogItems->take(10);
                    $lines = [$matchedCatalog->isNotEmpty() ? "📋 **تفاصيل الأسعار والتوفر من كتالوج {$company->name}:**" : "🛍️ **أبرز المنتجات والخدمات المتوفرة في {$company->name}:**"];
                    $customLabels = [];
                    foreach (\App\Support\CatalogSettings::customFields($company) as $cf) {
                        $customLabels[$cf['key']] = $cf['label'];
                    }
                    foreach ($toShow as $it) {
                        $price = rtrim(rtrim(number_format((float) $it->price, 2, '.', ''), '0'), '.');
                        $avail = $it->is_available ? 'متوفر ✅' : 'غير متوفر ❌';
                        $extraBits = [];
                        if (is_array($it->extra_fields)) {
                            foreach ($it->extra_fields as $ek => $ev) {
                                if (trim((string) $ev) !== '') {
                                    $extraBits[] = ($customLabels[$ek] ?? $ek) . ': ' . $ev;
                                }
                            }
                        }
                        $extraLine = !empty($extraBits) ? ' — ' . implode('، ', $extraBits) : '';
                        $lines[] = "• **{$it->name}** — {$price} {$it->currency} ({$avail}){$extraLine}";
                    }
                    if ($company->hasModule('orders')) {
                        $lines[] = "\nلطلب أي صنف أرسل «أبغى أطلب» مع اسم الصنف والكمية.";
                    }

                    return [
                        'reply' => implode("\n", $lines),
                        'meta' => ['intent' => 'catalog_lookup', 'matched_count' => $toShow->count()],
                    ];
                }
            }
        }

        // Run document search early so specific inquiries matching PDF/Excel items take precedence over generic company fields
        $matchedRows = $documents->count() > 0 ? $this->searchDynamicDocumentRows($documents, $normMsg) : [];
        $hasStrongDocumentMatch = !empty($matchedRows) && (($matchedRows[0]['_score'] ?? 0) >= 2);

        // 2. Context-aware Pronoun & Follow-up Resolution (ongoing turns without a strong new topic)
        if (!$hasStrongDocumentMatch && (!empty($contextData['last_matched_row']) || !empty($contextData['last_matched_title']) || !empty($contextData['last_topic']))) {
            $rememberedRow = is_array($contextData['last_matched_row'] ?? null) ? $contextData['last_matched_row'] : null;
            $rememberedTitle = trim((string) ($contextData['last_matched_title'] ?? ($contextData['last_topic'] ?? '')));

            $isPriceFollowUp = (bool) preg_match('/^(كم|بكم|سعره|سعرها|السعر|الكشف|كم سعره|كم سعرها|كم السعر|كم الكشف|كم التكلفه|التكلفه|كم يكلف)\b/u', $normMsg)
                || ($isEnglish && preg_match('/\b(how much|price|cost|fee)\b/i', $rawMsg));

            $isDoctorFollowUp = (bool) preg_match('/(دكتور|الدكتور|طبيب|الطبيب|دكتوره|الدكتوره|استشاري|اخصائي|من الدكتور|مين الدكتور|اسم الدكتور)/u', $normMsg)
                || ($isEnglish && preg_match('/\b(doctor|physician)\b/i', $rawMsg));

            $isItemLocationFollowUp = (bool) preg_match('/(وينها|وينه|فينها|فينه|اي دور|الدور|الطابق|الجناح|الغرفه|موقعها|موقعه|مكانها|مكانه|موقع العياده|مكان العياده)/u', $normMsg);

            $isItemContactFollowUp = (bool) preg_match('/(رقمه|رقمها|واتسابه|واتسابها|واتس العياده|رقم العياده|تواصلهم)/u', $normMsg);

            $isItemScheduleFollowUp = (bool) preg_match('/(دوامه|دوامها|دوامهم|اوقاته|اوقاتها|مواعيده|مواعيدها|متي موجود|متي متوفر)/u', $normMsg);

            $isDetailFollowUp = (bool) preg_match('/(تفاصيله|تفاصيلها|تفاصيل اكثر|مواصفاته|مواصفاتها|معلومات اكثر|موجود|متوفر|عندكم منه)/u', $normMsg)
                || ($isEnglish && preg_match('/\b(details|more info|available|schedule|hours for it)\b/i', $rawMsg));

            $isBookingIntent = (bool) preg_match('/(احجز|حجز|موعد|ابغي احجز|ابي احجز|اريد احجز|كيف احجز|سجلني|نحجز)/u', $normMsg)
                || ($isEnglish && preg_match('/\b(book|appointment|reserve)\b/i', $rawMsg));

            $isAlternativeFollowUp = (bool) preg_match('/(غيره|غيرها|بديل|ثاني|خيار ثاني|اقل سعر|ارخص)/u', $normMsg);

            if ($isBookingIntent && $rememberedTitle !== '') {
                if (!$bookingEnabled) {
                    return [
                        'reply' => $this->buildBookingUnavailableReply($company),
                        'meta' => [
                            'intent' => 'booking_unavailable',
                            'matched_row' => $rememberedRow,
                            'matched_title' => $rememberedTitle,
                        ],
                    ];
                }

                $bookingReply = "بكل سرور! بخصوص حجز موعد لـ **{$rememberedTitle}**:\n"
                    . "• أرسل لي **اليوم والوقت المناسب لك** مع **الاسم الكريم** لتنسيق الموعد لك مباشرة.";
                if ($contactNum) {
                    $bookingReply .= "\n• أو للتنسيق السريع هاتفياً: {$contactNum}";
                }
                return [
                    'reply' => $bookingReply,
                    'meta' => [
                        'intent' => 'booking_interest',
                        'matched_row' => $rememberedRow,
                        'matched_title' => $rememberedTitle,
                    ],
                ];
            }

            if ($isDoctorFollowUp && $rememberedRow) {
                $doctorValue = $this->extractAttributeFromRow($rememberedRow, 'doctor');
                if ($doctorValue !== null) {
                    $suffix = $bookingEnabled ? 'هل تود معرفة موقع العيادة أو حجز موعد؟' : 'هل تود معرفة موقع العيادة أو تفاصيل أخرى؟';
                    return [
                        'reply' => "👨‍⚕️ الطبيب في **{$rememberedTitle}**:\n• {$doctorValue}\n\n{$suffix}",
                        'meta' => [
                            'intent' => 'doctor_followup',
                            'matched_row' => $rememberedRow,
                            'matched_title' => $rememberedTitle,
                        ],
                    ];
                }
            }

            if ($isItemLocationFollowUp && $rememberedRow) {
                $locValue = $this->extractAttributeFromRow($rememberedRow, 'location');
                if ($locValue !== null) {
                    $suffix = $bookingEnabled ? 'هل تود حجز موعد أو الاستفسار عن تفاصيل أخرى؟' : 'هل تود الاستفسار عن تفاصيل أخرى؟';
                    return [
                        'reply' => "📍 موقع **{$rememberedTitle}**:\n• {$locValue}\n\n{$suffix}",
                        'meta' => [
                            'intent' => 'location_followup',
                            'matched_row' => $rememberedRow,
                            'matched_title' => $rememberedTitle,
                        ],
                    ];
                }
            }

            if ($isItemContactFollowUp && $rememberedRow) {
                $contactValue = $this->extractAttributeFromRow($rememberedRow, 'contact');
                if ($contactValue !== null) {
                    return [
                        'reply' => "📞 رقم التواصل لـ **{$rememberedTitle}**:\n• {$contactValue}\n\nهل تود الاستفسار عن شيء آخر؟",
                        'meta' => [
                            'intent' => 'contact_followup',
                            'matched_row' => $rememberedRow,
                            'matched_title' => $rememberedTitle,
                        ],
                    ];
                }
            }

            if ($isItemScheduleFollowUp && $rememberedRow) {
                $scheduleValue = $this->extractAttributeFromRow($rememberedRow, 'schedule');
                if ($scheduleValue !== null) {
                    $suffix = $bookingEnabled ? 'هل تود حجز موعد يناسبك؟' : 'هل تود معرفة تفاصيل أخرى؟';
                    return [
                        'reply' => "⏰ مواعيد **{$rememberedTitle}**:\n• {$scheduleValue}\n\n{$suffix}",
                        'meta' => [
                            'intent' => 'schedule_followup',
                            'matched_row' => $rememberedRow,
                            'matched_title' => $rememberedTitle,
                        ],
                    ];
                }
            }

            if ($isPriceFollowUp && $rememberedRow) {
                $priceReply = $this->formatFollowUpPriceReply($rememberedRow, $rememberedTitle, $bookingEnabled);
                if ($priceReply !== null) {
                    return [
                        'reply' => $priceReply,
                        'meta' => [
                            'intent' => 'price_followup',
                            'matched_row' => $rememberedRow,
                            'matched_title' => $rememberedTitle,
                        ],
                    ];
                }
            }

            if (($isPriceFollowUp || $isDetailFollowUp || $isDoctorFollowUp || $isItemLocationFollowUp || $isItemContactFollowUp || $isItemScheduleFollowUp) && $rememberedRow) {
                $details = $this->formatDynamicRowDetails($rememberedRow, $company);
                $suffix = $bookingEnabled ? 'هل تود الاستفسار عن خيار آخر أو حجز موعد؟' : 'هل تود الاستفسار عن خيار أو تفاصيل أخرى؟';
                return [
                    'reply' => $details . "\n\n{$suffix}",
                    'meta' => [
                        'intent' => 'details_followup',
                        'matched_row' => $rememberedRow,
                        'matched_title' => $rememberedTitle,
                    ],
                ];
            }

            if ($isAlternativeFollowUp && $documents->count() > 0 && $rememberedTitle !== '') {
                $altQuery = $this->normalizeArabic($rememberedTitle);
                $altRows = $this->searchDynamicDocumentRows($documents, $altQuery);
                $filteredAlt = array_values(array_filter(
                    $altRows,
                    fn($r) => $this->extractRowTitle($r) !== $rememberedTitle
                ));
                if (!empty($filteredAlt)) {
                    return [
                        'reply' => $this->formatDynamicSummaryList($filteredAlt, $company, $isSessionStart, $bookingEnabled),
                        'meta' => [
                            'intent' => 'alternative_followup',
                            'matched_row' => $filteredAlt[0],
                            'matched_title' => $this->extractRowTitle($filteredAlt[0]),
                        ],
                    ];
                }
            }

            // Combined search with remembered topic if message had extra keywords
            if ($documents->count() > 0 && $rememberedTitle !== '' && mb_strlen($normMsg) > 3) {
                $combinedRows = $this->searchDynamicDocumentRows($documents, trim($normMsg . ' ' . $this->normalizeArabic($rememberedTitle)));
                if (!empty($combinedRows)) {
                    $matchedRows = $combinedRows;
                    $hasStrongDocumentMatch = ($matchedRows[0]['_score'] ?? 0) >= 2;
                }
            }
        }

        // 3. Location / Address Inquiry (only when not targeting a specific document section)
        if (!$hasStrongDocumentMatch && (
            preg_match('/(موقع|وين|عنوان|مكانكم|شارع|فرع|خريطه|خريطة|لوكيشن)/u', $normMsg) ||
            ($isEnglish && preg_match('/\b(location|where|address|place|map)\b/i', $rawMsg))
        )) {
            $reply = "📍 موقعنا في {$company->name}:\n" . ($company->address ?: "تفضل بزيارتنا في مقرنا الرئيسي.");
            if ($company->google_maps_url) {
                $reply .= "\n🗺 رابط خرائط جوجل: " . $company->google_maps_url;
            }
            if ($contactNum && $isSessionStart) {
                $reply .= "\n📞 هاتف التواصل: {$contactNum}";
            }
            return [
                'reply' => $reply,
                'meta' => ['intent' => 'location'],
            ];
        }

        // 4. Working Hours Inquiry (only when not targeting a specific document section)
        if (!$hasStrongDocumentMatch && (
            preg_match('/(دوام|وقت|ساعات|تفتحون|تغلقون|ايام|متى)/u', $normMsg) ||
            ($isEnglish && preg_match('/\b(hours|working hours|open|time|schedule)\b/i', $rawMsg))
        )) {
            $hoursText = $company->working_hours ?: "من 8 صباحاً حتى 10 مساءً، ويسعدنا دائماً استقبالكم.";
            $ongoingSuffix = $bookingEnabled
                ? 'هل ترغب في حجز موعد أو الاستفسار عن خدمة محددة؟'
                : 'هل تود الاستفسار عن خدمة أو قسم محدد؟';
            $reply = $isSessionStart
                ? "⏰ أوقات العمل في {$company->name}:\n{$hoursText}\n📞 هاتف: {$contactNum}"
                : "⏰ أوقات العمل لدينا:\n{$hoursText}\n\n{$ongoingSuffix}";

            return [
                'reply' => $reply,
                'meta' => ['intent' => 'working_hours'],
            ];
        }

        // 5. Contact / Support Inquiry (only when not targeting a specific document section)
        if (!$hasStrongDocumentMatch && (
            preg_match('/(رقم|اتصال|تواصل|هاتف|جوال|ايميل|دعم|خدمة عملاء|مسؤول)/u', $normMsg) ||
            ($isEnglish && preg_match('/\b(contact|phone|call|email|whatsapp|number|support)\b/i', $rawMsg))
        )) {
            $reply = "📞 معلومات التواصل مع منشأة {$company->name}:\n";
            if ($company->phone) $reply .= "• هاتف: {$company->phone}\n";
            if ($company->whatsapp_number) $reply .= "• واتساب: {$company->whatsapp_number}\n";
            if ($company->support_phone) $reply .= "• مسؤول المبيعات المباشر: {$company->support_phone}\n";
            if ($company->address) $reply .= "📍 الموقع: {$company->address}";
            return [
                'reply' => trim($reply),
                'meta' => ['intent' => 'contact'],
            ];
        }

        // 6. About Us / What do you offer (only if no document rows match)
        if (!$hasStrongDocumentMatch && (
            preg_match('/(من انتم|من أنتم|نبذه|نبذة|عنكم|عن المنشاه|عن المنشأة|عن الشركه|عن الشركة|نشاطكم|مشروعكم|ماهو مشروعكم|ما هو مشروعكم)/u', $normMsg) ||
            ($isEnglish && preg_match('/\b(who are you|about|about us|company|services)\b/i', $rawMsg))
        )) {
            $reply = "🏢 نبذة عن {$company->name}:\n";
            $reply .= ($company->about_us ?: "نحن نقدم أفضل المنتجات والخدمات ونهتم بتوفير أعلى معايير الجودة والأسعار لعملائنا.");
            if ($company->services_offered) {
                $reply .= "\n\n💡 أبرز ما نقدمه:\n" . $company->services_offered;
            }
            if ($contactNum) $reply .= "\n\n📞 للتواصل والاستفسار: {$contactNum}";
            return [
                'reply' => $reply,
                'meta' => ['intent' => 'about_us'],
            ];
        }

        // 7. Booking Intent without prior matched row
        if (
            preg_match('/(احجز|حجز|موعد|ابغي احجز|ابي احجز|اريد احجز|كيف احجز|سجلني|نحجز)/u', $normMsg) ||
            ($isEnglish && preg_match('/\b(book|appointment|reserve)\b/i', $rawMsg))
        ) {
            if (!$bookingEnabled) {
                return [
                    'reply' => $this->buildBookingUnavailableReply($company),
                    'meta' => ['intent' => 'booking_unavailable'],
                ];
            }

            $bookingAsk = $isSessionStart
                ? "أهلاً بك في **{$company->name}**! يسعدنا تنسيق موعدك.\n"
                : "بكل سرور، يسعدنا تنسيق موعدك.\n";

            if (!empty($matchedRows)) {
                $topTitle = $this->extractRowTitle($matchedRows[0]);
                $bookingAsk .= "بخصوص **{$topTitle}**، أرسل لي **اليوم والوقت المناسب لك** مع **الاسم الكريم** لإتمام التنسيق.";
                return [
                    'reply' => $bookingAsk,
                    'meta' => [
                        'intent' => 'booking_interest',
                        'matched_row' => $matchedRows[0],
                        'matched_title' => $topTitle,
                    ],
                ];
            }

            $bookingAsk .= "ما هي **الخدمة أو القسم المطلوب**، وما **اليوم والوقت المناسب لك**؟";
            return [
                'reply' => $bookingAsk,
                'meta' => ['intent' => 'booking_interest'],
            ];
        }

        // 8. Dynamic Budget / Numeric Inquiry
        $userBudget = $this->extractBudgetFromMessage($normMsg);
        if ($userBudget !== null && $documents->count() > 0) {
            $budgetReply = $this->evaluateDynamicBudgetAgainstData($userBudget, $documents, $company, $isSessionStart, $bookingEnabled);
            if ($budgetReply) {
                return [
                    'reply' => $budgetReply,
                    'meta' => [
                        'intent' => 'budget_inquiry',
                        'budget' => $userBudget,
                    ],
                ];
            }
        }

        // 9. Universal Semantic Document Search
        if (!empty($matchedRows)) {
            $topRow = $matchedRows[0];
            $topTitle = $this->extractRowTitle($topRow);

            if (count($matchedRows) === 1) {
                $singleDetails = $this->formatDynamicRowDetails($topRow, $company);
                if ($bookingEnabled) {
                    $followPrompt = $this->extractAttributeFromRow($topRow, 'doctor') !== null
                        ? "\n\nهل تود معرفة موقع العيادة أو حجز موعد؟"
                        : "\n\nهل تود معرفة تفاصيل إضافية أو حجز موعد لهذه الخدمة؟";
                } else {
                    $followPrompt = $this->extractAttributeFromRow($topRow, 'doctor') !== null
                        ? "\n\nهل تود معرفة تفاصيل أخرى عن هذه العيادة؟"
                        : "\n\nهل تود معرفة تفاصيل إضافية عن هذه الخدمة؟";
                }

                if ($isSessionStart && $contactNum) {
                    $followPrompt = "\n📞 للتواصل المباشر: {$contactNum}" . $followPrompt;
                }

                return [
                    'reply' => $singleDetails . $followPrompt,
                    'meta' => [
                        'intent' => 'item_inquiry',
                        'matched_row' => $topRow,
                        'matched_title' => $topTitle,
                    ],
                ];
            }

            if (count($matchedRows) <= 3) {
                $replies = [];
                foreach ($matchedRows as $row) {
                    $replies[] = $this->formatDynamicRowDetails($row, $company);
                }
                if ($isSessionStart) {
                    $callToAction = "\n📞 للتواصل المباشر والطلب: {$contactNum}";
                    if ($location) $callToAction .= "\n📍 الموقع: {$location}";
                } else {
                    $callToAction = $bookingEnabled
                        ? "\nهل تود معرفة تفاصيل إضافية أو حجز موعد لهذه الخدمة؟"
                        : "\nهل تود معرفة تفاصيل إضافية عن أي خيار منها؟";
                }
                return [
                    'reply' => implode("\n\n───────────────\n\n", $replies) . $callToAction,
                    'meta' => [
                        'intent' => 'item_inquiry',
                        'matched_row' => $topRow,
                        'matched_title' => $topTitle,
                    ],
                ];
            }

            return [
                'reply' => $this->formatDynamicSummaryList($matchedRows, $company, $isSessionStart, $bookingEnabled),
                'meta' => [
                    'intent' => 'item_inquiry',
                    'matched_row' => $topRow,
                    'matched_title' => $topTitle,
                ],
            ];
        }

        // 10. General Catalog / Offerings Request
        $isCatalogIntent = preg_match('/(قائمه|قائمة|كتالوج|منتجات|اصناف|أصناف|بضاعه|بضاعة|متوفر|موجود|ايش عندكم|شو عندكم|ماذا لديكم|ما لديكم|اعرض|ورني|عطني|اسعار|اسعاركم|عيادات|عياده|عيادة|اقسام|أقسام|تخصصات|خدمات|خدماتكم|اطباء|أطباء|دكاتره|دكاترة)/u', $normMsg) ||
            ($isEnglish && preg_match('/\b(list|catalog|catalogue|inventory|available|products|items|show me|prices|clinics|departments|services|doctors)\b/i', $rawMsg));

        if ($isCatalogIntent && $documents->count() > 0) {
            $catalogResponse = $this->formatDynamicCatalogOverview($documents, $company, $isSessionStart, $bookingEnabled);
            if ($catalogResponse) {
                return [
                    'reply' => $catalogResponse,
                    'meta' => ['intent' => 'catalog'],
                ];
            }
        }

        // 11. Universal Fallback
        if ($documents->count() > 0) {
            $catalogOverview = $this->formatDynamicCatalogOverview($documents, $company, $isSessionStart, $bookingEnabled);
            if ($catalogOverview) {
                $prefix = $isSessionStart
                    ? "أهلاً بك في **{$company->name}**! يسعدنا خدمتك والرد على استفسارك.\n\n"
                    : "إليك أبرز الخيارات المتاحة لدينا — أخبرني باسم الصنف أو الخدمة التي تقصدها لأفيدك مباشرة:\n\n";
                return [
                    'reply' => $prefix . $catalogOverview,
                    'meta' => ['intent' => 'fallback_catalog'],
                ];
            }
        }

        if ($isSessionStart) {
            $defaultReply = "أهلاً بك في **{$company->name}**! يسعدنا تواصلك.\n";
            if ($company->about_us) $defaultReply .= "{$company->about_us}\n";
            if ($company->services_offered) $defaultReply .= "💡 خدماتنا: {$company->services_offered}\n";
            if ($contactNum) $defaultReply .= "📞 للتواصل المباشر: {$contactNum}\n";
            if ($company->address) $defaultReply .= "📍 الموقع: {$company->address}";

            return [
                'reply' => trim($defaultReply),
                'meta' => ['intent' => 'fallback_default'],
            ];
        }

        $ongoingFallback = 'لم ألتقط النقطة المطلوبة بدقة — هل يمكنك توضيح اسم الخدمة أو الصنف الذي تسأل عنه؟';
        if ($contactNum) {
            $ongoingFallback .= "\nوإذا رغبت بالتواصل مع فريقنا مباشرة: {$contactNum}";
        }

        return [
            'reply' => $ongoingFallback,
            'meta' => ['intent' => 'fallback_clarify'],
        ];
    }

    /**
     * Format reply text for the target messaging channel.
     */
    protected function formatForChannel(string $reply, string $channel): string
    {
        if ($channel === 'whatsapp') {
            return preg_replace('/\*\*(.+?)\*\*/u', '*$1*', $reply) ?? $reply;
        }
        if (in_array($channel, ['instagram', 'messenger'], true)) {
            return preg_replace('/\*\*(.+?)\*\*/u', '$1', $reply) ?? $reply;
        }

        return $reply;
    }

    /**
     * Extract a specific attribute (doctor, location, contact, schedule) from row keys or detail lines.
     */
    protected function extractAttributeFromRow(array $row, string $attributeType): ?string
    {
        $cleanRow = $row;
        unset($cleanRow['_score'], $cleanRow['_num_price'], $cleanRow['_matched_words'], $cleanRow['_heading_hits']);

        $pattern = match ($attributeType) {
            'doctor' => '/(طبيب|دكتور|دكتوره|استشاري|اخصائي|doctor|physician)/u',
            'location' => '/(الموقع داخل المبني|موقع|دور|طابق|جناح|غرفه|مكان|location|floor|room)/u',
            'contact' => '/(واتساب|واتس|رقم|هاتف|جوال|تواصل|whatsapp|phone|contact)/u',
            'schedule' => '/(مواعيد|موعد|دوام|اوقات|ساعات|وقت|schedule|hours|time)/u',
            default => '/.*/u',
        };

        // 1. Check structured column keys directly
        foreach ($cleanRow as $colName => $colValue) {
            $colNameStr = trim((string) $colName);
            $colValStr = trim((string) $colValue);
            if ($colValStr === '' || $colNameStr === 'التفاصيل') {
                continue;
            }
            if (preg_match($pattern, $this->normalizeArabic($colNameStr))) {
                return $colValStr;
            }
        }

        // 2. Scan lines inside structured text fields (e.g. 'التفاصيل')
        foreach ($cleanRow as $colValue) {
            $text = trim((string) $colValue);
            if ($text === '') {
                continue;
            }
            $lines = preg_split('/\r?\n/u', $text) ?: [];
            foreach ($lines as $line) {
                $line = trim($line);
                if ($line === '') {
                    continue;
                }
                if (str_contains($line, ':')) {
                    [$label, $val] = array_pad(explode(':', $line, 2), 2, '');
                    $normLabel = $this->normalizeArabic($label);
                    if (preg_match($pattern, $normLabel) && trim($val) !== '') {
                        return trim($val);
                    }
                }
                if ($attributeType === 'doctor' && preg_match('/(\bد\.|دكتور|دكتوره|طبيب)/u', $this->normalizeArabic($line))) {
                    return $line;
                }
            }
        }

        return null;
    }

    /**
     * Format a focused price follow-up answer for a previously remembered document row.
     */
    protected function formatFollowUpPriceReply(array $row, string $title, bool $bookingEnabled = false): ?string
    {
        $cleanRow = $row;
        unset($cleanRow['_score'], $cleanRow['_num_price'], $cleanRow['_matched_words'], $cleanRow['_heading_hits']);

        $priceLines = [];
        foreach ($cleanRow as $colName => $colValue) {
            $colNameStr = trim((string) $colName);
            $colValStr = trim((string) $colValue);
            if ($colValStr === '') {
                continue;
            }
            if ($this->isPriceColumn($colNameStr)) {
                $formatted = is_numeric(str_replace(',', '', $colValStr))
                    ? number_format((float) str_replace(',', '', $colValStr))
                    : $colValStr;
                $priceLines[] = "💰 **{$colNameStr}:** {$formatted} ريال";
            }
        }

        if (empty($priceLines)) {
            return null;
        }

        $header = $title !== '' ? "بخصوص **{$title}**:" : 'بخصوص البند السابق:';
        $suffix = $bookingEnabled
            ? 'هل ترغب في حجز موعد أو الاستفسار عن تفاصيل أخرى؟'
            : 'هل ترغب في الاستفسار عن تفاصيل أخرى؟';
        return $header . "\n" . implode("\n", $priceLines) . "\n\n{$suffix}";
    }

    /**
     * Extract clean display title from a document row.
     */
    protected function extractRowTitle(array $row): string
    {
        foreach ($row as $k => $v) {
            if (in_array((string) $k, ['_score', '_num_price', '_matched_words', '_heading_hits'], true)) {
                continue;
            }
            $val = trim((string) $v);
            if ($val !== '' && !is_numeric($val) && !$this->isPriceColumn((string) $k)) {
                return $val;
            }
        }

        foreach ($row as $k => $v) {
            if (in_array((string) $k, ['_score', '_num_price', '_matched_words', '_heading_hits'], true)) {
                continue;
            }
            $val = trim((string) $v);
            if ($val !== '') {
                return $val;
            }
        }

        return '';
    }

    /**
     * Detect generic profile/PDF heading labels so they are never treated as a concrete clinic or product topic.
     */
    protected function isGenericDocumentSectionTitle(string $title): bool
    {
        $norm = $this->normalizeArabic($title);
        if ($norm === '') {
            return true;
        }

        return (bool) preg_match(
            '/^(نبذه\s*(?:عن|تعريفيه)|ملف\s*تعريفي|معلومات\s*(?:التشغيل|عامه|التواصل)|اوقات\s*(?:وساعات|العمل|الدوام)|ساعات\s*(?:العمل|الدوام)|الموقع\s*(?:والعنوان|الجغرافي)?|العنوان|رابط\s*خرائط|اسم\s*المنشاه|البند|التفاصيل|تنبيه\s*مهم|ملاحظه|ملاحظات)/u',
            $norm
        );
    }

    /**
     * Update conversation state, context_data memory, and compact rolling summary after every turn.
     */
    protected function updateConversationContext(
        Conversation $conversation,
        Company $company,
        string $incomingMessage,
        string $reply,
        string $engine,
        array $meta
    ): string {
        $contextData = is_array($conversation->context_data) ? $conversation->context_data : [];
        $normMsg = $this->normalizeArabic($incomingMessage);
        $documents = $company->documents()->where('status', 'ready')->get();

        // Ensure we track matched item & budget even when Gemini/OpenAI handled the turn
        $matchedTitle = $meta['matched_title'] ?? null;
        $matchedRow = $meta['matched_row'] ?? null;
        if (!$matchedRow && $documents->count() > 0) {
            $rows = $this->searchDynamicDocumentRows($documents, $normMsg);
            if (!empty($rows) && ($rows[0]['_score'] ?? 0) >= 2) {
                $candidateTitle = $this->extractRowTitle($rows[0]);
                if (!$this->isGenericDocumentSectionTitle($candidateTitle)) {
                    $matchedRow = $rows[0];
                    $matchedTitle = $candidateTitle;
                }
            }
        }
        if ($matchedTitle !== null && $this->isGenericDocumentSectionTitle((string) $matchedTitle)) {
            $matchedTitle = null;
        }

        $budget = $meta['budget'] ?? $this->extractBudgetFromMessage($normMsg);

        $intent = $meta['intent'] ?? null;
        if (!$intent) {
            if (preg_match('/(احجز|حجز|موعد|ابغي احجز|ابي احجز|اريد احجز|كيف احجز|\bbook\b|\bappointment\b)/ui', $normMsg . ' ' . $incomingMessage)) {
                $intent = $this->isBookingEnabled($company) ? 'booking_interest' : 'booking_unavailable';
            } elseif ($matchedTitle || $budget !== null || preg_match('/(سعر|بكم|كم|تفاصيل|عرض|دوام|موقع)/u', $normMsg)) {
                $intent = 'inquiring';
            } else {
                $intent = 'browsing';
            }
        }

        if ($matchedRow) {
            unset($matchedRow['_score'], $matchedRow['_num_price'], $matchedRow['_matched_words'], $matchedRow['_heading_hits']);
            $contextData['last_matched_row'] = $matchedRow;
        }
        if ($matchedTitle) {
            $contextData['last_matched_title'] = $matchedTitle;
            $contextData['last_topic'] = $matchedTitle;

            $recentTopics = is_array($contextData['recent_topics'] ?? null) ? $contextData['recent_topics'] : [];
            $recentTopics = array_values(array_filter($recentTopics, fn($t) => $t !== $matchedTitle));
            $recentTopics[] = $matchedTitle;
            $contextData['recent_topics'] = array_slice($recentTopics, -5);
        }
        if ($budget !== null) {
            $contextData['mentioned_budget'] = $budget;
        }

        $contextData['last_intent'] = $intent;
        $contextData['last_engine'] = $engine;
        $turnsCount = ((int) ($contextData['turns_count'] ?? 0)) + 1;
        $contextData['turns_count'] = $turnsCount;

        // Determine updated conversation_state (preserve human_handoff unless explicitly reset)
        $currentState = $conversation->conversation_state ?: 'browsing';
        $bookingEnabled = $this->isBookingEnabled($company);
        if ($currentState === 'human_handoff') {
            $newState = 'human_handoff';
        } elseif ($bookingEnabled && ($intent === 'booking_interest' || $currentState === 'booking')) {
            $newState = 'booking';
        } elseif (in_array($intent, ['item_inquiry', 'price_followup', 'details_followup', 'alternative_followup', 'budget_inquiry', 'inquiring', 'doctor_followup', 'location_followup', 'contact_followup', 'schedule_followup', 'booking_unavailable'], true)) {
            $newState = 'inquiring';
        } elseif ($currentState === 'inquiring' && !in_array($intent, ['greeting'], true)) {
            $newState = 'inquiring';
        } else {
            $newState = 'browsing';
        }

        // Maintain compact rolling Arabic summary (<= 500 chars)
        $summary = $conversation->summary;
        $shouldUpdateSummary = $turnsCount >= 4
            || $matchedTitle !== null
            || $budget !== null
            || $newState === 'booking';

        if ($shouldUpdateSummary) {
            $summaryParts = [];
            if (!empty($contextData['recent_topics'])) {
                $summaryParts[] = 'المواضيع: ' . implode('، ', $contextData['recent_topics']);
            }
            if (!empty($contextData['mentioned_budget'])) {
                $summaryParts[] = 'الميزانية: ' . number_format((float) $contextData['mentioned_budget']) . ' ريال';
            }
            $stateArabic = match ($newState) {
                'booking' => 'طلب حجز موعد',
                'inquiring' => 'استفسار عن تفاصيل/أسعار',
                'human_handoff' => 'محول لموظف',
                default => 'تصفح عام',
            };
            $summaryParts[] = "المرحلة: {$stateArabic}";
            $summaryParts[] = 'آخر سؤال: ' . mb_substr(trim($incomingMessage), 0, 120);

            $summary = mb_substr(implode(' | ', $summaryParts), 0, 500);
        }

        $conversation->update([
            'conversation_state' => $newState,
            'context_data' => $contextData,
            'summary' => $summary,
        ]);

        return $newState;
    }

    /**
     * Search any document's extracted rows or text sections for matching query tokens (domain-agnostic).
     */
    protected function searchDynamicDocumentRows($documents, string $normQuery): array
    {
        $matches = [];
        $words = preg_split('/\s+/u', $normQuery);

        // Filter out stop words that don't indicate a product, clinic, or feature
        $stopWords = [
            'في',
            'من',
            'ما',
            'هي',
            'هو',
            'هم',
            'شو',
            'ايش',
            'وش',
            'هل',
            'عن',
            'عندكم',
            'لديكم',
            'عندك',
            'موجود',
            'موجوده',
            'متوفر',
            'متوفره',
            'المتوفره',
            'الموجوده',
            'انا',
            'اريد',
            'ابغى',
            'ابغا',
            'ابغي',
            'ابي',
            'احتاج',
            'كم',
            'سعر',
            'السعر',
            'سعره',
            'سعرها',
            'اسعار',
            'بكم',
            'الكشف',
            'تكلفه',
            'التكلفه',
            'فقط',
            'معي',
            'عندي',
            'ممكن',
            'احصل',
            'علا',
            'على',
            'الي',
            'اللي',
            'التي',
            'الذي',
            'التفاصيل',
            'تفاصيل',
            'تفاصيله',
            'تفاصيلها',
            'مواصفاته',
            'مواصفاتها',
            'معلومات',
            'بخصوص',
            'اكثر',
            'وين',
            'اين',
            'فين',
            'وينه',
            'وينها',
            'مكان',
            'مكانه',
            'مكانها',
            'موقع',
            'موقعه',
            'موقعها',
            'رقم',
            'رقمه',
            'رقمها',
            'واتساب',
            'واتس',
            'واتسابه',
            'واتسابها',
            'تواصل',
            'دكتور',
            'الدكتور',
            'دكتوره',
            'الدكتوره',
            'دكتورها',
            'طبيب',
            'الطبيب',
            'اسم',
            'مين',
            'منو',
            'دوامه',
            'دوامهم',
            'اوقاته',
            'اوقاتها',
            'مواعيده',
            'احجز',
            'حجز',
            'موعد',
            'غيره',
            'غيرها',
            'بديل',
            'ثاني'
        ];
        $filteredWords = array_values(array_diff($words, $stopWords));

        if (empty($filteredWords)) {
            return [];
        }

        $queryAsksNotice = (bool) preg_match('/(تنبيه|ملاحظه|تنويه)/u', $normQuery);

        foreach ($documents as $doc) {
            $docHasRowMatch = false;
            $dataRows = is_array($doc->extracted_data) && array_is_list($doc->extracted_data)
                ? $doc->extracted_data
                : [];

            foreach ($dataRows as $row) {
                if (!is_array($row) || empty(array_filter($row))) {
                    continue;
                }

                $combinedText = implode(' ', array_merge(array_keys($row), array_values($row)));
                $rowText = $this->normalizeArabic($combinedText);
                $headingText = $this->normalizeArabic($this->extractRowTitle($row));
                $analysis = $this->analyzeTextMatch($rowText, $headingText, $filteredWords, $queryAsksNotice);

                if ($analysis['score'] > 0) {
                    $row['_score'] = $analysis['score'];
                    $row['_matched_words'] = $analysis['matched_words'];
                    $row['_heading_hits'] = $analysis['heading_hits'];
                    $matches[] = $row;
                    $docHasRowMatch = true;
                }
            }

            // Fallback: search raw extracted_text paragraphs if no structured rows matched
            if (!$docHasRowMatch && !empty($doc->extracted_text)) {
                $blocks = preg_split("/\n{2,}/u", (string) $doc->extracted_text, -1, PREG_SPLIT_NO_EMPTY) ?: [];
                foreach ($blocks as $block) {
                    $block = trim($block);
                    if ($block === '' || str_starts_with($block, '### محتوى ملف')) {
                        continue;
                    }

                    $normBlock = $this->normalizeArabic($block);
                    $lines = array_values(array_filter(array_map('trim', explode("\n", $block))));
                    $heading = $lines[0] ?? 'تفاصيل المستند';
                    $details = count($lines) > 1 ? implode("\n", array_slice($lines, 1)) : $block;
                    $normHeading = $this->normalizeArabic($heading);
                    $analysis = $this->analyzeTextMatch($normBlock, $normHeading, $filteredWords, $queryAsksNotice);

                    if ($analysis['score'] > 0) {
                        $matches[] = [
                            'القسم / البند' => $heading,
                            'التفاصيل' => $details,
                            '_score' => $analysis['score'],
                            '_matched_words' => $analysis['matched_words'],
                            '_heading_hits' => $analysis['heading_hits'],
                        ];
                    }
                }
            }
        }

        // Sort by distinct matched words DESC, heading hits DESC, then total score DESC
        usort($matches, function ($a, $b) {
            return [($b['_matched_words'] ?? 0), ($b['_heading_hits'] ?? 0), ($b['_score'] ?? 0)]
                <=> [($a['_matched_words'] ?? 0), ($a['_heading_hits'] ?? 0), ($a['_score'] ?? 0)];
        });

        // Dominant-match filtering so specific queries don't dump unrelated rows
        if (!empty($matches)) {
            $topWords = $matches[0]['_matched_words'] ?? 0;
            $topHeading = $matches[0]['_heading_hits'] ?? 0;
            $topScore = $matches[0]['_score'] ?? 0;

            if ($topWords >= 2) {
                $matches = array_values(array_filter($matches, function ($row) use ($topWords, $topScore) {
                    return ($row['_matched_words'] ?? 0) >= $topWords
                        || ($row['_score'] ?? 0) >= ($topScore * 0.8);
                }));
            } elseif ($topHeading >= 1 && $topScore >= 6) {
                $matches = array_values(array_filter($matches, function ($row) use ($topScore) {
                    return ($row['_heading_hits'] ?? 0) >= 1
                        && ($row['_score'] ?? 0) >= ($topScore * 0.75);
                }));
            }
        }

        return $matches;
    }

    /**
     * Analyze text & heading match quality for precision ranking and dominant-match filtering.
     *
     * @return array{score: int, matched_words: int, heading_hits: int}
     */
    protected function analyzeTextMatch(string $normText, string $normHeading, array $filteredWords, bool $queryAsksNotice = false): array
    {
        $score = 0;
        $matchedWords = 0;
        $headingHits = 0;

        foreach ($filteredWords as $w) {
            $w = trim($w);
            if (mb_strlen($w) < 2) {
                continue;
            }

            $candidates = $this->extractArabicStems($w);
            $matchedThisWord = false;
            $wordScore = 0;

            foreach ($candidates as $idx => $candidate) {
                if (mb_strlen($candidate) >= 2 && mb_strpos($normText, $candidate) !== false) {
                    $wordScore = ($idx === 0) ? 3 : 2;
                    $matchedThisWord = true;
                    break;
                }
            }

            if ($matchedThisWord) {
                $matchedWords++;
                $score += $wordScore;

                foreach ($candidates as $candidate) {
                    if ($normHeading !== '' && mb_strlen($candidate) >= 2 && mb_strpos($normHeading, $candidate) !== false) {
                        $headingHits++;
                        $score += 5;
                        break;
                    }
                }
            }
        }

        // Penalize boilerplate/disclaimer notices unless the customer asked about notices
        if (
            !$queryAsksNotice
            && $normHeading !== ''
            && preg_match('/(تنبيه مهم|ملاحظه هامه|ملاحظه|تنويه|اخلاء مسؤوليه)/u', $normHeading)
        ) {
            $score = (int) floor($score / 3);
            $matchedWords = min($matchedWords, 1);
            $headingHits = 0;
        }

        return [
            'score' => $score,
            'matched_words' => $matchedWords,
            'heading_hits' => $headingHits,
        ];
    }

    /**
     * Score normalized text against filtered normalized query words using Arabic stemming.
     */
    protected function scoreTextAgainstQueryWords(string $normText, array $filteredWords): int
    {
        $analysis = $this->analyzeTextMatch($normText, '', $filteredWords, true);
        return $analysis['score'];
    }

    /**
     * Generate normalized Arabic search stems for prefixes, suffixes, and common broken plurals.
     */
    protected function extractArabicStems(string $word): array
    {
        $stems = [$word];

        $pluralMap = [
            'عيادات' => ['عياد', 'عياده'],
            'العيادات' => ['عياد', 'عياده'],
            'عياده' => ['عياد'],
            'العياده' => ['عياد'],
            'اطباء' => ['طبيب', 'د.'],
            'الاطباء' => ['طبيب', 'د.'],
            'دكاتره' => ['طبيب', 'دكتور', 'د.'],
            'اقسام' => ['قسم', 'عياد'],
            'الاقسام' => ['قسم', 'عياد'],
            'اسعار' => ['سعر'],
            'الاسعار' => ['سعر'],
            'مواعيد' => ['موعد', 'وقت', 'دوام'],
            'المواعيد' => ['موعد', 'وقت', 'دوام'],
            'تخصصات' => ['تخصص', 'عياد'],
            'التخصصات' => ['تخصص', 'عياد'],
        ];

        if (isset($pluralMap[$word])) {
            foreach ($pluralMap[$word] as $mapped) {
                $stems[] = $mapped;
            }
        }

        // Strip common leading prefixes (ال, وال, بال, لل, كال, و, ب, ل)
        $prefixes = ['وال', 'بال', 'كال', 'لل', 'ال', 'و', 'ب', 'ل'];
        $strippedList = [$word];
        foreach ($prefixes as $prefix) {
            $pLen = mb_strlen($prefix);
            if (mb_strlen($word) > $pLen + 2 && mb_substr($word, 0, $pLen) === $prefix) {
                $sub = mb_substr($word, $pLen);
                $stems[] = $sub;
                $strippedList[] = $sub;
            }
        }

        // Strip plural / feminine suffixes (ات, ين, ون, ه) when resulting stem >= 3 chars
        foreach ($strippedList as $base) {
            foreach (['ات', 'ين', 'ون'] as $suffix) {
                if (mb_strlen($base) >= 5 && mb_substr($base, -2) === $suffix) {
                    $stems[] = mb_substr($base, 0, -2);
                }
            }
            if (mb_strlen($base) >= 4 && mb_substr($base, -1) === 'ه') {
                $stems[] = mb_substr($base, 0, -1);
            }
        }

        return array_values(array_unique($stems));
    }

    /**
     * Format a single document row dynamically using its actual column keys.
     */
    protected function formatDynamicRowDetails(array $row, Company $company): string
    {
        unset($row['_score'], $row['_num_price'], $row['_matched_words'], $row['_heading_hits']);
        $lines = [];

        // Determine title: first non-empty text column
        $title = '';
        $titleKey = null;
        foreach ($row as $k => $v) {
            if (!empty(trim((string) $v)) && !is_numeric($v)) {
                $title = trim((string) $v);
                $titleKey = (string) $k;
                break;
            }
        }

        $lines[] = "✨ **" . ($title ?: 'تفاصيل الصنف / الخدمة') . "**";

        foreach ($row as $colName => $colValue) {
            $colName = trim((string) $colName);
            $colValue = trim((string) $colValue);
            if (empty($colValue)) continue;

            // Avoid printing the heading twice when it's already used as title
            if ($colName === $titleKey && $colValue === $title) {
                continue;
            }

            // Detect price columns
            if ($this->isPriceColumn($colName)) {
                $formatted = is_numeric(str_replace(',', '', $colValue)) ? number_format((float) str_replace(',', '', $colValue)) : $colValue;
                $lines[] = "💰 **{$colName}:** {$formatted} ريال";
            } elseif ($colName === 'التفاصيل') {
                $lines[] = $colValue;
            } else {
                $lines[] = "• **{$colName}:** {$colValue}";
            }
        }

        return implode("\n", $lines);
    }

    /**
     * Format a dynamic summary list of multiple matching rows.
     */
    protected function formatDynamicSummaryList(array $rows, Company $company, bool $isSessionStart = true, bool $bookingEnabled = false): string
    {
        $header = $isSessionStart
            ? "📋 **الخيارات والمعلومات المطابقة لطلبك لدى {$company->name}:**\n"
            : "📋 **الخيارات المطابقة:**\n";
        $lines = [$header];
        $i = 1;

        foreach (array_slice($rows, 0, 12) as $row) {
            unset($row['_score'], $row['_num_price'], $row['_matched_words'], $row['_heading_hits']);
            $firstCol = '';
            $detailCol = '';
            $priceCol = '';

            foreach ($row as $k => $v) {
                $v = trim((string) $v);
                if (empty($v)) continue;

                if (empty($firstCol)) {
                    $firstCol = $v;
                } elseif ($k === 'التفاصيل' && $v !== $firstCol) {
                    $detailCol = "\n   " . str_replace("\n", "\n   ", $v);
                } elseif ($this->isPriceColumn((string) $k)) {
                    $formatted = is_numeric(str_replace(',', '', $v)) ? number_format((float) str_replace(',', '', $v)) : $v;
                    $priceCol = " — **{$formatted} ريال**";
                }
            }

            if ($detailCol !== '') {
                $lines[] = "🔹 **{$firstCol}**{$priceCol}{$detailCol}";
            } else {
                $lines[] = "{$i}. **{$firstCol}**{$priceCol}";
                $i++;
            }
        }

        if ($isSessionStart) {
            $contactNum = $company->phone ?: $company->whatsapp_number;
            $lines[] = "\n💡 اذكر اسم أي بند أو عيادة لمعرفة تفاصيلها فوراً، أو تواصل معنا على: {$contactNum}";
        } else {
            $lines[] = $bookingEnabled
                ? "\n💡 اذكر اسم البند الذي تريده وسأعطيك تفاصيله أو أنسّق لك موعداً."
                : "\n💡 اذكر اسم البند الذي تريده وسأعطيك تفاصيله مباشرة.";
        }

        return implode("\n", $lines);
    }

    /**
     * Format dynamic catalog overview from whatever documents are stored for this company.
     */
    protected function formatDynamicCatalogOverview($documents, Company $company, bool $isSessionStart = true, bool $bookingEnabled = false): ?string
    {
        $allRows = [];

        foreach ($documents as $doc) {
            if (!empty($doc->extracted_data) && is_array($doc->extracted_data) && array_is_list($doc->extracted_data)) {
                foreach ($doc->extracted_data as $row) {
                    if (is_array($row) && !empty(array_filter($row))) {
                        $allRows[] = $row;
                    }
                }
            }
        }

        if (empty($allRows)) {
            // Text document fallback
            foreach ($documents as $doc) {
                if (!empty($doc->extracted_text)) {
                    $header = $isSessionStart
                        ? "📋 **قائمة البيانات المتاحة لدى {$company->name}:**\n\n"
                        : "📋 **البيانات المتاحة:**\n\n";
                    return $header . mb_substr($doc->extracted_text, 0, 2500);
                }
            }
            return null;
        }

        $header = $isSessionStart
            ? "📋 **قائمة البيانات والخدمات المتاحة لدى {$company->name}:**\n"
            : "📋 **الخدمات والبنود المتاحة:**\n";
        $lines = [$header];
        $i = 1;
        $isPdfSections = isset($allRows[0]['القسم / البند']);

        if ($isPdfSections) {
            $charBudget = 2500;
            $currentLen = 0;
            foreach (array_slice($allRows, 0, 15) as $row) {
                $heading = trim((string) ($row['القسم / البند'] ?? ''));
                $details = trim((string) ($row['التفاصيل'] ?? ''));
                $entry = "🔹 **{$heading}**";
                if ($details !== '' && $details !== $heading) {
                    $entry .= "\n" . $details;
                }
                if ($currentLen + mb_strlen($entry) > $charBudget) {
                    break;
                }
                $lines[] = $entry;
                $currentLen += mb_strlen($entry);
            }
        } else {
            foreach (array_slice($allRows, 0, 12) as $row) {
                $labelParts = [];
                $priceStr = '';

                foreach ($row as $k => $v) {
                    $v = trim((string) $v);
                    if (empty($v)) continue;

                    if ($this->isPriceColumn((string) $k)) {
                        $formatted = is_numeric(str_replace(',', '', $v)) ? number_format((float) str_replace(',', '', $v)) : $v;
                        $priceStr = " — **{$formatted} ريال**";
                    } elseif (count($labelParts) < 2 && !is_numeric($v)) {
                        $labelParts[] = $v;
                    }
                }

                $label = implode(' ', $labelParts);
                $lines[] = "{$i}. **{$label}**{$priceStr}";
                $i++;
            }
        }

        if ($isSessionStart) {
            $contactNum = $company->phone ?: $company->whatsapp_number;
            $lines[] = "\n✨ لمعرفة تفاصيل أي عنصر أو الاستفسار عنه، يمكنك الرد باسمه أو الاتصال بنا: {$contactNum}";
        } else {
            $lines[] = $bookingEnabled
                ? "\n✨ أرسل اسم أي عنصر لأعطيك كامل تفاصيله أو أساعدك في الحجز."
                : "\n✨ أرسل اسم أي عنصر لأعطيك كامل تفاصيله مباشرة.";
        }

        return implode("\n", $lines);
    }

    /**
     * Dynamically evaluate a customer's mentioned budget against document price columns.
     */
    protected function evaluateDynamicBudgetAgainstData(float $budget, $documents, Company $company, bool $isSessionStart = true, bool $bookingEnabled = false): ?string
    {
        $rowsWithPrice = [];

        foreach ($documents as $doc) {
            if (empty($doc->extracted_data) || !is_array($doc->extracted_data)) continue;

            foreach ($doc->extracted_data as $row) {
                if (!is_array($row)) continue;

                foreach ($row as $k => $v) {
                    if ($this->isPriceColumn($k)) {
                        $numericPrice = (float)preg_replace('/[^0-9]/', '', (string)$v);
                        if ($numericPrice > 0) {
                            $row['_num_price'] = $numericPrice;
                            $rowsWithPrice[] = $row;
                            break;
                        }
                    }
                }
            }
        }

        if (empty($rowsWithPrice)) return null;

        // Sort by price ascending
        usort($rowsWithPrice, fn($a, $b) => ($a['_num_price'] <=> $b['_num_price']));

        $cheapest = $rowsWithPrice[0];
        $minPrice = $cheapest['_num_price'];
        $formattedBudget = number_format($budget);
        $contactNum = $company->phone ?: $company->whatsapp_number;
        $location = $company->address ?: 'المقر الرئيسي';

        // Case 1: Budget is less than minimum price
        if ($budget < $minPrice) {
            $cheapestTitle = '';
            foreach ($cheapest as $k => $v) {
                if (!empty(trim((string)$v)) && !is_numeric($v) && !$this->isPriceColumn($k)) {
                    $cheapestTitle = trim((string)$v);
                    break;
                }
            }
            $cheapestPriceStr = number_format($minPrice);

            $intro = $isSessionStart ? "أهلاً بك في **{$company->name}**! يسعدنا خدمتك والرد على استفسارك بدقة. 🤝\n\n" : '';
            $footer = $isSessionStart
                ? "• كما نرحب بتواصلك المباشر مع الإدارة للاستفسار عن أي عروض أو خيارات خاصة: {$contactNum}\n📍 الموقع: {$location}"
                : "• تفضل بإخباري إذا رغبت في معرفة تفاصيل هذا الخيار أو بدائل أخرى.";

            return $intro .
                "بخصوص ميزانيتك المذكورة (**{$formattedBudget} ريال**):\n" .
                "• أقل خيار متوفر لدينا يبدأ بسعر كاش (**{$cheapestPriceStr} ريال**) لـ ({$cheapestTitle}).\n\n" .
                "💡 **الخيارات المتاحة لخدمتك:**\n" .
                "• يمكنك الاستفادة من مبلغ (**{$formattedBudget} ريال**) كـ **دفعة أولى** في حال توفر نظام التقسيط أو التسهيلات الميسرة.\n" .
                $footer;
        }

        // Case 2: Budget fits items
        $matching = [];
        foreach ($rowsWithPrice as $row) {
            if ($row['_num_price'] <= $budget * 1.15) {
                $matching[] = $row;
            }
        }

        $lines = [];
        if ($isSessionStart) {
            $lines[] = "أهلاً بك في **{$company->name}**! يسعدنا تواصلك.";
        }
        $lines[] = "بخصوص ميزانيتك المحددة (**{$formattedBudget} ريال**)، إليك أنسب الخيارات المتاحة لدينا في حدود هذه الميزانية:\n";

        $i = 1;
        foreach (array_slice($matching, 0, 4) as $item) {
            $title = '';
            foreach ($item as $k => $v) {
                if (!empty(trim((string)$v)) && !is_numeric($v) && !$this->isPriceColumn($k)) {
                    $title = trim((string)$v);
                    break;
                }
            }
            $priceStr = number_format($item['_num_price']);
            $lines[] = "{$i}. **{$title}** — **{$priceStr} ريال**";
            $i++;
        }

        $lines[] = $isSessionStart
            ? "\n📞 للتواصل والاستفسار المباشر: {$contactNum}\n📍 الموقع: {$location}"
            : ($bookingEnabled
                ? "\nأي خيار من هذه الخيارات تود معرفة تفاصيله أو حجزه؟"
                : "\nأي خيار من هذه الخيارات تود معرفة تفاصيله؟");

        return implode("\n", $lines);
    }

    /**
     * Check if a column name represents price/cost.
     */
    protected function isPriceColumn(string $colName): bool
    {
        $norm = $this->normalizeArabic($colName);
        return (bool)preg_match('/(سعر|قيمه|قيمة|تكلفه|تكلفة|مبلغ|price|cost|fee|amount|fee)/u', $norm);
    }

    /**
     * Extract budget/amount mentioned by customer in Arabic or English.
     */
    protected function extractBudgetFromMessage(string $normMsg): ?float
    {
        // Matches e.g. "40 الف", "40الف", "150 الف", "150k"
        if (preg_match('/([0-9]{1,4})\s*(?:الف|ألف|k)/u', $normMsg, $m)) {
            $val = (float)$m[1] * 1000;
            if ($val > 1000) return $val;
        }

        // Matches e.g. "40000", "120000"
        if (preg_match('/(?:معي|عندي|ميزانيتي|ميزانية|بحدود|حوالي|قدرتي|فلوسي|بمبلغ|ب|احصل)\s*([0-9]{4,7})/u', $normMsg, $m)) {
            $val = (float)$m[1];
            if ($val >= 5000) return $val;
        }

        return null;
    }

    /**
     * Arabic text normalizer (unifies alef forms, taa marboota, removes diacritics, converts numerals).
     */
    protected function normalizeArabic(string $text): string
    {
        $text = mb_strtolower($text);

        // Convert Eastern Arabic-Indic numerals (٠-٩) to standard (0-9)
        $easternNumerals = ['٠', '١', '٢', '٣', '٤', '٥', '٦', '٧', '٨', '٩'];
        $westernNumerals = ['0', '1', '2', '3', '4', '5', '6', '7', '8', '9'];
        $text = str_replace($easternNumerals, $westernNumerals, $text);

        // Replace alef variants (أ, إ, آ -> ا)
        $text = preg_replace('/[إأآا]/u', 'ا', $text);
        // Replace taa marboota (ة -> ه)
        $text = preg_replace('/[ةه]/u', 'ه', $text);
        // Replace yaa variants (ى -> ي)
        $text = preg_replace('/[يى]/u', 'ي', $text);
        // Remove Arabic diacritics (harakat)
        $text = preg_replace('/[\x{064B}-\x{0652}]/u', '', $text);
        // Strip punctuation and symbols
        $text = preg_replace('/[؟\?!\.,;:\-_=\+\(\)\[\]\{\}\/\\\"\'«»]/u', ' ', $text);
        // Clean multiple spaces
        $text = preg_replace('/\s+/u', ' ', $text);

        return trim($text);
    }

    /**
     * WhatsApp / Channel bot coordinator for stadium hourly, consecutive 2h, and recurring monthly bookings.
     *
     * @return array{reply: string, conversation_state: string, intent: string}|null
     */
    protected function handleStadiumBookingFlowIfActive(
        Company $company,
        Conversation $conversation,
        string $incomingMessage,
        string $channel = 'whatsapp'
    ): ?array {
        $normMsg = $this->normalizeArabic($incomingMessage);
        $rawTrim = trim($incomingMessage);
        $contextData = is_array($conversation->context_data) ? $conversation->context_data : [];
        $draft = !empty($contextData['stadium_draft']) && is_array($contextData['stadium_draft'])
            ? $contextData['stadium_draft']
            : null;

        if ($draft && !empty($draft['updated_at'])) {
            try {
                if (Carbon::parse($draft['updated_at'])->lt(Carbon::now()->subMinutes(45))) {
                    $draft = null;
                    unset($contextData['stadium_draft']);
                    $conversation->update(['context_data' => $contextData]);
                }
            } catch (\Throwable $e) {
                $draft = null;
            }
        }

        if ($draft && preg_match('/^(الغاء|الغي|توقف|cancel)$/ui', $normMsg)) {
            unset($contextData['stadium_draft']);
            $conversation->update([
                'context_data' => $contextData,
                'conversation_state' => 'browsing',
            ]);
            return [
                'reply' => 'تم إلغاء طلب حجز الملعب. يمكنك البدء بحجز جديد في أي وقت!',
                'conversation_state' => 'browsing',
                'intent' => 'stadium_booking_cancelled',
            ];
        }

        /** @var \App\Services\StadiumBookingService $stadiumService */
        $stadiumService = app(\App\Services\StadiumBookingService::class);
        $tz = (string) ($company->settings['timezone'] ?? 'Asia/Riyadh');

        // One-word renewal reply after 2-day recurring reminder
        if (!$draft && preg_match('/^(تجديد|جدد|جدد الاشتراك|نعم جدد)$/ui', $normMsg)) {
            $lastRecurring = Appointment::where('company_id', $company->id)
                ->where('customer_phone', $conversation->customer_phone)
                ->where('is_recurring', true)
                ->whereNotNull('recurring_group_id')
                ->orderByDesc('appointment_date')
                ->first();

            if ($lastRecurring) {
                $renewRes = $stadiumService->renewRecurringGroup($company, (string) $lastRecurring->recurring_group_id, 4);
                if ($renewRes['ok']) {
                    $first = $renewRes['appointments'][0] ?? null;
                    return [
                        'reply' => "✅ تم تجديد حجزك الدائم لمدة 4 أسابيع قادمة بنجاح!\n"
                            . "• رقم المجموعة: {$renewRes['recurring_group_id']}\n"
                            . "• أول موعد جديد: " . ($first?->appointment_date?->toDateString() ?: '') . " الساعة " . ($first?->appointment_time ?: ''),
                        'conversation_state' => 'browsing',
                        'intent' => 'stadium_recurring_renewed',
                    ];
                }
                return [
                    'reply' => "⚠️ تعذر التجديد التلقائي لنفس الموعد بسبب تعارض: " . ($renewRes['message'] ?? '') . "\nأرسل اليوم والوقت الجديد الذي تفضله.",
                    'conversation_state' => 'booking',
                    'intent' => 'stadium_renewal_conflict',
                ];
            }
        }

        $hasTrigger = (bool) preg_match('/(احجز|حجز|ملعب|ملاعب|الاوقات المتاحه|اوقات متاحه|متاحه|ساعه|ساعتين|دائم|شهري|book|stadium)/ui', $normMsg);
        if (!$draft && !$hasTrigger) {
            return null;
        }

        $draft = $draft ?? ['step' => 'init'];
        $draft['updated_at'] = Carbon::now()->toIso8601String();

        // Parse duration
        if (preg_match('/(ساعتين|2 ساع|ساعتان|\b2\b)/ui', $normMsg) && empty($draft['available_slots']) && empty($draft['awaiting_stadium_choice'])) {
            $draft['duration_hours'] = 2;
        } elseif (preg_match('/(ساعه واحده|ساعه|\b1\b)/ui', $normMsg) && empty($draft['available_slots']) && empty($draft['awaiting_stadium_choice']) && empty($draft['duration_hours'])) {
            $draft['duration_hours'] = 1;
        }

        // Parse recurring monthly
        if (preg_match('/(دائم|شهري|كل اسبوع|4 اسابيع|اشتراك)/ui', $normMsg)) {
            $draft['is_recurring'] = true;
            $draft['recurring_weeks'] = 4;
        }

        // Parse date
        $parsedDate = $this->parseStadiumDateFromText($normMsg, $rawTrim, $tz);
        if ($parsedDate !== null) {
            $draft['appointment_date'] = $parsedDate;
            unset($draft['available_slots'], $draft['appointment_time']);
        }

        // Match stadium if user named one or picked stadium number
        $activeStadiums = array_values(array_filter($stadiumService->getStadiums($company), fn ($s) => !empty($s['is_active'])));
        if (empty($activeStadiums)) {
            $activeStadiums = $stadiumService->getStadiums($company);
        }

        if (count($activeStadiums) === 1 && empty($draft['stadium_name'])) {
            $draft['stadium_name'] = $activeStadiums[0]['name'];
        } elseif (!empty($draft['awaiting_stadium_choice']) && preg_match('/^([1-9][0-9]*)$/u', $normMsg, $sm)) {
            $idx = ((int) $sm[1]) - 1;
            if (isset($activeStadiums[$idx])) {
                $draft['stadium_name'] = $activeStadiums[$idx]['name'];
                unset($draft['awaiting_stadium_choice']);
            }
        } else {
            foreach ($activeStadiums as $st) {
                if (mb_stripos($normMsg, $this->normalizeArabic($st['name'])) !== false) {
                    $draft['stadium_name'] = $st['name'];
                    unset($draft['awaiting_stadium_choice']);
                    break;
                }
            }
        }

        // Handle conflict decision for recurring booking
        if (!empty($draft['awaiting_conflict_decision'])) {
            if (preg_match('/(استثناء|استثني|اكمل|تخطي)/ui', $normMsg)) {
                $draft['skip_conflicts'] = true;
                unset($draft['awaiting_conflict_decision']);
            } elseif (preg_match('/(تغيير|غير|وقت اخر)/ui', $normMsg)) {
                unset($draft['awaiting_conflict_decision'], $draft['appointment_time'], $draft['available_slots']);
            }
        }

        // Step 1: need date
        if (empty($draft['appointment_date'])) {
            $contextData['stadium_draft'] = $draft;
            $conversation->update(['context_data' => $contextData, 'conversation_state' => 'booking']);
            return [
                'reply' => "أهلاً بك في {$company->name} ⚽\nفي أي يوم أو تاريخ ترغب بحجز الملعب؟ (مثال: اليوم، غداً، الأحد، أو 2026-12-10)",
                'conversation_state' => 'booking',
                'intent' => 'stadium_ask_date',
            ];
        }

        // Step 2: need duration (1h or 2h consecutive)
        if (empty($draft['duration_hours'])) {
            $contextData['stadium_draft'] = $draft;
            $conversation->update(['context_data' => $contextData, 'conversation_state' => 'booking']);
            return [
                'reply' => "كم مدة الحجز المطلوبة ليوم {$draft['appointment_date']}؟\n1️⃣ ساعة واحدة\n2️⃣ ساعتان متتاليتان\n\n*(ملاحظة: إذا كنت تريد حجزاً دائماً أسبوعياً لمدة شهر، أضف كلمة «دائم»)*",
                'conversation_state' => 'booking',
                'intent' => 'stadium_ask_duration',
            ];
        }

        // Step 3: need stadium choice if multiple stadiums exist
        if (empty($draft['stadium_name']) && count($activeStadiums) > 1) {
            $draft['awaiting_stadium_choice'] = true;
            $contextData['stadium_draft'] = $draft;
            $conversation->update(['context_data' => $contextData, 'conversation_state' => 'booking']);
            $lines = ["اختر الملعب المطلوب بإرسال رقمه:"];
            foreach ($activeStadiums as $i => $st) {
                $price = ($draft['duration_hours'] === 2) ? $st['price_2h'] : $st['price_1h'];
                $lines[] = ($i + 1) . "️⃣ {$st['name']} ({$st['size']}) — السعر: {$price}";
            }
            return [
                'reply' => implode("\n", $lines),
                'conversation_state' => 'booking',
                'intent' => 'stadium_ask_stadium',
            ];
        }

        $stadiumName = $draft['stadium_name'] ?? ($activeStadiums[0]['name'] ?? 'الملعب الرئيسي');
        $duration = (int) $draft['duration_hours'];

        // Step 4: check if user selected a slot from previously listed slots
        if (!empty($draft['available_slots']) && empty($draft['appointment_time'])) {
            $slots = $draft['available_slots'];
            if (preg_match('/^([1-9][0-9]*)$/u', $normMsg, $m)) {
                $idx = ((int) $m[1]) - 1;
                if (isset($slots[$idx])) {
                    $draft['appointment_time'] = $slots[$idx]['start_time'];
                }
            } elseif (preg_match('/(\d{1,2})(?::00)?/u', $normMsg, $hm)) {
                $reqHour = sprintf('%02d:00', ((int) $hm[1]) % 24);
                foreach ($slots as $s) {
                    if ($s['start_time'] === $reqHour) {
                        $draft['appointment_time'] = $s['start_time'];
                        break;
                    }
                }
            }
        }

        // If time still not chosen, list available slots
        if (empty($draft['appointment_time'])) {
            $slots = $stadiumService->getAvailableSlots($company, Carbon::parse($draft['appointment_date'], $tz), $duration, $stadiumName);
            if (empty($slots)) {
                unset($draft['appointment_date'], $draft['available_slots']);
                $contextData['stadium_draft'] = $draft;
                $conversation->update(['context_data' => $contextData, 'conversation_state' => 'booking']);
                return [
                    'reply' => "عذراً، لا توجد أوقات متاحة في «{$stadiumName}» بتاريخ " . Carbon::parse($draft['appointment_date'], $tz)->toDateString() . " لمدة " . ($duration === 2 ? 'ساعتين متتاليتين' : 'ساعة واحدة') . ".\nأرسل يوماً آخر أو اكتب «ساعة» لعرض الساعات المفردة.",
                    'conversation_state' => 'booking',
                    'intent' => 'stadium_no_slots',
                ];
            }

            $draft['available_slots'] = $slots;
            $contextData['stadium_draft'] = $draft;
            $conversation->update(['context_data' => $contextData, 'conversation_state' => 'booking']);

            $durationLabel = $duration === 2 ? 'ساعتان متتاليتان' : 'ساعة واحدة';
            $typeLabel = !empty($draft['is_recurring']) ? ' (حجز دائم شهري - 4 أسابيع)' : '';
            $lines = ["⚽ الأوقات المتاحة لـ «{$stadiumName}» يوم {$draft['appointment_date']} ({$durationLabel}){$typeLabel}:"];
            foreach ($slots as $i => $s) {
                $lines[] = ($i + 1) . "️⃣ {$s['label']} — ({$s['price']})";
            }
            $lines[] = "\nأرسل رقم الوقت المناسب لتأكيد الحجز مباشرة.";

            return [
                'reply' => implode("\n", $lines),
                'conversation_state' => 'booking',
                'intent' => 'stadium_list_slots',
            ];
        }

        // Step 5: create the booking!
        $bookResult = $stadiumService->bookStadium($company, [
            'customer_name' => $conversation->customer_name ?: 'عميل واتساب',
            'customer_phone' => $conversation->customer_phone,
            'appointment_date' => $draft['appointment_date'],
            'appointment_time' => $draft['appointment_time'],
            'duration_hours' => $duration,
            'stadium_name' => $stadiumName,
            'is_recurring' => !empty($draft['is_recurring']),
            'recurring_weeks' => !empty($draft['is_recurring']) ? (int) ($draft['recurring_weeks'] ?? 4) : 1,
            'skip_conflicts' => !empty($draft['skip_conflicts']),
            'channel' => $channel,
        ]);

        if (!$bookResult['ok']) {
            if (!empty($bookResult['conflicts'])) {
                $draft['awaiting_conflict_decision'] = true;
                $contextData['stadium_draft'] = $draft;
                $conversation->update(['context_data' => $contextData, 'conversation_state' => 'booking']);

                return [
                    'reply' => "⚠️ يوجد تعارض في الحجز الدائم بالتواريخ التالية: " . implode('، ', $bookResult['conflicts']) . "\n"
                        . "أرسل «استثناء» لحجز الأسابيع المتاحة فقط، أو أرسل «تغيير» لاختيار وقت آخر.",
                    'conversation_state' => 'booking',
                    'intent' => 'stadium_recurring_conflict',
                ];
            }

            unset($draft['appointment_time'], $draft['available_slots']);
            $contextData['stadium_draft'] = $draft;
            $conversation->update(['context_data' => $contextData, 'conversation_state' => 'booking']);

            return [
                'reply' => "⚠️ " . ($bookResult['message'] ?? 'تعذر تأكيد الحجز.') . "\nيرجى اختيار وقت آخر.",
                'conversation_state' => 'booking',
                'intent' => 'stadium_booking_error',
            ];
        }

        unset($contextData['stadium_draft']);
        $conversation->update([
            'context_data' => $contextData,
            'conversation_state' => 'browsing',
        ]);

        $firstApt = $bookResult['appointments'][0];
        $codes = collect($bookResult['appointments'])->map(fn ($a) => "#{$a->booking_code} ({$a->appointment_date->toDateString()})")->implode('، ');
        $depositCfg = $stadiumService->getDepositConfig($company);

        $reply = "✅ تم تأكيد حجز الملعب بنجاح في {$company->name}!\n"
            . "• الملعب: {$stadiumName}\n"
            . "• الموعد: {$draft['appointment_date']} الساعة {$firstApt->appointment_time} (" . ($duration === 2 ? 'ساعتان متتاليتان' : 'ساعة واحدة') . ")\n"
            . "• أرقام الحجز: {$codes}\n"
            . "• الإجمالي: {$bookResult['total_price']}";

        if (!empty($bookResult['recurring_group_id'])) {
            $reply .= "\n• رقم مجموعة الحجز الدائم: {$bookResult['recurring_group_id']}";
        }
        if (!empty($depositCfg['enabled'])) {
            $reply .= "\n\n💳 العربون المطلوب: {$depositCfg['amount']} {$depositCfg['currency']}";
            if (!empty($depositCfg['instructions'])) {
                $reply .= "\n{$depositCfg['instructions']}";
            }
        }

        return [
            'reply' => $reply,
            'conversation_state' => 'browsing',
            'intent' => 'stadium_booking_confirmed',
        ];
    }

    protected function parseStadiumDateFromText(string $normMsg, string $rawTrim, string $tz): ?string
    {
        if (preg_match('/(\d{4}-\d{2}-\d{2})/u', $rawTrim, $m)) {
            return $m[1];
        }
        $now = Carbon::now($tz)->startOfDay();
        if (preg_match('/\b(اليوم|today)\b/ui', $normMsg)) {
            return $now->toDateString();
        }
        if (preg_match('/\b(غدا|بكره|بكرة|tomorrow)\b/ui', $normMsg)) {
            return $now->copy()->addDay()->toDateString();
        }
        if (preg_match('/\b(بعد غد|بعد بكره)\b/ui', $normMsg)) {
            return $now->copy()->addDays(2)->toDateString();
        }

        $weekdays = [
            'الاحد' => Carbon::SUNDAY,
            'احد' => Carbon::SUNDAY,
            'الاثنين' => Carbon::MONDAY,
            'اثنين' => Carbon::MONDAY,
            'الثلاثاء' => Carbon::TUESDAY,
            'ثلاثاء' => Carbon::TUESDAY,
            'الاربعاء' => Carbon::WEDNESDAY,
            'اربعاء' => Carbon::WEDNESDAY,
            'الخميس' => Carbon::THURSDAY,
            'خميس' => Carbon::THURSDAY,
            'الجمعه' => Carbon::FRIDAY,
            'جمعه' => Carbon::FRIDAY,
            'السبت' => Carbon::SATURDAY,
            'سبت' => Carbon::SATURDAY,
        ];
        foreach ($weekdays as $word => $dow) {
            if (preg_match('/\b' . preg_quote($word, '/') . '\b/ui', $normMsg)) {
                return $now->dayOfWeek === $dow
                    ? $now->toDateString()
                    : $now->copy()->next($dow)->toDateString();
            }
        }

        return null;
    }

    /**
     * Allow dental patients to inquire via WhatsApp about their active treatment plans and next session date.
     *
     * @return array{reply: string, conversation_state: string, intent: string}|null
     */
    protected function handleDentalSessionInquiryIfActive(
        Company $company,
        Conversation $conversation,
        string $incomingMessage
    ): ?array {
        $normMsg = $this->normalizeArabic($incomingMessage);
        if (!preg_match('/(جلستي|جلساتي|الجايه|القادمه|خطه العلاج|كم جلسه|كم باقي)/ui', $normMsg)) {
            return null;
        }

        $phone = \App\Support\PhoneNormalizer::normalize((string) $conversation->customer_phone)
            ?? preg_replace('/\D+/', '', (string) $conversation->customer_phone);

        $patient = \App\Models\DentalPatient::where('company_id', $company->id)
            ->where(function ($q) use ($phone, $conversation) {
                $q->where('phone', $phone)
                    ->orWhere('phone', $conversation->customer_phone);
            })
            ->with(['treatmentPlans.sessions'])
            ->first();

        if (!$patient) {
            return [
                'reply' => "أهلاً بك في {$company->name} 🦷\nلم نعثر على ملف جلسات مسجّل برقمك حتى الآن. إذا رغبت بحجز موعد كشف جديد، أرسل لنا «أبغى أحجز موعد».",
                'conversation_state' => 'browsing',
                'intent' => 'dental_patient_not_found',
            ];
        }

        $activePlans = $patient->treatmentPlans->where('status', 'active');
        if ($activePlans->isEmpty()) {
            return [
                'reply' => "مرحباً {$patient->name} 🦷\nلا توجد لديك خطط علاج مفتوحة حالياً في {$company->name}. لحجز موعد جديد أرسل «أبغى أحجز موعد».",
                'conversation_state' => 'browsing',
                'intent' => 'dental_no_active_plan',
            ];
        }

        $lines = ["مرحباً {$patient->name} 🦷 إليك ملخص خطة علاجك في {$company->name}:"];
        foreach ($activePlans as $plan) {
            $completed = $plan->sessions->where('status', 'completed')->count();
            $remaining = max(0, $plan->planned_sessions_count - $completed);
            $latestWithNext = $plan->sessions->whereNotNull('next_session_date')->sortByDesc('id')->first();

            $lines[] = "• *{$plan->title}*" . ($plan->tooth_number ? " (سن {$plan->tooth_number})" : '')
                . " — أُنجز {$completed} من {$plan->planned_sessions_count} جلسات (المتبقي: {$remaining}).";

            if ($latestWithNext && $latestWithNext->next_session_date) {
                $lines[] = "  📅 موعد جلستك القادمة: {$latestWithNext->next_session_date->toDateString()}"
                    . ($latestWithNext->next_session_time ? " الساعة {$latestWithNext->next_session_time}" : '')
                    . ($latestWithNext->doctor_name ? " مع {$latestWithNext->doctor_name}" : '');
            }
        }

        return [
            'reply' => implode("\n", $lines),
            'conversation_state' => 'browsing',
            'intent' => 'dental_session_summary',
        ];
    }
}
