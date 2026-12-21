<template>
  <div dir="rtl" class="min-h-screen bg-[#F8FAFC] text-[#181A1F]">
    <!-- Loading -->
    <div v-if="loading" class="mx-auto max-w-3xl px-4 py-16 text-center">
      <div class="mx-auto h-10 w-10 animate-spin rounded-full border-4 border-emerald-500 border-t-transparent"></div>
      <p class="mt-4 text-sm font-bold text-slate-500">جاري تحميل بوابة العيادة...</p>
    </div>

    <!-- Error / Not Found -->
    <div v-else-if="loadError" class="mx-auto max-w-xl px-4 py-20 text-center">
      <div class="rounded-3xl border border-gray-100 bg-white p-8 shadow-sm">
        <div class="mx-auto flex h-14 w-14 items-center justify-center rounded-2xl bg-red-50 text-red-500">
          <AlertCircle class="h-7 w-7" />
        </div>
        <h1 class="mt-4 text-xl font-black text-[#181A1F]">البوابة غير متاحة</h1>
        <p class="mt-2 text-sm text-slate-500">{{ loadError }}</p>
      </div>
    </div>

    <!-- Main Clinic Portal -->
    <div v-else-if="clinic" class="mx-auto max-w-4xl px-4 py-8 sm:py-10">
      <!-- Clinic Header Card -->
      <header class="rounded-3xl border border-gray-100 bg-white p-6 shadow-sm sm:p-8">
        <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
          <div>
            <span class="inline-flex items-center gap-1.5 rounded-full bg-emerald-50 px-3 py-1 text-xs font-extrabold text-emerald-700">
              <Stethoscope class="h-3.5 w-3.5" />
              بوابة العيادة الإلكترونية
            </span>
            <h1 class="mt-3 text-2xl font-black text-[#181A1F] sm:text-3xl">{{ clinic.company.name }}</h1>
            <p v-if="clinic.company.about_us" class="mt-1.5 text-sm leading-relaxed text-slate-600">
              {{ clinic.company.about_us }}
            </p>
          </div>

          <div class="flex flex-wrap gap-2 text-xs font-bold text-slate-600">
            <a
              v-if="clinic.company.google_maps_url"
              :href="clinic.company.google_maps_url"
              target="_blank"
              rel="noopener"
              class="inline-flex items-center gap-1.5 rounded-xl border border-gray-200 bg-slate-50 px-3 py-2 transition hover:bg-slate-100"
            >
              <MapPin class="h-4 w-4 text-emerald-600" />
              <span>الموقع على الخريطة</span>
            </a>
            <a
              v-if="clinic.company.phone || clinic.company.support_phone"
              :href="`tel:${clinic.company.phone || clinic.company.support_phone}`"
              class="inline-flex items-center gap-1.5 rounded-xl border border-gray-200 bg-slate-50 px-3 py-2 transition hover:bg-slate-100"
            >
              <Phone class="h-4 w-4 text-emerald-600" />
              <span dir="ltr">{{ clinic.company.phone || clinic.company.support_phone }}</span>
            </a>
          </div>
        </div>

        <div
          v-if="clinic.company.address || clinic.company.working_hours"
          class="mt-5 flex flex-wrap gap-4 border-t border-gray-100 pt-4 text-xs font-medium text-slate-500"
        >
          <div v-if="clinic.company.address" class="flex items-center gap-1.5">
            <MapPin class="h-3.5 w-3.5 text-slate-400" />
            <span>{{ clinic.company.address }}</span>
          </div>
          <div v-if="clinic.company.working_hours" class="flex items-center gap-1.5">
            <Clock class="h-3.5 w-3.5 text-slate-400" />
            <span>{{ clinic.company.working_hours }}</span>
          </div>
        </div>
      </header>

      <!-- 3-Section Tabs -->
      <div class="mt-6 grid grid-cols-3 gap-2 rounded-2xl border border-gray-100 bg-white p-1.5 shadow-sm">
        <button
          type="button"
          class="flex items-center justify-center gap-2 rounded-xl px-3 py-3 text-xs font-black transition sm:text-sm"
          :class="activeTab === 'appointment' ? 'bg-[#10B981] text-white shadow-xs' : 'text-slate-600 hover:bg-slate-50'"
          @click="activeTab = 'appointment'"
        >
          <CalendarCheck class="h-4 w-4" />
          <span>حجز موعد</span>
        </button>

        <button
          type="button"
          class="flex items-center justify-center gap-2 rounded-xl px-3 py-3 text-xs font-black transition sm:text-sm"
          :class="activeTab === 'complaint' ? 'bg-[#10B981] text-white shadow-xs' : 'text-slate-600 hover:bg-slate-50'"
          @click="activeTab = 'complaint'"
        >
          <MessageSquareWarning class="h-4 w-4" />
          <span>تقديم شكوى</span>
        </button>

        <button
          type="button"
          class="flex items-center justify-center gap-2 rounded-xl px-3 py-3 text-xs font-black transition sm:text-sm"
          :class="activeTab === 'inquiry' ? 'bg-[#10B981] text-white shadow-xs' : 'text-slate-600 hover:bg-slate-50'"
          @click="activeTab = 'inquiry'"
        >
          <HelpCircle class="h-4 w-4" />
          <span>استفسار</span>
        </button>
      </div>

      <!-- TAB 1: BOOK APPOINTMENT -->
      <section v-if="activeTab === 'appointment'" class="mt-6 rounded-3xl border border-gray-100 bg-white p-6 shadow-sm sm:p-8">
        <div v-if="bookingSuccess" class="rounded-2xl border border-emerald-200 bg-emerald-50 p-6 text-center">
          <CheckCircle2 class="mx-auto h-12 w-12 text-emerald-600" />
          <h2 class="mt-3 text-xl font-black text-[#181A1F]">تم استلام طلب الحجز بنجاح</h2>
          <p class="mt-1 text-sm text-slate-600">احتفظ برقم الحجز للمتابعة مع العيادة:</p>
          <div class="mt-4 inline-block rounded-xl bg-white px-5 py-2.5 text-lg font-black text-emerald-700 shadow-xs" dir="ltr">
            #{{ bookingSuccess.booking_code }}
          </div>
          <div class="mt-4 flex flex-wrap justify-center gap-3 text-xs font-bold text-slate-600">
            <span>التاريخ: {{ bookingSuccess.appointment_date }}</span>
            <span v-if="bookingSuccess.appointment_time">• الوقت: {{ bookingSuccess.appointment_time }}</span>
            <span v-if="bookingSuccess.doctor_name">• الطبيب: {{ bookingSuccess.doctor_name }}</span>
            <span v-if="bookingSuccess.queue_number">• رقم الدور: {{ bookingSuccess.queue_number }}</span>
          </div>
          <button
            type="button"
            class="mt-6 rounded-xl bg-[#10B981] px-5 py-2.5 text-xs font-black text-white hover:bg-[#059669]"
            @click="resetAppointmentForm"
          >
            حجز موعد آخر
          </button>
        </div>

        <form v-else class="space-y-5" @submit.prevent="submitAppointment">
          <div>
            <h2 class="text-lg font-black text-[#181A1F]">بيانات حجز الموعد</h2>
            <p class="mt-1 text-xs text-slate-500">أدخل بياناتك واختر الموعد المناسب وسيتم إرسال الحجز مباشرة لقائمة المواعيد.</p>
          </div>

          <div class="grid gap-4 sm:grid-cols-2">
            <div>
              <label class="mb-1.5 block text-xs font-extrabold text-slate-700">الاسم الكامل *</label>
              <input
                v-model="aptForm.customer_name"
                type="text"
                required
                placeholder="مثال: أحمد محمد"
                class="w-full rounded-xl border border-gray-200 px-3.5 py-2.5 text-sm outline-none focus:border-emerald-500"
              />
            </div>

            <div>
              <label class="mb-1.5 block text-xs font-extrabold text-slate-700">رقم الهاتف / واتساب *</label>
              <input
                v-model="aptForm.customer_phone"
                type="tel"
                required
                dir="ltr"
                placeholder="770000000"
                class="w-full rounded-xl border border-gray-200 px-3.5 py-2.5 text-sm outline-none focus:border-emerald-500"
              />
            </div>
          </div>

          <!-- Doctor Selection (when doctor schedule is enabled) -->
          <div v-if="clinic.booking.doctor_schedule_enabled && clinic.booking.doctors?.length">
            <label class="mb-1.5 block text-xs font-extrabold text-slate-700">اختر الطبيب *</label>
            <select
              v-model="aptForm.doctor_name"
              required
              class="w-full rounded-xl border border-gray-200 bg-white px-3.5 py-2.5 text-sm font-bold text-[#181A1F] outline-none focus:border-emerald-500"
              @change="aptForm.appointment_date = ''"
            >
              <option value="" disabled>اختر الطبيب...</option>
              <option v-for="doc in clinic.booking.doctors" :key="doc.name" :value="doc.name">
                {{ doc.name }}{{ doc.specialty ? ` (${doc.specialty})` : '' }}
              </option>
            </select>
          </div>

          <!-- Registration Window Closed Notice -->
          <div
            v-if="registrationClosedMessage"
            class="rounded-2xl border border-amber-200 bg-amber-50 px-4 py-3 text-xs font-bold text-amber-800"
          >
            {{ registrationClosedMessage }}
          </div>

          <!-- Date & Time -->
          <div class="space-y-4">
            <div>
              <label class="mb-2 block text-xs font-extrabold text-slate-700">
                {{ availableDatesForSelection.length ? 'اختر اليوم المتاح للطبيب *' : 'تاريخ الموعد *' }}
              </label>
              <div v-if="availableDatesForSelection.length" class="flex flex-wrap gap-2">
                <button
                  v-for="d in availableDatesForSelection"
                  :key="d.date"
                  type="button"
                  class="rounded-xl border px-3.5 py-2 text-right transition"
                  :class="aptForm.appointment_date === d.date ? 'border-emerald-500 bg-emerald-50 text-emerald-800 shadow-xs' : 'border-gray-200 bg-white text-slate-700 hover:border-gray-300'"
                  @click="aptForm.appointment_date = d.date"
                >
                  <div class="text-xs font-black">{{ d.label }}</div>
                </button>
              </div>
              <div
                v-else-if="clinic.booking.doctor_schedule_enabled"
                class="rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-xs font-bold text-amber-800"
              >
                لا توجد أيام متاحة لهذا الطبيب ضمن نافذة الحجز الحالية.
              </div>
              <input
                v-else
                v-model="aptForm.appointment_date"
                type="date"
                required
                class="w-full rounded-xl border border-gray-200 px-3.5 py-2.5 text-sm outline-none focus:border-emerald-500"
              />
            </div>

            <div v-if="!clinic.booking.doctor_schedule_enabled || availableShiftsForDate.length">
              <label class="mb-2 block text-xs font-extrabold text-slate-700">
                {{ availableShiftsForDate.length ? 'الفترات المتاحة في هذا اليوم *' : 'الوقت / الفترة (اختياري)' }}
              </label>
              <div v-if="availableShiftsForDate.length" class="grid gap-2 sm:grid-cols-2">
                <button
                  v-for="s in availableShiftsForDate"
                  :key="s.shift"
                  type="button"
                  class="rounded-xl border px-4 py-3 text-right transition"
                  :class="aptForm.shift === s.shift ? 'border-emerald-500 bg-emerald-50 text-emerald-800 shadow-xs' : 'border-gray-200 bg-white text-slate-700 hover:border-gray-300'"
                  @click="aptForm.shift = s.shift"
                >
                  <div class="flex items-center justify-between gap-2">
                    <span class="text-xs font-black">{{ s.shift_label }}</span>
                    <span class="rounded-full bg-emerald-100 px-2 py-0.5 text-[11px] font-bold text-emerald-700">
                      متاح {{ s.remaining }}
                    </span>
                  </div>
                  <div class="mt-1 text-[11px] font-medium text-slate-500" dir="ltr">{{ s.time_range }}</div>
                </button>
              </div>
              <input
                v-else
                v-model="aptForm.appointment_time"
                type="text"
                placeholder="مثال: 10:30 ص أو الفترة الصباحية"
                class="w-full rounded-xl border border-gray-200 px-3.5 py-2.5 text-sm outline-none focus:border-emerald-500"
              />
            </div>
          </div>

          <!-- Dynamic Booking Fields from Clinic Settings -->
          <div v-if="customBookingFields.length" class="grid gap-4 sm:grid-cols-2">
            <div v-for="field in customBookingFields" :key="field.key">
              <label class="mb-1.5 block text-xs font-extrabold text-slate-700">
                {{ field.label }} <span v-if="field.required">*</span>
              </label>
              <select
                v-if="field.type === 'select' && field.options?.length"
                v-model="aptForm.form_data[field.key]"
                :required="!!field.required"
                class="w-full rounded-xl border border-gray-200 bg-white px-3.5 py-2.5 text-sm outline-none focus:border-emerald-500"
              >
                <option value="" disabled>اختر...</option>
                <option v-for="opt in field.options" :key="opt" :value="opt">{{ opt }}</option>
              </select>
              <textarea
                v-else-if="field.type === 'textarea'"
                v-model="aptForm.form_data[field.key]"
                :required="!!field.required"
                rows="2"
                class="w-full rounded-xl border border-gray-200 px-3.5 py-2.5 text-sm outline-none focus:border-emerald-500"
              ></textarea>
              <input
                v-else
                v-model="aptForm.form_data[field.key]"
                :type="field.type === 'number' ? 'number' : 'text'"
                :required="!!field.required"
                class="w-full rounded-xl border border-gray-200 px-3.5 py-2.5 text-sm outline-none focus:border-emerald-500"
              />
            </div>
          </div>

          <!-- Deposit Info if enabled -->
          <div v-if="clinic.booking.deposit?.enabled" class="rounded-2xl border border-emerald-200 bg-emerald-50/60 p-4 space-y-3">
            <div class="text-xs font-black text-emerald-800">
              مطلوب عربون حجز: {{ clinic.booking.deposit.amount }} {{ clinic.booking.deposit.currency || 'SAR' }}
            </div>
            <p v-if="clinic.booking.deposit.instructions" class="text-xs text-slate-600">
              {{ clinic.booking.deposit.instructions }}
            </p>
            <div class="grid gap-3 sm:grid-cols-2">
              <input
                v-model="aptForm.deposit_reference"
                type="text"
                placeholder="رقم الحوالة / المرجع"
                class="w-full rounded-xl border border-gray-200 bg-white px-3 py-2 text-xs outline-none focus:border-emerald-500"
              />
              <input
                type="file"
                accept="image/*,.pdf"
                class="w-full rounded-xl border border-gray-200 bg-white px-3 py-1.5 text-xs"
                @change="onReceiptChange"
              />
            </div>
          </div>

          <p v-if="aptError" class="rounded-xl bg-red-50 px-3.5 py-2.5 text-xs font-bold text-red-600">{{ aptError }}</p>

          <button
            type="submit"
            :disabled="submittingApt"
            class="w-full rounded-xl bg-[#10B981] py-3 text-sm font-black text-white shadow-xs transition hover:bg-[#059669] disabled:opacity-60"
          >
            {{ submittingApt ? 'جاري إرسال الحجز...' : 'تأكيد حجز الموعد' }}
          </button>
        </form>
      </section>

      <!-- TAB 2: COMPLAINT -->
      <section v-if="activeTab === 'complaint'" class="mt-6 rounded-3xl border border-gray-100 bg-white p-6 shadow-sm sm:p-8">
        <div v-if="complaintSuccess" class="rounded-2xl border border-emerald-200 bg-emerald-50 p-6 text-center">
          <CheckCircle2 class="mx-auto h-12 w-12 text-emerald-600" />
          <h2 class="mt-3 text-xl font-black text-[#181A1F]">تم استلام شكواك بنجاح</h2>
          <p class="mt-1 text-sm text-slate-600">سيتم مراجعتها والتواصل معك في أقرب وقت. رقم التذكرة:</p>
          <div class="mt-4 inline-block rounded-xl bg-white px-5 py-2.5 text-lg font-black text-emerald-700 shadow-xs" dir="ltr">
            #{{ complaintSuccess.ticket_code }}
          </div>
          <button
            type="button"
            class="mt-6 block mx-auto rounded-xl bg-[#10B981] px-5 py-2.5 text-xs font-black text-white hover:bg-[#059669]"
            @click="complaintSuccess = null"
          >
            تقديم شكوى أخرى
          </button>
        </div>

        <form v-else class="space-y-4" @submit.prevent="submitComplaint">
          <div>
            <h2 class="text-lg font-black text-[#181A1F]">تقديم شكوى أو ملاحظة</h2>
            <p class="mt-1 text-xs text-slate-500">نحرص على جودة خدماتنا؛ أرسل شكواك ليتم متابعتها فوراً من الإدارة.</p>
          </div>

          <div class="grid gap-4 sm:grid-cols-2">
            <div>
              <label class="mb-1.5 block text-xs font-extrabold text-slate-700">الاسم الكامل *</label>
              <input
                v-model="cmpForm.customer_name"
                type="text"
                required
                class="w-full rounded-xl border border-gray-200 px-3.5 py-2.5 text-sm outline-none focus:border-emerald-500"
              />
            </div>
            <div>
              <label class="mb-1.5 block text-xs font-extrabold text-slate-700">رقم الهاتف *</label>
              <input
                v-model="cmpForm.customer_phone"
                type="tel"
                required
                dir="ltr"
                class="w-full rounded-xl border border-gray-200 px-3.5 py-2.5 text-sm outline-none focus:border-emerald-500"
              />
            </div>
          </div>

          <div>
            <label class="mb-1.5 block text-xs font-extrabold text-slate-700">موضوع الشكوى *</label>
            <input
              v-model="cmpForm.subject"
              type="text"
              required
              placeholder="مثال: تأخر موعد أو ملاحظة على الخدمة"
              class="w-full rounded-xl border border-gray-200 px-3.5 py-2.5 text-sm outline-none focus:border-emerald-500"
            />
          </div>

          <div>
            <label class="mb-1.5 block text-xs font-extrabold text-slate-700">تفاصيل الشكوى *</label>
            <textarea
              v-model="cmpForm.details"
              rows="4"
              required
              placeholder="اكتب كافة التفاصيل هنا..."
              class="w-full rounded-xl border border-gray-200 px-3.5 py-2.5 text-sm outline-none focus:border-emerald-500"
            ></textarea>
          </div>

          <p v-if="cmpError" class="rounded-xl bg-red-50 px-3.5 py-2.5 text-xs font-bold text-red-600">{{ cmpError }}</p>

          <button
            type="submit"
            :disabled="submittingCmp"
            class="w-full rounded-xl bg-[#10B981] py-3 text-sm font-black text-white shadow-xs transition hover:bg-[#059669] disabled:opacity-60"
          >
            {{ submittingCmp ? 'جاري الإرسال...' : 'إرسال الشكوى' }}
          </button>
        </form>
      </section>

      <!-- TAB 3: INQUIRY -->
      <section v-if="activeTab === 'inquiry'" class="mt-6 rounded-3xl border border-gray-100 bg-white p-6 shadow-sm sm:p-8">
        <div v-if="inquirySuccess" class="rounded-2xl border border-emerald-200 bg-emerald-50 p-6 text-center">
          <CheckCircle2 class="mx-auto h-12 w-12 text-emerald-600" />
          <h2 class="mt-3 text-xl font-black text-[#181A1F]">تم استلام استفسارك بنجاح</h2>
          <p class="mt-1 text-sm text-slate-600">سيتواصل معك فريق العيادة للرد على استفسارك. رقم المرجع:</p>
          <div class="mt-4 inline-block rounded-xl bg-white px-5 py-2.5 text-lg font-black text-emerald-700 shadow-xs" dir="ltr">
            #{{ inquirySuccess.lead_code }}
          </div>
          <button
            type="button"
            class="mt-6 block mx-auto rounded-xl bg-[#10B981] px-5 py-2.5 text-xs font-black text-white hover:bg-[#059669]"
            @click="inquirySuccess = null"
          >
            إرسال استفسار آخر
          </button>
        </div>

        <form v-else class="space-y-4" @submit.prevent="submitInquiry">
          <div>
            <h2 class="text-lg font-black text-[#181A1F]">استفسار عن خدمة أو سعر</h2>
            <p class="mt-1 text-xs text-slate-500">اسأل عن أي خدمة أو إجراء طبي وسيقوم فريقنا بالرد عليك.</p>
          </div>

          <div class="grid gap-4 sm:grid-cols-2">
            <div>
              <label class="mb-1.5 block text-xs font-extrabold text-slate-700">الاسم الكامل *</label>
              <input
                v-model="inqForm.customer_name"
                type="text"
                required
                class="w-full rounded-xl border border-gray-200 px-3.5 py-2.5 text-sm outline-none focus:border-emerald-500"
              />
            </div>
            <div>
              <label class="mb-1.5 block text-xs font-extrabold text-slate-700">رقم الهاتف *</label>
              <input
                v-model="inqForm.customer_phone"
                type="tel"
                required
                dir="ltr"
                class="w-full rounded-xl border border-gray-200 px-3.5 py-2.5 text-sm outline-none focus:border-emerald-500"
              />
            </div>
          </div>

          <div>
            <label class="mb-1.5 block text-xs font-extrabold text-slate-700">موضوع الاستفسار *</label>
            <input
              v-model="inqForm.interest"
              type="text"
              required
              placeholder="مثال: أسعار تقويم الأسنان أو أوقات دوام د. سارة"
              class="w-full rounded-xl border border-gray-200 px-3.5 py-2.5 text-sm outline-none focus:border-emerald-500"
            />
          </div>

          <div>
            <label class="mb-1.5 block text-xs font-extrabold text-slate-700">تفاصيل الاستفسار *</label>
            <textarea
              v-model="inqForm.notes"
              rows="4"
              required
              placeholder="اكتب استفسارك بالتفصيل..."
              class="w-full rounded-xl border border-gray-200 px-3.5 py-2.5 text-sm outline-none focus:border-emerald-500"
            ></textarea>
          </div>

          <p v-if="inqError" class="rounded-xl bg-red-50 px-3.5 py-2.5 text-xs font-bold text-red-600">{{ inqError }}</p>

          <button
            type="submit"
            :disabled="submittingInq"
            class="w-full rounded-xl bg-[#10B981] py-3 text-sm font-black text-white shadow-xs transition hover:bg-[#059669] disabled:opacity-60"
          >
            {{ submittingInq ? 'جاري الإرسال...' : 'إرسال الاستفسار' }}
          </button>
        </form>
      </section>
    </div>
  </div>
