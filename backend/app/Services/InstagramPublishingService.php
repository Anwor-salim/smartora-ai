<?php

namespace App\Services;

use App\Models\CatalogItem;
use App\Models\Company;
use App\Models\InstagramPost;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class InstagramPublishingService
{
    public const MAX_DAILY_POSTS = 50;

    public function __construct(
        protected InstagramService $instagramService
    ) {}

    public function countPublishedLast24Hours(Company $company): int
    {
        return InstagramPost::where('company_id', $company->id)
            ->where('status', 'published')
            ->where('published_at', '>=', Carbon::now()->subHours(24))
            ->count();
    }

    public function generateProductCaption(Company $company, CatalogItem $item): string
    {
        $price = rtrim(rtrim(number_format((float) $item->price, 2, '.', ''), '0'), '.');
        $variants = is_array($item->variants) ? $item->variants : [];
        $varLines = [];
        if (!empty($variants['colors'])) {
            $varLines[] = 'الألوان: ' . implode('، ', (array) $variants['colors']);
        }
        if (!empty($variants['sizes'])) {
            $varLines[] = 'المقاسات: ' . implode('، ', (array) $variants['sizes']);
        }
        $varText = !empty($varLines) ? implode(' | ', $varLines) : '';

        $geminiKey = trim((string) ($company->settings['gemini_api_key'] ?? env('GEMINI_API_KEY', '')));
        if ($geminiKey !== '') {
            try {
                $prompt = "اكتب منشور إنستقرام تسويقي قصير وجذاب باللغة العربية للمنتج التالي:\n"
                    . "- المتجر: {$company->name}\n"
                    . "- المنتج: {$item->name}\n"
                    . ($item->category ? "- القسم: {$item->category}\n" : '')
                    . "- السعر: {$price} {$item->currency}\n"
                    . ($varText !== '' ? "- الخيارات: {$varText}\n" : '')
                    . ($item->description ? "- الوصف: {$item->description}\n" : '')
                    . "اختم بدعوة واضحة للتعليق بكلمة (السعر) أو (تفاصيل) ليصلهم التفاصيل على الخاص، مع 3-5 هاشتاقات مناسبة.";

                $resp = Http::timeout(12)->post(
                    "https://generativelanguage.googleapis.com/v1beta/models/gemini-2.0-flash:generateContent?key={$geminiKey}",
                    [
                        'contents' => [['parts' => [['text' => $prompt]]]],
                        'generationConfig' => ['temperature' => 0.7, 'maxOutputTokens' => 450],
                    ]
                );
                if ($resp->successful()) {
                    $aiText = trim((string) data_get($resp->json(), 'candidates.0.content.parts.0.text', ''));
                    if ($aiText !== '') {
                        return mb_substr($aiText, 0, 2200);
                    }
                }
            } catch (\Throwable) {
            }
        }

        $lines = ["✨ **{$item->name}** — الآن في {$company->name}"];
        if ($item->description) {
            $lines[] = trim((string) $item->description);
        }
        $lines[] = "💰 السعر: {$price} {$item->currency}";
        if ($varText !== '') {
            $lines[] = "🎨 {$varText}";
        }
        $lines[] = '';
        $lines[] = '📩 اكتب «تفاصيل» أو «السعر» في التعليقات ليصلك السعر وخيارات الطلب فوراً على الخاص!';
        $catTag = $item->category ? '#' . preg_replace('/\s+/u', '_', trim($item->category)) : '#تسوق';
        $lines[] = "{$catTag} #عروض #متجر";

        return implode("\n", $lines);
    }

    public function publishPost(InstagramPost $post): array
    {
        $company = $post->company;
        if (!$company || !$company->isInstagramConnected()) {
            $post->update([
                'status' => 'failed',
                'error_message' => 'حساب انستقرام غير متصل حالياً',
            ]);
            return ['ok' => false, 'error' => 'حساب انستقرام غير متصل حالياً'];
        }

        if ($this->countPublishedLast24Hours($company) >= self::MAX_DAILY_POSTS) {
            $msg = 'تم بلوغ الحد اليومي المسموح للنشر عبر Meta API (' . self::MAX_DAILY_POSTS . ' منشورات خلال 24 ساعة).';
            $post->update(['status' => 'failed', 'error_message' => $msg]);
            return ['ok' => false, 'error' => $msg];
        }

        $mediaUrls = array_values(array_filter(array_map(
            fn ($u) => $this->preparePublicMediaUrlForInstagram(trim((string) $u)),
            (array) ($post->media_urls ?? [])
        )));
        if (empty($mediaUrls)) {
            $msg = 'يجب إرفاق صورة واحدة على الأقل بصيغة رابط HTTPS صالح للنشر على انستقرام.';
            $post->update(['status' => 'failed', 'error_message' => $msg]);
            return ['ok' => false, 'error' => $msg];
        }
        foreach ($mediaUrls as $chkUrl) {
            $host = strtolower((string) parse_url($chkUrl, PHP_URL_HOST));
            if ($host === '' || in_array($host, ['localhost', '127.0.0.1'], true)) {
                $msg = "رابط الصورة غير قابل للوصول من Meta ({$chkUrl}). تأكد من ضبط APP_URL على الدومين العام https://smartora.orderssoft.com وإعادة رفع الصورة.";
                $post->update(['status' => 'failed', 'error_message' => $msg]);
                return ['ok' => false, 'error' => $msg];
            }
            $chkPath = (string) (parse_url($chkUrl, PHP_URL_PATH) ?? '');
            $chkRel = null;
            if (str_starts_with($chkPath, '/api/public-media/')) {
                $chkRel = ltrim(substr($chkPath, strlen('/api/public-media/')), '/');
            } elseif (str_starts_with($chkPath, '/storage/')) {
                $chkRel = ltrim(substr($chkPath, strlen('/storage/')), '/');
            }
            if ($chkRel !== null && !Storage::disk('public')->exists($chkRel)) {
                $msg = 'ملف الصورة غير موجود على السيرفر — يرجى إعادة رفع الصورة من جهازك داخل نافذة النشر أو الكتالوج ثم المحاولة.';
                $post->update(['status' => 'failed', 'error_message' => $msg]);
                return ['ok' => false, 'error' => $msg];
            }
        }

        $caption = (string) ($post->caption ?? '');
        $postType = $post->post_type ?: 'feed';

        if ($postType === 'carousel' && count($mediaUrls) >= 2) {
            $res = $this->instagramService->publishCarousel($company, $mediaUrls, $caption);
        } elseif ($postType === 'story') {
            $res = $this->instagramService->publishSingleImage($company, $mediaUrls[0], '', true);
        } else {
            $res = $this->instagramService->publishSingleImage($company, $mediaUrls[0], $caption, false);
        }

        if (empty($res['success'])) {
            $err = (string) ($res['error'] ?? 'تعذر النشر على انستقرام');
            $post->update([
                'status' => 'failed',
                'instagram_container_id' => $res['container_id'] ?? $post->instagram_container_id,
                'error_message' => $err,
            ]);
            return ['ok' => false, 'error' => $err];
        }

        $post->update([
            'status' => 'published',
            'instagram_container_id' => $res['container_id'] ?? null,
            'instagram_media_id' => $res['media_id'] ?? null,
            'permalink' => $res['permalink'] ?? null,
            'published_at' => Carbon::now(),
            'error_message' => null,
        ]);

        return [
            'ok' => true,
            'post' => $post->fresh('catalogItem'),
        ];
    }

    public function processDueScheduledPosts(?Company $onlyCompany = null): array
    {
        $query = InstagramPost::with('company')
            ->where('status', 'scheduled')
            ->whereNotNull('scheduled_at')
            ->where('scheduled_at', '<=', Carbon::now())
            ->orderBy('scheduled_at');

        if ($onlyCompany) {
            $query->where('company_id', $onlyCompany->id);
        }

        $due = $query->get();
        $published = 0;
        $failed = 0;

        foreach ($due as $post) {
            $res = $this->publishPost($post);
            if (!empty($res['ok'])) {
                $published++;
            } else {
                $failed++;
            }
        }

        return ['processed' => $due->count(), 'published' => $published, 'failed' => $failed];
    }

    public function importExistingMedia(Company $company, int $limit = 25): array
    {
        $res = $this->instagramService->fetchRecentMedia($company, $limit);
        if (empty($res['success'])) {
            return ['ok' => false, 'error' => $res['error'] ?? 'تعذر جلب منشورات انستقرام', 'imported' => 0];
        }

        $imported = 0;
        $now = Carbon::now();
        foreach ((array) ($res['items'] ?? []) as $item) {
            $mediaId = trim((string) ($item['id'] ?? ''));
            if ($mediaId === '') {
                continue;
            }

            $mediaUrl = trim((string) ($item['media_url'] ?? $item['thumbnail_url'] ?? ''));
            $mediaType = strtoupper((string) ($item['media_type'] ?? 'IMAGE'));
            $postType = $mediaType === 'CAROUSEL_ALBUM' ? 'carousel' : 'feed';
            $likesCount = isset($item['like_count']) ? (int) $item['like_count'] : null;
            $commentsCount = isset($item['comments_count']) ? (int) $item['comments_count'] : null;
            $commentsEnabled = array_key_exists('is_comment_enabled', $item) ? (bool) $item['is_comment_enabled'] : null;

            $existing = InstagramPost::where('company_id', $company->id)
                ->where('instagram_media_id', $mediaId)
                ->first();

            if ($existing) {
                $existing->update([
                    'permalink' => $item['permalink'] ?? $existing->permalink,
                    'caption' => $existing->caption ?: ($item['caption'] ?? null),
                    'likes_count' => $likesCount ?? $existing->likes_count,
                    'comments_count' => $commentsCount ?? $existing->comments_count,
                    'comments_enabled' => $commentsEnabled ?? $existing->comments_enabled,
                    'last_synced_at' => $now,
                ]);
                continue;
            }

            InstagramPost::create([
                'company_id' => $company->id,
                'post_type' => $postType,
                'caption' => $item['caption'] ?? null,
                'media_urls' => $mediaUrl !== '' ? [$mediaUrl] : [],
                'instagram_media_id' => $mediaId,
                'permalink' => $item['permalink'] ?? null,
                'status' => 'published',
                'likes_count' => $likesCount ?? 0,
                'comments_count' => $commentsCount ?? 0,
                'comments_enabled' => $commentsEnabled ?? true,
                'last_synced_at' => $now,
                'published_at' => !empty($item['timestamp']) ? Carbon::parse($item['timestamp']) : $now,
            ]);
            $imported++;
        }

        return ['ok' => true, 'imported' => $imported];
    }

    /**
     * مزامنة شاملة للمنشورات والستوري النشطة وإحصاءاتها (الإعجابات، المشاهدات، الوصول، الحفظ، المشاركات).
     */
    public function syncAllMediaAndMetrics(Company $company, int $limit = 30): array
    {
        $now = Carbon::now();
        $warnings = [];
        $syncedFeed = 0;
        $syncedStories = 0;
        $updated = 0;

        $mediaRes = $this->instagramService->fetchRecentMedia($company, $limit);
        if (empty($mediaRes['success'])) {
            return [
                'ok' => false,
                'error' => $mediaRes['error'] ?? 'تعذر مزامنة منشورات إنستقرام',
                'synced' => 0,
                'stories_synced' => 0,
                'updated' => 0,
            ];
        }

        foreach ((array) ($mediaRes['items'] ?? []) as $item) {
            $mediaId = trim((string) ($item['id'] ?? ''));
            if ($mediaId === '') {
                continue;
            }

            $mediaUrl = trim((string) ($item['media_url'] ?? $item['thumbnail_url'] ?? ''));
            $mediaType = strtoupper((string) ($item['media_type'] ?? 'IMAGE'));
            $postType = $mediaType === 'CAROUSEL_ALBUM' ? 'carousel' : 'feed';

            $likesCount = isset($item['like_count']) ? (int) $item['like_count'] : null;
            $commentsCount = isset($item['comments_count']) ? (int) $item['comments_count'] : null;
            $commentsEnabled = array_key_exists('is_comment_enabled', $item) ? (bool) $item['is_comment_enabled'] : null;

            $existing = InstagramPost::where('company_id', $company->id)
                ->where('instagram_media_id', $mediaId)
                ->first();

            if ($existing) {
                $existing->update([
                    'permalink' => $item['permalink'] ?? $existing->permalink,
                    'caption' => $existing->caption ?: ($item['caption'] ?? null),
                    'media_urls' => !empty($existing->media_urls) ? $existing->media_urls : ($mediaUrl !== '' ? [$mediaUrl] : []),
                    'likes_count' => $likesCount ?? $existing->likes_count,
                    'comments_count' => $commentsCount ?? $existing->comments_count,
                    'comments_enabled' => $commentsEnabled ?? $existing->comments_enabled,
                    'last_synced_at' => $now,
                ]);
                $updated++;
            } else {
                InstagramPost::create([
                    'company_id' => $company->id,
                    'post_type' => $postType,
                    'caption' => $item['caption'] ?? null,
                    'media_urls' => $mediaUrl !== '' ? [$mediaUrl] : [],
                    'instagram_media_id' => $mediaId,
                    'permalink' => $item['permalink'] ?? null,
                    'status' => 'published',
                    'likes_count' => $likesCount ?? 0,
                    'comments_count' => $commentsCount ?? 0,
                    'comments_enabled' => $commentsEnabled ?? true,
                    'last_synced_at' => $now,
                    'published_at' => !empty($item['timestamp']) ? Carbon::parse($item['timestamp']) : $now,
                ]);
                $syncedFeed++;
            }
        }

        $activeStoryIds = [];
        $storiesRes = $this->instagramService->fetchActiveStories($company, $limit);
        if (!empty($storiesRes['success'])) {
            foreach ((array) ($storiesRes['items'] ?? []) as $story) {
                $storyId = trim((string) ($story['id'] ?? ''));
                if ($storyId === '') {
                    continue;
                }
                $activeStoryIds[] = $storyId;
                $storyUrl = trim((string) ($story['media_url'] ?? $story['thumbnail_url'] ?? ''));

                $existingStory = InstagramPost::where('company_id', $company->id)
                    ->where('instagram_media_id', $storyId)
                    ->first();

                if ($existingStory) {
                    $existingStory->update([
                        'post_type' => 'story',
                        'permalink' => $story['permalink'] ?? $existingStory->permalink,
                        'media_urls' => !empty($existingStory->media_urls) ? $existingStory->media_urls : ($storyUrl !== '' ? [$storyUrl] : []),
                        'is_story_expired' => false,
                        'last_synced_at' => $now,
                    ]);
                    $updated++;
                } else {
                    InstagramPost::create([
                        'company_id' => $company->id,
                        'post_type' => 'story',
                        'caption' => $story['caption'] ?? null,
                        'media_urls' => $storyUrl !== '' ? [$storyUrl] : [],
                        'instagram_media_id' => $storyId,
                        'permalink' => $story['permalink'] ?? null,
                        'status' => 'published',
                        'is_story_expired' => false,
                        'last_synced_at' => $now,
                        'published_at' => !empty($story['timestamp']) ? Carbon::parse($story['timestamp']) : $now,
                    ]);
                    $syncedStories++;
                }
            }

            // تعليم الستوري القديمة التي انتهت صلاحيتها (تجاوزت 24 ساعة أو لم تعد نشطة لدى Meta) مع الحفاظ على أرقامها المؤرشفة
            $expireQuery = InstagramPost::where('company_id', $company->id)
                ->where('post_type', 'story')
                ->where('status', 'published')
                ->whereNotNull('instagram_media_id');

            if (!empty($activeStoryIds)) {
                $expireQuery->where(function ($q) use ($activeStoryIds, $now) {
                    $q->whereNotIn('instagram_media_id', $activeStoryIds)
                        ->orWhere('published_at', '<', $now->copy()->subHours(24));
                });
            }

            $expireQuery->update(['is_story_expired' => true]);
        } elseif (!empty($storiesRes['error'])) {
            $warnings[] = 'تعذر جلب الستوري النشطة: ' . $storiesRes['error'];
        }

        // تحديث إحصاءات المشاهدات والوصول والحفظ والمشاركات لأحدث 25 منشوراً وستوري منشوراً
        $postsToInspect = InstagramPost::where('company_id', $company->id)
            ->where('status', 'published')
            ->whereNotNull('instagram_media_id')
            ->orderByDesc('published_at')
            ->limit(25)
            ->get();

        foreach ($postsToInspect as $post) {
            if ($post->post_type === 'story' && $post->is_story_expired) {
                continue;
            }

            $insights = $this->instagramService->fetchMediaInsights(
                $company,
                (string) $post->instagram_media_id,
                (string) $post->post_type
            );

            if (empty($insights['success'])) {
                if (!empty($insights['too_few_viewers'])) {
                    $warnings[] = 'بعض الستوري أقل من 5 مشاهدات حالياً (قيود Meta).';
                }
                continue;
            }

            $m = (array) ($insights['metrics'] ?? []);
            if ($post->post_type === 'story') {
                $post->update([
                    'views_count' => max((int) $post->views_count, (int) ($m['views'] ?? 0)),
                    'reach_count' => max((int) $post->reach_count, (int) ($m['reach'] ?? 0)),
                    'replies_count' => max((int) $post->replies_count, (int) ($m['replies'] ?? 0)),
                    'shares_count' => max((int) $post->shares_count, (int) ($m['shares'] ?? 0)),
                    'exits_count' => max((int) $post->exits_count, (int) ($m['exits'] ?? 0)),
                    'last_synced_at' => $now,
                ]);
            } else {
                $post->update([
                    'views_count' => max((int) $post->views_count, (int) ($m['views'] ?? 0)),
                    'reach_count' => max((int) $post->reach_count, (int) ($m['reach'] ?? 0)),
                    'saved_count' => max((int) $post->saved_count, (int) ($m['saved'] ?? 0)),
                    'shares_count' => max((int) $post->shares_count, (int) ($m['shares'] ?? 0)),
                    'last_synced_at' => $now,
                ]);
            }
            $updated++;
        }

        return [
            'ok' => true,
            'synced' => $syncedFeed,
            'stories_synced' => $syncedStories,
            'updated' => $updated,
            'warnings' => array_values(array_unique($warnings)),
        ];
    }

    /**
     * Resolve a public base URL for media (ignoring Laravel's default http://localhost when a real host is present).
     */
    public static function resolvePublicBaseUrl(?Request $request = null, ?string $originalUrl = null): string
    {
        $configured = rtrim((string) config('app.url'), '/');
        $configuredHost = strtolower((string) parse_url($configured, PHP_URL_HOST));
        if ($configured !== '' && $configuredHost !== '' && !in_array($configuredHost, ['localhost', '127.0.0.1'], true)) {
            return $configured;
        }

        if ($originalUrl) {
            $scheme = strtolower((string) parse_url($originalUrl, PHP_URL_SCHEME));
            $host = strtolower((string) parse_url($originalUrl, PHP_URL_HOST));
            $port = parse_url($originalUrl, PHP_URL_PORT);
            if ($host !== '' && !in_array($host, ['localhost', '127.0.0.1'], true)) {
                return ($scheme ?: 'https') . '://' . $host . ($port ? ":{$port}" : '');
            }
        }

        $req = $request ?: (app()->bound('request') ? request() : null);
        if ($req) {
            $reqHost = strtolower((string) $req->getHost());
            if ($reqHost !== '' && !in_array($reqHost, ['localhost', '127.0.0.1'], true)) {
                return rtrim($req->getSchemeAndHttpHost(), '/');
            }
        }

        return $configured;
    }

    /**
     * Convert raw PNG/WebP/GIF/JPEG image bytes into a baseline JPEG byte string for Meta compatibility.
     */
    public static function rasterBytesToBaselineJpeg(string $raw): ?string
    {
        if ($raw === '' || !function_exists('imagecreatefromstring') || !function_exists('imagejpeg')) {
            return null;
        }

        $src = @imagecreatefromstring($raw);
        if ($src === false) {
            return null;
        }

        $w = imagesx($src);
        $h = imagesy($src);
        $canvas = imagecreatetruecolor($w, $h);
        $white = imagecolorallocate($canvas, 255, 255, 255);
        imagefill($canvas, 0, 0, $white);
        imagecopy($canvas, $src, 0, 0, 0, 0, $w, $h);
        ob_start();
        imagejpeg($canvas, null, 92);
        $jpegBytes = ob_get_clean();
        imagedestroy($canvas);
        imagedestroy($src);

        return (is_string($jpegBytes) && $jpegBytes !== '') ? $jpegBytes : null;
    }

    /**
     * Store an uploaded image/video on the public disk, converting raster images (PNG/WebP/GIF) to baseline JPEG for Meta compatibility.
     */
    public static function storeUploadedMediaFile(UploadedFile $file, string $dir): string
    {
        $ext = strtolower($file->getClientOriginalExtension() ?: 'jpg');
        $disk = Storage::disk('public');
        $isImage = in_array($ext, ['jpeg', 'jpg', 'png', 'webp', 'gif'], true)
            || str_starts_with((string) $file->getMimeType(), 'image/');

        if ($isImage) {
            $raw = @file_get_contents($file->getRealPath());
            $jpegBytes = $raw !== false ? self::rasterBytesToBaselineJpeg($raw) : null;
            if ($jpegBytes !== null) {
                $path = trim($dir, '/') . '/' . Str::uuid() . '.jpg';
                $disk->put($path, $jpegBytes);
                return $path;
            }
        }

        return (string) $file->storeAs(trim($dir, '/'), Str::uuid() . '.' . $ext, 'public');
    }

    /**
     * Rewrite local /storage/... URLs to /api/public-media/... (served by Laravel behind /api/*)
     * and convert PNG/WebP local/external images to baseline JPEG for Meta Graph API compatibility.
     */
    protected function preparePublicMediaUrlForInstagram(string $url): string
    {
        if ($url === '') {
            return '';
        }

        $parsedPath = (string) (parse_url($url, PHP_URL_PATH) ?? '');
        $relPath = null;
        if (str_starts_with($parsedPath, '/storage/')) {
            $relPath = ltrim(substr($parsedPath, strlen('/storage/')), '/');
        } elseif (str_starts_with($parsedPath, '/api/public-media/')) {
            $relPath = ltrim(substr($parsedPath, strlen('/api/public-media/')), '/');
        }

        $disk = Storage::disk('public');
        if ($relPath === null || $relPath === '' || str_contains($relPath, '..')) {
            // Best-effort proxy external non-JPEG image URLs (e.g., WebP/PNG/dynamic CDNs) to a local baseline JPEG
            $baseUrl = self::resolvePublicBaseUrl();
            $baseHost = strtolower((string) parse_url($baseUrl, PHP_URL_HOST));
            if (
                !app()->runningUnitTests()
                && $baseUrl !== ''
                && !in_array($baseHost, ['', 'localhost', '127.0.0.1'], true)
                && !preg_match('/\.(jpe?g|mp4|mov)(\?.*)?$/i', $url)
                && preg_match('/^https?:\/\//i', $url)
            ) {
                try {
                    $extResp = Http::timeout(8)->get($url);
                    if ($extResp->successful()) {
                        $ct = strtolower((string) $extResp->header('Content-Type'));
                        if (str_starts_with($ct, 'image/') && ($jpegBytes = self::rasterBytesToBaselineJpeg($extResp->body())) !== null) {
                            $cachedRel = 'instagram-media/cache/' . md5($url) . '.jpg';
                            $disk->put($cachedRel, $jpegBytes);
                            return "{$baseUrl}/api/public-media/{$cachedRel}";
                        }
                    }
                } catch (\Throwable) {
                }
            }
            return $url;
        }

        if (!$disk->exists($relPath)) {
            return $url;
        }

        $ext = strtolower(pathinfo($relPath, PATHINFO_EXTENSION));
        if (in_array($ext, ['png', 'webp', 'gif'], true)) {
            $jpegBytes = self::rasterBytesToBaselineJpeg((string) $disk->get($relPath));
            if ($jpegBytes !== null) {
                $jpgRel = (string) preg_replace('/\.(png|webp|gif)$/i', '.jpg', $relPath);
                $disk->put($jpgRel, $jpegBytes);
                $relPath = $jpgRel;
            }
        }

        $baseUrl = self::resolvePublicBaseUrl(null, $url);
        return $baseUrl !== '' ? "{$baseUrl}/api/public-media/{$relPath}" : $url;
    }
}
