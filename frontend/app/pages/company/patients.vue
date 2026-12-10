<template>
  <div dir="rtl" class="space-y-5">
    <!-- Header -->
    <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
      <div>
        <h1 class="text-2xl font-extrabold tracking-tight text-[#181A1F] sm:text-[26px]">ملفات المراجعين وجلسات الأسنان</h1>
        <p class="mt-1 text-xs font-medium text-slate-500 sm:text-sm">
          سجل المراجع الطبي، خطط العلاج متعددة الجلسات، الأشعة والمرفقات، ومتابعة الدفعات.
        </p>
      </div>

      <div class="flex flex-wrap items-center gap-2 self-start">
        <button
          v-if="selectedDossier"
          type="button"
          class="inline-flex items-center gap-2 rounded-xl border border-slate-200 bg-white px-3.5 py-2.5 text-xs font-semibold text-slate-700 transition-colors hover:bg-slate-50 sm:text-sm"
          @click="selectedDossier = null"
        >
          <ArrowRight class="h-4 w-4 text-slate-500" />
          <span>العودة لقائمة المراجعين</span>
        </button>

        <button
          type="button"
          class="inline-flex items-center gap-2 rounded-xl bg-[#10B981] px-4 py-2.5 text-xs font-bold text-white transition-colors hover:bg-[#059669] sm:text-sm"
          @click="openPatientModal()"
        >
          <Plus class="h-4 w-4" />
          <span>مراجع جديد</span>
        </button>
      </div>
    </div>

    <!-- ==================== LIST VIEW ==================== -->
    <template v-if="!selectedDossier">
      <!-- KPI Strip -->
      <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
        <div class="rounded-2xl border border-slate-200/80 bg-white p-4">
          <p class="text-xs font-semibold text-slate-500">إجمالي المراجعين</p>
          <p class="mt-1 tabular-nums text-2xl font-extrabold text-[#181A1F]">{{ counts.total_patients ?? 0 }}</p>
        </div>
        <div class="rounded-2xl border border-slate-200/80 bg-white p-4">
          <p class="text-xs font-semibold text-slate-500">خطط علاج نشطة</p>
          <p class="mt-1 tabular-nums text-2xl font-extrabold text-[#10B981]">{{ counts.active_plans ?? 0 }}</p>
        </div>
        <div class="rounded-2xl border border-slate-200/80 bg-white p-4">
          <p class="text-xs font-semibold text-slate-500">إجمالي الجلسات المنجزة</p>
          <p class="mt-1 tabular-nums text-2xl font-extrabold text-[#181A1F]">{{ counts.completed_sessions ?? 0 }}</p>
        </div>
      </div>

      <!-- Search Bar -->
      <div class="rounded-2xl border border-slate-200/80 bg-white p-4">
        <div class="relative max-w-md">
          <Search class="pointer-events-none absolute right-3.5 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" />
          <input
            v-model="searchQuery"
            type="text"
            placeholder="ابحث باسم المراجع أو رقم الجوال..."
            class="w-full rounded-xl border border-slate-200 py-2.5 pr-10 pl-3.5 text-xs font-medium text-[#181A1F] focus:border-[#10B981] focus:outline-none sm:text-sm"
            @input="loadPatients"
          />
        </div>
      </div>

      <!-- Patients Table -->
      <div class="overflow-x-auto rounded-2xl border border-slate-200/80 bg-white">
        <table class="w-full min-w-[760px] text-right text-xs">
          <thead class="border-b border-slate-200/80 bg-slate-50/70 font-bold text-slate-600">
            <tr>
              <th class="px-4 py-3.5">المراجع</th>
              <th class="px-4 py-3.5">تنبيهات طبية</th>
              <th class="px-4 py-3.5">الخطط النشطة</th>
              <th class="px-4 py-3.5">الجلسات</th>
              <th class="px-4 py-3.5">المتبقي المالي</th>
              <th class="px-4 py-3.5">آخر زيارة</th>
              <th class="px-4 py-3.5">الملف</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-slate-100">
            <tr v-if="loadingList">
              <td colspan="7" class="px-4 py-8 text-center font-medium text-slate-400">جاري تحميل الملفات...</td>
            </tr>
            <tr v-else-if="!patients.length">
              <td colspan="7" class="px-4 py-10 text-center font-medium text-slate-400">
                لا توجد ملفات مراجعين مطابقة. أضف مراجعاً جديداً للبدء.
              </td>
            </tr>
            <tr
              v-for="p in patients"
              :key="p.id"
              class="cursor-pointer transition-colors hover:bg-slate-50/60"
              @click="openDossier(p.id)"
            >
              <td class="px-4 py-3.5">
                <div class="font-bold text-[#181A1F]">{{ p.name }}</div>
                <div dir="ltr" class="tabular-nums text-[11px] text-slate-500">{{ p.phone }}</div>
              </td>
              <td class="px-4 py-3.5">
                <div v-if="p.medical_alerts?.length" class="flex flex-wrap gap-1">
                  <span
                    v-for="alert in p.medical_alerts"
                    :key="alert"
                    class="rounded-full bg-rose-50 px-2 py-0.5 text-[11px] font-semibold text-rose-700"
                  >
                    {{ alert }}
                  </span>
                </div>
                <span v-else class="text-slate-400">لا يوجد</span>
              </td>
              <td class="tabular-nums px-4 py-3.5 font-semibold text-slate-700">{{ p.active_plans_count }} / {{ p.plans_count }}</td>
              <td class="tabular-nums px-4 py-3.5 font-semibold text-slate-700">{{ p.sessions_count }}</td>
              <td class="tabular-nums px-4 py-3.5 font-bold" :class="p.balance_due > 0 ? 'text-amber-700' : 'text-emerald-700'">
                {{ p.balance_due }}
              </td>
              <td class="tabular-nums px-4 py-3.5 text-slate-500">{{ p.last_visit_date || '—' }}</td>
              <td class="px-4 py-3.5">
                <button
                  type="button"
                  class="rounded-lg border border-slate-200 bg-white px-3 py-1.5 text-[11px] font-semibold text-slate-700 transition-colors hover:bg-slate-50"
                  @click.stop="openDossier(p.id)"
                >
                  فتح الملف
                </button>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    </template>

    <!-- ==================== PATIENT DOSSIER VIEW ==================== -->
    <template v-else>
      <!-- Patient Header Card -->
      <div class="rounded-2xl border border-slate-200/80 bg-white p-5 space-y-4">
        <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
          <div>
            <div class="flex flex-wrap items-center gap-2.5">
              <h2 class="text-xl font-extrabold text-[#181A1F]">{{ selectedDossier.patient.name }}</h2>
              <span dir="ltr" class="tabular-nums rounded-lg bg-slate-100 px-2.5 py-1 text-xs font-semibold text-slate-700">
                {{ selectedDossier.patient.phone }}
              </span>
              <span v-if="selectedDossier.patient.age" class="tabular-nums text-xs font-medium text-slate-500">
                العمر: {{ selectedDossier.patient.age }} سنة
              </span>
            </div>
            <p v-if="selectedDossier.patient.notes" class="mt-1 text-xs text-slate-500">{{ selectedDossier.patient.notes }}</p>
          </div>

          <div class="flex flex-wrap items-center gap-2">
            <button
              type="button"
              class="rounded-xl border border-slate-200 bg-white px-3.5 py-2 text-xs font-semibold text-slate-700 transition-colors hover:bg-slate-50"
              @click="openPatientModal(selectedDossier.patient)"
            >
              تعديل البيانات والتنبيهات
            </button>
            <button
              type="button"
              class="inline-flex items-center gap-1.5 rounded-xl bg-[#10B981] px-4 py-2 text-xs font-bold text-white transition-colors hover:bg-[#059669]"
              @click="planModalOpen = true"
            >
              <Plus class="h-4 w-4" />
              <span>خطة علاج جديدة</span>
            </button>
          </div>
        </div>

        <!-- Medical Alerts Banner -->
        <div
          v-if="selectedDossier.patient.medical_alerts?.length"
          class="flex flex-wrap items-center gap-2 rounded-xl border border-rose-200 bg-rose-50/80 px-4 py-2.5 text-xs font-semibold text-rose-800"
        >
          <AlertTriangle class="h-4 w-4 shrink-0 text-rose-600" />
          <span>تنبيهات طبية:</span>
          <span
            v-for="alert in selectedDossier.patient.medical_alerts"
            :key="alert"
            class="rounded-full bg-white px-2.5 py-0.5 text-[11px] font-bold text-rose-700"
          >
            {{ alert }}
          </span>
        </div>

        <!-- Financial Summary -->
        <div class="grid grid-cols-3 gap-3 border-t border-slate-100 pt-4 text-xs">
          <div>
            <span class="text-slate-500">إجمالي التكلفة</span>
            <p class="mt-0.5 tabular-nums text-base font-extrabold text-[#181A1F]">{{ selectedDossier.financial.total_cost }}</p>
          </div>
          <div>
            <span class="text-slate-500">المدفوع</span>
            <p class="mt-0.5 tabular-nums text-base font-extrabold text-[#10B981]">{{ selectedDossier.financial.paid_amount }}</p>
          </div>
          <div>
            <span class="text-slate-500">المتبقي</span>
            <p class="mt-0.5 tabular-nums text-base font-extrabold" :class="selectedDossier.financial.balance_due > 0 ? 'text-amber-700' : 'text-slate-700'">
              {{ selectedDossier.financial.balance_due }}
            </p>
          </div>
        </div>
      </div>

      <!-- Dossier Tabs -->
      <div class="rounded-2xl border border-slate-200/80 bg-white px-5 pt-3">
        <div class="flex items-center gap-6 overflow-x-auto text-xs font-semibold sm:text-sm">
          <button
            type="button"
            class="border-b-2 pb-3 transition-colors"
            :class="dossierTab === 'plans' ? 'border-[#10B981] text-[#181A1F]' : 'border-transparent text-slate-400 hover:text-slate-700'"
            @click="dossierTab = 'plans'"
          >
            خطط العلاج والجلسات ({{ selectedDossier.plans.length }})
          </button>
          <button
            type="button"
            class="border-b-2 pb-3 transition-colors"
            :class="dossierTab === 'history' ? 'border-[#10B981] text-[#181A1F]' : 'border-transparent text-slate-400 hover:text-slate-700'"
            @click="dossierTab = 'history'"
          >
            السجل التراكمي للأسنان والمواعيد
          </button>
          <button
            type="button"
            class="border-b-2 pb-3 transition-colors"
            :class="dossierTab === 'attachments' ? 'border-[#10B981] text-[#181A1F]' : 'border-transparent text-slate-400 hover:text-slate-700'"
            @click="dossierTab = 'attachments'"
          >
            الأشعة والمرفقات ({{ selectedDossier.attachments.length }})
          </button>
        </div>
      </div>

      <!-- TAB 1: TREATMENT PLANS & SESSIONS -->
      <div v-if="dossierTab === 'plans'" class="space-y-4">
        <div v-if="!selectedDossier.plans.length" class="rounded-2xl border border-slate-200/80 bg-white p-10 text-center text-xs font-medium text-slate-400">
          لا توجد خطط علاج مسجلة لهذا المراجع بعد. اضغط «خطة علاج جديدة» للبدء.
        </div>

        <div
          v-for="plan in selectedDossier.plans"
          :key="plan.id"
          class="rounded-2xl border border-slate-200/80 bg-white p-5 space-y-4"
        >
          <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
            <div>
              <div class="flex flex-wrap items-center gap-2">
                <h3 class="text-base font-bold text-[#181A1F]">{{ plan.title }}</h3>
                <span v-if="plan.tooth_number" class="rounded-lg bg-slate-100 px-2 py-0.5 text-[11px] font-semibold text-slate-700">
                  سن/منطقة: {{ plan.tooth_number }}
                </span>
                <span
                  class="rounded-full px-2.5 py-0.5 text-[11px] font-semibold"
                  :class="plan.status === 'completed' ? 'bg-emerald-50 text-emerald-700' : 'bg-sky-50 text-sky-700'"
                >
                  {{ plan.status === 'completed' ? 'مكتملة' : 'قيد التنفيذ' }}
                </span>
              </div>
              <p class="mt-1 tabular-nums text-xs text-slate-500">
                الجلسات: {{ plan.completed_sessions_count }} / {{ plan.planned_sessions_count }}
                <template v-if="plan.doctor_name"> · الطبيب: {{ plan.doctor_name }}</template>
                · التكلفة: {{ plan.total_cost }} (المدفوع: {{ plan.paid_amount }})
              </p>
            </div>

            <button
              type="button"
              class="inline-flex items-center gap-1.5 rounded-xl bg-[#10B981] px-3.5 py-2 text-xs font-bold text-white transition-colors hover:bg-[#059669]"
              @click="openSessionModal(plan)"
            >
              <Plus class="h-4 w-4" />
              <span>تسجيل جلسة</span>
            </button>
          </div>

          <!-- Sessions List -->
          <div v-if="plan.sessions.length" class="divide-y divide-slate-100 rounded-xl border border-slate-200/70 bg-slate-50/50">
            <div v-for="s in plan.sessions" :key="s.id" class="p-4 space-y-2">
              <div class="flex flex-wrap items-center justify-between gap-2">
                <div class="flex items-center gap-2 text-xs font-bold text-[#181A1F]">
                  <span class="tabular-nums rounded-md bg-white px-2 py-0.5 border border-slate-200">جلسة {{ s.session_number }}</span>
                  <span>{{ s.title }}</span>
                </div>
                <div class="flex items-center gap-3 text-[11px] text-slate-500 tabular-nums">
                  <span>{{ s.session_date }}</span>
                  <span v-if="s.paid_in_session > 0" class="font-semibold text-emerald-700">دُفع: {{ s.paid_in_session }}</span>
                </div>
              </div>
              <p v-if="s.notes" class="text-xs text-slate-600">{{ s.notes }}</p>
              <p v-if="s.next_session_date" class="tabular-nums text-[11px] font-semibold text-emerald-700">
                الجلسة القادمة: {{ s.next_session_date }} {{ s.next_session_time || '' }}
              </p>

              <!-- Session Attachments + Upload -->
              <div class="flex flex-wrap items-center gap-2 pt-1">
                <a
                  v-for="att in s.attachments"
                  :key="att.id"
                  :href="att.url"
                  target="_blank"
                  class="inline-flex items-center gap-1.5 rounded-lg border border-slate-200 bg-white px-2.5 py-1 text-[11px] font-semibold text-slate-700 hover:bg-slate-50"
                >
                  <Paperclip class="h-3 w-3 text-slate-500" />
                  <span>{{ att.title }}</span>
                </a>

                <label class="inline-flex cursor-pointer items-center gap-1 rounded-lg border border-dashed border-slate-300 bg-white px-2.5 py-1 text-[11px] font-semibold text-slate-600 hover:border-[#10B981] hover:text-emerald-700">
                  <Upload class="h-3 w-3" />
                  <span>إرفاق أشعة/صورة</span>
                  <input type="file" accept="image/*,.pdf" class="hidden" @change="(e) => uploadSessionAttachment(s.id, e)" />
                </label>
              </div>
            </div>
          </div>
        </div>
      </div>

      <!-- TAB 2: CUMULATIVE HISTORY & APPOINTMENTS -->
      <div v-if="dossierTab === 'history'" class="rounded-2xl border border-slate-200/80 bg-white p-5 space-y-4">
        <h3 class="text-sm font-bold text-[#181A1F]">سجل المواعيد السابقة والقادمة</h3>
        <div v-if="!selectedDossier.appointments.length" class="py-6 text-center text-xs text-slate-400">
          لا توجد مواعيد مسجلة برقم هذا المراجع.
        </div>
        <div v-else class="divide-y divide-slate-100 text-xs">
          <div v-for="apt in selectedDossier.appointments" :key="apt.id" class="flex items-center justify-between py-2.5">
            <div>
              <span class="tabular-nums font-bold text-[#181A1F]">#{{ apt.booking_code }}</span>
              <span class="mx-2 text-slate-500 tabular-nums">{{ apt.appointment_date }} {{ apt.appointment_time || '' }}</span>
              <span v-if="apt.doctor_name" class="text-slate-600">· {{ apt.doctor_name }}</span>
            </div>
            <span class="rounded-full bg-slate-100 px-2.5 py-0.5 text-[11px] font-semibold text-slate-700">{{ apt.status }}</span>
          </div>
        </div>
      </div>

      <!-- TAB 3: ATTACHMENTS GALLERY -->
      <div v-if="dossierTab === 'attachments'" class="rounded-2xl border border-slate-200/80 bg-white p-5">
        <div v-if="!selectedDossier.attachments.length" class="py-8 text-center text-xs text-slate-400">
          لا توجد أشعة أو مرفقات مرفوعة لهذا المراجع.
        </div>
        <div v-else class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
          <div
            v-for="att in selectedDossier.attachments"
            :key="att.id"
            class="flex items-center justify-between gap-3 rounded-xl border border-slate-200 p-3 text-xs"
          >
            <a :href="att.url" target="_blank" class="min-w-0 flex-1 font-semibold text-[#181A1F] hover:text-emerald-700">
              <div class="truncate">{{ att.title }}</div>
              <div class="tabular-nums text-[11px] text-slate-400">{{ att.category }} · {{ att.created_at }}</div>
            </a>
            <button
              type="button"
              class="rounded-lg p-1.5 text-rose-600 hover:bg-rose-50"
              @click="deleteAttachment(att.id)"
            >
              <Trash2 class="h-4 w-4" />
            </button>
          </div>
        </div>
      </div>
    </template>

    <!-- ==================== MODAL: CREATE / EDIT PATIENT ==================== -->
    <div v-if="patientModalOpen" class="fixed inset-0 z-50 flex items-center justify-center bg-slate-950/60 p-4">
      <div class="w-full max-w-md rounded-2xl border border-slate-200 bg-white p-6 shadow-xl space-y-4">
        <div class="flex items-center justify-between">
          <h3 class="text-base font-extrabold text-[#181A1F]">{{ editingPatientId ? 'تعديل ملف المراجع' : 'إضافة مراجع جديد' }}</h3>
          <button type="button" class="rounded-lg p-1.5 text-slate-400 hover:bg-slate-100 hover:text-slate-700" @click="patientModalOpen = false">
            <X class="h-4 w-4" />
          </button>
        </div>
        <form class="space-y-3" @submit.prevent="savePatient">
          <div>
            <label class="mb-1 block text-xs font-semibold text-slate-700">الاسم الكامل *</label>
            <input v-model="patientForm.name" type="text" required class="w-full rounded-xl border border-slate-200 px-3 py-2 text-xs font-semibold" />
          </div>
          <div class="grid grid-cols-2 gap-3">
            <div>
              <label class="mb-1 block text-xs font-semibold text-slate-700">رقم الجوال *</label>
              <input v-model="patientForm.phone" type="tel" required :disabled="!!editingPatientId" dir="ltr" class="tabular-nums w-full rounded-xl border border-slate-200 px-3 py-2 text-xs font-semibold disabled:bg-slate-50" />
            </div>
            <div>
              <label class="mb-1 block text-xs font-semibold text-slate-700">العمر</label>
              <input v-model.number="patientForm.age" type="number" min="1" max="120" class="tabular-nums w-full rounded-xl border border-slate-200 px-3 py-2 text-xs font-semibold" />
            </div>
          </div>
          <div>
            <label class="mb-1 block text-xs font-semibold text-slate-700">التنبيهات الطبية (افصل بفاصلة)</label>
            <input v-model="patientForm.alertsText" type="text" placeholder="مثال: حساسية بنج، سكري، ضغط" class="w-full rounded-xl border border-slate-200 px-3 py-2 text-xs font-semibold" />
          </div>
          <div>
            <label class="mb-1 block text-xs font-semibold text-slate-700">ملاحظات عامة</label>
            <textarea v-model="patientForm.notes" rows="2" class="w-full rounded-xl border border-slate-200 px-3 py-2 text-xs font-semibold"></textarea>
          </div>
          <button type="submit" :disabled="savingPatient" class="w-full rounded-xl bg-[#10B981] py-2.5 text-sm font-bold text-white hover:bg-[#059669] disabled:opacity-60">
            {{ savingPatient ? 'جاري الحفظ...' : 'حفظ الملف' }}
          </button>
        </form>
      </div>
    </div>

    <!-- ==================== MODAL: NEW TREATMENT PLAN ==================== -->
    <div v-if="planModalOpen" class="fixed inset-0 z-50 flex items-center justify-center bg-slate-950/60 p-4">
      <div class="w-full max-w-md rounded-2xl border border-slate-200 bg-white p-6 shadow-xl space-y-4">
        <div class="flex items-center justify-between">
          <h3 class="text-base font-extrabold text-[#181A1F]">خطة علاج جديدة</h3>
          <button type="button" class="rounded-lg p-1.5 text-slate-400 hover:bg-slate-100 hover:text-slate-700" @click="planModalOpen = false">
            <X class="h-4 w-4" />
          </button>
        </div>
        <form class="space-y-3" @submit.prevent="savePlan">
          <div>
            <label class="mb-1 block text-xs font-semibold text-slate-700">عنوان الخطة *</label>
            <input v-model="planForm.title" type="text" required placeholder="مثال: تركيب تاج زيركون / سحب عصب" class="w-full rounded-xl border border-slate-200 px-3 py-2 text-xs font-semibold" />
          </div>
          <div class="grid grid-cols-2 gap-3">
            <div>
              <label class="mb-1 block text-xs font-semibold text-slate-700">نوع الإجراء</label>
              <select v-model="planForm.procedure_type" class="w-full rounded-xl border border-slate-200 px-3 py-2 text-xs font-semibold">
                <option value="crown">تركيب أسنان</option>
                <option value="root_canal">سحب عصب</option>
                <option value="filling">حشوة</option>
                <option value="extraction">خلع ضرس</option>
                <option value="implant">زراعة</option>
                <option value="orthodontics">تقويم</option>
                <option value="cleaning">تنظيف وتبييض</option>
                <option value="checkup">كشف شامل</option>
                <option value="other">أخرى</option>
              </select>
            </div>
            <div>
              <label class="mb-1 block text-xs font-semibold text-slate-700">رقم السن / المنطقة</label>
              <input v-model="planForm.tooth_number" type="text" placeholder="مثال: 16 أو الفك العلوي" class="w-full rounded-xl border border-slate-200 px-3 py-2 text-xs font-semibold" />
            </div>
          </div>
          <div class="grid grid-cols-3 gap-3">
            <div>
              <label class="mb-1 block text-xs font-semibold text-slate-700">عدد الجلسات</label>
              <input v-model.number="planForm.planned_sessions_count" type="number" min="1" max="30" class="tabular-nums w-full rounded-xl border border-slate-200 px-3 py-2 text-xs font-semibold" />
            </div>
            <div>
              <label class="mb-1 block text-xs font-semibold text-slate-700">التكلفة</label>
              <input v-model.number="planForm.total_cost" type="number" min="0" class="tabular-nums w-full rounded-xl border border-slate-200 px-3 py-2 text-xs font-semibold" />
            </div>
            <div>
              <label class="mb-1 block text-xs font-semibold text-slate-700">الطبيب</label>
              <input v-model="planForm.doctor_name" type="text" class="w-full rounded-xl border border-slate-200 px-3 py-2 text-xs font-semibold" />
            </div>
          </div>
          <button type="submit" :disabled="savingPlan" class="w-full rounded-xl bg-[#10B981] py-2.5 text-sm font-bold text-white hover:bg-[#059669] disabled:opacity-60">
            {{ savingPlan ? 'جاري الإنشاء...' : 'فتح خطة العلاج' }}
          </button>
        </form>
      </div>
    </div>

    <!-- ==================== MODAL: RECORD SESSION ==================== -->
    <div v-if="sessionModalPlan" class="fixed inset-0 z-50 flex items-center justify-center bg-slate-950/60 p-4">
      <div class="w-full max-w-lg rounded-2xl border border-slate-200 bg-white p-6 shadow-xl space-y-4">
        <div class="flex items-center justify-between">
          <h3 class="text-base font-extrabold text-[#181A1F]">تسجيل جلسة — {{ sessionModalPlan.title }}</h3>
          <button type="button" class="rounded-lg p-1.5 text-slate-400 hover:bg-slate-100 hover:text-slate-700" @click="sessionModalPlan = null">
            <X class="h-4 w-4" />
          </button>
        </div>
        <form class="space-y-3" @submit.prevent="saveSession">
          <div class="grid grid-cols-2 gap-3">
            <div>
              <label class="mb-1 block text-xs font-semibold text-slate-700">عنوان الجلسة *</label>
              <input v-model="sessionForm.title" type="text" required placeholder="مثال: أخذ مقاس / حشوة مؤقتة" class="w-full rounded-xl border border-slate-200 px-3 py-2 text-xs font-semibold" />
            </div>
            <div>
              <label class="mb-1 block text-xs font-semibold text-slate-700">المدفوع في الجلسة</label>
              <input v-model.number="sessionForm.paid_in_session" type="number" min="0" class="tabular-nums w-full rounded-xl border border-slate-200 px-3 py-2 text-xs font-semibold" />
            </div>
          </div>
          <div>
            <label class="mb-1 block text-xs font-semibold text-slate-700">ما تم إنجازه وملاحظات الطبيب</label>
            <textarea v-model="sessionForm.notes" rows="2" class="w-full rounded-xl border border-slate-200 px-3 py-2 text-xs font-semibold"></textarea>
          </div>
          <div class="grid grid-cols-2 gap-3">
            <div>
              <label class="mb-1 block text-xs font-semibold text-slate-700">موعد الجلسة القادمة (تُضاف للمواعيد)</label>
              <input v-model="sessionForm.next_session_date" type="date" class="tabular-nums w-full rounded-xl border border-slate-200 px-3 py-2 text-xs font-semibold" />
            </div>
            <div>
              <label class="mb-1 block text-xs font-semibold text-slate-700">وقت الجلسة القادمة</label>
              <input v-model="sessionForm.next_session_time" type="text" placeholder="10:00" class="tabular-nums w-full rounded-xl border border-slate-200 px-3 py-2 text-xs font-semibold" />
            </div>
          </div>
          <div>
            <label class="mb-1 block text-xs font-semibold text-slate-700">تعليمات ما بعد الجلسة للمريض</label>
            <textarea v-model="sessionForm.post_care_instructions" rows="2" placeholder="مثال: تجنب الأكل على السن لمدة ساعتين" class="w-full rounded-xl border border-slate-200 px-3 py-2 text-xs font-semibold"></textarea>
          </div>
          <label class="inline-flex items-center gap-2 text-xs font-semibold text-slate-700">
            <input v-model="sessionForm.send_post_care_whatsapp" type="checkbox" class="rounded text-emerald-600" />
            <span>إرسال التعليمات وموعد الجلسة القادمة للمراجع عبر الواتساب</span>
          </label>
          <button type="submit" :disabled="savingSession" class="w-full rounded-xl bg-[#10B981] py-2.5 text-sm font-bold text-white hover:bg-[#059669] disabled:opacity-60">
            {{ savingSession ? 'جاري الحفظ...' : 'حفظ الجلسة' }}
          </button>
        </form>
      </div>
    </div>
  </div>
