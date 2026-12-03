<template>
  <div dir="rtl" class="min-h-screen bg-[#F8FAFC] text-[#181A1F]">
    <div v-if="loading" class="mx-auto max-w-3xl px-4 py-16 text-center">
      <div class="mx-auto h-10 w-10 animate-spin rounded-full border-4 border-emerald-500 border-t-transparent"></div>
      <p class="mt-4 text-sm font-bold text-slate-500">جاري تحميل جدول الملعب...</p>
    </div>

    <div v-else-if="loadError" class="mx-auto max-w-xl px-4 py-20 text-center">
      <div class="rounded-3xl border border-gray-100 bg-white p-8 shadow-sm">
        <h1 class="text-xl font-black text-[#181A1F]">بوابة الملعب غير متاحة</h1>
        <p class="mt-2 text-sm text-slate-500">{{ loadError }}</p>
      </div>
    </div>

    <div v-else-if="portal" class="mx-auto max-w-4xl px-4 py-8 sm:py-10">
      <header class="rounded-3xl border border-gray-100 bg-white p-6 shadow-sm sm:p-8">
        <span class="inline-flex items-center gap-1.5 rounded-full bg-emerald-50 px-3 py-1 text-xs font-extrabold text-emerald-700">
          بوابة حجز الملاعب
        </span>
        <h1 class="mt-3 text-2xl font-black text-[#181A1F] sm:text-3xl">{{ portal.company.name }}</h1>
        <p class="mt-1 text-sm text-slate-500">اختر الملعب والتاريخ والمدة (ساعة أو ساعتين متتاليتين) أو احجز اشتراكاً أسبوعياً دائماً.</p>
      </header>

      <div v-if="bookingResult" class="mt-6 rounded-3xl border border-emerald-200 bg-emerald-50 p-6 text-center shadow-sm">
        <h2 class="text-xl font-black text-[#181A1F]">تم تأكيد حجز الملعب بنجاح</h2>
        <p v-if="bookingResult.recurring_group_id" class="mt-1 text-xs font-bold text-emerald-700">
          حجز دائم أسبوعي (رقم المجموعة: {{ bookingResult.recurring_group_id }})
        </p>
        <div class="mt-4 flex flex-wrap justify-center gap-2">
          <div
            v-for="apt in bookingResult.appointments"
            :key="apt.id"
            class="rounded-xl bg-white px-4 py-2 text-xs font-black text-[#181A1F] shadow-xs"
          >
            #{{ apt.booking_code }} • {{ apt.appointment_date }} ({{ apt.appointment_time }})
          </div>
        </div>
        <button
          type="button"
          class="mt-6 rounded-xl bg-[#10B981] px-5 py-2.5 text-xs font-black text-white hover:bg-[#059669]"
          @click="bookingResult = null; fetchSlots()"
        >
          حجز موعد آخر
        </button>
      </div>

      <form v-else class="mt-6 space-y-6 rounded-3xl border border-gray-100 bg-white p-6 shadow-sm sm:p-8" @submit.prevent="submitBooking">
        <!-- Stadiums -->
        <div v-if="portal.stadiums?.length" class="space-y-2">
          <label class="block text-xs font-extrabold text-slate-700">اختر الملعب</label>
          <div class="grid gap-2.5 sm:grid-cols-2">
            <button
              v-for="st in portal.stadiums"
              :key="st.name"
              type="button"
              class="rounded-2xl border p-3.5 text-right transition"
              :class="selectedStadium === st.name ? 'border-emerald-500 bg-emerald-50/70' : 'border-gray-200 hover:border-gray-300'"
              @click="selectedStadium = st.name; fetchSlots()"
            >
              <div class="text-sm font-black text-[#181A1F]">{{ st.name }}</div>
              <div class="mt-0.5 text-xs text-slate-500">
                {{ st.size || 'ملعب' }} • ساعة: {{ st.price_1h }} • ساعتان: {{ st.price_2h }}
              </div>
            </button>
          </div>
        </div>

        <!-- Date + Duration + Recurring -->
        <div class="grid gap-4 sm:grid-cols-3">
          <div>
            <label class="mb-1.5 block text-xs font-extrabold text-slate-700">التاريخ</label>
            <input
              v-model="selectedDate"
              type="date"
              required
              class="w-full rounded-xl border border-gray-200 px-3.5 py-2.5 text-sm outline-none focus:border-emerald-500"
              @change="fetchSlots()"
            />
          </div>

          <div>
            <label class="mb-1.5 block text-xs font-extrabold text-slate-700">مدة الحجز</label>
            <div class="grid grid-cols-2 gap-2">
              <button
                type="button"
                class="rounded-xl border py-2.5 text-xs font-black transition"
                :class="duration === 1 ? 'border-emerald-500 bg-[#10B981] text-white' : 'border-gray-200 text-slate-600'"
                @click="duration = 1; fetchSlots()"
              >
                ساعة واحدة
              </button>
              <button
                type="button"
                class="rounded-xl border py-2.5 text-xs font-black transition"
                :class="duration === 2 ? 'border-emerald-500 bg-[#10B981] text-white' : 'border-gray-200 text-slate-600'"
                @click="duration = 2; fetchSlots()"
              >
                ساعتان متتاليتان
              </button>
            </div>
          </div>

          <div>
            <label class="mb-1.5 block text-xs font-extrabold text-slate-700">نوع الحجز</label>
            <select
              v-model.number="recurringWeeks"
              class="w-full rounded-xl border border-gray-200 bg-white px-3.5 py-2.5 text-sm outline-none focus:border-emerald-500"
            >
              <option :value="1">حجز لمرة واحدة</option>
              <option :value="4">حجز دائم شهري (4 أسابيع)</option>
              <option :value="8">حجز دائم شهرين (8 أسابيع)</option>
            </select>
          </div>
        </div>

        <!-- Available Slots -->
        <div class="space-y-2">
          <label class="block text-xs font-extrabold text-slate-700">الأوقات المتاحة ({{ duration === 2 ? 'ساعتان متتاليتان' : 'ساعة واحدة' }})</label>
          <div v-if="!portal.slots?.length" class="rounded-2xl bg-slate-50 p-4 text-center text-xs font-bold text-slate-500">
            لا توجد أوقات متاحة في هذا اليوم بهذه المدة.
          </div>
          <div v-else class="grid grid-cols-2 gap-2.5 sm:grid-cols-3">
            <button
              v-for="slot in portal.slots"
              :key="slot.start_time"
              type="button"
              class="rounded-xl border px-3 py-2.5 text-xs font-black transition"
              :class="selectedTime === slot.start_time ? 'border-emerald-500 bg-emerald-50 text-emerald-700' : 'border-gray-200 text-slate-700 hover:border-gray-300'"
              @click="selectedTime = slot.start_time"
            >
              {{ slot.label }}
            </button>
          </div>
        </div>

        <!-- Customer Info -->
        <div class="grid gap-4 sm:grid-cols-2">
          <div>
            <label class="mb-1.5 block text-xs font-extrabold text-slate-700">الاسم الكامل *</label>
            <input
              v-model="customerName"
              type="text"
              required
              class="w-full rounded-xl border border-gray-200 px-3.5 py-2.5 text-sm outline-none focus:border-emerald-500"
            />
          </div>
          <div>
            <label class="mb-1.5 block text-xs font-extrabold text-slate-700">رقم الهاتف / واتساب *</label>
            <input
              v-model="customerPhone"
              type="tel"
              required
              dir="ltr"
              class="w-full rounded-xl border border-gray-200 px-3.5 py-2.5 text-sm outline-none focus:border-emerald-500"
            />
          </div>
        </div>

        <p v-if="submitError" class="rounded-xl bg-red-50 px-3.5 py-2.5 text-xs font-bold text-red-600">{{ submitError }}</p>

        <button
          type="submit"
          :disabled="submitting || !selectedTime"
          class="w-full rounded-xl bg-[#10B981] py-3 text-sm font-black text-white shadow-xs transition hover:bg-[#059669] disabled:opacity-60"
        >
          {{ submitting ? 'جاري تأكيد الحجز...' : 'تأكيد حجز الملعب' }}
        </button>
      </form>
    </div>
  </div>
