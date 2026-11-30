<template>
  <div class="space-y-5">
    <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
      <div>
        <h1 class="text-2xl font-black text-[#181A1F] sm:text-[28px]">متجر إنستقرام والرد الآلي</h1>
        <p class="mt-1 text-xs font-medium text-slate-500 sm:text-sm">
          إدارة الربط الرسمي، النشر والجدولة مع ربط المنتجات، أتمتة التعليقات والستوري، وتحليلات المبيعات.
        </p>
      </div>
      <UiStatusBadge
        :label="state.connection_status === 'connected' ? 'متصل' : 'غير متصل'"
        :tone="state.connection_status === 'connected' ? 'emerald' : 'rose'"
        dot
      />
    </div>

    <!-- Top Switcher Tabs -->
    <div class="rounded-2xl border border-gray-100 bg-white px-5 pt-3">
      <div class="flex items-center gap-6 overflow-x-auto text-xs font-bold sm:text-sm">
        <button
          type="button"
          class="flex shrink-0 items-center gap-2 border-b-2 pb-3 transition"
          :class="activeTab === 'connect' ? 'border-[#10B981] text-[#181A1F]' : 'border-transparent text-slate-400 hover:text-slate-700'"
          @click="activeTab = 'connect'"
        >
          <Instagram class="h-4 w-4" />
          <span>الربط وأتمتة التعليقات</span>
        </button>

        <button
          type="button"
          class="flex shrink-0 items-center gap-2 border-b-2 pb-3 transition"
          :class="activeTab === 'posts' ? 'border-[#10B981] text-[#181A1F]' : 'border-transparent text-slate-400 hover:text-slate-700'"
          @click="activeTab = 'posts'; loadPosts()"
        >
          <CalendarPlus class="h-4 w-4" />
          <span>نشر وجدولة المنشورات والستوري</span>
          <span class="rounded-full bg-emerald-50 px-2 py-0.5 text-[11px] font-black text-emerald-700">{{ posts.length }}</span>
        </button>

        <button
          type="button"
          class="flex shrink-0 items-center gap-2 border-b-2 pb-3 transition"
          :class="activeTab === 'analytics' ? 'border-[#10B981] text-[#181A1F]' : 'border-transparent text-slate-400 hover:text-slate-700'"
          @click="activeTab = 'analytics'; loadAnalytics()"
        >
          <BarChart3 class="h-4 w-4" />
          <span>تحليلات المبيعات لكل منشور</span>
        </button>
      </div>
    </div>

    <div v-if="loading" class="rounded-2xl border border-gray-100 bg-white p-10 text-center text-sm font-bold text-slate-400">
      جاري تحميل إعدادات انستقرام...
    </div>

    <!-- ==================== TAB 1: CONNECTION & COMMENTS ==================== -->
    <div v-else-if="activeTab === 'connect'" class="grid grid-cols-1 gap-5 lg:grid-cols-2">
      <div class="rounded-2xl border border-gray-100 bg-white p-6 space-y-4">
        <div class="flex items-center justify-between">
          <h3 class="text-base font-black text-[#181A1F]">بيانات الربط الرسمي (Meta Graph API)</h3>
          <a
            v-if="state.is_oauth_configured && state.oauth_url"
            :href="state.oauth_url"
            class="rounded-xl bg-[#10B981] px-3.5 py-2 text-xs font-black text-white hover:bg-[#059669]"
          >
            ربط بنقرة واحدة (OAuth)
          </a>
        </div>

        <div class="rounded-xl bg-slate-50 p-3 text-xs space-y-1">
          <p class="font-bold text-slate-500">Webhook URL:</p>
          <p class="font-mono font-bold text-[#181A1F] break-all" dir="ltr">{{ state.webhook_url }}</p>
          <p class="pt-1 font-bold text-slate-500">Verify Token:</p>
          <p class="font-mono font-bold text-[#181A1F]" dir="ltr">{{ state.instagram_verify_token }}</p>
        </div>

        <div class="space-y-3">
          <div>
            <label class="mb-1 block text-xs font-extrabold text-slate-700">Instagram Account ID</label>
            <input v-model="credForm.instagram_account_id" type="text" dir="ltr" class="w-full rounded-xl border border-gray-200 px-3 py-2.5 text-sm" />
          </div>
          <div>
            <label class="mb-1 block text-xs font-extrabold text-slate-700">اسم المستخدم (@username)</label>
            <input v-model="credForm.instagram_username" type="text" dir="ltr" class="w-full rounded-xl border border-gray-200 px-3 py-2.5 text-sm" />
          </div>
          <div>
            <label class="mb-1 block text-xs font-extrabold text-slate-700">Access Token (يشمل instagram_content_publish)</label>
            <input v-model="credForm.instagram_access_token" type="password" dir="ltr" class="w-full rounded-xl border border-gray-200 px-3 py-2.5 text-sm" />
          </div>
        </div>

        <div class="flex flex-wrap gap-2">
          <button type="button" class="rounded-xl bg-[#10B981] px-4 py-2.5 text-xs font-black text-white" @click="saveCredentials">
            حفظ وفحص الربط
          </button>
          <button v-if="state.connection_status === 'connected'" type="button" class="rounded-xl bg-rose-50 px-4 py-2.5 text-xs font-bold text-rose-600" @click="disconnect">
            فصل الحساب
          </button>
          <button
            v-if="state.connection_status === 'connected'"
            type="button"
            :disabled="resubscribing"
            class="inline-flex items-center gap-1.5 rounded-xl bg-blue-50 px-4 py-2.5 text-xs font-bold text-blue-700 hover:bg-blue-100 disabled:opacity-60"
            @click="resubscribeWebhook"
          >
            <span>{{ resubscribing ? 'جاري التجديد...' : '🔁 تجديد اشتراك Webhook' }}</span>
          </button>
        </div>
      </div>

      <div class="space-y-5">
        <div class="rounded-2xl border border-gray-100 bg-white p-6 space-y-4">
          <h3 class="text-base font-black text-[#181A1F]">أتمتة التعليقات (Comment-to-DM الذكي)</h3>
          <label class="flex items-center justify-between rounded-xl border border-gray-200 p-3 cursor-pointer">
            <span class="text-xs font-extrabold text-[#181A1F]">تفعيل الرد التلقائي على التعليقات في الخاص</span>
            <input v-model="commentForm.comment_reply_enabled" type="checkbox" class="h-5 w-5 accent-[#10B981]" />
          </label>
          <div>
            <label class="mb-1 block text-xs font-extrabold text-slate-700">كلمات مفتاحية للتشغيل (اختياري)</label>
            <input v-model="commentForm.comment_keywords" type="text" placeholder="السعر، بكم، التفاصيل، طلب" class="w-full rounded-xl border border-gray-200 px-3 py-2.5 text-sm" />
          </div>
          <div>
            <label class="mb-1 block text-xs font-extrabold text-slate-700">صيغ الرد العام أسفل التعليق (اكتب كل صيغة في سطر للتنويع الآمن)</label>
            <textarea
              v-model="commentForm.comment_public_reply"
              rows="3"
              placeholder="تم إرسال السعر والتفاصيل على الخاص 📩&#10;راجع رسائلك الخاصة، تم الرد بجميع التفاصيل 💌"
              class="w-full rounded-xl border border-gray-200 px-3 py-2 text-xs"
            ></textarea>
          </div>
          <button type="button" class="rounded-xl bg-[#1F2227] px-4 py-2 text-xs font-bold text-white" @click="saveComments">
            حفظ إعدادات التعليقات
          </button>
        </div>

        <div class="rounded-2xl border border-gray-100 bg-white p-6 space-y-3">
          <h3 class="text-base font-black text-[#181A1F]">محاكاة رد انستقرام</h3>
          <input v-model="simMsg" type="text" class="w-full rounded-xl border border-gray-200 px-3 py-2.5 text-sm" />
          <button type="button" class="rounded-xl bg-[#10B981] px-4 py-2 text-xs font-black text-white" @click="simulate">
            اختبار الرد
          </button>
          <div v-if="simReply" class="rounded-xl bg-slate-50 p-3 text-xs whitespace-pre-wrap text-[#181A1F]">{{ simReply }}</div>
        </div>
      </div>
    </div>

    <!-- ==================== TAB 2: PUBLISHING & SCHEDULING ==================== -->
    <div v-else-if="activeTab === 'posts'" class="space-y-5">
      <div class="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-gray-100 bg-white p-4 sm:p-5">
        <div class="flex items-center gap-3">
          <div class="rounded-xl bg-emerald-50 px-3.5 py-2 text-xs">
            <span class="font-bold text-slate-600">الاستهلاك اليومي المسموح (Meta API): </span>
            <span class="font-black text-emerald-700">{{ postsMeta.published_last_24h }} / {{ postsMeta.daily_limit }} منشور</span>
          </div>
        </div>
        <div class="flex flex-wrap items-center gap-2">
          <button
            type="button"
            :disabled="importing"
            class="inline-flex items-center gap-1.5 rounded-xl border border-gray-200 bg-white px-3.5 py-2 text-xs font-extrabold text-slate-700 hover:bg-slate-50 disabled:opacity-60"
            @click="importPosts"
          >
            <DownloadCloud class="h-4 w-4 text-emerald-600" />
            <span>{{ importing ? 'جاري الاستيراد...' : 'استيراد منشورات الحساب الحالية' }}</span>
          </button>
          <button
            type="button"
            class="inline-flex items-center gap-1.5 rounded-xl bg-[#10B981] px-4 py-2 text-xs font-black text-white hover:bg-[#059669]"
            @click="openNewPostModal"
          >
            <Plus class="h-4 w-4" />
            <span>منشور / ستوري جديد</span>
          </button>
        </div>
      </div>

      <div class="overflow-hidden rounded-2xl border border-gray-100 bg-white">
        <div v-if="!posts.length" class="p-10 text-center text-sm font-bold text-slate-400">
          لا توجد منشورات بعد. أضف منشوراً من منتجات الكتالوج أو استورد منشورات حسابك لربطها بالمنتجات.
        </div>
        <div v-else class="overflow-x-auto">
          <table class="w-full min-w-[820px] text-start text-sm">
            <thead class="border-b border-gray-100 bg-slate-50/70 text-xs font-extrabold text-slate-500">
              <tr>
                <th class="px-4 py-3.5 text-start">المنشور / النوع</th>
                <th class="px-4 py-3.5 text-start">المنتج المرتبط في الكتالوج</th>
                <th class="px-4 py-3.5 text-start">التفاعل والطلبات</th>
                <th class="px-4 py-3.5 text-start">الحالة</th>
                <th class="px-4 py-3.5 text-end">الإجراءات</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
              <tr v-for="p in posts" :key="p.id" class="transition hover:bg-slate-50/50">
                <td class="px-4 py-3.5">
                  <div class="flex items-center gap-3">
                    <img
                      v-if="p.media_urls?.[0]"
                      :src="p.media_urls[0]"
                      alt=""
                      class="h-12 w-12 shrink-0 rounded-xl border border-gray-200 object-cover"
                    />
                    <div class="min-w-0 max-w-xs">
                      <span class="rounded bg-slate-100 px-2 py-0.5 text-[10px] font-black text-slate-600">
                        {{ p.post_type === 'carousel' ? 'ألبوم صور' : (p.post_type === 'story' ? 'ستوري' : 'بوست') }}
                      </span>
                      <p class="mt-1 truncate text-xs font-bold text-[#181A1F]">{{ p.caption || 'بدون وصف نصي' }}</p>
                      <p v-if="p.scheduled_at && p.status === 'scheduled'" class="text-[11px] text-sky-700 font-bold">مجدول: {{ p.scheduled_at }}</p>
                      <p v-if="p.error_message" class="text-[11px] text-rose-600 truncate">{{ p.error_message }}</p>
                    </div>
                  </div>
                </td>

                <td class="px-4 py-3.5">
                  <select
                    :value="p.catalog_item_id || ''"
                    class="rounded-xl border border-gray-200 bg-white px-2.5 py-1.5 text-xs font-bold text-slate-700"
                    @change="linkProduct(p, ($event.target as HTMLSelectElement).value)"
                  >
                    <option value="">— غير مرتبط بمنتج —</option>
                    <option v-for="c in catalogItems" :key="c.id" :value="c.id">
                      {{ c.name }} ({{ c.price }} {{ c.currency }})
                    </option>
                  </select>
                </td>

                <td class="px-4 py-3.5 text-xs">
                  <div class="flex flex-wrap gap-1.5 font-bold">
                    <span class="rounded bg-slate-100 px-2 py-0.5 text-slate-600">💬 {{ p.comments_count }}</span>
                    <span class="rounded bg-sky-50 px-2 py-0.5 text-sky-700">📩 {{ p.dm_inquiries_count }}</span>
                    <span class="rounded bg-emerald-50 px-2 py-0.5 text-emerald-700">🛒 {{ p.orders_count }}</span>
                  </div>
                </td>

                <td class="px-4 py-3.5">
                  <UiStatusBadge
                    :label="p.status_label || p.status"
                    :tone="p.status === 'published' ? 'emerald' : (p.status === 'failed' ? 'rose' : 'slate')"
                    dot
                  />
                </td>

                <td class="px-4 py-3.5">
                  <div class="flex items-center justify-end gap-1.5">
                    <a
                      v-if="p.permalink"
                      :href="p.permalink"
                      target="_blank"
                      class="rounded-lg border border-gray-200 px-2.5 py-1 text-xs font-bold text-slate-700 hover:bg-slate-50"
                    >
                      عرض
                    </a>
                    <button
                      v-if="p.status !== 'published'"
                      type="button"
                      class="rounded-lg bg-[#10B981] px-2.5 py-1 text-xs font-black text-white hover:bg-[#059669]"
                      @click="publishNow(p)"
                    >
                      نشر الآن
                    </button>
                    <button
                      type="button"
                      class="rounded-lg bg-rose-50 p-1.5 text-rose-600 hover:bg-rose-100"
                      @click="deletePost(p)"
                    >
                      <Trash2 class="h-4 w-4" />
                    </button>
                  </div>
                </td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>
    </div>

    <!-- ==================== TAB 3: POST-TO-ORDER ANALYTICS ==================== -->
    <div v-else class="space-y-5">
      <div class="grid grid-cols-2 gap-4 sm:grid-cols-4">
        <div class="rounded-2xl border border-gray-100 bg-white p-4">
          <p class="text-xs font-bold text-slate-400">إجمالي الطلبات من إنستقرام</p>
          <p class="mt-1 text-2xl font-black text-[#10B981]">{{ analytics.summary?.total_orders ?? 0 }}</p>
        </div>
        <div class="rounded-2xl border border-gray-100 bg-white p-4">
          <p class="text-xs font-bold text-slate-400">إجمالي المبيعات التقديرية</p>
          <p class="mt-1 text-2xl font-black text-[#181A1F]">{{ analytics.summary?.total_revenue ?? 0 }}</p>
        </div>
        <div class="rounded-2xl border border-gray-100 bg-white p-4">
          <p class="text-xs font-bold text-slate-400">التعليقات والاستفسارات</p>
          <p class="mt-1 text-2xl font-black text-sky-700">
            {{ (analytics.summary?.total_comments ?? 0) + (analytics.summary?.total_dm_inquiries ?? 0) }}
          </p>
        </div>
        <div class="rounded-2xl border border-gray-100 bg-white p-4">
          <p class="text-xs font-bold text-slate-400">معدل التحويل لطلب</p>
          <p class="mt-1 text-2xl font-black text-[#181A1F]">{{ analytics.summary?.conversion_rate ?? 0 }}%</p>
        </div>
      </div>

      <div class="overflow-hidden rounded-2xl border border-gray-100 bg-white">
        <div class="border-b border-gray-100 px-5 py-4">
          <h3 class="text-sm font-black text-[#181A1F]">أداء المنشورات وتحويلها إلى مبيعات</h3>
        </div>
        <div v-if="!analytics.top_posts?.length" class="p-10 text-center text-sm font-bold text-slate-400">
          لا توجد بيانات تحليلات بعد.
        </div>
        <div v-else class="overflow-x-auto">
          <table class="w-full min-w-[700px] text-start text-sm">
            <thead class="border-b border-gray-100 bg-slate-50/70 text-xs font-extrabold text-slate-500">
              <tr>
                <th class="px-4 py-3 text-start">المنتج / المنشور</th>
                <th class="px-4 py-3 text-center">تعليقات</th>
                <th class="px-4 py-3 text-center">استفسارات الخاص</th>
                <th class="px-4 py-3 text-center">الطلبات</th>
                <th class="px-4 py-3 text-center">الإيرادات</th>
                <th class="px-4 py-3 text-center">نسبة التحويل</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
              <tr v-for="tp in analytics.top_posts" :key="tp.id">
                <td class="px-4 py-3">
                  <p class="font-black text-[#181A1F]">{{ tp.catalog_item?.name || 'منشور عام' }}</p>
                  <p class="max-w-xs truncate text-xs text-slate-500">{{ tp.caption || tp.post_type }}</p>
                </td>
                <td class="px-4 py-3 text-center font-bold">{{ tp.comments_count }}</td>
                <td class="px-4 py-3 text-center font-bold text-sky-700">{{ tp.dm_inquiries_count }}</td>
                <td class="px-4 py-3 text-center font-black text-emerald-700">{{ tp.orders_count }}</td>
                <td class="px-4 py-3 text-center font-black">{{ tp.orders_revenue }}</td>
                <td class="px-4 py-3 text-center font-bold">{{ tp.conversion_rate }}%</td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>
    </div>

    <!-- New Post / Story Modal -->
    <UiModalDialog
      :open="postModalOpen"
      title="نشر أو جدولة منتج على إنستقرام"
      @close="postModalOpen = false"
    >
      <div class="space-y-4">
        <div>
          <label class="mb-1 block text-xs font-extrabold text-slate-700">ربط بمنتج من الكتالوج</label>
          <select v-model="newPost.catalog_item_id" class="w-full rounded-xl border border-gray-200 px-3 py-2 text-xs font-bold" @change="onSelectCatalogForPost">
            <option value="">— بدون ربط بمنتج —</option>
            <option v-for="c in catalogItems" :key="c.id" :value="c.id">{{ c.name }} ({{ c.price }} {{ c.currency }})</option>
          </select>
        </div>

        <div class="grid grid-cols-3 gap-2">
          <button
            v-for="pt in ([{ key: 'feed', label: 'بوست صورة' }, { key: 'carousel', label: 'ألبوم صور' }, { key: 'story', label: 'ستوري' }] as const)"
            :key="pt.key"
            type="button"
            class="rounded-xl border px-3 py-2 text-xs font-black"
            :class="newPost.post_type === pt.key ? 'border-[#10B981] bg-emerald-50 text-emerald-800' : 'border-gray-200 text-slate-600'"
            @click="newPost.post_type = pt.key"
          >
            {{ pt.label }}
          </button>
        </div>

        <div>
          <label class="mb-1 block text-xs font-extrabold text-slate-700">روابط الصور HTTPS (رابط في كل سطر)</label>
          <textarea v-model="newPost.media_text" rows="2" dir="ltr" placeholder="https://..." class="w-full rounded-xl border border-gray-200 px-3 py-2 text-xs"></textarea>
        </div>

        <div v-if="newPost.post_type !== 'story'">
          <label class="mb-1 block text-xs font-extrabold text-slate-700">الكابشن (يولّد تلقائياً من المنتج إذا تُرك فارغاً)</label>
          <textarea v-model="newPost.caption" rows="3" class="w-full rounded-xl border border-gray-200 px-3 py-2 text-xs"></textarea>
        </div>

        <div class="grid grid-cols-2 gap-3">
          <div>
            <label class="mb-1 block text-xs font-extrabold text-slate-700">التنفيذ</label>
            <select v-model="newPost.action" class="w-full rounded-xl border border-gray-200 px-3 py-2 text-xs font-bold">
              <option value="publish_now">نشر الآن</option>
              <option value="schedule">جدولة لوقت لاحق</option>
              <option value="draft">حفظ كمسودة</option>
            </select>
          </div>
          <div v-if="newPost.action === 'schedule'">
            <label class="mb-1 block text-xs font-extrabold text-slate-700">تاريخ ووقت النشر</label>
            <input v-model="newPost.scheduled_at" type="datetime-local" class="w-full rounded-xl border border-gray-200 px-3 py-2 text-xs font-bold" />
          </div>
        </div>

        <div class="flex justify-end gap-2 pt-2">
          <button type="button" class="rounded-xl border border-gray-200 px-4 py-2 text-xs font-bold text-slate-600" @click="postModalOpen = false">إلغاء</button>
          <button
            type="button"
            :disabled="savingPost"
            class="rounded-xl bg-[#10B981] px-5 py-2 text-xs font-black text-white hover:bg-[#059669] disabled:opacity-60"
            @click="createPost"
          >
            {{ savingPost ? 'جاري التنفيذ...' : 'حفظ / نشر' }}
          </button>
        </div>
      </div>
    </UiModalDialog>
  </div>
