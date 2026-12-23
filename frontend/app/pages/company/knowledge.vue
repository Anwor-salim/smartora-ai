<template>
  <div class="space-y-5">
    <!-- Header -->
    <div class="flex flex-col gap-4 md:flex-row md:items-center md:justify-between">
      <div>
        <h1 class="text-2xl font-black text-[#181A1F] sm:text-[28px]">
          {{ isStadium ? 'قاعدة المعرفة والملفات' : (isClinic ? 'قاعدة المعرفة والأطباء' : 'قاعدة المعرفة والأسعار') }}
        </h1>
        <p class="mt-1 text-xs font-medium text-slate-500 sm:text-sm">
          {{ isStadium
            ? 'ارفع ملفات PDF أو Excel بمعلومات إضافية للملاعب؛ ولإدارة الملاعب وساعات العمل اليومية استخدم قسم حجز الملاعب.'
            : (isClinic
              ? 'أضف أطباء العيادة وساعات دوامهم الصباحية والمسائية ليقرأها البوت مباشرة، أو ارفع ملفات PDF و Excel.'
              : 'ارفع ملفات Excel أو CSV أو PDF بالمنتجات أو الخدمات؛ ويعتمدها الذكاء الاصطناعي فوراً في الردود.') }}
        </p>
      </div>
      <div class="flex flex-wrap items-center gap-2 self-start">
        <NuxtLink
          v-if="isStadium"
          to="/company/stadiums"
          class="inline-flex items-center gap-2 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-2.5 text-xs font-black text-emerald-700 transition hover:bg-emerald-100 sm:text-sm"
        >
          <span>إدارة الملاعب والجدول اليومي</span>
        </NuxtLink>
        <button
          v-if="isClinic && !isStadium && activeTab === 'doctors'"
          type="button"
          :disabled="savingSchedule"
          class="inline-flex items-center gap-2 rounded-xl bg-[#10B981] px-4 py-2.5 text-xs font-black text-white shadow-xs transition hover:bg-[#059669] disabled:opacity-60 sm:text-sm"
          @click="saveClinicDoctors"
        >
          <Save class="h-4 w-4" />
          <span>{{ savingSchedule ? 'جاري الحفظ...' : 'حفظ جدول الأطباء' }}</span>
        </button>
        <button
          v-if="!isClinic || isStadium || activeTab === 'files'"
          type="button"
          class="inline-flex items-center gap-2 rounded-xl bg-[#10B981] px-4 py-2.5 text-xs font-black text-white shadow-xs transition hover:bg-[#059669] sm:text-sm"
          @click="uploadModalOpen = true"
        >
          <UploadCloud class="h-4 w-4" />
          <span>رفع ملف معرفة جديد</span>
        </button>
      </div>
    </div>

    <!-- Clinic Mode Top Switcher -->
    <div v-if="isClinic && !isStadium" class="rounded-2xl border border-gray-100 bg-white px-5 pt-3">
      <div class="flex items-center gap-6 overflow-x-auto text-xs font-bold sm:text-sm">
        <button
          type="button"
          class="flex shrink-0 items-center gap-2 border-b-2 pb-3 transition"
          :class="activeTab === 'doctors' ? 'border-[#10B981] text-[#181A1F]' : 'border-transparent text-slate-400 hover:text-slate-700'"
          @click="activeTab = 'doctors'"
        >
          <Stethoscope class="h-4 w-4" />
          <span>الأطباء ومواعيد دوامهم (صباح / مساء)</span>
          <span class="rounded-full bg-emerald-50 px-2 py-0.5 text-[11px] font-black text-emerald-700">
            {{ scheduleForm.doctors.length }} طبيب
          </span>
        </button>
        <button
          type="button"
          class="flex shrink-0 items-center gap-2 border-b-2 pb-3 transition"
          :class="activeTab === 'files' ? 'border-[#10B981] text-[#181A1F]' : 'border-transparent text-slate-400 hover:text-slate-700'"
          @click="activeTab = 'files'"
        >
          <FileSpreadsheet class="h-4 w-4" />
          <span>ملفات قاعدة المعرفة (PDF / Excel)</span>
          <span class="rounded-full bg-slate-100 px-2 py-0.5 text-[11px] font-extrabold text-slate-600">
            {{ documents.length }}
          </span>
        </button>
      </div>
    </div>

    <!-- ==================== CLINIC DOCTORS & SHIFT HOURS TAB ==================== -->
    <div v-if="isClinic && activeTab === 'doctors'" class="space-y-5">
      <div class="rounded-2xl border border-gray-100 bg-white p-5 space-y-5">
        <div class="flex flex-wrap items-center justify-between gap-3">
          <div class="flex items-center gap-2">
            <Stethoscope class="h-5 w-5 text-emerald-600" />
            <div>
              <h2 class="text-base font-black text-[#181A1F]">أطباء العيادة وفترة الدوام المحددة بالساعة</h2>
              <p class="text-xs text-slate-400">حدد الأطباء وأيامهم وفترة الدوام الصباحية والمسائية وساعات العمل ليقرأها البوت وينسّق الحجوزات عليها</p>
            </div>
          </div>
          <div class="flex flex-wrap items-center gap-2">
            <button
              type="button"
              class="inline-flex items-center gap-1.5 rounded-xl border border-emerald-200 bg-emerald-50 px-3 py-2 text-xs font-black text-emerald-800 transition hover:bg-emerald-100"
              @click="openScheduleImageModal"
            >
              <Sparkles class="h-3.5 w-3.5" />
              <span>استيراد الجدول من صورة (AI)</span>
            </button>
            <label class="inline-flex cursor-pointer items-center gap-2 rounded-xl border border-gray-200 px-3 py-2 text-xs font-extrabold">
              <input v-model="scheduleForm.enabled" type="checkbox" class="h-4 w-4 accent-[#10B981]" />
              <span>{{ scheduleForm.enabled ? 'مفعّل في البوت' : 'غير مفعّل' }}</span>
            </label>
          </div>
        </div>

        <div class="grid grid-cols-1 gap-3 rounded-2xl bg-slate-50/70 p-4 sm:grid-cols-7">
          <div>
            <label class="mb-1 block text-xs font-extrabold text-slate-700">السعة الافتراضية</label>
            <input v-model.number="scheduleForm.default_slot_capacity" type="number" min="1" max="500" class="w-full rounded-xl border border-gray-200 bg-white px-3 py-2 text-sm font-bold focus:border-[#10B981] focus:outline-none" />
          </div>
          <div>
            <label class="mb-1 block text-xs font-extrabold text-slate-700">بدء الدور</label>
            <input v-model.number="scheduleForm.default_queue_start_from" type="number" min="1" max="500" placeholder="1" class="w-full rounded-xl border border-gray-200 bg-white px-3 py-2 text-sm font-bold focus:border-[#10B981] focus:outline-none" />
          </div>
          <div>
            <label class="mb-1 block text-xs font-extrabold text-rose-700" title="قبل بداية مناوبة الطبيب بكم ساعة يختفي زر الاعتذار">مهلة الاعتذار (س)</label>
            <input v-model.number="scheduleForm.absence_cutoff_hours" type="number" min="0.5" max="24" step="0.5" placeholder="3" class="w-full rounded-xl border border-rose-200 bg-rose-50/40 px-3 py-2 text-sm font-black text-rose-800 focus:border-[#10B981] focus:bg-white focus:outline-none" />
          </div>
          <div>
            <label class="mb-1 block text-xs font-extrabold text-slate-700">بداية الصباح</label>
            <input v-model="scheduleForm.shifts.morning.default_time" type="time" class="w-full rounded-xl border border-gray-200 bg-white px-3 py-2 text-sm font-bold focus:border-[#10B981] focus:outline-none" />
          </div>
          <div>
            <label class="mb-1 block text-xs font-extrabold text-slate-700">نهاية الصباح</label>
            <input v-model="scheduleForm.shifts.morning.end_time" type="time" class="w-full rounded-xl border border-gray-200 bg-white px-3 py-2 text-sm font-bold focus:border-[#10B981] focus:outline-none" />
          </div>
          <div>
            <label class="mb-1 block text-xs font-extrabold text-slate-700">بداية المساء</label>
            <input v-model="scheduleForm.shifts.evening.default_time" type="time" class="w-full rounded-xl border border-gray-200 bg-white px-3 py-2 text-sm font-bold focus:border-[#10B981] focus:outline-none" />
          </div>
          <div>
            <label class="mb-1 block text-xs font-extrabold text-slate-700">نهاية المساء</label>
            <input v-model="scheduleForm.shifts.evening.end_time" type="time" class="w-full rounded-xl border border-gray-200 bg-white px-3 py-2 text-sm font-bold focus:border-[#10B981] focus:outline-none" />
          </div>
        </div>

        <div class="flex flex-wrap items-center justify-between gap-2">
          <div class="flex items-center gap-2 text-xs text-slate-500">
            <Clock class="h-4 w-4 text-emerald-600" />
            <span>لضبط أوقات فتح التسجيل المرنة لكل طبيب انتقل بعد الحفظ إلى</span>
            <NuxtLink to="/company/appointments" class="font-black text-emerald-700 underline hover:text-emerald-800">
              الحجوزات والمواعيد
            </NuxtLink>
          </div>
          <button
            type="button"
            class="inline-flex items-center gap-1.5 rounded-xl border border-gray-200 bg-white px-3.5 py-2 text-xs font-extrabold text-slate-700 hover:bg-slate-50"
            @click="addClinicDoctor"
          >
            <Plus class="h-4 w-4 text-emerald-600" />
            <span>إضافة طبيب جديد</span>
          </button>
        </div>

        <div v-if="!scheduleForm.doctors.length" class="rounded-2xl border border-dashed border-gray-200 p-10 text-center">
          <Stethoscope class="mx-auto h-9 w-9 text-slate-300" />
          <p class="mt-2 text-sm font-black text-[#181A1F]">لم تتم إضافة أي طبيب بعد</p>
          <p class="mt-1 text-xs text-slate-400">اضغط «إضافة طبيب جديد» لإدخال الأطباء ومواعيدهم الصباحية والمسائية بالساعة.</p>
        </div>

        <div v-else class="space-y-4">
          <div
            v-for="(doc, dIdx) in scheduleForm.doctors"
            :key="doc.id || dIdx"
            class="rounded-2xl border border-gray-200 bg-slate-50/40 p-4 space-y-3"
          >
            <div class="flex flex-wrap items-center gap-2">
              <input
                v-model="doc.name"
                type="text"
                placeholder="اسم الطبيب (مثال: د. سعيد وحدين)"
                class="flex-1 min-w-[200px] rounded-xl border border-gray-200 bg-white px-3.5 py-2 text-xs font-black text-[#181A1F] focus:border-[#10B981] focus:outline-none sm:text-sm"
              />
              <input
                v-model="doc.specialty"
                type="text"
                placeholder="التخصص / العيادة (مثال: قلب / أطفال)"
                class="w-48 rounded-xl border border-gray-200 bg-white px-3 py-2 text-xs font-bold text-slate-700 focus:border-[#10B981] focus:outline-none sm:text-sm"
              />
              <input
                v-model.number="doc.entry_fee"
                type="number"
                min="0"
                step="0.01"
                placeholder="رسوم الدخولية"
                class="w-32 rounded-xl border border-gray-200 bg-white px-3 py-2 text-xs font-bold text-emerald-700 focus:border-[#10B981] focus:outline-none sm:text-sm"
              />
              <input
                v-model.number="doc.queue_start_from"
                type="number"
                min="1"
                max="500"
                :placeholder="`بدء الدور (${scheduleForm.default_queue_start_from || 1})`"
                title="رقم الدور الذي يبدأ منه التسجيل العام عند هذا الدكتور"
                class="w-36 rounded-xl border border-gray-200 bg-white px-3 py-2 text-xs font-bold text-slate-700 focus:border-[#10B981] focus:outline-none sm:text-sm"
              />
              <label class="inline-flex cursor-pointer items-center gap-1.5 rounded-xl border border-gray-200 bg-white px-3 py-2 text-xs font-extrabold text-slate-600">
                <input v-model="doc.active" type="checkbox" class="h-4 w-4 accent-[#10B981]" />
                <span>نشط</span>
              </label>
              <button
                type="button"
                class="rounded-xl p-2 text-rose-600 hover:bg-rose-50"
                title="حذف الطبيب"
                @click="removeClinicDoctor(dIdx)"
              >
                <Trash2 class="h-4 w-4" />
              </button>
            </div>

            <!-- Doctor Login Credentials (Email + Password for Doctor Portal) -->
            <div class="rounded-xl border border-emerald-200/70 bg-emerald-50/35 p-3 space-y-2">
              <div class="flex flex-wrap items-center justify-between gap-2">
                <span class="text-[11px] font-black text-emerald-900">🔐 حساب دخول الطبيب للوحة الاعتذار (بريد إلكتروني + كلمة مرور)</span>
                <span
                  v-if="doc.has_account"
                  class="rounded-full bg-emerald-100 px-2 py-0.5 text-[10px] font-black text-emerald-800"
                >
                  حساب مفعّل ✓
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
                  :placeholder="`مهلة مخصصة (الافتراضي ${scheduleForm.absence_cutoff_hours || 3} س)`"
                  class="rounded-xl border border-gray-200 bg-white px-3 py-1.5 text-xs font-bold text-slate-700 focus:border-[#10B981] focus:outline-none"
                />
              </div>
            </div>

            <div class="grid grid-cols-1 gap-2 sm:grid-cols-2 lg:grid-cols-7">
              <div
                v-for="day in weekDaysList"
                :key="day.key"
                class="rounded-xl border border-gray-200 bg-white p-2.5 space-y-2"
              >
                <p class="text-center text-xs font-black text-slate-700">{{ day.label }}</p>
                <div v-for="sh in (['morning', 'evening'] as const)" :key="sh" class="space-y-1">
                  <div class="flex items-center gap-1">
                    <button
                      type="button"
                      class="flex-1 rounded-lg px-2 py-1 text-[11px] font-black transition"
                      :class="hasSlot(doc, day.key, sh)
                        ? (sh === 'morning' ? 'bg-sky-600 text-white' : 'bg-indigo-600 text-white')
                        : 'bg-slate-100 text-slate-400 hover:bg-slate-200'"
                      @click="toggleDoctorShift(doc, day.key, sh)"
                    >
                      {{ sh === 'morning' ? 'صباح' : 'مساء' }}
                    </button>
                    <input
                      v-if="hasSlot(doc, day.key, sh)"
                      :value="getSlotVal(doc, day.key, sh, 'capacity')"
                      type="number"
                      min="1"
                      max="500"
                      :placeholder="String(scheduleForm.default_slot_capacity || 15)"
                      class="w-12 rounded-lg border border-gray-200 px-1 py-1 text-center text-[10px] font-black text-slate-700 focus:border-[#10B981] focus:outline-none"
                      title="السعة"
                      @input="setSlotCap(doc, day.key, sh, ($event.target as HTMLInputElement).value)"
                    />
                  </div>
                  <div v-if="hasSlot(doc, day.key, sh)" class="grid grid-cols-2 gap-1">
                    <input
                      :value="getSlotVal(doc, day.key, sh, 'start_time') || scheduleForm.shifts[sh].default_time"
                      type="time"
                      class="w-full rounded-md border border-gray-200 px-1 py-0.5 text-[10px] font-bold text-slate-600"
                      title="من الساعة"
                      @input="setSlotTime(doc, day.key, sh, 'start_time', ($event.target as HTMLInputElement).value)"
                    />
                    <input
                      :value="getSlotVal(doc, day.key, sh, 'end_time') || scheduleForm.shifts[sh].end_time"
                      type="time"
                      class="w-full rounded-md border border-gray-200 px-1 py-0.5 text-[10px] font-bold text-slate-600"
                      title="إلى الساعة"
                      @input="setSlotTime(doc, day.key, sh, 'end_time', ($event.target as HTMLInputElement).value)"
                    />
                  </div>
                </div>
              </div>
            </div>
          </div>
        </div>
      </div>
    </div>

    <!-- ==================== FILES VIEW ==================== -->
    <template v-else>

    <!-- Filter & Tabs Card -->
    <div class="rounded-2xl border border-gray-100 bg-white p-4 sm:p-5">
      <div class="flex flex-col-reverse gap-3 lg:flex-row lg:items-center lg:justify-between">
        <div class="relative w-full lg:max-w-md">
          <Search class="pointer-events-none absolute top-1/2 right-3.5 h-4 w-4 -translate-y-1/2 text-slate-400" />
          <input
            v-model="search"
            type="text"
            placeholder="ابحث باسم الملف..."
            class="w-full rounded-xl border border-gray-200 bg-slate-50/50 py-2.5 pr-10 pl-4 text-xs font-medium focus:border-[#10B981] focus:bg-white focus:outline-none sm:text-sm"
            @input="debouncedLoad"
          />
        </div>

        <div class="flex items-center gap-5 overflow-x-auto pb-1 lg:pb-0">
          <button
            v-for="tab in typeTabs"
            :key="tab.key"
            type="button"
            class="shrink-0 border-b-2 pb-2 text-xs font-extrabold transition sm:text-sm"
            :class="fileType === tab.key
              ? 'border-[#10B981] text-[#181A1F]'
              : 'border-transparent text-slate-400 hover:text-slate-700'"
            @click="fileType = tab.key; loadDocuments()"
          >
            {{ tab.label }}
          </button>
        </div>
      </div>
    </div>

    <!-- Table -->
    <div class="overflow-hidden rounded-2xl border border-gray-100 bg-white">
      <div v-if="loading" class="p-8 text-center text-sm font-bold text-slate-400">جاري تحميل الملفات...</div>
      <div v-else-if="!documents.length" class="p-12 text-center">
        <FileSpreadsheet class="mx-auto h-10 w-10 text-slate-300" />
        <p class="mt-3 text-sm font-extrabold text-[#181A1F]">لا توجد ملفات معرفة مرفوعة بعد</p>
        <p class="mt-1 text-xs text-slate-400">ابدأ برفع ملف Excel أو PDF ليتمكن البوت من الإجابة بدقة.</p>
      </div>

      <template v-else>
        <div class="hidden overflow-x-auto md:block">
          <table class="w-full text-start text-sm">
            <thead class="border-b border-gray-100 bg-slate-50/70 text-xs font-extrabold text-slate-500">
              <tr>
                <th class="px-4 py-3.5 text-start">الملف</th>
                <th class="px-4 py-3.5 text-start">النوع</th>
                <th class="px-4 py-3.5 text-center">الأصناف</th>
                <th class="px-4 py-3.5 text-start">الحالة</th>
                <th class="px-4 py-3.5 text-start">تاريخ الرفع</th>
                <th class="px-4 py-3.5 text-end">إجراءات</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
              <tr v-for="d in documents" :key="d.id" class="transition hover:bg-slate-50/60">
                <td class="px-4 py-3.5">
                  <p class="font-bold text-[#181A1F]">{{ d.title }}</p>
                  <p class="text-xs text-slate-400">{{ d.file_name }} · {{ d.formatted_size }}</p>
                </td>
                <td class="px-4 py-3.5">
                  <UiStatusBadge :label="(d.file_type || 'FILE').toUpperCase()" :tone="d.file_type === 'pdf' ? 'rose' : 'emerald'" />
                </td>
                <td class="px-4 py-3.5 text-center">
                  <span class="rounded-lg bg-emerald-50 px-2.5 py-0.5 text-xs font-black text-emerald-700">{{ d.total_items }} صنف</span>
                </td>
                <td class="px-4 py-3.5">
                  <UiStatusBadge :label="d.status === 'ready' ? 'جاهز' : d.status === 'error' ? 'خطأ' : 'قيد المعالجة'" :tone="d.status === 'ready' ? 'emerald' : d.status === 'error' ? 'rose' : 'amber'" dot />
                </td>
                <td class="px-4 py-3.5 text-xs text-slate-500">{{ d.created_at_human || d.created_at }}</td>
                <td class="px-4 py-3.5">
                  <div class="flex items-center justify-end gap-1.5">
                    <button
                      type="button"
                      class="inline-flex items-center gap-1 rounded-lg border border-gray-200 px-2.5 py-1.5 text-xs font-bold text-slate-700 hover:bg-slate-50"
                      @click="openPreview(d)"
                    >
                      <Eye class="h-3.5 w-3.5" />
                      <span>معاينة</span>
                    </button>
                    <button
                      type="button"
                      class="rounded-lg bg-emerald-50 p-1.5 text-emerald-700 hover:bg-emerald-100"
                      title="إعادة التحليل"
                      @click="reparseDoc(d)"
                    >
                      <RefreshCw class="h-3.5 w-3.5" />
                    </button>
                    <button
                      type="button"
                      class="rounded-lg bg-rose-50 p-1.5 text-rose-600 hover:bg-rose-100"
                      title="حذف الملف"
                      @click="deleteDoc(d)"
                    >
                      <Trash2 class="h-3.5 w-3.5" />
                    </button>
                  </div>
                </td>
              </tr>
            </tbody>
          </table>
        </div>

        <!-- Mobile Cards -->
        <div class="divide-y divide-gray-100 md:hidden">
          <div v-for="d in documents" :key="d.id" class="space-y-3 p-4">
            <div class="flex items-start justify-between gap-2">
              <div>
                <p class="text-sm font-black text-[#181A1F]">{{ d.title }}</p>
                <p class="text-xs text-slate-400">{{ d.file_name }} · {{ d.formatted_size }}</p>
              </div>
              <UiStatusBadge :label="(d.file_type || 'FILE').toUpperCase()" :tone="d.file_type === 'pdf' ? 'rose' : 'emerald'" />
            </div>
            <div class="flex items-center justify-between text-xs">
              <span class="font-bold text-emerald-700">{{ d.total_items }} صنف</span>
              <div class="flex items-center gap-2">
                <button type="button" class="rounded-lg border border-gray-200 px-2.5 py-1 font-bold" @click="openPreview(d)">معاينة</button>
                <button type="button" class="rounded-lg bg-rose-50 px-2.5 py-1 font-bold text-rose-600" @click="deleteDoc(d)">حذف</button>
              </div>
            </div>
          </div>
        </div>
      </template>
    </div>

    <!-- Upload Modal -->
    <UiModalDialog
      v-model="uploadModalOpen"
      title="رفع ملف معرفة جديد"
      subtitle="يدعم صيغ .xlsx و .xls و .csv و .pdf و .txt (حتى 50 ميجابايت)"
      size="md"
    >
      <form class="space-y-4" @submit.prevent="submitUpload">
        <div>
          <label class="mb-1.5 block text-xs font-extrabold text-slate-700">عنوان / وصف الملف</label>
          <input
            v-model="uploadForm.title"
            type="text"
            placeholder="مثال: دليل العيادات والأسعار 2026"
            class="w-full rounded-xl border border-gray-200 px-3.5 py-2.5 text-sm focus:border-[#10B981] focus:outline-none"
          />
        </div>

        <div>
          <label class="mb-1.5 block text-xs font-extrabold text-slate-700">اختر الملف *</label>
          <label class="flex cursor-pointer flex-col items-center justify-center rounded-2xl border-2 border-dashed border-gray-200 bg-slate-50/70 p-6 text-center transition hover:border-[#10B981]">
            <UploadCloud class="h-8 w-8 text-emerald-500" />
            <p class="mt-2 text-xs font-extrabold text-[#181A1F]">
              {{ uploadForm.file ? uploadForm.file.name : 'انقر لاختيار ملف Excel أو PDF أو CSV' }}
            </p>
            <input type="file" accept=".xlsx,.xls,.csv,.pdf,.txt" class="hidden" @change="onFileSelect" />
          </label>
        </div>

        <div class="flex justify-end gap-2 pt-2">
          <button type="button" class="rounded-xl border border-gray-200 px-4 py-2 text-xs font-bold text-slate-600" @click="uploadModalOpen = false">
            إلغاء
          </button>
          <button
            type="submit"
            :disabled="uploading || !uploadForm.file"
            class="rounded-xl bg-[#10B981] px-5 py-2 text-xs font-black text-white hover:bg-[#059669] disabled:opacity-60"
          >
            {{ uploading ? 'جاري التحليل والرفع...' : 'رفع ومعالجة الآن' }}
          </button>
        </div>
      </form>
    </UiModalDialog>

    <!-- Preview Modal -->
    <UiModalDialog
      v-model="previewOpen"
      :title="`المحتوى المستخرج من: ${previewDoc?.title || ''}`"
      :subtitle="`${previewDoc?.total_items || 0} صنف مستخرج`"
      size="xl"
    >
      <div v-if="previewDoc" class="space-y-4">
        <div v-if="previewDoc.preview_data?.length" class="overflow-x-auto rounded-xl border border-gray-100">
          <table class="w-full text-start text-xs">
            <thead class="bg-slate-50 font-extrabold text-slate-500">
              <tr>
                <th v-for="col in previewColumns" :key="col" class="px-3 py-2.5 text-start">{{ col }}</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
              <tr v-for="(row, idx) in previewDoc.preview_data" :key="idx">
                <td v-for="col in previewColumns" :key="col" class="px-3 py-2 text-slate-700">{{ row[col] ?? '—' }}</td>
              </tr>
            </tbody>
          </table>
        </div>

        <div v-if="previewDoc.extracted_text">
          <p class="mb-1.5 text-xs font-extrabold text-slate-500">النص الخام المستخرج (Context Snippet):</p>
          <pre class="max-h-56 overflow-y-auto whitespace-pre-wrap rounded-xl border border-gray-100 bg-slate-50 p-3 text-xs text-slate-700">{{ previewDoc.extracted_text }}</pre>
        </div>
      </div>
    </UiModalDialog>
    </template>

    <!-- AI Schedule From Images Modal -->
    <div
      v-if="scheduleImgModalOpen"
      class="fixed inset-0 z-50 flex items-center justify-center bg-slate-950/50 p-4 backdrop-blur-xs"
      @click.self="scheduleImgModalOpen = false"
    >
      <div class="w-full max-w-md rounded-3xl bg-white p-6 shadow-xl">
        <div class="mb-4 border-b border-gray-100 pb-3">
          <h3 class="text-base font-black text-[#181A1F]">استيراد جدول الأطباء من صورة</h3>
          <p class="mt-0.5 text-xs font-medium text-slate-500">
            ارفع صورة أو عدة صور لجدول الدوام (حتى 5 صور) وسيقوم الذكاء الاصطناعي بتعبئة الأطباء والأيام تلقائياً.
          </p>
        </div>

        <form class="space-y-4" @submit.prevent="submitScheduleImages">
          <!-- Visual Example Guide -->
          <div class="rounded-2xl border border-sky-100 bg-sky-50/70 p-3 text-[11px] text-slate-700 space-y-2">
            <div class="font-black text-sky-900">مثال توضيحي لشكل الجدول المدعوم:</div>
            <div class="overflow-hidden rounded-xl border border-sky-200 bg-white">
              <table class="w-full text-right text-[10px]">
                <thead class="bg-sky-50 font-black text-sky-900">
                  <tr>
                    <th class="px-2 py-1">الطبيب</th>
                    <th class="px-2 py-1">التخصص</th>
                    <th class="px-2 py-1">الأيام</th>
                    <th class="px-2 py-1">الفترة</th>
                  </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                  <tr>
                    <td class="px-2 py-1 font-bold">د. سعيد وحدين</td>
                    <td class="px-2 py-1">قلب أطفال</td>
                    <td class="px-2 py-1">السبت - الأربعاء</td>
                    <td class="px-2 py-1">صباحاً (8-12)</td>
                  </tr>
                  <tr>
                    <td class="px-2 py-1 font-bold">د. طيب بافضل</td>
                    <td class="px-2 py-1">قلب كبار</td>
                    <td class="px-2 py-1">الأحد - الثلاثاء</td>
                    <td class="px-2 py-1">مساءً (4-8)</td>
                  </tr>
                </tbody>
              </table>
            </div>
            <p class="text-[10px] text-slate-600">
              • يدعم الصور الواضحة (جداول إكسل، بروشور العيادة، أو قائمة مكتوبة بالعربية/الإنجليزية).
            </p>
          </div>

          <div>
            <label class="mb-1.5 block text-xs font-extrabold text-slate-700">صور جدول الدوام *</label>
            <input
              type="file"
              accept="image/*"
              multiple
              required
              class="w-full rounded-xl border border-gray-200 bg-slate-50 px-3 py-2 text-xs"
              @change="onScheduleImagesChange"
            />
            <p v-if="scheduleImgFiles.length" class="mt-1 text-[11px] font-bold text-emerald-700">
              تم اختيار {{ scheduleImgFiles.length }} صورة
            </p>
          </div>

          <div>
            <label class="mb-1.5 block text-xs font-extrabold text-slate-700">طريقة الاستيراد</label>
            <select
              v-model="scheduleImgMode"
              class="w-full rounded-xl border border-gray-200 bg-white px-3 py-2 text-xs font-bold outline-none focus:border-emerald-500"
            >
              <option value="merge">إضافة إلى الأطباء الحاليين</option>
              <option value="replace">استبدال الجدول الحالي بالكامل</option>
            </select>
          </div>

          <p v-if="scheduleImgError" class="rounded-xl bg-red-50 px-3 py-2 text-xs font-bold text-red-600">
            {{ scheduleImgError }}
          </p>

          <div class="flex justify-end gap-2 border-t border-gray-100 pt-3">
            <button
              type="button"
              class="rounded-xl border border-gray-200 px-4 py-2 text-xs font-bold text-slate-600 hover:bg-slate-50"
              @click="scheduleImgModalOpen = false"
            >
              إلغاء
            </button>
            <button
              type="submit"
              :disabled="extractingSchedule || !scheduleImgFiles.length"
              class="rounded-xl bg-[#10B981] px-5 py-2 text-xs font-black text-white shadow-xs transition hover:bg-[#059669] disabled:opacity-50"
            >
              {{ extractingSchedule ? 'جاري التحليل...' : 'استخراج الجدول' }}
            </button>
          </div>
        </form>
      </div>
    </div>
  </div>