</template>

<script setup lang="ts">
import {
  AlertCircle,
  CalendarCheck,
  CheckCircle2,
  Clock,
  HelpCircle,
  MapPin,
  MessageSquareWarning,
  Phone,
  Stethoscope,
} from 'lucide-vue-next'

definePageMeta({
  layout: false,
})

const route = useRoute()
const config = useRuntimeConfig()
const slug = computed(() => String(route.params.slug || ''))
const apiBase = computed(() => config.public.apiBase)

const loading = ref(true)
const loadError = ref('')
const clinic = ref<any>(null)
const activeTab = ref<'appointment' | 'complaint' | 'inquiry'>('appointment')

// Appointment form
const submittingApt = ref(false)
const aptError = ref('')
const bookingSuccess = ref<any>(null)
const receiptFile = ref<File | null>(null)
const aptForm = reactive({
  customer_name: '',
  customer_phone: '',
  appointment_date: '',
  appointment_time: '',
  doctor_name: '',
  shift: '',
  deposit_reference: '',
  form_data: {} as Record<string, any>,
})

// Complaint form
const submittingCmp = ref(false)
const cmpError = ref('')
const complaintSuccess = ref<any>(null)
const cmpForm = reactive({
  customer_name: '',
  customer_phone: '',
  subject: '',
  details: '',
})

