<template>
  <div class="space-y-6">
    <!-- Header -->
    <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
      <div>
        <div class="flex flex-wrap items-center gap-2.5">
          <h1 class="text-2xl font-black text-[#181A1F] sm:text-[28px]">النشر والتسويق عبر Buffer</h1>
          <span
            class="inline-flex items-center gap-1.5 rounded-full px-3 py-1 text-xs font-black"
            :class="buffer.connected ? 'bg-emerald-100 text-emerald-700' : 'bg-amber-100 text-amber-800'"
          >
            <span class="h-2 w-2 rounded-full" :class="buffer.connected ? 'bg-emerald-500' : 'bg-amber-500'"></span>
            <span>{{ buffer.connected ? `مربوط (${buffer.channels?.length || 0} قناة)` : 'غير مربوط بعد' }}</span>
          </span>
        </div>
        <p class="mt-1 text-xs font-medium text-slate-500 sm:text-sm">
          انشر وجدول منتجات متجرك على إنستقرام وفيسبوك وتيك توك وX ولينكدإن من مكان واحد باستخدام الذكاء الاصطناعي.
        </p>
      </div>

      <div class="flex flex-wrap items-center gap-2">
        <button
          v-if="buffer.connected"
          type="button"
          :disabled="syncing"
          class="inline-flex items-center gap-2 rounded-xl border border-gray-200 bg-white px-3.5 py-2.5 text-xs font-bold text-slate-700 transition hover:bg-slate-50 disabled:opacity-60"
          @click="syncChannels"
        >
          <RefreshCw class="h-4 w-4" :class="syncing ? 'animate-spin' : ''" />
          <span>مزامنة القنوات</span>
        </button>

        <button
          type="button"
          class="inline-flex items-center gap-2 rounded-xl bg-[#10B981] px-4 py-2.5 text-xs font-black text-white shadow-xs transition hover:bg-[#059669]"
          @click="activeTab = buffer.connected ? 'compose' : 'connect'"
        >
          <Send class="h-4 w-4" />
          <span>{{ buffer.connected ? 'منشور جديد' : 'ربط حساب Buffer' }}</span>
        </button>
      </div>
    </div>

    <!-- Main Tabs -->
    <div class="flex flex-wrap items-center gap-2 rounded-2xl border border-gray-100 bg-white p-2">
      <button
        type="button"
        class="inline-flex items-center gap-2 rounded-xl px-4 py-2.5 text-xs font-extrabold transition sm:text-sm"
        :class="activeTab === 'compose' ? 'bg-[#10B981] text-white shadow-xs' : 'text-slate-600 hover:bg-slate-100'"
        @click="activeTab = 'compose'"
      >
        <Send class="h-4 w-4" />
        <span>إنشاء وجدولة منشور</span>
      </button>

      <button
        type="button"
        class="inline-flex items-center gap-2 rounded-xl px-4 py-2.5 text-xs font-extrabold transition sm:text-sm"
        :class="activeTab === 'posts' ? 'bg-[#1F2227] text-white shadow-xs' : 'text-slate-600 hover:bg-slate-100'"
        @click="activeTab = 'posts'; loadData()"
      >
        <CalendarClock class="h-4 w-4" />
        <span>سجل المنشورات والجدولة</span>
        <span
          v-if="counts.all > 0"
          class="rounded-full px-2 py-0.5 text-[11px] font-black"
          :class="activeTab === 'posts' ? 'bg-white/20 text-white' : 'bg-slate-100 text-slate-600'"
        >
          {{ counts.all }}
        </span>
      </button>

      <button
        type="button"
        class="inline-flex items-center gap-2 rounded-xl px-4 py-2.5 text-xs font-extrabold transition sm:text-sm"
        :class="activeTab === 'comments' ? 'bg-[#1F2227] text-white shadow-xs' : 'text-slate-600 hover:bg-slate-100'"
        @click="activeTab = 'comments'; loadComments()"
      >
        <MessageSquare class="h-4 w-4" />
        <span>صندوق التعليقات الموحّد</span>
        <span
          v-if="commentCounts.unreplied > 0"
          class="rounded-full px-2 py-0.5 text-[11px] font-black"
          :class="activeTab === 'comments' ? 'bg-emerald-500 text-white' : 'bg-rose-100 text-rose-700'"
        >
          {{ commentCounts.unreplied }}
        </span>
      </button>

      <button
        type="button"
        class="inline-flex items-center gap-2 rounded-xl px-4 py-2.5 text-xs font-extrabold transition sm:text-sm"
        :class="activeTab === 'connect' ? 'bg-[#1F2227] text-white shadow-xs' : 'text-slate-600 hover:bg-slate-100'"
        @click="activeTab = 'connect'"
      >
        <KeyRound class="h-4 w-4" />
        <span>ربط وإعدادات Buffer</span>
      </button>
    </div>

    <!-- ==================== TAB 1: COMPOSE & SCHEDULE ==================== -->
    <template v-if="activeTab === 'compose'">
      <!-- Not Connected Banner -->
      <div
        v-if="!loading && !buffer.connected"
        class="rounded-2xl border border-amber-200 bg-amber-50/70 p-6 text-center space-y-3"
      >
        <div class="mx-auto flex h-12 w-12 items-center justify-center rounded-2xl bg-amber-100 text-amber-700">
          <KeyRound class="h-6 w-6" />
        </div>
        <h2 class="text-base font-black text-[#181A1F]">اربط حساب Buffer أولاً لبدء النشر</h2>
        <p class="mx-auto max-w-lg text-xs leading-relaxed text-slate-600">
          أدخل مفتاح Buffer API Key الخاص بمتجرك ليتم جلب جميع قنوات التواصل المربوطة به (إنستقرام، فيسبوك، تيك توك، X، لينكدإن...) ونشر منتجاتك عليها بضغطة زر.
        </p>
        <button
          type="button"
          class="rounded-xl bg-[#10B981] px-5 py-2.5 text-xs font-black text-white shadow-xs hover:bg-[#059669]"
          @click="activeTab = 'connect'"
        >
          الانتقال لإعدادات الربط الآن
        </button>
      </div>

      <div v-else class="grid grid-cols-1 gap-5 lg:grid-cols-3">
        <!-- Main Composer Column -->
        <div class="lg:col-span-2 space-y-5">
          <!-- 1. Channels Picker -->
          <div class="rounded-2xl border border-gray-100 bg-white p-5 space-y-3">
            <div class="flex flex-wrap items-center justify-between gap-2">
              <div>
                <h2 class="text-sm font-black text-[#181A1F]">1. اختر القنوات المستهدفة *</h2>
                <p class="text-[11px] text-slate-500">يمكنك اختيار قناة واحدة أو عدة قنوات للنشر المتزامن دفعة واحدة.</p>
              </div>
              <button
                v-if="buffer.channels?.length"
                type="button"
                class="text-xs font-extrabold text-emerald-600 hover:underline"
                @click="toggleAllChannels"
              >
                {{ composeForm.channel_ids.length === buffer.channels.length ? 'إلغاء تحديد الكل' : 'تحديد كل القنوات' }}
              </button>
            </div>

            <div v-if="!buffer.channels?.length" class="rounded-xl bg-slate-50 p-4 text-center text-xs font-bold text-slate-500">
              لا توجد قنوات متزامنة حالياً. تأكد من ربط قنواتك داخل حساب Buffer ثم اضغط «مزامنة القنوات».
            </div>

            <div v-else class="grid grid-cols-1 gap-2.5 sm:grid-cols-2">
              <button
                v-for="ch in buffer.channels"
                :key="ch.id"
                type="button"
                class="flex items-center justify-between gap-3 rounded-xl border p-3 text-right transition"
                :class="composeForm.channel_ids.includes(ch.id)
                  ? 'border-[#10B981] bg-emerald-50/70 ring-1 ring-emerald-500/20'
                  : 'border-gray-200 bg-white hover:border-gray-300'"
                @click="toggleChannel(ch.id)"
              >
                <div class="flex items-center gap-2.5 min-w-0">
                  <span
                    class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl text-[11px] font-black uppercase"
                    :class="serviceBadgeClass(ch.service)"
                  >
                    {{ serviceShortLabel(ch.service) }}
                  </span>
                  <div class="min-w-0">
                    <p class="truncate text-xs font-black text-[#181A1F]">{{ ch.name }}</p>
                    <p class="truncate text-[11px] text-slate-400">{{ serviceArabicName(ch.service) }}</p>
                  </div>
                </div>

                <span
                  class="flex h-5 w-5 shrink-0 items-center justify-center rounded-full border"
                  :class="composeForm.channel_ids.includes(ch.id)
                    ? 'border-[#10B981] bg-[#10B981] text-white'
                    : 'border-gray-300 bg-white'"
                >
                  <Check v-if="composeForm.channel_ids.includes(ch.id)" class="h-3 w-3" />
                </span>
              </button>
            </div>

            <!-- Instagram Post Type Selector (Feed / Carousel / Story / Reel) -->
            <div v-if="hasSelectedInstagram" class="space-y-2 border-t border-gray-100 pt-3">
              <div class="flex items-center justify-between">
                <label class="text-xs font-extrabold text-slate-700">نوع النشر على إنستقرام</label>
                <span class="text-[11px] text-slate-400">{{ instagramPostTypeHint }}</span>
              </div>
              <div class="grid grid-cols-2 gap-2 sm:grid-cols-4">
                <button
                  v-for="pt in instagramPostTypes"
                  :key="pt.key"
                  type="button"
                  class="rounded-xl border px-3 py-2.5 text-xs font-black transition"
                  :class="composeForm.post_type === pt.key
                    ? 'border-[#10B981] bg-emerald-50 text-emerald-800 shadow-2xs'
                    : 'border-gray-200 bg-white text-slate-600 hover:border-gray-300'"
                  @click="composeForm.post_type = pt.key"
                >
                  {{ pt.label }}
                </button>
              </div>
            </div>

            <!-- TikTok Options Panel -->
            <div v-if="hasSelectedTikTok" class="space-y-3 border-t border-gray-100 pt-3">
              <div class="flex flex-wrap items-center justify-between gap-1">
                <label class="text-xs font-extrabold text-slate-700">خيارات النشر على تيك توك</label>
                <span class="text-[11px] text-slate-400">يدعم الفيديو (MP4/MOV) أو الصور/الألبوم</span>
              </div>

              <div class="grid grid-cols-1 gap-2 sm:grid-cols-2">
                <button
                  type="button"
                  class="rounded-xl border p-2.5 text-right transition"
                  :class="composeForm.tiktok_scheduling_type === 'automatic'
                    ? 'border-[#10B981] bg-emerald-50/70'
                    : 'border-gray-200 bg-white hover:border-gray-300'"
                  @click="composeForm.tiktok_scheduling_type = 'automatic'"
                >
                  <p class="text-xs font-black text-[#181A1F]">نشر تلقائي مباشر (Feed)</p>
                  <p class="mt-0.5 text-[11px] text-slate-500">ينشر الفيديو أو الصور تلقائياً في حسابك على تيك توك</p>
                </button>

                <button
                  type="button"
                  class="rounded-xl border p-2.5 text-right transition"
                  :class="composeForm.tiktok_scheduling_type === 'notification'
                    ? 'border-[#10B981] bg-emerald-50/70'
                    : 'border-gray-200 bg-white hover:border-gray-300'"
                  @click="composeForm.tiktok_scheduling_type = 'notification'"
                >
                  <p class="text-xs font-black text-[#181A1F]">تذكير على الجوال (للستوري أو التعديل)</p>
                  <p class="mt-0.5 text-[11px] text-slate-500">يرسل إشعاراً لتطبيق Buffer لتنشره ستوري أو تضيف موسيقى</p>
                </button>
              </div>

              <div
                v-if="composeForm.tiktok_scheduling_type === 'automatic'"
                class="rounded-xl border border-emerald-200 bg-emerald-50/60 p-3"
              >
                <label class="flex cursor-pointer items-start gap-2.5 text-xs">
                  <input
                    v-model="composeForm.tiktok_photo_to_video"
                    type="checkbox"
                    class="mt-0.5 h-4 w-4 shrink-0 accent-[#10B981]"
                  />
                  <div>
                    <p class="font-black text-emerald-900">تحويل الصور تلقائياً إلى فيديو قصير (MP4) لتيك توك</p>
                    <p class="mt-0.5 text-[11px] leading-relaxed text-emerald-800/80">
                      مُوصى به: يحوّل الصورة (أو عدة صور) تلقائياً إلى فيديو عمودي احترافي 9:16 (5 ثوانٍ) ليُنشر مباشرة على تيك توك بدون أخطاء نشر الصور.
                    </p>
                  </div>
                </label>
              </div>

              <div class="space-y-2">
                <input
                  v-if="!composeForm.tiktok_photo_to_video || composeForm.tiktok_scheduling_type === 'notification'"
                  v-model="composeForm.tiktok_title"
                  type="text"
                  maxlength="150"
                  placeholder="عنوان منشور الصور في تيك توك (اختياري — يظهر عند نشر الصور/الألبوم)"
                  class="w-full rounded-xl border border-gray-200 bg-white px-3 py-2 text-xs text-[#181A1F] focus:border-[#10B981] focus:outline-none"
                />

                <div class="flex flex-wrap items-center gap-4 text-xs font-bold text-slate-600">
                  <label class="inline-flex cursor-pointer items-center gap-1.5">
                    <input v-model="composeForm.tiktok_is_ai_generated" type="checkbox" class="h-3.5 w-3.5 accent-[#10B981]" />
                    <span>إفصاح: محتوى بالذكاء الاصطناعي</span>
                  </label>
                  <label
                    v-if="composeForm.tiktok_scheduling_type === 'automatic'"
                    class="inline-flex cursor-pointer items-center gap-1.5"
                  >
                    <input v-model="composeForm.tiktok_is_brand_organic" type="checkbox" class="h-3.5 w-3.5 accent-[#10B981]" />
                    <span>محتوى ترويجي لمتجرك</span>
                  </label>
                </div>
              </div>
            </div>
          </div>

          <!-- 2. Content & AI Caption -->
          <div class="rounded-2xl border border-gray-100 bg-white p-5 space-y-4">
            <div class="flex flex-wrap items-center justify-between gap-2">
              <div>
                <h2 class="text-sm font-black text-[#181A1F]">2. نص المنشور وتوليد الوصف بالذكاء الاصطناعي</h2>
                <p class="text-[11px] text-slate-500">اختر منتجاً من الكتالوج (اختياري) أو اكتب فكرة وسيصيغ الذكاء الاصطناعي نصاً جاهزاً للنشر.</p>
              </div>
              <span class="font-mono text-[11px] font-bold text-slate-400">{{ composeForm.text.length }} حرف</span>
            </div>

            <!-- AI Generator Bar -->
            <div class="rounded-2xl border border-emerald-100 bg-emerald-50/40 p-3.5 space-y-3">
              <div class="grid grid-cols-1 gap-2.5 sm:grid-cols-3">
                <div>
                  <label class="mb-1 block text-[11px] font-extrabold text-slate-600">منتج من الكتالوج (اختياري)</label>
                  <select
                    v-model="composeForm.catalog_item_id"
                    class="w-full rounded-xl border border-gray-200 bg-white px-3 py-2 text-xs font-bold text-[#181A1F] focus:border-[#10B981] focus:outline-none"
                    @change="onSelectProduct"
                  >
                    <option :value="null">منشور عام (بدون منتج)</option>
                    <option v-for="item in catalogItems" :key="item.id" :value="item.id">
                      {{ item.name }} ({{ item.price }} {{ item.currency }})
                    </option>
                  </select>
                </div>

                <div>
                  <label class="mb-1 block text-[11px] font-extrabold text-slate-600">أسلوب الكتابة</label>
                  <select
                    v-model="aiOptions.tone"
                    class="w-full rounded-xl border border-gray-200 bg-white px-3 py-2 text-xs font-bold text-[#181A1F] focus:border-[#10B981] focus:outline-none"
                  >
                    <option value="engaging">تفاعلي وجذاب</option>
                    <option value="promo">عرض خاص وتخفيض</option>
                    <option value="luxury">فاخر وراقي</option>
                    <option value="short">مختصر ومباشر</option>
                  </select>
                </div>

                <div class="flex items-end">
                  <button
                    type="button"
                    :disabled="generatingCaption"
                    class="flex w-full items-center justify-center gap-1.5 rounded-xl bg-[#1F2227] px-3.5 py-2 text-xs font-black text-white transition hover:bg-[#2A2E35] disabled:opacity-60"
                    @click="generateAiCaption"
                  >
                    <Sparkles class="h-3.5 w-3.5 text-emerald-400" :class="generatingCaption ? 'animate-spin' : ''" />
                    <span>{{ generatingCaption ? 'جاري التوليد...' : 'توليد وصف بالـ AI' }}</span>
                  </button>
                </div>
              </div>

              <div class="flex flex-wrap items-center justify-between gap-2">
                <input
                  v-model="aiOptions.topic"
                  type="text"
                  placeholder="ملاحظة إضافية للذكاء الاصطناعي (مثلاً: خصم 20% لنهاية الأسبوع، توصيل مجاني...)"
                  class="flex-1 min-w-[220px] rounded-xl border border-gray-200 bg-white px-3 py-1.5 text-xs focus:border-[#10B981] focus:outline-none"
                />
                <label class="inline-flex cursor-pointer items-center gap-1.5 text-xs font-bold text-slate-700">
                  <input v-model="aiOptions.include_store_url" type="checkbox" class="h-4 w-4 accent-[#10B981]" />
                  <span>تضمين رابط المتجر</span>
                </label>
              </div>
            </div>

            <textarea
              v-model="composeForm.text"
              rows="6"
              placeholder="اكتب نص المنشور هنا أو اضغط «توليد وصف بالـ AI»..."
              class="w-full rounded-xl border border-gray-200 px-3.5 py-3 text-sm leading-relaxed text-[#181A1F] focus:border-[#10B981] focus:outline-none"
            ></textarea>

            <!-- Media Images / Videos -->
            <div class="space-y-2.5 border-t border-gray-100 pt-3">
              <div class="flex flex-wrap items-center justify-between gap-2">
                <div>
                  <label class="text-xs font-extrabold text-slate-700">
                    {{ (hasSelectedInstagram && composeForm.post_type === 'reel')
                      ? 'فيديو الريلز (MP4 / MOV)'
                      : (hasSelectedTikTok ? 'فيديو أو صور المنشور (مطلوب لتيك توك)' : 'صور / فيديو المنشور') }}
                  </label>
                  <p class="text-[10px] text-slate-400">يدعم صور JPG/PNG/WebP وفيديو MP4/MOV/WebM حتى 60 ميجابايت</p>
                </div>
                <label
                  class="inline-flex cursor-pointer items-center gap-1.5 rounded-xl bg-slate-100 px-3 py-1.5 text-xs font-black text-slate-700 transition hover:bg-slate-200"
                  :class="{ 'opacity-60 pointer-events-none': uploadingMedia }"
                >
                  <ImagePlus class="h-4 w-4 text-emerald-600" />
                  <span>{{ uploadingMedia ? 'جاري الرفع...' : 'رفع صورة أو فيديو' }}</span>
                  <input
                    type="file"
                    accept="image/jpeg,image/png,image/webp,video/mp4,video/quicktime,video/webm"
                    multiple
                    class="hidden"
                    @change="onUploadMedia"
                  />
                </label>
              </div>

              <div v-if="composeForm.media_urls.length" class="flex flex-wrap gap-2.5">
                <div
                  v-for="(url, idx) in composeForm.media_urls"
                  :key="idx"
                  class="group relative h-20 w-20 overflow-hidden rounded-xl border border-gray-200 bg-slate-50"
                >
                  <template v-if="isVideoUrl(url)">
                    <video :src="url" muted playsinline preload="metadata" class="h-full w-full object-cover" />
                    <span class="absolute bottom-1 right-1 rounded bg-slate-900/80 px-1.5 py-0.5 text-[9px] font-black text-white">
                      VIDEO
                    </span>
                  </template>
                  <img v-else :src="url" alt="صورة المنشور" class="h-full w-full object-cover" />
                  <button
                    type="button"
                    class="absolute top-1 left-1 rounded-full bg-rose-600 p-1 text-white opacity-90 hover:bg-rose-700"
                    title="إزالة الملف"
                    @click="composeForm.media_urls.splice(idx, 1)"
                  >
                    <X class="h-3 w-3" />
                  </button>
                </div>
              </div>

              <div class="flex gap-2">
                <input
                  v-model="newMediaUrl"
                  type="url"
                  dir="ltr"
                  placeholder="أو الصق رابط صورة أو فيديو مباشر (https://...)"
                  class="flex-1 rounded-xl border border-gray-200 px-3 py-2 text-xs focus:border-[#10B981] focus:outline-none"
                  @keyup.enter="addMediaUrl"
                />
                <button
                  type="button"
                  class="rounded-xl border border-gray-200 bg-white px-3.5 py-2 text-xs font-bold text-slate-700 hover:bg-slate-50"
                  @click="addMediaUrl"
                >
                  إضافة رابط
                </button>
              </div>
            </div>
          </div>
        </div>

        <!-- Sidebar: Publishing Mode & Submit -->
        <div class="space-y-5">
          <div class="rounded-2xl border border-gray-100 bg-white p-5 space-y-4">
            <h2 class="text-sm font-black text-[#181A1F]">3. توقيت وطريقة النشر</h2>

            <div class="space-y-2">
              <button
                v-for="m in schedulingModes"
                :key="m.key"
                type="button"
                class="w-full rounded-xl border p-3 text-right transition"
                :class="composeForm.scheduling_mode === m.key
                  ? 'border-[#10B981] bg-emerald-50/70'
                  : 'border-gray-200 bg-white hover:border-gray-300'"
                @click="composeForm.scheduling_mode = m.key"
              >
                <p class="text-xs font-black text-[#181A1F]">{{ m.label }}</p>
                <p class="mt-0.5 text-[11px] text-slate-500">{{ m.desc }}</p>
              </button>
            </div>

            <div v-if="composeForm.scheduling_mode === 'customScheduled'">
              <label class="mb-1 block text-xs font-extrabold text-slate-700">تاريخ ووقت النشر *</label>
              <input
                v-model="composeForm.scheduled_at"
                type="datetime-local"
                class="w-full rounded-xl border border-gray-200 px-3 py-2 text-xs font-bold focus:border-[#10B981] focus:outline-none"
              />
            </div>

            <button
              type="button"
              :disabled="submittingPost || !composeForm.channel_ids.length || !composeForm.text.trim()"
              class="flex w-full items-center justify-center gap-2 rounded-xl bg-[#10B981] py-3 text-sm font-black text-white shadow-xs transition hover:bg-[#059669] disabled:opacity-50"
              @click="submitPost"
            >
              <Send class="h-4 w-4" />
              <span>
                {{ submittingPost
                  ? 'جاري الإرسال إلى Buffer...'
                  : `إرسال إلى Buffer (${composeForm.channel_ids.length} قناة)` }}
              </span>
            </button>
          </div>

          <!-- Storefront Quick Link Card -->
          <div v-if="buffer.storefront_url" class="rounded-2xl border border-gray-100 bg-white p-4 space-y-2">
            <p class="text-xs font-black text-[#181A1F]">رابط متجرك الإلكتروني</p>
            <p class="truncate rounded-lg bg-slate-50 px-2.5 py-2 font-mono text-[11px] text-slate-600" dir="ltr">
              {{ buffer.storefront_url }}
            </p>
            <p class="text-[11px] text-slate-400">
              يمكنك تضمين هذا الرابط تلقائياً في منشوراتك ليدخل العملاء ويطلبوا مباشرة.
            </p>
          </div>
        </div>
      </div>
    </template>

    <!-- ==================== TAB 2: POSTS HISTORY ==================== -->
    <template v-else-if="activeTab === 'posts'">
      <div class="rounded-2xl border border-gray-100 bg-white px-5 pt-3">
        <div class="flex items-center gap-5 overflow-x-auto text-xs font-bold sm:text-sm">
          <button
            v-for="tab in postFilterTabs"
            :key="tab.key"
            type="button"
            class="flex shrink-0 items-center gap-2 border-b-2 pb-3 transition"
            :class="postStatusFilter === tab.key
              ? 'border-[#10B981] text-[#181A1F]'
              : 'border-transparent text-slate-400 hover:text-slate-700'"
            @click="postStatusFilter = tab.key; loadData()"
          >
            <span>{{ tab.label }}</span>
            <span
              class="rounded-full px-2 py-0.5 text-[11px] font-extrabold"
              :class="postStatusFilter === tab.key ? 'bg-emerald-50 text-emerald-700' : 'bg-slate-100 text-slate-500'"
            >
              {{ counts[tab.key] ?? 0 }}
            </span>
          </button>
        </div>
      </div>

      <div class="overflow-hidden rounded-2xl border border-gray-100 bg-white">
        <div v-if="loading && !posts.length" class="p-12 text-center text-sm font-bold text-slate-400">
          جاري تحميل سجل المنشورات...
        </div>
        <div v-else-if="!posts.length" class="p-12 text-center text-sm font-bold text-slate-400">
          لا توجد منشورات في هذا القسم بعد.
        </div>
        <div v-else class="divide-y divide-gray-100">
          <div
            v-for="p in posts"
            :key="p.id"
            class="flex flex-col gap-3 p-4 transition hover:bg-slate-50/50 sm:flex-row sm:items-start sm:justify-between"
          >
            <div class="flex items-start gap-3 min-w-0 flex-1">
              <div
                v-if="p.media_urls?.length && isVideoUrl(p.media_urls[0])"
                class="flex h-14 w-14 shrink-0 items-center justify-center rounded-xl border border-gray-200 bg-zinc-900 text-[10px] font-black text-white"
              >
                VIDEO
              </div>
              <img
                v-else-if="p.media_urls?.length"
                :src="p.media_urls[0]"
                alt="صورة"
                class="h-14 w-14 shrink-0 rounded-xl border border-gray-200 object-cover"
              />
              <div
                v-else
                class="flex h-14 w-14 shrink-0 items-center justify-center rounded-xl text-xs font-black uppercase"
                :class="serviceBadgeClass(p.channel_service)"
              >
                {{ serviceShortLabel(p.channel_service) }}
              </div>

              <div class="min-w-0 flex-1 space-y-1">
                <div class="flex flex-wrap items-center gap-2">
                  <span class="rounded-lg px-2 py-0.5 text-[10px] font-black" :class="postStatusClass(p.status)">
                    {{ postStatusLabel(p.status) }}
                  </span>
                  <span class="text-xs font-black text-[#181A1F]">{{ p.channel_name }}</span>
                  <span class="rounded-md bg-slate-100 px-2 py-0.5 text-[10px] font-bold text-slate-600">
                    {{ serviceArabicName(p.channel_service) }}
                  </span>
                  <span
                    v-if="p.channel_service === 'instagram' && p.post_type"
                    class="rounded-md bg-pink-50 px-2 py-0.5 text-[10px] font-black text-pink-700"
                  >
                    {{ postTypeLabel(p.post_type) }}
                  </span>
                  <span
                    v-if="p.channel_service === 'tiktok' && p.metadata?.scheduling_type === 'notification'"
                    class="rounded-md bg-amber-50 px-2 py-0.5 text-[10px] font-black text-amber-700"
                  >
                    تذكير على الجوال
                  </span>
                  <span
                    v-if="p.channel_service === 'tiktok' && p.metadata?.generated_video_url"
                    class="rounded-md bg-indigo-50 px-2 py-0.5 text-[10px] font-black text-indigo-700"
                  >
                    صورة → فيديو MP4
                  </span>
                  <span
                    v-if="p.channel_service === 'tiktok' && p.metadata?.tiktok?.title"
                    class="rounded-md bg-zinc-100 px-2 py-0.5 text-[10px] font-bold text-zinc-700"
                  >
                    {{ p.metadata.tiktok.title }}
                  </span>
                  <span v-if="p.catalog_item_name" class="rounded-md bg-emerald-50 px-2 py-0.5 text-[10px] font-bold text-emerald-700">
                    منتج: {{ p.catalog_item_name }}
                  </span>
                </div>

                <p class="line-clamp-3 whitespace-pre-line text-xs leading-relaxed text-slate-700">{{ p.text }}</p>

                <p v-if="p.error_message" class="rounded-lg bg-rose-50 px-2.5 py-1.5 text-[11px] font-bold text-rose-700">
                  {{ p.error_message }}
                </p>

                <div class="flex flex-wrap items-center gap-3 text-[11px] text-slate-400">
                  <span>{{ p.created_at_formatted }} ({{ p.created_at_human }})</span>
                  <span v-if="p.scheduled_at">موعد النشر: {{ p.scheduled_at }}</span>
                  <span v-if="p.buffer_post_id" class="font-mono" dir="ltr">Buffer ID: {{ p.buffer_post_id }}</span>
                </div>
              </div>
            </div>

            <div class="flex shrink-0 items-center gap-1.5 self-end sm:self-start">
              <button
                v-if="p.status === 'failed'"
                type="button"
                :disabled="retryingId === p.id"
                class="rounded-lg bg-emerald-50 px-3 py-1.5 text-xs font-extrabold text-emerald-700 hover:bg-emerald-100 disabled:opacity-50"
                @click="retryPost(p.id)"
              >
                {{ retryingId === p.id ? '...' : 'إعادة المحاولة' }}
              </button>
              <button
                type="button"
                class="rounded-lg bg-rose-50 p-1.5 text-rose-600 hover:bg-rose-100"
                title="حذف"
                @click="deletePost(p.id)"
              >
                <Trash2 class="h-4 w-4" />
              </button>
            </div>
          </div>
        </div>
      </div>
    </template>

    <!-- ==================== TAB 3: UNIFIED COMMENTS INBOX ==================== -->
    <template v-else-if="activeTab === 'comments'">
      <div
        v-if="!buffer.connected"
        class="rounded-2xl border border-amber-200 bg-amber-50/70 p-6 text-center space-y-3"
      >
        <p class="text-sm font-black text-[#181A1F]">اربط حساب Buffer أولاً لعرض التعليقات والرد عليها</p>
        <button
          type="button"
          class="rounded-xl bg-[#10B981] px-5 py-2.5 text-xs font-black text-white hover:bg-[#059669]"
          @click="activeTab = 'connect'"
        >
          إعدادات الربط
        </button>
      </div>

      <template v-else>
        <!-- Auto-Reply AI Engine Control Card -->
        <div class="rounded-2xl border border-emerald-200 bg-gradient-to-l from-emerald-50/80 via-white to-white p-5 space-y-4">
          <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
            <div class="space-y-1">
              <div class="flex flex-wrap items-center gap-2">
                <Bot class="h-5 w-5 text-emerald-600" />
                <h2 class="text-sm font-black text-[#181A1F]">الرد الآلي التلقائي بالذكاء الاصطناعي على تعليقات Buffer</h2>
                <span
                  class="rounded-full px-2.5 py-0.5 text-[10px] font-black"
                  :class="autoReplyForm.auto_reply_comments ? 'bg-emerald-100 text-emerald-700' : 'bg-slate-200 text-slate-600'"
                >
                  {{ autoReplyForm.auto_reply_comments ? `مفعّل · يفحص كل ${autoReplyForm.auto_reply_interval_minutes} دقيقة` : 'متوقف' }}
                </span>
              </div>
              <p class="text-xs leading-relaxed text-slate-600">
                بديل ربط Meta المباشر: يفحص التعليقات الجديدة تلقائياً كل <strong>{{ autoReplyForm.auto_reply_interval_minutes }} دقيقة</strong> (مع حماية ذكية ضد تجاوز حد طلبات Buffer)، ويحللها عبر الـ AI باستخدام <strong>قاعدة المعرفة والكتالوج والأسعار</strong> ويرد مباشرة.
              </p>
            </div>

            <label class="inline-flex shrink-0 cursor-pointer items-center gap-2.5 rounded-xl border border-gray-200 bg-white px-3.5 py-2 text-xs font-black text-[#181A1F] shadow-2xs">
              <input
                v-model="autoReplyForm.auto_reply_comments"
                type="checkbox"
                class="h-4 w-4 accent-[#10B981]"
              />
              <span>{{ autoReplyForm.auto_reply_comments ? 'تفعيل الرد التلقائي' : 'تشغيل الرد التلقائي' }}</span>
            </label>
          </div>

          <div
            v-if="buffer.rate_limited_until"
            class="rounded-xl border border-amber-200 bg-amber-50 px-3.5 py-2.5 text-xs font-bold text-amber-800"
          >
            ⚠️ وصل حساب Buffer مؤقتاً للحد اليومي لطلبات الـ API (600 طلب/24 ساعة) — تم إيقاف الفحص تلقائياً حتى يتجدد العداد (<span dir="ltr">{{ formatDateTime(buffer.rate_limited_until) }}</span>) وسيعاود العمل تلقائياً بعدها.
          </div>

          <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
            <div>
              <label class="mb-1 block text-[11px] font-extrabold text-slate-600">
                فترة الفحص التلقائي (لحماية حصة Buffer المجانية)
              </label>
              <select
                v-model.number="autoReplyForm.auto_reply_interval_minutes"
                class="w-full rounded-xl border border-gray-200 bg-white px-3 py-2 text-xs font-bold text-[#181A1F] focus:border-[#10B981] focus:outline-none"
              >
                <option :value="30">كل 30 دقيقة (موصى به للمجاني · ~48 طلب/يوم)</option>
                <option :value="60">كل 60 دقيقة (توفير أقصى · ~24 طلب/يوم)</option>
                <option :value="15">كل 15 دقيقة (~96 طلب/يوم)</option>
                <option :value="5">كل 5 دقائق (~288 طلب/يوم · للخطة المدفوعة)</option>
              </select>
            </div>

            <div>
              <label class="mb-1 block text-[11px] font-extrabold text-slate-600">
                كلمات مفتاحية للتصفية (اختياري)
              </label>
              <input
                v-model="autoReplyForm.auto_reply_keywords"
                type="text"
                placeholder="مثال: السعر، بكم، تفاصيل، طلب (أو فارغ للكل)"
                class="w-full rounded-xl border border-gray-200 bg-white px-3 py-2 text-xs focus:border-[#10B981] focus:outline-none"
              />
            </div>

            <div>
              <label class="mb-1 block text-[11px] font-extrabold text-slate-600">
                رابط Webhook لـ n8n (اختياري)
              </label>
              <input
                v-model="autoReplyForm.auto_reply_n8n_webhook_url"
                type="url"
                dir="ltr"
                placeholder="https://n8n.../webhook/buffer-comments"
                class="w-full rounded-xl border border-gray-200 bg-white px-3 py-2 text-xs font-mono focus:border-[#10B981] focus:outline-none"
              />
            </div>
          </div>

          <div class="flex flex-wrap items-center justify-between gap-2 pt-1">
            <div class="flex flex-wrap items-center gap-3 text-[11px] font-bold text-slate-500">
              <span v-if="buffer.auto_reply_count > 0" class="text-emerald-700">
                إجمالي الردود التلقائية: {{ buffer.auto_reply_count }}
              </span>
              <span v-if="buffer.auto_reply_last_run_at">
                آخر فحص: {{ buffer.auto_reply_last_run_at }}
              </span>
              <span>لا يرد على التعليقات القديمة قبل التفعيل، ولا يكرر الرد أبداً.</span>
            </div>

            <div class="flex flex-wrap items-center gap-2">
              <button
                type="button"
                :disabled="savingAutoReply"
                class="inline-flex items-center gap-1.5 rounded-xl bg-[#10B981] px-4 py-2 text-xs font-black text-white shadow-xs transition hover:bg-[#059669] disabled:opacity-60"
                @click="saveAutoReplySettings"
              >
                <Check class="h-3.5 w-3.5" />
                <span>{{ savingAutoReply ? 'جاري الحفظ...' : 'حفظ إعدادات الرد التلقائي' }}</span>
              </button>

              <button
                v-if="buffer.auto_reply_comments"
                type="button"
                :disabled="runningAutoReply"
                class="inline-flex items-center gap-1.5 rounded-xl bg-[#1F2227] px-4 py-2 text-xs font-black text-white shadow-xs transition hover:bg-[#2A2E35] disabled:opacity-60"
                @click="runAutoReplyNow"
              >
                <Sparkles class="h-3.5 w-3.5 text-emerald-400" :class="runningAutoReply ? 'animate-spin' : ''" />
                <span>{{ runningAutoReply ? 'جاري الفحص والرد...' : 'تشغيل الفحص والرد الآن' }}</span>
              </button>
            </div>
          </div>
        </div>

        <!-- Filter Bar -->
        <div class="flex flex-col gap-3 rounded-2xl border border-gray-100 bg-white px-5 py-3.5 sm:flex-row sm:items-center sm:justify-between">
          <div class="flex items-center gap-5 overflow-x-auto text-xs font-bold sm:text-sm">
            <button
              v-for="tab in commentFilterTabs"
              :key="tab.key"
              type="button"
              class="flex shrink-0 items-center gap-2 border-b-2 pb-2 transition"
              :class="commentStatusFilter === tab.key
                ? 'border-[#10B981] text-[#181A1F]'
                : 'border-transparent text-slate-400 hover:text-slate-700'"
              @click="commentStatusFilter = tab.key; loadComments()"
            >
              <span>{{ tab.label }}</span>
              <span
                class="rounded-full px-2 py-0.5 text-[11px] font-extrabold"
                :class="commentStatusFilter === tab.key ? 'bg-emerald-50 text-emerald-700' : 'bg-slate-100 text-slate-500'"
              >
                {{ commentCounts[tab.key] ?? 0 }}
              </span>
            </button>
          </div>

          <div class="flex flex-wrap items-center gap-2">
            <select
              v-model="commentChannelFilter"
              class="rounded-xl border border-gray-200 bg-white px-3 py-1.5 text-xs font-bold text-[#181A1F] focus:border-[#10B981] focus:outline-none"
              @change="loadComments()"
            >
              <option value="">كل القنوات المربوطة</option>
              <option v-for="ch in buffer.channels" :key="ch.id" :value="ch.id">
                {{ ch.name }} ({{ serviceArabicName(ch.service) }})
              </option>
            </select>

            <button
              type="button"
              :disabled="loadingComments"
              class="inline-flex items-center gap-1.5 rounded-xl bg-slate-100 px-3 py-1.5 text-xs font-extrabold text-slate-700 hover:bg-slate-200 disabled:opacity-60"
              @click="loadComments()"
            >
              <RefreshCw class="h-3.5 w-3.5" :class="loadingComments ? 'animate-spin' : ''" />
              <span>تحديث</span>
            </button>
          </div>
        </div>

        <!-- Comments List -->
        <div class="overflow-hidden rounded-2xl border border-gray-100 bg-white">
          <div v-if="loadingComments && !comments.length" class="p-12 text-center text-sm font-bold text-slate-400">
            جاري جلب التعليقات من حساباتك المربوطة في Buffer...
          </div>
          <div v-else-if="!comments.length" class="p-12 text-center space-y-2">
            <p class="text-sm font-black text-slate-500">لا توجد تعليقات مطابقة لهذا الفلتر حالياً</p>
            <p class="text-xs text-slate-400">تظهر هنا تعليقات العملاء من إنستقرام وتيك توك وفيسبوك وباقي القنوات المربوطة بـ Buffer للرد عليها فوراً.</p>
          </div>
          <div v-else class="divide-y divide-gray-100">
            <div
              v-for="c in comments"
              :key="c.id"
              class="p-4 sm:p-5 space-y-3 transition hover:bg-slate-50/40"
            >
              <!-- Comment Header -->
              <div class="flex flex-wrap items-start justify-between gap-2">
                <div class="flex items-center gap-2.5 min-w-0">
                  <img
                    v-if="c.author_avatar"
                    :src="c.author_avatar"
                    :alt="c.author_name"
                    class="h-10 w-10 shrink-0 rounded-full border border-gray-200 object-cover"
                  />
                  <div
                    v-else
                    class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-slate-100 text-xs font-black text-slate-600"
                  >
                    {{ (c.author_name || '؟').slice(0, 2).toUpperCase() }}
                  </div>

                  <div class="min-w-0">
                    <div class="flex flex-wrap items-center gap-1.5">
                      <span class="text-xs font-black text-[#181A1F]">{{ c.author_name }}</span>
                      <span v-if="c.author_username" class="text-[11px] font-mono text-slate-400" dir="ltr">@{{ c.author_username }}</span>
                      <span
                        class="rounded-md px-2 py-0.5 text-[10px] font-black"
                        :class="serviceBadgeClass(c.channel_service)"
                      >
                        {{ serviceArabicName(c.channel_service) }} · {{ c.channel_name }}
                      </span>
                      <span
                        class="rounded-md px-2 py-0.5 text-[10px] font-black"
                        :class="commentStatusClass(c.status)"
                      >
                        {{ commentStatusLabel(c.status) }}
                      </span>
                      <span
                        v-if="c.catalog_item_name"
                        class="rounded-md bg-emerald-50 px-2 py-0.5 text-[10px] font-bold text-emerald-700"
                      >
                        منتج: {{ c.catalog_item_name }}
                      </span>
                    </div>
                    <p class="mt-0.5 text-[11px] text-slate-400">
                      {{ c.published_at_formatted }} ({{ c.published_at_human }})
                    </p>
                  </div>
                </div>

                <div class="flex items-center gap-1.5">
                  <a
                    v-if="c.public_url"
                    :href="c.public_url"
                    target="_blank"
                    rel="noopener noreferrer"
                    class="inline-flex items-center gap-1 rounded-lg border border-gray-200 bg-white px-2.5 py-1 text-[11px] font-bold text-slate-600 hover:bg-slate-50"
                  >
                    <ExternalLink class="h-3 w-3" />
                    <span>عرض</span>
                  </a>
                  <button
                    v-if="c.status === 'unreplied'"
                    type="button"
                    :disabled="dismissingCommentId === c.id"
                    class="rounded-lg bg-slate-100 px-2.5 py-1 text-[11px] font-bold text-slate-600 hover:bg-slate-200 disabled:opacity-50"
                    @click="toggleDismissComment(c, false)"
                  >
                    {{ dismissingCommentId === c.id ? '...' : 'إغلاق' }}
                  </button>
                  <button
                    v-else-if="c.status === 'dismissed'"
                    type="button"
                    :disabled="dismissingCommentId === c.id"
                    class="rounded-lg bg-amber-50 px-2.5 py-1 text-[11px] font-bold text-amber-700 hover:bg-amber-100 disabled:opacity-50"
                    @click="toggleDismissComment(c, true)"
                  >
                    {{ dismissingCommentId === c.id ? '...' : 'إعادة فتح' }}
                  </button>
                </div>
              </div>

              <!-- Comment Body -->
              <div class="rounded-xl border border-slate-100 bg-slate-50/90 px-3.5 py-2.5 text-sm leading-relaxed text-[#181A1F]">
                {{ c.text }}
              </div>

              <!-- Linked Post Context Snippet (if available) -->
              <p v-if="c.post_text" class="truncate text-[11px] text-slate-400">
                على المنشور: {{ c.post_text }}
              </p>

              <!-- Reply Composer -->
              <div class="rounded-xl border border-emerald-100 bg-emerald-50/30 p-3 space-y-2.5">
                <div class="flex flex-wrap items-center justify-between gap-2">
                  <div class="flex flex-wrap items-center gap-2">
                    <select
                      v-model="commentProductMap[c.id]"
                      class="rounded-lg border border-gray-200 bg-white px-2.5 py-1.5 text-[11px] font-bold text-[#181A1F] focus:border-[#10B981] focus:outline-none"
                    >
                      <option :value="null">تلقائي من الكتالوج (أو بدون منتج)</option>
                      <option v-for="item in catalogItems" :key="item.id" :value="item.id">
                        {{ item.name }} ({{ item.price }} {{ item.currency }})
                      </option>
                    </select>

                    <button
                      type="button"
                      :disabled="aiReplyingCommentId === c.id"
                      class="inline-flex items-center gap-1.5 rounded-lg bg-[#1F2227] px-3 py-1.5 text-[11px] font-black text-white transition hover:bg-[#2A2E35] disabled:opacity-60"
                      @click="generateCommentReply(c)"
                    >
                      <Sparkles class="h-3.5 w-3.5 text-emerald-400" :class="aiReplyingCommentId === c.id ? 'animate-spin' : ''" />
                      <span>{{ aiReplyingCommentId === c.id ? 'جاري التوليد...' : 'توليد رد بالـ AI' }}</span>
                    </button>
                  </div>

                  <span v-if="buffer.storefront_url" class="text-[10px] font-bold text-emerald-700">
                    سيُضمّن رابط المتجر تلقائياً في الرد الذكي
                  </span>
                </div>

                <div class="flex flex-col gap-2 sm:flex-row">
                  <textarea
                    v-model="commentReplyDrafts[c.id]"
                    rows="2"
                    placeholder="اكتب ردك على العميل هنا أو اضغط «توليد رد بالـ AI»..."
                    class="flex-1 rounded-xl border border-gray-200 bg-white px-3 py-2 text-xs leading-relaxed text-[#181A1F] focus:border-[#10B981] focus:outline-none"
                  ></textarea>

                  <button
                    type="button"
                    :disabled="sendingCommentReplyId === c.id || !(commentReplyDrafts[c.id] || '').trim()"
                    class="inline-flex shrink-0 items-center justify-center gap-1.5 rounded-xl bg-[#10B981] px-4 py-2 text-xs font-black text-white shadow-xs transition hover:bg-[#059669] disabled:opacity-50 sm:self-end"
                    @click="sendCommentReply(c)"
                  >
                    <Send class="h-3.5 w-3.5" />
                    <span>{{ sendingCommentReplyId === c.id ? 'جاري الإرسال...' : 'إرسال الرد' }}</span>
                  </button>
                </div>
              </div>
            </div>
          </div>
        </div>
      </template>
    </template>

    <!-- ==================== TAB 4: BUFFER CONNECTION & SETTINGS ==================== -->
    <template v-else>
      <div class="grid grid-cols-1 gap-5 lg:grid-cols-2">
        <!-- Connect Form -->
        <div class="rounded-2xl border border-gray-100 bg-white p-6 space-y-4">
          <div>
            <h2 class="text-base font-black text-[#181A1F]">ربط حساب Buffer الخاص بالمتجر</h2>
            <p class="mt-1 text-xs leading-relaxed text-slate-500">
              يستخدم النظام واجهة <strong>Buffer GraphQL API</strong> الرسمية (<span class="font-mono" dir="ltr">https://api.buffer.com</span>) مع تشفير كامل لمفتاح API Key داخل قاعدة البيانات.
            </p>
          </div>

          <div v-if="buffer.connected" class="rounded-xl border border-emerald-200 bg-emerald-50/70 p-4 space-y-1.5 text-xs">
            <div class="flex items-center justify-between">
              <span class="font-black text-emerald-800">حساب Buffer متصل حالياً</span>
              <span class="font-mono font-bold text-emerald-700" dir="ltr">{{ buffer.api_key_masked }}</span>
            </div>
            <p v-if="buffer.account_email" class="text-emerald-700">البريد: {{ buffer.account_email }}</p>
            <p v-if="buffer.last_synced_at" class="text-[11px] text-emerald-600">آخر مزامنة: {{ buffer.last_synced_at }}</p>
          </div>

          <div>
            <label class="mb-1.5 block text-xs font-extrabold text-slate-700">
              {{ buffer.connected ? 'تحديث مفتاح Buffer API Key (اختياري)' : 'مفتاح Buffer API Key *' }}
            </label>
            <input
              v-model="connectForm.api_key"
              type="password"
              dir="ltr"
              placeholder="أدخل Buffer Personal / Organization API Key"
              class="w-full rounded-xl border border-gray-200 px-3.5 py-2.5 text-sm font-mono focus:border-[#10B981] focus:outline-none"
            />
          </div>

          <label class="flex cursor-pointer items-center gap-2 text-xs font-bold text-slate-700">
            <input v-model="connectForm.auto_include_store_url" type="checkbox" class="h-4 w-4 accent-[#10B981]" />
            <span>تضمين رابط المتجر الإلكتروني تلقائياً عند توليد الوصف بالذكاء الاصطناعي</span>
          </label>

          <div class="flex flex-wrap items-center gap-2 pt-2">
            <button
              type="button"
              :disabled="connecting || !connectForm.api_key.trim()"
              class="inline-flex items-center gap-2 rounded-xl bg-[#10B981] px-5 py-2.5 text-xs font-black text-white shadow-xs transition hover:bg-[#059669] disabled:opacity-50"
              @click="connectBuffer"
            >
              <KeyRound class="h-4 w-4" />
              <span>{{ connecting ? 'جاري التحقق والمزامنة...' : 'حفظ المفتاح ومزامنة القنوات' }}</span>
            </button>

            <button
              v-if="buffer.connected"
              type="button"
              class="rounded-xl border border-gray-200 bg-white px-4 py-2.5 text-xs font-bold text-slate-700 hover:bg-slate-50"
              @click="savePreferences"
            >
              حفظ التفضيلات
            </button>

            <button
              v-if="buffer.connected"
              type="button"
              class="rounded-xl bg-rose-50 px-4 py-2.5 text-xs font-black text-rose-600 hover:bg-rose-100"
              @click="disconnectBuffer"
            >
              فصل الربط
            </button>
          </div>

          <!-- Quick Setup Guide -->
          <div class="rounded-xl border border-slate-100 bg-slate-50 p-4 text-xs space-y-2 text-slate-600">
            <p class="font-black text-[#181A1F]">كيف تحصل على Buffer API Key؟</p>
            <ol class="list-decimal space-y-1 pr-4 leading-relaxed">
              <li>سجّل الدخول في حسابك على <strong>Buffer</strong> واربط قنوات متجرك (إنستقرام، فيسبوك، تيك توك، X...).</li>
              <li>افتح إعدادات المطورين / <strong>API Keys</strong> في حساب Buffer وأنشئ مفتاحاً جديداً.</li>
              <li>الصق المفتاح هنا واضغط <strong>«حفظ المفتاح ومزامنة القنوات»</strong> ليتم جلب قنواتك تلقائياً.</li>
            </ol>
          </div>
        </div>

        <!-- Synced Channels Card -->
        <div class="rounded-2xl border border-gray-100 bg-white p-6 space-y-4">
          <div class="flex items-center justify-between">
            <div>
              <h2 class="text-base font-black text-[#181A1F]">القنوات المتزامنة من Buffer</h2>
              <p class="mt-0.5 text-xs text-slate-500">القنوات المتاحة للنشر والجدولة لهذا المتجر.</p>
            </div>
            <button
              v-if="buffer.connected"
              type="button"
              :disabled="syncing"
              class="inline-flex items-center gap-1.5 rounded-xl bg-slate-100 px-3 py-1.5 text-xs font-extrabold text-slate-700 hover:bg-slate-200"
              @click="syncChannels"
            >
              <RefreshCw class="h-3.5 w-3.5" :class="syncing ? 'animate-spin' : ''" />
              <span>تحديث</span>
            </button>
          </div>

          <div v-if="!buffer.channels?.length" class="rounded-xl bg-slate-50 py-10 text-center text-xs font-bold text-slate-400">
            لا توجد قنوات متزامنة حتى الآن.
          </div>

          <div v-else class="space-y-2.5">
            <div
              v-for="ch in buffer.channels"
              :key="ch.id"
              class="flex items-center justify-between gap-3 rounded-xl border border-gray-100 bg-slate-50/60 p-3.5"
            >
              <div class="flex items-center gap-3 min-w-0">
                <span
                  class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl text-xs font-black uppercase"
                  :class="serviceBadgeClass(ch.service)"
                >
                  {{ serviceShortLabel(ch.service) }}
                </span>
                <div class="min-w-0">
                  <p class="truncate text-sm font-black text-[#181A1F]">{{ ch.name }}</p>
                  <p class="truncate text-xs text-slate-500">
                    {{ serviceArabicName(ch.service) }}
                    <span v-if="ch.organization_name"> · {{ ch.organization_name }}</span>
                  </p>
                </div>
              </div>
              <span
                class="rounded-full px-2.5 py-0.5 text-[10px] font-black"
                :class="ch.is_disconnected ? 'bg-rose-100 text-rose-700' : 'bg-emerald-100 text-emerald-700'"
              >
                {{ ch.is_disconnected ? 'غير متصل' : 'جاهز' }}
              </span>
            </div>
          </div>
        </div>
      </div>
    </template>
  </div>
</template>

<script setup lang="ts">
import {
  Send,
  RefreshCw,
  CalendarClock,
  KeyRound,
  Sparkles,
  ImagePlus,
  Check,
  X,
  Trash2,
  MessageSquare,
  ExternalLink,
  Bot,
} from 'lucide-vue-next'

definePageMeta({
  layout: 'company',
  middleware: 'auth',
})

const route = useRoute()
const { request, extractErrorMessage } = useApi()
const toast = useToast()

const activeTab = ref<'compose' | 'posts' | 'comments' | 'connect'>('compose')
const loading = ref(true)
const loadingComments = ref(false)
const connecting = ref(false)
const syncing = ref(false)
const generatingCaption = ref(false)
const uploadingMedia = ref(false)
const submittingPost = ref(false)
const retryingId = ref<number | null>(null)
const aiReplyingCommentId = ref<string | null>(null)
const sendingCommentReplyId = ref<string | null>(null)
const dismissingCommentId = ref<string | null>(null)
const savingAutoReply = ref(false)
const runningAutoReply = ref(false)

const autoReplyForm = reactive({
  auto_reply_comments: false,
  auto_reply_interval_minutes: 30,
  auto_reply_keywords: '',
  auto_reply_n8n_webhook_url: '',
})

const buffer = ref<any>({
  connected: false,
  api_key_masked: null,
  account_email: null,
  organizations: [],
  channels: [],
  auto_include_store_url: true,
  storefront_url: null,
})

const counts = ref<any>({ all: 0, published: 0, queued: 0, scheduled: 0, draft: 0, pending: 0, failed: 0 })
const posts = ref<any[]>([])
const catalogItems = ref<any[]>([])
const postStatusFilter = ref('all')

const comments = ref<any[]>([])
const commentCounts = ref<any>({ all: 0, unreplied: 0, replied: 0, dismissed: 0 })
const commentStatusFilter = ref('all')
const commentChannelFilter = ref('')
const commentReplyDrafts = reactive<Record<string, string>>({})
const commentProductMap = reactive<Record<string, number | null>>({})

const commentFilterTabs = [
  { key: 'all', label: 'الكل' },
  { key: 'unreplied', label: 'بحاجة لرد' },
  { key: 'replied', label: 'تم الرد' },
  { key: 'dismissed', label: 'مغلق' },
]

const commentStatusLabel = (status: string) => ({
  unreplied: 'بحاجة لرد',
  replied: 'تم الرد',
  replying: 'جاري الإرسال',
  dismissed: 'مغلق',
}[status] || status)

const commentStatusClass = (status: string) => ({
  unreplied: 'bg-rose-100 text-rose-700',
  replied: 'bg-emerald-100 text-emerald-700',
  replying: 'bg-sky-100 text-sky-700',
  dismissed: 'bg-slate-200 text-slate-600',
}[status] || 'bg-slate-100 text-slate-600')

const connectForm = reactive({
  api_key: '',
  auto_include_store_url: true,
})

const composeForm = reactive({
  channel_ids: [] as string[],
  post_type: 'post' as 'post' | 'carousel' | 'story' | 'reel',
  catalog_item_id: null as number | null,
  text: '',
  media_urls: [] as string[],
  scheduling_mode: 'addToQueue' as 'addToQueue' | 'shareNow' | 'customScheduled' | 'saveToDraft',
  scheduled_at: '',
  tiktok_title: '',
  tiktok_scheduling_type: 'automatic' as 'automatic' | 'notification',
  tiktok_photo_to_video: true,
  tiktok_is_ai_generated: false,
  tiktok_is_brand_organic: false,
})

const instagramPostTypes = [
  { key: 'post' as const, label: 'بوست صورة' },
  { key: 'carousel' as const, label: 'ألبوم صور' },
  { key: 'story' as const, label: 'ستوري (Story)' },
  { key: 'reel' as const, label: 'ريلز (Reel)' },
]

const hasSelectedInstagram = computed(() =>
  (buffer.value.channels || []).some(
    (c: any) => composeForm.channel_ids.includes(c.id) && String(c.service || '').toLowerCase() === 'instagram'
  )
)

const hasSelectedTikTok = computed(() =>
  (buffer.value.channels || []).some(
    (c: any) => composeForm.channel_ids.includes(c.id) && String(c.service || '').toLowerCase() === 'tiktok'
  )
)

const isVideoUrl = (url?: string) => /\.(mp4|mov|webm)(\?.*)?$/i.test(String(url || ''))

const instagramPostTypeHint = computed(() => ({
  post: 'صورة واحدة في الخلاصة (Feed)',
  carousel: 'أرفق صورتين أو أكثر للنشر كألبوم',
  story: 'يظهر في الستوري لمدة 24 ساعة',
  reel: 'أرفق فيديو MP4/MOV للنشر كريلز',
}[composeForm.post_type] || ''))

const postTypeLabel = (pt: string) => ({
  post: 'بوست صورة',
  carousel: 'ألبوم صور',
  story: 'ستوري (Story)',
  reel: 'ريلز (Reel)',
}[pt] || pt)

const aiOptions = reactive({
  tone: 'engaging',
  topic: '',
  include_store_url: true,
})

const newMediaUrl = ref('')
let pollTimer: ReturnType<typeof setInterval> | null = null

const schedulingModes = [
  { key: 'addToQueue' as const, label: 'إضافة لطابور Buffer التلقائي', desc: 'يُنشر في أقرب موعد متاح حسب جدولك في Buffer' },
  { key: 'shareNow' as const, label: 'نشر فوري الآن', desc: 'يُرسل للنشر المباشر فوراً على القنوات المختارة' },
  { key: 'customScheduled' as const, label: 'جدولة بتاريخ ووقت محدد', desc: 'اختر اليوم والساعة بالضبط لإطلاق المنشور' },
  { key: 'saveToDraft' as const, label: 'حفظ كمسودة في Buffer', desc: 'يُحفظ كمسودة لمراجعته لاحقاً داخل Buffer' },
]

const postFilterTabs = [
  { key: 'all', label: 'الكل' },
  { key: 'published', label: 'منشور' },
  { key: 'queued', label: 'في الطابور' },
  { key: 'scheduled', label: 'مجدول' },
  { key: 'draft', label: 'مسودة' },
  { key: 'failed', label: 'فشل' },
]

const serviceShortLabel = (svc?: string) => ({
  instagram: 'IG',
  facebook: 'FB',
  twitter: 'X',
  x: 'X',
  tiktok: 'TT',
  linkedin: 'IN',
  threads: 'TH',
  pinterest: 'PI',
  youtube: 'YT',
}[String(svc || '').toLowerCase()] || 'BF')

const serviceArabicName = (svc?: string) => ({
  instagram: 'إنستقرام',
  facebook: 'فيسبوك',
  twitter: 'منصة X',
  x: 'منصة X',
  tiktok: 'تيك توك',
  linkedin: 'لينكدإن',
  threads: 'ثريدز',
  pinterest: 'بنترست',
  youtube: 'يوتيوب',
}[String(svc || '').toLowerCase()] || (svc || 'قناة تواصل'))

const serviceBadgeClass = (svc?: string) => ({
  instagram: 'bg-pink-100 text-pink-700',
  facebook: 'bg-blue-100 text-blue-700',
  twitter: 'bg-slate-900 text-white',
  x: 'bg-slate-900 text-white',
  tiktok: 'bg-zinc-900 text-white',
  linkedin: 'bg-sky-100 text-sky-700',
  threads: 'bg-slate-200 text-slate-800',
  pinterest: 'bg-rose-100 text-rose-700',
}[String(svc || '').toLowerCase()] || 'bg-emerald-100 text-emerald-700')

const postStatusLabel = (status: string) => ({
  pending: 'جاري الإرسال...',
  queued: 'في طابور Buffer',
  scheduled: 'مجدول',
  draft: 'مسودة',
  published: 'تم النشر',
  failed: 'فشل النشر',
}[status] || status)

const postStatusClass = (status: string) => ({
  pending: 'bg-sky-100 text-sky-700',
  queued: 'bg-indigo-100 text-indigo-700',
  scheduled: 'bg-amber-100 text-amber-800',
  draft: 'bg-slate-200 text-slate-700',
  published: 'bg-emerald-100 text-emerald-700',
  failed: 'bg-rose-100 text-rose-700',
}[status] || 'bg-slate-100 text-slate-600')

const loadData = async (silent = false) => {
  if (!silent) loading.value = true
  try {
    const res = await request<any>(`/company/buffer?status=${encodeURIComponent(postStatusFilter.value)}`)
    buffer.value = res.buffer || buffer.value
    counts.value = res.counts || counts.value
    posts.value = res.posts || []
    catalogItems.value = res.catalog_items || []
    connectForm.auto_include_store_url = Boolean(buffer.value.auto_include_store_url ?? true)
    aiOptions.include_store_url = connectForm.auto_include_store_url
    autoReplyForm.auto_reply_comments = Boolean(buffer.value.auto_reply_comments ?? false)
    autoReplyForm.auto_reply_interval_minutes = Number(buffer.value.auto_reply_interval_minutes ?? 30)
    autoReplyForm.auto_reply_keywords = String(buffer.value.auto_reply_keywords ?? '')
    autoReplyForm.auto_reply_n8n_webhook_url = String(buffer.value.auto_reply_n8n_webhook_url ?? '')

    // Pre-select product from ?product= query param when coming from Catalog page
    const qProduct = Number(route.query.product || 0)
    if (qProduct > 0 && composeForm.catalog_item_id !== qProduct && catalogItems.value.some((i: any) => i.id === qProduct)) {
      composeForm.catalog_item_id = qProduct
      onSelectProduct()
    }

    // Auto-select all channels if none selected yet
    if (!composeForm.channel_ids.length && buffer.value.channels?.length) {
      composeForm.channel_ids = buffer.value.channels
        .filter((c: any) => !c.is_disconnected)
        .map((c: any) => c.id)
    }

    syncPendingPoll()
  } catch (err: any) {
    if (!silent) toast.error('تعذر تحميل بيانات Buffer', extractErrorMessage(err))
  } finally {
    if (!silent) loading.value = false
  }
}

const syncPendingPoll = () => {
  if ((counts.value.pending || 0) > 0) {
    if (!pollTimer) {
      pollTimer = setInterval(() => loadData(true), 4000)
    }
  } else if (pollTimer) {
    clearInterval(pollTimer)
    pollTimer = null
  }
}

const toggleChannel = (id: string) => {
  const idx = composeForm.channel_ids.indexOf(id)
  if (idx >= 0) composeForm.channel_ids.splice(idx, 1)
  else composeForm.channel_ids.push(id)
}

const toggleAllChannels = () => {
  const all = (buffer.value.channels || []).map((c: any) => c.id)
  composeForm.channel_ids = composeForm.channel_ids.length === all.length ? [] : all
}

const onSelectProduct = () => {
  const item = catalogItems.value.find((i: any) => i.id === composeForm.catalog_item_id)
  if (!item) return
  const imgs: string[] = []
  if (item.image_url) imgs.push(item.image_url)
  if (Array.isArray(item.gallery_urls)) {
    for (const g of item.gallery_urls) {
      if (g && !imgs.includes(g)) imgs.push(g)
    }
  }
  composeForm.media_urls = imgs.slice(0, 6)
}

const addMediaUrl = () => {
  const u = newMediaUrl.value.trim()
  if (!u) return
  if (!composeForm.media_urls.includes(u)) {
    composeForm.media_urls.push(u)
  }
  newMediaUrl.value = ''
}

const onUploadMedia = async (e: Event) => {
  const input = e.target as HTMLInputElement
  const selectedFiles = Array.from(input.files || [])
  if (!selectedFiles.length) return
  uploadingMedia.value = true
  try {
    for (const file of selectedFiles) {
      const fd = new FormData()
      fd.append('file', file)
      const res = await request<any>('/company/buffer/upload-media', { method: 'POST', body: fd })
      if (res.url) {
        composeForm.media_urls.push(res.url)
      }
    }
    toast.success(selectedFiles.length > 1 ? `تم رفع ${selectedFiles.length} ملفات بنجاح` : 'تم رفع الملف وإرفاقه بالمنشور')
  } catch (err: any) {
    toast.error('تعذر رفع الملف', extractErrorMessage(err))
  } finally {
    uploadingMedia.value = false
    input.value = ''
  }
}

const generateAiCaption = async () => {
  generatingCaption.value = true
  try {
    const firstChannel = (buffer.value.channels || []).find((c: any) => composeForm.channel_ids.includes(c.id))
    const res = await request<any>('/company/buffer/generate-caption', {
      method: 'POST',
      body: {
        catalog_item_id: composeForm.catalog_item_id,
        platform: firstChannel?.service || 'general',
        tone: aiOptions.tone,
        topic: aiOptions.topic,
        include_store_url: aiOptions.include_store_url,
      },
    })
    if (res.caption) {
      composeForm.text = res.caption
      toast.success('تم توليد النص التسويقي بنجاح')
    }
  } catch (err: any) {
    toast.error('تعذر توليد الوصف', extractErrorMessage(err))
  } finally {
    generatingCaption.value = false
  }
}

const submitPost = async () => {
  submittingPost.value = true
  try {
    const res = await request<any>('/company/buffer/posts', {
      method: 'POST',
      body: {
        channel_ids: composeForm.channel_ids,
        post_type: composeForm.post_type,
        catalog_item_id: composeForm.catalog_item_id,
        text: composeForm.text,
        media_urls: composeForm.media_urls,
        scheduling_mode: composeForm.scheduling_mode,
        scheduled_at: composeForm.scheduling_mode === 'customScheduled' ? composeForm.scheduled_at : null,
        tiktok_title: hasSelectedTikTok.value ? composeForm.tiktok_title.trim() || null : null,
        tiktok_scheduling_type: hasSelectedTikTok.value ? composeForm.tiktok_scheduling_type : null,
        tiktok_photo_to_video: hasSelectedTikTok.value ? composeForm.tiktok_photo_to_video : false,
        tiktok_is_ai_generated: hasSelectedTikTok.value ? composeForm.tiktok_is_ai_generated : false,
        tiktok_is_brand_organic: hasSelectedTikTok.value ? composeForm.tiktok_is_brand_organic : false,
      },
    })
    toast.success(res.message)
    composeForm.text = ''
    composeForm.media_urls = []
    composeForm.catalog_item_id = null
    composeForm.tiktok_title = ''
    activeTab.value = 'posts'
    await loadData()
  } catch (err: any) {
    toast.error('تعذر إرسال المنشور', extractErrorMessage(err))
    await loadData(true)
  } finally {
    submittingPost.value = false
  }
}

const connectBuffer = async () => {
  connecting.value = true
  try {
    const res = await request<any>('/company/buffer/connect', {
      method: 'POST',
      body: {
        api_key: connectForm.api_key,
        auto_include_store_url: connectForm.auto_include_store_url,
      },
    })
    toast.success(res.message)
    connectForm.api_key = ''
    await loadData()
    if (buffer.value.connected) activeTab.value = 'compose'
  } catch (err: any) {
    toast.error('تعذر ربط Buffer', extractErrorMessage(err))
  } finally {
    connecting.value = false
  }
}

const syncChannels = async () => {
  syncing.value = true
  try {
    const res = await request<any>('/company/buffer/sync', { method: 'POST' })
    toast.success(res.message)
    await loadData()
  } catch (err: any) {
    toast.error('تعذرت مزامنة القنوات', extractErrorMessage(err))
  } finally {
    syncing.value = false
  }
}

const savePreferences = async () => {
  try {
    const res = await request<any>('/company/buffer/settings', {
      method: 'PUT',
      body: { auto_include_store_url: connectForm.auto_include_store_url },
    })
    toast.success(res.message)
    buffer.value = res.buffer || buffer.value
  } catch (err: any) {
    toast.error('تعذر حفظ التفضيلات', extractErrorMessage(err))
  }
}

const disconnectBuffer = async () => {
  try {
    const res = await request<any>('/company/buffer/disconnect', { method: 'POST' })
    toast.success(res.message)
    composeForm.channel_ids = []
    await loadData()
  } catch (err: any) {
    toast.error('تعذر فصل الربط', extractErrorMessage(err))
  }
}

const retryPost = async (id: number) => {
  retryingId.value = id
  try {
    const res = await request<any>(`/company/buffer/posts/${id}/retry`, { method: 'POST' })
    toast.success(res.message)
    await loadData()
  } catch (err: any) {
    toast.error('فشلت إعادة المحاولة', extractErrorMessage(err))
    await loadData(true)
  } finally {
    retryingId.value = null
  }
}

const deletePost = async (id: number) => {
  try {
    const res = await request<any>(`/company/buffer/posts/${id}`, { method: 'DELETE' })
    toast.success(res.message)
    await loadData()
  } catch (err: any) {
    toast.error('تعذر الحذف', extractErrorMessage(err))
  }
}

const loadComments = async (silent = false) => {
  if (!buffer.value.connected) return
  if (!silent) loadingComments.value = true
  try {
    const params = new URLSearchParams()
    if (commentStatusFilter.value) params.set('status', commentStatusFilter.value)
    if (commentChannelFilter.value) params.set('channel_id', commentChannelFilter.value)
    const res = await request<any>(`/company/buffer/comments?${params.toString()}`)
    comments.value = res.comments || []
    commentCounts.value = res.counts || commentCounts.value
    for (const c of comments.value) {
      if (!(c.id in commentProductMap)) {
        commentProductMap[c.id] = c.catalog_item_id || null
      }
      if (!(c.id in commentReplyDrafts)) {
        commentReplyDrafts[c.id] = ''
      }
    }
  } catch (err: any) {
    if (!silent) toast.error('تعذر جلب التعليقات', extractErrorMessage(err))
  } finally {
    if (!silent) loadingComments.value = false
  }
}

const generateCommentReply = async (c: any) => {
  aiReplyingCommentId.value = c.id
  try {
    const res = await request<any>('/company/buffer/comments/ai-reply', {
      method: 'POST',
      body: {
        comment_text: c.text,
        author_name: c.author_name,
        platform: c.channel_service,
        post_text: c.post_text || '',
        catalog_item_id: commentProductMap[c.id] || null,
        include_store_url: true,
      },
    })
    if (res.reply) {
      commentReplyDrafts[c.id] = res.reply
      toast.success('تم توليد الرد المقترح بنجاح')
    }
  } catch (err: any) {
    toast.error('تعذر توليد الرد', extractErrorMessage(err))
  } finally {
    aiReplyingCommentId.value = null
  }
}

const sendCommentReply = async (c: any) => {
  const text = (commentReplyDrafts[c.id] || '').trim()
  if (!text) return
  sendingCommentReplyId.value = c.id
  try {
    const res = await request<any>('/company/buffer/comments/reply', {
      method: 'POST',
      body: {
        engagement_id: c.id,
        text,
      },
    })
    toast.success(res.message || 'تم إرسال الرد بنجاح')
    commentReplyDrafts[c.id] = ''
    await loadComments(true)
  } catch (err: any) {
    toast.error('تعذر إرسال الرد', extractErrorMessage(err))
  } finally {
    sendingCommentReplyId.value = null
  }
}

const toggleDismissComment = async (c: any, undismiss: boolean) => {
  dismissingCommentId.value = c.id
  try {
    const res = await request<any>('/company/buffer/comments/dismiss', {
      method: 'POST',
      body: {
        engagement_id: c.id,
        undismiss,
      },
    })
    toast.success(res.message)
    await loadComments(true)
  } catch (err: any) {
    toast.error('تعذر تحديث حالة التعليق', extractErrorMessage(err))
  } finally {
    dismissingCommentId.value = null
  }
}

const saveAutoReplySettings = async () => {
  savingAutoReply.value = true
  try {
    const res = await request<any>('/company/buffer/settings', {
      method: 'PUT',
      body: {
        auto_reply_comments: autoReplyForm.auto_reply_comments,
        auto_reply_interval_minutes: autoReplyForm.auto_reply_interval_minutes,
        auto_reply_keywords: autoReplyForm.auto_reply_keywords,
        auto_reply_n8n_webhook_url: autoReplyForm.auto_reply_n8n_webhook_url.trim() || null,
      },
    })
    toast.success(res.message)
    if (res.buffer) {
      buffer.value = res.buffer
      autoReplyForm.auto_reply_comments = Boolean(res.buffer.auto_reply_comments ?? false)
      autoReplyForm.auto_reply_interval_minutes = Number(res.buffer.auto_reply_interval_minutes ?? 30)
      autoReplyForm.auto_reply_keywords = String(res.buffer.auto_reply_keywords ?? '')
      autoReplyForm.auto_reply_n8n_webhook_url = String(res.buffer.auto_reply_n8n_webhook_url ?? '')
    }
  } catch (err: any) {
    toast.error('تعذر حفظ الإعدادات', extractErrorMessage(err))
  } finally {
    savingAutoReply.value = false
  }
}

const runAutoReplyNow = async () => {
  runningAutoReply.value = true
  try {
    const res = await request<any>('/company/buffer/comments/run-auto-reply', { method: 'POST' })
    toast.success(res.message)
    if (res.buffer) buffer.value = res.buffer
    await loadComments(true)
  } catch (err: any) {
    toast.error('تعذر تشغيل الرد التلقائي', extractErrorMessage(err))
  } finally {
    runningAutoReply.value = false
  }
}

onMounted(async () => {
  await loadData()
  if (buffer.value.connected) {
    loadComments(true)
  }
})

onBeforeUnmount(() => {
  if (pollTimer) clearInterval(pollTimer)
})
</script>
