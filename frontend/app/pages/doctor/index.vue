<template>
  <div dir="rtl" class="min-h-screen bg-[#F6F7F9] text-[#181A1F]">
    <!-- Top Header -->
    <header class="sticky top-0 z-20 border-b border-gray-200/80 bg-white/95 backdrop-blur">
      <div class="mx-auto flex max-w-4xl items-center justify-between gap-3 px-4 py-3.5 sm:px-6">
        <div class="flex items-center gap-3 min-w-0">
          <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-2xl bg-emerald-50 text-emerald-700">
            <Stethoscope class="h-5 w-5" />
          </div>
          <div class="min-w-0">
            <p class="truncate text-xs font-bold text-emerald-700">{{ portal?.company?.name || 'بوابة الأطباء' }}</p>
            <h1 class="truncate text-base font-black text-[#181A1F] sm:text-lg">
              {{ portal?.doctor?.name || user?.name || 'لوحة الطبيب' }}
            </h1>
          </div>
        </div>

        <div class="flex items-center gap-2 shrink-0">
          <button
            type="button"
            :disabled="loading"
            class="inline-flex items-center gap-1.5 rounded-xl border border-gray-200 bg-white px-3 py-2 text-xs font-extrabold text-slate-700 transition hover:bg-slate-50"
            @click="loadDashboard"
          >
            <RefreshCw class="h-3.5 w-3.5" :class="{ 'animate-spin': loading }" />
            <span class="hidden sm:inline">تحديث</span>
          </button>
          <button
            type="button"
            class="inline-flex items-center gap-1.5 rounded-xl border border-rose-200 bg-rose-50 px-3 py-2 text-xs font-extrabold text-rose-700 transition hover:bg-rose-100"
            @click="logout"
          >
            <LogOut class="h-3.5 w-3.5" />
            <span>خروج</span>
          </button>
        </div>
      </div>
    </header>

    <main class="mx-auto max-w-4xl space-y-5 px-4 py-6 sm:px-6">
      <!-- Loading -->
      <div v-if="loading && !portal" class="rounded-2xl border border-gray-200 bg-white p-12 text-center">
        <Loader2 class="mx-auto h-7 w-7 animate-spin text-[#10B981]" />
        <p class="mt-3 text-sm font-bold text-slate-500">جاري تحميل جدول مناوباتك اليوم...</p>
      </div>

      <!-- Error -->
      <div v-else-if="loadError" class="rounded-2xl border border-rose-200 bg-rose-50 p-6 text-center space-y-2">
        <AlertCircle class="mx-auto h-7 w-7 text-rose-600" />
        <p class="text-sm font-black text-rose-800">{{ loadError }}</p>
      </div>

      <template v-else-if="portal">
        <!-- Summary Strip -->
        <div class="rounded-2xl border border-gray-200/80 bg-white p-5">
          <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
            <div>
              <div class="flex flex-wrap items-center gap-2">
                <span class="rounded-lg bg-emerald-50 px-2.5 py-1 text-xs font-black text-emerald-700">
                  {{ portal.today_arabic_day }} · {{ portal.today_date }}
                </span>
                <span v-if="portal.doctor?.specialty" class="rounded-lg bg-slate-100 px-2.5 py-1 text-xs font-bold text-slate-600">
                  {{ portal.doctor.specialty }}
                </span>
              </div>
              <p class="mt-2 text-xs font-medium text-slate-500">
                يمكنك تقديم عذر عدم الحضور قبل بداية المناوبة بـ
                <strong class="font-black text-[#181A1F]">{{ formatHoursArabic(portal.cutoff_hours) }}</strong>
                على الأقل — ويختفي زر الاعتذار تلقائياً فور انتهاء المهلة.
              </p>
            </div>
            <div class="shrink-0 rounded-xl border border-slate-100 bg-slate-50 px-4 py-2.5 text-center">
              <p class="text-[11px] font-bold text-slate-400">الوقت الحالي (توقيت المستشفى)</p>
              <p class="mt-0.5 tabular-nums text-lg font-black text-[#181A1F]" dir="ltr">{{ liveClockStr }}</p>
            </div>
          </div>
        </div>

        <!-- Today's Shifts -->
        <section class="space-y-3">
          <h2 class="text-sm font-black text-slate-700">مناوباتك المجدولة اليوم</h2>

          <div v-if="!portal.shifts?.length" class="rounded-2xl border border-dashed border-gray-200 bg-white p-10 text-center space-y-2">
            <CalendarOff class="mx-auto h-8 w-8 text-slate-300" />
            <p class="text-sm font-black text-slate-600">لا توجد مناوبة مجدولة لك اليوم ({{ portal.today_arabic_day }})</p>
            <p class="text-xs text-slate-400">سيظهر جدول عيادتك وزر تقديم العذر تلقائياً في أيام دوامك المعتمدة.</p>
          </div>

          <div v-else class="grid grid-cols-1 gap-4 md:grid-cols-2">
            <div
              v-for="shift in portal.shifts"
              :key="shift.shift"
              class="flex flex-col justify-between rounded-2xl border bg-white p-5 shadow-2xs transition"
              :class="shift.absence ? 'border-amber-200 bg-amber-50/20' : 'border-gray-200/90'"
            >
              <div class="space-y-3">
                <div class="flex items-start justify-between gap-2">
                  <div>
                    <h3 class="text-base font-black text-[#181A1F]">{{ shift.shift_label }}</h3>
                    <p class="mt-0.5 flex items-center gap-1.5 text-xs font-bold text-slate-500">
                      <Clock class="h-3.5 w-3.5 text-emerald-600" />
                      <span dir="ltr">{{ shift.start_time }} - {{ shift.end_time }}</span>
                    </p>
                  </div>

                  <span
                    class="inline-flex items-center gap-1 rounded-full px-2.5 py-1 text-[11px] font-black"
                    :class="shift.absence
                      ? 'bg-amber-100 text-amber-800'
                      : isShiftOpenForAbsence(shift)
                        ? 'bg-emerald-50 text-emerald-700'
                        : 'bg-slate-100 text-slate-500'"
                  >
                    {{ shift.absence ? 'تم تقديم اعتذار' : (isShiftOpenForAbsence(shift) ? 'متاح للاعتذار' : 'انتهت المهلة') }}
                  </span>
                </div>

                <!-- Metrics -->
                <div class="grid grid-cols-2 gap-2.5 rounded-xl bg-slate-50/90 p-3">
                  <div>
                    <p class="text-[11px] font-bold text-slate-400">المراجعون المسجلون اليوم</p>
                    <p class="mt-0.5 tabular-nums text-base font-black text-[#181A1F]">
                      {{ shift.affected_appointments_count }} مراجع
                    </p>
                  </div>
                  <div>
                    <p class="text-[11px] font-bold text-slate-400">آخر موعد لتقديم العذر</p>
                    <p class="mt-0.5 tabular-nums text-base font-black text-[#181A1F]" dir="ltr">
                      {{ shift.cutoff_time_formatted }}
                    </p>
                  </div>
                </div>

                <!-- Already Submitted Absence State -->
                <div v-if="shift.absence" class="rounded-xl border border-amber-200 bg-amber-50/80 p-3.5 space-y-1.5">
                  <div class="flex items-center justify-between gap-2">
                    <span class="text-xs font-black text-amber-900">✅ تم إرسال اعتذارك لإدارة المستشفى</span>
                    <span class="rounded-md bg-white px-2 py-0.5 text-[10px] font-black text-amber-800">
                      {{ shift.absence.status_label }}
                    </span>
                  </div>
                  <p class="text-xs leading-relaxed text-amber-950">
                    <strong>العذر:</strong> {{ shift.absence.reason }}
                  </p>
                  <p class="text-[11px] text-amber-700">
                    وقت التقديم: {{ shift.absence.submitted_at }} · في حال الرغبة بإلغاء الاعتذار يرجى التواصل مع مدير المستشفى.
                  </p>
                </div>

                <!-- Live Countdown & Action Button (auto-hides the second cutoff expires!) -->
                <div v-else-if="isShiftOpenForAbsence(shift)" class="space-y-3 pt-1">
                  <div class="flex items-center justify-between rounded-xl border border-emerald-200/80 bg-emerald-50/60 px-3.5 py-2.5">
                    <span class="text-xs font-extrabold text-emerald-800">الوقت المتبقي لتقديم العذر:</span>
                    <span class="tabular-nums text-sm font-black text-emerald-900" dir="ltr">
                      {{ formatCountdown(remainingSeconds(shift)) }}
                    </span>
                  </div>

                  <button
                    type="button"
                    class="flex w-full items-center justify-center gap-2 rounded-xl bg-rose-600 px-4 py-3 text-xs font-black text-white shadow-xs transition hover:bg-rose-700 sm:text-sm"
                    @click="openAbsenceModal(shift)"
                  >
                    <AlertTriangle class="h-4 w-4" />
                    <span>لن أتمكن من الحضور اليوم (تقديم عذر)</span>
                  </button>
                </div>

                <!-- Cutoff Passed -> Button Automatically Hidden -->
                <div v-else class="rounded-xl border border-slate-200 bg-slate-50 p-3.5 text-xs font-bold text-slate-600">
                  <div class="flex items-start gap-2">
                    <Lock class="mt-0.5 h-4 w-4 shrink-0 text-slate-400" />
                    <p class="leading-relaxed">
                      انتهى الوقت المسموح لتقديم الاعتذار عن هذه الفترة (قبل الدوام بـ {{ formatHoursArabic(shift.cutoff_hours) }}).
                      في الحالات الطارئة يرجى التواصل مع إدارة المستشفى مباشرة.
                    </p>
                  </div>
                </div>
              </div>
            </div>
          </div>
        </section>

        <!-- Absence History -->
        <section class="rounded-2xl border border-gray-200/80 bg-white overflow-hidden">
          <div class="border-b border-gray-100 px-5 py-3.5">
            <h2 class="text-sm font-black text-[#181A1F]">سجل اعتذاراتي السابقة</h2>
          </div>
          <div v-if="!portal.history?.length" class="p-8 text-center text-xs font-bold text-slate-400">
            لا توجد اعتذارات مسجّلة سابقاً.
          </div>
          <div v-else class="divide-y divide-gray-100">
            <div
              v-for="item in portal.history"
              :key="item.id"
              class="flex flex-col gap-2 px-5 py-3.5 sm:flex-row sm:items-center sm:justify-between"
            >
              <div class="min-w-0 space-y-1">
                <div class="flex flex-wrap items-center gap-2">
                  <span class="text-xs font-black text-[#181A1F]">{{ item.absence_date }}</span>
                  <span class="rounded-md bg-slate-100 px-2 py-0.5 text-[11px] font-bold text-slate-700">
                    {{ item.shift_label }}
                  </span>
                  <span class="text-[11px] font-bold text-slate-400">
                    ({{ item.affected_appointments_count }} مراجع)
                  </span>
                </div>
                <p class="text-xs text-slate-600">{{ item.reason }}</p>
              </div>
              <div class="shrink-0 text-end">
                <span
                  class="inline-flex rounded-full px-2.5 py-1 text-[11px] font-black"
                  :class="item.status === 'cancelled'
                    ? 'bg-slate-100 text-slate-500 line-through'
                    : item.status === 'acknowledged'
                      ? 'bg-emerald-50 text-emerald-700'
                      : 'bg-amber-50 text-amber-800'"
                >
                  {{ item.status_label }}
                </span>
                <p class="mt-1 text-[10px] text-slate-400">{{ item.submitted_at }}</p>
              </div>
            </div>
          </div>
        </section>
      </template>
    </main>

    <!-- Submit Excuse Modal -->
    <UiModalDialog
      :open="modalOpen"
      :title="`تقديم عذر عدم الحضور — ${selectedShift?.shift_label || ''}`"
      @close="modalOpen = false"
    >
      <div class="space-y-4">
        <div class="rounded-xl border border-amber-200 bg-amber-50/80 p-3.5 text-xs leading-relaxed text-amber-950">
          <p class="font-black">تنبيه مهم قبل الإرسال:</p>
          <p class="mt-1">
            سيتم إبلاغ إدارة المستشفى فوراً باعتذارك وإيقاف استقبال حجوزات جديدة لهذه الفترة
            (المسجلون حالياً: <strong>{{ selectedShift?.affected_appointments_count ?? 0 }} مراجع</strong>).
            <strong>لا يمكن إلغاء الاعتذار بعد إرساله إلا عن طريق مدير المستشفى.</strong>
          </p>
        </div>

        <div>
          <label class="mb-1.5 block text-xs font-extrabold text-slate-700">سبب الاعتذار *</label>
          <textarea
            v-model="excuseReason"
            rows="4"
            placeholder="اكتب سبب عدم تمكنك من الحضور اليوم بشكل مختصر وواضح..."
            class="w-full rounded-xl border border-gray-200 px-3.5 py-2.5 text-sm focus:border-[#10B981] focus:outline-none"
          ></textarea>
        </div>

        <div class="flex justify-end gap-2 pt-1">
          <button
            type="button"
            class="rounded-xl border border-gray-200 px-4 py-2 text-xs font-bold text-slate-600 hover:bg-slate-50"
            @click="modalOpen = false"
          >
            تراجع
          </button>
          <button
            type="button"
            :disabled="submitting || excuseReason.trim().length < 3"
            class="inline-flex items-center gap-2 rounded-xl bg-rose-600 px-5 py-2 text-xs font-black text-white hover:bg-rose-700 disabled:opacity-50"
            @click="submitExcuse"
          >
            <Loader2 v-if="submitting" class="h-4 w-4 animate-spin" />
            <span>{{ submitting ? 'جاري الإرسال...' : 'تأكيد وإرسال العذر للإدارة' }}</span>
          </button>
        </div>
      </div>
    </UiModalDialog>
  </div>
