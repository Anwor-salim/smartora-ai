<template>
  <div class="space-y-5">
    <!-- Header -->
    <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
      <div>
        <h1 class="text-2xl font-black text-[#181A1F] sm:text-[28px]">إدارة المنشآت والاشتراكات</h1>
        <p class="mt-1 text-xs font-medium text-slate-500 sm:text-sm">
          إنشاء واعتماد المنشآت، متابعة حالة الربط والاشتراك، تمديد الصلاحية، وإدارة بيانات الدخول.
        </p>
      </div>

      <button
        type="button"
        class="inline-flex items-center gap-2 self-start rounded-xl bg-[#10B981] px-4 py-2.5 text-xs font-black text-white shadow-xs transition hover:bg-[#059669] sm:text-sm"
        @click="openCreateModal"
      >
        <Plus class="h-4 w-4" />
        <span>إضافة منشأة جديدة</span>
      </button>
    </div>

    <!-- Search + Filter Bar + Status Tabs Card -->
    <div class="rounded-2xl border border-gray-100 bg-white">
      <div class="flex flex-col gap-3 border-b border-gray-100 p-4 sm:flex-row sm:items-center sm:justify-between">
        <div class="relative flex-1 max-w-md">
          <Search class="pointer-events-none absolute right-3.5 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" />
          <input
            v-model="filters.search"
            type="text"
            placeholder="بحث باسم المنشأة، رقم الواتساب، أو بريد المدير..."
            class="w-full rounded-xl border border-gray-200 bg-slate-50/50 py-2.5 pr-10 pl-4 text-xs font-medium focus:border-[#10B981] focus:bg-white focus:outline-none sm:text-sm"
            @input="debouncedLoad"
          />
        </div>

        <select
          v-model="filters.whatsapp"
          class="rounded-xl border border-gray-200 bg-slate-50/50 px-3.5 py-2.5 text-xs font-bold text-slate-700 focus:border-[#10B981] focus:outline-none"
          @change="loadCompanies"
        >
          <option value="">كل حالات الواتساب</option>
          <option value="connected">واتساب متصل</option>
          <option value="disconnected">واتساب غير متصل</option>
        </select>
      </div>

      <!-- Status Count Tabs -->
      <div class="flex items-center gap-6 overflow-x-auto px-5 pt-3 text-xs font-bold sm:text-sm">
        <button
          v-for="tab in statusTabs"
          :key="tab.key"
          type="button"
          class="flex shrink-0 items-center gap-2 border-b-2 pb-3 transition"
          :class="filters.status === tab.key
            ? 'border-[#10B981] text-[#181A1F]'
            : 'border-transparent text-slate-400 hover:text-slate-700'"
          @click="filters.status = tab.key; loadCompanies()"
        >
          <span>{{ tab.label }}</span>
          <span
            class="rounded-full px-2 py-0.5 text-[11px] font-extrabold"
            :class="filters.status === tab.key ? 'bg-emerald-50 text-emerald-700' : 'bg-slate-100 text-slate-500'"
          >
            {{ counts[tab.key] ?? 0 }}
          </span>
        </button>
      </div>
    </div>

    <!-- Companies Table -->
    <div class="overflow-hidden rounded-2xl border border-gray-100 bg-white">
      <div v-if="loading" class="p-10 text-center text-sm font-bold text-slate-400">جاري تحميل المنشآت...</div>
      <div v-else-if="!companies.length" class="p-12 text-center text-sm font-bold text-slate-400">لا توجد منشآت مطابقة لخيارات البحث الحالية.</div>
      <div v-else class="overflow-x-auto">
        <table class="w-full min-w-[980px] text-start text-sm">
          <thead class="border-b border-gray-100 bg-slate-50/70 text-xs font-extrabold text-slate-500">
            <tr>
              <th class="px-4 py-3.5 text-start">المنشأة والمدير</th>
              <th class="px-4 py-3.5 text-start">القنوات والربط</th>
              <th class="px-4 py-3.5 text-start">حالة الاشتراك</th>
              <th class="px-4 py-3.5 text-center">الملفات / المحادثات</th>
              <th class="px-4 py-3.5 text-end">الإجراءات</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-gray-100">
            <tr v-for="c in companies" :key="c.id" class="transition hover:bg-slate-50/50">
              <td class="px-4 py-3.5">
                <p class="font-bold text-[#181A1F]">{{ c.name }}</p>
                <p class="text-xs text-slate-400" dir="ltr">{{ c.admin_user?.email || c.email || 'بدون حساب دخول' }}</p>
                <p v-if="c.phone" class="mt-0.5 font-mono text-[11px] text-slate-500" dir="ltr">{{ c.phone }}</p>
                <p v-if="c.registration_notes" class="mt-1 max-w-[220px] truncate rounded bg-amber-50 px-1.5 py-0.5 text-[10px] font-bold text-amber-800" :title="c.registration_notes">
                  ملاحظة: {{ c.registration_notes }}
                </p>
              </td>

              <td class="px-4 py-3.5">
                <p class="font-mono text-xs font-bold text-slate-700" dir="ltr">{{ c.whatsapp_number || 'غير مربوط' }}</p>
                <div class="mt-1 flex flex-wrap items-center gap-1.5 text-[11px] font-bold">
                  <span class="rounded bg-slate-100 px-1.5 py-0.5 text-slate-600">{{ industryLabel(c.industry_type) }}</span>
                  <span :class="c.channels.whatsapp ? 'text-emerald-600' : 'text-slate-400'">
                    {{ c.channels.whatsapp ? `واتساب (${c.channels.whatsapp_provider === 'meta_cloud' ? 'Meta' : 'QR'})` : 'واتساب ×' }}
                  </span>
                  <span v-if="c.channels.instagram" class="text-pink-600">· انستقرام ✓</span>
                  <span v-if="c.channels.messenger" class="text-sky-600">· ماسنجر ✓</span>
                </div>
                <div class="mt-1 flex flex-wrap gap-1">
                  <span
                    v-for="modKey in (c.enabled_modules || [])"
                    :key="modKey"
                    class="rounded bg-emerald-50 px-1.5 py-0.5 text-[10px] font-extrabold text-emerald-700"
                  >
                    {{ moduleShortLabel(modKey) }}
                  </span>
                </div>
              </td>

              <td class="px-4 py-3.5">
                <UiStatusBadge :label="statusLabel(c.effective_status)" :tone="statusTone(c.effective_status)" dot />
                <p class="mt-1 text-[11px] font-medium text-slate-500">
                  {{ planLabel(c.subscription_plan) }}
                  <span v-if="c.days_remaining !== null && c.effective_status === 'active'"> · متبقي {{ c.days_remaining }} يوم</span>
                </p>
              </td>

              <td class="px-4 py-3.5 text-center">
                <div class="inline-flex items-center gap-2 text-xs font-extrabold">
                  <span class="rounded-lg bg-indigo-50 px-2.5 py-1 text-indigo-700">{{ c.documents_count }} ملف</span>
                  <span class="rounded-lg bg-sky-50 px-2.5 py-1 text-sky-700">{{ c.conversations_count }} محادثة</span>
                </div>
              </td>

              <td class="px-4 py-3.5">
                <div class="flex flex-wrap items-center justify-end gap-1.5">
                  <button
                    v-if="c.effective_status === 'pending'"
                    type="button"
                    class="rounded-lg bg-[#10B981] px-2.5 py-1.5 text-xs font-black text-white transition hover:bg-[#059669]"
                    @click="openApproveModal(c)"
                  >
                    اعتماد وتفعيل
                  </button>

                  <button
                    v-else
                    type="button"
                    class="inline-flex items-center gap-1 rounded-lg bg-[#10B981] px-2.5 py-1.5 text-xs font-extrabold text-white transition hover:bg-[#059669]"
                    title="فتح بوابة المنشأة"
                    @click="openCompanyPortal(c)"
                  >
                    <ExternalLink class="h-3.5 w-3.5" />
                    <span>البوابة</span>
                  </button>

                  <button
                    type="button"
                    class="rounded-lg bg-slate-100 p-1.5 text-slate-700 transition hover:bg-slate-200"
                    title="تعديل البيانات"
                    @click="openEditModal(c)"
                  >
                    <Pencil class="h-4 w-4" />
                  </button>

                  <a
                    v-if="waContactHref(c)"
                    :href="waContactHref(c)!"
                    target="_blank"
                    rel="noopener"
                    class="rounded-lg bg-emerald-50 p-1.5 text-emerald-700 transition hover:bg-emerald-100"
                    title="تواصل عبر واتساب"
                  >
                    <MessageCircle class="h-4 w-4" />
                  </a>

                  <button
                    v-if="c.admin_user?.email || c.email"
                    type="button"
                    class="rounded-lg bg-indigo-50 p-1.5 text-indigo-700 transition hover:bg-indigo-100"
                    title="مراسلة عبر الإيميل"
                    @click="openEmailModal(c)"
                  >
                    <Mail class="h-4 w-4" />
                  </button>

                  <button
                    type="button"
                    class="rounded-lg bg-sky-50 p-1.5 text-sky-700 transition hover:bg-sky-100"
                    title="بيانات دخول المدير"
                    @click="openCredentialsModal(c)"
                  >
                    <KeyRound class="h-4 w-4" />
                  </button>

                  <button
                    type="button"
                    class="rounded-lg bg-emerald-50 p-1.5 text-emerald-700 transition hover:bg-emerald-100"
                    title="تمديد الاشتراك"
                    @click="openExtendModal(c)"
                  >
                    <CalendarPlus class="h-4 w-4" />
                  </button>

                  <button
                    type="button"
                    class="rounded-lg p-1.5 transition"
                    :class="c.status === 'active'
                      ? 'bg-amber-50 text-amber-700 hover:bg-amber-100'
                      : 'bg-emerald-50 text-emerald-700 hover:bg-emerald-100'"
                    :title="c.status === 'active' ? 'إيقاف مؤقت' : 'تفعيل'"
                    @click="toggleCompanyStatus(c)"
                  >
                    <Pause v-if="c.status === 'active'" class="h-4 w-4" />
                    <Play v-else class="h-4 w-4" />
                  </button>

                  <button
                    type="button"
                    class="rounded-lg bg-rose-50 p-1.5 text-rose-600 transition hover:bg-rose-100"
                    title="حذف المنشأة"
                    @click="deleteTarget = c"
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

    <!-- Create / Edit Company Modal -->
    <UiModalDialog
      :open="companyModalOpen"
      :title="editingId ? `تعديل منشأة: ${companyForm.name}` : 'إضافة منشأة جديدة'"
      max-width="max-w-3xl"
      @close="companyModalOpen = false"
    >
      <div class="space-y-4">
        <!-- Modal Section Tabs -->
        <div class="flex items-center gap-6 border-b border-gray-100 text-xs font-bold sm:text-sm">
          <button
            type="button"
            class="border-b-2 pb-2.5 transition"
            :class="modalTab === 'general' ? 'border-[#10B981] text-[#181A1F]' : 'border-transparent text-slate-400 hover:text-slate-700'"
            @click="modalTab = 'general'"
          >
            بيانات المنشأة والمميزات
          </button>
          <button
            type="button"
            class="border-b-2 pb-2.5 transition"
            :class="modalTab === 'ai' ? 'border-[#10B981] text-[#181A1F]' : 'border-transparent text-slate-400 hover:text-slate-700'"
            @click="modalTab = 'ai'"
          >
            إعدادات الذكاء الاصطناعي والتواصل
          </button>
        </div>

        <div v-if="modalTab === 'general'" class="space-y-4">
          <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
            <div>
              <label class="mb-1 block text-xs font-extrabold text-slate-700">اسم المنشأة / الشركة *</label>
              <input v-model="companyForm.name" type="text" class="w-full rounded-xl border border-gray-200 px-3 py-2 text-sm focus:border-[#10B981] focus:outline-none" />
            </div>
            <div>
              <label class="mb-1 block text-xs font-extrabold text-slate-700">المعرّف المختصر (Slug)</label>
              <input v-model="companyForm.slug" type="text" dir="ltr" class="w-full rounded-xl border border-gray-200 px-3 py-2 text-sm focus:border-[#10B981] focus:outline-none" />
            </div>
            <div>
              <label class="mb-1 block text-xs font-extrabold text-slate-700">رقم الواتساب المستقبل</label>
              <UiPhoneInput v-model="companyForm.whatsapp_number" />
            </div>
            <div>
              <label class="mb-1 block text-xs font-extrabold text-slate-700">رقم الهاتف للتواصل</label>
              <UiPhoneInput v-model="companyForm.phone" />
            </div>
            <div>
              <label class="mb-1 block text-xs font-extrabold text-slate-700">رقم الدعم البشري</label>
              <UiPhoneInput v-model="companyForm.support_phone" />
            </div>
            <div>
              <label class="mb-1 block text-xs font-extrabold text-slate-700">البريد الإلكتروني للمنشأة</label>
              <input v-model="companyForm.email" type="email" dir="ltr" class="w-full rounded-xl border border-gray-200 px-3 py-2 text-sm focus:border-[#10B981] focus:outline-none" />
            </div>
            <div>
              <label class="mb-1 block text-xs font-extrabold text-slate-700">حالة الاشتراك</label>
              <select v-model="companyForm.status" class="w-full rounded-xl border border-gray-200 px-3 py-2 text-sm focus:border-[#10B981] focus:outline-none">
                <option value="active">نشط (مفعل)</option>
                <option value="pending">بانتظار التفعيل</option>
                <option value="suspended">متوقف مؤقتاً</option>
                <option value="expired">منتهي الصلاحية</option>
              </select>
            </div>
            <div>
              <label class="mb-1 block text-xs font-extrabold text-slate-700">خطة الاشتراك</label>
              <select v-model="companyForm.subscription_plan" class="w-full rounded-xl border border-gray-200 px-3 py-2 text-sm focus:border-[#10B981] focus:outline-none">
                <option value="free_trial">شهر مجاني (30 يوم - $0)</option>
                <option value="clinics_1_5">باقة العيادات (1–5 عيادات · $10/عيادة)</option>
                <option value="clinics_1_10">باقة المراكز (1–10 عيادات · -$5 إجمالي)</option>
                <option value="clinics_10_plus">باقة المجمعات (+10 عيادات · -$7 إجمالي)</option>
                <option value="monthly_pro">شهري (30 يوم)</option>
                <option value="3_months">3 أشهر (90 يوم - $13/شهر)</option>
                <option value="6_months">6 أشهر (180 يوم - $12/شهر)</option>
                <option value="yearly">سنوي (365 يوم - $11/شهر)</option>
                <option value="enterprise">خطة الشركات (مخصصة)</option>
              </select>
            </div>
          </div>

          <div v-if="editingId" class="grid grid-cols-1 gap-3 sm:grid-cols-2">
            <div>
              <label class="mb-1 block text-xs font-extrabold text-slate-700">تاريخ بدء الاشتراك</label>
              <input v-model="companyForm.subscription_starts_at" type="date" dir="ltr" class="w-full rounded-xl border border-gray-200 px-3 py-2 text-sm focus:border-[#10B981] focus:outline-none" />
            </div>
            <div>
              <label class="mb-1 block text-xs font-extrabold text-slate-700">تاريخ انتهاء الاشتراك</label>
              <input v-model="companyForm.subscription_expires_at" type="date" dir="ltr" class="w-full rounded-xl border border-gray-200 px-3 py-2 text-sm focus:border-[#10B981] focus:outline-none" />
            </div>
          </div>

          <!-- Industry & Features Card (always visible on Create & Edit) -->
          <div class="rounded-2xl border border-slate-200 bg-slate-50/70 p-4 space-y-4">
            <div class="flex flex-wrap items-center justify-between gap-2">
              <div>
                <p class="text-xs font-black text-[#181A1F]">المجال والمميزات المفعّلة للمنشأة</p>
                <p class="text-[11px] text-slate-500">اختر مجال المنشأة لتطبيق المميزات الافتراضية تلقائياً، أو خصّصها يدوياً.</p>
              </div>
              <div class="flex items-center gap-1.5 text-[11px] font-extrabold">
                <span class="rounded-full bg-sky-100 px-2.5 py-0.5 text-sky-700">
                  {{ (companyForm.enabled_channels || []).length }} قنوات
                </span>
                <span class="rounded-full bg-emerald-100 px-2.5 py-0.5 text-emerald-700">
                  {{ (companyForm.enabled_modules || []).length }} وحدات
                </span>
              </div>
            </div>

            <div class="flex flex-wrap gap-2">
              <button
                v-for="ind in catalog.industries"
                :key="ind.key"
                type="button"
                class="rounded-xl border px-3 py-1.5 text-xs font-extrabold transition"
                :class="companyForm.industry_type === ind.key
                  ? 'border-[#10B981] bg-[#10B981] text-white shadow-xs'
                  : 'border-gray-200 bg-white text-slate-700 hover:border-emerald-300 hover:bg-emerald-50/50'"
                @click="selectIndustry(ind.key)"
              >
                {{ ind.label }}
              </button>
            </div>

            <div class="space-y-2">
              <p class="text-xs font-black text-slate-700">قنوات التواصل المتاحة</p>
              <div class="grid grid-cols-1 gap-2 sm:grid-cols-3">
                <label
                  v-for="ch in catalog.channels"
                  :key="ch.key"
                  class="flex items-start gap-2.5 rounded-xl border bg-white p-3 cursor-pointer transition"
                  :class="(companyForm.enabled_channels || []).includes(ch.key) ? 'border-[#10B981] bg-emerald-50/40' : 'border-gray-200'"
                >
                  <input v-model="companyForm.enabled_channels" :value="ch.key" type="checkbox" class="mt-0.5 h-4 w-4 accent-[#10B981]" />
                  <div>
                    <p class="text-xs font-extrabold text-[#181A1F]">{{ ch.label }}</p>
                    <p class="text-[11px] text-slate-500">{{ ch.desc }}</p>
                  </div>
                </label>
              </div>
            </div>

            <div class="space-y-2">
              <p class="text-xs font-black text-slate-700">الوحدات الذكية والأتمتة</p>
              <div class="grid grid-cols-1 gap-2 sm:grid-cols-2">
                <label
                  v-for="mod in catalog.modules"
                  :key="mod.key"
                  class="flex items-start gap-2.5 rounded-xl border bg-white p-3 cursor-pointer transition"
                  :class="(companyForm.enabled_modules || []).includes(mod.key) ? 'border-[#10B981] bg-emerald-50/40' : 'border-gray-200'"
                >
                  <input v-model="companyForm.enabled_modules" :value="mod.key" type="checkbox" class="mt-0.5 h-4 w-4 accent-[#10B981]" />
                  <div>
                    <p class="text-xs font-extrabold text-[#181A1F]">{{ mod.label }}</p>
                    <p class="text-[11px] text-slate-500">{{ mod.desc }}</p>
                  </div>
                </label>
              </div>
            </div>
          </div>

          <!-- Initial Manager Account (only on Create) -->
          <div v-if="!editingId" class="rounded-2xl border border-emerald-100 bg-emerald-50/40 p-4 space-y-3">
            <p class="text-xs font-black text-emerald-800">حساب تسجيل دخول مدير المنشأة</p>
            <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
              <div>
                <label class="mb-1 block text-xs font-extrabold text-slate-700">اسم المدير *</label>
                <input v-model="companyForm.user_name" type="text" class="w-full rounded-xl border border-gray-200 bg-white px-3 py-2 text-sm focus:border-[#10B981] focus:outline-none" />
              </div>
              <div>
                <label class="mb-1 block text-xs font-extrabold text-slate-700">بريد الدخول *</label>
                <input v-model="companyForm.user_email" type="email" dir="ltr" class="w-full rounded-xl border border-gray-200 bg-white px-3 py-2 text-sm focus:border-[#10B981] focus:outline-none" />
              </div>
              <div>
                <label class="mb-1 block text-xs font-extrabold text-slate-700">كلمة المرور *</label>
                <input v-model="companyForm.user_password" type="password" dir="ltr" class="w-full rounded-xl border border-gray-200 bg-white px-3 py-2 text-sm focus:border-[#10B981] focus:outline-none" />
              </div>
            </div>
          </div>
        </div>

        <div v-else class="space-y-3">
          <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
            <div>
              <label class="mb-1 block text-xs font-extrabold text-slate-700">العنوان الفعلي</label>
              <input v-model="companyForm.address" type="text" class="w-full rounded-xl border border-gray-200 px-3 py-2 text-sm focus:border-[#10B981] focus:outline-none" />
            </div>
            <div>
              <label class="mb-1 block text-xs font-extrabold text-slate-700">رابط خرائط جوجل</label>
              <input v-model="companyForm.google_maps_url" type="url" dir="ltr" class="w-full rounded-xl border border-gray-200 px-3 py-2 text-sm focus:border-[#10B981] focus:outline-none" />
            </div>
          </div>
          <div>
            <label class="mb-1 block text-xs font-extrabold text-slate-700">ساعات وأيام العمل</label>
            <input v-model="companyForm.working_hours" type="text" class="w-full rounded-xl border border-gray-200 px-3 py-2 text-sm focus:border-[#10B981] focus:outline-none" />
          </div>
          <div>
            <label class="mb-1 block text-xs font-extrabold text-slate-700">نبذة تعريفية عن المنشأة</label>
            <textarea v-model="companyForm.about_us" rows="2" class="w-full rounded-xl border border-gray-200 px-3 py-2 text-sm focus:border-[#10B981] focus:outline-none"></textarea>
          </div>
          <div>
            <label class="mb-1 block text-xs font-extrabold text-slate-700">الخدمات والمنتجات المقدمة</label>
            <textarea v-model="companyForm.services_offered" rows="2" class="w-full rounded-xl border border-gray-200 px-3 py-2 text-sm focus:border-[#10B981] focus:outline-none"></textarea>
          </div>
          <div>
            <label class="mb-1 block text-xs font-extrabold text-slate-700">رسالة الترحيب التلقائية</label>
            <input v-model="companyForm.greeting_message" type="text" class="w-full rounded-xl border border-gray-200 px-3 py-2 text-sm focus:border-[#10B981] focus:outline-none" />
          </div>
          <div>
            <label class="mb-1 block text-xs font-extrabold text-slate-700">التلقين المخصص (System Prompt)</label>
            <textarea v-model="companyForm.custom_system_prompt" rows="3" class="w-full rounded-xl border border-gray-200 px-3 py-2 text-sm focus:border-[#10B981] focus:outline-none"></textarea>
          </div>
        </div>

        <div class="flex justify-end gap-2 border-t border-gray-100 pt-3">
          <button type="button" class="rounded-xl border border-gray-200 px-4 py-2 text-xs font-bold text-slate-600" @click="companyModalOpen = false">
            إلغاء
          </button>
          <button type="button" :disabled="saving" class="rounded-xl bg-[#10B981] px-5 py-2 text-xs font-black text-white hover:bg-[#059669]" @click="saveCompany">
            {{ saving ? 'جاري الحفظ...' : (editingId ? 'حفظ التعديلات' : 'إنشاء المنشأة') }}
          </button>
        </div>
      </div>
    </UiModalDialog>

    <!-- Approve Pending Company Modal -->
    <UiModalDialog :open="Boolean(approveTarget)" :title="`اعتماد وتفعيل: ${approveTarget?.name || ''}`" @close="approveTarget = null">
      <div class="space-y-4">
        <p v-if="approveTarget?.registration_notes" class="rounded-xl bg-slate-50 p-3 text-xs text-slate-600">
          <strong>ملاحظات العميل عند التسجيل:</strong> {{ approveTarget.registration_notes }}
        </p>
        <div>
          <label class="mb-1 block text-xs font-extrabold text-slate-700">الباقة المعتمدة للاشتراك</label>
          <select v-model="approvedPlan" class="w-full rounded-xl border border-gray-200 px-3 py-2.5 text-sm focus:border-[#10B981] focus:outline-none">
            <option value="free_trial">شهر مجاني (30 يوم - $0)</option>
            <option value="clinics_1_5">باقة العيادات (1–5 عيادات · $10/عيادة)</option>
            <option value="clinics_1_10">باقة المراكز (1–10 عيادات · -$5 إجمالي)</option>
            <option value="clinics_10_plus">باقة المجمعات (+10 عيادات · -$7 إجمالي)</option>
            <option value="3_months">3 أشهر (90 يوم - $13/شهر)</option>
            <option value="6_months">6 أشهر (180 يوم - $12/شهر)</option>
            <option value="yearly">سنة كاملة (365 يوم - $11/شهر)</option>
            <option value="enterprise">خطة الشركات (مخصصة - سنتان)</option>
          </select>
        </div>
        <div class="flex justify-end gap-2">
          <button type="button" class="rounded-xl border border-gray-200 px-4 py-2 text-xs font-bold text-slate-600" @click="approveTarget = null">إلغاء</button>
          <button type="button" class="rounded-xl bg-[#10B981] px-5 py-2 text-xs font-black text-white hover:bg-[#059669]" @click="confirmApprove">
            اعتماد وتفعيل فوراً
          </button>
        </div>
      </div>
    </UiModalDialog>

    <!-- Manage Credentials Modal -->
    <UiModalDialog :open="Boolean(credentialsTarget)" :title="`بيانات الدخول: ${credentialsTarget?.name || ''}`" @close="credentialsTarget = null">
      <div class="space-y-3">
        <div>
          <label class="mb-1 block text-xs font-extrabold text-slate-700">اسم المدير</label>
          <input v-model="credForm.name" type="text" class="w-full rounded-xl border border-gray-200 px-3 py-2 text-sm focus:border-[#10B981] focus:outline-none" />
        </div>
        <div>
          <label class="mb-1 block text-xs font-extrabold text-slate-700">البريد الإلكتروني للدخول *</label>
          <input v-model="credForm.email" type="email" dir="ltr" class="w-full rounded-xl border border-gray-200 px-3 py-2 text-sm focus:border-[#10B981] focus:outline-none" />
        </div>
        <div>
          <label class="mb-1 block text-xs font-extrabold text-slate-700">كلمة مرور جديدة (اختياري)</label>
          <input v-model="credForm.password" type="password" dir="ltr" placeholder="اتركه فارغاً للإبقاء على الحالية" class="w-full rounded-xl border border-gray-200 px-3 py-2 text-sm focus:border-[#10B981] focus:outline-none" />
        </div>
        <div class="flex justify-end gap-2 pt-2">
          <button type="button" class="rounded-xl border border-gray-200 px-4 py-2 text-xs font-bold text-slate-600" @click="credentialsTarget = null">إلغاء</button>
          <button type="button" class="rounded-xl bg-[#10B981] px-5 py-2 text-xs font-black text-white hover:bg-[#059669]" @click="confirmCredentials">
            حفظ بيانات الدخول
          </button>
        </div>
      </div>
    </UiModalDialog>

    <!-- Extend Subscription Modal -->
    <UiModalDialog :open="Boolean(extendTarget)" :title="`تمديد اشتراك: ${extendTarget?.name || ''}`" @close="extendTarget = null">
      <div class="space-y-4">
        <div>
          <label class="mb-1 block text-xs font-extrabold text-slate-700">عدد الأيام الإضافية</label>
          <input v-model.number="extendDays" type="number" min="1" max="3650" class="w-full rounded-xl border border-gray-200 px-3 py-2 text-sm focus:border-[#10B981] focus:outline-none" />
        </div>
        <div class="flex flex-wrap gap-2">
          <button type="button" class="rounded-lg bg-slate-100 px-3 py-1 text-xs font-bold text-slate-700 hover:bg-slate-200" @click="extendDays = 30">+30 يوم</button>
          <button type="button" class="rounded-lg bg-slate-100 px-3 py-1 text-xs font-bold text-slate-700 hover:bg-slate-200" @click="extendDays = 90">+90 يوم</button>
          <button type="button" class="rounded-lg bg-slate-100 px-3 py-1 text-xs font-bold text-slate-700 hover:bg-slate-200" @click="extendDays = 180">+180 يوم</button>
          <button type="button" class="rounded-lg bg-slate-100 px-3 py-1 text-xs font-bold text-slate-700 hover:bg-slate-200" @click="extendDays = 365">+365 يوم</button>
        </div>
        <div class="flex justify-end gap-2">
          <button type="button" class="rounded-xl border border-gray-200 px-4 py-2 text-xs font-bold text-slate-600" @click="extendTarget = null">إلغاء</button>
          <button type="button" class="rounded-xl bg-[#10B981] px-5 py-2 text-xs font-black text-white hover:bg-[#059669]" @click="confirmExtend">
            تمديد وتفعيل
          </button>
        </div>
      </div>
    </UiModalDialog>

    <!-- Direct Email Modal -->
    <UiModalDialog :open="Boolean(emailTarget)" :title="`إرسال بريد إلكتروني إلى: ${emailTarget?.name || ''}`" @close="emailTarget = null">
      <div class="space-y-4">
        <div>
          <label class="mb-1 block text-xs font-extrabold text-slate-700">البريد الإلكتروني المستلم *</label>
          <input v-model="emailForm.email" type="email" dir="ltr" class="w-full rounded-xl border border-gray-200 px-3 py-2 text-sm focus:border-[#10B981] focus:outline-none" />
        </div>
        <div>
          <label class="mb-1 block text-xs font-extrabold text-slate-700">عنوان الرسالة *</label>
          <input v-model="emailForm.subject" type="text" class="w-full rounded-xl border border-gray-200 px-3 py-2 text-sm focus:border-[#10B981] focus:outline-none" />
        </div>
        <div>
          <label class="mb-1 block text-xs font-extrabold text-slate-700">نص الرسالة *</label>
          <textarea v-model="emailForm.message" rows="6" class="w-full rounded-xl border border-gray-200 px-3 py-2 text-sm leading-relaxed focus:border-[#10B981] focus:outline-none"></textarea>
        </div>
        <div class="flex flex-wrap items-center justify-between gap-2 pt-2">
          <a
            :href="`mailto:${encodeURIComponent(emailForm.email)}?subject=${encodeURIComponent(emailForm.subject)}&body=${encodeURIComponent(emailForm.message)}`"
            class="text-xs font-bold text-slate-500 underline hover:text-slate-700"
          >
            فتح في تطبيق البريد الافتراضي
          </a>
          <div class="flex gap-2">
            <button type="button" class="rounded-xl border border-gray-200 px-4 py-2 text-xs font-bold text-slate-600" @click="emailTarget = null">إلغاء</button>
            <button
              type="button"
              :disabled="sendingEmail"
              class="rounded-xl bg-[#10B981] px-5 py-2 text-xs font-black text-white hover:bg-[#059669] disabled:opacity-60"
              @click="submitCompanyEmail"
            >
              {{ sendingEmail ? 'جاري الإرسال...' : 'إرسال عبر النظام (SMTP)' }}
            </button>
          </div>
        </div>
      </div>
    </UiModalDialog>

    <!-- Delete Confirmation Modal -->
    <UiModalDialog :open="Boolean(deleteTarget)" title="تأكيد حذف المنشأة" @close="deleteTarget = null">
      <div class="space-y-4">
        <p class="text-sm text-slate-600">
          سيتم حذف منشأة <strong>{{ deleteTarget?.name }}</strong> وجميع بياناتها ومحادثاتها بشكل نهائي. هل أنت متأكد؟
        </p>
        <div class="flex justify-end gap-2">
          <button type="button" class="rounded-xl border border-gray-200 px-4 py-2 text-xs font-bold text-slate-600" @click="deleteTarget = null">إلغاء</button>
          <button type="button" class="rounded-xl bg-rose-600 px-5 py-2 text-xs font-black text-white hover:bg-rose-700" @click="confirmDelete">تأكيد الحذف</button>
        </div>
      </div>
    </UiModalDialog>
  </div>
