<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Jobs\PublishBufferPostJob;
use App\Models\CatalogItem;
use App\Models\Company;
use App\Models\SocialPost;
use App\Services\BufferPublishingService;
use App\Support\FeatureCatalog;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class CompanyBufferController extends Controller
{
    protected function resolveCompany(Request $request): ?Company
    {
        $user = $request->user();
        if (!$user) {
            return null;
        }

        if ($user->isCompanyAdmin()) {
            return $user->company_id ? Company::find($user->company_id) : null;
        }

        return ($user->company_id ? Company::find($user->company_id) : null) ?? Company::first();
    }

    protected function ensureBufferAccess(Company $company): ?JsonResponse
    {
        $industry = strtolower((string) ($company->industry_type ?: ''));
        if ($company->hasModule('social_publishing') || in_array($industry, ['store', 'restaurant'], true)) {
            return null;
        }

        $meta = FeatureCatalog::modules()['social_publishing'] ?? ['label' => 'النشر عبر Buffer'];

        return response()->json([
            'message' => "ميزة «{$meta['label']}» غير مفعّلة لمنشأتك حالياً. يمكنك طلب تفعيلها من قسم الإضافات.",
            'feature_locked' => true,
            'feature_type' => 'module',
            'feature_key' => 'social_publishing',
        ], 403);
    }

    protected function formatPost(SocialPost $p): array
    {
        return [
            'id' => $p->id,
            'catalog_item_id' => $p->catalog_item_id,
            'catalog_item_name' => $p->catalogItem?->name,
            'channel_id' => $p->channel_id,
            'channel_name' => $p->channel_name,
            'channel_service' => $p->channel_service,
            'post_type' => $p->post_type ?: 'post',
            'text' => $p->text,
            'media_urls' => $p->media_urls ?? [],
            'metadata' => $p->metadata ?? [],
            'scheduling_mode' => $p->scheduling_mode,
            'scheduled_at' => $p->scheduled_at?->format('Y-m-d H:i'),
            'buffer_due_at' => $p->buffer_due_at,
            'buffer_post_id' => $p->buffer_post_id,
            'status' => $p->status,
            'error_message' => $p->error_message,
            'created_by_name' => $p->creator?->name,
            'published_at' => $p->published_at?->format('Y-m-d H:i'),
            'created_at_formatted' => $p->created_at?->format('Y-m-d H:i'),
            'created_at_human' => $p->created_at?->diffForHumans(),
        ];
    }

    /**
     * Overview: Buffer connection config, connected channels, posts history, and catalog products.
     */
    public function index(Request $request, BufferPublishingService $buffer): JsonResponse
    {
        $company = $this->resolveCompany($request);
        if (!$company) {
            return response()->json(['message' => 'لا توجد منشأة مرتبطة بهذا الحساب'], 404);
        }
        if ($resp = $this->ensureBufferAccess($company)) {
            return $resp;
        }

        $allPosts = SocialPost::with(['catalogItem:id,name,price,currency,image_url', 'creator:id,name'])
            ->where('company_id', $company->id)
            ->latest('id')
            ->take(120)
            ->get();

        $counts = [
            'all' => $allPosts->count(),
            'published' => $allPosts->where('status', SocialPost::STATUS_PUBLISHED)->count(),
            'queued' => $allPosts->where('status', SocialPost::STATUS_QUEUED)->count(),
            'scheduled' => $allPosts->where('status', SocialPost::STATUS_SCHEDULED)->count(),
            'draft' => $allPosts->where('status', SocialPost::STATUS_DRAFT)->count(),
            'pending' => $allPosts->where('status', SocialPost::STATUS_PENDING)->count(),
            'failed' => $allPosts->where('status', SocialPost::STATUS_FAILED)->count(),
        ];

        $statusFilter = trim((string) $request->query('status', 'all'));
        $filtered = $allPosts->filter(function (SocialPost $p) use ($statusFilter) {
            if ($statusFilter === '' || $statusFilter === 'all') {
                return true;
            }

            return $p->status === $statusFilter;
        })->values();

        $catalogItems = CatalogItem::where('company_id', $company->id)
            ->where('is_available', true)
            ->latest('id')
            ->take(100)
            ->get(['id', 'name', 'category', 'price', 'currency', 'description', 'image_url', 'gallery_urls'])
            ->map(fn (CatalogItem $item) => [
                'id' => $item->id,
                'name' => $item->name,
                'category' => $item->category,
                'price' => $item->price,
                'currency' => $item->currency ?: ($company->settings['catalog_currency'] ?? 'ر.س'),
                'description' => $item->description,
                'image_url' => $item->image_url,
                'gallery_urls' => is_array($item->gallery_urls) ? $item->gallery_urls : [],
            ])
            ->all();

        return response()->json([
            'buffer' => $buffer->getSafeConfig($company),
            'counts' => $counts,
            'posts' => $filtered->map(fn (SocialPost $p) => $this->formatPost($p))->all(),
            'catalog_items' => $catalogItems,
        ]);
    }

    /**
     * Save Buffer API Key, verify it against Buffer GraphQL API, and sync organizations/channels.
     */
    public function connect(Request $request, BufferPublishingService $buffer): JsonResponse
    {
        $company = $this->resolveCompany($request);
        if (!$company) {
            return response()->json(['message' => 'لا توجد منشأة مرتبطة بهذا الحساب'], 404);
        }
        if ($resp = $this->ensureBufferAccess($company)) {
            return $resp;
        }

        $validated = $request->validate([
            'api_key' => 'required|string|min:10|max:500',
            'auto_include_store_url' => 'nullable|boolean',
        ]);

        $res = $buffer->connectAndSync(
            $company,
            trim($validated['api_key']),
            (bool) ($validated['auto_include_store_url'] ?? true)
        );

        return response()->json($res, $res['ok'] ? 200 : 422);
    }

    /**
     * Re-sync Buffer channels using existing stored API key.
     */
    public function sync(Request $request, BufferPublishingService $buffer): JsonResponse
    {
        $company = $this->resolveCompany($request);
        if (!$company) {
            return response()->json(['message' => 'لا توجد منشأة مرتبطة بهذا الحساب'], 404);
        }
        if ($resp = $this->ensureBufferAccess($company)) {
            return $resp;
        }

        $res = $buffer->syncExisting($company);

        return response()->json($res, $res['ok'] ? 200 : 422);
    }

    /**
     * Update non-secret Buffer publishing preferences.
     */
    public function updateSettings(Request $request, BufferPublishingService $buffer): JsonResponse
    {
        $company = $this->resolveCompany($request);
        if (!$company) {
            return response()->json(['message' => 'لا توجد منشأة مرتبطة بهذا الحساب'], 404);
        }
        if ($resp = $this->ensureBufferAccess($company)) {
            return $resp;
        }

        $validated = $request->validate([
            'auto_include_store_url' => 'required|boolean',
        ]);

        $settings = is_array($company->settings) ? $company->settings : [];
        $buf = is_array($settings['buffer'] ?? null) ? $settings['buffer'] : [];
        $buf['auto_include_store_url'] = (bool) $validated['auto_include_store_url'];
        $settings['buffer'] = $buf;
        $company->update(['settings' => $settings]);

        return response()->json([
            'message' => 'تم حفظ إعدادات النشر بنجاح',
            'buffer' => $buffer->getSafeConfig($company->fresh()),
        ]);
    }

    /**
     * Disconnect Buffer account from this store.
     */
    public function disconnect(Request $request, BufferPublishingService $buffer): JsonResponse
    {
        $company = $this->resolveCompany($request);
        if (!$company) {
            return response()->json(['message' => 'لا توجد منشأة مرتبطة بهذا الحساب'], 404);
        }
        if ($resp = $this->ensureBufferAccess($company)) {
            return $resp;
        }

        $buffer->disconnect($company);

        return response()->json([
            'message' => 'تم فصل ربط حساب Buffer بنجاح',
            'buffer' => $buffer->getSafeConfig($company->fresh()),
        ]);
    }

    /**
     * Generate AI marketing caption for a store product or custom topic.
     */
    public function generateCaption(Request $request, BufferPublishingService $buffer): JsonResponse
    {
        $company = $this->resolveCompany($request);
        if (!$company) {
            return response()->json(['message' => 'لا توجد منشأة مرتبطة بهذا الحساب'], 404);
        }
        if ($resp = $this->ensureBufferAccess($company)) {
            return $resp;
        }

        $validated = $request->validate([
            'catalog_item_id' => 'nullable|integer',
            'platform' => 'nullable|string|max:40',
            'tone' => 'nullable|in:engaging,luxury,promo,short',
            'topic' => 'nullable|string|max:600',
            'include_store_url' => 'nullable|boolean',
        ]);

        $item = null;
        if (!empty($validated['catalog_item_id'])) {
            $item = CatalogItem::where('company_id', $company->id)
                ->find((int) $validated['catalog_item_id']);
        }

        $caption = $buffer->generateSmartCaption($company, $item, [
            'platform' => $validated['platform'] ?? 'general',
            'tone' => $validated['tone'] ?? 'engaging',
            'topic' => $validated['topic'] ?? '',
            'include_store_url' => $validated['include_store_url'] ?? true,
        ]);

        return response()->json([
            'caption' => $caption,
        ]);
    }

    /**
     * Upload an image for a Buffer post and return its public URL via /api/public-media/*.
     */
    public function uploadMedia(Request $request): JsonResponse
    {
        $company = $this->resolveCompany($request);
        if (!$company) {
            return response()->json(['message' => 'لا توجد منشأة مرتبطة بهذا الحساب'], 404);
        }
        if ($resp = $this->ensureBufferAccess($company)) {
            return $resp;
        }

        $request->validate([
            'file' => 'required|file|mimes:jpg,jpeg,png,webp,mp4,mov,webm|max:61440',
        ]);

        $file = $request->file('file');
        $ext = strtolower($file->getClientOriginalExtension() ?: 'jpg');
        $isVideo = in_array($ext, ['mp4', 'mov', 'webm'], true);
        $relPath = "social_posts/company_{$company->id}/" . date('Ymd_His') . '_' . Str::random(8) . ".{$ext}";
        Storage::disk('public')->putFileAs(dirname($relPath), $file, basename($relPath));

        $base = rtrim((string) config('app.url', $request->getSchemeAndHttpHost()), '/');
        $url = "{$base}/api/public-media/{$relPath}";

        return response()->json([
            'url' => $url,
            'media_type' => $isVideo ? 'video' : 'image',
            'message' => $isVideo ? 'تم رفع الفيديو بنجاح' : 'تم رفع الصورة بنجاح',
        ], 201);
    }

    /**
     * Create & publish/schedule post across one or multiple connected Buffer channels.
     */
    public function createPost(Request $request, BufferPublishingService $buffer): JsonResponse
    {
        $company = $this->resolveCompany($request);
        if (!$company) {
            return response()->json(['message' => 'لا توجد منشأة مرتبطة بهذا الحساب'], 404);
        }
        if ($resp = $this->ensureBufferAccess($company)) {
            return $resp;
        }

        if (!$buffer->getApiKey($company)) {
            return response()->json([
                'message' => 'يرجى ربط حساب Buffer أولاً من تبويب إعدادات الربط.',
            ], 422);
        }

        $validated = $request->validate([
            'channel_ids' => 'required|array|min:1|max:20',
            'channel_ids.*' => 'required|string|max:160',
            'post_type' => 'nullable|in:post,carousel,story,reel',
            'text' => 'required|string|min:1|max:5000',
            'media_urls' => 'nullable|array|max:10',
            'media_urls.*' => 'nullable|string|max:1000',
            'catalog_item_id' => 'nullable|integer',
            'scheduling_mode' => 'required|in:shareNow,addToQueue,customScheduled,saveToDraft',
            'scheduled_at' => 'nullable|date',
            'tiktok_title' => 'nullable|string|max:150',
            'tiktok_scheduling_type' => 'nullable|in:automatic,notification',
            'tiktok_photo_to_video' => 'nullable|boolean',
            'tiktok_is_ai_generated' => 'nullable|boolean',
            'tiktok_is_brand_organic' => 'nullable|boolean',
            'tiktok_is_branded_content' => 'nullable|boolean',
        ]);

        $postType = (string) ($validated['post_type'] ?? 'post');
        $tiktokTitle = trim((string) ($validated['tiktok_title'] ?? ''));
        $tiktokSchedulingType = (string) ($validated['tiktok_scheduling_type'] ?? 'automatic');
        $tiktokPhotoToVideo = array_key_exists('tiktok_photo_to_video', $validated) && $validated['tiktok_photo_to_video'] !== null
            ? (bool) $validated['tiktok_photo_to_video']
            : true;
        $tiktokIsAiGenerated = (bool) ($validated['tiktok_is_ai_generated'] ?? false);
        $tiktokIsBrandOrganic = (bool) ($validated['tiktok_is_brand_organic'] ?? false);
        $tiktokIsBrandedContent = (bool) ($validated['tiktok_is_branded_content'] ?? false);

        if ($validated['scheduling_mode'] === 'customScheduled' && empty($validated['scheduled_at'])) {
            return response()->json([
                'message' => 'يرجى تحديد تاريخ ووقت النشر عند اختيار الجدولة المخصصة.',
            ], 422);
        }

        $catalogItemId = null;
        if (!empty($validated['catalog_item_id'])) {
            $item = CatalogItem::where('company_id', $company->id)->find((int) $validated['catalog_item_id']);
            $catalogItemId = $item?->id;
        }

        $mediaUrls = array_values(array_filter(
            array_map(fn ($u) => trim((string) $u), $validated['media_urls'] ?? []),
            fn ($u) => $u !== ''
        ));

        $cachedChannels = collect($company->settings['buffer']['channels'] ?? [])->keyBy('id');
        $channelIds = array_values(array_unique($validated['channel_ids']));

        $hasInstagram = collect($channelIds)->contains(function ($cid) use ($cachedChannels) {
            $meta = $cachedChannels->get($cid);

            return strtolower((string) ($meta['service'] ?? '')) === 'instagram';
        });

        $hasTikTok = collect($channelIds)->contains(function ($cid) use ($cachedChannels) {
            $meta = $cachedChannels->get($cid);

            return strtolower((string) ($meta['service'] ?? '')) === 'tiktok';
        });

        if ($hasInstagram) {
            if ($postType === 'carousel' && count($mediaUrls) < 2) {
                return response()->json([
                    'message' => 'نشر «ألبوم صور» على إنستقرام يتطلب إرفاق صورتين على الأقل.',
                ], 422);
            }
            if (in_array($postType, ['story', 'reel'], true) && empty($mediaUrls)) {
                return response()->json([
                    'message' => 'النشر كـ «ستوري» أو «ريلز» على إنستقرام يتطلب إرفاق صورة أو فيديو.',
                ], 422);
            }
        }

        if ($hasTikTok && empty($mediaUrls)) {
            return response()->json([
                'message' => 'النشر على تيك توك يتطلب إرفاق فيديو (MP4/MOV) أو صورة واحدة على الأقل.',
            ], 422);
        }

        $scheduledAt = !empty($validated['scheduled_at']) ? Carbon::parse($validated['scheduled_at']) : null;

        $createdPosts = [];

        foreach ($channelIds as $channelId) {
            $meta = $cachedChannels->get($channelId);
            $service = strtolower((string) ($meta['service'] ?? 'social'));

            $postMetadata = null;
            if ($service === 'tiktok') {
                $ttMeta = array_filter([
                    'title' => $tiktokTitle !== '' ? $tiktokTitle : null,
                    'isAiGenerated' => $tiktokIsAiGenerated ? true : null,
                    'isBrandOrganic' => $tiktokIsBrandOrganic ? true : null,
                    'isBrandedContent' => $tiktokIsBrandedContent ? true : null,
                ], fn ($v) => $v !== null);

                $postMetadata = [
                    'scheduling_type' => $tiktokSchedulingType,
                    'tiktok_photo_to_video' => $tiktokPhotoToVideo,
                ];
                if (!empty($ttMeta)) {
                    $postMetadata['tiktok'] = $ttMeta;
                }
            }

            $post = SocialPost::create([
                'company_id' => $company->id,
                'catalog_item_id' => $catalogItemId,
                'created_by' => $request->user()?->id,
                'provider' => 'buffer',
                'channel_id' => $channelId,
                'channel_name' => $meta['name'] ?? $channelId,
                'channel_service' => $service,
                'post_type' => $postType,
                'text' => trim($validated['text']),
                'media_urls' => $mediaUrls,
                'metadata' => $postMetadata,
                'scheduling_mode' => $validated['scheduling_mode'],
                'scheduled_at' => $scheduledAt,
                'status' => SocialPost::STATUS_PENDING,
            ]);

            if (config('queue.default', 'sync') === 'sync') {
                $post = $buffer->publishPost($company, $post);
            } else {
                PublishBufferPostJob::dispatch($post->id);
            }

            $createdPosts[] = $this->formatPost($post->fresh(['catalogItem:id,name', 'creator:id,name']));
        }

        $failedCount = collect($createdPosts)->where('status', SocialPost::STATUS_FAILED)->count();
        $totalCount = count($createdPosts);

        if ($failedCount === $totalCount) {
            $firstErr = $createdPosts[0]['error_message'] ?? 'تعذر إرسال المنشور إلى Buffer';

            return response()->json([
                'message' => $firstErr,
                'posts' => $createdPosts,
            ], 422);
        }

        $msg = config('queue.default', 'sync') === 'sync'
            ? "تم إرسال المنشور إلى Buffer ({$totalCount} قناة) بنجاح"
            : "تم جدولة إرسال المنشور إلى Buffer ({$totalCount} قناة) وجاري التنفيذ في الخلفية";

        return response()->json([
            'message' => $msg,
            'posts' => $createdPosts,
        ], 201);
    }

    /**
     * Retry a failed Buffer post.
     */
    public function retryPost(Request $request, int $id, BufferPublishingService $buffer): JsonResponse
    {
        $company = $this->resolveCompany($request);
        if (!$company) {
            return response()->json(['message' => 'لا توجد منشأة مرتبطة بهذا الحساب'], 404);
        }
        if ($resp = $this->ensureBufferAccess($company)) {
            return $resp;
        }

        $post = SocialPost::where('company_id', $company->id)->findOrFail($id);
        $post->update([
            'status' => SocialPost::STATUS_PENDING,
            'error_message' => null,
        ]);

        if (config('queue.default', 'sync') === 'sync') {
            $post = $buffer->publishPost($company, $post);
        } else {
            PublishBufferPostJob::dispatch($post->id);
        }

        return response()->json([
            'message' => $post->status === SocialPost::STATUS_FAILED
                ? ($post->error_message ?: 'فشلت إعادة الإرسال')
                : 'تمت إعادة إرسال المنشور إلى Buffer بنجاح',
            'post' => $this->formatPost($post->fresh(['catalogItem:id,name', 'creator:id,name'])),
        ], $post->status === SocialPost::STATUS_FAILED ? 422 : 200);
    }

    /**
     * Delete a post record from history.
     */
    public function deletePost(Request $request, int $id): JsonResponse
    {
        $company = $this->resolveCompany($request);
        if (!$company) {
            return response()->json(['message' => 'لا توجد منشأة مرتبطة بهذا الحساب'], 404);
        }
        if ($resp = $this->ensureBufferAccess($company)) {
            return $resp;
        }

        $post = SocialPost::where('company_id', $company->id)->findOrFail($id);
        $post->delete();

        return response()->json(['message' => 'تم حذف السجل بنجاح']);
    }

    /**
     * Fetch unified comments inbox across all connected Buffer channels.
     */
    public function comments(Request $request, BufferPublishingService $buffer): JsonResponse
    {
        $company = $this->resolveCompany($request);
        if (!$company) {
            return response()->json(['message' => 'لا توجد منشأة مرتبطة بهذا الحساب'], 404);
        }
        if ($resp = $this->ensureBufferAccess($company)) {
            return $resp;
        }

        $res = $buffer->fetchCommentsInbox($company, [
            'status' => $request->query('status', 'all'),
            'channel_id' => $request->query('channel_id', ''),
        ]);

        return response()->json($res, $res['ok'] ? 200 : 422);
    }

    /**
     * Suggest an AI-crafted Arabic public reply for a social comment using store catalog & storefront link.
     */
    public function suggestCommentReply(Request $request, BufferPublishingService $buffer): JsonResponse
    {
        $company = $this->resolveCompany($request);
        if (!$company) {
            return response()->json(['message' => 'لا توجد منشأة مرتبطة بهذا الحساب'], 404);
        }
        if ($resp = $this->ensureBufferAccess($company)) {
            return $resp;
        }

        $validated = $request->validate([
            'comment_text' => 'required|string|min:1|max:2000',
            'author_name' => 'nullable|string|max:120',
            'platform' => 'nullable|string|max:40',
            'post_text' => 'nullable|string|max:1000',
            'catalog_item_id' => 'nullable|integer',
            'include_store_url' => 'nullable|boolean',
        ]);

        $item = null;
        if (!empty($validated['catalog_item_id'])) {
            $item = CatalogItem::where('company_id', $company->id)->find((int) $validated['catalog_item_id']);
        }

        $reply = $buffer->generateCommentAiReply($company, $validated['comment_text'], $item, [
            'author_name' => $validated['author_name'] ?? '',
            'platform' => $validated['platform'] ?? 'instagram',
            'post_text' => $validated['post_text'] ?? '',
            'include_store_url' => $validated['include_store_url'] ?? true,
        ]);

        return response()->json(['reply' => $reply]);
    }

    /**
     * Send a public reply to a comment through Buffer GraphQL API.
     */
    public function replyComment(Request $request, BufferPublishingService $buffer): JsonResponse
    {
        $company = $this->resolveCompany($request);
        if (!$company) {
            return response()->json(['message' => 'لا توجد منشأة مرتبطة بهذا الحساب'], 404);
        }
        if ($resp = $this->ensureBufferAccess($company)) {
            return $resp;
        }

        $validated = $request->validate([
            'engagement_id' => 'required|string|max:180',
            'text' => 'required|string|min:1|max:2000',
        ]);

        $res = $buffer->replyToComment($company, trim($validated['engagement_id']), trim($validated['text']));

        return response()->json($res, $res['ok'] ? 200 : 422);
    }

    /**
     * Dismiss or reopen a comment in Buffer inbox.
     */
    public function dismissComment(Request $request, BufferPublishingService $buffer): JsonResponse
    {
        $company = $this->resolveCompany($request);
        if (!$company) {
            return response()->json(['message' => 'لا توجد منشأة مرتبطة بهذا الحساب'], 404);
        }
        if ($resp = $this->ensureBufferAccess($company)) {
            return $resp;
        }

        $validated = $request->validate([
            'engagement_id' => 'required|string|max:180',
            'undismiss' => 'nullable|boolean',
        ]);

        $res = $buffer->dismissComment($company, trim($validated['engagement_id']), (bool) ($validated['undismiss'] ?? false));

        return response()->json($res, $res['ok'] ? 200 : 422);
    }
}