</template>

<script setup lang="ts">
import {
  AlertTriangle,
  ArrowRight,
  Paperclip,
  Plus,
  Search,
  Trash2,
  Upload,
  X,
} from 'lucide-vue-next'

definePageMeta({
  layout: 'company',
  middleware: 'auth',
})

const { request, extractErrorMessage } = useApi()
const toast = useToast()

const loadingList = ref(true)
const patients = ref<any[]>([])
const counts = ref<any>({ total_patients: 0, active_plans: 0, completed_sessions: 0 })
const searchQuery = ref('')

const selectedDossier = ref<any>(null)
const dossierTab = ref<'plans' | 'history' | 'attachments'>('plans')

// Patient modal
const patientModalOpen = ref(false)
const editingPatientId = ref<number | null>(null)
const savingPatient = ref(false)
const patientForm = reactive({ name: '', phone: '', age: null as number | null, alertsText: '', notes: '' })

// Plan modal
const planModalOpen = ref(false)
const savingPlan = ref(false)
const planForm = reactive({ title: '', procedure_type: 'crown', tooth_number: '', planned_sessions_count: 3, total_cost: 0, doctor_name: '' })

// Session modal
const sessionModalPlan = ref<any>(null)
const savingSession = ref(false)
const sessionForm = reactive({
  title: '',
  paid_in_session: 0,
  notes: '',
  next_session_date: '',
  next_session_time: '',
  post_care_instructions: '',
  send_post_care_whatsapp: false,
})