// Inquiry form
const submittingInq = ref(false)
const inqError = ref('')
const inquirySuccess = ref<any>(null)
const inqForm = reactive({
  customer_name: '',
  customer_phone: '',
  interest: '',
  notes: '',
})

const selectedDoctor = computed(() => {
  if (!clinic.value?.booking?.doctor_schedule_enabled || !aptForm.doctor_name) return null
  return clinic.value.booking.doctors?.find((d: any) => d.name === aptForm.doctor_name) || null
})

const registrationClosedMessage = computed(() => {
  const b = clinic.value?.booking
  if (!b) return ''
  if (selectedDoctor.value?.registration_status && !selectedDoctor.value.registration_status.open) {
    return selectedDoctor.value.registration_status.message || 'التسجيل لهذا الطبيب مغلق حالياً وفقاً لإعدادات العيادة.'
  }
  if (b.registration_status && !b.registration_status.open) {
    return b.registration_status.message || 'التسجيل مغلق حالياً وفقاً لإعدادات العيادة.'
  }
  return ''
})

const customBookingFields = computed(() => {
  const fields = clinic.value?.booking?.fields || []
  const excluded = new Set(['name', 'customer_name', 'phone', 'customer_phone'])
  return fields.filter((f: any) => !excluded.has(String(f.key || '').toLowerCase()))
})