</template>

<script setup lang="ts">
import { BarChart3, CalendarPlus, DownloadCloud, Instagram, Plus, Trash2 } from 'lucide-vue-next'

definePageMeta({
  layout: 'company',
  middleware: 'auth',
})

const route = useRoute()
const { request, extractErrorMessage } = useApi()
const toast = useToast()

const activeTab = ref<'connect' | 'posts' | 'analytics'>('connect')
const loading = ref(true)
const resubscribing = ref(false)
const state = ref<any>({})
const credForm = ref({ instagram_account_id: '', instagram_username: '', instagram_access_token: '', instagram_verify_token: '' })
const commentForm = ref({ comment_reply_enabled: false, comment_keywords: '', comment_public_reply: '' })
const simMsg = ref('بكم هذا المنتج؟')
const simReply = ref('')

const posts = ref<any[]>([])
const catalogItems = ref<any[]>([])
const postsMeta = ref({ published_last_24h: 0, daily_limit: 50 })
const importing = ref(false)
const postModalOpen = ref(false)
const savingPost = ref(false)
const newPost = ref({
  catalog_item_id: '',
  post_type: 'feed' as 'feed' | 'carousel' | 'story',
  caption: '',
  media_text: '',
  action: 'publish_now' as 'publish_now' | 'schedule' | 'draft',
  scheduled_at: '',
})