</template>

<script setup lang="ts">
import { UploadCloud, Search, FileSpreadsheet, Eye, RefreshCw, Trash2, Stethoscope, Clock, Plus, Save, Sparkles } from 'lucide-vue-next'

definePageMeta({
  layout: 'company',
  middleware: 'auth',
})

const { request, extractErrorMessage } = useApi()
const toast = useToast()

const { activeCompany } = useAuth()
const isStadium = computed(() => activeCompany.value?.industry_type === 'stadium')

const loading = ref(true)
const uploading = ref(false)
const savingSchedule = ref(false)
const isClinic = ref(false)
const activeTab = ref<'doctors' | 'files'>('files')
const heartCenterTpl = ref<any>(null)
const documents = ref<any[]>([])
const fileType = ref('all')
const search = ref('')

const weekDaysList = [
  { key: 'sat', label: 'السبت' },
  { key: 'sun', label: 'الأحد' },
  { key: 'mon', label: 'الإثنين' },
  { key: 'tue', label: 'الثلاثاء' },
  { key: 'wed', label: 'الأربعاء' },
  { key: 'thu', label: 'الخميس' },
  { key: 'fri', label: 'الجمعة' },
]

const scheduleForm = ref({
  enabled: true,
  default_slot_capacity: 15,
  default_queue_start_from: 1,
  absence_cutoff_hours: 3,
  shifts: {
    morning: { label: 'الفترة الصباحية', default_time: '08:00', end_time: '12:00' },
    evening: { label: 'الفترة المسائية', default_time: '16:00', end_time: '20:00' },
  },
  doctors: [] as any[],
})