const availableDatesForSelection = computed(() => {
  if (!clinic.value?.booking) return []
  if (clinic.value.booking.doctor_schedule_enabled && selectedDoctor.value) {
    const slots = selectedDoctor.value.available_slots || []
    const seen = new Set<string>()
    const dates: Array<{ date: string; label: string }> = []
    for (const s of slots) {
      const dateStr = String(s.date || '').slice(0, 10)
      if (!dateStr || seen.has(dateStr)) continue
      seen.add(dateStr)
      dates.push({
        date: dateStr,
        label: s.arabic_day ? `${s.arabic_day} — ${dateStr}` : dateStr,
      })
    }
    return dates
  }
  return (clinic.value.booking.available_dates || []).map((d: any) => {
    const dateStr = String(d.date || d).slice(0, 10)
    return {
      date: dateStr,
      label: d.label || (d.arabic_day ? `${d.arabic_day} — ${dateStr}` : dateStr),
    }
  })
})

const availableShiftsForDate = computed(() => {
  if (!selectedDoctor.value || !aptForm.appointment_date) return []
  return (selectedDoctor.value.available_slots || []).filter(
    (s: any) => String(s.date || '').slice(0, 10) === aptForm.appointment_date
  )
})

watch(
  () => [aptForm.doctor_name, aptForm.appointment_date],
  () => {
    if (availableDatesForSelection.value.length && !availableDatesForSelection.value.some((d: any) => d.date === aptForm.appointment_date)) {
      aptForm.appointment_date = availableDatesForSelection.value[0]?.date || ''
    } else if (!availableDatesForSelection.value.length && clinic.value?.booking?.doctor_schedule_enabled) {
      aptForm.appointment_date = ''
    }
    if (availableShiftsForDate.value.length) {
      const currentValid = availableShiftsForDate.value.some((s: any) => s.shift === aptForm.shift)
      if (!currentValid) {
        aptForm.shift = availableShiftsForDate.value[0].shift
        aptForm.appointment_time = availableShiftsForDate.value[0].start_time || ''
      }
    } else {
      aptForm.shift = ''
    }
  }
)