const analytics = ref<any>({ summary: {}, top_posts: [] })

const applyPayload = (res: any) => {
  state.value = res
  credForm.value = {
    instagram_account_id: res.instagram_account_id || '',
    instagram_username: res.instagram_username || '',
    instagram_access_token: res.instagram_access_token || '',
    instagram_verify_token: res.instagram_verify_token || '',
  }
  commentForm.value = {
    comment_reply_enabled: Boolean(res.comment_reply_enabled),
    comment_keywords: res.comment_keywords || '',
    comment_public_reply: res.comment_public_reply || '',
  }
}

const loadStatus = async () => {
  loading.value = true
  try {
    applyPayload(await request('/company/channels/instagram'))
  } catch (err: any) {
    toast.error('تعذر تحميل البيانات', extractErrorMessage(err))
  } finally {
    loading.value = false
  }
}

const loadPosts = async () => {
  try {
    const res = await request<any>('/company/channels/instagram/posts')
    posts.value = res.posts || []
    catalogItems.value = res.catalog_items || []
    postsMeta.value = {
      published_last_24h: Number(res.published_last_24h || 0),
      daily_limit: Number(res.daily_limit || 50),
    }
  } catch (err: any) {
    toast.error('تعذر تحميل المنشورات', extractErrorMessage(err))
  }
}

