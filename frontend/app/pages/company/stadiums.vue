<template>
  <div dir="rtl" class="space-y-5">
    <!-- Header -->
    <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
      <div>
        <h1 class="text-2xl font-extrabold tracking-tight text-[#181A1F] sm:text-[26px]">إدارة حجز الملاعب</h1>
        <p class="mt-1 text-xs font-medium text-slate-500 sm:text-sm">
          الجدول بالساعة، الحجوزات الدائمة الشهرية، وإعدادات الملاعب.
        </p>
      </div>

      <div class="flex flex-wrap items-center gap-2 self-start">
        <button
          v-if="portalUrl"
          type="button"
          class="inline-flex items-center gap-2 rounded-xl border border-slate-200 bg-white px-3.5 py-2.5 text-xs font-semibold text-slate-700 transition-colors hover:bg-slate-50 sm:text-sm"
          @click="copyPortalLink"
        >
          <Copy class="h-4 w-4 text-slate-500" />
          <span>نسخ رابط البوابة</span>
        </button>

        <NuxtLink
          v-if="portalUrl"
          :to="`/stadium/${activeCompany?.slug}`"
          target="_blank"
          class="inline-flex items-center gap-2 rounded-xl border border-slate-200 bg-white px-3.5 py-2.5 text-xs font-semibold text-slate-700 transition-colors hover:bg-slate-50 sm:text-sm"
        >
          <ExternalLink class="h-4 w-4 text-slate-500" />
          <span>فتح البوابة</span>
        </NuxtLink>

        <button
          type="button"
          class="inline-flex items-center gap-2 rounded-xl bg-[#10B981] px-4 py-2.5 text-xs font-bold text-white transition-colors hover:bg-[#059669] sm:text-sm"
          @click="openNewBookingModal()"
        >
          <Plus class="h-4 w-4" />
          <span>حجز جديد</span>
        </button>
      </div>
    </div>

    <!-- Tabs -->
    <div class="rounded-2xl border border-slate-200/80 bg-white px-5 pt-3">
      <div class="flex items-center gap-6 overflow-x-auto text-xs font-semibold sm:text-sm">
        <button
          type="button"
          class="flex shrink-0 items-center gap-2 border-b-2 pb-3 transition-colors"
          :class="activeTab === 'grid' ? 'border-[#10B981] text-[#181A1F]' : 'border-transparent text-slate-400 hover:text-slate-700'"
          @click="activeTab = 'grid'; loadGrid()"
        >
          <LayoutGrid class="h-4 w-4" />
          <span>الجدول الحي</span>
        </button>

        <button
          type="button"
          class="flex shrink-0 items-center gap-2 border-b-2 pb-3 transition-colors"
          :class="activeTab === 'bookings' ? 'border-[#10B981] text-[#181A1F]' : 'border-transparent text-slate-400 hover:text-slate-700'"
          @click="activeTab = 'bookings'; loadBookings()"
        >
          <CalendarCheck class="h-4 w-4" />
          <span>قائمة الحجوزات</span>
          <span class="tabular-nums rounded-full bg-slate-100 px-2 py-0.5 text-[11px] font-bold text-slate-700">
            {{ bookingCounts.all || 0 }}
          </span>
        </button>

        <button
          type="button"
          class="flex shrink-0 items-center gap-2 border-b-2 pb-3 transition-colors"
          :class="activeTab === 'settings' ? 'border-[#10B981] text-[#181A1F]' : 'border-transparent text-slate-400 hover:text-slate-700'"
          @click="activeTab = 'settings'"
        >
          <Settings2 class="h-4 w-4" />
          <span>إعدادات الملاعب وساعات العمل</span>
        </button>
      </div>
    </div>

    <!-- ==================== TAB 1: LIVE GRID VIEW ==================== -->
    <div v-if="activeTab === 'grid'" class="space-y-4">
      <div class="flex flex-col gap-3 rounded-2xl border border-slate-200/80 bg-white p-4 sm:flex-row sm:items-center sm:justify-between">
        <div class="flex items-center gap-2">
          <button
            type="button"
            class="rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs font-semibold text-slate-700 transition-colors hover:bg-slate-50"
            @click="shiftGridDate(-1)"
          >
            السابق
          </button>
          <input
            v-model="gridDate"
            type="date"
            class="tabular-nums rounded-xl border border-slate-200 px-3 py-2 text-xs font-semibold text-[#181A1F] focus:border-[#10B981] focus:outline-none"
            @change="loadGrid()"
          />
          <button
            type="button"
            class="rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs font-semibold text-slate-700 transition-colors hover:bg-slate-50"
            @click="shiftGridDate(1)"
          >
            التالي
          </button>
        </div>

        <div class="flex flex-wrap items-center gap-4 text-xs font-semibold text-slate-600">
          <span class="inline-flex items-center gap-1.5"><span class="h-2.5 w-2.5 rounded-full bg-emerald-500"></span> متاح</span>
          <span class="inline-flex items-center gap-1.5"><span class="h-2.5 w-2.5 rounded-full bg-sky-500"></span> حجز عادي</span>
          <span class="inline-flex items-center gap-1.5"><span class="h-2.5 w-2.5 rounded-full bg-violet-500"></span> حجز دائم</span>
          <span class="inline-flex items-center gap-1.5"><span class="h-2.5 w-2.5 rounded-full bg-slate-400"></span> صيانة</span>
        </div>
      </div>

      <div v-if="loadingGrid" class="rounded-2xl border border-slate-200/80 bg-white p-10 text-center text-sm font-semibold text-slate-400">
        جاري تحميل الجدول...
      </div>

      <div v-else-if="!gridData.day_enabled" class="rounded-2xl border border-slate-200/80 bg-white p-10 text-center">
        <p class="text-sm font-bold text-[#181A1F]">الملعب مغلق في هذا اليوم حسب جدول العمل الأسبوعي.</p>
        <p class="mt-1 text-xs text-slate-500">يمكنك تفعيل اليوم من تبويب «إعدادات الملاعب وساعات العمل».</p>
      </div>

      <div v-else class="overflow-x-auto rounded-2xl border border-slate-200/80 bg-white">
        <table class="w-full min-w-[640px] border-collapse text-right text-xs">
          <thead>
            <tr class="border-b border-slate-200/80 bg-slate-50/70">
              <th class="w-40 px-4 py-3.5 font-bold text-slate-600">الساعة</th>
              <th
                v-for="st in gridData.stadiums"
                :key="st.name"
                class="px-4 py-3.5 font-bold text-[#181A1F]"
              >
                <div>{{ st.name }}</div>
                <div class="tabular-nums text-[11px] font-medium text-slate-500">{{ st.size }} · {{ st.price_1h }} / ساعة</div>
              </th>
            </tr>
          </thead>
          <tbody class="divide-y divide-slate-100">
            <tr v-for="row in gridData.rows" :key="row.time" class="transition-colors hover:bg-slate-50/50">
              <td class="tabular-nums px-4 py-3 font-bold text-slate-700">{{ row.label }}</td>
              <td
                v-for="st in gridData.stadiums"
                :key="st.name"
                class="px-3 py-2 align-middle"
              >
                <template v-if="row.cells[st.name]">
                  <!-- Available -->
                  <div
                    v-if="row.cells[st.name].status === 'available'"
                    class="flex min-h-[54px] items-center justify-between gap-2 rounded-xl border border-emerald-200/90 bg-emerald-50/60 px-3 py-2"
                  >
                    <button
                      type="button"
                      class="text-right text-xs font-bold text-emerald-700 hover:underline"
                      @click="openNewBookingModal(st.name, gridDate, row.time)"
                    >
                      + متاح
                    </button>
                    <button
                      type="button"
                      title="إغلاق للصيانة"
                      class="rounded-lg p-1.5 text-slate-400 transition-colors hover:bg-white hover:text-slate-700"
                      @click="toggleMaintenanceBlock(st.name, gridDate, row.time)"
                    >
                      <Lock class="h-3.5 w-3.5" />
                    </button>
                  </div>

                  <!-- Blocked / Maintenance -->
                  <div
                    v-else-if="row.cells[st.name].status === 'blocked'"
                    class="flex min-h-[54px] items-center justify-between gap-2 rounded-xl border border-slate-200 bg-slate-100/80 px-3 py-2"
                  >
                    <span class="text-xs font-semibold text-slate-600">مغلق للصيانة</span>
                    <button
                      type="button"
                      class="inline-flex items-center gap-1 rounded-lg border border-slate-200 bg-white px-2.5 py-1 text-[11px] font-semibold text-emerald-700 transition-colors hover:bg-emerald-50"
                      @click="toggleMaintenanceBlock(st.name, gridDate, row.time)"
                    >
                      <Unlock class="h-3 w-3" />
                      <span>فتح</span>
                    </button>
                  </div>

                  <!-- Booked or Recurring -->
                  <button
                    v-else
                    type="button"
                    class="flex min-h-[54px] w-full items-center justify-between gap-2 rounded-xl border px-3 py-2 text-right transition-colors"
                    :class="row.cells[st.name].status === 'recurring'
                      ? 'border-violet-200 bg-violet-50/80 text-violet-950 hover:bg-violet-100/80'
                      : 'border-sky-200 bg-sky-50/80 text-sky-950 hover:bg-sky-100/80'"
                    @click="openDetailModal(row.cells[st.name].appointment)"
                  >
                    <div class="min-w-0">
                      <div class="truncate text-xs font-bold">
                        {{ row.cells[st.name].appointment?.customer_name || 'عميل' }}
                        <span v-if="row.cells[st.name].appointment?.is_continuation" class="text-[11px] font-medium opacity-75">(تابع ساعتين)</span>
                      </div>
                      <div class="tabular-nums truncate text-[11px] font-medium opacity-75">
                        #{{ row.cells[st.name].appointment?.booking_code }}
                        <span v-if="row.cells[st.name].appointment?.is_recurring">· دائم</span>
                      </div>
                    </div>
                    <span
                      class="shrink-0 rounded-full px-2 py-0.5 text-[11px] font-semibold"
                      :class="row.cells[st.name].appointment?.status === 'approved' ? 'bg-emerald-100 text-emerald-800' : 'bg-white/90 text-slate-700'"
                    >
                      {{ statusLabel(row.cells[st.name].appointment?.status) }}
                    </span>
                  </button>
                </template>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    </div>

    <!-- ==================== TAB 2: BOOKINGS LIST ==================== -->
    <div v-if="activeTab === 'bookings'" class="space-y-4">
      <div class="flex flex-col gap-3 rounded-2xl border border-slate-200/80 bg-white p-4 sm:flex-row sm:items-center sm:justify-between">
        <div class="flex flex-wrap gap-2">
          <button
            v-for="f in [
              { key: 'all', label: `الكل (${bookingCounts.all || 0})` },
              { key: 'recurring', label: `حجز دائم شهري (${bookingCounts.recurring || 0})` },
              { key: 'single', label: 'حجز عادي' },
            ]"
            :key="f.key"
            type="button"
            class="tabular-nums rounded-xl px-3.5 py-2 text-xs font-semibold transition-colors"
            :class="filterType === f.key ? 'bg-[#10B981] text-white' : 'bg-slate-100 text-slate-700 hover:bg-slate-200'"
            @click="filterType = f.key; loadBookings()"
          >
            {{ f.label }}
          </button>
        </div>

        <input
          v-model="searchQuery"
          type="text"
          placeholder="بحث بالاسم، الهاتف، الكود..."
          class="w-full rounded-xl border border-slate-200 px-3.5 py-2 text-xs font-medium text-[#181A1F] focus:border-[#10B981] focus:outline-none sm:w-64"
          @input="loadBookings()"
        />
      </div>

      <div class="overflow-x-auto rounded-2xl border border-slate-200/80 bg-white">
        <table class="w-full min-w-[760px] text-right text-xs">
          <thead class="border-b border-slate-200/80 bg-slate-50/70 font-bold text-slate-600">
            <tr>
              <th class="px-4 py-3.5">الكود</th>
              <th class="px-4 py-3.5">العميل</th>
              <th class="px-4 py-3.5">الملعب</th>
              <th class="px-4 py-3.5">التاريخ والساعة</th>
              <th class="px-4 py-3.5">النوع</th>
              <th class="px-4 py-3.5">الحالة</th>
              <th class="px-4 py-3.5">إجراءات</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-slate-100">
            <tr v-if="!bookings.length">
              <td colspan="7" class="px-4 py-8 text-center font-medium text-slate-400">لا توجد حجوزات مطابقة.</td>
            </tr>
            <tr v-for="b in bookings" :key="b.id" class="transition-colors hover:bg-slate-50/50">
              <td class="tabular-nums px-4 py-3 font-bold text-[#181A1F]">#{{ b.booking_code }}</td>
              <td class="px-4 py-3">
                <div class="font-semibold text-[#181A1F]">{{ b.customer_name || 'عميل' }}</div>
                <div dir="ltr" class="tabular-nums text-[11px] text-slate-500">{{ b.customer_phone }}</div>
              </td>
              <td class="px-4 py-3 font-semibold text-slate-700">{{ b.stadium_name || 'الملعب الرئيسي' }}</td>
              <td class="px-4 py-3">
                <div class="tabular-nums font-semibold text-[#181A1F]">{{ b.appointment_date }} · {{ b.appointment_time }}</div>
                <div class="text-[11px] text-slate-500">{{ b.duration_hours === 2 ? 'ساعتان متتاليتان' : 'ساعة واحدة' }}</div>
              </td>
              <td class="px-4 py-3">
                <span
                  v-if="b.is_recurring"
                  class="tabular-nums inline-flex items-center gap-1 rounded-full bg-violet-100 px-2.5 py-1 text-[11px] font-semibold text-violet-800"
                >
                  حجز دائم ({{ b.recurring_group_id }})
                </span>
                <span v-else class="rounded-full bg-slate-100 px-2.5 py-1 text-[11px] font-medium text-slate-600">مرة واحدة</span>
              </td>
              <td class="px-4 py-3 font-semibold text-slate-700">{{ statusLabel(b.status) }}</td>
              <td class="px-4 py-3">
                <div class="flex flex-wrap gap-1.5">
                  <button
                    v-if="b.status === 'pending'"
                    type="button"
                    class="rounded-lg bg-emerald-50 px-2.5 py-1 text-[11px] font-semibold text-emerald-700 transition-colors hover:bg-emerald-100"
                    @click="updateStatus(b.id, 'confirm')"
                  >
                    تأكيد
                  </button>
                  <button
                    v-if="b.is_recurring && b.recurring_group_id"
                    type="button"
                    class="rounded-lg bg-violet-50 px-2.5 py-1 text-[11px] font-semibold text-violet-700 transition-colors hover:bg-violet-100"
                    @click="renewGroup(b.recurring_group_id)"
                  >
                    تجديد شهر
                  </button>
                  <button
                    v-if="b.status !== 'cancelled'"
                    type="button"
                    class="rounded-lg bg-rose-50 px-2.5 py-1 text-[11px] font-semibold text-rose-700 transition-colors hover:bg-rose-100"
                    @click="updateStatus(b.id, 'cancel')"
                  >
                    إلغاء
                  </button>
                </div>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    </div>

    <!-- ==================== TAB 3: SETTINGS (STADIUMS + WEEKLY HOURS + DEPOSIT) ==================== -->
    <div v-if="activeTab === 'settings'" class="space-y-5">
      <!-- Stadiums List -->
      <div class="rounded-2xl border border-slate-200/80 bg-white p-5 space-y-4">
        <div class="flex items-center justify-between gap-3">
          <div>
            <h2 class="text-base font-bold text-[#181A1F]">قائمة الملاعب والأسعار</h2>
            <p class="text-xs text-slate-500">تحديد اسم الملعب ومقاسه وسعر الساعة والساعتين.</p>
          </div>
          <button
            type="button"
            class="inline-flex items-center gap-1.5 rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs font-semibold text-slate-700 transition-colors hover:bg-slate-50"
            @click="addStadium"
          >
            <Plus class="h-4 w-4 text-emerald-600" />
            <span>إضافة ملعب</span>
          </button>
        </div>

        <div class="space-y-3">
          <div
            v-for="(st, idx) in configForm.stadiums"
            :key="idx"
            class="grid gap-3 rounded-2xl border border-slate-200 p-4 sm:grid-cols-5 sm:items-end"
          >
            <div>
              <label class="mb-1 block text-xs font-semibold text-slate-600">اسم الملعب</label>
              <input v-model="st.name" type="text" class="w-full rounded-xl border border-slate-200 px-3 py-2 text-xs font-semibold text-[#181A1F] focus:border-[#10B981] focus:outline-none" />
            </div>
            <div>
              <label class="mb-1 block text-xs font-semibold text-slate-600">المقاس / النوع</label>
              <input v-model="st.size" type="text" placeholder="سداسي / ثماني" class="w-full rounded-xl border border-slate-200 px-3 py-2 text-xs font-semibold text-[#181A1F] focus:border-[#10B981] focus:outline-none" />
            </div>
            <div>
              <label class="mb-1 block text-xs font-semibold text-slate-600">سعر الساعة</label>
              <input v-model.number="st.price_1h" type="number" min="0" class="tabular-nums w-full rounded-xl border border-slate-200 px-3 py-2 text-xs font-semibold text-[#181A1F] focus:border-[#10B981] focus:outline-none" />
            </div>
            <div>
              <label class="mb-1 block text-xs font-semibold text-slate-600">سعر الساعتين</label>
              <input v-model.number="st.price_2h" type="number" min="0" class="tabular-nums w-full rounded-xl border border-slate-200 px-3 py-2 text-xs font-semibold text-[#181A1F] focus:border-[#10B981] focus:outline-none" />
            </div>
            <div class="flex items-center justify-between gap-2 pb-1">
              <label class="inline-flex items-center gap-1.5 text-xs font-semibold text-slate-700">
                <input v-model="st.is_active" type="checkbox" class="rounded text-emerald-600" />
                <span>مفعل</span>
              </label>
              <button
                v-if="configForm.stadiums.length > 1"
                type="button"
                class="rounded-lg p-2 text-rose-600 transition-colors hover:bg-rose-50"
                @click="configForm.stadiums.splice(idx, 1)"
              >
                <Trash2 class="h-4 w-4" />
              </button>
            </div>
          </div>
        </div>
      </div>

      <!-- Weekly Hours -->
      <div class="rounded-2xl border border-slate-200/80 bg-white p-5 space-y-4">
        <div>
          <h2 class="text-base font-bold text-[#181A1F]">ساعات العمل الأسبوعية (الأحد – السبت)</h2>
          <p class="text-xs text-slate-500">يُقسّم كل يوم تلقائياً إلى فترات بالساعة بين وقت الفتح والإغلاق.</p>
        </div>

        <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
          <div
            v-for="day in weekDays"
            :key="day.key"
            class="rounded-2xl border border-slate-200 p-3.5 space-y-2.5"
          >
            <div class="flex items-center justify-between">
              <span class="text-xs font-bold text-[#181A1F]">{{ day.label }}</span>
              <input v-model="configForm.weekly_schedule[day.key].enabled" type="checkbox" class="rounded text-emerald-600" />
            </div>
            <div v-if="configForm.weekly_schedule[day.key].enabled" class="grid grid-cols-2 gap-2">
              <div>
                <label class="mb-1 block text-[11px] font-medium text-slate-500">من الساعة</label>
                <select
                  v-model.number="configForm.weekly_schedule[day.key].open_hour"
                  class="tabular-nums w-full rounded-lg border border-slate-200 bg-white px-2 py-1.5 text-xs font-semibold text-[#181A1F]"
                >
                  <option v-for="h in openHourOptions" :key="h.val" :value="h.val">{{ h.label }}</option>
                </select>
              </div>
              <div>
                <label class="mb-1 block text-[11px] font-medium text-slate-500">إلى الساعة</label>
                <select
                  v-model.number="configForm.weekly_schedule[day.key].close_hour"
                  class="tabular-nums w-full rounded-lg border border-slate-200 bg-white px-2 py-1.5 text-xs font-semibold text-[#181A1F]"
                >
                  <option v-for="h in closeHourOptions" :key="h.val" :value="h.val">{{ h.label }}</option>
                </select>
              </div>
            </div>
            <div v-else class="text-xs font-medium text-slate-400">مغلق</div>
          </div>
        </div>
      </div>

      <!-- Deposit Config -->
      <div class="rounded-2xl border border-slate-200/80 bg-white p-5 space-y-4">
        <div class="flex items-center justify-between">
          <div>
            <h2 class="text-base font-bold text-[#181A1F]">إعدادات العربون والتحويل</h2>
            <p class="text-xs text-slate-500">تظهر في بوابة الملعب ورسائل تأكيد البوت.</p>
          </div>
          <label class="inline-flex items-center gap-2 text-xs font-bold text-[#181A1F]">
            <input v-model="configForm.deposit.enabled" type="checkbox" class="rounded text-emerald-600" />
            <span>تفعيل العربون</span>
          </label>
        </div>

        <div v-if="configForm.deposit.enabled" class="grid gap-4 sm:grid-cols-3">
          <div>
            <label class="mb-1 block text-xs font-semibold text-slate-600">مبلغ العربون</label>
            <input v-model.number="configForm.deposit.amount" type="number" min="0" class="tabular-nums w-full rounded-xl border border-slate-200 px-3 py-2 text-xs font-semibold text-[#181A1F] focus:border-[#10B981] focus:outline-none" />
          </div>
          <div>
            <label class="mb-1 block text-xs font-semibold text-slate-600">العملة</label>
            <input v-model="configForm.deposit.currency" type="text" class="w-full rounded-xl border border-slate-200 px-3 py-2 text-xs font-semibold text-[#181A1F] focus:border-[#10B981] focus:outline-none" />
          </div>
          <div>
            <label class="mb-1 block text-xs font-semibold text-slate-600">تعليمات التحويل / رقم الحساب</label>
            <input v-model="configForm.deposit.instructions" type="text" class="w-full rounded-xl border border-slate-200 px-3 py-2 text-xs font-semibold text-[#181A1F] focus:border-[#10B981] focus:outline-none" />
          </div>
        </div>
      </div>

      <div class="flex justify-end">
        <button
          type="button"
          :disabled="savingConfig"
          class="inline-flex items-center gap-2 rounded-xl bg-[#10B981] px-6 py-3 text-sm font-bold text-white transition-colors hover:bg-[#059669] disabled:opacity-60"
          @click="saveConfig"
        >
          <Save class="h-4 w-4" />
          <span>{{ savingConfig ? 'جاري الحفظ...' : 'حفظ كافة الإعدادات' }}</span>
        </button>
      </div>
    </div>

    <!-- ==================== MODAL: NEW BOOKING ==================== -->
    <div v-if="newModalOpen" class="fixed inset-0 z-50 flex items-center justify-center bg-slate-950/60 p-4">
      <div class="w-full max-w-md rounded-2xl border border-slate-200 bg-white p-6 shadow-xl space-y-4">
        <div class="flex items-center justify-between">
          <h3 class="text-base font-extrabold text-[#181A1F]">تسجيل حجز ملعب</h3>
          <button
            type="button"
            class="rounded-lg p-1.5 text-slate-400 transition-colors hover:bg-slate-100 hover:text-slate-700"
            @click="newModalOpen = false"
          >
            <X class="h-4 w-4" />
          </button>
        </div>
        <form class="space-y-3" @submit.prevent="submitManualBooking">
          <div>
            <label class="mb-1 block text-xs font-semibold text-slate-700">الملعب</label>
            <select v-model="newForm.stadium_name" class="w-full rounded-xl border border-slate-200 px-3 py-2 text-xs font-semibold text-[#181A1F]">
              <option v-for="st in configForm.stadiums" :key="st.name" :value="st.name">{{ st.name }}</option>
            </select>
          </div>
          <div class="grid grid-cols-2 gap-3">
            <div>
              <label class="mb-1 block text-xs font-semibold text-slate-700">التاريخ</label>
              <input v-model="newForm.appointment_date" type="date" required class="tabular-nums w-full rounded-xl border border-slate-200 px-3 py-2 text-xs font-semibold text-[#181A1F]" />
            </div>
            <div>
              <label class="mb-1 block text-xs font-semibold text-slate-700">ساعة البداية</label>
              <select v-model="newForm.appointment_time" class="tabular-nums w-full rounded-xl border border-slate-200 px-3 py-2 text-xs font-semibold text-[#181A1F]">
                <option v-for="h in openHourOptions" :key="h.val" :value="formatClock(h.val)">{{ h.label }}</option>
              </select>
            </div>
          </div>
          <div class="grid grid-cols-2 gap-3">
            <div>
              <label class="mb-1 block text-xs font-semibold text-slate-700">المدة</label>
              <select v-model.number="newForm.duration_hours" class="w-full rounded-xl border border-slate-200 px-3 py-2 text-xs font-semibold text-[#181A1F]">
                <option :value="1">ساعة واحدة</option>
                <option :value="2">ساعتان متتاليتان</option>
              </select>
            </div>
            <div>
              <label class="mb-1 block text-xs font-semibold text-slate-700">نوع الحجز</label>
              <select v-model.number="newForm.recurring_weeks" class="w-full rounded-xl border border-slate-200 px-3 py-2 text-xs font-semibold text-[#181A1F]">
                <option :value="1">مرة واحدة</option>
                <option :value="4">دائم شهري (4 أسابيع)</option>
                <option :value="8">دائم شهرين (8 أسابيع)</option>
              </select>
            </div>
          </div>
          <div class="grid grid-cols-2 gap-3">
            <div>
              <label class="mb-1 block text-xs font-semibold text-slate-700">اسم العميل *</label>
              <input v-model="newForm.customer_name" type="text" required class="w-full rounded-xl border border-slate-200 px-3 py-2 text-xs font-semibold text-[#181A1F]" />
            </div>
            <div>
              <label class="mb-1 block text-xs font-semibold text-slate-700">رقم الهاتف *</label>
              <input v-model="newForm.customer_phone" type="tel" required dir="ltr" class="tabular-nums w-full rounded-xl border border-slate-200 px-3 py-2 text-xs font-semibold text-[#181A1F]" />
            </div>
          </div>
          <button
            type="submit"
            :disabled="submittingNew"
            class="w-full rounded-xl bg-[#10B981] py-2.5 text-sm font-bold text-white transition-colors hover:bg-[#059669] disabled:opacity-60"
          >
            {{ submittingNew ? 'جاري الحفظ...' : 'تأكيد الحجز' }}
          </button>
        </form>
      </div>
    </div>

    <!-- ==================== MODAL: APPOINTMENT DETAIL ==================== -->
    <div v-if="detailApt" class="fixed inset-0 z-50 flex items-center justify-center bg-slate-950/60 p-4">
      <div class="w-full max-w-md rounded-2xl border border-slate-200 bg-white p-6 shadow-xl space-y-4">
        <div class="flex items-center justify-between">
          <h3 class="tabular-nums text-base font-extrabold text-[#181A1F]">تفاصيل الحجز #{{ detailApt.booking_code }}</h3>
          <button
            type="button"
            class="rounded-lg p-1.5 text-slate-400 transition-colors hover:bg-slate-100 hover:text-slate-700"
            @click="detailApt = null"
          >
            <X class="h-4 w-4" />
          </button>
        </div>
        <div class="space-y-2 rounded-xl border border-slate-200/70 bg-slate-50 p-4 text-xs font-semibold text-slate-700">
          <div>العميل: {{ detailApt.customer_name }} (<span dir="ltr" class="tabular-nums">{{ detailApt.customer_phone }}</span>)</div>
          <div class="tabular-nums">البداية: {{ detailApt.start_time }} · المدة: {{ detailApt.duration_hours === 2 ? 'ساعتان متتاليتان' : 'ساعة واحدة' }}</div>
          <div v-if="detailApt.is_recurring">حجز دائم (مجموعة: {{ detailApt.recurring_group_id }})</div>
          <div>الحالة: {{ statusLabel(detailApt.status) }}</div>
        </div>
        <div class="flex flex-wrap gap-2">
          <button
            v-if="detailApt.status === 'pending'"
            type="button"
            class="rounded-xl bg-[#10B981] px-4 py-2 text-xs font-bold text-white transition-colors hover:bg-[#059669]"
            @click="updateStatus(detailApt.id, 'confirm'); detailApt = null"
          >
            تأكيد الحجز
          </button>
          <button
            v-if="detailApt.is_recurring && detailApt.recurring_group_id"
            type="button"
            class="rounded-xl bg-violet-600 px-4 py-2 text-xs font-bold text-white transition-colors hover:bg-violet-700"
            @click="renewGroup(detailApt.recurring_group_id); detailApt = null"
          >
            تجديد 4 أسابيع
          </button>
          <button
            type="button"
            class="rounded-xl bg-rose-50 px-4 py-2 text-xs font-semibold text-rose-700 transition-colors hover:bg-rose-100"
            @click="updateStatus(detailApt.id, 'cancel'); detailApt = null"
          >
            إلغاء هذا الموعد
          </button>
          <button
            v-if="detailApt.is_recurring && detailApt.recurring_group_id"
            type="button"
            class="rounded-xl border border-rose-200 px-4 py-2 text-xs font-semibold text-rose-700 transition-colors hover:bg-rose-50"
            @click="updateStatus(detailApt.id, 'cancel_group'); detailApt = null"
          >
            إلغاء المجموعة الدائمة
          </button>
        </div>
      </div>
    </div>
  </div>