const uploadModalOpen = ref(false)
const uploadForm = ref<{ title: string; file: File | null }>({ title: '', file: null })

const previewOpen = ref(false)
const previewDoc = ref<any>(null)

const typeTabs = [
  { key: 'all', label: 'الكل' },
  { key: 'pdf', label: 'PDF' },
  { key: 'excel', label: 'Excel' },
  { key: 'csv', label: 'CSV' },
]

const previewColumns = computed(() => {
  const first = previewDoc.value?.preview_data?.[0]
  return first ? Object.keys(first) : []
})

let timer: ReturnType<typeof setTimeout> | null = null
const debouncedLoad = () => {
  if (timer) clearTimeout(timer)
  timer = setTimeout(loadDocuments, 300)
}

const loadDocuments = async () => {
  loading.value = true
  try {
    const params = new URLSearchParams()
    if (fileType.value !== 'all') params.set('file_type', fileType.value)
    if (search.value.trim()) params.set('search', search.value.trim())
    const res = await request<any>(`/company/documents?${params.toString()}`)
    documents.value = res.documents || []
  } catch (err: any) {
    toast.error('تعذر تحميل الملفات', extractErrorMessage(err))
  } finally {
    loading.value = false
  }
}

const onFileSelect = (e: Event) => {
  const input = e.target as HTMLInputElement
  const f = input.files?.[0] || null
  uploadForm.value.file = f
  if (f && !uploadForm.value.title) {
    uploadForm.value.title = f.name.replace(/\.[^.]+$/, '')
  }
}

