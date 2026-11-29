<template>
  <div class="space-y-5">
    <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
      <div>
        <h1 class="text-2xl font-black text-[#181A1F] sm:text-[28px]">الشكاوى والتذاكر</h1>
        <p class="mt-1 text-xs font-medium text-slate-500 sm:text-sm">استقبال شكاوى العملاء تلقائياً حسب الحقول المخصصة، متابعة حلها، وإرسال الرد الرسمي للعميل.</p>
      </div>
      <div class="flex flex-wrap items-center gap-2 self-start">
        <button
          v-if="activeView === 'tickets'"
          type="button"
          class="inline-flex items-center gap-2 rounded-xl border border-gray-200 bg-white px-4 py-2.5 text-xs font-extrabold text-slate-700 transition hover:bg-slate-50 sm:text-sm"
          @click="activeView = 'settings'"
        >
          <Settings2 class="h-4 w-4 text-emerald-600" />
          <span>إعدادات نموذج الشكوى</span>
        </button>
        <button
          type="button"
          class="inline-flex items-center gap-2 rounded-xl bg-[#10B981] px-4 py-2.5 text-xs font-black text-white shadow-xs transition hover:bg-[#059669] sm:text-sm"
          @click="openCreateModal"
        >
          <Plus class="h-4 w-4" />
          <span>فتح تذكرة جديدة</span>
        </button>
      </div>
    </div>

    <!-- Top View Switcher -->
    <div class="rounded-2xl border border-gray-100 bg-white px-5 pt-3">
      <div class="flex items-center gap-6 overflow-x-auto text-xs font-bold sm:text-sm">
        <button
          type="button"
          class="flex shrink-0 items-center gap-2 border-b-2 pb-3 transition"
          :class="activeView === 'tickets' ? 'border-[#10B981] text-[#181A1F]' : 'border-transparent text-slate-400 hover:text-slate-700'"
          @click="activeView = 'tickets'"
        >
          <Ticket class="h-4 w-4" />
          <span>التذاكر والشكاوى</span>
          <span class="rounded-full bg-slate-100 px-2 py-0.5 text-[11px] font-extrabold text-slate-600">{{ counts.all ?? 0 }}</span>
        </button>

        <button
          type="button"
          class="flex shrink-0 items-center gap-2 border-b-2 pb-3 transition"
          :class="activeView === 'settings' ? 'border-[#10B981] text-[#181A1F]' : 'border-transparent text-slate-400 hover:text-slate-700'"
          @click="activeView = 'settings'"
        >
          <Settings2 class="h-4 w-4" />
          <span>إعدادات نموذج الشكوى</span>
          <span class="rounded-full bg-emerald-50 px-2 py-0.5 text-[11px] font-extrabold text-emerald-700">{{ settingsForm.fields.length }} حقول</span>
        </button>
      </div>
    </div>

    <!-- VIEW 1: TICKETS -->
    <template v-if="activeView === 'tickets'">
      <div class="rounded-2xl border border-gray-100 bg-white">
        <div class="border-b border-gray-100 p-4">
          <div class="relative max-w-md">
            <Search class="pointer-events-none absolute right-3.5 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" />
            <input
              v-model="search"
              type="text"
              placeholder="بحث برقم التذكرة، العميل، أو تفاصيل الشكوى..."
              class="w-full rounded-xl border border-gray-200 bg-slate-50/50 py-2.5 pr-10 pl-4 text-xs font-medium focus:border-[#10B981] focus:bg-white focus:outline-none sm:text-sm"
              @input="debouncedLoad"
            />
          </div>
        </div>

        <div class="flex items-center gap-6 overflow-x-auto px-5 pt-3 text-xs font-bold sm:text-sm">
          <button
            v-for="tab in tabs"
            :key="tab.key"
            type="button"
            class="flex shrink-0 items-center gap-2 border-b-2 pb-3 transition"
            :class="statusFilter === tab.key ? 'border-[#10B981] text-[#181A1F]' : 'border-transparent text-slate-400 hover:text-slate-700'"
            @click="statusFilter = tab.key; loadComplaints()"
          >
            <span>{{ tab.label }}</span>
            <span class="rounded-full px-2 py-0.5 text-[11px] font-extrabold" :class="statusFilter === tab.key ? 'bg-emerald-50 text-emerald-700' : 'bg-slate-100 text-slate-500'">
              {{ counts[tab.key] ?? 0 }}
            </span>
          </button>
        </div>
      </div>

      <div class="overflow-hidden rounded-2xl border border-gray-100 bg-white">
        <div v-if="loading" class="p-10 text-center text-sm font-bold text-slate-400">جاري تحميل التذاكر...</div>
        <div v-else-if="!complaints.length" class="p-12 text-center text-sm font-bold text-slate-400">لا توجد شكاوى أو تذاكر حالياً.</div>
        <div v-else class="overflow-x-auto">
          <table class="w-full min-w-[900px] text-start text-sm">
            <thead class="border-b border-gray-100 bg-slate-50/70 text-xs font-extrabold text-slate-500">
              <tr>
                <th class="px-4 py-3.5 text-start">رقم التذكرة</th>
                <th class="px-4 py-3.5 text-start">العميل</th>
                <th class="px-4 py-3.5 text-start">الموضوع والحقول المسجّلة</th>
                <th class="px-4 py-3.5 text-start">الأولوية</th>
                <th class="px-4 py-3.5 text-start">الحالة</th>
                <th class="px-4 py-3.5 text-start">الوقت</th>
                <th class="px-4 py-3.5 text-end">الإجراءات</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
              <tr v-for="t in complaints" :key="t.id" class="transition hover:bg-slate-50/50">
                <td class="px-4 py-3.5 font-mono text-xs font-extrabold text-[#181A1F]">{{ t.ticket_code }}</td>
                <td class="px-4 py-3.5">
                  <p class="font-bold text-[#181A1F]">{{ t.customer_name }}</p>
                  <p class="font-mono text-xs text-slate-400" dir="ltr">{{ t.customer_phone }}</p>
                </td>
                <td class="px-4 py-3.5 max-w-[340px]">
                  <p class="font-bold text-xs text-[#181A1F] truncate">{{ t.subject }}</p>
                  <div v-if="displayCustomFields(t).length" class="mt-1.5 flex flex-wrap gap-1">
                    <span
                      v-for="(cf, idx) in displayCustomFields(t)"
                      :key="idx"
                      class="inline-block max-w-full truncate rounded-md bg-slate-100 px-2 py-0.5 text-[11px] text-slate-700"
                    >
                      <strong class="text-slate-900">{{ cf.label }}:</strong> {{ cf.value }}
                    </span>
                  </div>
                  <p v-else class="mt-0.5 line-clamp-2 text-xs text-slate-500">{{ t.details }}</p>
                </td>
                <td class="px-4 py-3.5">
                  <UiStatusBadge :label="t.priority_label" :tone="t.priority === 'urgent' ? 'rose' : 'slate'" />
                </td>
                <td class="px-4 py-3.5">
                  <UiStatusBadge :label="t.status_label" :tone="statusTone(t.status)" dot />
                </td>
                <td class="px-4 py-3.5 text-xs text-slate-500">{{ t.created_at_human }}</td>
                <td class="px-4 py-3.5">
                  <div class="flex items-center justify-end gap-1.5">
                    <button
                      type="button"
                      class="rounded-lg bg-[#10B981] px-2.5 py-1.5 text-xs font-black text-white hover:bg-[#059669]"
                      @click="openResolveModal(t)"
                    >
                      رد / حل
                    </button>
                    <button
                      type="button"
                      class="rounded-lg bg-rose-50 p-1.5 text-rose-600 hover:bg-rose-100"
                      title="حذف"
                      @click="removeComplaint(t)"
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
    </template>

    <!-- VIEW 2: COMPLAINT FORM SETTINGS -->
    <template v-else>
      <div class="grid grid-cols-1 gap-5 lg:grid-cols-12">
        <div class="space-y-5 lg:col-span-8">
          <div class="rounded-2xl border border-gray-100 bg-white p-5 space-y-4">
            <div class="flex flex-wrap items-center justify-between gap-2">
              <div>
                <h2 class="text-base font-black text-[#181A1F]">الحقول المطلوبة من العميل عند رفع شكوى</h2>
                <p class="text-xs text-slate-500">سيطلب البوت هذه المعلومات من العميل بالترتيب ويسجلها تلقائياً في التذكرة.</p>
              </div>
              <button
                type="button"
                class="inline-flex items-center gap-1.5 rounded-xl bg-emerald-50 px-3 py-2 text-xs font-extrabold text-emerald-700 hover:bg-emerald-100"
                @click="addEmptyField"
              >
                <Plus class="h-3.5 w-3.5" />
                <span>إضافة حقل مخصص</span>
              </button>
            </div>

            <!-- Quick Presets -->
            <div class="space-y-1.5">
              <p class="text-[11px] font-extrabold text-slate-500">إضافة سريعة لحقول جاهزة:</p>
              <div class="flex flex-wrap gap-1.5">
                <button
                  v-for="preset in presets"
                  :key="preset.key"
                  type="button"
                  class="rounded-lg border px-2.5 py-1 text-xs font-bold transition"
                  :class="hasFieldKey(preset.key)
                    ? 'border-emerald-200 bg-emerald-50 text-emerald-700'
                    : 'border-gray-200 bg-slate-50 text-slate-700 hover:border-emerald-300 hover:bg-emerald-50/50'"
                  @click="addPresetField(preset)"
                >
                  {{ hasFieldKey(preset.key) ? '✓ ' : '+ ' }}{{ preset.label }}
                </button>
              </div>
            </div>

            <!-- Fields List -->
            <div class="space-y-3">
              <div
                v-for="(field, idx) in settingsForm.fields"
                :key="idx"
                class="rounded-2xl border border-gray-200 bg-slate-50/50 p-3.5 space-y-2.5"
              >
                <div class="flex flex-wrap items-center justify-between gap-2">
                  <span class="text-xs font-black text-slate-500">الحقل #{{ idx + 1 }}</span>
                  <div class="flex items-center gap-1">
                    <button
                      type="button"
                      :disabled="idx === 0"
                      class="rounded-lg border border-gray-200 bg-white p-1.5 text-slate-600 hover:bg-slate-100 disabled:opacity-40"
                      title="تحريك للأعلى"
                      @click="moveField(idx, -1)"
                    >
                      <ArrowUp class="h-3.5 w-3.5" />
                    </button>
                    <button
                      type="button"
                      :disabled="idx === settingsForm.fields.length - 1"
                      class="rounded-lg border border-gray-200 bg-white p-1.5 text-slate-600 hover:bg-slate-100 disabled:opacity-40"
                      title="تحريك للأسفل"
                      @click="moveField(idx, 1)"
                    >
                      <ArrowDown class="h-3.5 w-3.5" />
                    </button>
                    <button
                      type="button"
                      :disabled="settingsForm.fields.length <= 1"
                      class="rounded-lg bg-rose-50 p-1.5 text-rose-600 hover:bg-rose-100 disabled:opacity-40"
                      title="حذف الحقل"
                      @click="removeField(idx)"
                    >
                      <Trash2 class="h-3.5 w-3.5" />
                    </button>
                  </div>
                </div>

                <div class="grid grid-cols-1 gap-3 sm:grid-cols-12">
                  <div class="sm:col-span-5">
                    <label class="mb-1 block text-[11px] font-extrabold text-slate-600">عنوان الحقل *</label>
                    <input
                      v-model="field.label"
                      type="text"
                      placeholder="مثال: عنوان المشكلة"
                      class="w-full rounded-xl border border-gray-200 bg-white px-3 py-2 text-sm focus:border-[#10B981] focus:outline-none"
                    />
                  </div>
                  <div class="sm:col-span-5">
                    <label class="mb-1 block text-[11px] font-extrabold text-slate-600">وصف / مثال للعميل (اختياري)</label>
                    <input
                      v-model="field.prompt"
                      type="text"
                      placeholder="مثال: اليوم الساعة 5 مساءً"
                      class="w-full rounded-xl border border-gray-200 bg-white px-3 py-2 text-sm focus:border-[#10B981] focus:outline-none"
                    />
                  </div>
                  <div class="sm:col-span-2 flex items-end pb-1.5">
                    <label class="flex items-center gap-2 text-xs font-extrabold text-slate-700 cursor-pointer">
                      <input v-model="field.required" type="checkbox" class="h-4 w-4 accent-[#10B981]" />
                      <span>إلزامي</span>
                    </label>
                  </div>
                </div>
              </div>
            </div>
          </div>

          <div class="rounded-2xl border border-gray-100 bg-white p-5 space-y-4">
            <h3 class="text-sm font-black text-[#181A1F]">أسلوب جمع البيانات والترحيب</h3>
            <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
              <label
                class="flex items-start gap-2.5 rounded-xl border p-3 cursor-pointer transition"
                :class="settingsForm.collection_mode === 'all_at_once' ? 'border-[#10B981] bg-emerald-50/40' : 'border-gray-200'"
              >
                <input v-model="settingsForm.collection_mode" value="all_at_once" type="radio" class="mt-0.5 h-4 w-4 accent-[#10B981]" />
                <div>
                  <p class="text-xs font-extrabold text-[#181A1F]">عرض جميع الحقول المطلوبة معاً</p>
                  <p class="text-[11px] text-slate-500">يرسل البوت القائمة كاملة ويكمل أي حقل ناقص تلقائياً.</p>
                </div>
              </label>

              <label
                class="flex items-start gap-2.5 rounded-xl border p-3 cursor-pointer transition"
                :class="settingsForm.collection_mode === 'step_by_step' ? 'border-[#10B981] bg-emerald-50/40' : 'border-gray-200'"
              >
                <input v-model="settingsForm.collection_mode" value="step_by_step" type="radio" class="mt-0.5 h-4 w-4 accent-[#10B981]" />
                <div>
                  <p class="text-xs font-extrabold text-[#181A1F]">سؤال العميل خطوة بخطوة</p>
                  <p class="text-[11px] text-slate-500">يسأل البوت عن كل حقل على حدة بالترتيب.</p>
                </div>
              </label>
            </div>

            <div>
              <label class="mb-1 block text-xs font-extrabold text-slate-700">رسالة الترحيب والاعتذار عند بدء الشكوى (اختياري)</label>
              <input
                v-model="settingsForm.welcome_message"
                type="text"
                placeholder="مثال: نأسف جداً لأي إزعاج واجهته معنا، ونسعد بمساعدتك فوراً."
                class="w-full rounded-xl border border-gray-200 px-3 py-2 text-sm focus:border-[#10B981] focus:outline-none"
              />
            </div>

            <div class="flex justify-end pt-1">
              <button
                type="button"
                :disabled="savingSettings"
                class="inline-flex items-center gap-2 rounded-xl bg-[#10B981] px-5 py-2.5 text-xs font-black text-white shadow-xs transition hover:bg-[#059669] disabled:opacity-60"
                @click="saveSettings"
              >
                <Save class="h-4 w-4" />
                <span>{{ savingSettings ? 'جاري الحفظ...' : 'حفظ إعدادات الشكاوى' }}</span>
              </button>
            </div>
          </div>
        </div>

        <!-- Live Bot Preview -->
        <div class="lg:col-span-4">
          <div class="sticky top-24 rounded-2xl border border-gray-100 bg-white p-5 space-y-3">
            <h3 class="text-sm font-black text-[#181A1F]">معاينة رد البوت المباشر</h3>
            <p class="text-[11px] text-slate-500">هكذا سيرد البوت عند إرسال العميل «عندي شكوى»:</p>
            <div class="rounded-2xl bg-[#EFEAE2] p-4 space-y-2.5 text-xs">
              <div class="mr-auto max-w-[85%] rounded-xl bg-[#D9FDD3] px-3 py-2 font-bold text-[#181A1F]">
                عندي شكوى
              </div>
              <div class="ml-auto max-w-[95%] rounded-xl bg-white px-3.5 py-2.5 text-[#181A1F] shadow-xs whitespace-pre-line leading-relaxed">
                {{ previewBotReply }}
              </div>
            </div>
          </div>
        </div>
      </div>
    </template>

    <!-- Create Modal -->
    <UiModalDialog :open="createOpen" title="فتح تذكرة شكوى جديدة" @close="createOpen = false">
      <div class="space-y-3">
        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
          <div>
            <label class="mb-1 block text-xs font-extrabold text-slate-700">اسم العميل *</label>
            <input v-model="createForm.customer_name" type="text" class="w-full rounded-xl border border-gray-200 px-3 py-2 text-sm focus:border-[#10B981] focus:outline-none" />
          </div>
          <div>
            <label class="mb-1 block text-xs font-extrabold text-slate-700">رقم الهاتف / المعرف *</label>
            <input v-model="createForm.customer_phone" type="text" dir="ltr" class="w-full rounded-xl border border-gray-200 px-3 py-2 text-sm focus:border-[#10B981] focus:outline-none" />
          </div>
        </div>
        <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
          <div class="sm:col-span-2">
            <label class="mb-1 block text-xs font-extrabold text-slate-700">عنوان الشكوى *</label>
            <input v-model="createForm.subject" type="text" class="w-full rounded-xl border border-gray-200 px-3 py-2 text-sm focus:border-[#10B981] focus:outline-none" />
          </div>
          <div>
            <label class="mb-1 block text-xs font-extrabold text-slate-700">الأولوية</label>
            <select v-model="createForm.priority" class="w-full rounded-xl border border-gray-200 px-3 py-2 text-sm focus:border-[#10B981] focus:outline-none">
              <option value="normal">عادي</option>
              <option value="urgent">عاجل</option>
            </select>
          </div>
        </div>
        <div>
          <label class="mb-1 block text-xs font-extrabold text-slate-700">التفاصيل *</label>
          <textarea v-model="createForm.details" rows="3" class="w-full rounded-xl border border-gray-200 px-3 py-2 text-sm focus:border-[#10B981] focus:outline-none"></textarea>
        </div>
        <div class="flex justify-end gap-2 pt-2">
          <button type="button" class="rounded-xl border border-gray-200 px-4 py-2 text-xs font-bold text-slate-600" @click="createOpen = false">إلغاء</button>
          <button type="button" class="rounded-xl bg-[#10B981] px-5 py-2 text-xs font-black text-white hover:bg-[#059669]" @click="submitCreate">حفظ التذكرة</button>
        </div>
      </div>
    </UiModalDialog>

    <!-- Reply & Resolve Modal -->
    <UiModalDialog :open="Boolean(resolveTarget)" :title="`معالجة التذكرة: ${resolveTarget?.ticket_code || ''}`" @close="resolveTarget = null">
      <div class="space-y-4">
        <div class="rounded-xl bg-slate-50 p-3.5 text-xs text-slate-600 space-y-2">
          <p class="font-extrabold text-[#181A1F]">{{ resolveTarget?.subject }}</p>
          <div v-if="resolveTarget?.custom_fields?.length" class="grid grid-cols-1 gap-2 sm:grid-cols-2 pt-1">
            <div
              v-for="(cf, idx) in resolveTarget.custom_fields"
              :key="idx"
              class="rounded-lg border border-gray-200 bg-white px-2.5 py-1.5"
            >
              <p class="text-[10px] font-extrabold text-slate-400">{{ cf.label }}</p>
              <p class="text-xs font-bold text-[#181A1F] whitespace-pre-wrap">{{ cf.value }}</p>
            </div>
          </div>
          <p v-else class="whitespace-pre-wrap">{{ resolveTarget?.details }}</p>
        </div>
        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
          <div>
            <label class="mb-1 block text-xs font-extrabold text-slate-700">الحالة</label>
            <select v-model="resolveForm.status" class="w-full rounded-xl border border-gray-200 px-3 py-2 text-sm focus:border-[#10B981] focus:outline-none">
              <option value="open">مفتوحة</option>
              <option value="in_progress">قيد المعالجة</option>
              <option value="resolved">تم الحل</option>
              <option value="closed">مغلقة</option>
            </select>
          </div>
          <div>
            <label class="mb-1 block text-xs font-extrabold text-slate-700">الأولوية</label>
            <select v-model="resolveForm.priority" class="w-full rounded-xl border border-gray-200 px-3 py-2 text-sm focus:border-[#10B981] focus:outline-none">
              <option value="normal">عادي</option>
              <option value="urgent">عاجل</option>
            </select>
          </div>
        </div>
        <div>
          <label class="mb-1 block text-xs font-extrabold text-slate-700">رد الإدارة / الحل المقدم للعميل</label>
          <textarea v-model="resolveForm.resolution_note" rows="3" class="w-full rounded-xl border border-gray-200 p-3 text-sm focus:border-[#10B981] focus:outline-none"></textarea>
        </div>
        <label class="flex items-center gap-2 text-xs font-bold text-slate-700 cursor-pointer">
          <input v-model="resolveForm.notify_customer" type="checkbox" class="h-4 w-4 accent-[#10B981]" />
          <span>إرسال إشعار فوري بالرد إلى العميل عبر قناته</span>
        </label>
        <div class="flex justify-end gap-2">
          <button type="button" class="rounded-xl border border-gray-200 px-4 py-2 text-xs font-bold text-slate-600" @click="resolveTarget = null">إلغاء</button>
          <button type="button" class="rounded-xl bg-[#10B981] px-5 py-2 text-xs font-black text-white hover:bg-[#059669]" @click="submitResolve">حفظ وإرسال</button>
        </div>
      </div>
    </UiModalDialog>
  </div>