async function loadPatients() {
  loadingList.value = true
  try {
    const params = new URLSearchParams()
    if (searchQuery.value.trim()) params.set('search', searchQuery.value.trim())
    const res = await request<any>(`/company/dental/patients?${params.toString()}`)
    patients.value = res.patients || []
    if (res.counts) counts.value = res.counts
  } catch (err: any) {
    toast.error('تعذر تحميل المراجعين', extractErrorMessage(err))
  } finally {
    loadingList.value = false
  }
}

async function openDossier(id: number) {
  try {
    selectedDossier.value = await request<any>(`/company/dental/patients/${id}`)
  } catch (err: any) {
    toast.error('تعذر فتح الملف', extractErrorMessage(err))
  }
}

function openPatientModal(p?: any) {
  if (p) {
    editingPatientId.value = p.id
    patientForm.name = p.name
    patientForm.phone = p.phone
    patientForm.age = p.age || null
    patientForm.alertsText = Array.isArray(p.medical_alerts) ? p.medical_alerts.join('، ') : ''
    patientForm.notes = p.notes || ''
  } else {
    editingPatientId.value = null
    patientForm.name = ''
    patientForm.phone = ''
    patientForm.age = null
    patientForm.alertsText = ''
    patientForm.notes = ''
  }
  patientModalOpen.value = true
}