</template>

<script setup lang="ts">
import { Plus, Search, ExternalLink, Pencil, KeyRound, CalendarPlus, Pause, Play, Trash2, Mail, MessageCircle } from 'lucide-vue-next'

definePageMeta({
  layout: 'admin',
  middleware: 'admin',
})

const { request, extractErrorMessage } = useApi()
const { switchCompany } = useAuth()
const toast = useToast()

const loading = ref(true)
const saving = ref(false)
const companies = ref<any[]>([])
const counts = ref<any>({ all: 0, active: 0, pending: 0, suspended: 0, expired: 0 })
const filters = ref({ search: '', status: 'all', whatsapp: '' })
const pendingBadge = useState<number>('admin_pending_companies_badge', () => 0)

const companyModalOpen = ref(false)
const modalTab = ref<'general' | 'ai'>('general')
const editingId = ref<number | null>(null)
const companyForm = ref<any>({})
const catalog = ref<{ channels: any[]; modules: any[]; industries: any[] }>({ channels: [], modules: [], industries: [] })

const approveTarget = ref<any>(null)
const approvedPlan = ref('free_trial')
const credentialsTarget = ref<any>(null)
const credForm = ref({ name: '', email: '', password: '' })
const extendTarget = ref<any>(null)
const extendDays = ref(30)
const emailTarget = ref<any>(null)
const sendingEmail = ref(false)
const emailForm = ref({ email: '', subject: '', message: '' })
const deleteTarget = ref<any>(null)