</template>

<script setup lang="ts">
import {
  Stethoscope,
  RefreshCw,
  LogOut,
  Loader2,
  AlertCircle,
  AlertTriangle,
  Clock,
  Lock,
  CalendarOff,
} from 'lucide-vue-next'

definePageMeta({
  middleware: 'auth',
})

const { request, extractErrorMessage } = useApi()
const { user, logout } = useAuth()
const toast = useToast()

const loading = ref(true)
const loadError = ref('')
const portal = ref<any>(null)

// Live clock synchronized to hospital server timestamp so button disappears automatically at exact cutoff second
const nowMs = ref(Date.now())
const serverOffsetMs = ref(0)
let clockInterval: ReturnType<typeof setInterval> | null = null

const liveNowMs = computed(() => nowMs.value + serverOffsetMs.value)

const liveClockStr = computed(() => {
  const tz = portal.value?.timezone || 'Asia/Riyadh'
  try {
    return new Intl.DateTimeFormat('en-GB', {
      timeZone: tz,
      hour: '2-digit',
      minute: '2-digit',
      second: '2-digit',
      hour12: false,
    }).format(new Date(liveNowMs.value))
  } catch {
    return new Date(liveNowMs.value).toLocaleTimeString('en-GB', { hour12: false })
  }
})