async function savePatient() {
  savingPatient.value = true
  const alerts = patientForm.alertsText.split(/[,،]/).map(s => s.trim()).filter(Boolean)
  try {
    if (editingPatientId.value) {
      await request(`/company/dental/patients/${editingPatientId.value}`, {
        method: 'PUT',
        body: { name: patientForm.name, age: patientForm.age, medical_alerts: alerts, notes: patientForm.notes },
      })
      toast.success('تم تحديث ملف المراجع')
      patientModalOpen.value = false
      await openDossier(editingPatientId.value)
    } else {
      const res = await request<any>('/company/dental/patients', {
        method: 'POST',
        body: { name: patientForm.name, phone: patientForm.phone, age: patientForm.age, medical_alerts: alerts, notes: patientForm.notes },
      })
      toast.success('تم إنشاء ملف المراجع')
      patientModalOpen.value = false
      await loadPatients()
      if (res.patient?.id) await openDossier(res.patient.id)
    }
  } catch (err: any) {
    toast.error('تعذر حفظ الملف', extractErrorMessage(err))
  } finally {
    savingPatient.value = false
  }
}

async function savePlan() {
  if (!selectedDossier.value) return
  savingPlan.value = true
  try {
    await request(`/company/dental/patients/${selectedDossier.value.patient.id}/plans`, {
      method: 'POST',
      body: planForm,
    })
    toast.success('تم فتح خطة العلاج')
    planModalOpen.value = false
    planForm.title = ''
    planForm.tooth_number = ''
    planForm.total_cost = 0
    await openDossier(selectedDossier.value.patient.id)
  } catch (err: any) {
    toast.error('تعذر فتح الخطة', extractErrorMessage(err))
  } finally {
    savingPlan.value = false
  }
}