</template>

<script setup lang="ts">
import {
  CalendarCheck,
  Copy,
  ExternalLink,
  LayoutGrid,
  Lock,
  Plus,
  Save,
  Settings2,
  Trash2,
  Unlock,
  X,
} from 'lucide-vue-next'

definePageMeta({
  layout: 'company',
  middleware: 'auth',
})

const { activeCompany } = useAuth()
const { request, extractErrorMessage } = useApi()
const toast = useToast()

const activeTab = ref<'grid' | 'bookings' | 'settings'>('grid')
const loadingGrid = ref(true)
const savingConfig = ref(false)
const submittingNew = ref(false)
const gridDate = ref(new Date().toISOString().slice(0, 10))
const gridData = ref<any>({ day_enabled: true, stadiums: [], rows: [] })

const bookings = ref<any[]>([])
const bookingCounts = ref<any>({ all: 0, pending: 0, approved: 0, recurring: 0 })
const filterType = ref('all')
const searchQuery = ref('')
const detailApt = ref<any>(null)
const newModalOpen = ref(false)

const newForm = reactive({
  stadium_name: '',
  appointment_date: new Date().toISOString().slice(0, 10),
  appointment_time: '18:00',
  duration_hours: 1,
  recurring_weeks: 1,
  customer_name: '',
  customer_phone: '',
})

