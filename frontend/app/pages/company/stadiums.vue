<template>
  <div dir="rtl" class="space-y-5">
    <!-- Header -->
    <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
      <div>
        <h1 class="text-2xl font-black text-[#181A1F] sm:text-[28px]">إدارة حجز الملاعب</h1>
        <p class="mt-1 text-xs font-medium text-slate-500 sm:text-sm">
          الجدول الحي بالساعة، إدارة الحجوزات الدائمة الشهرية، إغلاق ساعات الصيانة، وتخصيص الملاعب وأسعارها.
        </p>
      </div>

      <div class="flex flex-wrap items-center gap-2 self-start">
        <button
          v-if="portalUrl"
          type="button"
          class="inline-flex items-center gap-2 rounded-xl border border-gray-200 bg-white px-3.5 py-2.5 text-xs font-extrabold text-slate-700 transition hover:bg-slate-50 sm:text-sm"
          @click="copyPortalLink"
        >
          <Copy class="h-4 w-4 text-emerald-600" />
          <span>نسخ رابط بوابة الملعب</span>
        </button>

        <NuxtLink
          v-if="portalUrl"
          :to="`/stadium/${activeCompany?.slug}`"
          target="_blank"
          class="inline-flex items-center gap-2 rounded-xl border border-emerald-200 bg-emerald-50 px-3.5 py-2.5 text-xs font-extrabold text-emerald-700 transition hover:bg-emerald-100 sm:text-sm"
        >
          <ExternalLink class="h-4 w-4" />
          <span>فتح بوابة الملعب</span>
        </NuxtLink>

        <button
          type="button"
          class="inline-flex items-center gap-2 rounded-xl bg-[#10B981] px-4 py-2.5 text-xs font-black text-white shadow-xs transition hover:bg-[#059669] sm:text-sm"
          @click="openNewBookingModal()"
        >
          <Plus class="h-4 w-4" />
          <span>حجز جديد</span>
        </button>
      </div>
    </div>

    <!-- Tabs -->
    <div class="rounded-2xl border border-gray-100 bg-white px-5 pt-3">
      <div class="flex items-center gap-6 overflow-x-auto text-xs font-bold sm:text-sm">
        <button
          type="button"
          class="flex shrink-0 items-center gap-2 border-b-2 pb-3 transition"
          :class="activeTab === 'grid' ? 'border-[#10B981] text-[#181A1F]' : 'border-transparent text-slate-400 hover:text-slate-700'"
          @click="activeTab = 'grid'; loadGrid()"
        >
          <LayoutGrid class="h-4 w-4" />
          <span>الجدول الحي (الساعات)</span>
        </button>

        <button
          type="button"
          class="flex shrink-0 items-center gap-2 border-b-2 pb-3 transition"
          :class="activeTab === 'bookings' ? 'border-[#10B981] text-[#181A1F]' : 'border-transparent text-slate-400 hover:text-slate-700'"
          @click="activeTab = 'bookings'; loadBookings()"
        >
          <CalendarCheck class="h-4 w-4" />
          <span>قائمة الحجوزات</span>
          <span class="rounded-full bg-emerald-50 px-2 py-0.5 text-[11px] font-black text-emerald-700">
            {{ bookingCounts.all || 0 }}
          </span>
        </button>

        <button
          type="button"
          class="flex shrink-0 items-center gap-2 border-b-2 pb-3 transition"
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
      <div class="flex flex-col gap-3 rounded-2xl border border-gray-100 bg-white p-4 sm:flex-row sm:items-center sm:justify-between">
        <div class="flex items-center gap-2">
          <button
            type="button"
            class="rounded-xl border border-gray-200 px-3 py-2 text-xs font-bold text-slate-700 hover:bg-slate-50"
            @click="shiftGridDate(-1)"
          >
            السابق
          </button>
          <input
            v-model="gridDate"
            type="date"
            class="rounded-xl border border-gray-200 px-3 py-2 text-xs font-bold outline-none focus:border-emerald-500"
            @change="loadGrid()"
          />
          <button
            type="button"
            class="rounded-xl border border-gray-200 px-3 py-2 text-xs font-bold text-slate-700 hover:bg-slate-50"
            @click="shiftGridDate(1)"
          >
            التالي
          </button>
        </div>

        <div class="flex flex-wrap items-center gap-3 text-[11px] font-extrabold">
          <span class="inline-flex items-center gap-1.5"><span class="h-3 w-3 rounded bg-emerald-500"></span> متاح</span>
          <span class="inline-flex items-center gap-1.5"><span class="h-3 w-3 rounded bg-sky-500"></span> حجز عادي</span>
          <span class="inline-flex items-center gap-1.5"><span class="h-3 w-3 rounded bg-violet-500"></span> حجز دائم شهري</span>
          <span class="inline-flex items-center gap-1.5"><span class="h-3 w-3 rounded bg-slate-400"></span> مغلق للصيانة</span>
        </div>
      </div>

      <div v-if="loadingGrid" class="rounded-2xl border border-gray-100 bg-white p-10 text-center text-sm font-bold text-slate-400">
        جاري تحميل الجدول الحي...
      </div>

      <div v-else-if="!gridData.day_enabled" class="rounded-2xl border border-gray-100 bg-white p-10 text-center">
        <p class="text-sm font-black text-[#181A1F]">الملعب مغلق في هذا اليوم حسب جدول العمل الأسبوعي.</p>
        <p class="mt-1 text-xs text-slate-500">يمكنك تفعيل اليوم من تبويب «إعدادات الملاعب وساعات العمل».</p>
      </div>

      <div v-else class="overflow-x-auto rounded-2xl border border-gray-100 bg-white shadow-xs">
        <table class="w-full min-w-[640px] border-collapse text-right text-xs">
          <thead>
            <tr class="border-b border-gray-100 bg-slate-50/70">
              <th class="w-36 px-4 py-3 font-black text-slate-600">الساعة</th>
              <th
                v-for="st in gridData.stadiums"
                :key="st.name"
                class="px-4 py-3 font-black text-[#181A1F]"
              >
                <div>{{ st.name }}</div>
                <div class="text-[11px] font-medium text-slate-400">{{ st.size }} • {{ st.price_1h }} / ساعة</div>
              </th>
            </tr>
          </thead>
          <tbody class="divide-y divide-gray-100">
            <tr v-for="row in gridData.rows" :key="row.time" class="hover:bg-slate-50/40">
              <td class="px-4 py-3 font-black text-slate-700">{{ row.label }}</td>
              <td
                v-for="st in gridData.stadiums"
                :key="st.name"
                class="px-3 py-2"
              >
                <template v-if="row.cells[st.name]">
                  <!-- Available -->
                  <div
                    v-if="row.cells[st.name].status === 'available'"
                    class="flex items-center justify-between gap-2 rounded-xl border border-emerald-200 bg-emerald-50/70 px-3 py-2"
                  >
                    <button
                      type="button"
                      class="text-right text-[11px] font-black text-emerald-700 hover:underline"
                      @click="openNewBookingModal(st.name, gridDate, row.time)"
                    >
                      + متاح (احجز)
                    </button>
                    <button
                      type="button"
                      title="إغلاق للصيانة"
                      class="rounded-lg p-1 text-slate-400 hover:bg-white hover:text-slate-700"
                      @click="toggleMaintenanceBlock(st.name, gridDate, row.time)"
                    >
                      <Lock class="h-3.5 w-3.5" />
                    </button>
                  </div>

                  <!-- Blocked / Maintenance -->
                  <div
                    v-else-if="row.cells[st.name].status === 'blocked'"
                    class="flex items-center justify-between gap-2 rounded-xl border border-slate-200 bg-slate-100 px-3 py-2"
                  >
                    <span class="text-[11px] font-bold text-slate-600">مغلق للصيانة</span>
                    <button
                      type="button"
                      class="inline-flex items-center gap-1 rounded-lg bg-white px-2 py-1 text-[10px] font-black text-emerald-700 shadow-2xs hover:bg-emerald-50"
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
                    class="flex w-full items-center justify-between gap-2 rounded-xl border px-3 py-2 text-right transition"
                    :class="row.cells[st.name].status === 'recurring'
                      ? 'border-violet-200 bg-violet-50 text-violet-900 hover:bg-violet-100'
                      : 'border-sky-200 bg-sky-50 text-sky-900 hover:bg-sky-100'"
                    @click="openDetailModal(row.cells[st.name].appointment)"
                  >
                    <div class="min-w-0">
                      <div class="truncate text-[11px] font-black">
                        {{ row.cells[st.name].appointment?.customer_name || 'عميل' }}
                        <span v-if="row.cells[st.name].appointment?.is_continuation" class="text-[10px] opacity-75">(تابع ساعتين)</span>
                      </div>
                      <div class="truncate text-[10px] opacity-75">
                        #{{ row.cells[st.name].appointment?.booking_code }}
                        <span v-if="row.cells[st.name].appointment?.is_recurring">• دائم</span>
                      </div>
                    </div>
                    <span
                      class="shrink-0 rounded-full px-2 py-0.5 text-[10px] font-black"
                      :class="row.cells[st.name].appointment?.status === 'approved' ? 'bg-emerald-100 text-emerald-800' : 'bg-white/80 text-slate-700'"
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
      <div class="flex flex-col gap-3 rounded-2xl border border-gray-100 bg-white p-4 sm:flex-row sm:items-center sm:justify-between">
        <div class="flex flex-wrap gap-2">
          <button
            v-for="f in [
              { key: 'all', label: `الكل (${bookingCounts.all || 0})` },
              { key: 'recurring', label: `حجز دائم شهري (${bookingCounts.recurring || 0})` },
              { key: 'single', label: 'حجز عادي' },
            ]"
            :key="f.key"
            type="button"
            class="rounded-xl px-3.5 py-2 text-xs font-extrabold transition"
            :class="filterType === f.key ? 'bg-[#10B981] text-white' : 'bg-slate-100 text-slate-600 hover:bg-slate-200'"
            @click="filterType = f.key; loadBookings()"
          >
            {{ f.label }}
          </button>
        </div>

        <input
          v-model="searchQuery"
          type="text"
          placeholder="بحث بالاسم، الهاتف، الكود..."
          class="w-full rounded-xl border border-gray-200 px-3.5 py-2 text-xs outline-none focus:border-emerald-500 sm:w-64"
          @input="loadBookings()"
        />
      </div>

      <div class="overflow-x-auto rounded-2xl border border-gray-100 bg-white shadow-xs">
        <table class="w-full min-w-[760px] text-right text-xs">
          <thead class="border-b border-gray-100 bg-slate-50/70 font-black text-slate-600">
            <tr>
              <th class="px-4 py-3">الكود</th>
              <th class="px-4 py-3">العميل</th>
              <th class="px-4 py-3">الملعب</th>
              <th class="px-4 py-3">التاريخ والساعة</th>
              <th class="px-4 py-3">النوع</th>
              <th class="px-4 py-3">الحالة</th>
              <th class="px-4 py-3">إجراءات</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-gray-100">
            <tr v-if="!bookings.length">
              <td colspan="7" class="px-4 py-8 text-center font-bold text-slate-400">لا توجد حجوزات مطابقة.</td>
            </tr>
            <tr v-for="b in bookings" :key="b.id" class="hover:bg-slate-50/50">
              <td class="px-4 py-3 font-black text-[#181A1F]">#{{ b.booking_code }}</td>
              <td class="px-4 py-3">
                <div class="font-bold text-[#181A1F]">{{ b.customer_name || 'عميل' }}</div>
                <div dir="ltr" class="text-[11px] text-slate-400">{{ b.customer_phone }}</div>
              </td>
              <td class="px-4 py-3 font-bold text-slate-700">{{ b.stadium_name || 'الملعب الرئيسي' }}</td>
              <td class="px-4 py-3">
                <div class="font-bold text-[#181A1F]">{{ b.appointment_date }} • {{ b.appointment_time }}</div>
                <div class="text-[11px] text-slate-400">{{ b.duration_hours === 2 ? 'ساعتان متتاليتان' : 'ساعة واحدة' }}</div>
              </td>
              <td class="px-4 py-3">
                <span
                  v-if="b.is_recurring"
                  class="inline-flex items-center gap-1 rounded-full bg-violet-100 px-2.5 py-1 text-[10px] font-black text-violet-800"
                >
                  حجز دائم ({{ b.recurring_group_id }})
                </span>
                <span v-else class="rounded-full bg-slate-100 px-2.5 py-1 text-[10px] font-bold text-slate-600">مرة واحدة</span>
              </td>
              <td class="px-4 py-3 font-black">{{ statusLabel(b.status) }}</td>
              <td class="px-4 py-3">
                <div class="flex flex-wrap gap-1.5">
                  <button
                    v-if="b.status === 'pending'"
                    type="button"
                    class="rounded-lg bg-emerald-50 px-2.5 py-1 text-[11px] font-black text-emerald-700 hover:bg-emerald-100"
                    @click="updateStatus(b.id, 'confirm')"
                  >
                    تأكيد
                  </button>
                  <button
                    v-if="b.is_recurring && b.recurring_group_id"
                    type="button"
                    class="rounded-lg bg-violet-50 px-2.5 py-1 text-[11px] font-black text-violet-700 hover:bg-violet-100"
                    @click="renewGroup(b.recurring_group_id)"
                  >
                    تجديد شهر
                  </button>
                  <button
                    v-if="b.status !== 'cancelled'"
                    type="button"
                    class="rounded-lg bg-rose-50 px-2.5 py-1 text-[11px] font-black text-rose-700 hover:bg-rose-100"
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
      <div class="rounded-2xl border border-gray-100 bg-white p-5 space-y-4">
        <div class="flex items-center justify-between">
          <div>
            <h2 class="text-base font-black text-[#181A1F]">قائمة الملاعب والأسعار</h2>
            <p class="text-xs text-slate-400">أضف ملاعبك وحدد سعر الساعة وسعر الساعتين المتتاليتين لكل ملعب.</p>
          </div>
          <button
            type="button"
            class="inline-flex items-center gap-1.5 rounded-xl border border-emerald-200 bg-emerald-50 px-3 py-2 text-xs font-black text-emerald-700 hover:bg-emerald-100"
            @click="addStadium"
          >
            <Plus class="h-4 w-4" />
            <span>إضافة ملعب</span>
          </button>
        </div>

        <div class="space-y-3">
          <div
            v-for="(st, idx) in configForm.stadiums"
            :key="idx"
            class="grid gap-3 rounded-2xl border border-gray-200 p-4 sm:grid-cols-5 sm:items-end"
          >
            <div>
              <label class="mb-1 block text-[11px] font-extrabold text-slate-600">اسم الملعب</label>
              <input v-model="st.name" type="text" class="w-full rounded-xl border border-gray-200 px-3 py-2 text-xs font-bold" />
            </div>
            <div>
              <label class="mb-1 block text-[11px] font-extrabold text-slate-600">المقاس / النوع</label>
              <input v-model="st.size" type="text" placeholder="سداسي / ثماني" class="w-full rounded-xl border border-gray-200 px-3 py-2 text-xs font-bold" />
            </div>
            <div>
              <label class="mb-1 block text-[11px] font-extrabold text-slate-600">سعر الساعة</label>
              <input v-model.number="st.price_1h" type="number" min="0" class="w-full rounded-xl border border-gray-200 px-3 py-2 text-xs font-bold" />
            </div>
            <div>
              <label class="mb-1 block text-[11px] font-extrabold text-slate-600">سعر الساعتين</label>
              <input v-model.number="st.price_2h" type="number" min="0" class="w-full rounded-xl border border-gray-200 px-3 py-2 text-xs font-bold" />
            </div>
            <div class="flex items-center justify-between gap-2">
              <label class="inline-flex items-center gap-1.5 text-xs font-bold text-slate-700">
                <input v-model="st.is_active" type="checkbox" class="rounded text-emerald-600" />
                <span>مفعل</span>
              </label>
              <button
                v-if="configForm.stadiums.length > 1"
                type="button"
                class="rounded-lg p-2 text-rose-600 hover:bg-rose-50"
                @click="configForm.stadiums.splice(idx, 1)"
              >
                <Trash2 class="h-4 w-4" />
              </button>
            </div>
          </div>
        </div>
      </div>

      <!-- Weekly Hours -->
      <div class="rounded-2xl border border-gray-100 bg-white p-5 space-y-4">
        <div>
          <h2 class="text-base font-black text-[#181A1F]">ساعات العمل الأسبوعية (الأحد – السبت)</h2>
          <p class="text-xs text-slate-400">يقسم النظام كل يوم تلقائياً إلى سلوتات بالساعة بين وقت الفتح والإغلاق.</p>
        </div>

        <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
          <div
            v-for="day in weekDays"
            :key="day.key"
            class="rounded-2xl border border-gray-200 p-3.5 space-y-2.5"
          >
            <div class="flex items-center justify-between">
              <span class="text-xs font-black text-[#181A1F]">{{ day.label }}</span>
              <input v-model="configForm.weekly_schedule[day.key].enabled" type="checkbox" class="rounded text-emerald-600" />
            </div>
            <div v-if="configForm.weekly_schedule[day.key].enabled" class="grid grid-cols-2 gap-2">
              <div>
                <label class="mb-1 block text-[10px] font-bold text-slate-500">من الساعة</label>
                <select
                  v-model.number="configForm.weekly_schedule[day.key].open_hour"
                  class="w-full rounded-lg border border-gray-200 bg-white px-2 py-1.5 text-xs font-bold"
                >
                  <option v-for="h in openHourOptions" :key="h.val" :value="h.val">{{ h.label }}</option>
                </select>
              </div>
              <div>
                <label class="mb-1 block text-[10px] font-bold text-slate-500">إلى الساعة</label>
                <select
                  v-model.number="configForm.weekly_schedule[day.key].close_hour"
                  class="w-full rounded-lg border border-gray-200 bg-white px-2 py-1.5 text-xs font-bold"
                >
                  <option v-for="h in closeHourOptions" :key="h.val" :value="h.val">{{ h.label }}</option>
                </select>
              </div>
            </div>
            <div v-else class="text-[11px] font-bold text-slate-400">مغلق</div>
          </div>
        </div>
      </div>

      <!-- Deposit Config -->
      <div class="rounded-2xl border border-gray-100 bg-white p-5 space-y-4">
        <div class="flex items-center justify-between">
          <div>
            <h2 class="text-base font-black text-[#181A1F]">إعدادات العربون والتحويل</h2>
            <p class="text-xs text-slate-400">تظهر تلقائياً في بوابة الملعب وفي رسائل تأكيد البوت.</p>
          </div>
          <label class="inline-flex items-center gap-2 text-xs font-black text-[#181A1F]">
            <input v-model="configForm.deposit.enabled" type="checkbox" class="rounded text-emerald-600" />
            <span>تفعيل العربون</span>
          </label>
        </div>

        <div v-if="configForm.deposit.enabled" class="grid gap-4 sm:grid-cols-3">
          <div>
            <label class="mb-1 block text-xs font-bold text-slate-600">مبلغ العربون</label>
            <input v-model.number="configForm.deposit.amount" type="number" min="0" class="w-full rounded-xl border border-gray-200 px-3 py-2 text-xs font-bold" />
          </div>
          <div>
            <label class="mb-1 block text-xs font-bold text-slate-600">العملة</label>
            <input v-model="configForm.deposit.currency" type="text" class="w-full rounded-xl border border-gray-200 px-3 py-2 text-xs font-bold" />
          </div>
          <div>
            <label class="mb-1 block text-xs font-bold text-slate-600">تعليمات التحويل / رقم الحساب</label>
            <input v-model="configForm.deposit.instructions" type="text" class="w-full rounded-xl border border-gray-200 px-3 py-2 text-xs font-bold" />
          </div>
        </div>
      </div>

      <div class="flex justify-end">
        <button
          type="button"
          :disabled="savingConfig"
          class="inline-flex items-center gap-2 rounded-xl bg-[#10B981] px-6 py-3 text-sm font-black text-white shadow-xs transition hover:bg-[#059669] disabled:opacity-60"
          @click="saveConfig"
        >
          <Save class="h-4 w-4" />
          <span>{{ savingConfig ? 'جاري الحفظ...' : 'حفظ كافة الإعدادات' }}</span>
        </button>
      </div>
    </div>

    <!-- ==================== MODAL: NEW BOOKING ==================== -->
    <div v-if="newModalOpen" class="fixed inset-0 z-50 flex items-center justify-center bg-slate-950/60 p-4">
      <div class="w-full max-w-md rounded-3xl bg-white p-6 shadow-xl space-y-4">
        <div class="flex items-center justify-between">
          <h3 class="text-lg font-black text-[#181A1F]">تسجيل حجز ملعب</h3>
          <button type="button" class="text-slate-400 hover:text-slate-700" @click="newModalOpen = false">✕</button>
        </div>
        <form class="space-y-3" @submit.prevent="submitManualBooking">
          <div>
            <label class="mb-1 block text-xs font-bold text-slate-700">الملعب</label>
            <select v-model="newForm.stadium_name" class="w-full rounded-xl border border-gray-200 px-3 py-2 text-xs font-bold">
              <option v-for="st in configForm.stadiums" :key="st.name" :value="st.name">{{ st.name }}</option>
            </select>
          </div>
          <div class="grid grid-cols-2 gap-3">
            <div>
              <label class="mb-1 block text-xs font-bold text-slate-700">التاريخ</label>
              <input v-model="newForm.appointment_date" type="date" required class="w-full rounded-xl border border-gray-200 px-3 py-2 text-xs font-bold" />
            </div>
            <div>
              <label class="mb-1 block text-xs font-bold text-slate-700">ساعة البداية</label>
              <select v-model="newForm.appointment_time" class="w-full rounded-xl border border-gray-200 px-3 py-2 text-xs font-bold">
                <option v-for="h in openHourOptions" :key="h.val" :value="formatClock(h.val)">{{ h.label }}</option>
              </select>
            </div>
          </div>
          <div class="grid grid-cols-2 gap-3">
            <div>
              <label class="mb-1 block text-xs font-bold text-slate-700">المدة</label>
              <select v-model.number="newForm.duration_hours" class="w-full rounded-xl border border-gray-200 px-3 py-2 text-xs font-bold">
                <option :value="1">ساعة واحدة</option>
                <option :value="2">ساعتان متتاليتان</option>
              </select>
            </div>
            <div>
              <label class="mb-1 block text-xs font-bold text-slate-700">نوع الحجز</label>
              <select v-model.number="newForm.recurring_weeks" class="w-full rounded-xl border border-gray-200 px-3 py-2 text-xs font-bold">
                <option :value="1">مرة واحدة</option>
                <option :value="4">دائم شهري (4 أسابيع)</option>
                <option :value="8">دائم شهرين (8 أسابيع)</option>
              </select>
            </div>
          </div>
          <div class="grid grid-cols-2 gap-3">
            <div>
              <label class="mb-1 block text-xs font-bold text-slate-700">اسم العميل *</label>
              <input v-model="newForm.customer_name" type="text" required class="w-full rounded-xl border border-gray-200 px-3 py-2 text-xs font-bold" />
            </div>
            <div>
              <label class="mb-1 block text-xs font-bold text-slate-700">رقم الهاتف *</label>
              <input v-model="newForm.customer_phone" type="tel" required dir="ltr" class="w-full rounded-xl border border-gray-200 px-3 py-2 text-xs font-bold" />
            </div>
          </div>
          <button
            type="submit"
            :disabled="submittingNew"
            class="w-full rounded-xl bg-[#10B981] py-2.5 text-sm font-black text-white hover:bg-[#059669] disabled:opacity-60"
          >
            {{ submittingNew ? 'جاري الحفظ...' : 'تأكيد الحجز' }}
          </button>
        </form>
      </div>
    </div>

    <!-- ==================== MODAL: APPOINTMENT DETAIL ==================== -->
    <div v-if="detailApt" class="fixed inset-0 z-50 flex items-center justify-center bg-slate-950/60 p-4">
      <div class="w-full max-w-md rounded-3xl bg-white p-6 shadow-xl space-y-4">
        <div class="flex items-center justify-between">
          <h3 class="text-lg font-black text-[#181A1F]">تفاصيل الحجز #{{ detailApt.booking_code }}</h3>
          <button type="button" class="text-slate-400 hover:text-slate-700" @click="detailApt = null">✕</button>
        </div>
        <div class="space-y-2 rounded-2xl bg-slate-50 p-4 text-xs font-bold text-slate-700">
          <div>العميل: {{ detailApt.customer_name }} (<span dir="ltr">{{ detailApt.customer_phone }}</span>)</div>
          <div>البداية: {{ detailApt.start_time }} • المدة: {{ detailApt.duration_hours === 2 ? 'ساعتان متتاليتان' : 'ساعة واحدة' }}</div>
          <div v-if="detailApt.is_recurring">حجز دائم (مجموعة: {{ detailApt.recurring_group_id }})</div>
          <div>الحالة: {{ statusLabel(detailApt.status) }}</div>
        </div>
        <div class="flex flex-wrap gap-2">
          <button
            v-if="detailApt.status === 'pending'"
            type="button"
            class="rounded-xl bg-[#10B981] px-4 py-2 text-xs font-black text-white hover:bg-[#059669]"
            @click="updateStatus(detailApt.id, 'confirm'); detailApt = null"
          >
            تأكيد الحجز
          </button>
          <button
            v-if="detailApt.is_recurring && detailApt.recurring_group_id"
            type="button"
            class="rounded-xl bg-violet-600 px-4 py-2 text-xs font-black text-white hover:bg-violet-700"
            @click="renewGroup(detailApt.recurring_group_id); detailApt = null"
          >
            تجديد 4 أسابيع
          </button>
          <button
            type="button"
            class="rounded-xl bg-rose-50 px-4 py-2 text-xs font-black text-rose-700 hover:bg-rose-100"
            @click="updateStatus(detailApt.id, 'cancel'); detailApt = null"
          >
            إلغاء هذا الموعد
          </button>
          <button
            v-if="detailApt.is_recurring && detailApt.recurring_group_id"
            type="button"
            class="rounded-xl border border-rose-200 px-4 py-2 text-xs font-black text-rose-700 hover:bg-rose-50"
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