const loadAnalytics = async () => {
  try {
    analytics.value = await request<any>('/company/channels/instagram/analytics')
  } catch (err: any) {
    toast.error('تعذر تحميل التحليلات', extractErrorMessage(err))
  }
}

const saveCredentials = async () => {
  try {
    const res = await request<any>('/company/channels/instagram/credentials', { method: 'POST', body: credForm.value })
    applyPayload(res)
    toast.success(res.message)
  } catch (err: any) {
    toast.error('فشل التحقق', extractErrorMessage(err))
  }
}

const disconnect = async () => {
  try {
    const res = await request<any>('/company/channels/instagram/disconnect', { method: 'POST' })
    applyPayload(res)
    toast.warning(res.message)
  } catch (err: any) {
    toast.error('تعذر الفصل', extractErrorMessage(err))
  }
}

const resubscribeWebhook = async () => {
  resubscribing.value = true
  try {
    const res = await request<any>('/company/channels/instagram/resubscribe', { method: 'POST' })
    applyPayload(res)
    toast.success(res.message)
  } catch (err: any) {
    toast.error('فشل تجديد الاشتراك', extractErrorMessage(err))
  } finally {
    resubscribing.value = false
  }
}

const saveComments = async () => {
  try {
    const res = await request<any>('/company/channels/instagram/comments', { method: 'PUT', body: commentForm.value })
    applyPayload(res)
    toast.success(res.message)
  } catch (err: any) {
    toast.error('تعذر الحفظ', extractErrorMessage(err))
  }
}