const statusTabs = [
  { key: 'all', label: 'الكل' },
  { key: 'active', label: 'نشط' },
  { key: 'pending', label: 'بانتظار التفعيل' },
  { key: 'suspended', label: 'متوقف' },
  { key: 'expired', label: 'منتهي' },
]

let searchTimer: any = null
const debouncedLoad = () => {
  clearTimeout(searchTimer)
  searchTimer = setTimeout(loadCompanies, 350)
}

const statusLabel = (s: string) => ({
  active: 'نشط',
  pending: 'بانتظار التفعيل',
  suspended: 'متوقف',
  expired: 'منتهي',
}[s] || s)

const statusTone = (s: string): any => ({
  active: 'emerald',
  pending: 'amber',
  suspended: 'rose',
  expired: 'slate',
}[s] || 'slate')

const planLabel = (p: string) => ({
  free_trial: 'شهر مجاني',
  clinics_1_5: '1–5 عيادات',
  clinics_1_10: '1–10 عيادات',
  clinics_10_plus: '+10 عيادات',
  monthly_pro: 'شهري',
  '3_months': '3 أشهر',
  '6_months': '6 أشهر',
  yearly: 'سنوي',
  enterprise: 'شركات',
}[p] || p || 'افتراضي')

const loadCompanies = async () => {
  loading.value = true
  try {
    const params = new URLSearchParams()
    if (filters.value.status !== 'all') params.set('status', filters.value.status)
    if (filters.value.whatsapp) params.set('whatsapp', filters.value.whatsapp)
    if (filters.value.search.trim()) params.set('search', filters.value.search.trim())

    const res = await request<any>(`/admin/companies?${params.toString()}`)
    companies.value = res.companies || []
    counts.value = res.counts || {}
    pendingBadge.value = counts.value.pending ?? 0
  } catch (err: any) {
    toast.error('تعذر تحميل المنشآت', extractErrorMessage(err))
  } finally {
    loading.value = false
  }
}