watch(
  () => aptForm.shift,
  (val) => {
    const matched = availableShiftsForDate.value.find((s: any) => s.shift === val)
    if (matched) {
      aptForm.appointment_time = matched.start_time || ''
    }
  }
)

function onReceiptChange(e: Event) {
  const input = e.target as HTMLInputElement
  receiptFile.value = input.files?.[0] || null
}

function resetAppointmentForm() {
  bookingSuccess.value = null
  aptForm.appointment_date = ''
  aptForm.appointment_time = ''
  aptForm.deposit_reference = ''
  aptForm.form_data = {}
  receiptFile.value = null
  refreshClinicSilently()
}

async function fetchClinic() {
  loading.value = true
  loadError.value = ''
  try {
    clinic.value = await $fetch(`${apiBase.value}/clinic/${slug.value}`)
    if (clinic.value?.booking?.doctor_schedule_enabled && clinic.value?.booking?.doctors?.length && !aptForm.doctor_name) {
      aptForm.doctor_name = clinic.value.booking.doctors[0].name
    }
  } catch (err: any) {
    loadError.value = err?.data?.message || 'تعذر العثور على بوابة العيادة المطلوبة.'
  } finally {
    loading.value = false
  }
}

async function submitAppointment() {
  submittingApt.value = true
  aptError.value = ''
  try {
    const fd = new FormData()
    fd.append('customer_name', aptForm.customer_name)
    fd.append('customer_phone', aptForm.customer_phone)
    fd.append('appointment_date', aptForm.appointment_date)
    if (aptForm.appointment_time) fd.append('appointment_time', aptForm.appointment_time)
    if (aptForm.doctor_name) fd.append('doctor_name', aptForm.doctor_name)
    if (aptForm.shift) fd.append('shift', aptForm.shift)
    if (aptForm.deposit_reference) fd.append('deposit_reference', aptForm.deposit_reference)
    if (receiptFile.value) fd.append('deposit_receipt', receiptFile.value)
    Object.entries(aptForm.form_data).forEach(([k, v]) => {
      if (v !== undefined && v !== null && v !== '') {
        fd.append(`form_data[${k}]`, String(v))
      }
    })

    const res: any = await $fetch(`${apiBase.value}/clinic/${slug.value}/appointments`, {
      method: 'POST',
      body: fd,
    })
    bookingSuccess.value = res.appointment
  } catch (err: any) {
    aptError.value = err?.data?.message || 'تعذر إرسال طلب الحجز، يرجى التحقق من البيانات.'
  } finally {
    submittingApt.value = false
  }
}