const weekDays = [
  { key: '0', label: 'الأحد' },
  { key: '1', label: 'الإثنين' },
  { key: '2', label: 'الثلاثاء' },
  { key: '3', label: 'الأربعاء' },
  { key: '4', label: 'الخميس' },
  { key: '5', label: 'الجمعة' },
  { key: '6', label: 'السبت' },
]

function formatHourLabel(h: number) {
  const mod = h % 24
  const period = mod < 12 ? 'ص' : 'م'
  const disp = mod % 12 === 0 ? 12 : mod % 12
  return `${disp}:00 ${period}`
}

const openHourOptions = Array.from({ length: 24 }, (_, h) => ({ val: h, label: formatHourLabel(h) }))
const closeHourOptions = Array.from({ length: 26 }, (_, idx) => {
  const h = idx + 1
  return { val: h, label: h >= 24 ? `${formatHourLabel(h)} (اليوم التالي)` : formatHourLabel(h) }
})

function formatClock(h: number) {
  return `${String(h % 24).padStart(2, '0')}:00`
}

const configForm = reactive({
  stadiums: [{ name: 'الملعب الرئيسي', size: 'سداسي', price_1h: 100, price_2h: 180, is_active: true }] as any[],
  weekly_schedule: Object.fromEntries(
    weekDays.map(d => [d.key, { enabled: true, open_hour: 16, close_hour: 25 }])
  ) as Record<string, { enabled: boolean; open_hour: number; close_hour: number }>,
  deposit: { enabled: false, amount: 50, currency: 'SAR', instructions: '' },
})