</template>

<script setup lang="ts">
import { ArrowDown, ArrowUp, Plus, Save, Search, Settings2, Ticket, Trash2 } from 'lucide-vue-next'

definePageMeta({
  layout: 'company',
  middleware: 'auth',
})

const { request, extractErrorMessage } = useApi()
const { hasModule } = useAuth()
const toast = useToast()

const activeView = ref<'tickets' | 'settings'>('tickets')
const loading = ref(true)
const savingSettings = ref(false)
const complaints = ref<any[]>([])
const counts = ref<any>({ all: 0, open: 0, in_progress: 0, resolved: 0, closed: 0 })
const statusFilter = ref('all')
const search = ref('')

const presets = ref<any[]>([])
const settingsForm = ref<{
  fields: Array<{ key?: string; label: string; required: boolean; prompt: string }>
  collection_mode: 'all_at_once' | 'step_by_step'
  welcome_message: string
}>({
  fields: [
    { key: 'details', label: 'تفاصيل المشكلة', required: true, prompt: '' },
    { key: 'customer_name', label: 'الاسم الكريم', required: true, prompt: '' },
  ],
  collection_mode: 'all_at_once',
  welcome_message: '',
})

const createOpen = ref(false)
const createForm = ref({ customer_name: '', customer_phone: '', subject: '', details: '', priority: 'normal' })
const resolveTarget = ref<any>(null)
const resolveForm = ref({ status: 'resolved', priority: 'normal', resolution_note: '', notify_customer: true })

