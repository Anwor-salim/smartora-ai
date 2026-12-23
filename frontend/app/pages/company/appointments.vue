<template>
  <div class="space-y-5">
    <!-- Page Header -->
    <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
      <div>
        <h1 class="text-2xl font-extrabold tracking-tight text-[#181A1F] sm:text-[26px]">الحجوزات والمواعيد</h1>
        <p class="mt-1 text-xs font-medium text-slate-500 sm:text-sm">
          متابعة طلبات الحجز، مراجعة إيصالات العربون، والمزامنة مع Google Sheets.
        </p>
      </div>

      <div class="flex flex-wrap items-center gap-2 self-start">
        <NuxtLink
          v-if="activeCompany?.slug"
          :to="`/clinic/${activeCompany.slug}`"
          target="_blank"
          class="inline-flex items-center gap-2 rounded-xl border border-slate-200 bg-white px-4 py-2.5 text-xs font-semibold text-slate-700 transition-colors hover:bg-slate-50 sm:text-sm"
        >
          <span>بوابة العيادة</span>
        </NuxtLink>

        <button
          v-if="activeView === 'appointments'"
          type="button"
          class="inline-flex items-center gap-2 rounded-xl border border-slate-200 bg-white px-4 py-2.5 text-xs font-semibold text-slate-700 transition-colors hover:bg-slate-50 sm:text-sm"
          @click="activeView = 'settings'"
        >
          <Settings2 class="h-4 w-4 text-slate-500" />
          <span>إعدادات الحجز والعربون</span>
        </button>

        <button
          type="button"
          :disabled="syncing"
          class="inline-flex items-center gap-2 rounded-xl bg-[#10B981] px-4 py-2.5 text-xs font-bold text-white transition-colors hover:bg-[#059669] disabled:opacity-60 sm:text-sm"
          @click="syncFromSheet"
        >
          <RefreshCw class="h-4 w-4" :class="{ 'animate-spin': syncing }" />
          <span>{{ syncing ? 'جاري المزامنة...' : 'مزامنة من Google Sheet' }}</span>
        </button>
      </div>
    </div>

    <!-- Top View Switcher -->
    <div class="rounded-2xl border border-slate-200/80 bg-white px-5 pt-3">
      <div class="flex items-center gap-6 overflow-x-auto text-xs font-semibold sm:text-sm">
        <button
          type="button"
          class="flex shrink-0 items-center gap-2 border-b-2 pb-3 transition-colors"
          :class="activeView === 'appointments' ? 'border-[#10B981] text-[#181A1F]' : 'border-transparent text-slate-400 hover:text-slate-700'"
          @click="activeView = 'appointments'"
        >
          <CalendarCheck class="h-4 w-4" />
          <span>قائمة الحجوزات</span>
          <span class="tabular-nums rounded-full bg-slate-100 px-2 py-0.5 text-[11px] font-bold text-slate-600">{{ counts.all ?? 0 }}</span>
          <span
            v-if="counts.pending > 0"
            class="tabular-nums rounded-full bg-amber-50 px-2 py-0.5 text-[11px] font-bold text-amber-700"
          >
            {{ counts.pending }} للمراجعة
          </span>
        </button>

        <button
          type="button"
          class="flex shrink-0 items-center gap-2 border-b-2 pb-3 transition-colors"
          :class="activeView === 'absences' ? 'border-[#10B981] text-[#181A1F]' : 'border-transparent text-slate-400 hover:text-slate-700'"
          @click="activeView = 'absences'; loadDoctorAbsences()"
        >
          <CalendarX2 class="h-4 w-4" />
          <span>اعتذارات الأطباء</span>
          <span
            v-if="(absenceCounts.active ?? 0) > 0"
            class="tabular-nums rounded-full bg-rose-100 px-2 py-0.5 text-[11px] font-black text-rose-700"
          >
            {{ absenceCounts.active }} جديد
          </span>
          <span
            v-else
            class="tabular-nums rounded-full bg-slate-100 px-2 py-0.5 text-[11px] font-bold text-slate-600"
          >
            {{ absenceCounts.all ?? 0 }}
          </span>
        </button>

        <button
          type="button"
          class="flex shrink-0 items-center gap-2 border-b-2 pb-3 transition-colors"
          :class="activeView === 'settings' ? 'border-[#10B981] text-[#181A1F]' : 'border-transparent text-slate-400 hover:text-slate-700'"
          @click="activeView = 'settings'"
        >
          <Settings2 class="h-4 w-4" />
          <span>إعدادات الحجز والعربون</span>
          <span class="tabular-nums rounded-full bg-slate-100 px-2 py-0.5 text-[11px] font-bold text-slate-600">
            {{ settingsForm.fields.length }} حقول
          </span>
          <span
            v-if="settingsForm.deposit.enabled"
            class="rounded-full bg-emerald-50 px-2 py-0.5 text-[11px] font-bold text-emerald-700"
          >
            العربون مفعّل
          </span>
        </button>
      </div>
    </div>

    <!-- ==================== VIEW 1: RESTRUCTURED APPOINTMENTS ==================== -->
    <template v-if="activeView === 'appointments'">
      <!-- KPI Summary Strip -->
      <div class="grid grid-cols-2 gap-4 lg:grid-cols-4">
        <div class="rounded-2xl border border-slate-200/80 bg-white p-4">
          <p class="text-xs font-semibold text-slate-500">إجمالي الحجوزات</p>
          <p class="mt-1 tabular-nums text-2xl font-extrabold text-[#181A1F]">{{ counts.all ?? 0 }}</p>
        </div>
        <div class="rounded-2xl border border-slate-200/80 bg-white p-4">
          <p class="text-xs font-semibold text-amber-700">بانتظار مراجعة الإدارة</p>
          <div class="mt-1 flex items-center justify-between gap-2">
            <p class="tabular-nums text-2xl font-extrabold text-amber-700">{{ counts.pending ?? 0 }}</p>
            <span
              v-if="counts.awaiting_receipt > 0"
              class="tabular-nums rounded-lg bg-slate-100 px-2 py-0.5 text-[11px] font-bold text-slate-700"
            >
              {{ counts.awaiting_receipt }} بإيصال
            </span>
          </div>
        </div>
        <div class="rounded-2xl border border-slate-200/80 bg-white p-4">
          <p class="text-xs font-semibold text-emerald-700">مواعيد مؤكدة</p>
          <p class="mt-1 tabular-nums text-2xl font-extrabold text-[#10B981]">{{ counts.approved ?? 0 }}</p>
        </div>
        <div class="rounded-2xl border border-slate-200/80 bg-white p-4">
          <p class="text-xs font-semibold text-slate-500">مكتملة / مرفوضة</p>
          <p class="mt-1 tabular-nums text-2xl font-extrabold text-slate-700">
            {{ (counts.completed ?? 0) + (counts.rejected ?? 0) }}
          </p>
        </div>
      </div>

      <!-- Filters & Status Tabs Card -->
      <div class="rounded-2xl border border-slate-200/80 bg-white p-4 sm:p-5 space-y-4">
        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-6">
          <select
            v-model="filters.doctor"
            class="rounded-xl border border-gray-200 bg-slate-50/50 px-3 py-2.5 text-xs font-bold text-slate-700 focus:border-[#10B981] focus:bg-white focus:outline-none sm:text-sm"
            @change="loadAppointments"
          >
            <option value="all">جميع الأطباء</option>
            <option v-for="doc in doctorsList" :key="doc" :value="doc">{{ doc }}</option>
          </select>

          <select
            v-model="filters.shift"
            class="rounded-xl border border-gray-200 bg-slate-50/50 px-3 py-2.5 text-xs font-bold text-slate-700 focus:border-[#10B981] focus:bg-white focus:outline-none sm:text-sm"
            @change="loadAppointments"
          >
            <option value="all">كل الفترات</option>
            <option value="morning">الفترة الصباحية</option>
            <option value="evening">الفترة المسائية</option>
          </select>

          <select
            v-model="filters.channel"
            class="rounded-xl border border-gray-200 bg-slate-50/50 px-3 py-2.5 text-xs font-bold text-slate-700 focus:border-[#10B981] focus:bg-white focus:outline-none sm:text-sm"
            @change="loadAppointments"
          >
            <option value="all">جميع القنوات</option>
            <option value="whatsapp">واتساب</option>
            <option value="instagram">انستقرام</option>
            <option value="messenger">ماسنجر</option>
          </select>

          <select
            v-model="filters.deposit_status"
            class="rounded-xl border border-gray-200 bg-slate-50/50 px-3 py-2.5 text-xs font-bold text-slate-700 focus:border-[#10B981] focus:bg-white focus:outline-none sm:text-sm"
            @change="loadAppointments"
          >
            <option value="all">جميع حالات العربون</option>
            <option value="submitted">بانتظار مراجعة الإيصال</option>
            <option value="verified">عربون مؤكد</option>
            <option value="rejected">عربون مرفوض</option>
            <option value="none">بدون عربون</option>
          </select>

          <div class="flex items-center gap-2 sm:col-span-2 lg:col-span-2">
            <input
              v-model="filters.date_from"
              type="date"
              class="w-full rounded-xl border border-gray-200 bg-slate-50/50 px-2.5 py-2.5 text-xs font-bold text-slate-700 focus:border-[#10B981] focus:bg-white focus:outline-none"
              @change="loadAppointments"
            />
            <span class="text-xs font-bold text-slate-400">إلى</span>
            <input
              v-model="filters.date_to"
              type="date"
              class="w-full rounded-xl border border-gray-200 bg-slate-50/50 px-2.5 py-2.5 text-xs font-bold text-slate-700 focus:border-[#10B981] focus:bg-white focus:outline-none"
              @change="loadAppointments"
            />
            <button
              v-if="hasActiveFilters"
              type="button"
              class="shrink-0 rounded-xl border border-gray-200 px-3 py-2.5 text-xs font-bold text-slate-600 hover:bg-slate-50"
              @click="resetFilters"
            >
              مسح
            </button>
          </div>
        </div>

        <div class="flex flex-wrap items-center justify-between gap-2 border-t border-gray-100 pt-3">
          <p class="text-[11px] font-bold text-slate-500">تصدير أو طباعة الكشف حسب التصفية الحالية أو إعدادات مخصصة</p>
          <div class="flex flex-wrap items-center gap-2">
            <button
              type="button"
              :disabled="exportingCsv"
              class="inline-flex items-center gap-1.5 rounded-xl border border-emerald-200 bg-emerald-50/60 px-3 py-1.5 text-xs font-extrabold text-emerald-800 transition hover:bg-emerald-100 disabled:opacity-60"
              @click="exportCsv"
            >
              <Download class="h-3.5 w-3.5" />
              <span>{{ exportingCsv ? 'جاري التصدير...' : 'تصدير كشف CSV' }}</span>
            </button>
            <button
              type="button"
              class="inline-flex items-center gap-1.5 rounded-xl border border-rose-200 bg-rose-50/70 px-3 py-1.5 text-xs font-extrabold text-rose-800 transition hover:bg-rose-100"
              @click="openPrintModal('pdf')"
            >
              <FileDown class="h-3.5 w-3.5" />
              <span>تصدير PDF</span>
            </button>
            <button
              type="button"
              class="inline-flex items-center gap-1.5 rounded-xl bg-[#10B981] px-3.5 py-1.5 text-xs font-black text-white shadow-xs transition hover:bg-[#059669]"
              @click="openManualBookingModal"
            >
              <span>+ إضافة حجز يدوي</span>
            </button>
            <button
              type="button"
              class="inline-flex items-center gap-1.5 rounded-xl border border-gray-200 bg-white px-3 py-1.5 text-xs font-extrabold text-slate-700 transition hover:bg-slate-50"
              @click="openPrintModal('print')"
            >
              <Printer class="h-3.5 w-3.5" />
              <span>طباعة الكشف</span>
            </button>
          </div>
        </div>

        <!-- Weekday Filter Chips -->
        <div class="flex flex-wrap items-center gap-1.5 border-t border-gray-100 pt-3">
          <span class="ml-1 text-[11px] font-extrabold text-slate-500">تصفية بأيام الأسبوع:</span>
          <button
            type="button"
            class="rounded-xl border px-3 py-1.5 text-xs font-extrabold transition"
            :class="filters.weekdays.length === 0
              ? 'border-[#10B981] bg-[#10B981] text-white'
              : 'border-gray-200 bg-slate-50 text-slate-600 hover:bg-slate-100'"
            @click="filters.weekdays = []; loadAppointments()"
          >
            الكل
          </button>
          <button
            v-for="day in displayWeekDays"
            :key="day.key"
            type="button"
            class="rounded-xl border px-3 py-1.5 text-xs font-extrabold transition"
            :class="filters.weekdays.includes(day.key)
              ? 'border-[#10B981] bg-emerald-600 text-white'
              : (workingDaysList.includes(day.key)
                ? 'border-emerald-200 bg-emerald-50/50 text-emerald-800 hover:bg-emerald-100'
                : 'border-gray-200 bg-white text-slate-400 hover:bg-slate-50')"
            @click="toggleWeekdayFilter(day.key)"
          >
            {{ day.label }}
          </button>
        </div>

        <div class="flex flex-col-reverse gap-3 border-t border-gray-100 pt-3 lg:flex-row lg:items-center lg:justify-between">
          <div class="relative w-full lg:max-w-md">
            <Search class="pointer-events-none absolute top-1/2 right-3.5 h-4 w-4 -translate-y-1/2 text-slate-400" />
            <input
              v-model="filters.search"
              type="text"
              placeholder="ابحث باسم العميل، رقم الجوال، أو كود الحجز..."
              class="w-full rounded-xl border border-gray-200 bg-slate-50/50 py-2.5 pr-10 pl-4 text-xs font-medium text-[#181A1F] focus:border-[#10B981] focus:bg-white focus:outline-none sm:text-sm"
              @input="debouncedSearch"
            />
          </div>

          <div class="flex items-center gap-4 overflow-x-auto pb-1 lg:pb-0">
            <button
              v-for="tab in statusTabs"
              :key="tab.key"
              type="button"
              class="flex shrink-0 items-center gap-2 border-b-2 pb-2 text-xs font-extrabold transition sm:text-sm"
              :class="filters.status === tab.key
                ? 'border-[#10B981] text-[#181A1F]'
                : 'border-transparent text-slate-400 hover:text-slate-700'"
              @click="filters.status = tab.key; loadAppointments()"
            >
              <span>{{ tab.label }}</span>
              <span
                class="inline-flex h-5 min-w-[20px] items-center justify-center rounded-full px-1.5 text-[11px] font-black"
                :class="filters.status === tab.key
                  ? 'bg-emerald-50 text-emerald-700'
                  : 'bg-slate-100 text-slate-500'"
              >
                {{ counts[tab.key] ?? 0 }}
              </span>
            </button>
          </div>
        </div>
      </div>

      <!-- Restructured Data Card -->
      <div class="overflow-hidden rounded-2xl border border-gray-100 bg-white">
        <div v-if="loading" class="p-8 text-center text-sm font-bold text-slate-400">
          جاري تحميل الحجوزات...
        </div>

        <div v-else-if="!appointments.length" class="p-12 text-center">
          <CalendarX2 class="mx-auto h-10 w-10 text-slate-300" />
          <p class="mt-3 text-sm font-extrabold text-[#181A1F]">لا توجد حجوزات مطابقة</p>
          <p class="mt-1 text-xs text-slate-400">ستظهر هنا طلبات الحجز الجديدة فور تسجيلها عبر البوت.</p>
        </div>

        <template v-else>
          <!-- Desktop Table -->
          <div class="hidden overflow-x-auto md:block">
            <table class="w-full min-w-[1000px] text-start text-sm">
              <thead class="border-b border-gray-100 bg-slate-50/70 text-xs font-extrabold text-slate-500">
                <tr>
                  <th class="px-4 py-3.5 text-start">الحجز / الدور</th>
                  <th class="px-4 py-3.5 text-start">العميل والقناة</th>
                  <th class="px-4 py-3.5 text-start">الموعد والبيانات المسجّلة</th>
                  <th class="px-4 py-3.5 text-start">العربون والإيصال</th>
                  <th class="px-4 py-3.5 text-start">الحالة</th>
                  <th class="px-4 py-3.5 text-end">المراجعة والإجراءات</th>
                </tr>
              </thead>
              <tbody class="divide-y divide-gray-100">
                <tr v-for="a in appointments" :key="a.id" class="transition hover:bg-slate-50/60">
                  <td class="px-4 py-3.5 whitespace-nowrap">
                    <p class="font-mono text-xs font-black text-[#181A1F]">{{ a.booking_code }}</p>
                    <div class="mt-1 flex items-center gap-1.5">
                      <span class="inline-flex rounded-md bg-emerald-50 px-2 py-0.5 text-[11px] font-black text-emerald-700">
                        دور #{{ a.queue_number }}
                      </span>
                      <span v-if="a.sheet_row_number" class="rounded-md bg-slate-100 px-1.5 py-0.5 text-[10px] font-bold text-slate-500">
                        صف #{{ a.sheet_row_number }}
                      </span>
                    </div>
                  </td>

                  <td class="px-4 py-3.5">
                    <p class="font-bold text-[#181A1F]">{{ a.customer_name || 'عميل' }}</p>
                    <div class="mt-1 flex flex-wrap items-center gap-1.5">
                      <span class="font-mono text-xs text-slate-400" dir="ltr">{{ a.customer_phone }}</span>
                      <UiStatusBadge :label="channelLabel(a.channel)" :tone="channelTone(a.channel)" />
                    </div>
                  </td>

                  <td class="px-4 py-3.5 max-w-[320px]">
                    <p class="font-extrabold text-[#181A1F] whitespace-nowrap">
                      {{ a.appointment_date }}
                      <span v-if="a.appointment_time" class="mr-1.5 text-xs font-bold text-emerald-700">{{ a.appointment_time }}</span>
                    </p>
                    <div v-if="a.doctor_name || a.shift_label" class="mt-1 flex flex-wrap items-center gap-1.5">
                      <span v-if="a.doctor_name" class="inline-flex items-center gap-1 rounded-md bg-emerald-50 px-2 py-0.5 text-[11px] font-black text-emerald-800">
                        <Stethoscope class="h-3 w-3" />
                        {{ a.doctor_name }}
                        <span v-if="a.clinic_specialty" class="font-bold text-emerald-600">({{ a.clinic_specialty }})</span>
                      </span>
                      <span
                        v-if="a.shift_label"
                        class="rounded-md px-2 py-0.5 text-[11px] font-extrabold"
                        :class="a.shift === 'morning' ? 'bg-sky-50 text-sky-700' : 'bg-indigo-50 text-indigo-700'"
                      >
                        {{ a.shift_label }}
                      </span>
                    </div>
                    <div v-if="displayFormFields(a).length" class="mt-1.5 flex flex-wrap gap-1">
                      <span
                        v-for="(cf, idx) in displayFormFields(a)"
                        :key="idx"
                        class="inline-block max-w-full truncate rounded-md bg-slate-100 px-2 py-0.5 text-[11px] text-slate-700"
                      >
                        <strong class="text-slate-900">{{ cf.label }}:</strong> {{ cf.value }}
                      </span>
                    </div>
                  </td>

                  <td class="px-4 py-3.5">
                    <template v-if="a.deposit_required">
                      <div class="space-y-1">
                        <div class="flex flex-wrap items-center gap-1.5">
                          <UiStatusBadge
                            :label="a.deposit_status_label"
                            :tone="depositTone(a.deposit_status)"
                            dot
                          />
                          <span v-if="a.deposit_amount" class="text-xs font-black text-[#181A1F]">
                            {{ a.deposit_amount }} {{ a.deposit_currency || 'ر.س' }}
                          </span>
                        </div>
                        <p v-if="a.deposit_reference" class="truncate max-w-[200px] text-[11px] font-bold text-slate-500">
                          مرجع: {{ a.deposit_reference }}
                        </p>
                        <button
                          v-if="a.deposit_receipt_url"
                          type="button"
                          class="inline-flex items-center gap-1 rounded-lg bg-sky-50 px-2 py-1 text-[11px] font-extrabold text-sky-700 hover:bg-sky-100"
                          @click="openDetailModal(a)"
                        >
                          <FileImage class="h-3.5 w-3.5" />
                          <span>عرض صورة الإيصال</span>
                        </button>
                      </div>
                    </template>
                    <span v-else class="text-xs font-medium text-slate-400">بدون عربون</span>
                  </td>

                  <td class="px-4 py-3.5">
                    <UiStatusBadge :label="a.status_label" :tone="statusTone(a.status)" dot />
                    <p v-if="a.rejection_reason" class="mt-1 max-w-[160px] truncate text-[11px] text-rose-600" :title="a.rejection_reason">
                      {{ a.rejection_reason }}
                    </p>
                  </td>

                  <td class="px-4 py-3.5">
                    <div class="flex items-center justify-end gap-1.5">
                      <button
                        type="button"
                        class="inline-flex items-center gap-1 rounded-lg px-2.5 py-1.5 text-xs font-black transition"
                        :class="a.status === 'pending'
                          ? 'bg-[#10B981] text-white hover:bg-[#059669]'
                          : 'border border-gray-200 bg-white text-slate-700 hover:bg-slate-50'"
                        @click="openDetailModal(a)"
                      >
                        <Eye class="h-3.5 w-3.5" />
                        <span>{{ a.status === 'pending' ? 'مراجعة الطلب' : 'التفاصيل' }}</span>
                      </button>

                      <button
                        type="button"
                        class="inline-flex items-center gap-1 rounded-lg border border-gray-200 bg-white px-2.5 py-1.5 text-xs font-extrabold text-slate-700 hover:bg-slate-50"
                        @click="openEditBookingModal(a)"
                      >
                        <span>تعديل</span>
                      </button>

                      <button
                        v-if="a.status === 'approved'"
                        type="button"
                        class="rounded-lg bg-sky-50 px-2.5 py-1.5 text-xs font-extrabold text-sky-700 hover:bg-sky-100"
                        @click="completeAppt(a)"
                      >
                        إكمال
                      </button>

                      <button
                        v-if="a.status === 'pending' || a.status === 'approved'"
                        type="button"
                        class="rounded-lg bg-slate-100 px-2.5 py-1.5 text-xs font-bold text-slate-600 hover:bg-slate-200"
                        @click="cancel(a)"
                      >
                        إلغاء
                      </button>
                    </div>
                  </td>
                </tr>
              </tbody>
            </table>
          </div>

          <!-- Mobile Cards -->
          <div class="divide-y divide-gray-100 md:hidden">
            <div v-for="a in appointments" :key="a.id" class="space-y-3 p-4">
              <div class="flex items-start justify-between gap-2">
                <div>
                  <p class="text-sm font-black text-[#181A1F]">{{ a.customer_name || a.customer_phone }}</p>
                  <p class="text-xs text-slate-400">{{ a.booking_code }} · الدور #{{ a.queue_number }}</p>
                </div>
                <UiStatusBadge :label="a.status_label" :tone="statusTone(a.status)" dot />
              </div>

              <div class="flex flex-wrap items-center gap-2 text-xs text-slate-600">
                <span>📅 {{ a.appointment_date }}</span>
                <span v-if="a.appointment_time">⏰ {{ a.appointment_time }}</span>
                <span v-if="a.doctor_name" class="rounded-md bg-emerald-50 px-2 py-0.5 text-[11px] font-black text-emerald-800">
                  🩺 {{ a.doctor_name }}
                </span>
                <span v-if="a.shift_label" class="rounded-md bg-sky-50 px-2 py-0.5 text-[11px] font-bold text-sky-700">
                  {{ a.shift_label }}
                </span>
                <UiStatusBadge :label="channelLabel(a.channel)" :tone="channelTone(a.channel)" />
                <UiStatusBadge
                  v-if="a.deposit_required"
                  :label="a.deposit_status_label"
                  :tone="depositTone(a.deposit_status)"
                />
              </div>

              <div v-if="displayFormFields(a).length" class="flex flex-wrap gap-1">
                <span
                  v-for="(cf, idx) in displayFormFields(a)"
                  :key="idx"
                  class="rounded-md bg-slate-100 px-2 py-0.5 text-[11px] text-slate-700"
                >
                  <strong>{{ cf.label }}:</strong> {{ cf.value }}
                </span>
              </div>

              <div class="flex flex-wrap items-center gap-2 pt-1">
                <button
                  type="button"
                  class="rounded-lg bg-[#10B981] px-3 py-1.5 text-xs font-black text-white"
                  @click="openDetailModal(a)"
                >
                  {{ a.status === 'pending' ? 'مراجعة الطلب والعربون' : 'عرض التفاصيل' }}
                </button>
                <button
                  type="button"
                  class="rounded-lg border border-gray-200 bg-white px-3 py-1.5 text-xs font-extrabold text-slate-700 hover:bg-slate-50"
                  @click="openEditBookingModal(a)"
                >
                  تعديل
                </button>
                <button
                  v-if="a.status === 'approved'"
                  type="button"
                  class="rounded-lg bg-sky-50 px-3 py-1.5 text-xs font-extrabold text-sky-700"
                  @click="completeAppt(a)"
                >
                  إكمال الموعد
                </button>
              </div>
            </div>
          </div>
        </template>
      </div>
    </template>

    <!-- ==================== VIEW 2: UNIFIED BOOKING & DEPOSIT SETTINGS ==================== -->
    <template v-else-if="activeView === 'settings'">
      <div v-if="settingsLoading" class="rounded-2xl border border-gray-100 bg-white p-10 text-center text-sm font-bold text-slate-400">
        جاري تحميل إعدادات الحجز والعربون...
      </div>

      <div v-else class="grid grid-cols-1 gap-5 lg:grid-cols-12">
        <!-- Main Settings Column -->
        <div class="space-y-5 lg:col-span-8">
          <!-- Card 1: Activation, Capacity & Working Days -->
          <div class="rounded-2xl border border-gray-100 bg-white p-5 space-y-5">
            <div class="flex flex-wrap items-center justify-between gap-2">
              <div>
                <h2 class="text-base font-black text-[#181A1F]">التفعيل والسعة اليومية</h2>
                <p class="text-xs text-slate-500">تحكم في استقبال الحجوزات تلقائياً وسعة كل يوم وأيام العمل.</p>
              </div>
            </div>

            <label class="flex items-start justify-between gap-4 rounded-2xl border border-gray-200 bg-slate-50/50 p-4 cursor-pointer">
              <div>
                <p class="text-sm font-extrabold text-[#181A1F]">تفعيل الحجز التلقائي عبر البوت</p>
                <p class="mt-0.5 text-xs text-slate-500">عند التفعيل، يجمع البوت الحقول المحددة من العميل ويفحص السعة اليومية ويسجل الحجز.</p>
              </div>
              <input v-model="settingsForm.booking_enabled" type="checkbox" class="mt-1 h-5 w-5 accent-[#10B981]" />
            </label>

            <div class="grid grid-cols-1 gap-4 md:grid-cols-3">
              <div>
                <label class="mb-1.5 block text-xs font-extrabold text-slate-700">نظام اعتماد الطلبات</label>
                <select
                  v-model="settingsForm.booking_approval_mode"
                  :disabled="settingsForm.deposit.enabled"
                  class="w-full rounded-xl border border-gray-200 bg-slate-50/50 px-3 py-2.5 text-xs font-bold focus:border-[#10B981] focus:bg-white focus:outline-none disabled:opacity-60"
                >
                  <option value="reception_approval">مراجعة الإدارة أولاً (قيد المراجعة)</option>
                  <option value="auto_confirm">تأكيد فوري تلقائي مباشرة</option>
                </select>
                <p v-if="settingsForm.deposit.enabled" class="mt-1 text-[11px] font-bold text-sky-700">
                  عند تفعيل العربون تمر الطلبات للمراجعة تلقائياً.
                </p>
              </div>

              <div>
                <label class="mb-1.5 block text-xs font-extrabold text-slate-700">الحد الأقصى للحجوزات باليوم</label>
                <input
                  v-model.number="settingsForm.booking_daily_limit"
                  type="number"
                  min="1"
                  max="500"
                  class="w-full rounded-xl border border-gray-200 px-3 py-2 text-sm font-bold focus:border-[#10B981] focus:outline-none"
                />
              </div>

              <label class="flex items-start justify-between gap-3 rounded-xl border border-gray-200 bg-slate-50/50 p-3 cursor-pointer">
                <div>
                  <p class="text-xs font-extrabold text-[#181A1F]">تنبيه واتساب للاستقبال</p>
                  <p class="mt-0.5 text-[11px] text-slate-500">إرسال إشعار لرقم الدعم عند وصول حجز.</p>
                </div>
                <input v-model="settingsForm.booking_notify_reception_whatsapp" type="checkbox" class="mt-0.5 h-4 w-4 accent-[#10B981]" />
              </label>
            </div>

            <div>
              <label class="mb-2 block text-xs font-extrabold text-slate-700">أيام العمل المتاحة للحجز</label>
              <div class="grid grid-cols-2 gap-2 sm:grid-cols-4 lg:grid-cols-7">
                <label
                  v-for="day in weekDays"
                  :key="day.key"
                  class="flex cursor-pointer items-center gap-2 rounded-xl border px-3 py-2 text-xs font-bold transition"
                  :class="settingsForm.booking_working_days.includes(day.key)
                    ? 'border-[#10B981] bg-emerald-50/60 text-[#181A1F]'
                    : 'border-gray-200 text-slate-500'"
                >
                  <input v-model="settingsForm.booking_working_days" type="checkbox" :value="day.key" class="accent-[#10B981]" />
                  <span>{{ day.label }}</span>
                </label>
              </div>
              <div class="mt-3 grid grid-cols-1 gap-3 sm:grid-cols-2">
                <label class="flex cursor-pointer items-start justify-between gap-3 rounded-xl border border-gray-200 bg-slate-50/60 p-3">
                  <div>
                    <p class="text-xs font-extrabold text-[#181A1F]">السماح بالحجز لنفس اليوم (اليوم الحالي)</p>
                    <p class="mt-0.5 text-[11px] text-slate-500">
                      عند التعطيل، يُغلق الحجز لليوم الحالي (مثلاً بعد انتهاء الدوام) ويبدأ الحجز من الغد.
                    </p>
                  </div>
                  <input v-model="settingsForm.booking_allow_same_day" type="checkbox" class="mt-0.5 h-4 w-4 accent-[#10B981]" />
                </label>
                <label class="flex cursor-pointer items-start justify-between gap-3 rounded-xl border border-gray-200 bg-slate-50/60 p-3">
                  <div>
                    <p class="text-xs font-extrabold text-[#181A1F]">السماح بالحجز للأسبوع القادم</p>
                    <p class="mt-0.5 text-[11px] text-slate-500">
                      عند التعطيل، يُسمح بالحجز فقط ضمن أيام العمل المتاحة في <strong>الأسبوع الحالي</strong> ويُمنع الحجز للأسبوع القادم.
                    </p>
                  </div>
                  <input v-model="settingsForm.booking_allow_next_week" type="checkbox" class="mt-0.5 h-4 w-4 accent-[#10B981]" />
                </label>
              </div>
            </div>

            <div class="space-y-2.5 border-t border-gray-100 pt-3">
              <div class="flex items-center justify-between">
                <div>
                  <p class="text-xs font-extrabold text-slate-700">استثناءات تواريخ محددة (اختياري)</p>
                  <p class="text-[11px] text-slate-400">0 = إجازة / مغلق، أو حدد سعة مخصصة ليوم معين.</p>
                </div>
                <button type="button" class="rounded-xl border border-gray-200 px-3 py-1.5 text-xs font-bold hover:bg-slate-50" @click="addOverride">
                  + إضافة تاريخ
                </button>
              </div>
              <div v-for="(ov, idx) in overridesList" :key="idx" class="flex flex-wrap items-center gap-2">
                <input v-model="ov.date" type="date" class="rounded-xl border border-gray-200 px-3 py-2 text-xs font-bold" />
                <input v-model.number="ov.limit" type="number" min="0" placeholder="السعة" class="w-28 rounded-xl border border-gray-200 px-3 py-2 text-xs font-bold" />
                <button type="button" class="rounded-xl bg-rose-50 px-3 py-2 text-xs font-bold text-rose-600" @click="overridesList.splice(idx, 1)">
                  حذف
                </button>
              </div>
            </div>
          </div>

          <!-- Card 2: Dynamic Booking Fields Builder (ComplaintSettings UX) -->
          <div class="rounded-2xl border border-gray-100 bg-white p-5 space-y-4">
            <div class="flex flex-wrap items-center justify-between gap-2">
              <div>
                <h2 class="text-base font-black text-[#181A1F]">الحقول المطلوبة من العميل عند حجز موعد</h2>
                <p class="text-xs text-slate-500">حدّد المعلومات التي يطلبها البوت من العميل بالترتيب ويسجلها في بطاقة الحجز.</p>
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
                  <div class="sm:col-span-4">
                    <label class="mb-1 block text-[11px] font-extrabold text-slate-600">عنوان الحقل *</label>
                    <input
                      v-model="field.label"
                      type="text"
                      placeholder="مثال: الاسم الكامل"
                      class="w-full rounded-xl border border-gray-200 bg-white px-3 py-2 text-sm focus:border-[#10B981] focus:outline-none"
                    />
                  </div>
                  <div class="sm:col-span-3">
                    <label class="mb-1 block text-[11px] font-extrabold text-slate-600">نوع الحقل</label>
                    <select
                      v-model="field.type"
                      class="w-full rounded-xl border border-gray-200 bg-white px-2.5 py-2 text-xs font-bold focus:border-[#10B981] focus:outline-none"
                    >
                      <option value="name">اسم العميل</option>
                      <option value="date">تاريخ الموعد</option>
                      <option value="time">وقت الموعد</option>
                      <option value="phone">رقم جوال</option>
                      <option value="text">نص عام</option>
                    </select>
                  </div>
                  <div class="sm:col-span-3">
                    <label class="mb-1 block text-[11px] font-extrabold text-slate-600">تلميح / مثال</label>
                    <input
                      v-model="field.prompt"
                      type="text"
                      placeholder="مثال: 5 مساءً"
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

            <!-- Collection Mode & Welcome Message -->
            <div class="border-t border-gray-100 pt-4 space-y-4">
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
                <label class="mb-1 block text-xs font-extrabold text-slate-700">رسالة الترحيب عند بدء حجز موعد (اختياري)</label>
                <input
                  v-model="settingsForm.welcome_message"
                  type="text"
                  placeholder="مثال: أهلاً بك! لحجز موعدك يرجى تزويدنا بالبيانات التالية:"
                  class="w-full rounded-xl border border-gray-200 px-3 py-2 text-sm focus:border-[#10B981] focus:outline-none"
                />
              </div>
            </div>
          </div>

          <!-- Card 3: Deposit (العربون) Configuration -->
          <div class="rounded-2xl border border-gray-100 bg-white p-5 space-y-4">
            <div class="flex flex-wrap items-center justify-between gap-3">
              <div class="flex items-center gap-2.5">
                <div class="flex h-10 w-10 items-center justify-center rounded-xl bg-emerald-50 text-[#10B981]">
                  <Wallet class="h-5 w-5" />
                </div>
                <div>
                  <h2 class="text-base font-black text-[#181A1F]">إعدادات العربون وإرفاق إيصال الحجز</h2>
                  <p class="text-xs text-slate-500">اطلب من العميل دفع العربون وإرفاق صورة الإيصال قبل إرسال الطلب لمراجعة الإدارة.</p>
                </div>
              </div>
              <label class="flex cursor-pointer items-center gap-2 rounded-xl border border-gray-200 bg-slate-50 px-3.5 py-2 text-xs font-black text-[#181A1F]">
                <input v-model="settingsForm.deposit.enabled" type="checkbox" class="h-4 w-4 accent-[#10B981]" />
                <span>تفعيل العربون</span>
              </label>
            </div>

            <div v-if="settingsForm.deposit.enabled" class="space-y-4 border-t border-gray-100 pt-4">
              <div class="rounded-xl border border-sky-200 bg-sky-50/70 p-3 text-xs font-bold text-sky-900">
                عند تفعيل العربون، يجمع البوت بيانات الحجز ثم يطلب إثبات العربون، وتُرفع صورة الإيصال إلى نافذة «مراجعة الطلب» ليقوم الأدمن بتأكيد الموعد أو رفضه مع إرسال السبب للعميل.
              </div>

              <div>
                <label class="mb-2 block text-xs font-extrabold text-slate-700">شكل إثبات العربون المطلوب من العميل</label>
                <div class="grid grid-cols-1 gap-2.5 sm:grid-cols-3">
                  <label
                    v-for="dt in depositTypes"
                    :key="dt.key"
                    class="flex cursor-pointer items-start gap-2.5 rounded-xl border p-3 transition"
                    :class="settingsForm.deposit.type === dt.key ? 'border-[#10B981] bg-emerald-50/40' : 'border-gray-200'"
                  >
                    <input v-model="settingsForm.deposit.type" :value="dt.key" type="radio" class="mt-0.5 h-4 w-4 accent-[#10B981]" />
                    <div>
                      <p class="text-xs font-extrabold text-[#181A1F]">{{ dt.label }}</p>
                      <p class="mt-0.5 text-[11px] leading-relaxed text-slate-500">{{ dt.desc }}</p>
                    </div>
                  </label>
                </div>
              </div>

              <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                <div>
                  <label class="mb-1 block text-xs font-extrabold text-slate-700">قيمة العربون (اختياري)</label>
                  <input
                    v-model.number="settingsForm.deposit.amount"
                    type="number"
                    min="0"
                    step="0.01"
                    placeholder="مثال: 50"
                    class="w-full rounded-xl border border-gray-200 px-3 py-2 text-sm font-bold focus:border-[#10B981] focus:outline-none"
                  />
                </div>
                <div>
                  <label class="mb-1 block text-xs font-extrabold text-slate-700">العملة</label>
                  <input
                    v-model="settingsForm.deposit.currency"
                    type="text"
                    placeholder="ر.س"
                    class="w-full rounded-xl border border-gray-200 px-3 py-2 text-sm font-bold focus:border-[#10B981] focus:outline-none"
                  />
                </div>
              </div>

              <div>
                <label class="mb-1 block text-xs font-extrabold text-slate-700">بيانات الحساب البنكي / طريقة الدفع (تُعرض للعميل)</label>
                <textarea
                  v-model="settingsForm.deposit.instructions"
                  rows="3"
                  placeholder="مثال: مصرف الراجحي — الآيبان SA0000000000000000000000 — باسم عيادة النخبة"
                  class="w-full rounded-xl border border-gray-200 px-3 py-2 text-sm focus:border-[#10B981] focus:outline-none"
                ></textarea>
              </div>

              <div>
                <label class="mb-1 block text-xs font-extrabold text-slate-700">نص طلب الإيصال المخصص (اختياري — اتركه فارغاً للنص التلقائي)</label>
                <textarea
                  v-model="settingsForm.deposit.prompt"
                  rows="2"
                  placeholder="مثال: يرجى تحويل العربون وإرفاق صورة الإيصال هنا لمراجعة الطلب وتأكيد موعدك."
                  class="w-full rounded-xl border border-gray-200 px-3 py-2 text-sm focus:border-[#10B981] focus:outline-none"
                ></textarea>
              </div>
            </div>
          </div>

          <!-- Card 3B: Booking Horizon & Registration Window -->
          <div class="rounded-2xl border border-gray-100 bg-white p-5 space-y-5">
            <div class="flex flex-wrap items-center justify-between gap-3">
              <div class="flex items-center gap-2">
                <Clock class="h-5 w-5 text-emerald-600" />
                <div>
                  <h2 class="text-base font-black text-[#181A1F]">نطاق الحجز وأوقات فتح التسجيل</h2>
                  <p class="text-xs text-slate-400">حصر الحجوزات بأسبوع التسجيل الحالي فقط والتحكم بساعات استقبال التسجيل (مثل السبت 9ص–12ظ)</p>
                </div>
              </div>
              <span
                class="inline-flex items-center gap-1.5 rounded-full px-3 py-1 text-xs font-black"
                :class="registrationWindowOpen ? 'bg-emerald-50 text-emerald-700' : 'bg-rose-50 text-rose-700'"
              >
                <span class="h-2 w-2 rounded-full" :class="registrationWindowOpen ? 'bg-emerald-500' : 'bg-rose-500'" />
                {{ registrationWindowOpen ? 'التسجيل مفتوح حالياً' : 'التسجيل مغلق حالياً' }}
              </span>
            </div>

            <div class="space-y-2">
              <label class="block text-xs font-extrabold text-slate-700">نطاق التواريخ المسموح بحجزها</label>
              <div class="grid grid-cols-1 gap-2.5 sm:grid-cols-3">
                <label
                  v-for="hm in horizonModes"
                  :key="hm.key"
                  class="flex cursor-pointer items-start gap-2.5 rounded-xl border p-3 transition"
                  :class="settingsForm.horizon.mode === hm.key ? 'border-[#10B981] bg-emerald-50/40' : 'border-gray-200'"
                >
                  <input v-model="settingsForm.horizon.mode" :value="hm.key" type="radio" class="mt-0.5 h-4 w-4 accent-[#10B981]" />
                  <div>
                    <p class="text-xs font-black text-[#181A1F]">{{ hm.label }}</p>
                    <p class="mt-0.5 text-[11px] text-slate-500">{{ hm.desc }}</p>
                  </div>
                </label>
              </div>
              <div v-if="settingsForm.horizon.mode === 'rolling_days'" class="mt-2 flex items-center gap-2">
                <label class="text-xs font-bold text-slate-600">عدد الأيام للأمام:</label>
                <input v-model.number="settingsForm.horizon.max_days" type="number" min="1" max="90" class="w-24 rounded-xl border border-gray-200 px-3 py-1.5 text-sm font-bold focus:border-[#10B981] focus:outline-none" />
              </div>
            </div>

            <div class="border-t border-gray-100 pt-4 space-y-4">
              <div class="flex items-center justify-between gap-3">
                <div>
                  <p class="text-xs font-black text-[#181A1F]">تقييد أوقات فتح التسجيل عبر البوت</p>
                  <p class="text-[11px] text-slate-400">عند الإغلاق يرد البوت تلقائياً بموعد فتح التسجيل بدلاً من قبول طلبات جديدة</p>
                </div>
                <label class="inline-flex cursor-pointer items-center gap-2 rounded-xl border border-gray-200 px-3 py-2 text-xs font-extrabold">
                  <input v-model="settingsForm.registration_window.enabled" type="checkbox" class="h-4 w-4 accent-[#10B981]" />
                  <span>{{ settingsForm.registration_window.enabled ? 'مفعّل' : 'مفتوح دائماً' }}</span>
                </label>
              </div>

              <div v-if="settingsForm.registration_window.enabled" class="space-y-4 rounded-xl bg-slate-50/70 p-4">
                <div>
                  <div class="mb-2 flex flex-wrap items-center justify-between gap-2">
                    <label class="text-xs font-extrabold text-slate-700">أيام فتح التسجيل</label>
                    <div class="flex flex-wrap items-center gap-1.5">
                      <button
                        type="button"
                        class="rounded-lg border border-gray-200 bg-white px-2.5 py-1 text-[11px] font-bold text-slate-600 hover:bg-slate-50"
                        @click="settingsForm.registration_window.days = ['sat']"
                      >
                        السبت فقط
                      </button>
                      <button
                        type="button"
                        class="rounded-lg border border-gray-200 bg-white px-2.5 py-1 text-[11px] font-bold text-slate-600 hover:bg-slate-50"
                        @click="settingsForm.registration_window.days = ['sat', 'sun', 'mon', 'tue', 'wed', 'thu']"
                      >
                        السبت – الخميس
                      </button>
                      <button
                        type="button"
                        class="rounded-lg border border-gray-200 bg-white px-2.5 py-1 text-[11px] font-bold text-slate-600 hover:bg-slate-50"
                        @click="settingsForm.registration_window.days = weekDays.map(d => d.key)"
                      >
                        كل الأيام
                      </button>
                    </div>
                  </div>
                  <div class="flex flex-wrap gap-1.5">
                    <button
                      v-for="d in weekDays"
                      :key="d.key"
                      type="button"
                      class="rounded-xl border px-3 py-1.5 text-xs font-extrabold transition"
                      :class="settingsForm.registration_window.days.includes(d.key)
                        ? 'border-[#10B981] bg-emerald-600 text-white'
                        : 'border-gray-200 bg-white text-slate-500 hover:bg-slate-50'"
                      @click="toggleWindowDay(d.key)"
                    >
                      {{ d.label }}
                    </button>
                  </div>
                </div>

                <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
                  <div>
                    <label class="mb-1 block text-xs font-extrabold text-slate-700">يبدأ الساعة</label>
                    <input v-model="settingsForm.registration_window.start_time" type="time" class="w-full rounded-xl border border-gray-200 bg-white px-3 py-2 text-sm font-bold focus:border-[#10B981] focus:outline-none" />
                  </div>
                  <div>
                    <label class="mb-1 block text-xs font-extrabold text-slate-700">ينتهي الساعة</label>
                    <input v-model="settingsForm.registration_window.end_time" type="time" class="w-full rounded-xl border border-gray-200 bg-white px-3 py-2 text-sm font-bold focus:border-[#10B981] focus:outline-none" />
                  </div>
                  <div>
                    <label class="mb-1 block text-xs font-extrabold text-slate-700">المنطقة الزمنية</label>
                    <select v-model="settingsForm.registration_window.timezone" class="w-full rounded-xl border border-gray-200 bg-white px-3 py-2 text-xs font-bold focus:border-[#10B981] focus:outline-none">
                      <option value="Asia/Aden">Asia/Aden (عدن / اليمن)</option>
                      <option value="Asia/Riyadh">Asia/Riyadh (الرياض)</option>
                      <option value="Asia/Dubai">Asia/Dubai (دبي)</option>
                      <option value="Africa/Cairo">Africa/Cairo (القاهرة)</option>
                      <option value="Asia/Amman">Asia/Amman (عمّان)</option>
                    </select>
                  </div>
                </div>

                <div>
                  <label class="mb-2 block text-xs font-extrabold text-slate-700">التحكم اليدوي الفوري</label>
                  <div class="grid grid-cols-1 gap-2 sm:grid-cols-3">
                    <button
                      v-for="ov in overrideModes"
                      :key="ov.key"
                      type="button"
                      class="rounded-xl border px-3 py-2 text-xs font-extrabold transition"
                      :class="settingsForm.registration_window.manual_override === ov.key
                        ? 'border-[#10B981] bg-emerald-600 text-white'
                        : 'border-gray-200 bg-white text-slate-600 hover:bg-slate-50'"
                      @click="settingsForm.registration_window.manual_override = ov.key"
                    >
                      {{ ov.label }}
                    </button>
                  </div>
                </div>

                <div>
                  <label class="mb-1 block text-xs font-extrabold text-slate-700">رسالة الرد عند إغلاق التسجيل</label>
                  <textarea v-model="settingsForm.registration_window.closed_message" rows="2" class="w-full rounded-xl border border-gray-200 bg-white px-3 py-2 text-xs font-medium focus:border-[#10B981] focus:outline-none" />
                </div>
              </div>
            </div>
          </div>

          <!-- Card 3C: Weekly Doctors & Shifts Schedule -->
          <div class="rounded-2xl border border-gray-100 bg-white p-5 space-y-5">
            <div class="flex flex-wrap items-center justify-between gap-3">
              <div class="flex items-center gap-2">
                <Stethoscope class="h-5 w-5 text-emerald-600" />
                <div>
                  <h2 class="text-base font-black text-[#181A1F]">جدول العيادات والأطباء الأسبوعي (صباح / مساء)</h2>
                  <p class="text-xs text-slate-400">عند التفعيل يختار المراجع الطبيب ثم الفترة المتاحة لهذا الأسبوع مع عداد أدوار وسعة مستقلة لكل طبيب وفترة</p>
                </div>
              </div>
              <div class="flex flex-wrap items-center gap-2">
                <NuxtLink
                  to="/company/knowledge"
                  class="inline-flex items-center gap-1.5 rounded-xl border border-gray-200 bg-white px-3 py-2 text-xs font-extrabold text-slate-700 transition hover:bg-slate-50"
                >
                  <FileSpreadsheet class="h-3.5 w-3.5 text-emerald-600" />
                  <span>إدارة الأطباء في قاعدة المعرفة</span>
                </NuxtLink>
                <button
                  type="button"
                  class="inline-flex items-center gap-1.5 rounded-xl border border-emerald-200 bg-emerald-50 px-3 py-2 text-xs font-black text-emerald-800 transition hover:bg-emerald-100"
                  @click="applyHeartCenterTemplate"
                >
                  <Sparkles class="h-3.5 w-3.5" />
                  <span>تطبيق قالب مؤسسة القلب (11 طبيب)</span>
                </button>
                <label class="inline-flex cursor-pointer items-center gap-2 rounded-xl border border-gray-200 px-3 py-2 text-xs font-extrabold">
                  <input v-model="settingsForm.schedule.enabled" type="checkbox" class="h-4 w-4 accent-[#10B981]" />
                  <span>{{ settingsForm.schedule.enabled ? 'مفعّل' : 'معطّل' }}</span>
                </label>
              </div>
            </div>

            <div v-if="settingsForm.schedule.enabled" class="space-y-4 border-t border-gray-100 pt-4">
              <div class="grid grid-cols-1 gap-3 sm:grid-cols-6">
                <div>
                  <label class="mb-1 block text-xs font-extrabold text-slate-700">السعة الافتراضية للفترة</label>
                  <input v-model.number="settingsForm.schedule.default_slot_capacity" type="number" min="1" max="500" class="w-full rounded-xl border border-gray-200 px-3 py-2 text-sm font-bold focus:border-[#10B981] focus:outline-none" />
                </div>
                <div>
                  <label class="mb-1 block text-xs font-extrabold text-rose-700" title="قبل بداية مناوبة الطبيب بكم ساعة يختفي زر الاعتذار تلقائياً">مهلة اعتذار الطبيب (ساعات)</label>
                  <input v-model.number="settingsForm.schedule.absence_cutoff_hours" type="number" min="0.5" max="24" step="0.5" placeholder="3" class="w-full rounded-xl border border-rose-200 bg-rose-50/30 px-3 py-2 text-sm font-black text-rose-800 focus:border-[#10B981] focus:bg-white focus:outline-none" />
                </div>
                <div>
                  <label class="mb-1 block text-xs font-extrabold text-slate-700">بداية الصباح</label>
                  <input v-model="settingsForm.schedule.shifts.morning.default_time" type="time" class="w-full rounded-xl border border-gray-200 px-3 py-2 text-sm font-bold focus:border-[#10B981] focus:outline-none" />
                </div>
                <div>
                  <label class="mb-1 block text-xs font-extrabold text-slate-700">نهاية الصباح</label>
                  <input v-model="settingsForm.schedule.shifts.morning.end_time" type="time" class="w-full rounded-xl border border-gray-200 px-3 py-2 text-sm font-bold focus:border-[#10B981] focus:outline-none" />
                </div>
                <div>
                  <label class="mb-1 block text-xs font-extrabold text-slate-700">بداية المساء</label>
                  <input v-model="settingsForm.schedule.shifts.evening.default_time" type="time" class="w-full rounded-xl border border-gray-200 px-3 py-2 text-sm font-bold focus:border-[#10B981] focus:outline-none" />
                </div>
                <div>
                  <label class="mb-1 block text-xs font-extrabold text-slate-700">نهاية المساء</label>
                  <input v-model="settingsForm.schedule.shifts.evening.end_time" type="time" class="w-full rounded-xl border border-gray-200 px-3 py-2 text-sm font-bold focus:border-[#10B981] focus:outline-none" />
                </div>
              </div>

              <div class="flex items-center justify-between gap-2">
                <p class="text-xs font-black text-slate-700">الأطباء المناوبون ({{ settingsForm.schedule.doctors.length }})</p>
                <button
                  type="button"
                  class="inline-flex items-center gap-1 rounded-xl border border-gray-200 px-3 py-1.5 text-xs font-extrabold text-slate-700 hover:bg-slate-50"
                  @click="addScheduleDoctor"
                >
                  <Plus class="h-3.5 w-3.5" />
                  <span>إضافة طبيب</span>
                </button>
              </div>

              <div class="space-y-3">
                <div
                  v-for="(doc, dIdx) in settingsForm.schedule.doctors"
                  :key="doc.id || dIdx"
                  class="rounded-2xl border border-gray-200 bg-slate-50/40 p-3.5 space-y-3"
                >
                  <div class="flex flex-wrap items-center gap-2">
                    <input
                      v-model="doc.name"
                      type="text"
                      placeholder="اسم الطبيب (مثال: د. سعيد وحدين)"
                      class="flex-1 min-w-[180px] rounded-xl border border-gray-200 bg-white px-3 py-2 text-xs font-black text-[#181A1F] focus:border-[#10B981] focus:outline-none"
                    />
                    <input
                      v-model="doc.specialty"
                      type="text"
                      placeholder="العيادة / التخصص"
                      class="w-40 rounded-xl border border-gray-200 bg-white px-3 py-2 text-xs font-bold text-slate-700 focus:border-[#10B981] focus:outline-none"
                    />
                    <label class="inline-flex cursor-pointer items-center gap-1.5 rounded-xl border border-gray-200 bg-white px-2.5 py-2 text-[11px] font-extrabold text-slate-600">
                      <input v-model="doc.active" type="checkbox" class="h-3.5 w-3.5 accent-[#10B981]" />
                      <span>نشط</span>
                    </label>
                    <button
                      type="button"
                      class="rounded-xl p-2 text-rose-600 hover:bg-rose-50"
                      title="حذف الطبيب"
                      @click="removeScheduleDoctor(dIdx)"
                    >
                      <Trash2 class="h-4 w-4" />
                    </button>
                  </div>

                  <div class="grid grid-cols-2 gap-2 sm:grid-cols-3 lg:grid-cols-6">
                    <div
                      v-for="day in scheduleDays"
                      :key="day.key"
                      class="rounded-xl border border-gray-200 bg-white p-2 space-y-1.5"
                    >
                      <p class="text-center text-[11px] font-black text-slate-700">{{ day.label }}</p>
                      <div v-for="sh in (['morning', 'evening'] as const)" :key="sh" class="flex items-center gap-1">
                        <button
                          type="button"
                          class="flex-1 rounded-lg px-1.5 py-1 text-[10px] font-black transition"
                          :class="isDoctorSlotEnabled(doc, day.key, sh)
                            ? (sh === 'morning' ? 'bg-sky-600 text-white' : 'bg-indigo-600 text-white')
                            : 'bg-slate-100 text-slate-400 hover:bg-slate-200'"
                          @click="toggleDoctorSlot(doc, day.key, sh)"
                        >
                          {{ sh === 'morning' ? 'صباح' : 'مساء' }}
                        </button>
                        <input
                          v-if="isDoctorSlotEnabled(doc, day.key, sh)"
                          :value="getDoctorSlotCapacity(doc, day.key, sh)"
                          type="number"
                          min="1"
                          max="500"
                          :placeholder="String(settingsForm.schedule.default_slot_capacity || 15)"
                          class="w-11 rounded-lg border border-gray-200 px-1 py-0.5 text-center text-[10px] font-black text-slate-700 focus:border-[#10B981] focus:outline-none"
                          title="سعة الفترة"
                          @input="setDoctorSlotCapacity(doc, day.key, sh, ($event.target as HTMLInputElement).value)"
                        />
                      </div>
                    </div>
                  </div>

                  <!-- Doctor Login Account (Email + Password for Doctor Self-Service Portal) -->
                  <div class="rounded-xl border border-emerald-200/70 bg-emerald-50/35 p-3 space-y-2">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                      <span class="text-[11px] font-black text-emerald-900">🔐 حساب دخول الطبيب (لوحة تقديم الاعتذار)</span>
                      <span
                        v-if="doc.has_account"
                        class="rounded-full bg-emerald-100 px-2 py-0.5 text-[10px] font-black text-emerald-800"
                      >
                        حساب مفعّل ✓
                      </span>
                      <span v-else class="text-[10px] font-bold text-slate-400">
                        أدخل البريد وكلمة المرور لإنشاء حساب للطبيب
                      </span>
                    </div>
                    <div class="grid grid-cols-1 gap-2 sm:grid-cols-3">
                      <input
                        v-model="doc.account_email"
                        type="email"
                        dir="ltr"
                        placeholder="doctor@clinic.com"
                        class="rounded-xl border border-gray-200 bg-white px-3 py-1.5 text-xs font-bold text-slate-700 focus:border-[#10B981] focus:outline-none"
                      />
                      <input
                        v-model="doc.account_password"
                        type="password"
                        autocomplete="new-password"
                        :placeholder="doc.has_account ? 'كلمة مرور جديدة (اتركه فارغاً للإبقاء)' : 'كلمة المرور (6 أحرف+)'"
                        class="rounded-xl border border-gray-200 bg-white px-3 py-1.5 text-xs font-bold text-slate-700 focus:border-[#10B981] focus:outline-none"
                      />
                      <input
                        v-model.number="doc.absence_cutoff_hours"
                        type="number"
                        min="0.5"
                        max="24"
                        step="0.5"
                        :placeholder="`مهلة مخصصة (الافتراضي ${settingsForm.schedule.absence_cutoff_hours || 3} س)`"
                        class="rounded-xl border border-gray-200 bg-white px-3 py-1.5 text-xs font-bold text-slate-700 focus:border-[#10B981] focus:outline-none"
                      />
                    </div>
                  </div>

                  <!-- Per-Doctor Flexible Registration Window -->
                  <div v-if="doc.registration_window" class="rounded-xl border border-gray-200 bg-white p-3 space-y-3">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                      <span class="text-[11px] font-black text-slate-700">أوقات فتح التسجيل المرنة لهذا الطبيب:</span>
                      <div class="flex flex-wrap items-center gap-1.5">
                        <button
                          v-for="dm in doctorWindowModes"
                          :key="dm.key"
                          type="button"
                          class="rounded-lg border px-2.5 py-1 text-[11px] font-extrabold transition"
                          :class="doc.registration_window.mode === dm.key
                            ? 'border-[#10B981] bg-emerald-600 text-white'
                            : 'border-gray-200 bg-slate-50 text-slate-600 hover:bg-slate-100'"
                          @click="doc.registration_window.mode = dm.key"
                        >
                          {{ dm.label }}
                        </button>
                      </div>
                    </div>

                    <div v-if="doc.registration_window.mode === 'custom'" class="space-y-3 border-t border-gray-100 pt-3">
                      <div class="flex flex-wrap items-center justify-between gap-1.5">
                        <div class="flex flex-wrap gap-1">
                          <button
                            v-for="d in weekDays"
                            :key="d.key"
                            type="button"
                            class="rounded-lg border px-2 py-1 text-[11px] font-bold transition"
                            :class="doc.registration_window.days.includes(d.key)
                              ? 'border-[#10B981] bg-emerald-600 text-white'
                              : 'border-gray-200 bg-white text-slate-500'"
                            @click="toggleDoctorWindowDay(doc, d.key)"
                          >
                            {{ d.label }}
                          </button>
                        </div>
                        <div class="flex items-center gap-1">
                          <button type="button" class="rounded-md border border-gray-200 px-2 py-0.5 text-[10px] font-bold text-slate-600" @click="doc.registration_window.days = ['sat']">السبت فقط</button>
                          <button type="button" class="rounded-md border border-gray-200 px-2 py-0.5 text-[10px] font-bold text-slate-600" @click="doc.registration_window.days = weekDays.map(x => x.key)">كل الأيام</button>
                        </div>
                      </div>

                      <div class="grid grid-cols-1 gap-2 sm:grid-cols-4">
                        <div>
                          <label class="mb-0.5 block text-[10px] font-bold text-slate-500">يبدأ الساعة</label>
                          <input v-model="doc.registration_window.start_time" type="time" class="w-full rounded-lg border border-gray-200 px-2 py-1 text-xs font-bold" />
                        </div>
                        <div>
                          <label class="mb-0.5 block text-[10px] font-bold text-slate-500">ينتهي الساعة</label>
                          <input v-model="doc.registration_window.end_time" type="time" class="w-full rounded-lg border border-gray-200 px-2 py-1 text-xs font-bold" />
                        </div>
                        <div>
                          <label class="mb-0.5 block text-[10px] font-bold text-slate-500">المنطقة الزمنية</label>
                          <select v-model="doc.registration_window.timezone" class="w-full rounded-lg border border-gray-200 px-2 py-1 text-[11px] font-bold">
                            <option value="Asia/Aden">Asia/Aden</option>
                            <option value="Asia/Riyadh">Asia/Riyadh</option>
                            <option value="Asia/Dubai">Asia/Dubai</option>
                            <option value="Africa/Cairo">Africa/Cairo</option>
                          </select>
                        </div>
                        <div>
                          <label class="mb-0.5 block text-[10px] font-bold text-slate-500">التحكم الفوري</label>
                          <select v-model="doc.registration_window.manual_override" class="w-full rounded-lg border border-gray-200 px-2 py-1 text-[11px] font-bold">
                            <option value="auto">تلقائي</option>
                            <option value="force_open">فتح الآن</option>
                            <option value="force_closed">إغلاق الآن</option>
                          </select>
                        </div>
                      </div>

                      <div>
                        <input
                          v-model="doc.registration_window.closed_message"
                          type="text"
                          placeholder="رسالة مخصصة عند إغلاق التسجيل لهذا الطبيب (اختياري)..."
                          class="w-full rounded-lg border border-gray-200 px-2.5 py-1.5 text-xs focus:border-[#10B981] focus:outline-none"
                        />
                      </div>
                    </div>
                  </div>
                </div>
              </div>
            </div>
          </div>

          <!-- Card 4: Optional Google Sheets Link -->
          <div class="rounded-2xl border border-gray-100 bg-white p-5 space-y-4">
            <div class="flex items-center gap-2">
              <FileSpreadsheet class="h-5 w-5 text-emerald-600" />
              <h2 class="text-base font-black text-[#181A1F]">ربط Google Sheets (اختياري)</h2>
            </div>

            <div>
              <label class="mb-1 block text-xs font-extrabold text-slate-700">بريد الخدمة (شارِك ملف Sheet مع هذا البريد كـ Editor)</label>
              <div class="flex items-center gap-2">
                <input :value="serviceAccountEmail" readonly dir="ltr" class="w-full rounded-xl border border-gray-200 bg-slate-50 px-3 py-2 text-xs font-bold text-slate-600" />
                <button v-if="serviceAccountConfigured" type="button" class="shrink-0 rounded-xl border border-gray-200 px-3 py-2 text-xs font-bold hover:bg-slate-50" @click="copyEmail">
                  نسخ
                </button>
              </div>
            </div>

            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
              <div>
                <label class="mb-1 block text-xs font-extrabold text-slate-700">رابط ملف Google Sheet</label>
                <input v-model="settingsForm.booking_sheet_url" type="text" dir="ltr" placeholder="https://docs.google.com/spreadsheets/d/..." class="w-full rounded-xl border border-gray-200 px-3 py-2 text-sm focus:border-[#10B981] focus:outline-none" />
              </div>
              <div>
                <label class="mb-1 block text-xs font-extrabold text-slate-700">اسم الورقة / التبويب (اختياري)</label>
                <input v-model="settingsForm.booking_sheet_tab" type="text" placeholder="الورقة الأولى افتراضياً" class="w-full rounded-xl border border-gray-200 px-3 py-2 text-sm focus:border-[#10B981] focus:outline-none" />
              </div>
            </div>

            <div v-if="sheetHeaders.length" class="rounded-xl border border-emerald-100 bg-emerald-50/50 p-3">
              <p class="text-xs font-extrabold text-emerald-800">الأعمدة المتزامنة من Google Sheet:</p>
              <div class="mt-2 flex flex-wrap gap-1.5">
                <span v-for="h in sheetHeaders" :key="h" class="rounded-lg bg-white px-2.5 py-1 text-xs font-bold text-emerald-700">{{ h }}</span>
              </div>
            </div>

            <div class="flex flex-wrap items-center justify-end gap-2 pt-2">
              <button
                type="button"
                :disabled="syncing"
                class="inline-flex items-center gap-1.5 rounded-xl border border-gray-200 px-4 py-2.5 text-xs font-extrabold text-slate-700 hover:bg-slate-50"
                @click="syncHeaders"
              >
                <RefreshCw class="h-4 w-4" :class="{ 'animate-spin': syncing }" />
                <span>فحص أعمدة Google Sheet</span>
              </button>

              <button
                type="button"
                :disabled="savingSettings"
                class="inline-flex items-center gap-2 rounded-xl bg-[#10B981] px-5 py-2.5 text-xs font-black text-white shadow-xs transition hover:bg-[#059669] disabled:opacity-60"
                @click="saveBookingSettings"
              >
                <Save class="h-4 w-4" />
                <span>{{ savingSettings ? 'جاري الحفظ...' : 'حفظ إعدادات الحجز والعربون' }}</span>
              </button>
            </div>
          </div>
        </div>

        <!-- Sticky Live Bot Preview Column -->
        <div class="lg:col-span-4">
          <div class="sticky top-24 rounded-2xl border border-gray-100 bg-white p-5 space-y-3">
            <h3 class="text-sm font-black text-[#181A1F]">معاينة محادثة البوت المباشرة</h3>
            <p class="text-[11px] text-slate-500">هكذا سيتفاعل البوت مع العميل وفق إعداداتك الحالية:</p>

            <div class="rounded-2xl bg-[#EFEAE2] p-4 space-y-3 text-xs">
              <div class="mr-auto max-w-[85%] rounded-xl bg-[#D9FDD3] px-3 py-2 font-bold text-[#181A1F]">
                أبغى أحجز موعد
              </div>

              <div class="ml-auto max-w-[95%] rounded-xl bg-white px-3.5 py-2.5 text-[#181A1F] shadow-xs whitespace-pre-line leading-relaxed">
                {{ previewBookingReply }}
              </div>

              <template v-if="settingsForm.deposit.enabled">
                <div class="mr-auto max-w-[85%] rounded-xl bg-[#D9FDD3] px-3 py-2 font-bold text-[#181A1F]">
                  تم تزويدك بجميع البيانات ✅
                </div>
                <div class="ml-auto max-w-[95%] rounded-xl bg-white px-3.5 py-2.5 text-[#181A1F] shadow-xs whitespace-pre-line leading-relaxed">
                  {{ previewDepositReply }}
                </div>
              </template>
            </div>
          </div>
        </div>
      </div>
    </template>

    <!-- ==================== VIEW 3: DOCTOR ABSENCES (ADMIN) ==================== -->
    <template v-else-if="activeView === 'absences'">
      <div class="space-y-4">
        <!-- KPI Strip -->
        <div class="grid grid-cols-2 gap-4 sm:grid-cols-4">
          <div class="rounded-2xl border border-slate-200/80 bg-white p-4">
            <p class="text-xs font-semibold text-slate-500">إجمالي الاعتذارات</p>
            <p class="mt-1 tabular-nums text-2xl font-extrabold text-[#181A1F]">{{ absenceCounts.all ?? 0 }}</p>
          </div>
          <div class="rounded-2xl border border-rose-200/80 bg-rose-50/40 p-4">
            <p class="text-xs font-semibold text-rose-700">بانتظار مراجعة الإدارة</p>
            <p class="mt-1 tabular-nums text-2xl font-extrabold text-rose-700">{{ absenceCounts.active ?? 0 }}</p>
          </div>
          <div class="rounded-2xl border border-amber-200/80 bg-amber-50/40 p-4">
            <p class="text-xs font-semibold text-amber-800">اعتذارات نشطة اليوم</p>
            <p class="mt-1 tabular-nums text-2xl font-extrabold text-amber-800">{{ absenceCounts.today_active ?? 0 }}</p>
          </div>
          <div class="rounded-2xl border border-emerald-200/80 bg-emerald-50/40 p-4">
            <p class="text-xs font-semibold text-emerald-700">تم الاطلاع / ملغي</p>
            <p class="mt-1 tabular-nums text-2xl font-extrabold text-emerald-700">
              {{ (absenceCounts.acknowledged ?? 0) + (absenceCounts.cancelled ?? 0) }}
            </p>
          </div>
        </div>

        <!-- Filters -->
        <div class="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-slate-200/80 bg-white p-4">
          <div class="flex flex-wrap items-center gap-2">
            <button
              v-for="st in ([{ key: 'all', label: 'الكل' }, { key: 'active', label: 'بانتظار المراجعة' }, { key: 'acknowledged', label: 'تم الاطلاع' }, { key: 'cancelled', label: 'ملغي من الإدارة' }] as const)"
              :key="st.key"
              type="button"
              class="rounded-xl px-3 py-1.5 text-xs font-black transition"
              :class="absenceFilterStatus === st.key ? 'bg-[#10B981] text-white' : 'bg-slate-100 text-slate-600 hover:bg-slate-200'"
              @click="absenceFilterStatus = st.key; loadDoctorAbsences()"
            >
              {{ st.label }}
            </button>
          </div>

          <div class="flex items-center gap-2">
            <input
              v-model="absenceFilterDate"
              type="date"
              class="rounded-xl border border-gray-200 px-3 py-1.5 text-xs font-bold text-slate-700 focus:border-[#10B981] focus:outline-none"
              @change="loadDoctorAbsences"
            />
            <button
              v-if="absenceFilterDate"
              type="button"
              class="rounded-xl border border-gray-200 px-2.5 py-1.5 text-xs font-bold text-slate-500 hover:bg-slate-50"
              @click="absenceFilterDate = ''; loadDoctorAbsences()"
            >
              مسح التاريخ
            </button>
            <button
              type="button"
              :disabled="loadingAbsences"
              class="inline-flex items-center gap-1.5 rounded-xl border border-gray-200 bg-white px-3 py-1.5 text-xs font-extrabold text-slate-700 hover:bg-slate-50"
              @click="loadDoctorAbsences"
            >
              <RefreshCw class="h-3.5 w-3.5" :class="{ 'animate-spin': loadingAbsences }" />
              <span>تحديث</span>
            </button>
          </div>
        </div>

        <!-- Absences List -->
        <div v-if="loadingAbsences" class="rounded-2xl border border-slate-200/80 bg-white p-10 text-center text-sm font-bold text-slate-400">
          جاري تحميل قائمة اعتذارات الأطباء...
        </div>
        <div v-else-if="!doctorAbsences.length" class="rounded-2xl border border-dashed border-slate-200 bg-white p-12 text-center space-y-2">
          <CalendarX2 class="mx-auto h-9 w-9 text-slate-300" />
          <p class="text-sm font-black text-slate-600">لا توجد اعتذارات أطباء مسجّلة حالياً</p>
          <p class="text-xs text-slate-400">
            عند قيام أي طبيب بتقديم اعتذار قبل مهلة بداية دوامه، سيظهر هنا فوراً مع قائمة المراجعين المسجلين في عيادته.
          </p>
        </div>

        <div v-else class="space-y-3">
          <div
            v-for="ab in doctorAbsences"
            :key="ab.id"
            class="rounded-2xl border bg-white p-5 space-y-3 transition"
            :class="ab.status === 'active' ? 'border-rose-200' : 'border-slate-200/80'"
          >
            <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
              <div class="space-y-1.5">
                <div class="flex flex-wrap items-center gap-2">
                  <span class="inline-flex items-center gap-1.5 text-base font-black text-[#181A1F]">
                    <Stethoscope class="h-4 w-4 text-emerald-600" />
                    {{ ab.doctor_name }}
                  </span>
                  <span class="rounded-lg bg-slate-100 px-2.5 py-0.5 text-xs font-extrabold text-slate-700">
                    {{ ab.absence_date }} · {{ ab.shift_label }}
                  </span>
                  <span
                    class="rounded-full px-2.5 py-0.5 text-[11px] font-black"
                    :class="ab.status === 'cancelled'
                      ? 'bg-slate-100 text-slate-500'
                      : ab.status === 'acknowledged'
                        ? 'bg-emerald-50 text-emerald-700'
                        : 'bg-rose-100 text-rose-700'"
                  >
                    {{ ab.status_label }}
                  </span>
                </div>

                <p class="rounded-xl bg-slate-50 px-3.5 py-2.5 text-xs font-bold leading-relaxed text-slate-800">
                  <span class="text-slate-400">العذر: </span>{{ ab.reason }}
                </p>

                <div class="flex flex-wrap items-center gap-3 text-[11px] font-bold text-slate-500">
                  <span>⏰ وقت التقديم: {{ ab.submitted_at }}</span>
                  <span class="text-amber-700">👥 المراجعون المسجلون: {{ ab.affected_appointments_count }} مراجع</span>
                  <span v-if="ab.cancelled_at" class="text-slate-400">
                    (تم الإلغاء: {{ ab.cancelled_at }}{{ ab.cancelled_by_name ? ` بواسطة ${ab.cancelled_by_name}` : '' }})
                  </span>
                </div>
              </div>

              <div class="flex flex-wrap items-center gap-2 shrink-0">
                <button
                  v-if="ab.status === 'active'"
                  type="button"
                  :disabled="actingAbsenceId === ab.id"
                  class="inline-flex items-center gap-1.5 rounded-xl bg-emerald-600 px-3.5 py-2 text-xs font-black text-white hover:bg-emerald-700 disabled:opacity-50"
                  @click="acknowledgeDoctorAbsence(ab)"
                >
                  <CheckCircle2 class="h-3.5 w-3.5" />
                  <span>تأكيد الاطلاع</span>
                </button>
                <button
                  v-if="ab.status !== 'cancelled'"
                  type="button"
                  :disabled="actingAbsenceId === ab.id"
                  class="inline-flex items-center gap-1.5 rounded-xl border border-rose-200 bg-rose-50 px-3.5 py-2 text-xs font-black text-rose-700 hover:bg-rose-100 disabled:opacity-50"
                  @click="cancelDoctorAbsence(ab)"
                >
                  <XCircle class="h-3.5 w-3.5" />
                  <span>إلغاء الاعتذار وإعادة فتح الحجز</span>
                </button>
              </div>
            </div>

            <!-- Affected Registered Patients List -->
            <div v-if="ab.affected_appointments?.length" class="border-t border-gray-100 pt-3">
              <button
                type="button"
                class="text-xs font-black text-emerald-700 hover:underline"
                @click="toggleExpandedAbsence(ab.id)"
              >
                {{ expandedAbsenceIds.includes(ab.id) ? 'إخفاء قائمة المراجعين ▲' : `عرض المراجعين المسجلين في هذه الفترة (${ab.affected_appointments.length}) ▼` }}
              </button>

              <div v-if="expandedAbsenceIds.includes(ab.id)" class="mt-2.5 overflow-x-auto rounded-xl border border-gray-200">
                <table class="w-full text-start text-xs">
                  <thead class="bg-slate-50 font-extrabold text-slate-600">
                    <tr>
                      <th class="px-3 py-2 text-start">الدور</th>
                      <th class="px-3 py-2 text-start">اسم المراجع</th>
                      <th class="px-3 py-2 text-start">رقم التواصل</th>
                      <th class="px-3 py-2 text-start">كود الحجز</th>
                    </tr>
                  </thead>
                  <tbody class="divide-y divide-gray-100">
                    <tr v-for="ap in ab.affected_appointments" :key="ap.id">
                      <td class="px-3 py-2 font-black text-emerald-700">#{{ ap.queue_number }}</td>
                      <td class="px-3 py-2 font-bold text-[#181A1F]">{{ ap.customer_name || '—' }}</td>
                      <td class="px-3 py-2 font-mono text-slate-600" dir="ltr">{{ ap.customer_phone || '—' }}</td>
                      <td class="px-3 py-2 font-mono text-slate-500" dir="ltr">{{ ap.booking_code }}</td>
                    </tr>
                  </tbody>
                </table>
              </div>
            </div>
          </div>
        </div>
      </div>
    </template>

    <!-- ==================== RICH REVIEW MODAL (BOOKING + RECEIPT + APPROVE/REJECT) ==================== -->
    <UiModalDialog
      :open="detailOpen"
      :title="`مراجعة طلب الحجز: ${selectedAppt?.booking_code || ''}`"
      max-width="max-w-2xl"
      @close="detailOpen = false"
    >
      <div v-if="selectedAppt" class="space-y-4 text-sm">
        <!-- Top Info Grid -->
        <div class="grid grid-cols-2 gap-3 rounded-2xl bg-slate-50 p-4 text-xs sm:grid-cols-3">
          <div>
            <p class="text-slate-400">العميل</p>
            <p class="mt-0.5 font-extrabold text-[#181A1F]">{{ selectedAppt.customer_name || 'عميل' }}</p>
          </div>
          <div>
            <p class="text-slate-400">رقم الهاتف</p>
            <p class="mt-0.5 font-mono font-bold text-[#181A1F]" dir="ltr">{{ selectedAppt.customer_phone }}</p>
          </div>
          <div>
            <p class="text-slate-400">القناة والدور</p>
            <p class="mt-0.5 font-extrabold text-[#181A1F]">{{ channelLabel(selectedAppt.channel) }} · دور #{{ selectedAppt.queue_number }}</p>
          </div>
          <div>
            <p class="text-slate-400">تاريخ الموعد</p>
            <p class="mt-0.5 font-extrabold text-[#181A1F]">{{ selectedAppt.appointment_date }}</p>
          </div>
          <div v-if="selectedAppt.doctor_name">
            <p class="text-slate-400">الطبيب / العيادة</p>
            <p class="mt-0.5 font-extrabold text-emerald-800">
              {{ selectedAppt.doctor_name }}
              <span v-if="selectedAppt.clinic_specialty" class="text-slate-500">({{ selectedAppt.clinic_specialty }})</span>
            </p>
          </div>
          <div v-if="selectedAppt.shift_label">
            <p class="text-slate-400">الفترة</p>
            <p class="mt-0.5 font-extrabold text-[#181A1F]">{{ selectedAppt.shift_label }}</p>
          </div>
          <div>
            <p class="text-slate-400">الوقت</p>
            <p class="mt-0.5 font-extrabold text-[#181A1F]">{{ selectedAppt.appointment_time || 'غير محدد' }}</p>
          </div>
          <div>
            <p class="text-slate-400">حالة الطلب</p>
            <div class="mt-0.5">
              <UiStatusBadge :label="selectedAppt.status_label" :tone="statusTone(selectedAppt.status)" dot />
            </div>
          </div>
        </div>

        <!-- Collected Dynamic Form Fields -->
        <div v-if="selectedAppt.form_data && Object.keys(selectedAppt.form_data).length" class="space-y-2">
          <p class="text-xs font-extrabold text-slate-600">بيانات الحجز المسجّلة من العميل:</p>
          <div class="grid grid-cols-1 gap-2 sm:grid-cols-2">
            <div
              v-for="(val, key) in selectedAppt.form_data"
              :key="key"
              class="flex items-center justify-between gap-2 rounded-xl border border-gray-100 bg-white px-3.5 py-2.5 text-xs"
            >
              <span class="font-bold text-slate-500">{{ key }}</span>
              <span class="font-extrabold text-[#181A1F]">{{ val }}</span>
            </div>
          </div>
        </div>

        <!-- Deposit & Receipt Image Section -->
        <div v-if="selectedAppt.deposit_required" class="space-y-3 rounded-2xl border border-sky-200 bg-sky-50/40 p-4">
          <div class="flex flex-wrap items-center justify-between gap-2">
            <div class="flex items-center gap-2">
              <Wallet class="h-4 w-4 text-sky-700" />
              <span class="text-xs font-black text-sky-950">بيانات العربون والإيصال</span>
            </div>
            <UiStatusBadge :label="selectedAppt.deposit_status_label" :tone="depositTone(selectedAppt.deposit_status)" dot />
          </div>

          <div class="grid grid-cols-1 gap-2 text-xs sm:grid-cols-2">
            <div v-if="selectedAppt.deposit_amount">
              <span class="text-slate-500">المبلغ المطلوب: </span>
              <strong class="text-[#181A1F]">{{ selectedAppt.deposit_amount }} {{ selectedAppt.deposit_currency || 'ر.س' }}</strong>
            </div>
            <div v-if="selectedAppt.deposit_reference">
              <span class="text-slate-500">رقم الحوالة / الملاحظة: </span>
              <strong class="text-[#181A1F]">{{ selectedAppt.deposit_reference }}</strong>
            </div>
          </div>

          <div v-if="selectedAppt.deposit_receipt_url" class="space-y-2">
            <div class="flex items-center justify-between">
              <span class="text-xs font-extrabold text-slate-700">صورة إيصال الحجز المرفقة:</span>
              <a
                :href="selectedAppt.deposit_receipt_url"
                target="_blank"
                rel="noopener"
                class="inline-flex items-center gap-1 text-xs font-extrabold text-emerald-700 hover:underline"
              >
                <ExternalLink class="h-3.5 w-3.5" />
                <span>فتح بالحجم الكامل</span>
              </a>
            </div>
            <div class="overflow-hidden rounded-xl border border-gray-200 bg-white p-2 text-center">
              <img
                :src="selectedAppt.deposit_receipt_url"
                alt="صورة إيصال الحجز"
                class="mx-auto max-h-80 w-auto rounded-lg object-contain"
              />
            </div>
          </div>
          <p v-else class="text-xs font-bold text-slate-500">لم تُرفق صورة إيصال (تم الاكتفاء بالبيانات المرجعية).</p>
        </div>

        <!-- Existing Rejection Reason -->
        <div v-if="selectedAppt.rejection_reason" class="rounded-xl bg-rose-50 p-3 text-xs font-bold text-rose-700">
          سبب الرفض المرسل للعميل: {{ selectedAppt.rejection_reason }}
        </div>

        <!-- Admin Decision Actions (Approve / Reject with Reason) -->
        <div v-if="selectedAppt.status === 'pending'" class="border-t border-gray-100 pt-4 space-y-3">
          <div v-if="inlineRejectOpen" class="space-y-2.5 rounded-2xl border border-rose-200 bg-rose-50/40 p-3.5">
            <p class="text-xs font-black text-rose-900">تحديد سبب الرفض (سيصل تلقائياً للعميل):</p>
            <div class="flex flex-wrap gap-1.5">
              <button
                v-for="r in quickRejectReasons"
                :key="r"
                type="button"
                class="rounded-lg border border-rose-200 bg-white px-2.5 py-1 text-[11px] font-bold text-rose-700 hover:bg-rose-100"
                @click="rejectReason = r"
              >
                {{ r }}
              </button>
            </div>
            <textarea
              v-model="rejectReason"
              rows="2"
              placeholder="اكتب سبب الرفض للعميل..."
              class="w-full rounded-xl border border-rose-200 bg-white px-3 py-2 text-xs focus:border-rose-400 focus:outline-none"
            ></textarea>
            <div class="flex justify-end gap-2">
              <button type="button" class="rounded-xl border border-gray-200 bg-white px-3.5 py-1.5 text-xs font-bold text-slate-600" @click="inlineRejectOpen = false">
                تراجع
              </button>
              <button
                type="button"
                :disabled="deciding"
                class="rounded-xl bg-rose-600 px-4 py-1.5 text-xs font-black text-white hover:bg-rose-700 disabled:opacity-60"
                @click="confirmReject"
              >
                {{ deciding ? 'جاري الإرسال...' : 'تأكيد الرفض وإشعار العميل' }}
              </button>
            </div>
          </div>

          <div v-else class="flex flex-wrap items-center justify-end gap-2">
            <button
              type="button"
              class="inline-flex items-center gap-1.5 rounded-xl bg-rose-50 px-4 py-2.5 text-xs font-extrabold text-rose-700 hover:bg-rose-100"
              @click="inlineRejectOpen = true; rejectReason = ''"
            >
              <XCircle class="h-4 w-4" />
              <span>رفض مع إرسال السبب</span>
            </button>
            <button
              type="button"
              :disabled="deciding"
              class="inline-flex items-center gap-1.5 rounded-xl bg-[#10B981] px-5 py-2.5 text-xs font-black text-white shadow-xs hover:bg-[#059669] disabled:opacity-60"
              @click="approveFromModal"
            >
              <CheckCircle2 class="h-4 w-4" />
              <span>{{ deciding ? 'جاري التأكيد...' : 'قبول وتأكيد الحجز والعربون' }}</span>
            </button>
          </div>
        </div>
      </div>
    </UiModalDialog>

    <!-- Print & PDF Export Settings Modal -->
    <UiModalDialog :open="printModalOpen" title="إعدادات طباعة وتصدير كشف المواعيد (PDF)" max-width="max-w-2xl" @close="printModalOpen = false">
      <div class="space-y-4 text-xs">
        <div class="rounded-xl border border-emerald-100 bg-emerald-50/50 p-3 flex flex-wrap items-center justify-between gap-2">
          <span class="font-extrabold text-emerald-900">اختر الطبيب أو العيادة والفترة والأعمدة الظاهرة ثم اطبع أو صدّر ملف PDF واضح ومرتب.</span>
          <span class="rounded-lg bg-white px-2.5 py-1 font-black text-emerald-700 border border-emerald-200">
            {{ printLoading ? 'جاري الحساب...' : `${printPreviewCount} موعد مطابق` }}
          </span>
        </div>

        <!-- Filter Scope inside Print Modal -->
        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
          <div>
            <label class="mb-1 block font-extrabold text-slate-700">الطبيب / العيادة</label>
            <select v-model="printConfig.doctor" class="w-full rounded-xl border border-gray-200 bg-white px-3 py-2 text-xs font-bold focus:border-[#10B981] focus:outline-none" @change="refreshPrintPreviewCount">
              <option value="all">جميع الأطباء والعيادات</option>
              <option v-for="doc in printDoctorsList" :key="doc.name" :value="doc.name">
                {{ doc.name }}{{ doc.specialty ? ` (${doc.specialty})` : '' }}
              </option>
            </select>
          </div>
          <div>
            <label class="mb-1 block font-extrabold text-slate-700">الفترة / الشفت</label>
            <select v-model="printConfig.shift" class="w-full rounded-xl border border-gray-200 bg-white px-3 py-2 text-xs font-bold focus:border-[#10B981] focus:outline-none" @change="refreshPrintPreviewCount">
              <option value="all">كل الفترات</option>
              <option value="morning">الفترة الصباحية</option>
              <option value="evening">الفترة المسائية</option>
            </select>
          </div>
          <div>
            <label class="mb-1 block font-extrabold text-slate-700">حالة المواعيد</label>
            <select v-model="printConfig.status" class="w-full rounded-xl border border-gray-200 bg-white px-3 py-2 text-xs font-bold focus:border-[#10B981] focus:outline-none" @change="refreshPrintPreviewCount">
              <option value="all">الكل</option>
              <option value="approved">مؤكد فقط</option>
              <option value="pending">قيد المراجعة فقط</option>
              <option value="completed">مكتمل فقط</option>
              <option value="rejected">مرفوض</option>
              <option value="cancelled">ملغي</option>
            </select>
          </div>
          <div>
            <label class="mb-1 block font-extrabold text-slate-700">اتجاه الصفحة</label>
            <select v-model="printConfig.orientation" class="w-full rounded-xl border border-gray-200 bg-white px-3 py-2 text-xs font-bold focus:border-[#10B981] focus:outline-none">
              <option value="landscape">أفقي (Landscape) — الأفضل للجداول</option>
              <option value="portrait">عمودي (Portrait)</option>
            </select>
          </div>
          <div>
            <label class="mb-1 block font-extrabold text-slate-700">من تاريخ</label>
            <input v-model="printConfig.date_from" type="date" class="w-full rounded-xl border border-gray-200 bg-white px-3 py-2 text-xs font-bold focus:border-[#10B981] focus:outline-none" @change="refreshPrintPreviewCount" />
          </div>
          <div>
            <label class="mb-1 block font-extrabold text-slate-700">إلى تاريخ</label>
            <input v-model="printConfig.date_to" type="date" class="w-full rounded-xl border border-gray-200 bg-white px-3 py-2 text-xs font-bold focus:border-[#10B981] focus:outline-none" @change="refreshPrintPreviewCount" />
          </div>
        </div>

        <div>
          <label class="mb-1 block font-extrabold text-slate-700">عنوان الكشف</label>
          <input v-model="printConfig.title" type="text" placeholder="كشف المواعيد والحجوزات" class="w-full rounded-xl border border-gray-200 px-3 py-2 text-xs font-bold focus:border-[#10B981] focus:outline-none" />
        </div>

        <!-- Visible Columns -->
        <div class="space-y-2 rounded-xl border border-gray-200 bg-slate-50/70 p-3">
          <p class="font-black text-slate-700">الأعمدة الظاهرة في الطباعة وملف PDF:</p>
          <div class="grid grid-cols-2 gap-2 sm:grid-cols-4">
            <label v-for="col in printColumnsCatalog" :key="col.key" class="flex items-center gap-1.5 font-bold text-slate-700 cursor-pointer">
              <input v-model="printConfig.columns" :value="col.key" type="checkbox" class="h-4 w-4 accent-[#10B981]" />
              <span>{{ col.label }}</span>
            </label>
          </div>
          <label class="mt-2 flex items-center gap-2 border-t border-gray-200 pt-2 font-bold text-slate-700 cursor-pointer">
            <input v-model="printConfig.showSummary" type="checkbox" class="h-4 w-4 accent-[#10B981]" />
            <span>إظهار ملخص الإحصائيات أعلى الكشف (الإجمالي، المؤكدة، قيد المراجعة، المكتملة)</span>
          </label>
        </div>

        <div class="flex flex-wrap items-center justify-end gap-2 pt-2 border-t border-gray-100">
          <button type="button" class="rounded-xl border border-gray-200 px-4 py-2 text-xs font-bold text-slate-600 hover:bg-slate-50" @click="printModalOpen = false">
            إلغاء
          </button>
          <button
            type="button"
            :disabled="printingNow || printPreviewCount === 0"
            class="inline-flex items-center gap-1.5 rounded-xl border border-rose-200 bg-rose-50 px-4 py-2 text-xs font-black text-rose-700 hover:bg-rose-100 disabled:opacity-50"
            @click="executePrintOrPdf('pdf')"
          >
            <FileDown class="h-4 w-4" />
            <span>{{ printingNow ? 'جاري التجهيز...' : 'تصدير PDF' }}</span>
          </button>
          <button
            type="button"
            :disabled="printingNow || printPreviewCount === 0"
            class="inline-flex items-center gap-1.5 rounded-xl bg-[#10B981] px-5 py-2 text-xs font-black text-white shadow-xs hover:bg-[#059669] disabled:opacity-50"
            @click="executePrintOrPdf('print')"
          >
            <Printer class="h-4 w-4" />
            <span>{{ printingNow ? 'جاري التجهيز...' : 'طباعة الكشف الآن' }}</span>
          </button>
        </div>
      </div>
    </UiModalDialog>

    <!-- Manual Booking / Edit Modal -->
    <div
      v-if="manualModalOpen"
      class="fixed inset-0 z-50 flex items-center justify-center bg-slate-950/50 p-4 backdrop-blur-xs"
      @click.self="manualModalOpen = false"
    >
      <div class="max-h-[90vh] w-full max-w-lg overflow-y-auto rounded-3xl bg-white p-6 shadow-xl">
        <div class="mb-4 flex items-start justify-between gap-3 border-b border-gray-100 pb-3">
          <div>
            <h3 class="text-base font-black text-[#181A1F]">
              {{ editingAppointmentId ? 'تعديل بيانات الموعد' : 'إضافة حجز يدوي جديد' }}
            </h3>
            <p class="mt-0.5 text-xs font-medium text-slate-500">
              يتم الحجز وفق إعدادات التسجيل وجدول الأطباء والفترات المتاحة.
            </p>
          </div>
          <button
            type="button"
            class="rounded-lg p-1 text-slate-400 hover:bg-slate-100 hover:text-slate-600"
            @click="manualModalOpen = false"
          >
            ✕
          </button>
        </div>
      <div v-if="manualLoading" class="py-10 text-center text-xs font-bold text-slate-500">
        جاري تحميل جدول المواعيد المتاحة...
      </div>
      <form v-else class="space-y-4" @submit.prevent="submitManualBooking">
        <div class="grid gap-3 sm:grid-cols-2">
          <div>
            <label class="mb-1 block text-xs font-extrabold text-slate-700">اسم المراجع *</label>
            <input
              v-model="manualForm.customer_name"
              type="text"
              required
              placeholder="مثال: أحمد محمد"
              class="w-full rounded-xl border border-gray-200 px-3.5 py-2 text-sm outline-none focus:border-emerald-500"
            />
          </div>
          <div>
            <label class="mb-1 block text-xs font-extrabold text-slate-700">رقم الهاتف / واتساب *</label>
            <input
              v-model="manualForm.customer_phone"
              type="tel"
              required
              dir="ltr"
              placeholder="770000000"
              class="w-full rounded-xl border border-gray-200 px-3.5 py-2 text-sm text-right outline-none focus:border-emerald-500"
            />
          </div>
        </div>

        <!-- Doctor Selection -->
        <div v-if="manualAvailability?.doctor_schedule_enabled && manualAvailability?.doctors?.length">
          <label class="mb-1.5 block text-xs font-extrabold text-slate-700">اختر الطبيب *</label>
          <select
            v-model="manualForm.doctor_name"
            required
            class="w-full rounded-xl border border-gray-200 bg-white px-3.5 py-2.5 text-sm font-bold text-[#181A1F] outline-none focus:border-emerald-500"
          >
            <option value="" disabled>اختر الطبيب...</option>
            <option v-for="doc in manualAvailability.doctors" :key="doc.name" :value="doc.name">
              {{ doc.name }}{{ doc.specialty ? ` (${doc.specialty})` : '' }}
            </option>
          </select>
        </div>

        <!-- Registration Window Closed Notice -->
        <div
          v-if="manualRegistrationClosedMessage"
          class="rounded-xl border border-amber-200 bg-amber-50 px-3.5 py-2.5 text-xs font-bold text-amber-800"
        >
          {{ manualRegistrationClosedMessage }}
        </div>

        <!-- Available Days -->
        <div>
          <label class="mb-1.5 block text-xs font-extrabold text-slate-700">
            {{ manualAvailableDates.length ? 'اختر اليوم المتاح *' : 'تاريخ الموعد *' }}
          </label>
          <div v-if="manualAvailableDates.length" class="flex flex-wrap gap-2">
            <button
              v-for="d in manualAvailableDates"
              :key="d.date"
              type="button"
              class="rounded-xl border px-3 py-2 text-right transition"
              :class="manualForm.appointment_date === d.date ? 'border-emerald-500 bg-emerald-50 text-emerald-800 shadow-xs' : 'border-gray-200 bg-white text-slate-700 hover:border-gray-300'"
              @click="manualForm.appointment_date = d.date"
            >
              <div class="text-xs font-black">{{ d.label }}</div>
            </button>
          </div>
          <div
            v-else-if="manualAvailability?.doctor_schedule_enabled"
            class="rounded-xl border border-amber-200 bg-amber-50 px-3.5 py-2.5 text-xs font-bold text-amber-800"
          >
            لا توجد أيام متاحة لهذا الطبيب ضمن نافذة الحجز الحالية.
          </div>
          <input
            v-else
            v-model="manualForm.appointment_date"
            type="date"
            required
            class="w-full rounded-xl border border-gray-200 px-3.5 py-2 text-sm outline-none focus:border-emerald-500"
          />
        </div>

        <!-- Available Shifts -->
        <div v-if="!manualAvailability?.doctor_schedule_enabled || manualAvailableShifts.length">
          <label class="mb-1.5 block text-xs font-extrabold text-slate-700">
            {{ manualAvailableShifts.length ? 'الفترات المتاحة في هذا اليوم *' : 'الوقت / الفترة (اختياري)' }}
          </label>
          <div v-if="manualAvailableShifts.length" class="grid gap-2 sm:grid-cols-2">
            <button
              v-for="s in manualAvailableShifts"
              :key="s.shift"
              type="button"
              class="rounded-xl border px-3.5 py-2.5 text-right transition"
              :class="manualForm.shift === s.shift ? 'border-emerald-500 bg-emerald-50 text-emerald-800 shadow-xs' : 'border-gray-200 bg-white text-slate-700 hover:border-gray-300'"
              @click="manualForm.shift = s.shift"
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
            v-model="manualForm.appointment_time"
            type="text"
            placeholder="مثال: 10:30 ص أو الفترة الصباحية"
            class="w-full rounded-xl border border-gray-200 px-3.5 py-2 text-sm outline-none focus:border-emerald-500"
          />
        </div>

        <!-- Reserved Queue Slots (Admin / Authorized Staff Only) -->
        <div
          v-if="!editingAppointmentId && manualAvailability?.can_book_reserved_slots && manualAvailability?.reserved_slots?.length"
          class="rounded-2xl border border-slate-200 bg-slate-50/70 p-3.5 space-y-2"
        >
          <div class="flex items-center justify-between text-xs">
            <span class="font-bold text-[#181A1F]">الأدوار المحجوزة الأولى (قبل الدور #{{ manualAvailability.effective_queue_start_from }})</span>
            <span class="text-[11px] text-slate-500">صلاحية الإدارة</span>
          </div>
          <div class="flex flex-wrap gap-2">
            <button
              type="button"
              class="rounded-xl border px-3 py-1.5 text-xs font-semibold transition-colors"
              :class="manualForm.requested_queue_number === null ? 'border-[#10B981] bg-[#10B981] text-white' : 'border-slate-200 bg-white text-slate-700 hover:bg-slate-50'"
              @click="manualForm.requested_queue_number = null"
            >
              تلقائي (من #{{ manualAvailability.effective_queue_start_from }})
            </button>
            <button
              v-for="rs in manualAvailability.reserved_slots"
              :key="rs.queue_number"
              type="button"
              :disabled="!rs.available"
              class="tabular-nums rounded-xl border px-3 py-1.5 text-xs font-bold transition-colors disabled:cursor-not-allowed disabled:opacity-45"
              :class="manualForm.requested_queue_number === rs.queue_number
                ? 'border-[#10B981] bg-[#10B981] text-white'
                : (rs.available ? 'border-slate-200 bg-white text-[#181A1F] hover:border-[#10B981]' : 'border-slate-200 bg-slate-100 text-slate-400')"
              @click="manualForm.requested_queue_number = rs.queue_number"
            >
              دور #{{ rs.queue_number }} {{ rs.available ? '' : '(محجوز)' }}
            </button>
          </div>
        </div>

        <!-- Custom Booking Fields -->
        <div v-if="manualCustomFields.length" class="grid gap-3 sm:grid-cols-2">
          <div v-for="field in manualCustomFields" :key="field.key">
            <label class="mb-1 block text-xs font-extrabold text-slate-700">
              {{ field.label }} <span v-if="field.required">*</span>
            </label>
            <select
              v-if="field.type === 'select' && field.options?.length"
              v-model="manualForm.form_data[field.key]"
              :required="!!field.required"
              class="w-full rounded-xl border border-gray-200 bg-white px-3 py-2 text-sm outline-none focus:border-emerald-500"
            >
              <option value="" disabled>اختر...</option>
              <option v-for="opt in field.options" :key="opt" :value="opt">{{ opt }}</option>
            </select>
            <input
              v-else
              v-model="manualForm.form_data[field.key]"
              :type="field.type === 'number' ? 'number' : 'text'"
              :required="!!field.required"
              class="w-full rounded-xl border border-gray-200 px-3 py-2 text-sm outline-none focus:border-emerald-500"
            />
          </div>
        </div>

        <p v-if="manualError" class="rounded-xl bg-red-50 px-3.5 py-2 text-xs font-bold text-red-600">
          {{ manualError }}
        </p>

        <div class="flex items-center justify-end gap-2 border-t border-gray-100 pt-3">
          <button
            type="button"
            class="rounded-xl border border-gray-200 px-4 py-2 text-xs font-bold text-slate-600 hover:bg-slate-50"
            @click="manualModalOpen = false"
          >
            إلغاء
          </button>
          <button
            type="submit"
            :disabled="manualSubmitting || !!manualRegistrationClosedMessage || (manualAvailability?.doctor_schedule_enabled && !manualAvailableDates.length)"
            class="rounded-xl bg-[#10B981] px-5 py-2 text-xs font-black text-white shadow-xs transition hover:bg-[#059669] disabled:opacity-50"
          >
            {{ manualSubmitting ? 'جاري الحفظ...' : (editingAppointmentId ? 'حفظ التعديلات' : 'تأكيد وإضافة الحجز') }}
          </button>
        </div>
      </form>
      </div>
    </div>
  </div>
</template>

<script setup lang="ts">
import {
  ArrowDown,
  ArrowUp,
  CalendarCheck,
  CalendarX2,
  CheckCircle2,
  Clock,
  Download,
  ExternalLink,
  Eye,
  FileDown,
  FileImage,
  FileSpreadsheet,
  Plus,
  Printer,
  RefreshCw,
  Save,
  Search,
  Settings2,
  Sparkles,
  Stethoscope,
  Trash2,
  Wallet,
  XCircle,
} from 'lucide-vue-next'

definePageMeta({
  layout: 'company',
  middleware: 'auth',
})

const route = useRoute()
const { request, extractErrorMessage } = useApi()
const { hasModule, activeCompany, user } = useAuth()
const toast = useToast()
const pendingBadge = useState<number>('pending_appointments_badge', () => 0)

const activeView = ref<'appointments' | 'absences' | 'settings'>('appointments')

// ==================== DOCTOR ABSENCES ADMIN STATE ====================
const loadingAbsences = ref(false)
const actingAbsenceId = ref<number | null>(null)
const doctorAbsences = ref<any[]>([])
const absenceCounts = ref<any>({ all: 0, active: 0, acknowledged: 0, cancelled: 0, today_active: 0 })
const absenceFilterStatus = ref<'all' | 'active' | 'acknowledged' | 'cancelled'>('all')
const absenceFilterDate = ref('')
const expandedAbsenceIds = ref<number[]>([])

const toggleExpandedAbsence = (id: number) => {
  const idx = expandedAbsenceIds.value.indexOf(id)
  if (idx >= 0) expandedAbsenceIds.value.splice(idx, 1)
  else expandedAbsenceIds.value.push(id)
}

const loadDoctorAbsences = async () => {
  loadingAbsences.value = true
  try {
    const params = new URLSearchParams()
    if (absenceFilterStatus.value !== 'all') params.set('status', absenceFilterStatus.value)
    if (absenceFilterDate.value) params.set('date', absenceFilterDate.value)
    const res = await request<any>(`/company/doctor-absences?${params.toString()}`)
    doctorAbsences.value = res.absences || []
    absenceCounts.value = res.counts || {}
  } catch (err: any) {
    toast.error('تعذر تحميل اعتذارات الأطباء', extractErrorMessage(err))
  } finally {
    loadingAbsences.value = false
  }
}

const acknowledgeDoctorAbsence = async (ab: any) => {
  actingAbsenceId.value = ab.id
  try {
    const res = await request<any>(`/company/doctor-absences/${ab.id}/acknowledge`, { method: 'POST' })
    toast.success(res.message || 'تم تأكيد الاطلاع')
    await loadDoctorAbsences()
  } catch (err: any) {
    toast.error('تعذر تحديث الحالة', extractErrorMessage(err))
  } finally {
    actingAbsenceId.value = null
  }
}

const cancelDoctorAbsence = async (ab: any) => {
  if (!confirm(`هل تريد إلغاء اعتذار د. ${ab.doctor_name} (${ab.absence_date} — ${ab.shift_label}) وإعادة فتح الحجوزات لهذه الفترة؟`)) return
  actingAbsenceId.value = ab.id
  try {
    const res = await request<any>(`/company/doctor-absences/${ab.id}/cancel`, { method: 'POST' })
    toast.success(res.message || 'تم إلغاء الاعتذار بنجاح')
    await loadDoctorAbsences()
  } catch (err: any) {
    toast.error('تعذر إلغاء الاعتذار', extractErrorMessage(err))
  } finally {
    actingAbsenceId.value = null
  }
}

// ==================== APPOINTMENTS LIST STATE ====================
const loading = ref(true)
const exportingCsv = ref(false)
const syncing = ref(false)
const deciding = ref(false)
const appointments = ref<any[]>([])
const doctorsList = ref<string[]>([])
const counts = ref<any>({ all: 0, pending: 0, approved: 0, completed: 0, rejected: 0, cancelled: 0, with_deposit: 0, awaiting_receipt: 0 })

const workingDaysList = ref<string[]>(['sat', 'sun', 'mon', 'tue', 'wed', 'thu'])

const filters = ref({
  status: 'all',
  doctor: 'all',
  shift: 'all',
  channel: 'all',
  deposit_status: 'all',
  date_from: '',
  date_to: '',
  weekdays: [] as string[],
  search: '',
})

const displayWeekDays = computed(() => {
  const working = weekDays.filter((d) => workingDaysList.value.includes(d.key))
  const rest = weekDays.filter((d) => !workingDaysList.value.includes(d.key))
  return [...working, ...rest]
})

const toggleWeekdayFilter = (dayKey: string) => {
  const idx = filters.value.weekdays.indexOf(dayKey)
  if (idx >= 0) {
    filters.value.weekdays.splice(idx, 1)
  } else {
    filters.value.weekdays.push(dayKey)
  }
  loadAppointments()
}

const statusTabs = [
  { key: 'all', label: 'الكل' },
  { key: 'pending', label: 'قيد المراجعة' },
  { key: 'approved', label: 'مؤكد' },
  { key: 'completed', label: 'مكتمل' },
  { key: 'rejected', label: 'مرفوض' },
  { key: 'cancelled', label: 'ملغي' },
]

const hasActiveFilters = computed(() =>
  filters.value.doctor !== 'all' ||
  filters.value.shift !== 'all' ||
  filters.value.channel !== 'all' ||
  filters.value.deposit_status !== 'all' ||
  filters.value.date_from !== '' ||
  filters.value.date_to !== '' ||
  filters.value.weekdays.length > 0 ||
  filters.value.search.trim() !== ''
)

const detailOpen = ref(false)
const selectedAppt = ref<any>(null)
const inlineRejectOpen = ref(false)
const rejectReason = ref('')
const quickRejectReasons = [
  'صورة الإيصال غير واضحة، يرجى إعادة إرسالها',
  'لم يصل مبلغ العربون إلى الحساب البنكي بعد',
  'مبلغ العربون المحوّل غير مطابق للقيمة المطلوبة',
  'الموعد المطلوب غير متاح حالياً',
]

let searchTimer: any = null
const debouncedSearch = () => {
  clearTimeout(searchTimer)
  searchTimer = setTimeout(loadAppointments, 350)
}

const displayFormFields = (a: any) => {
  const raw = a.form_data
  if (!raw || typeof raw !== 'object') return []
  return Object.entries(raw)
    .filter(([, val]) => String(val ?? '').trim() !== '')
    .map(([label, val]) => ({ label, value: String(val) }))
}

const buildFilterParams = () => {
  const params = new URLSearchParams()
  if (filters.value.status) params.set('status', filters.value.status)
  if (filters.value.doctor && filters.value.doctor !== 'all') params.set('doctor', filters.value.doctor)
  if (filters.value.shift && filters.value.shift !== 'all') params.set('shift', filters.value.shift)
  if (filters.value.channel) params.set('channel', filters.value.channel)
  if (filters.value.deposit_status) params.set('deposit_status', filters.value.deposit_status)
  if (filters.value.date_from) params.set('date_from', filters.value.date_from)
  if (filters.value.date_to) params.set('date_to', filters.value.date_to)
  if (filters.value.weekdays.length) params.set('weekdays', filters.value.weekdays.join(','))
  if (filters.value.search.trim()) params.set('search', filters.value.search.trim())
  return params
}

const loadAppointments = async () => {
  loading.value = true
  try {
    const params = buildFilterParams()
    const res = await request<any>(`/company/appointments?${params.toString()}`)
    appointments.value = res.appointments || []
    counts.value = res.counts || {}
    doctorsList.value = Array.isArray(res.doctors_list) ? res.doctors_list : []
    if (Array.isArray(res.booking_working_days)) {
      workingDaysList.value = res.booking_working_days
    }
    pendingBadge.value = res.counts?.pending ?? 0
  } catch (err: any) {
    toast.error('تعذر تحميل الحجوزات', extractErrorMessage(err))
  } finally {
    loading.value = false
  }
}

const exportCsv = async () => {
  exportingCsv.value = true
  try {
    const token = useState<string | null>('auth_token', () => null).value || (process.client ? localStorage.getItem('auth_token') : null)
    const apiBase = String(useRuntimeConfig().public.apiBase || 'http://127.0.0.1:8088/api').replace(/\/+$/, '')
    const params = buildFilterParams()
    const res = await fetch(`${apiBase}/company/appointments/export-csv?${params.toString()}`, {
      headers: token ? { Authorization: `Bearer ${token}` } : {},
    })
    if (!res.ok) throw new Error('تعذر تصدير الكشف')
    const blob = await res.blob()
    const url = URL.createObjectURL(blob)
    const link = document.createElement('a')
    link.href = url
    link.download = `appointments-${new Date().toISOString().slice(0, 10)}.csv`
    document.body.appendChild(link)
    link.click()
    link.remove()
    URL.revokeObjectURL(url)
    toast.success('تم تنزيل ملف الكشف بنجاح')
  } catch (err: any) {
    toast.error('تعذر تصدير الكشف', extractErrorMessage(err))
  } finally {
    exportingCsv.value = false
  }
}

const printModalOpen = ref(false)
const printLoading = ref(false)
const printingNow = ref(false)
const printPreviewRows = ref<any[]>([])
const printPreviewCount = computed(() => printPreviewRows.value.length)

const printColumnsCatalog = [
  { key: 'booking_code', label: 'رقم الحجز' },
  { key: 'queue_number', label: 'رقم الدور' },
  { key: 'customer_name', label: 'اسم المراجع' },
  { key: 'customer_phone', label: 'رقم الجوال' },
  { key: 'datetime', label: 'التاريخ والوقت' },
  { key: 'doctor', label: 'الطبيب والفترة' },
  { key: 'status', label: 'الحالة' },
  { key: 'deposit', label: 'العربون' },
  { key: 'form_data', label: 'البيانات الإضافية' },
  { key: 'signature', label: 'توقيع الحضور' },
]

const printConfig = ref<{
  doctor: string
  shift: string
  status: string
  date_from: string
  date_to: string
  orientation: 'landscape' | 'portrait'
  title: string
  showSummary: boolean
  columns: string[]
}>({
  doctor: 'all',
  shift: 'all',
  status: 'all',
  date_from: '',
  date_to: '',
  orientation: 'landscape',
  title: 'كشف المواعيد والحجوزات',
  showSummary: true,
  columns: ['booking_code', 'queue_number', 'customer_name', 'customer_phone', 'datetime', 'doctor', 'status', 'deposit', 'form_data'],
})

const buildPrintParams = () => {
  const params = new URLSearchParams()
  if (printConfig.value.status) params.set('status', printConfig.value.status)
  if (printConfig.value.doctor && printConfig.value.doctor !== 'all') params.set('doctor', printConfig.value.doctor)
  if (printConfig.value.shift && printConfig.value.shift !== 'all') params.set('shift', printConfig.value.shift)
  if (printConfig.value.date_from) params.set('date_from', printConfig.value.date_from)
  if (printConfig.value.date_to) params.set('date_to', printConfig.value.date_to)
  if (filters.value.weekdays.length) params.set('weekdays', filters.value.weekdays.join(','))
  if (filters.value.search.trim()) params.set('search', filters.value.search.trim())
  return params
}

const refreshPrintPreviewCount = async () => {
  if (printConfig.value.doctor !== 'all' && (printConfig.value.title === 'كشف المواعيد والحجوزات' || printConfig.value.title.startsWith('كشف مواعيد: '))) {
    printConfig.value.title = `كشف مواعيد: ${printConfig.value.doctor}`
  } else if (printConfig.value.doctor === 'all' && printConfig.value.title.startsWith('كشف مواعيد: ')) {
    printConfig.value.title = 'كشف المواعيد والحجوزات'
  }
  printLoading.value = true
  try {
    const res = await request<any>(`/company/appointments?${buildPrintParams().toString()}`)
    printPreviewRows.value = res.appointments || []
  } catch {
    printPreviewRows.value = []
  } finally {
    printLoading.value = false
  }
}

const openPrintModal = async (_mode: 'print' | 'pdf') => {
  printConfig.value.doctor = filters.value.doctor || 'all'
  printConfig.value.shift = filters.value.shift || 'all'
  printConfig.value.status = filters.value.status || 'all'
  printConfig.value.date_from = filters.value.date_from || ''
  printConfig.value.date_to = filters.value.date_to || ''
  printConfig.value.title = printConfig.value.doctor !== 'all'
    ? `كشف مواعيد: ${printConfig.value.doctor}`
    : 'كشف المواعيد والحجوزات'
  printModalOpen.value = true
  await refreshPrintPreviewCount()
}

const escapeHtml = (val: any) => String(val ?? '')
  .replace(/&/g, '&amp;')
  .replace(/</g, '&lt;')
  .replace(/>/g, '&gt;')
  .replace(/"/g, '&quot;')

const executePrintOrPdf = async (mode: 'print' | 'pdf') => {
  if (!process.client) return
  if (!printConfig.value.columns.length) {
    toast.warning('تنبيه', 'يرجى تحديد عمود واحد على الأقل للطباعة')
    return
  }
  printingNow.value = true
  try {
    const rows = printPreviewRows.value
    if (!rows.length) {
      toast.warning('تنبيه', 'لا توجد مواعيد مطابقة للتصفية المختارة')
      return
    }

    const cols = printColumnsCatalog.filter(c => printConfig.value.columns.includes(c.key))
    const companyName = activeCompany.value?.name || user.value?.company_name || 'SmartOra'
    const nowStr = new Date().toLocaleString('ar-SA')

    const filterBadges = [
      printConfig.value.doctor !== 'all' ? `الطبيب: ${printConfig.value.doctor}` : 'الطبيب: الكل',
      printConfig.value.shift !== 'all' ? `الفترة: ${printConfig.value.shift === 'morning' ? 'صباحية' : 'مسائية'}` : '',
      printConfig.value.status !== 'all' ? `الحالة: ${statusTabs.find(t => t.key === printConfig.value.status)?.label || printConfig.value.status}` : '',
      printConfig.value.date_from ? `من: ${printConfig.value.date_from}` : '',
      printConfig.value.date_to ? `إلى: ${printConfig.value.date_to}` : '',
    ].filter(Boolean)

    const summaryHtml = printConfig.value.showSummary ? `
      <div class="summary">
        <div class="stat"><span>إجمالي المواعيد</span><strong>${rows.length}</strong></div>
        <div class="stat"><span>مؤكد</span><strong>${rows.filter(r => r.status === 'approved').length}</strong></div>
        <div class="stat"><span>قيد المراجعة</span><strong>${rows.filter(r => r.status === 'pending').length}</strong></div>
        <div class="stat"><span>مكتمل</span><strong>${rows.filter(r => r.status === 'completed').length}</strong></div>
      </div>
    ` : ''

    const thHtml = cols.map(c => `<th>${escapeHtml(c.label)}</th>`).join('')
    const trHtml = rows.map((a, idx) => {
      const cells = cols.map(c => {
        switch (c.key) {
          case 'booking_code':
            return `<td><span class="mono">${escapeHtml(a.booking_code || '—')}</span></td>`
          case 'queue_number':
            return `<td>${a.queue_number ? `<strong>#${escapeHtml(a.queue_number)}</strong>` : '—'}</td>`
          case 'customer_name':
            return `<td><strong>${escapeHtml(a.customer_name || 'مراجع')}</strong></td>`
          case 'customer_phone':
            return `<td><span class="mono" dir="ltr">${escapeHtml(a.customer_phone || '—')}</span></td>`
          case 'datetime':
            return `<td><strong>${escapeHtml(a.appointment_date || '—')}</strong>${a.appointment_time ? `<div class="sub">${escapeHtml(a.appointment_time)}</div>` : ''}</td>`
          case 'doctor':
            return `<td>${a.doctor_name ? `<strong>${escapeHtml(a.doctor_name)}</strong>${a.doctor_specialty ? `<div class="sub">${escapeHtml(a.doctor_specialty)}</div>` : ''}` : '—'}${a.shift_label ? `<div class="sub">${escapeHtml(a.shift_label)}</div>` : ''}</td>`
          case 'status':
            return `<td><span class="badge badge-${escapeHtml(a.status)}">${escapeHtml(a.status_label || a.status)}</span></td>`
          case 'deposit':
            return `<td>${a.deposit_amount ? `<strong>${escapeHtml(a.deposit_amount)}</strong> ` : ''}<span class="sub">${escapeHtml(a.deposit_status_label || 'بدون عربون')}</span></td>`
          case 'form_data': {
            const fields = displayFormFields(a).map(f => `${escapeHtml(f.label)}: ${escapeHtml(f.value)}`).join('<br>')
            return `<td class="small">${fields || escapeHtml(a.notes || '—')}</td>`
          }
          case 'signature':
            return `<td style="min-width:90px"></td>`
          default:
            return `<td></td>`
        }
      }).join('')
      return `<tr><td>${idx + 1}</td>${cells}</tr>`
    }).join('')

    const html = `<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
  <meta charset="utf-8" />
  <title>${escapeHtml(printConfig.value.title || 'كشف المواعيد')}</title>
  <style>
    @page { size: A4 ${printConfig.value.orientation}; margin: 12mm; }
    * { box-sizing: border-box; font-family: 'Segoe UI', Tahoma, Arial, sans-serif; }
    body { margin: 0; color: #181A1F; font-size: 12px; background: #fff; }
    .header { display: flex; justify-content: space-between; align-items: flex-start; border-bottom: 2px solid #10B981; padding-bottom: 10px; margin-bottom: 12px; }
    .header h1 { margin: 0; font-size: 18px; color: #181A1F; }
    .header .org { font-size: 13px; font-weight: 700; color: #059669; margin-bottom: 4px; }
    .meta { text-align: left; font-size: 11px; color: #64748b; }
    .filters { display: flex; flex-wrap: wrap; gap: 6px; margin-bottom: 12px; }
    .filters span { background: #f1f5f9; border: 1px solid #e2e8f0; border-radius: 6px; padding: 3px 8px; font-size: 11px; font-weight: 700; color: #334155; }
    .summary { display: grid; grid-template-columns: repeat(4, 1fr); gap: 8px; margin-bottom: 12px; }
    .stat { border: 1px solid #e2e8f0; border-radius: 8px; padding: 8px 10px; background: #f8fafc; }
    .stat span { display: block; font-size: 10px; color: #64748b; font-weight: 700; }
    .stat strong { font-size: 16px; color: #181A1F; }
    table { width: 100%; border-collapse: collapse; }
    th, td { border: 1px solid #cbd5e1; padding: 7px 8px; text-align: right; vertical-align: top; }
    th { background: #f1f5f9; font-weight: 800; font-size: 11px; color: #334155; }
    tr:nth-child(even) td { background: #fafafa; }
    .mono { font-family: Consolas, monospace; font-size: 11px; font-weight: 700; }
    .sub { font-size: 10px; color: #64748b; margin-top: 2px; }
    .small { font-size: 10px; line-height: 1.5; }
    .badge { display: inline-block; padding: 2px 7px; border-radius: 999px; font-size: 10px; font-weight: 800; }
    .badge-approved { background: #dcfce7; color: #166534; }
    .badge-pending { background: #fef3c7; color: #92400e; }
    .badge-completed { background: #e0f2fe; color: #075985; }
    .badge-rejected, .badge-cancelled { background: #fee2e2; color: #991b1b; }
    .footer { margin-top: 12px; font-size: 10px; color: #94a3b8; text-align: center; }
  </style>
</head>
<body>
  <div class="header">
    <div>
      <div class="org">${escapeHtml(companyName)}</div>
      <h1>${escapeHtml(printConfig.value.title || 'كشف المواعيد والحجوزات')}</h1>
    </div>
    <div class="meta">
      <div>تاريخ الإصدار: ${escapeHtml(nowStr)}</div>
      <div>عدد السجلات: ${rows.length}</div>
    </div>
  </div>
  <div class="filters">${filterBadges.map(b => `<span>${escapeHtml(b)}</span>`).join('')}</div>
  ${summaryHtml}
  <table>
    <thead><tr><th>#</th>${thHtml}</tr></thead>
    <tbody>${trHtml}</tbody>
  </table>
  <div class="footer">تم إنشاء هذا الكشف عبر نظام SmartOra AI${mode === 'pdf' ? ' — اختر "حفظ كـ PDF / Save as PDF" من نافذة الطباعة' : ''}</div>
  <script>window.onload = function () { setTimeout(function () { window.focus(); window.print(); }, 250); };<\/script>
</body>
</html>`

    const win = window.open('', '_blank', 'width=1050,height=780')
    if (!win) {
      toast.error('تعذر فتح نافذة الطباعة', 'يرجى السماح بالنوافذ المنبثقة (Pop-ups) لهذا الموقع ثم المحاولة مجدداً.')
      return
    }
    win.document.open()
    win.document.write(html)
    win.document.close()
    if (mode === 'pdf') {
      toast.info('جاهز للحفظ كـ PDF', 'اختر "حفظ كـ PDF / Save as PDF" من نافذة الطباعة التي فُتحت الآن.')
    }
  } finally {
    printingNow.value = false
  }
}

const resetFilters = () => {
  filters.value = { status: 'all', doctor: 'all', shift: 'all', channel: 'all', deposit_status: 'all', date_from: '', date_to: '', weekdays: [], search: '' }
  loadAppointments()
}

const openDetailModal = (appt: any) => {
  selectedAppt.value = appt
  inlineRejectOpen.value = false
  rejectReason.value = ''
  detailOpen.value = true
}

const approveFromModal = async () => {
  if (!selectedAppt.value) return
  deciding.value = true
  try {
    const res = await request<any>(`/company/appointments/${selectedAppt.value.id}/approve`, { method: 'POST' })
    toast.success(res.message)
    detailOpen.value = false
    await loadAppointments()
  } catch (err: any) {
    toast.error('فشل قبول الحجز', extractErrorMessage(err))
  } finally {
    deciding.value = false
  }
}

const confirmReject = async () => {
  if (!selectedAppt.value) return
  deciding.value = true
  try {
    const res = await request<any>(`/company/appointments/${selectedAppt.value.id}/reject`, {
      method: 'POST',
      body: { reason: rejectReason.value },
    })
    toast.warning(res.message)
    detailOpen.value = false
    await loadAppointments()
  } catch (err: any) {
    toast.error('فشل رفض الحجز', extractErrorMessage(err))
  } finally {
    deciding.value = false
  }
}

const cancel = async (appt: any) => {
  if (!confirm(`هل أنت متأكد من إلغاء الحجز ${appt.booking_code}؟`)) return
  try {
    const res = await request<any>(`/company/appointments/${appt.id}/cancel`, { method: 'POST' })
    toast.success(res.message)
    await loadAppointments()
  } catch (err: any) {
    toast.error('تعذر إلغاء الحجز', extractErrorMessage(err))
  }
}

const completeAppt = async (appt: any) => {
  try {
    const res = await request<any>(`/company/appointments/${appt.id}/complete`, { method: 'POST' })
    toast.success(res.message)
    await loadAppointments()
  } catch (err: any) {
    toast.error('تعذر إكمال الموعد', extractErrorMessage(err))
  }
}

const syncFromSheet = async () => {
  syncing.value = true
  try {
    const res = await request<any>('/company/appointments/sync-sheets', { method: 'POST' })
    toast.success('تمت المزامنة مع Google Sheet', res.message)
    await loadAppointments()
  } catch (err: any) {
    toast.error('تعذر المزامنة', extractErrorMessage(err))
  } finally {
    syncing.value = false
  }
}

// ==================== SETTINGS & DEPOSIT STATE ====================
const settingsLoading = ref(true)
const savingSettings = ref(false)
const presets = ref<any[]>([])
const depositTypes = ref<any[]>([])
const serviceAccountEmail = ref('')
const serviceAccountConfigured = ref(false)
const sheetHeaders = ref<string[]>([])
const overridesList = ref<Array<{ date: string; limit: number }>>([])
const registrationWindowOpen = ref(true)
const heartCenterTemplate = ref<any>(null)

const weekDays = [
  { key: 'sat', label: 'السبت' },
  { key: 'sun', label: 'الأحد' },
  { key: 'mon', label: 'الإثنين' },
  { key: 'tue', label: 'الثلاثاء' },
  { key: 'wed', label: 'الأربعاء' },
  { key: 'thu', label: 'الخميس' },
  { key: 'fri', label: 'الجمعة' },
]

const scheduleDays = weekDays.slice(0, 6)

const horizonModes = [
  { key: 'current_week_sat_thu', label: 'الأسبوع الحالي فقط', desc: 'السبت إلى الخميس لنفس أسبوع التسجيل' },
  { key: 'rolling_days', label: 'أيام محددة للأمام', desc: 'يسمح بالحجز لعدد أيام محدد فقط' },
  { key: 'unlimited', label: 'مفتوح بدون تقييد', desc: 'يخضع لإعداد السماح بالأسبوع القادم' },
]

const overrideModes = [
  { key: 'auto', label: 'تلقائي حسب الجدول' },
  { key: 'force_open', label: 'فتح التسجيل الآن يدوياً' },
  { key: 'force_closed', label: 'إغلاق التسجيل الآن يدوياً' },
]

const doctorWindowModes = [
  { key: 'inherit', label: 'يتبع العيادة العامة' },
  { key: 'always_open', label: 'مفتوح دائماً للطبيب' },
  { key: 'custom', label: 'تخصيص أوقات مرنة' },
]

const settingsForm = ref({
  booking_enabled: false,
  booking_approval_mode: 'reception_approval',
  booking_notify_reception_whatsapp: false,
  booking_daily_limit: 10,
  booking_working_days: ['sat', 'sun', 'mon', 'tue', 'wed', 'thu'] as string[],
  booking_allow_next_week: true,
  booking_allow_same_day: true,
  booking_sheet_url: '',
  booking_sheet_tab: '',
  fields: [] as Array<{ key: string; label: string; type: string; required: boolean; prompt: string }>,
  collection_mode: 'all_at_once' as 'all_at_once' | 'step_by_step',
  welcome_message: '',
  deposit: {
    enabled: false,
    type: 'receipt_image',
    amount: null as number | null,
    currency: 'ر.س',
    instructions: '',
    prompt: '',
  },
  horizon: {
    mode: 'unlimited' as 'unlimited' | 'current_week_sat_thu' | 'rolling_days',
    max_days: 7,
  },
  registration_window: {
    enabled: false,
    days: ['sat'] as string[],
    start_time: '09:00',
    end_time: '12:00',
    timezone: 'Asia/Aden',
    manual_override: 'auto' as 'auto' | 'force_open' | 'force_closed',
    closed_message: '',
  },
  schedule: {
    enabled: false,
    default_slot_capacity: 15,
    absence_cutoff_hours: 3,
    shifts: {
      morning: { label: 'الفترة الصباحية', default_time: '08:00', end_time: '12:00' },
      evening: { label: 'الفترة المسائية', default_time: '16:00', end_time: '20:00' },
    },
    doctors: [] as Array<{
      id: string
      name: string
      specialty: string
      active: boolean
      has_account?: boolean
      account_email?: string
      account_password?: string
      absence_cutoff_hours?: number | null
      registration_window: {
        mode: 'inherit' | 'always_open' | 'custom'
        days: string[]
        start_time: string
        end_time: string
        timezone: string
        manual_override: 'auto' | 'force_open' | 'force_closed'
        closed_message: string
      }
      slots: Record<string, Record<string, { enabled: boolean; capacity: number | null; start_time?: string | null; end_time?: string | null }>>
    }>,
  },
})

const loadBookingSettings = async () => {
  settingsLoading.value = true
  try {
    const res = await request<any>('/company/booking-settings')
    settingsForm.value.booking_enabled = Boolean(res.booking_enabled)
    settingsForm.value.booking_approval_mode = res.booking_approval_mode || 'reception_approval'
    settingsForm.value.booking_notify_reception_whatsapp = Boolean(res.booking_notify_reception_whatsapp)
    settingsForm.value.booking_daily_limit = Number(res.booking_daily_limit || 10)
    settingsForm.value.booking_working_days = Array.isArray(res.booking_working_days) ? res.booking_working_days : ['sat', 'sun', 'mon', 'tue', 'wed', 'thu']
    settingsForm.value.booking_allow_next_week = res.booking_allow_next_week !== undefined ? Boolean(res.booking_allow_next_week) : true
    settingsForm.value.booking_allow_same_day = res.booking_allow_same_day !== undefined ? Boolean(res.booking_allow_same_day) : true
    settingsForm.value.booking_sheet_url = res.booking_sheet_url || ''
    settingsForm.value.booking_sheet_tab = res.booking_sheet_tab || ''
    settingsForm.value.fields = Array.isArray(res.fields) && res.fields.length
      ? res.fields.map((f: any) => ({ ...f }))
      : [
          { key: 'customer_name', label: 'الاسم', type: 'name', required: true, prompt: '' },
          { key: 'appointment_date', label: 'التاريخ', type: 'date', required: true, prompt: 'مثال: غداً' },
          { key: 'appointment_time', label: 'الوقت', type: 'time', required: true, prompt: 'مثال: 5 مساءً' },
        ]
    settingsForm.value.collection_mode = res.collection_mode || 'all_at_once'
    settingsForm.value.welcome_message = res.welcome_message || ''
    settingsForm.value.deposit = {
      enabled: Boolean(res.deposit?.enabled),
      type: res.deposit?.type || 'receipt_image',
      amount: res.deposit?.amount ?? null,
      currency: res.deposit?.currency || 'ر.س',
      instructions: res.deposit?.instructions || '',
      prompt: res.deposit?.prompt || '',
    }

    settingsForm.value.horizon = {
      mode: res.horizon?.mode || 'unlimited',
      max_days: Number(res.horizon?.max_days || 7),
    }

    settingsForm.value.registration_window = {
      enabled: Boolean(res.registration_window?.enabled),
      days: Array.isArray(res.registration_window?.days) ? [...res.registration_window.days] : ['sat'],
      start_time: res.registration_window?.start_time || '09:00',
      end_time: res.registration_window?.end_time || '12:00',
      timezone: res.registration_window?.timezone || 'Asia/Aden',
      manual_override: res.registration_window?.manual_override || 'auto',
      closed_message: res.registration_window?.closed_message || '',
    }

    settingsForm.value.schedule = {
      enabled: Boolean(res.schedule?.enabled),
      default_slot_capacity: Number(res.schedule?.default_slot_capacity || 15),
      absence_cutoff_hours: Number(res.schedule?.absence_cutoff_hours || 3),
      shifts: {
        morning: {
          label: res.schedule?.shifts?.morning?.label || 'الفترة الصباحية',
          default_time: res.schedule?.shifts?.morning?.default_time || '08:00',
          end_time: res.schedule?.shifts?.morning?.end_time || '12:00',
        },
        evening: {
          label: res.schedule?.shifts?.evening?.label || 'الفترة المسائية',
          default_time: res.schedule?.shifts?.evening?.default_time || '16:00',
          end_time: res.schedule?.shifts?.evening?.end_time || '20:00',
        },
      },
      doctors: Array.isArray(res.schedule?.doctors)
        ? JSON.parse(JSON.stringify(res.schedule.doctors)).map((d: any) => ({
            ...d,
            account_email: d.account_email || '',
            account_password: '',
            has_account: Boolean(d.has_account),
            absence_cutoff_hours: d.absence_cutoff_hours ?? null,
            registration_window: d.registration_window || {
              mode: 'inherit',
              days: ['sat'],
              start_time: '09:00',
              end_time: '12:00',
              timezone: settingsForm.value.registration_window.timezone || 'Asia/Aden',
              manual_override: 'auto',
              closed_message: '',
            },
          }))
        : [],
    }

    registrationWindowOpen.value = res.registration_window_status?.open !== false
    heartCenterTemplate.value = res.heart_center_template || null

    presets.value = res.presets || []
    depositTypes.value = res.deposit_types || []
    serviceAccountEmail.value = res.service_account_email || ''
    serviceAccountConfigured.value = Boolean(res.service_account_configured)
    sheetHeaders.value = Array.isArray(res.booking_sheet_headers) ? res.booking_sheet_headers : []

    const ov = res.booking_date_overrides || {}
    overridesList.value = Object.entries(ov).map(([date, limit]) => ({ date, limit: Number(limit) }))
  } catch (err: any) {
    toast.error('تعذر تحميل إعدادات الحجز', extractErrorMessage(err))
  } finally {
    settingsLoading.value = false
  }
}

const hasFieldKey = (key: string) => settingsForm.value.fields.some(f => f.key === key)

const addEmptyField = () => {
  if (settingsForm.value.fields.length >= 12) return
  settingsForm.value.fields.push({
    key: `field_${Date.now()}`,
    label: '',
    type: 'text',
    required: true,
    prompt: '',
  })
}

const addPresetField = (preset: any) => {
  if (hasFieldKey(preset.key) || settingsForm.value.fields.length >= 12) return
  settingsForm.value.fields.push({
    key: preset.key,
    label: preset.label,
    type: preset.type || 'text',
    required: Boolean(preset.required),
    prompt: preset.prompt || '',
  })
}

const removeField = (idx: number) => {
  if (settingsForm.value.fields.length <= 1) return
  settingsForm.value.fields.splice(idx, 1)
}

const moveField = (idx: number, dir: -1 | 1) => {
  const next = idx + dir
  if (next < 0 || next >= settingsForm.value.fields.length) return
  const arr = [...settingsForm.value.fields]
  const temp = arr[idx]!
  arr[idx] = arr[next]!
  arr[next] = temp
  settingsForm.value.fields = arr
}

const addOverride = () => {
  overridesList.value.push({ date: '', limit: 0 })
}

const saveBookingSettings = async () => {
  const cleanFields = settingsForm.value.fields.filter(f => f.label.trim() !== '')
  if (!cleanFields.length) {
    toast.warning('تنبيه', 'يرجى إضافة حقل واحد على الأقل')
    return
  }

  savingSettings.value = true
  try {
    const overridesObj: Record<string, number> = {}
    for (const item of overridesList.value) {
      if (item.date) overridesObj[item.date] = Math.max(0, Number(item.limit || 0))
    }

    const res = await request<any>('/company/booking-settings', {
      method: 'PUT',
      body: {
        booking_enabled: settingsForm.value.booking_enabled,
        booking_approval_mode: settingsForm.value.deposit.enabled ? 'reception_approval' : settingsForm.value.booking_approval_mode,
        booking_notify_reception_whatsapp: settingsForm.value.booking_notify_reception_whatsapp,
        booking_daily_limit: settingsForm.value.booking_daily_limit,
        booking_working_days: settingsForm.value.booking_working_days,
        booking_allow_next_week: settingsForm.value.booking_allow_next_week,
        booking_allow_same_day: settingsForm.value.booking_allow_same_day,
        booking_date_overrides: overridesObj,
        booking_sheet_url: settingsForm.value.booking_sheet_url,
        booking_sheet_tab: settingsForm.value.booking_sheet_tab,
        fields: cleanFields,
        collection_mode: settingsForm.value.collection_mode,
        welcome_message: settingsForm.value.welcome_message,
        deposit: settingsForm.value.deposit,
        horizon: settingsForm.value.horizon,
        registration_window: settingsForm.value.registration_window,
        schedule: settingsForm.value.schedule,
      },
    })
    if (res.registration_window_status) {
      registrationWindowOpen.value = res.registration_window_status.open !== false
    }
    toast.success(res.message)
    await loadBookingSettings()
    await loadAppointments()
  } catch (err: any) {
    toast.error('تعذر حفظ الإعدادات', extractErrorMessage(err))
  } finally {
    savingSettings.value = false
  }
}

const syncHeaders = async () => {
  syncing.value = true
  try {
    const res = await request<any>('/company/booking-settings/sync-headers', {
      method: 'POST',
      body: {
        booking_sheet_url: settingsForm.value.booking_sheet_url,
        booking_sheet_tab: settingsForm.value.booking_sheet_tab,
      },
    })
    sheetHeaders.value = res.headers || []
    toast.success('تمت المزامنة بنجاح', res.message)
  } catch (err: any) {
    toast.error('تعذر مزامنة Google Sheet', extractErrorMessage(err))
  } finally {
    syncing.value = false
  }
}

const copyEmail = async () => {
  try {
    await navigator.clipboard.writeText(serviceAccountEmail.value)
    toast.success('تم نسخ البريد')
  } catch {
    toast.info('انسخ البريد يدوياً من الحقل')
  }
}

const toggleWindowDay = (dayKey: string) => {
  const days = settingsForm.value.registration_window.days
  const idx = days.indexOf(dayKey)
  if (idx >= 0) {
    if (days.length > 1) days.splice(idx, 1)
  } else {
    days.push(dayKey)
  }
}

const applyHeartCenterTemplate = () => {
  if (!heartCenterTemplate.value) return
  const tpl = JSON.parse(JSON.stringify(heartCenterTemplate.value))
  settingsForm.value.booking_enabled = true
  settingsForm.value.horizon = tpl.horizon
  settingsForm.value.registration_window = tpl.registration_window
  settingsForm.value.schedule = tpl.schedule
  toast.success('تم تعبئة قالب جدول مؤسسة القلب بنجاح — اضغط حفظ لتطبيق الإعدادات')
}

const toggleDoctorWindowDay = (doc: any, dayKey: string) => {
  if (!doc.registration_window) return
  const days = doc.registration_window.days
  const idx = days.indexOf(dayKey)
  if (idx >= 0) {
    if (days.length > 1) days.splice(idx, 1)
  } else {
    days.push(dayKey)
  }
}

const addScheduleDoctor = () => {
  settingsForm.value.schedule.doctors.push({
    id: `doc_${Date.now()}`,
    name: '',
    specialty: 'عيادة قلب',
    active: true,
    has_account: false,
    account_email: '',
    account_password: '',
    absence_cutoff_hours: null,
    registration_window: {
      mode: 'inherit',
      days: ['sat'],
      start_time: '09:00',
      end_time: '12:00',
      timezone: settingsForm.value.registration_window.timezone || 'Asia/Aden',
      manual_override: 'auto',
      closed_message: '',
    },
    slots: {},
  })
}

const removeScheduleDoctor = (idx: number) => {
  settingsForm.value.schedule.doctors.splice(idx, 1)
}

const isDoctorSlotEnabled = (doc: any, dayKey: string, shift: 'morning' | 'evening'): boolean => {
  return Boolean(doc?.slots?.[dayKey]?.[shift]?.enabled)
}

const toggleDoctorSlot = (doc: any, dayKey: string, shift: 'morning' | 'evening') => {
  if (!doc.slots) doc.slots = {}
  if (!doc.slots[dayKey]) doc.slots[dayKey] = {}
  if (doc.slots[dayKey][shift]?.enabled) {
    delete doc.slots[dayKey][shift]
  } else {
    doc.slots[dayKey][shift] = { enabled: true, capacity: null }
  }
}

const getDoctorSlotCapacity = (doc: any, dayKey: string, shift: 'morning' | 'evening'): string => {
  const cap = doc?.slots?.[dayKey]?.[shift]?.capacity
  return cap ? String(cap) : ''
}

const setDoctorSlotCapacity = (doc: any, dayKey: string, shift: 'morning' | 'evening', raw: string) => {
  if (!doc.slots?.[dayKey]?.[shift]) return
  const n = Number(raw)
  doc.slots[dayKey][shift].capacity = Number.isFinite(n) && n > 0 ? Math.min(500, Math.round(n)) : null
}

const previewBookingReply = computed(() => {
  if (settingsForm.value.registration_window.enabled && settingsForm.value.registration_window.manual_override === 'force_closed') {
    return settingsForm.value.registration_window.closed_message || 'عذراً، التسجيل في العيادات مغلق حالياً.'
  }

  if (settingsForm.value.schedule.enabled && settingsForm.value.schedule.doctors.length) {
    const activeDocs = settingsForm.value.schedule.doctors.filter(d => d.active && d.name.trim() !== '').slice(0, 5)
    if (activeDocs.length) {
      const list = activeDocs.map((d, i) => `${i + 1}. ${d.name}` + (d.specialty ? ` (${d.specialty})` : ''))
      const more = settingsForm.value.schedule.doctors.length > 5 ? `\n... (${settingsForm.value.schedule.doctors.length} طبيباً إجمالاً)` : ''
      return `أهلاً بك في خدمة حجز العيادات!\nيرجى اختيار الطبيب المطلوب بإرسال رقمه أو اسمه:\n${list.join('\n')}${more}`
    }
  }

  const fields = settingsForm.value.fields.filter(f => f.label.trim() !== '')
  const reqFields = fields.filter(f => f.required)
  const list = reqFields.length ? reqFields : fields
  const intro = settingsForm.value.welcome_message.trim() || 'بكل سرور! لإتمام حجزك يرجى تزويدي بالبيانات التالية:'

  if (settingsForm.value.collection_mode === 'step_by_step' && list.length) {
    const first = list[0]!
    return `${intro}\n\nيرجى تزويدي بـ **${first.label}**:` + (first.prompt ? `\n_(${first.prompt})_` : '')
  }

  const lines = list.map(f => `• **${f.label}**` + (f.prompt ? ` _(${f.prompt})_` : ''))
  return `${intro}\n${lines.join('\n')}`
})

const previewDepositReply = computed(() => {
  const d = settingsForm.value.deposit
  if (d.prompt.trim()) return d.prompt.trim()
  const lines = ['💳 خطوة أخيرة لتسجيل حجزك (العربون):']
  if (d.amount) lines.push(`• قيمة العربون: ${d.amount} ${d.currency || 'ر.س'}`)
  if (d.instructions.trim()) lines.push(`• بيانات التحويل:\n${d.instructions.trim()}`)
  const req = d.type === 'transfer_reference'
    ? 'يرجى إرسال رقم الحوالة / المرجع البنكي الآن للمراجعة.'
    : d.type === 'receipt_or_reference'
      ? 'يرجى إرفاق صورة الإيصال أو إرسال رقم الحوالة الآن للمراجعة.'
      : 'يرجى إرفاق صورة إيصال التحويل/الحجز الآن لتظهر للإدارة عند مراجعة الطلب.'
  lines.push(`\n${req}`)
  return lines.join('\n')
})

const statusTone = (status: string) => {
  if (status === 'approved' || status === 'completed') return 'emerald'
  if (status === 'rejected') return 'rose'
  if (status === 'pending') return 'amber'
  return 'slate'
}

const depositTone = (depStatus: string) => {
  if (depStatus === 'verified') return 'emerald'
  if (depStatus === 'rejected') return 'rose'
  if (depStatus === 'submitted') return 'sky'
  return 'slate'
}

const channelLabel = (c: string) => (c === 'instagram' ? 'انستقرام' : c === 'messenger' ? 'ماسنجر' : 'واتساب')
const channelTone = (c: string) => (c === 'instagram' ? 'pink' : c === 'messenger' ? 'sky' : 'emerald')

const printDoctorsList = computed(() => {
  const map = new Map<string, { name: string; specialty?: string }>()
  for (const d of doctorsList.value || []) {
    if (d?.name) map.set(d.name, { name: d.name, specialty: d.specialty || '' })
  }
  for (const a of appointments.value || []) {
    const name = String(a?.doctor_name || '').trim()
    if (name && !map.has(name)) {
      map.set(name, { name, specialty: a?.clinic_specialty || '' })
    }
  }
  return Array.from(map.values())
})

onMounted(async () => {
  if (!hasModule('appointments')) {
    toast.warning('ميزة الحجوزات غير مفعّلة لمنشأتك', 'يمكنك طلب تفعيلها من قسم الإضافات.')
    await navigateTo('/company/addons')
    return
  }
  if (route.query.view === 'settings') {
    activeView.value = 'settings'
  } else if (route.query.view === 'absences') {
    activeView.value = 'absences'
  }
  await Promise.all([loadAppointments(), loadBookingSettings(), loadDoctorAbsences()])
  window.addEventListener('focus', refreshAppointmentsOnFocus)
})

function refreshAppointmentsOnFocus() {
  loadAppointments()
  loadBookingSettings()
}

onUnmounted(() => {
  window.removeEventListener('focus', refreshAppointmentsOnFocus)
})

// Manual Booking Modal state & logic
const manualModalOpen = ref(false)
const manualLoading = ref(false)
const manualSubmitting = ref(false)
const manualError = ref('')
const manualAvailability = ref<any>(null)
const editingAppointmentId = ref<number | null>(null)
const manualForm = reactive({
  customer_name: '',
  customer_phone: '',
  doctor_name: '',
  appointment_date: '',
  shift: '',
  appointment_time: '',
  requested_queue_number: null as number | null,
  form_data: {} as Record<string, any>,
})

watch(
  [() => manualForm.doctor_name, () => manualForm.appointment_date, () => manualForm.shift],
  async ([doc, dt, sh]) => {
    if (!manualModalOpen.value || editingAppointmentId.value || !dt) return
    try {
      const qs = new URLSearchParams({ date: dt })
      if (doc) qs.set('doctor_name', doc)
      if (sh) qs.set('shift', sh)
      const res = await request<any>(`/company/appointments/availability?${qs.toString()}`)
      if (res?.booking && manualAvailability.value) {
        manualAvailability.value.reserved_slots = res.booking.reserved_slots || []
        manualAvailability.value.effective_queue_start_from = res.booking.effective_queue_start_from
      }
      manualForm.requested_queue_number = null
    } catch {
      // ignore refresh error
    }
  }
)

const manualSelectedDoctor = computed(() => {
  if (!manualAvailability.value?.doctor_schedule_enabled || !manualForm.doctor_name) return null
  return manualAvailability.value.doctors?.find((d: any) => d.name === manualForm.doctor_name) || null
})

const manualRegistrationClosedMessage = computed(() => {
  const b = manualAvailability.value
  if (!b) return ''
  if (manualSelectedDoctor.value?.registration_status && !manualSelectedDoctor.value.registration_status.open) {
    return manualSelectedDoctor.value.registration_status.message || 'التسجيل لهذا الطبيب مغلق حالياً وفقاً لإعدادات العيادة.'
  }
  if (b.registration_status && !b.registration_status.open) {
    return b.registration_status.message || 'التسجيل مغلق حالياً وفقاً لإعدادات العيادة.'
  }
  return ''
})

const manualCustomFields = computed(() => {
  const fields = manualAvailability.value?.fields || []
  const excluded = new Set(['name', 'customer_name', 'phone', 'customer_phone'])
  return fields.filter((f: any) => !excluded.has(String(f.key || '').toLowerCase()))
})

const manualAvailableDates = computed(() => {
  const b = manualAvailability.value
  if (!b) return []
  if (b.doctor_schedule_enabled && manualSelectedDoctor.value) {
    const slots = manualSelectedDoctor.value.available_slots || []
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
  return (b.available_dates || []).map((d: any) => {
    const dateStr = String(d.date || d).slice(0, 10)
    return {
      date: dateStr,
      label: d.label || (d.arabic_day ? `${d.arabic_day} — ${dateStr}` : dateStr),
    }
  })
})

const manualAvailableShifts = computed(() => {
  if (!manualSelectedDoctor.value || !manualForm.appointment_date) return []
  return (manualSelectedDoctor.value.available_slots || []).filter(
    (s: any) => String(s.date || '').slice(0, 10) === manualForm.appointment_date
  )
})

watch(
  () => [manualForm.doctor_name, manualForm.appointment_date],
  () => {
    if (manualAvailableDates.value.length && !manualAvailableDates.value.some((d: any) => d.date === manualForm.appointment_date)) {
      manualForm.appointment_date = manualAvailableDates.value[0]?.date || ''
    } else if (!manualAvailableDates.value.length && manualAvailability.value?.doctor_schedule_enabled) {
      manualForm.appointment_date = ''
    }
    if (manualAvailableShifts.value.length) {
      const currentValid = manualAvailableShifts.value.some((s: any) => s.shift === manualForm.shift)
      if (!currentValid) {
        manualForm.shift = manualAvailableShifts.value[0].shift
        manualForm.appointment_time = manualAvailableShifts.value[0].start_time || ''
      }
    } else {
      manualForm.shift = ''
    }
  }
)

watch(
  () => manualForm.shift,
  (val) => {
    const matched = manualAvailableShifts.value.find((s: any) => s.shift === val)
    if (matched) {
      manualForm.appointment_time = matched.start_time || ''
    }
  }
)

async function openManualBookingModal() {
  editingAppointmentId.value = null
  manualError.value = ''
  manualForm.customer_name = ''
  manualForm.customer_phone = ''
  manualForm.doctor_name = ''
  manualForm.appointment_date = ''
  manualForm.shift = ''
  manualForm.appointment_time = ''
  manualForm.requested_queue_number = null
  manualForm.form_data = {}
  manualModalOpen.value = true
  manualLoading.value = true
  try {
    const res = await request<any>('/company/appointments/availability')
    manualAvailability.value = res?.booking || null
    if (manualAvailability.value?.doctor_schedule_enabled && manualAvailability.value?.doctors?.length) {
      manualForm.doctor_name = manualAvailability.value.doctors[0].name
    } else if (manualAvailableDates.value.length) {
      manualForm.appointment_date = manualAvailableDates.value[0].date
    }
  } catch (err: any) {
    manualError.value = err?.data?.message || 'تعذر تحميل جدول المواعيد المتاحة.'
  } finally {
    manualLoading.value = false
  }
}

async function openEditBookingModal(a: any) {
  editingAppointmentId.value = a.id
  manualError.value = ''
  manualForm.customer_name = a.customer_name || ''
  manualForm.customer_phone = a.customer_phone || ''
  manualForm.doctor_name = a.doctor_name || ''
  manualForm.appointment_date = String(a.appointment_date || '').slice(0, 10)
  manualForm.shift = a.shift || ''
  manualForm.appointment_time = a.appointment_time || ''
  manualForm.form_data = { ...(a.form_data || {}) }
  manualModalOpen.value = true
  manualLoading.value = true
  try {
    const res = await request<any>('/company/appointments/availability')
    manualAvailability.value = res?.booking || null
  } catch {
    // allow editing even if availability fetch fails
  } finally {
    manualLoading.value = false
  }
}

async function submitManualBooking() {
  manualError.value = ''
  manualSubmitting.value = true
  try {
    if (editingAppointmentId.value) {
      await request<any>(`/company/appointments/${editingAppointmentId.value}`, {
        method: 'PUT',
        body: {
          customer_name: manualForm.customer_name,
          customer_phone: manualForm.customer_phone,
          doctor_name: manualForm.doctor_name || undefined,
          appointment_date: manualForm.appointment_date,
          shift: manualForm.shift || undefined,
          appointment_time: manualForm.appointment_time || undefined,
        },
      })
      toast.success('تم تحديث بيانات الموعد بنجاح')
    } else {
      const res = await request<any>('/company/appointments', {
        method: 'POST',
        body: {
          customer_name: manualForm.customer_name,
          customer_phone: manualForm.customer_phone,
          doctor_name: manualForm.doctor_name || undefined,
          appointment_date: manualForm.appointment_date,
          shift: manualForm.shift || undefined,
          appointment_time: manualForm.appointment_time || undefined,
          requested_queue_number: manualForm.requested_queue_number ?? undefined,
          form_data: manualForm.form_data,
        },
      })
      toast.success('تم إضافة الحجز بنجاح', res?.appointment?.booking_code ? `رقم الحجز: #${res.appointment.booking_code}` : undefined)
    }
    manualModalOpen.value = false
    await loadAppointments()
  } catch (err: any) {
    manualError.value = err?.data?.message || 'تعذر حفظ بيانات الموعد، يرجى التحقق من البيانات.'
  } finally {
    manualSubmitting.value = false
  }
}
</script>