const portalUrl = computed(() => {
  if (!activeCompany.value?.slug) return ''
  if (process.client) return `${window.location.origin}/stadium/${activeCompany.value.slug}`
  return `/stadium/${activeCompany.value.slug}`
})

async function copyPortalLink() {
  if (!portalUrl.value || !process.client) return
  try {
    await navigator.clipboard.writeText(portalUrl.value)
    toast.success('تم نسخ رابط بوابة الملعب')
  } catch {
    toast.error('تعذر النسخ')
  }
}

function statusLabel(s?: string) {
  const map: Record<string, string> = {
    pending: 'قيد الانتظار',
    approved: 'مؤكد',
    completed: 'مكتمل',
    cancelled: 'ملغي',
    rejected: 'مرفوض',
  }
  return map[s || ''] || s || '-'
}

function addStadium() {
  configForm.stadiums.push({
    name: `ملعب ${configForm.stadiums.length + 1}`,
    size: 'سداسي',
    price_1h: 100,
    price_2h: 180,
    is_active: true,
  })
}

async function loadConfig() {
  try {
    const res = await request<any>('/company/stadiums/config')
    if (res.stadiums?.length) configForm.stadiums = res.stadiums
    if (res.weekly_schedule) configForm.weekly_schedule = res.weekly_schedule
    if (res.deposit) configForm.deposit = { ...configForm.deposit, ...res.deposit }
  } catch (err: any) {
    toast.error('تعذر تحميل الإعدادات', extractErrorMessage(err))
  }
}