const openCreateModal = async () => {
  if (!catalog.value.industries.length) {
    await loadCatalog()
  }
  editingId.value = null
  modalTab.value = 'general'
  const defaultPreset = catalog.value.industries.find(i => i.key === 'clinic')
  companyForm.value = {
    name: '',
    slug: '',
    industry_type: defaultPreset?.key || 'custom',
    enabled_channels: [...(defaultPreset?.channels || ['whatsapp'])],
    enabled_modules: [...(defaultPreset?.modules || [])],
    whatsapp_number: '',
    phone: '',
    support_phone: '',
    email: '',
    status: 'active',
    subscription_plan: 'monthly_pro',
    user_name: '',
    user_email: '',
    user_password: 'password123',
    address: '',
    google_maps_url: '',
    working_hours: '',
    about_us: '',
    services_offered: '',
    greeting_message: '',
    custom_system_prompt: '',
  }
  companyModalOpen.value = true
}

const openEditModal = async (c: any) => {
  editingId.value = c.id
  modalTab.value = 'general'
  try {
    const res = await request<any>(`/admin/companies/${c.id}`)
    const d = res.company
    companyForm.value = {
      name: d.name || '',
      slug: d.slug || '',
      industry_type: d.industry_type || 'custom',
      enabled_channels: Array.isArray(d.enabled_channels) ? [...d.enabled_channels] : ['whatsapp', 'instagram', 'messenger'],
      enabled_modules: Array.isArray(d.enabled_modules) ? [...d.enabled_modules] : ['appointments'],
      whatsapp_number: d.whatsapp_number || '',
      phone: d.phone || '',
      support_phone: d.support_phone || '',
      email: d.email || '',
      status: d.status || 'active',
      subscription_plan: d.subscription_plan || 'monthly_pro',
      subscription_starts_at: d.subscription_starts_at || '',
      subscription_expires_at: d.subscription_expires_at || '',
      address: d.address || '',
      google_maps_url: d.google_maps_url || '',
      working_hours: d.working_hours || '',
      about_us: d.about_us || '',
      services_offered: d.services_offered || '',
      greeting_message: d.greeting_message || '',
      custom_system_prompt: d.custom_system_prompt || '',
    }
    companyModalOpen.value = true
  } catch (err: any) {
    toast.error('تعذر جلب التفاصيل', extractErrorMessage(err))
  }
}