const tabs = [
  { key: 'all', label: 'الكل' },
  { key: 'open', label: 'مفتوحة' },
  { key: 'in_progress', label: 'قيد المعالجة' },
  { key: 'resolved', label: 'تم الحل' },
  { key: 'closed', label: 'مغلقة' },
]

const statusTone = (s: string): any => ({
  open: 'rose',
  in_progress: 'amber',
  resolved: 'emerald',
  closed: 'slate',
}[s] || 'slate')

const displayCustomFields = (t: any) =>
  (t.custom_fields || []).filter((f: any) => f.key !== 'customer_name')

const hasFieldKey = (key: string) =>
  settingsForm.value.fields.some(f => f.key === key)

const addPresetField = (preset: any) => {
  if (hasFieldKey(preset.key)) return
  settingsForm.value.fields.push({
    key: preset.key,
    label: preset.label,
    required: Boolean(preset.required),
    prompt: preset.prompt || '',
  })
}

const addEmptyField = () => {
  settingsForm.value.fields.push({
    key: '',
    label: '',
    required: true,
    prompt: '',
  })
}

const moveField = (idx: number, delta: number) => {
  const next = idx + delta
  if (next < 0 || next >= settingsForm.value.fields.length) return
  const arr = [...settingsForm.value.fields]
  const [item] = arr.splice(idx, 1)
  arr.splice(next, 0, item)
  settingsForm.value.fields = arr
}

