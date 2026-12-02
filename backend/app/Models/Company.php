<?php

namespace App\Models;

use App\Support\FeatureCatalog;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Company extends Model
{
    use HasFactory;

    protected $fillable = [
        'name',
        'slug',
        'industry_type',
        'enabled_channels',
        'enabled_modules',
        'about_us',
        'services_offered',
        'phone',
        'whatsapp_number',
        'whatsapp_provider',
        'meta_phone_number_id',
        'meta_waba_id',
        'meta_access_token',
        'meta_verify_token',
        'meta_app_id',
        'meta_app_secret',
        'instagram_account_id',
        'instagram_username',
        'instagram_access_token',
        'instagram_verify_token',
        'instagram_app_secret',
        'instagram_status',
        'instagram_connected_at',
        'instagram_comment_reply_enabled',
        'instagram_comment_keywords',
        'instagram_comment_public_reply',
        'messenger_page_id',
        'messenger_page_name',
        'messenger_access_token',
        'messenger_verify_token',
        'messenger_app_secret',
        'messenger_status',
        'messenger_connected_at',
        'messenger_comment_reply_enabled',
        'messenger_comment_keywords',
        'messenger_comment_public_reply',
        'support_phone',
        'email',
        'address',
        'google_maps_url',
        'working_hours',
        'custom_system_prompt',
        'status',
        'whatsapp_session_status',
        'whatsapp_qr_code',
        'whatsapp_connected_at',
        'subscription_plan',
        'subscription_starts_at',
        'subscription_expires_at',
        'settings',
    ];

    protected $casts = [
        'enabled_channels' => 'array',
        'enabled_modules' => 'array',
        'subscription_starts_at' => 'datetime',
        'subscription_expires_at' => 'datetime',
        'whatsapp_connected_at' => 'datetime',
        'instagram_connected_at' => 'datetime',
        'instagram_comment_reply_enabled' => 'boolean',
        'messenger_connected_at' => 'datetime',
        'messenger_comment_reply_enabled' => 'boolean',
        'settings' => 'array',
    ];

    /**
     * Backward-compatible effective channels list.
     * Null means legacy company -> all 3 channels enabled.
     */
    public function getEffectiveChannels(): array
    {
        if (is_array($this->enabled_channels)) {
            return array_values(array_intersect($this->enabled_channels, FeatureCatalog::validChannelKeys()));
        }

        return FeatureCatalog::validChannelKeys();
    }

    /**
     * Backward-compatible effective modules list.
     * Null means legacy company -> appointments enabled by default.
     */
    public function getEffectiveModules(): array
    {
        if (is_array($this->enabled_modules)) {
            return array_values(array_intersect($this->enabled_modules, FeatureCatalog::validModuleKeys()));
        }

        return ['appointments'];
    }

    public function hasChannel(string $channel): bool
    {
        return in_array($channel, $this->getEffectiveChannels(), true);
    }

    public function hasModule(string $module): bool
    {
        return in_array($module, $this->getEffectiveModules(), true);
    }

    public function enableFeature(string $type, string $key): void
    {
        if ($type === 'channel') {
            $channels = $this->getEffectiveChannels();
            if (!in_array($key, $channels, true) && in_array($key, FeatureCatalog::validChannelKeys(), true)) {
                $channels[] = $key;
            }
            $this->update(['enabled_channels' => array_values($channels)]);
        } elseif ($type === 'module') {
            $modules = $this->getEffectiveModules();
            if (!in_array($key, $modules, true) && in_array($key, FeatureCatalog::validModuleKeys(), true)) {
                $modules[] = $key;
            }
            $this->update(['enabled_modules' => array_values($modules)]);
        }
    }

    public function isWhatsAppConnected(): bool
    {
        if ($this->whatsapp_provider === 'meta_cloud') {
            return $this->isMetaConnected();
        }

        return $this->whatsapp_session_status === 'connected';
    }

    public function isMetaConnected(): bool
    {
        return !empty($this->meta_phone_number_id) && !empty($this->meta_access_token);
    }

    public function getEffectiveVerifyToken(): string
    {
        return $this->meta_verify_token ?: ('smartora_meta_' . ($this->slug ?: $this->id));
    }

    public function isInstagramConnected(): bool
    {
        return $this->instagram_status === 'connected'
            && !empty($this->instagram_account_id)
            && !empty($this->instagram_access_token);
    }

    public function getEffectiveInstagramVerifyToken(): string
    {
        return $this->instagram_verify_token ?: ('smartora_ig_' . ($this->slug ?: $this->id));
    }

    public function isMessengerConnected(): bool
    {
        return $this->messenger_status === 'connected'
            && !empty($this->messenger_page_id)
            && !empty($this->messenger_access_token);
    }

    public function getEffectiveMessengerVerifyToken(): string
    {
        return $this->messenger_verify_token ?: ('smartora_fb_' . ($this->slug ?: $this->id));
    }

    public function getWahaSessionName(): string
    {
        if (!empty($this->settings['waha_session'])) {
            return trim((string) $this->settings['waha_session']);
        }

        if ($this->id === 4) {
            return 'default';
        }

        return 'company_' . $this->id;
    }

    public function getOnboardingProgress(): array
    {
        $hasProfile = !empty($this->about_us) || !empty($this->working_hours) || !empty($this->address);
        $hasProducts = $this->documents()->where('status', 'ready')->exists();
        $hasWhatsApp = !empty($this->whatsapp_number) && $this->isWhatsAppConnected();
        $hasTested = $this->conversations()->exists();

        $steps = [
            'profile' => [
                'title' => 'تعريف المنشأة والخدمات والموقع',
                'completed' => $hasProfile,
                'url' => '/company/company-settings',
            ],
            'products' => [
                'title' => 'رفع ملف المنتجات والأسعار',
                'completed' => $hasProducts,
                'url' => '/company/knowledge-documents',
            ],
            'whatsapp' => [
                'title' => 'ربط الواتساب ومسح الباركود',
                'completed' => $hasWhatsApp,
                'url' => '/company/whats-app-connection',
            ],
            'simulator' => [
                'title' => 'اختبار وتجربة المحاكي الذكي',
                'completed' => $hasTested,
                'url' => '/company/whats-app-simulator',
            ],
        ];

        $completedCount = collect($steps)->where('completed', true)->count();
        $percentage = (int) round(($completedCount / count($steps)) * 100);

        return [
            'steps' => $steps,
            'percentage' => $percentage,
            'is_fully_onboarded' => $completedCount === count($steps),
        ];
    }

    public function isSubscriptionActive(): bool
    {
        if ($this->status !== 'active') {
            return false;
        }

        if ($this->subscription_expires_at && $this->subscription_expires_at->isPast()) {
            return false;
        }

        return true;
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    public function documents(): HasMany
    {
        return $this->hasMany(KnowledgeDocument::class);
    }

    public function conversations(): HasMany
    {
        return $this->hasMany(Conversation::class);
    }

    public function notifications(): HasMany
    {
        return $this->hasMany(SystemNotification::class);
    }

    public function appointments(): HasMany
    {
        return $this->hasMany(Appointment::class);
    }

    public function featureRequests(): HasMany
    {
        return $this->hasMany(FeatureRequest::class);
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    public function complaints(): HasMany
    {
        return $this->hasMany(Complaint::class);
    }

    public function leads(): HasMany
    {
        return $this->hasMany(Lead::class);
    }

    public function catalogItems(): HasMany
    {
        return $this->hasMany(CatalogItem::class);
    }

    public function feedbacks(): HasMany
    {
        return $this->hasMany(CustomerFeedback::class);
    }

    /**
     * Record a knowledge-cutoff timestamp/message ID and clear stale conversation topic summaries
     * so deleted or replaced documents never leak into future replies.
     */
    public function markKnowledgeUpdated(): void
    {
        $maxMessageId = (int) Message::whereHas('conversation', fn ($q) => $q->where('company_id', $this->id))
            ->max('id');

        $freshSettings = static::whereKey($this->id)->value('settings');
        if (is_string($freshSettings)) {
            $freshSettings = json_decode($freshSettings, true);
        }
        $settings = is_array($freshSettings)
            ? $freshSettings
            : (is_array($this->settings) ? $this->settings : []);

        $settings['knowledge_updated_at'] = now()->toIso8601String();
        $settings['knowledge_cutoff_message_id'] = $maxMessageId;

        $this->forceFill(['settings' => $settings])->saveQuietly();

        $staleKeys = [
            'last_topic',
            'last_matched_title',
            'last_matched_row',
            'mentioned_budget',
            'topics',
            'recent_topics',
            'last_intent',
            'booking_draft',
            'order_draft',
            'complaint_draft',
            'lead_draft',
        ];

        $this->conversations()
            ->where(fn ($q) => $q->whereNotNull('summary')->orWhereNotNull('context_data'))
            ->get()
            ->each(function (Conversation $conv) use ($staleKeys): void {
                $ctx = is_array($conv->context_data) ? $conv->context_data : [];
                foreach ($staleKeys as $key) {
                    unset($ctx[$key]);
                }

                $update = [
                    'summary' => null,
                    'context_data' => !empty($ctx) ? $ctx : null,
                ];
                if (in_array($conv->conversation_state, ['booking', 'ordering', 'complaint', 'lead_capture'], true)) {
                    $update['conversation_state'] = 'browsing';
                }

                $conv->update($update);
            });
    }
}