</template>

<script setup lang="ts">
definePageMeta({ layout: false })

const route = useRoute()
const config = useRuntimeConfig()
const slug = computed(() => String(route.params.slug || ''))
const apiBase = computed(() => config.public.apiBase)

const loading = ref(true)
const loadError = ref('')
const portal = ref<any>(null)
const selectedDate = ref(new Date().toISOString().slice(0, 10))
const duration = ref<1 | 2>(1)
const recurringWeeks = ref(1)
const selectedStadium = ref('')
const selectedTime = ref('')
const customerName = ref('')
const customerPhone = ref('')
const submitting = ref(false)
const submitError = ref('')
const bookingResult = ref<any>(null)

async function fetchSlots() {
  try {
    selectedTime.value = ''
    const params = new URLSearchParams({
      date: selectedDate.value,
      duration: String(duration.value),
    })
    if (selectedStadium.value) params.set('stadium', selectedStadium.value)
    const data: any = await $fetch(`${apiBase.value}/stadium/${slug.value}/slots?${params.toString()}`)
    portal.value = data
    if (!selectedStadium.value && data.stadiums?.length) {
      selectedStadium.value = data.stadiums[0].name
    }
  } catch (err: any) {
    loadError.value = err?.data?.message || 'تعذر تحميل بوابة الملعب.'
  } finally {
    loading.value = false
  }
}

async function submitBooking() {
  submitting.value = true
  submitError.value = ''
  try {
    bookingResult.value = await $fetch(`${apiBase.value}/stadium/${slug.value}/book`, {
      method: 'POST',
      body: {
        customer_name: customerName.value,
        customer_phone: customerPhone.value,
        appointment_date: selectedDate.value,
        appointment_time: selectedTime.value,
        duration_hours: duration.value,
        stadium_name: selectedStadium.value || undefined,
        recurring_weeks: recurringWeeks.value,
        is_recurring: recurringWeeks.value > 1,
      },
    })
  } catch (err: any) {
    submitError.value = err?.data?.message || 'تعذر إتمام الحجز، يرجى التحقق من المواعيد.'
  } finally {
    submitting.value = false
  }
}

onMounted(fetchSlots)
</script>