const removeField = (idx: number) => {
  if (settingsForm.value.fields.length <= 1) return
  settingsForm.value.fields.splice(idx, 1)
}

const previewBotReply = computed(() => {
  const welcome = settingsForm.value.welcome_message.trim() || 'نأسف جداً لأي إزعاج واجهته معنا.'
  const requiredFields = settingsForm.value.fields.filter(f => f.label.trim() && f.required)
  const list = requiredFields.length ? requiredFields : settingsForm.value.fields.filter(f => f.label.trim())
  if (!list.length) return welcome

  if (settingsForm.value.collection_mode === 'all_at_once' && list.length > 1) {
    const lines = list.map(f => `• ${f.label}${f.prompt ? ` (${f.prompt})` : ''}`).join('\n')
    return `${welcome}\nلفتح تذكرة الشكوى، يرجى تزويدي بالمعلومات التالية:\n${lines}`
  }

  const first = list[0]
  return `${welcome}\nيرجى تزويدي بـ ${first.label} للمتابعة.${first.prompt ? `\n(${first.prompt})` : ''}`
})

let timer: any = null
const debouncedLoad = () => {
  clearTimeout(timer)
  timer = setTimeout(loadComplaints, 350)
}

const applySettingsPayload = (s: any) => {
  if (!s) return
  presets.value = s.presets || []
  settingsForm.value = {
    fields: (s.fields || []).map((f: any) => ({
      key: f.key || '',
      label: f.label || '',
      required: f.required !== false,
      prompt: f.prompt || '',
    })),
    collection_mode: s.collection_mode === 'step_by_step' ? 'step_by_step' : 'all_at_once',
    welcome_message: s.welcome_message || '',
  }
}