const saveCompany = async () => {
  saving.value = true
  try {
    if (editingId.value) {
      const res = await request<any>(`/admin/companies/${editingId.value}`, { method: 'PUT', body: companyForm.value })
      toast.success(res.message)
    } else {
      const res = await request<any>('/admin/companies', { method: 'POST', body: companyForm.value })
      toast.success(res.message)
    }
    companyModalOpen.value = false
    await loadCompanies()
  } catch (err: any) {
    toast.error('تعذر الحفظ', extractErrorMessage(err))
  } finally {
    saving.value = false
  }
}

const openApproveModal = (c: any) => {
  approveTarget.value = c
  approvedPlan.value = c.subscription_plan || 'free_trial'
}

const confirmApprove = async () => {
  if (!approveTarget.value) return
  try {
    const res = await request<any>(`/admin/companies/${approveTarget.value.id}/approve`, {
      method: 'POST',
      body: { approved_plan: approvedPlan.value },
    })
    toast.success(res.message + (res.welcome_email_sent ? ' (تم إرسال بريد التفعيل)' : ''))
    approveTarget.value = null
    await loadCompanies()
  } catch (err: any) {
    toast.error('تعذر التفعيل', extractErrorMessage(err))
  }
}

const openCredentialsModal = (c: any) => {
  credentialsTarget.value = c
  credForm.value = {
    name: c.admin_user?.name || `مدير ${c.name}`,
    email: c.admin_user?.email || c.email || '',
    password: '',
  }
}