const submitUpload = async () => {
  if (!uploadForm.value.file) return
  uploading.value = true
  try {
    const fd = new FormData()
    fd.append('file', uploadForm.value.file)
    if (uploadForm.value.title.trim()) {
      fd.append('title', uploadForm.value.title.trim())
    }
    const res = await request<any>('/company/documents/upload', { method: 'POST', body: fd })
    toast.success('تم رفع الملف بنجاح', res.message)
    uploadModalOpen.value = false
    uploadForm.value = { title: '', file: null }
    await loadDocuments()
  } catch (err: any) {
    toast.error('فشلت معالجة الملف', extractErrorMessage(err))
  } finally {
    uploading.value = false
  }
}

const openPreview = (doc: any) => {
  previewDoc.value = doc
  previewOpen.value = true
}

const reparseDoc = async (doc: any) => {
  try {
    const res = await request<any>(`/company/documents/${doc.id}/reparse`, { method: 'POST' })
    toast.success(res.message)
    await loadDocuments()
  } catch (err: any) {
    toast.error('فشل التحليل', extractErrorMessage(err))
  }
}

const deleteDoc = async (doc: any) => {
  if (!confirm(`هل أنت متأكد من حذف الملف "${doc.title}"؟ سيتم حذفه نهائياً وتحديث ذاكرة البوت.`)) return
  try {
    const res = await request<any>(`/company/documents/${doc.id}`, { method: 'DELETE' })
    toast.success(res.message)
    documents.value = documents.value.filter(d => d.id !== doc.id)
  } catch (err: any) {
    toast.error('تعذر الحذف', extractErrorMessage(err))
  }
}