function openSessionModal(plan: any) {
  sessionModalPlan.value = plan
  sessionForm.title = ''
  sessionForm.paid_in_session = 0
  sessionForm.notes = ''
  sessionForm.next_session_date = ''
  sessionForm.next_session_time = ''
  sessionForm.post_care_instructions = ''
  sessionForm.send_post_care_whatsapp = false
}

async function saveSession() {
  if (!sessionModalPlan.value || !selectedDossier.value) return
  savingSession.value = true
  try {
    await request(`/company/dental/plans/${sessionModalPlan.value.id}/sessions`, {
      method: 'POST',
      body: sessionForm,
    })
    toast.success('تم تسجيل الجلسة بنجاح')
    sessionModalPlan.value = null
    await openDossier(selectedDossier.value.patient.id)
  } catch (err: any) {
    toast.error('تعذر تسجيل الجلسة', extractErrorMessage(err))
  } finally {
    savingSession.value = false
  }
}

async function uploadSessionAttachment(sessionId: number, e: Event) {
  const input = e.target as HTMLInputElement
  const file = input.files?.[0]
  if (!file || !selectedDossier.value) return
  const fd = new FormData()
  fd.append('file', file)
  fd.append('category', 'xray')
  try {
    await request(`/company/dental/sessions/${sessionId}/attachments`, { method: 'POST', body: fd })
    toast.success('تم رفع المرفق بنجاح')
    await openDossier(selectedDossier.value.patient.id)
  } catch (err: any) {
    toast.error('تعذر رفع المرفق', extractErrorMessage(err))
  }
}

async function deleteAttachment(attId: number) {
  if (!selectedDossier.value) return
  try {
    await request(`/company/dental/attachments/${attId}`, { method: 'DELETE' })
    toast.success('تم حذف المرفق')
    await openDossier(selectedDossier.value.patient.id)
  } catch (err: any) {
    toast.error('تعذر الحذف', extractErrorMessage(err))
  }
}

onMounted(loadPatients)
</script>