const confirmCredentials = async () => {
  if (!credentialsTarget.value) return
  try {
    const res = await request<any>(`/admin/companies/${credentialsTarget.value.id}/credentials`, {
      method: 'POST',
      body: credForm.value,
    })
    toast.success(res.message)
    credentialsTarget.value = null
    await loadCompanies()
  } catch (err: any) {
    toast.error('تعذر تحديث البيانات', extractErrorMessage(err))
  }
}

const openExtendModal = (c: any) => {
  extendTarget.value = c
  extendDays.value = 30
}

const confirmExtend = async () => {
  if (!extendTarget.value) return
  try {
    const res = await request<any>(`/admin/companies/${extendTarget.value.id}/extend-subscription`, {
      method: 'POST',
      body: { days: extendDays.value },
    })
    toast.success(res.message)
    extendTarget.value = null
    await loadCompanies()
  } catch (err: any) {
    toast.error('تعذر التمديد', extractErrorMessage(err))
  }
}

const toggleCompanyStatus = async (c: any) => {
  try {
    const res = await request<any>(`/admin/companies/${c.id}/toggle-status`, { method: 'POST' })
    toast.success(res.message)
    await loadCompanies()
  } catch (err: any) {
    toast.error('تعذر التحديث', extractErrorMessage(err))
  }
}