async function saveConfig() {
  savingConfig.value = true
  try {
    await request('/company/stadiums/config', {
      method: 'PUT',
      body: {
        stadiums: configForm.stadiums,
        weekly_schedule: configForm.weekly_schedule,
        deposit: configForm.deposit,
      },
    })
    toast.success('تم حفظ إعدادات الملاعب بنجاح')
    await loadGrid()
  } catch (err: any) {
    toast.error('تعذر حفظ الإعدادات', extractErrorMessage(err))
  } finally {
    savingConfig.value = false
  }
}

async function loadGrid() {
  loadingGrid.value = true
  try {
    gridData.value = await request<any>(`/company/stadiums/grid?date=${gridDate.value}`)
  } catch (err: any) {
    toast.error('تعذر تحميل الجدول الحي', extractErrorMessage(err))
  } finally {
    loadingGrid.value = false
  }
}

function shiftGridDate(days: number) {
  const d = new Date(gridDate.value)
  d.setDate(d.getDate() + days)
  gridDate.value = d.toISOString().slice(0, 10)
  loadGrid()
}

async function toggleMaintenanceBlock(stadiumName: string, date: string, time: string) {
  try {
    const res = await request<any>('/company/stadiums/block-slot', {
      method: 'POST',
      body: { stadium_name: stadiumName, date, time },
    })
    toast.success(res.message)
    await loadGrid()
  } catch (err: any) {
    toast.error('تعذر تغيير حالة الساعة', extractErrorMessage(err))
  }
}