const loadClinicDoctors = async () => {
  if (isStadium.value) {
    isClinic.value = false
    activeTab.value = 'files'
    return
  }
  try {
    const res = await request<any>('/company/clinic-doctors')
    isClinic.value = Boolean(res.is_clinic) && !isStadium.value
    if (isClinic.value) {
      activeTab.value = 'doctors'
    }
    heartCenterTpl.value = res.heart_center_template || null
    if (res.schedule) {
      scheduleForm.value = {
        enabled: res.schedule.enabled !== undefined ? Boolean(res.schedule.enabled) : true,
        default_slot_capacity: Number(res.schedule.default_slot_capacity || 15),
        default_queue_start_from: Number(res.schedule.default_queue_start_from || 1),
        absence_cutoff_hours: Number(res.schedule.absence_cutoff_hours || 3),
        shifts: {
          morning: {
            label: res.schedule.shifts?.morning?.label || 'الفترة الصباحية',
            default_time: res.schedule.shifts?.morning?.default_time || '08:00',
            end_time: res.schedule.shifts?.morning?.end_time || '12:00',
          },
          evening: {
            label: res.schedule.shifts?.evening?.label || 'الفترة المسائية',
            default_time: res.schedule.shifts?.evening?.default_time || '16:00',
            end_time: res.schedule.shifts?.evening?.end_time || '20:00',
          },
        },
        doctors: Array.isArray(res.schedule.doctors)
          ? JSON.parse(JSON.stringify(res.schedule.doctors)).map((d: any) => ({
              ...d,
              account_email: d.account_email || '',
              account_password: '',
              has_account: Boolean(d.has_account),
              absence_cutoff_hours: d.absence_cutoff_hours ?? null,
            }))
          : [],
      }
    }
  } catch {
    // ignore if non-clinic or offline
  }
}