async function submitComplaint() {
  submittingCmp.value = true
  cmpError.value = ''
  try {
    const res: any = await $fetch(`${apiBase.value}/clinic/${slug.value}/complaints`, {
      method: 'POST',
      body: cmpForm,
    })
    complaintSuccess.value = res.complaint
    cmpForm.subject = ''
    cmpForm.details = ''
  } catch (err: any) {
    cmpError.value = err?.data?.message || 'تعذر إرسال الشكوى، يرجى المحاولة مرة أخرى.'
  } finally {
    submittingCmp.value = false
  }
}

async function submitInquiry() {
  submittingInq.value = true
  inqError.value = ''
  try {
    const res: any = await $fetch(`${apiBase.value}/clinic/${slug.value}/inquiries`, {
      method: 'POST',
      body: inqForm,
    })
    inquirySuccess.value = res.inquiry
    inqForm.interest = ''
    inqForm.notes = ''
  } catch (err: any) {
    inqError.value = err?.data?.message || 'تعذر إرسال الاستفسار، يرجى المحاولة مرة أخرى.'
  } finally {
    submittingInq.value = false
  }
}

async function refreshClinicSilently() {
  try {
    clinic.value = await $fetch(`${apiBase.value}/clinic/${slug.value}`)
  } catch {
    // silent refresh
  }
}

onMounted(() => {
  fetchClinic()
  window.addEventListener('focus', refreshClinicSilently)
})

onUnmounted(() => {
  window.removeEventListener('focus', refreshClinicSilently)
})
</script>