const simulate = async () => {
  try {
    const res = await request<any>('/company/channels/instagram/simulate', { method: 'POST', body: { message: simMsg.value } })
    simReply.value = res.reply || ''
  } catch (err: any) {
    toast.error('فشلت المحاكاة', extractErrorMessage(err))
  }
}

const openNewPostModal = () => {
  newPost.value = { catalog_item_id: '', post_type: 'feed', caption: '', media_text: '', action: 'publish_now', scheduled_at: '' }
  postModalOpen.value = true
}

const onSelectCatalogForPost = () => {
  const item = catalogItems.value.find(c => String(c.id) === String(newPost.value.catalog_item_id))
  if (!item) return
  const urls = [item.image_url, ...(Array.isArray(item.gallery_urls) ? item.gallery_urls : [])]
    .map((u: any) => String(u || '').trim())
    .filter((u: string, i: number, a: string[]) => u !== '' && a.indexOf(u) === i)
  newPost.value.media_text = urls.join('\n')
  if (urls.length >= 2) newPost.value.post_type = 'carousel'
}

const createPost = async () => {
  savingPost.value = true
  try {
    const res = await request<any>('/company/channels/instagram/posts', {
      method: 'POST',
      body: {
        catalog_item_id: newPost.value.catalog_item_id ? Number(newPost.value.catalog_item_id) : null,
        post_type: newPost.value.post_type,
        caption: newPost.value.caption,
        media_urls: newPost.value.media_text.split(/\r?\n/).map(s => s.trim()).filter(Boolean),
        action: newPost.value.action,
        scheduled_at: newPost.value.action === 'schedule' ? newPost.value.scheduled_at : null,
      },
    })
    toast.success(res.message)
    postModalOpen.value = false
    await loadPosts()
  } catch (err: any) {
    toast.error('تعذر التنفيذ', extractErrorMessage(err))
  } finally {
    savingPost.value = false
  }
}