const openCompanyPortal = async (c: any) => {
  try {
    await switchCompany(c.id)
    toast.success(`تم التبديل إلى بوابة ${c.name}`)
    await navigateTo('/company')
  } catch (err: any) {
    toast.error('تعذر فتح البوابة', extractErrorMessage(err))
  }
}

const confirmDelete = async () => {
  if (!deleteTarget.value) return
  try {
    const res = await request<any>(`/admin/companies/${deleteTarget.value.id}`, { method: 'DELETE' })
    toast.success(res.message)
    deleteTarget.value = null
    await loadCompanies()
  } catch (err: any) {
    toast.error('تعذر الحذف', extractErrorMessage(err))
  }
}

const industryLabel = (key: string) =>
  catalog.value.industries.find(i => i.key === key)?.label || ({
    clinic: 'عيادات',
    hotel: 'فنادق ومنتجعات',
    store: 'متاجر',
    restaurant: 'مطاعم',
    real_estate: 'عقارات',
    services: 'خدمات',
    academy: 'أكاديميات',
    custom: 'مخصص',
  }[key] || 'مخصص')

const waContactHref = (c: any): string | null => {
  const raw = String(c.phone || c.whatsapp_number || '').replace(/\D/g, '')
  if (raw.length < 10) return null
  const num = raw.startsWith('00') ? raw.slice(2) : raw
  const text = encodeURIComponent(`مرحباً فريق ${c.name}، معك إدارة منصة SmartOra للمساعدة في إعداد حسابكم والربط.`)
  return `https://wa.me/${num}?text=${text}`
}