const loadComplaints = async () => {
  loading.value = true
  try {
    const params = new URLSearchParams()
    if (statusFilter.value !== 'all') params.set('status', statusFilter.value)
    if (search.value.trim()) params.set('search', search.value.trim())

    const res = await request<any>(`/company/complaints?${params.toString()}`)
    complaints.value = res.complaints || []
    counts.value = res.counts || {}
    if (res.settings) {
      applySettingsPayload(res.settings)
    }
  } catch (err: any) {
    toast.error('تعذر تحميل التذاكر', extractErrorMessage(err))
  } finally {
    loading.value = false
  }
}

const saveSettings = async () => {
  const validFields = settingsForm.value.fields.filter(f => f.label.trim() !== '')
  if (!validFields.length) {
    toast.error('يرجى إضافة حقل واحد على الأقل')
    return
  }

  savingSettings.value = true
  try {
    const res = await request<any>('/company/complaints/settings', {
      method: 'PUT',
      body: {
        fields: validFields,
        collection_mode: settingsForm.value.collection_mode,
        welcome_message: settingsForm.value.welcome_message,
      },
    })
    applySettingsPayload(res.settings)
    toast.success(res.message)
  } catch (err: any) {
    toast.error('تعذر حفظ الإعدادات', extractErrorMessage(err))
  } finally {
    savingSettings.value = false
  }
}