const applyHeartCenterDoctors = () => {
  if (!heartCenterTpl.value?.schedule) return
  scheduleForm.value = JSON.parse(JSON.stringify(heartCenterTpl.value.schedule))
  toast.success('تم تعبئة جدول الـ 11 طبيباً — اضغط «حفظ جدول الأطباء» لتأكيد الحفظ')
}

const addClinicDoctor = () => {
  scheduleForm.value.enabled = true
  scheduleForm.value.doctors.push({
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
      timezone: 'Asia/Aden',
      manual_override: 'auto',
      closed_message: '',
    },
    slots: {},
  })
}

const removeClinicDoctor = (idx: number) => {
  scheduleForm.value.doctors.splice(idx, 1)
}

const hasSlot = (doc: any, dayKey: string, shift: 'morning' | 'evening'): boolean => {
  return Boolean(doc?.slots?.[dayKey]?.[shift]?.enabled)
}

const toggleDoctorShift = (doc: any, dayKey: string, shift: 'morning' | 'evening') => {
  if (!doc.slots) doc.slots = {}
  if (!doc.slots[dayKey]) doc.slots[dayKey] = {}
  if (doc.slots[dayKey][shift]?.enabled) {
    delete doc.slots[dayKey][shift]
  } else {
    doc.slots[dayKey][shift] = {
      enabled: true,
      capacity: null,
      start_time: scheduleForm.value.shifts[shift].default_time,
      end_time: scheduleForm.value.shifts[shift].end_time,
    }
  }
}