const publishNow = async (p: any) => {
  try {
    const res = await request<any>(`/company/channels/instagram/posts/${p.id}/publish`, { method: 'POST' })
    toast.success(res.message)
    await loadPosts()
  } catch (err: any) {
    toast.error('فشل النشر', extractErrorMessage(err))
  }
}

const linkProduct = async (p: any, itemId: string) => {
  try {
    const res = await request<any>(`/company/channels/instagram/posts/${p.id}/link-product`, {
      method: 'PUT',
      body: { catalog_item_id: itemId ? Number(itemId) : null },
    })
    toast.success(res.message)
    await loadPosts()
  } catch (err: any) {
    toast.error('تعذر الربط', extractErrorMessage(err))
  }
}

const importPosts = async () => {
  importing.value = true
  try {
    const res = await request<any>('/company/channels/instagram/posts/import', { method: 'POST' })
    toast.success(res.message)
    await loadPosts()
  } catch (err: any) {
    toast.error('تعذر الاستيراد', extractErrorMessage(err))
  } finally {
    importing.value = false
  }
}

const deletePost = async (p: any) => {
  try {
    const res = await request<any>(`/company/channels/instagram/posts/${p.id}`, { method: 'DELETE' })
    toast.success(res.message)
    await loadPosts()
  } catch (err: any) {
    toast.error('تعذر الحذف', extractErrorMessage(err))
  }
}

onMounted(async () => {
  if (!useAuth().hasChannel('instagram')) {
    toast.warning('قناة إنستقرام غير مفعّلة لمنشأتك', 'يمكنك طلب تفعيلها من قسم الإضافات.')
    await navigateTo('/company/addons', { replace: true })
    return
  }
  if (route.query.oauth === 'success') toast.success('تم ربط حساب انستقرام بنجاح!')
  if (route.query.oauth === 'error') toast.error('فشل الربط', String(route.query.message || ''))
  await loadStatus()
  await loadPosts()
})
</script>