const remainingSeconds = (shift: any): number => {
  if (!shift?.cutoff_at_iso) return 0
  const cutoffMs = Date.parse(shift.cutoff_at_iso)
  if (Number.isNaN(cutoffMs)) return 0
  return Math.max(0, Math.floor((cutoffMs - liveNowMs.value) / 1000))
}

const isShiftOpenForAbsence = (shift: any): boolean => {
  return !shift?.absence && remainingSeconds(shift) > 0
}

const formatCountdown = (totalSec: number): string => {
  const hrs = Math.floor(totalSec / 3600)
  const mins = Math.floor((totalSec % 3600) / 60)
  const secs = totalSec % 60
  return [hrs, mins, secs].map((n) => String(n).padStart(2, '0')).join(':')
}

const formatHoursArabic = (hours: number): string => {
  const h = Number(hours || 3)
  if (h === 1) return 'ساعة واحدة'
  if (h === 2) return 'ساعتين'
  if (h >= 3 && h <= 10 && Number.isInteger(h)) return `${h} ساعات`
  return `${h} ساعة`
}

const modalOpen = ref(false)
const selectedShift = ref<any>(null)
const excuseReason = ref('')
const submitting = ref(false)

const openAbsenceModal = (shift: any) => {
  if (!isShiftOpenForAbsence(shift)) {
    toast.warning('انتهت المهلة', 'لقد انتهى الوقت المسموح لتقديم العذر لهذه الفترة.')
    return
  }
  selectedShift.value = shift
  excuseReason.value = ''
  modalOpen.value = true
}