async function loadBookings() {
  try {
    const params = new URLSearchParams({ type: filterType.value })
    if (searchQuery.value.trim()) params.set('search', searchQuery.value.trim())
    const res = await request<any>(`/company/stadiums/bookings?${params.toString()}`)
    bookings.value = res.bookings || []
    if (res.counts) bookingCounts.value = res.counts
  } catch (err: any) {
    toast.error('تعذر تحميل الحجوزات', extractErrorMessage(err))
  }
}

function openNewBookingModal(stadiumName?: string, date?: string, time?: string) {
  newForm.stadium_name = stadiumName || configForm.stadiums[0]?.name || 'الملعب الرئيسي'
  newForm.appointment_date = date || gridDate.value
  newForm.appointment_time = time || '18:00'
  newForm.customer_name = ''
  newForm.customer_phone = ''
  newModalOpen.value = true
}

async function submitManualBooking() {
  submittingNew.value = true
  try {
    await request('/company/stadiums/bookings', {
      method: 'POST',
      body: {
        ...newForm,
        is_recurring: newForm.recurring_weeks > 1,
      },
    })
    toast.success('تم تسجيل الحجز بنجاح')
    newModalOpen.value = false
    await Promise.all([loadGrid(), loadBookings()])
  } catch (err: any) {
    toast.error('تعذر تسجيل الحجز', extractErrorMessage(err))
  } finally {
    submittingNew.value = false
  }
}

function openDetailModal(apt: any) {
  detailApt.value = apt
}

async function updateStatus(id: number, action: string) {
  try {
    const res = await request<any>(`/company/stadiums/bookings/${id}/status`, {
      method: 'POST',
      body: { action },
    })
    toast.success(res.message)
    await Promise.all([loadGrid(), loadBookings()])
  } catch (err: any) {
    toast.error('تعذر تحديث الحالة', extractErrorMessage(err))
  }
}

async function renewGroup(groupId: string) {
  try {
    const res = await request<any>('/company/stadiums/bookings/renew-group', {
      method: 'POST',
      body: { recurring_group_id: groupId, weeks: 4 },
    })
    toast.success(res.message)
    await Promise.all([loadGrid(), loadBookings()])
  } catch (err: any) {
    toast.error('تعذر تجديد الحجز الدائم', extractErrorMessage(err))
  }
}

onMounted(async () => {
  await Promise.all([loadConfig(), loadGrid(), loadBookings()])
})
</script>