const getSlotVal = (doc: any, dayKey: string, shift: 'morning' | 'evening', field: string): string => {
  const v = doc?.slots?.[dayKey]?.[shift]?.[field]
  return v !== null && v !== undefined ? String(v) : ''
}

const setSlotCap = (doc: any, dayKey: string, shift: 'morning' | 'evening', raw: string) => {
  if (!doc.slots?.[dayKey]?.[shift]) return
  const n = Number(raw)
  doc.slots[dayKey][shift].capacity = Number.isFinite(n) && n > 0 ? Math.min(500, Math.round(n)) : null
}

const setSlotTime = (doc: any, dayKey: string, shift: 'morning' | 'evening', field: 'start_time' | 'end_time', raw: string) => {
  if (!doc.slots?.[dayKey]?.[shift]) return
  doc.slots[dayKey][shift][field] = raw || null
}

const saveClinicDoctors = async () => {
  savingSchedule.value = true
  try {
    const res = await request<any>('/company/clinic-doctors', {
      method: 'PUT',
      body: { schedule: scheduleForm.value },
    })
    toast.success(res.message)
    await loadClinicDoctors()
  } catch (err: any) {
    toast.error('تعذر حفظ جدول الأطباء', extractErrorMessage(err))
  } finally {
    savingSchedule.value = false
  }
}