const openEmailModal = (c: any) => {
  emailTarget.value = c
  const contactEmail = c.admin_user?.email || c.email || ''
  emailForm.value = {
    email: contactEmail,
    subject: `تجهيز وربط حساب منشأة ${c.name} على منصة SmartOra`,
    message: `السلام عليكم أ. ${c.admin_user?.name || c.name}،\n\n`
      + `يسعدنا ترحيبكم في منصة SmartOra! حساب منشأتكم "${c.name}" جاهز الآن ويمكنكم الدخول عبر:\nhttps://smartora.orderssoft.com/login\n\n`
      + `يرجى تزويدنا برقم الواتساب مع مفتاح الدولة واحتياجات نشاطكم حتى نساعدكم في إتمام الربط وتفعيل الوحدات المناسبة لكم مباشرة.\n\n`
      + `تحياتنا،\nفريق SmartOra`,
  }
}

const submitCompanyEmail = async () => {
  if (!emailTarget.value) return
  if (!emailForm.value.email.trim() || !emailForm.value.subject.trim() || !emailForm.value.message.trim()) {
    toast.warning('تنبيه', 'يرجى تعبئة البريد والعنوان ونص الرسالة')
    return
  }
  sendingEmail.value = true
  try {
    const res = await request<any>(`/admin/companies/${emailTarget.value.id}/send-email`, {
      method: 'POST',
      body: emailForm.value,
    })
    toast.success(res.message)
    emailTarget.value = null
  } catch (err: any) {
    toast.error('تعذر الإرسال عبر SMTP', extractErrorMessage(err))
  } finally {
    sendingEmail.value = false
  }
}

const moduleShortLabel = (key: string) => ({
  appointments: 'الحجوزات',
  orders: 'الطلبات',
  complaints: 'الشكاوى',
  leads: 'العملاء المحتملون',
  catalog: 'الكتالوج',
  reminders: 'التذكيرات',
  feedback: 'التقييمات',
  voice_notes: 'الصوتيات',
}[key] || key)

const applyIndustryPreset = () => {
  const preset = catalog.value.industries.find(i => i.key === companyForm.value.industry_type)
  if (!preset) return
  companyForm.value.enabled_channels = [...(preset.channels || [])]
  companyForm.value.enabled_modules = [...(preset.modules || [])]
}

const selectIndustry = (key: string) => {
  companyForm.value.industry_type = key
  applyIndustryPreset()
}

const loadCatalog = async () => {
  try {
    catalog.value = await request<any>('/admin/feature-catalog')
  } catch {
    // ignore catalog fetch errors
  }
}

onMounted(() => {
  loadCatalog()
  loadCompanies()
})
</script>