const loadDashboard = async () => {
  loading.value = true
  loadError.value = ''
  try {
    const res = await request<any>('/doctor/dashboard')
    portal.value = res
    if (res?.now_iso) {
      const serverMs = Date.parse(res.now_iso)
      if (!Number.isNaN(serverMs)) {
        serverOffsetMs.value = serverMs - Date.now()
      }
    }
  } catch (err: any) {
    loadError.value = extractErrorMessage(err, 'تعذر تحميل لوحة الطبيب.')
  } finally {
    loading.value = false
  }
}

const submitExcuse = async () => {
  if (!selectedShift.value) return
  if (excuseReason.value.trim().length < 3) {
    toast.warning('تنبيه', 'يرجى كتابة سبب الاعتذار.')
    return
  }
  submitting.value = true
  try {
    const res = await request<any>('/doctor/absences', {
      method: 'POST',
      body: {
        shift: selectedShift.value.shift,
        reason: excuseReason.value.trim(),
      },
    })
    toast.success(res.message || 'تم إرسال اعتذارك للإدارة بنجاح')
    modalOpen.value = false
    await loadDashboard()
  } catch (err: any) {
    toast.error('تعذر تقديم الاعتذار', extractErrorMessage(err))
    await loadDashboard()
  } finally {
    submitting.value = false
  }
}

onMounted(() => {
  loadDashboard()
  clockInterval = setInterval(() => {
    nowMs.value = Date.now()
  }, 1000)
})

onUnmounted(() => {
  if (clockInterval) clearInterval(clockInterval)
})
</script>