onMounted(() => {
  loadDocuments()
  loadClinicDoctors()
})

// AI Schedule From Images
const scheduleImgModalOpen = ref(false)
const extractingSchedule = ref(false)
const scheduleImgError = ref('')
const scheduleImgFiles = ref<File[]>([])
const scheduleImgMode = ref<'merge' | 'replace'>('merge')

function openScheduleImageModal() {
  scheduleImgError.value = ''
  scheduleImgFiles.value = []
  scheduleImgModalOpen.value = true
}

function onScheduleImagesChange(e: Event) {
  const input = e.target as HTMLInputElement
  scheduleImgFiles.value = Array.from(input.files || []).slice(0, 5)
}

async function submitScheduleImages() {
  if (!scheduleImgFiles.value.length) return
  scheduleImgError.value = ''
  extractingSchedule.value = true
  try {
    const fd = new FormData()
    for (const file of scheduleImgFiles.value) {
      fd.append('images[]', file)
    }
    const res = await request<any>('/company/knowledge/extract-schedule-images', {
      method: 'POST',
      body: fd,
    })
    const extracted = Array.isArray(res?.doctors) ? res.doctors : []
    if (!extracted.length) {
      scheduleImgError.value = 'لم يتم العثور على أطباء في الصور المرفقة.'
      return
    }
    if (scheduleImgMode.value === 'replace') {
      scheduleForm.doctors = extracted
    } else {
      scheduleForm.doctors = [...scheduleForm.doctors, ...extracted]
    }
    scheduleForm.enabled = true
    scheduleImgModalOpen.value = false
    toast.success('تم استخراج الجدول بنجاح', 'راجع الأطباء ثم اضغط حفظ جدول الأطباء.')
  } catch (err: any) {
    scheduleImgError.value = err?.data?.message || 'تعذر تحليل الصور، يرجى المحاولة بصورة أوضح.'
  } finally {
    extractingSchedule.value = false
  }
}
</script>