const openCreateModal = () => {
  createForm.value = { customer_name: '', customer_phone: '', subject: '', details: '', priority: 'normal' }
  createOpen.value = true
}

const submitCreate = async () => {
  try {
    const res = await request<any>('/company/complaints', { method: 'POST', body: createForm.value })
    toast.success(res.message)
    createOpen.value = false
    await loadComplaints()
  } catch (err: any) {
    toast.error('تعذر الحفظ', extractErrorMessage(err))
  }
}

const openResolveModal = (t: any) => {
  resolveTarget.value = t
  resolveForm.value = {
    status: t.status === 'open' ? 'resolved' : t.status,
    priority: t.priority || 'normal',
    resolution_note: t.resolution_note || '',
    notify_customer: true,
  }
}

const submitResolve = async () => {
  if (!resolveTarget.value) return
  try {
    const res = await request<any>(`/company/complaints/${resolveTarget.value.id}/status`, { method: 'POST', body: resolveForm.value })
    toast.success(res.message)
    resolveTarget.value = null
    await loadComplaints()
  } catch (err: any) {
    toast.error('تعذر التحديث', extractErrorMessage(err))
  }
}

const removeComplaint = async (t: any) => {
  try {
    const res = await request<any>(`/company/complaints/${t.id}`, { method: 'DELETE' })
    toast.success(res.message)
    await loadComplaints()
  } catch (err: any) {
    toast.error('تعذر الحذف', extractErrorMessage(err))
  }
}

onMounted(async () => {
  if (!hasModule('complaints')) {
    toast.warning('هذه الميزة غير مفعّلة لمنشأتك', 'يمكنك طلب تفعيلها من قسم الإضافات.')
    await navigateTo('/company/addons', { replace: true })
    return
  }
  await loadComplaints()
})
</script>
