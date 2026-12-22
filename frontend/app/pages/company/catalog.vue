<template>
  <div class="space-y-5">
    <!-- Header -->
    <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
      <div>
        <h1 class="text-2xl font-black text-[#181A1F] sm:text-[28px]">كتالوج المنتجات والخدمات</h1>
        <p class="mt-1 text-xs font-medium text-slate-500 sm:text-sm">
          أضف أصنافك يدوياً أو استوردها من ملفات PDF و Excel و Word حسب الحقول المحددة في الإعدادات.
        </p>
      </div>
      <div class="flex flex-wrap items-center gap-2 self-start">
        <button
          v-if="storefrontUrl"
          type="button"
          class="inline-flex items-center gap-1.5 rounded-xl border border-gray-200 bg-white px-3.5 py-2.5 text-xs font-extrabold text-slate-700 transition hover:bg-slate-50 sm:text-sm"
          @click="copyStorefrontUrl"
        >
          <Copy class="h-4 w-4 text-emerald-600" />
          <span>نسخ رابط المتجر</span>
        </button>
        <a
          v-if="storefrontUrl"
          :href="storefrontUrl"
          target="_blank"
          class="inline-flex items-center gap-1.5 rounded-xl border border-gray-200 bg-white px-3.5 py-2.5 text-xs font-extrabold text-slate-700 transition hover:bg-slate-50 sm:text-sm"
        >
          <ExternalLink class="h-4 w-4 text-emerald-600" />
          <span>معاينة المتجر</span>
        </a>
        <button
          type="button"
          class="inline-flex items-center gap-2 rounded-xl border border-emerald-200 bg-emerald-50 px-3.5 py-2.5 text-xs font-black text-emerald-700 transition hover:bg-emerald-100 sm:text-sm"
          @click="openImportModal"
        >
          <FileUp class="h-4 w-4" />
          <span>استيراد ملف (PDF / Excel / Word)</span>
        </button>
        <button
          type="button"
          class="inline-flex items-center gap-2 rounded-xl bg-[#10B981] px-4 py-2.5 text-xs font-black text-white shadow-xs transition hover:bg-[#059669] sm:text-sm"
          @click="openCreateModal"
        >
          <Plus class="h-4 w-4" />
          <span>إضافة منتج / خدمة</span>
        </button>
      </div>
    </div>

    <!-- Tabs -->
    <div class="flex flex-wrap items-center gap-2 border-b border-gray-200 pb-2">
      <button
        type="button"
        class="inline-flex items-center gap-2 rounded-xl px-4 py-2 text-xs font-black transition sm:text-sm"
        :class="activeTab === 'items' ? 'bg-[#10B981] text-white' : 'bg-white text-slate-600 hover:bg-slate-100'"
        @click="activeTab = 'items'"
      >
        <Package class="h-4 w-4" />
        <span>الأصناف والمنتجات ({{ counts.all ?? 0 }})</span>
      </button>
      <button
        type="button"
        class="inline-flex items-center gap-2 rounded-xl px-4 py-2 text-xs font-black transition sm:text-sm"
        :class="activeTab === 'customizations' ? 'bg-[#10B981] text-white' : 'bg-white text-slate-600 hover:bg-slate-100'"
        @click="activeTab = 'customizations'"
      >
        <Sparkles class="h-4 w-4" />
        <span>خيارات التخصيص حسب المجال ({{ customizationRules.length }})</span>
      </button>
      <button
        type="button"
        class="inline-flex items-center gap-2 rounded-xl px-4 py-2 text-xs font-black transition sm:text-sm"
        :class="activeTab === 'settings' ? 'bg-[#10B981] text-white' : 'bg-white text-slate-600 hover:bg-slate-100'"
        @click="activeTab = 'settings'"
      >
        <SlidersHorizontal class="h-4 w-4" />
        <span>إعدادات الحقول والاستيراد ({{ enabledFields.length }})</span>
      </button>
    </div>

    <!-- TAB 1: CATALOG ITEMS -->
    <template v-if="activeTab === 'items'">
      <!-- KPI Strip -->
      <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
        <div class="rounded-2xl border border-gray-100 bg-white p-4">
          <p class="text-xs font-bold text-slate-400">إجمالي الأصناف</p>
          <p class="mt-1 text-2xl font-black text-[#181A1F]">{{ counts.all ?? 0 }}</p>
        </div>
        <div class="rounded-2xl border border-gray-100 bg-white p-4">
          <p class="text-xs font-bold text-emerald-600">متوفر للطلب</p>
          <p class="mt-1 text-2xl font-black text-[#10B981]">{{ counts.available ?? 0 }}</p>
        </div>
        <div class="rounded-2xl border border-gray-100 bg-white p-4">
          <p class="text-xs font-bold text-slate-400">غير متوفر حالياً</p>
          <p class="mt-1 text-2xl font-black text-slate-600">{{ counts.unavailable ?? 0 }}</p>
        </div>
      </div>

      <!-- Filters -->
      <div class="rounded-2xl border border-gray-100 bg-white p-4">
        <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
          <div class="relative flex-1 max-w-md">
            <Search class="pointer-events-none absolute right-3.5 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" />
            <input
              v-model="search"
              type="text"
              placeholder="بحث باسم المنتج، التصنيف، أو الكود..."
              class="w-full rounded-xl border border-gray-200 bg-slate-50/50 py-2.5 pr-10 pl-4 text-xs font-medium focus:border-[#10B981] focus:bg-white focus:outline-none sm:text-sm"
              @input="debouncedLoad"
            />
          </div>

          <div class="flex flex-wrap items-center gap-2">
            <select
              v-model="categoryFilter"
              class="rounded-xl border border-gray-200 bg-slate-50/50 px-3 py-2 text-xs font-bold text-slate-700 focus:border-[#10B981] focus:outline-none"
              @change="loadCatalog"
            >
              <option value="">كل التصنيفات</option>
              <option v-for="cat in categories" :key="cat" :value="cat">{{ cat }}</option>
            </select>

            <select
              v-model="availFilter"
              class="rounded-xl border border-gray-200 bg-slate-50/50 px-3 py-2 text-xs font-bold text-slate-700 focus:border-[#10B981] focus:outline-none"
              @change="loadCatalog"
            >
              <option value="all">جميع الحالات</option>
              <option value="available">متوفر فقط</option>
              <option value="unavailable">غير متوفر</option>
            </select>
          </div>
        </div>
      </div>

      <!-- Table -->
      <div class="overflow-hidden rounded-2xl border border-gray-100 bg-white">
        <div v-if="loading" class="p-10 text-center text-sm font-bold text-slate-400">جاري تحميل الكتالوج...</div>
        <div v-else-if="!items.length" class="p-12 text-center text-sm font-bold text-slate-400">
          لا توجد أصناف مضافة في الكتالوج حالياً. اضغط «إضافة منتج / خدمة» أو استورد ملف PDF / Excel / Word للبدء.
        </div>
        <div v-else class="overflow-x-auto">
          <table class="w-full min-w-[780px] text-start text-sm">
            <thead class="border-b border-gray-100 bg-slate-50/70 text-xs font-extrabold text-slate-500">
              <tr>
                <th class="px-4 py-3.5 text-start">{{ fieldLabel('name', 'المنتج / الخدمة') }}</th>
                <th v-if="isFieldEnabled('category')" class="px-4 py-3.5 text-start">{{ fieldLabel('category', 'التصنيف') }}</th>
                <th class="px-4 py-3.5 text-start">{{ fieldLabel('price', 'السعر') }}</th>
                <th v-for="cf in enabledCustomFields" :key="cf.key" class="px-4 py-3.5 text-start">{{ cf.label }}</th>
                <th class="px-4 py-3.5 text-start">التوفر</th>
                <th v-if="hasInstagramChannel" class="px-4 py-3.5 text-start">إنستقرام</th>
                <th class="px-4 py-3.5 text-end">الإجراءات</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
              <tr v-for="it in items" :key="it.id" class="transition hover:bg-slate-50/50">
                <td class="px-4 py-3.5">
                  <div class="flex items-center gap-3">
                    <img
                      v-if="it.image_url"
                      :src="it.image_url"
                      alt=""
                      class="h-11 w-11 shrink-0 rounded-xl border border-gray-200 object-cover"
                    />
                    <div class="min-w-0">
                      <p class="font-bold text-[#181A1F]">{{ it.name }}</p>
                      <p v-if="isFieldEnabled('description') && it.description" class="mt-0.5 max-w-md truncate text-xs text-slate-500">{{ it.description }}</p>
                      <div class="mt-0.5 flex flex-wrap items-center gap-2 text-[11px] text-slate-400">
                        <span v-if="isFieldEnabled('sku') && it.sku" class="font-mono" dir="ltr">SKU: {{ it.sku }}</span>
                        <span v-if="it.stock_quantity !== null && it.stock_quantity !== undefined" class="rounded bg-slate-100 px-1.5 py-0.5 font-bold text-slate-600">
                          المخزون: {{ it.stock_quantity }}
                        </span>
                        <span v-if="it.variants?.colors?.length" class="text-emerald-700 font-bold">
                          ألوان: {{ it.variants.colors.join('، ') }}
                        </span>
                        <span v-if="it.variants?.sizes?.length" class="text-sky-700 font-bold">
                          مقاسات: {{ it.variants.sizes.join('، ') }}
                        </span>
                        <span
                          v-if="it.effective_customization_options?.length"
                          class="inline-flex items-center gap-1 rounded-md bg-violet-50 px-1.5 py-0.5 font-extrabold text-violet-700"
                          :title="it.effective_customization_options.map((o: any) => o.label).join(' • ')"
                        >
                          ✨ {{ it.effective_customization_options.length }} خيارات تخصيص
                        </span>
                      </div>
                    </div>
                  </div>
                </td>
                <td v-if="isFieldEnabled('category')" class="px-4 py-3.5">
                  <span v-if="it.category" class="rounded-lg bg-slate-100 px-2.5 py-1 text-xs font-bold text-slate-700">{{ it.category }}</span>
                  <span v-else class="text-xs text-slate-400">عام</span>
                </td>
                <td class="px-4 py-3.5 font-black text-[#181A1F] whitespace-nowrap">
                  {{ it.price }} <span class="text-xs font-bold text-slate-500">{{ it.currency }}</span>
                </td>
                <td v-for="cf in enabledCustomFields" :key="cf.key" class="px-4 py-3.5 text-xs font-semibold text-slate-600">
                  {{ it.extra_fields?.[cf.key] || '—' }}
                </td>
                <td class="px-4 py-3.5">
                  <button type="button" @click="toggleAvailability(it)">
                    <UiStatusBadge
                      :label="it.is_available ? 'متوفر' : 'غير متوفر'"
                      :tone="it.is_available ? 'emerald' : 'slate'"
                      dot
                    />
                  </button>
                </td>
                <td v-if="hasInstagramChannel" class="px-4 py-3.5 whitespace-nowrap">
                  <a
                    v-if="it.instagram_publish_status === 'published' && it.instagram_permalink"
                    :href="it.instagram_permalink"
                    target="_blank"
                    class="inline-flex items-center gap-1 rounded-full bg-emerald-50 px-2.5 py-1 text-[11px] font-black text-emerald-700 hover:bg-emerald-100"
                    title="عرض المنشور على إنستقرام"
                  >
                    <span>● منشور</span>
                  </a>
                  <span
                    v-else-if="it.instagram_publish_status === 'published'"
                    class="inline-flex items-center gap-1 rounded-full bg-emerald-50 px-2.5 py-1 text-[11px] font-black text-emerald-700"
                  >
                    ● منشور
                  </span>
                  <span
                    v-else-if="it.instagram_publish_status === 'scheduled'"
                    class="inline-flex items-center gap-1 rounded-full bg-amber-50 px-2.5 py-1 text-[11px] font-black text-amber-700"
                    :title="it.instagram_scheduled_at ? `مجدول: ${it.instagram_scheduled_at}` : ''"
                  >
                    🕒 مجدول{{ it.instagram_scheduled_at ? ` (${it.instagram_scheduled_at})` : '' }}
                  </span>
                  <span
                    v-else-if="it.instagram_publish_status === 'failed'"
                    class="inline-flex items-center gap-1 rounded-full bg-rose-50 px-2.5 py-1 text-[11px] font-black text-rose-700"
                  >
                    ✕ فشل النشر
                  </span>
                  <span
                    v-else
                    class="inline-flex items-center gap-1 rounded-full bg-slate-100 px-2.5 py-1 text-[11px] font-bold text-slate-500"
                  >
                    ○ غير منشور
                  </span>
                </td>
                <td class="px-4 py-3.5">
                  <div class="flex items-center justify-end gap-1.5">
                    <button
                      v-if="hasInstagramChannel"
                      type="button"
                      class="inline-flex items-center gap-1 rounded-lg bg-emerald-50 px-2.5 py-1.5 text-[11px] font-black text-emerald-700 hover:bg-emerald-100"
                      title="نشر المنتج على إنستقرام"
                      @click="openPublishModal(it)"
                    >
                      <Instagram class="h-3.5 w-3.5" />
                      <span>نشر</span>
                    </button>
                    <NuxtLink
                      :to="`/company/social-publishing?product=${it.id}`"
                      class="inline-flex items-center gap-1 rounded-lg bg-indigo-50 px-2.5 py-1.5 text-[11px] font-black text-indigo-700 hover:bg-indigo-100"
                      title="نشر وجدولة المنتج عبر Buffer"
                    >
                      <Send class="h-3.5 w-3.5" />
                      <span>Buffer</span>
                    </NuxtLink>
                    <button
                      type="button"
                      class="rounded-lg bg-slate-100 p-1.5 text-slate-700 hover:bg-slate-200"
                      title="تعديل"
                      @click="openEditModal(it)"
                    >
                      <Pencil class="h-4 w-4" />
                    </button>
                    <button
                      type="button"
                      class="rounded-lg bg-rose-50 p-1.5 text-rose-600 hover:bg-rose-100"
                      title="حذف"
                      @click="removeItem(it)"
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

    <!-- TAB 2: CUSTOMIZATION RULES & INDUSTRY PRESETS -->
    <template v-else-if="activeTab === 'customizations'">
      <div class="space-y-5">
        <!-- Intro + Industry Presets -->
        <div class="rounded-2xl border border-gray-100 bg-white p-5 space-y-4">
          <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
            <div>
              <h2 class="text-base font-black text-[#181A1F]">خيارات التخصيص حسب مجال المتجر</h2>
              <p class="mt-0.5 text-xs text-slate-500">
                حدّد خطوات التخصيص التي يختارها العميل عند طلب المنتج (مثل اللون، النقش والعبارة، المقاس، التغليف أو رفع صورة) وطبّقها على قسم كامل أو كل المنتجات بضغطة زر.
              </p>
            </div>
            <button
              type="button"
              class="inline-flex shrink-0 items-center gap-1.5 rounded-xl border border-emerald-300 bg-emerald-50 px-3.5 py-2 text-xs font-black text-emerald-700 hover:bg-emerald-100"
              @click="addBlankCustomizationRule"
            >
              <Plus class="h-4 w-4" />
              <span>إنشاء قاعدة تخصيص جديدة</span>
            </button>
          </div>

          <div>
            <p class="mb-2.5 text-xs font-extrabold text-slate-500">قوالب جاهزة حسب مجالك (اضغط على مجالك لإضافة قاعدة جاهزة قابلة للتعديل):</p>
            <div class="grid grid-cols-1 gap-2.5 sm:grid-cols-2 lg:grid-cols-3">
              <button
                v-for="preset in customizationPresets"
                :key="preset.id"
                type="button"
                class="flex items-start gap-3 rounded-2xl border border-gray-200 bg-slate-50/60 p-3.5 text-start transition hover:border-[#10B981] hover:bg-emerald-50/50"
                @click="applyIndustryPresetToRules(preset)"
              >
                <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-white text-xl shadow-2xs">
                  {{ preset.icon }}
                </span>
                <div class="min-w-0">
                  <p class="text-xs font-black text-[#181A1F]">{{ preset.name }}</p>
                  <p class="mt-0.5 text-[11px] leading-relaxed text-slate-500">{{ preset.description }}</p>
                  <span class="mt-1.5 inline-block rounded-md bg-emerald-100/80 px-2 py-0.5 text-[10px] font-black text-emerald-800">
                    + تطبيق القالب ({{ preset.options?.length || 0 }} خطوات)
                  </span>
                </div>
              </button>
            </div>
          </div>
        </div>

        <!-- Active Rules Builder -->
        <div v-if="!customizationRules.length" class="rounded-2xl border border-dashed border-gray-200 bg-white p-10 text-center space-y-2">
          <p class="text-sm font-black text-slate-600">لا توجد قواعد تخصيص مفعّلة بعد</p>
          <p class="text-xs text-slate-400">
            اختر أحد القوالب الجاهزة بالأعلى (مثل «أكواب وهدايا بالنقش») أو اضغط «إنشاء قاعدة تخصيص جديدة» للبدء.
          </p>
        </div>

        <div
          v-for="(rule, rIdx) in customizationRules"
          :key="rule.id + '_' + rIdx"
          class="rounded-2xl border bg-white p-5 space-y-4 transition"
          :class="rule.enabled ? 'border-gray-200' : 'border-gray-100 opacity-70'"
        >
          <div class="grid grid-cols-1 gap-3 border-b border-gray-100 pb-4 md:grid-cols-12 md:items-end">
            <div class="md:col-span-4">
              <label class="mb-1 block text-[11px] font-extrabold text-slate-500">اسم القاعدة</label>
              <input
                v-model="rule.name"
                type="text"
                placeholder="مثال: تخصيص الأكواب بالنقش"
                class="w-full rounded-xl border border-gray-200 px-3 py-2 text-xs font-bold focus:border-[#10B981] focus:outline-none"
              />
            </div>

            <div class="md:col-span-3">
              <label class="mb-1 block text-[11px] font-extrabold text-slate-500">نطاق التطبيق</label>
              <select
                v-model="rule.scope"
                class="w-full rounded-xl border border-gray-200 bg-white px-3 py-2 text-xs font-bold focus:border-[#10B981] focus:outline-none"
              >
                <option value="all">جميع المنتجات في المتجر</option>
                <option value="category">تصنيف / قسم محدد فقط</option>
              </select>
            </div>

            <div v-if="rule.scope === 'category'" class="md:col-span-3">
              <label class="mb-1 block text-[11px] font-extrabold text-slate-500">التصنيف المستهدف</label>
              <input
                v-model="rule.category"
                list="catalog-categories-datalist"
                type="text"
                placeholder="اختر أو اكتب اسم التصنيف..."
                class="w-full rounded-xl border border-gray-200 px-3 py-2 text-xs font-bold focus:border-[#10B981] focus:outline-none"
              />
            </div>

            <div :class="rule.scope === 'category' ? 'md:col-span-2' : 'md:col-span-5'" class="flex items-center justify-end gap-3 pb-1">
              <label class="inline-flex cursor-pointer items-center gap-1.5 text-xs font-extrabold text-slate-700">
                <input v-model="rule.enabled" type="checkbox" class="h-4 w-4 accent-[#10B981]" />
                <span>مفعّلة</span>
              </label>
              <button
                type="button"
                class="rounded-lg bg-rose-50 p-1.5 text-rose-600 hover:bg-rose-100"
                title="حذف القاعدة"
                @click="customizationRules.splice(rIdx, 1)"
              >
                <Trash2 class="h-4 w-4" />
              </button>
            </div>
          </div>

          <CatalogCustomizationEditor
            v-model="rule.options"
            :currency="settingsForm.default_currency || 'ر.س'"
          />
        </div>

        <datalist id="catalog-categories-datalist">
          <option v-for="cat in categories" :key="cat" :value="cat" />
        </datalist>

        <div class="flex items-center justify-between rounded-2xl border border-emerald-100 bg-emerald-50/50 p-4">
          <p class="text-xs font-bold text-emerald-900">
            💡 يمكنك أيضاً إضافة أو تخصيص خطوات مخصصة لمنتج واحد فقط من داخل نافذة تعديل المنتج.
          </p>
          <button
            type="button"
            :disabled="savingCustomizations"
            class="inline-flex shrink-0 items-center gap-2 rounded-xl bg-[#10B981] px-5 py-2.5 text-xs font-black text-white hover:bg-[#059669] disabled:opacity-60 sm:text-sm"
            @click="saveCustomizationRules"
          >
            <Save class="h-4 w-4" />
            <span>{{ savingCustomizations ? 'جاري الحفظ...' : 'حفظ قواعد التخصيص' }}</span>
          </button>
        </div>
      </div>
    </template>

    <!-- TAB 3: FIELD SETTINGS -->
    <template v-else-if="activeTab === 'settings'">
      <div class="rounded-2xl border border-gray-100 bg-white p-5 space-y-5">
        <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
          <div>
            <h2 class="text-base font-black text-[#181A1F]">الحقول المطلوبة والمقروءة في الكتالوج</h2>
            <p class="mt-0.5 text-xs text-slate-500">
              يُبنى نموذج الإضافة اليدوية واستيراد ملفات PDF و Excel و Word تلقائياً حسب هذه الحقول.
            </p>
          </div>
          <div class="flex items-center gap-2">
            <label class="text-xs font-extrabold text-slate-600">العملة الافتراضية:</label>
            <input
              v-model="settingsForm.default_currency"
              type="text"
              class="w-24 rounded-xl border border-gray-200 px-3 py-1.5 text-xs font-bold focus:border-[#10B981] focus:outline-none"
              placeholder="ر.س"
            />
          </div>
        </div>

        <!-- Quick Presets -->
        <div>
          <p class="mb-2 text-xs font-extrabold text-slate-500">إضافة سريعة لحقول إضافية شائعة:</p>
          <div class="flex flex-wrap gap-2">
            <button
              v-for="preset in presets"
              :key="preset.key"
              type="button"
              class="inline-flex items-center gap-1 rounded-xl border border-gray-200 bg-slate-50 px-3 py-1.5 text-xs font-bold text-slate-700 transition hover:border-emerald-300 hover:bg-emerald-50 hover:text-emerald-700"
              @click="addPresetField(preset)"
            >
              <Plus class="h-3.5 w-3.5" />
              <span>{{ preset.label }}</span>
            </button>
            <button
              type="button"
              class="inline-flex items-center gap-1 rounded-xl border border-emerald-300 bg-emerald-50 px-3 py-1.5 text-xs font-black text-emerald-700 hover:bg-emerald-100"
              @click="addCustomField"
            >
              <Plus class="h-3.5 w-3.5" />
              <span>حقل مخصص جديد</span>
            </button>
          </div>
        </div>

        <!-- Fields List -->
        <div class="space-y-3">
          <div
            v-for="(field, idx) in settingsForm.fields"
            :key="field.key + '_' + idx"
            class="rounded-2xl border p-4 transition"
            :class="field.enabled ? 'border-gray-200 bg-white' : 'border-gray-100 bg-slate-50/60 opacity-70'"
          >
            <div class="grid grid-cols-1 gap-3 md:grid-cols-12 md:items-end">
              <div class="md:col-span-3">
                <label class="mb-1 block text-[11px] font-extrabold text-slate-500">
                  اسم الحقل (يظهر في النموذج ويُقرأ من الملف)
                </label>
                <input
                  v-model="field.label"
                  type="text"
                  class="w-full rounded-xl border border-gray-200 px-3 py-2 text-xs font-bold focus:border-[#10B981] focus:outline-none"
                />
              </div>

              <div class="md:col-span-2">
                <label class="mb-1 block text-[11px] font-extrabold text-slate-500">نوع الحقل</label>
                <select
                  v-model="field.type"
                  :disabled="field.key === 'name' || field.key === 'price'"
                  class="w-full rounded-xl border border-gray-200 bg-white px-3 py-2 text-xs font-bold focus:border-[#10B981] focus:outline-none disabled:bg-slate-100"
                >
                  <option value="text">نص</option>
                  <option value="number">رقم</option>
                  <option value="textarea">نص طويل</option>
                </select>
              </div>

              <div class="md:col-span-3">
                <label class="mb-1 block text-[11px] font-extrabold text-slate-500">مثال / تلميح الإدخال</label>
                <input
                  v-model="field.placeholder"
                  type="text"
                  class="w-full rounded-xl border border-gray-200 px-3 py-2 text-xs focus:border-[#10B981] focus:outline-none"
                />
              </div>

              <div class="md:col-span-2">
                <label class="mb-1 block text-[11px] font-extrabold text-slate-500">مرادفات في الملف</label>
                <input
                  v-model="field.aliases"
                  type="text"
                  class="w-full rounded-xl border border-gray-200 px-3 py-2 text-xs focus:border-[#10B981] focus:outline-none"
                  placeholder="مثال: المقاس, size"
                />
              </div>

              <div class="md:col-span-2 flex flex-wrap items-center justify-end gap-3 pt-1">
                <label class="inline-flex cursor-pointer items-center gap-1.5 text-xs font-bold text-slate-700">
                  <input
                    v-model="field.enabled"
                    type="checkbox"
                    :disabled="field.key === 'name' || field.key === 'price'"
                    class="h-4 w-4 accent-[#10B981]"
                  />
                  <span>مفعّل</span>
                </label>
                <label class="inline-flex cursor-pointer items-center gap-1.5 text-xs font-bold text-slate-700">
                  <input
                    v-model="field.required"
                    type="checkbox"
                    :disabled="field.key === 'name' || field.key === 'price' || !field.enabled"
                    class="h-4 w-4 accent-[#10B981]"
                  />
                  <span>إلزامي</span>
                </label>
                <button
                  v-if="!field.is_core"
                  type="button"
                  class="rounded-lg bg-rose-50 p-1.5 text-rose-600 hover:bg-rose-100"
                  title="حذف الحقل"
                  @click="settingsForm.fields.splice(idx, 1)"
                >
                  <Trash2 class="h-4 w-4" />
                </button>
              </div>
            </div>
          </div>
        </div>

        <div class="flex justify-end pt-2">
          <button
            type="button"
            :disabled="savingSettings"
            class="inline-flex items-center gap-2 rounded-xl bg-[#10B981] px-5 py-2.5 text-xs font-black text-white hover:bg-[#059669] disabled:opacity-60 sm:text-sm"
            @click="saveSettings"
          >
            <Save class="h-4 w-4" />
            <span>{{ savingSettings ? 'جاري الحفظ...' : 'حفظ إعدادات الحقول' }}</span>
          </button>
        </div>
      </div>
    </template>

    <!-- Dynamic Manual Add/Edit Modal -->
    <UiModalDialog
      :open="modalOpen"
      :title="editingId ? 'تعديل الصنف' : 'إضافة منتج أو خدمة للكتالوج'"
      max-width="max-w-3xl"
      @close="modalOpen = false"
    >
      <div class="space-y-4">
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
          <div
            v-for="field in enabledFields"
            :key="field.key"
            :class="field.type === 'textarea' || field.key === 'name' ? 'sm:col-span-2' : ''"
          >
            <label class="mb-1 block text-xs font-extrabold text-slate-700">
              {{ field.label }}
              <span v-if="field.required" class="text-rose-500">*</span>
              <span v-else class="text-slate-400">(اختياري)</span>
            </label>

            <textarea
              v-if="field.type === 'textarea'"
              :value="getFieldValue(field)"
              rows="2"
              :placeholder="field.placeholder"
              class="w-full rounded-xl border border-gray-200 px-3 py-2 text-sm focus:border-[#10B981] focus:outline-none"
              @input="setFieldValue(field, ($event.target as HTMLTextAreaElement).value)"
            ></textarea>

            <input
              v-else-if="field.type === 'number'"
              :value="getFieldValue(field)"
              type="number"
              min="0"
              step="0.01"
              :placeholder="field.placeholder"
              class="w-full rounded-xl border border-gray-200 px-3 py-2 text-sm focus:border-[#10B981] focus:outline-none"
              @input="setFieldValue(field, ($event.target as HTMLInputElement).value)"
            />

            <input
              v-else
              :value="getFieldValue(field)"
              type="text"
              :dir="field.key === 'sku' ? 'ltr' : undefined"
              :placeholder="field.placeholder"
              class="w-full rounded-xl border border-gray-200 px-3 py-2 text-sm focus:border-[#10B981] focus:outline-none"
              @input="setFieldValue(field, ($event.target as HTMLInputElement).value)"
            />
          </div>

          <!-- Stock, Media & Instagram Variants -->
          <div class="sm:col-span-2 rounded-2xl border border-gray-200 bg-slate-50/50 p-4 space-y-3">
            <p class="text-xs font-black text-[#181A1F]">صور المنتج، المخزون، والخيارات (للمتجر وإنستقرام)</p>

            <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
              <div>
                <label class="mb-1 block text-xs font-extrabold text-slate-700">كمية المخزون (اتركه فارغاً لمخزون مفتوح)</label>
                <input
                  v-model="form.stock_quantity"
                  type="number"
                  min="0"
                  placeholder="مثال: 20"
                  class="w-full rounded-xl border border-gray-200 bg-white px-3 py-2 text-sm focus:border-[#10B981] focus:outline-none"
                />
              </div>
              <div>
                <label class="mb-1 block text-xs font-extrabold text-slate-700">رابط الصورة الرئيسية (HTTPS)</label>
                <input
                  v-model="form.image_url"
                  type="url"
                  dir="ltr"
                  placeholder="https://..."
                  class="w-full rounded-xl border border-gray-200 bg-white px-3 py-2 text-sm focus:border-[#10B981] focus:outline-none"
                />
              </div>
              <div v-if="editingId" class="sm:col-span-2 flex flex-wrap items-center gap-2">
                <label class="inline-flex cursor-pointer items-center gap-1.5 rounded-xl border border-emerald-200 bg-emerald-50 px-3 py-1.5 text-xs font-extrabold text-emerald-700 hover:bg-emerald-100">
                  <ImagePlus class="h-4 w-4" />
                  <span>{{ uploadingImage ? 'جاري الرفع...' : 'رفع صورة مباشرة للمنتج' }}</span>
                  <input type="file" accept="image/*" class="hidden" @change="uploadProductImage" />
                </label>
                <span class="text-[11px] text-slate-400">يتم توليد رابط HTTPS تلقائياً لاستخدامه في نشر إنستقرام.</span>
              </div>
              <div class="sm:col-span-2">
                <label class="mb-1 block text-xs font-extrabold text-slate-700">روابط صور إضافية للكاروسيل (رابط في كل سطر)</label>
                <textarea
                  v-model="form.gallery_text"
                  rows="2"
                  dir="ltr"
                  placeholder="https://.../photo1.jpg&#10;https://.../photo2.jpg"
                  class="w-full rounded-xl border border-gray-200 bg-white px-3 py-2 text-xs focus:border-[#10B981] focus:outline-none"
                ></textarea>
              </div>
              <div>
                <label class="mb-1 block text-xs font-extrabold text-slate-700">الألوان المتاحة (مفصولة بفاصلة)</label>
                <input
                  v-model="form.colors_text"
                  type="text"
                  placeholder="أسود، أبيض، كحلي"
                  class="w-full rounded-xl border border-gray-200 bg-white px-3 py-2 text-xs focus:border-[#10B981] focus:outline-none"
                />
              </div>
              <div>
                <label class="mb-1 block text-xs font-extrabold text-slate-700">المقاسات المتاحة (مفصولة بفاصلة)</label>
                <input
                  v-model="form.sizes_text"
                  type="text"
                  placeholder="S، M، L، XL"
                  class="w-full rounded-xl border border-gray-200 bg-white px-3 py-2 text-xs focus:border-[#10B981] focus:outline-none"
                />
              </div>
            </div>
          </div>

          <!-- Product-Specific Customization Options -->
          <div class="sm:col-span-2 rounded-2xl border border-violet-200/80 bg-violet-50/30 p-4 space-y-3">
            <div class="flex flex-wrap items-center justify-between gap-2">
              <div>
                <p class="text-xs font-black text-[#181A1F]">✨ خيارات تخصيص هذا المنتج (لون، نقش، عبارة، تغليف...)</p>
                <p class="text-[11px] text-slate-500">
                  تُضاف فوق قواعد التصنيف العامة أو تستبدلها لهذا المنتج فقط.
                </p>
              </div>
              <select
                class="rounded-xl border border-violet-200 bg-white px-2.5 py-1.5 text-[11px] font-black text-violet-700 focus:border-violet-400 focus:outline-none"
                @change="onPickItemPreset($event)"
              >
                <option value="">+ تحميل قالب جاهز...</option>
                <option v-for="p in customizationPresets" :key="p.id" :value="p.id">
                  {{ p.icon }} {{ p.name }}
                </option>
              </select>
            </div>

            <div
              v-if="inheritedRuleOptionsForForm.length"
              class="rounded-xl border border-emerald-200 bg-emerald-50/70 px-3 py-2 text-[11px] font-bold text-emerald-800"
            >
              يرث هذا المنتج تلقائياً {{ inheritedRuleOptionsForForm.length }} خيار(ات) من قواعد المتجر/التصنيف:
              <span class="font-black">{{ inheritedRuleOptionsForForm.map((o: any) => o.label).join(' • ') }}</span>
            </div>

            <CatalogCustomizationEditor
              v-model="form.customization_options"
              :currency="form.currency || settingsForm.default_currency || 'ر.س'"
              empty-text="لا توجد خيارات تخصيص خاصة بهذا المنتج وحده (سيعتمد على قواعد التصنيف إن وُجدت)."
            />
          </div>

          <div class="sm:col-span-2">
            <label class="flex cursor-pointer items-center gap-2 text-xs font-extrabold text-slate-700">
              <input v-model="form.is_available" type="checkbox" class="h-4 w-4 accent-[#10B981]" />
              <span>الصنف متوفر حالياً للعملاء</span>
            </label>
          </div>
        </div>

        <div class="flex justify-end gap-2 pt-2">
          <button type="button" class="rounded-xl border border-gray-200 px-4 py-2 text-xs font-bold text-slate-600" @click="modalOpen = false">إلغاء</button>
          <button
            type="button"
            :disabled="saving"
            class="rounded-xl bg-[#10B981] px-5 py-2 text-xs font-black text-white hover:bg-[#059669] disabled:opacity-60"
            @click="saveItem"
          >
            {{ saving ? 'جاري الحفظ...' : (editingId ? 'حفظ التعديلات' : 'إضافة للكتالوج') }}
          </button>
        </div>
      </div>
    </UiModalDialog>

    <!-- Publish Product to Instagram Modal -->
    <UiModalDialog
      :open="publishModalOpen"
      :title="`نشر «${publishTarget?.name || ''}» على إنستقرام`"
      @close="publishModalOpen = false"
    >
      <div class="space-y-4">
        <div class="grid grid-cols-3 gap-2">
          <button
            v-for="pt in ([{ key: 'feed', label: 'بوست صورة' }, { key: 'carousel', label: 'ألبوم صور' }, { key: 'story', label: 'ستوري (Story)' }] as const)"
            :key="pt.key"
            type="button"
            class="rounded-xl border px-3 py-2 text-xs font-black transition"
            :class="publishForm.post_type === pt.key ? 'border-[#10B981] bg-emerald-50 text-emerald-800' : 'border-gray-200 text-slate-600'"
            @click="publishForm.post_type = pt.key"
          >
            {{ pt.label }}
          </button>
        </div>

        <!-- Media URLs: upload from file, paste image, or type URL -->
        <div>
          <div class="mb-1 flex items-center justify-between gap-2">
            <label class="text-xs font-extrabold text-slate-700">صور المنشور</label>
            <label
              class="inline-flex cursor-pointer items-center gap-1 rounded-lg bg-slate-100 px-2.5 py-1 text-[11px] font-black text-slate-700 hover:bg-slate-200"
              :class="{ 'opacity-60 pointer-events-none': uploadingMediaFile }"
            >
              <ImagePlus class="h-3.5 w-3.5" />
              <span>{{ uploadingMediaFile ? 'جاري الرفع...' : 'رفع من الملفات' }}</span>
              <input
                type="file"
                accept="image/jpeg,image/png,image/webp,video/mp4,video/quicktime"
                multiple
                class="hidden"
                @change="onPublishMediaFilePick"
              />
            </label>
          </div>

          <!-- Paste zone + URL textarea -->
          <div
            class="relative w-full rounded-xl border-2 border-dashed border-gray-200 bg-gray-50 transition-colors"
            :class="{ 'border-emerald-400 bg-emerald-50': mediaPasteHover }"
            @dragover.prevent="mediaPasteHover = true"
            @dragleave="mediaPasteHover = false"
            @drop.prevent="onPublishMediaDrop"
            @paste.capture="onPublishMediaPaste"
          >
            <textarea
              v-model="publishForm.media_text"
              rows="3"
              dir="ltr"
              placeholder="الصق رابطاً (https://...) أو اسحب صورة هنا أو استخدم زر الرفع أعلاه"
              class="w-full rounded-xl bg-transparent px-3 py-2 text-xs focus:outline-none"
              @paste.stop="onPublishMediaPaste"
            ></textarea>
            <div v-if="mediaPasteHover" class="pointer-events-none absolute inset-0 flex items-center justify-center rounded-xl text-xs font-black text-emerald-700">
              أفلت الملف هنا لرفعه
            </div>
          </div>

          <!-- Thumbnail strip -->
          <div v-if="publishMediaPreviews.length" class="mt-2 flex flex-wrap gap-2">
            <div
              v-for="(thumb, i) in publishMediaPreviews"
              :key="i"
              class="group relative h-14 w-14 overflow-hidden rounded-lg border border-gray-200"
            >
              <img :src="thumb" class="h-full w-full object-cover" />
              <button
                type="button"
                class="absolute inset-0 hidden items-center justify-center bg-black/40 text-white group-hover:flex"
                @click="removePublishMediaPreview(i)"
              >✕</button>
            </div>
          </div>
        </div>

        <div v-if="publishForm.post_type !== 'story'">
          <div class="mb-1 flex items-center justify-between gap-2">
            <label class="text-xs font-extrabold text-slate-700">النص التسويقي (Caption)</label>
            <button
              type="button"
              :disabled="generatingCaption"
              class="inline-flex items-center gap-1 rounded-lg bg-emerald-50 px-2.5 py-1 text-[11px] font-black text-emerald-700 hover:bg-emerald-100"
              @click="generateAiCaption"
            >
              <Sparkles class="h-3.5 w-3.5" />
              <span>{{ generatingCaption ? 'جاري التوليد...' : 'توليد كابشن بالذكاء' }}</span>
            </button>
          </div>
          <textarea
            v-model="publishForm.caption"
            rows="4"
            class="w-full rounded-xl border border-gray-200 px-3 py-2 text-xs focus:border-[#10B981] focus:outline-none"
          ></textarea>
        </div>

        <div class="grid grid-cols-2 gap-3">
          <div>
            <label class="mb-1 block text-xs font-extrabold text-slate-700">وقت النشر</label>
            <select v-model="publishForm.action" class="w-full rounded-xl border border-gray-200 px-3 py-2 text-xs font-bold">
              <option value="publish_now">نشر الآن مباشرة</option>
              <option value="schedule">جدولة لوقت محدد</option>
              <option value="draft">حفظ كمسودة</option>
            </select>
          </div>
          <div v-if="publishForm.action === 'schedule'">
            <label class="mb-1 block text-xs font-extrabold text-slate-700">موعد الجدولة</label>
            <input v-model="publishForm.scheduled_at" type="datetime-local" class="w-full rounded-xl border border-gray-200 px-3 py-2 text-xs font-bold" />
          </div>
        </div>

        <div class="flex justify-end gap-2 pt-2">
          <button type="button" class="rounded-xl border border-gray-200 px-4 py-2 text-xs font-bold text-slate-600" @click="publishModalOpen = false">إلغاء</button>
          <button
            type="button"
            :disabled="publishingPost"
            class="inline-flex items-center gap-1.5 rounded-xl bg-[#10B981] px-5 py-2 text-xs font-black text-white hover:bg-[#059669] disabled:opacity-60"
            @click="submitPublishToInstagram"
          >
            <Send class="h-3.5 w-3.5" />
            <span>{{ publishingPost ? 'جاري التنفيذ...' : 'تنفيذ الآن' }}</span>
          </button>
        </div>
      </div>
    </UiModalDialog>

    <!-- File Import Modal (PDF / Excel / Word) -->
    <UiModalDialog
      :open="importModalOpen"
      title="استيراد الأصناف من ملف (PDF / Excel / Word)"
      max-width="max-w-3xl"
      @close="importModalOpen = false"
    >
      <div class="space-y-4">
        <div class="rounded-xl border border-emerald-100 bg-emerald-50/70 p-3 text-xs text-emerald-900">
          <p class="font-black">الحقول التي سيتم استخراجها من الملف حسب إعداداتك:</p>
          <div class="mt-1.5 flex flex-wrap gap-1.5">
            <span
              v-for="f in enabledFields"
              :key="f.key"
              class="rounded-lg bg-white px-2.5 py-1 text-[11px] font-bold text-emerald-800 shadow-2xs"
            >
              {{ f.label }}
            </span>
          </div>
        </div>

        <div class="flex flex-col gap-3 sm:flex-row sm:items-center">
          <input
            ref="fileInputRef"
            type="file"
            accept=".pdf,.xlsx,.xls,.csv,.docx,.doc,.txt"
            class="block w-full text-xs text-slate-600 file:ml-3 file:rounded-xl file:border-0 file:bg-slate-100 file:px-4 file:py-2 file:text-xs file:font-black file:text-slate-700 hover:file:bg-slate-200"
            @change="onFileSelected"
          />
          <button
            type="button"
            :disabled="!selectedFile || previewingImport"
            class="shrink-0 rounded-xl bg-[#181A1F] px-4 py-2 text-xs font-black text-white hover:bg-slate-800 disabled:opacity-50"
            @click="previewImport"
          >
            {{ previewingImport ? 'جاري التحليل...' : 'قراءة ومعاينة الملف' }}
          </button>
        </div>

        <div v-if="importWarnings.length" class="rounded-xl border border-amber-200 bg-amber-50 p-3 text-xs font-bold text-amber-800">
          <p v-for="(w, i) in importWarnings" :key="i">{{ w }}</p>
        </div>

        <div v-if="previewItems.length" class="space-y-3">
          <div class="flex flex-wrap items-center justify-between gap-2">
            <p class="text-xs font-black text-slate-700">تم استخراج {{ previewItems.length }} صنف:</p>
            <label class="inline-flex cursor-pointer items-center gap-2 text-xs font-bold text-rose-600">
              <input v-model="replaceExistingOnImport" type="checkbox" class="h-4 w-4 accent-rose-600" />
              <span>استبدال الكتالوج الحالي بالكامل</span>
            </label>
          </div>

          <div class="max-h-72 overflow-auto rounded-xl border border-gray-200">
            <table class="w-full text-start text-xs">
              <thead class="sticky top-0 bg-slate-50 font-extrabold text-slate-600">
                <tr>
                  <th class="px-3 py-2 text-start">{{ fieldLabel('name', 'المنتج') }}</th>
                  <th class="px-3 py-2 text-start">{{ fieldLabel('price', 'السعر') }}</th>
                  <th v-if="isFieldEnabled('category')" class="px-3 py-2 text-start">{{ fieldLabel('category', 'التصنيف') }}</th>
                  <th v-for="cf in enabledCustomFields" :key="cf.key" class="px-3 py-2 text-start">{{ cf.label }}</th>
                  <th class="px-3 py-2 text-end">حذف</th>
                </tr>
              </thead>
              <tbody class="divide-y divide-gray-100">
                <tr v-for="(row, rIdx) in previewItems" :key="rIdx">
                  <td class="px-3 py-2 font-bold text-[#181A1F]">{{ row.name }}</td>
                  <td class="px-3 py-2 whitespace-nowrap">{{ row.price }} {{ row.currency }}</td>
                  <td v-if="isFieldEnabled('category')" class="px-3 py-2">{{ row.category || '—' }}</td>
                  <td v-for="cf in enabledCustomFields" :key="cf.key" class="px-3 py-2">
                    {{ row.extra_fields?.[cf.key] || '—' }}
                  </td>
                  <td class="px-3 py-2 text-end">
                    <button type="button" class="text-rose-500 hover:text-rose-700" @click="previewItems.splice(rIdx, 1)">
                      <Trash2 class="h-3.5 w-3.5" />
                    </button>
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
        </div>

        <div class="flex justify-end gap-2 pt-2">
          <button type="button" class="rounded-xl border border-gray-200 px-4 py-2 text-xs font-bold text-slate-600" @click="importModalOpen = false">إغلاق</button>
          <button
            v-if="previewItems.length"
            type="button"
            :disabled="confirmingImport"
            class="rounded-xl bg-[#10B981] px-5 py-2 text-xs font-black text-white hover:bg-[#059669] disabled:opacity-60"
            @click="confirmImport"
          >
            {{ confirmingImport ? 'جاري الاستيراد...' : `اعتماد واستيراد (${previewItems.length})` }}
          </button>
        </div>
      </div>
    </UiModalDialog>
  </div>
</template>

<script setup lang="ts">
import { Plus, Search, Pencil, Trash2, FileUp, SlidersHorizontal, Package, Save, Instagram, ImagePlus, Sparkles, Send, Copy, ExternalLink } from 'lucide-vue-next'

definePageMeta({
  layout: 'company',
  middleware: 'auth',
})

const { request, extractErrorMessage } = useApi()
const { hasChannel, activeCompany } = useAuth()
const toast = useToast()
const hasInstagramChannel = computed(() => hasChannel('instagram'))
const storefrontUrl = computed(() => {
  const slug = activeCompany.value?.slug
  if (!slug) return ''
  if (process.client) return `${window.location.origin}/store/${slug}`
  return `/store/${slug}`
})

const copyStorefrontUrl = async () => {
  if (!storefrontUrl.value) return
  try {
    await navigator.clipboard.writeText(storefrontUrl.value)
    toast.success('تم نسخ رابط المتجر بنجاح!', storefrontUrl.value)
  } catch {
    toast.info('رابط المتجر:', storefrontUrl.value)
  }
}

const activeTab = ref<'items' | 'customizations' | 'settings'>('items')
const loading = ref(true)
const saving = ref(false)
const savingSettings = ref(false)
const savingCustomizations = ref(false)
const items = ref<any[]>([])
const counts = ref<any>({ all: 0, available: 0, unavailable: 0 })
const categories = ref<string[]>([])
const customizationRules = ref<any[]>([])
const customizationPresets = ref<any[]>([])
const search = ref('')
const categoryFilter = ref('')
const availFilter = ref('all')

const settingsForm = ref<{
  fields: any[]
  default_currency: string
}>({
  fields: [],
  default_currency: 'ر.س',
})
const presets = ref<any[]>([])

const enabledFields = computed(() => settingsForm.value.fields.filter((f) => f.enabled !== false))
const enabledCustomFields = computed(() => enabledFields.value.filter((f) => !f.is_core))
const isFieldEnabled = (key: string) => enabledFields.value.some((f) => f.key === key)
const fieldLabel = (key: string, fallback: string) => {
  const f = settingsForm.value.fields.find((x) => x.key === key)
  return f?.label || fallback
}

const modalOpen = ref(false)
const editingId = ref<number | null>(null)
const uploadingImage = ref(false)
const form = ref<any>({
  name: '',
  category: '',
  sku: '',
  price: 0,
  currency: 'ر.س',
  description: '',
  image_url: '',
  gallery_text: '',
  stock_quantity: '',
  colors_text: '',
  sizes_text: '',
  customization_options: [],
  extra_fields: {},
  is_available: true,
})

const inheritedRuleOptionsForForm = computed(() => {
  const cat = String(form.value.category || '').trim().toLowerCase()
  const out: any[] = []
  const seen = new Set<string>()
  for (const r of customizationRules.value) {
    if (!r?.enabled) continue
    const matches = r.scope === 'all' || (r.scope === 'category' && cat !== '' && String(r.category || '').trim().toLowerCase() === cat)
    if (!matches) continue
    for (const opt of (r.options || [])) {
      if (opt?.label && !seen.has(opt.key || opt.label)) {
        seen.add(opt.key || opt.label)
        out.push(opt)
      }
    }
  }
  return out
})

const publishModalOpen = ref(false)
const publishTarget = ref<any>(null)
const generatingCaption = ref(false)
const publishingPost = ref(false)
const uploadingMediaFile = ref(false)
const mediaPasteHover = ref(false)
const publishMediaPreviews = ref<string[]>([])
const publishForm = ref({
  post_type: 'feed' as 'feed' | 'carousel' | 'story',
  caption: '',
  media_text: '',
  action: 'publish_now' as 'publish_now' | 'schedule' | 'draft',
  scheduled_at: '',
})

const getFieldValue = (field: any) => {
  if (field.is_core) {
    return form.value[field.key] ?? ''
  }
  return form.value.extra_fields?.[field.key] ?? ''
}

const setFieldValue = (field: any, val: any) => {
  if (field.is_core) {
    form.value[field.key] = field.type === 'number' ? Number(val || 0) : val
  } else {
    if (!form.value.extra_fields) form.value.extra_fields = {}
    form.value.extra_fields[field.key] = val
  }
}

// File Import state
const importModalOpen = ref(false)
const fileInputRef = ref<HTMLInputElement | null>(null)
const selectedFile = ref<File | null>(null)
const previewingImport = ref(false)
const confirmingImport = ref(false)
const previewItems = ref<any[]>([])
const importWarnings = ref<string[]>([])
const replaceExistingOnImport = ref(false)

let timer: any = null
const debouncedLoad = () => {
  clearTimeout(timer)
  timer = setTimeout(loadCatalog, 300)
}

const applySettingsPayload = (s: any) => {
  if (!s) return
  settingsForm.value = {
    fields: JSON.parse(JSON.stringify(s.fields || [])),
    default_currency: s.default_currency || 'ر.س',
  }
  presets.value = s.presets || []
}

const loadCatalog = async () => {
  loading.value = true
  try {
    const params = new URLSearchParams()
    if (availFilter.value !== 'all') params.set('availability', availFilter.value)
    if (categoryFilter.value) params.set('category', categoryFilter.value)
    if (search.value.trim()) params.set('search', search.value.trim())

    const res = await request<any>(`/company/catalog?${params.toString()}`)
    items.value = res.items || []
    counts.value = res.counts || {}
    categories.value = res.categories || []
    if (Array.isArray(res.customization_rules)) {
      customizationRules.value = JSON.parse(JSON.stringify(res.customization_rules))
    }
    if (Array.isArray(res.customization_presets)) {
      customizationPresets.value = res.customization_presets
    }
    if (res.settings) {
      applySettingsPayload(res.settings)
    }
  } catch (err: any) {
    toast.error('تعذر تحميل الكتالوج', extractErrorMessage(err))
  } finally {
    loading.value = false
  }
}

const addPresetField = (preset: any) => {
  const exists = settingsForm.value.fields.some((f) => f.key === preset.key || f.label === preset.label)
  if (exists) {
    toast.info('موجود مسبقاً', `الحقل «${preset.label}» مضاف بالفعل.`)
    return
  }
  settingsForm.value.fields.push({
    key: preset.key,
    label: preset.label,
    type: preset.type || 'text',
    required: Boolean(preset.required),
    enabled: true,
    is_core: false,
    placeholder: preset.placeholder || '',
    aliases: preset.aliases || '',
  })
}

const addCustomField = () => {
  const num = settingsForm.value.fields.filter((f) => !f.is_core).length + 1
  settingsForm.value.fields.push({
    key: `custom_${Date.now()}_${num}`,
    label: '',
    type: 'text',
    required: false,
    enabled: true,
    is_core: false,
    placeholder: '',
    aliases: '',
  })
}

const saveSettings = async () => {
  if (settingsForm.value.fields.some((f) => !String(f.label || '').trim())) {
    toast.warning('تنبيه', 'يرجى كتابة اسم لكل حقل مضاف.')
    return
  }
  savingSettings.value = true
  try {
    const res = await request<any>('/company/catalog/settings', {
      method: 'PUT',
      body: settingsForm.value,
    })
    applySettingsPayload(res)
    toast.success(res.message || 'تم حفظ إعدادات الحقول')
  } catch (err: any) {
    toast.error('تعذر حفظ الإعدادات', extractErrorMessage(err))
  } finally {
    savingSettings.value = false
  }
}

const addBlankCustomizationRule = () => {
  customizationRules.value.push({
    id: `rule_${Date.now()}`,
    name: '',
    scope: categories.value.length ? 'category' : 'all',
    category: categories.value[0] || '',
    enabled: true,
    options: [
      {
        key: `opt_${Date.now()}`,
        label: '',
        type: 'choice',
        required: true,
        prompt: '',
        placeholder: '',
        price_delta: 0,
        choices: [
          { label: '', price_delta: 0 },
          { label: '', price_delta: 0 },
        ],
      },
    ],
  })
}

const applyIndustryPresetToRules = (preset: any) => {
  const matchedCategory = categories.value.find(
    (c) => preset.default_category_hint && c.includes(preset.default_category_hint.split(' ')[0]),
  )
  customizationRules.value.push({
    id: `${preset.id}_${Date.now()}`,
    name: `تخصيص: ${preset.name}`,
    scope: matchedCategory ? 'category' : 'all',
    category: matchedCategory || '',
    enabled: true,
    options: JSON.parse(JSON.stringify(preset.options || [])),
  })
  toast.success(`تمت إضافة قالب «${preset.name}»`, 'يمكنك تعديل الخيارات أو الأسعار ثم الضغط على حفظ قواعد التخصيص.')
}

const onPickItemPreset = (e: Event) => {
  const sel = e.target as HTMLSelectElement
  const presetId = sel.value
  if (!presetId) return
  const preset = customizationPresets.value.find((p: any) => p.id === presetId)
  if (preset && Array.isArray(preset.options)) {
    const existingKeys = new Set((form.value.customization_options || []).map((o: any) => o.key))
    const cloned = JSON.parse(JSON.stringify(preset.options))
    for (const opt of cloned) {
      if (!existingKeys.has(opt.key)) {
        form.value.customization_options.push(opt)
      }
    }
    toast.success(`تم تحميل قالب «${preset.name}» لهذا المنتج`)
  }
  sel.value = ''
}

const saveCustomizationRules = async () => {
  for (const r of customizationRules.value) {
    if (!Array.isArray(r.options) || !r.options.length) {
      toast.warning('تنبيه', `القاعدة «${r.name || 'بدون اسم'}» لا تحتوي على أي خطوة تخصيص.`)
      return
    }
    for (const opt of r.options) {
      if (!String(opt.label || '').trim()) {
        toast.warning('تنبيه', 'يرجى كتابة عنوان لكل خطوة تخصيص.')
        return
      }
      if (opt.type === 'choice' && !(opt.choices || []).some((c: any) => String(c.label || '').trim())) {
        toast.warning('تنبيه', `يرجى إضافة اختيار واحد على الأقل للخيار «${opt.label}».`)
        return
      }
    }
  }

  savingCustomizations.value = true
  try {
    const res = await request<any>('/company/catalog/customizations', {
      method: 'PUT',
      body: { rules: customizationRules.value },
    })
    customizationRules.value = JSON.parse(JSON.stringify(res.rules || []))
    toast.success(res.message || 'تم حفظ قواعد التخصيص بنجاح!')
    await loadCatalog()
  } catch (err: any) {
    toast.error('تعذر حفظ قواعد التخصيص', extractErrorMessage(err))
  } finally {
    savingCustomizations.value = false
  }
}

const openCreateModal = () => {
  editingId.value = null
  form.value = {
    name: '',
    category: '',
    sku: '',
    price: 0,
    currency: settingsForm.value.default_currency || 'ر.س',
    description: '',
    image_url: '',
    gallery_text: '',
    stock_quantity: '',
    colors_text: '',
    sizes_text: '',
    customization_options: [],
    extra_fields: {},
    is_available: true,
  }
  modalOpen.value = true
}

const openEditModal = (it: any) => {
  editingId.value = it.id
  form.value = {
    name: it.name || '',
    category: it.category || '',
    sku: it.sku || '',
    price: Number(it.price || 0),
    currency: it.currency || settingsForm.value.default_currency || 'ر.س',
    description: it.description || '',
    image_url: it.image_url || '',
    gallery_text: Array.isArray(it.gallery_urls) ? it.gallery_urls.join('\n') : '',
    stock_quantity: it.stock_quantity !== null && it.stock_quantity !== undefined ? String(it.stock_quantity) : '',
    colors_text: Array.isArray(it.variants?.colors) ? it.variants.colors.join('، ') : '',
    sizes_text: Array.isArray(it.variants?.sizes) ? it.variants.sizes.join('، ') : '',
    customization_options: JSON.parse(JSON.stringify(Array.isArray(it.customization_options) ? it.customization_options : [])),
    extra_fields: { ...(it.extra_fields || {}) },
    is_available: Boolean(it.is_available),
  }
  modalOpen.value = true
}

const uploadProductImage = async (e: Event) => {
  const input = e.target as HTMLInputElement
  const file = input.files?.[0]
  if (!file || !editingId.value) return
  uploadingImage.value = true
  try {
    const fd = new FormData()
    fd.append('image', file)
    const res = await request<any>(`/company/catalog/${editingId.value}/image`, { method: 'POST', body: fd })
    form.value.image_url = res.image_url || ''
    toast.success(res.message)
    await loadCatalog()
  } catch (err: any) {
    toast.error('تعذر رفع الصورة', extractErrorMessage(err))
  } finally {
    uploadingImage.value = false
    input.value = ''
  }
}

const openPublishModal = (it: any) => {
  publishTarget.value = it
  const urls = [it.image_url, ...(Array.isArray(it.gallery_urls) ? it.gallery_urls : [])]
    .map((u: any) => String(u || '').trim())
    .filter((u: string, i: number, a: string[]) => u !== '' && a.indexOf(u) === i)
  publishForm.value = {
    post_type: urls.length >= 2 ? 'carousel' : 'feed',
    caption: '',
    media_text: urls.join('\n'),
    action: 'publish_now',
    scheduled_at: '',
  }
  publishMediaPreviews.value = urls.filter(u => /\.(jpe?g|png|webp|gif)/i.test(u))
  publishModalOpen.value = true
}

/** Upload one or more picked files and append their URLs */
const onPublishMediaFilePick = async (e: Event) => {
  const input = e.target as HTMLInputElement
  const files = Array.from(input.files || [])
  if (!files.length) return
  await uploadPublishMediaFiles(files)
  input.value = ''
}

/** Handle drag-drop files onto the zone */
const onPublishMediaDrop = async (e: DragEvent) => {
  mediaPasteHover.value = false
  const files = Array.from(e.dataTransfer?.files || [])
  if (files.length) await uploadPublishMediaFiles(files)
}

/** Handle Ctrl+V / clipboard paste of image */
const onPublishMediaPaste = async (e: ClipboardEvent) => {
  const items = Array.from(e.clipboardData?.items || [])
  const imageItems = items.filter(it => it.type.startsWith('image/'))
  if (!imageItems.length) return // let normal text paste through
  e.preventDefault()
  const files = imageItems.map(it => it.getAsFile()).filter(Boolean) as File[]
  await uploadPublishMediaFiles(files)
}

/** Core uploader — sends files one by one, appends URLs to media_text + previews */
const uploadPublishMediaFiles = async (files: File[]) => {
  uploadingMediaFile.value = true
  try {
    for (const file of files) {
      const fd = new FormData()
      fd.append('file', file)
      const res = await request<any>('/company/channels/instagram/upload-media', { method: 'POST', body: fd })
      const url: string = res.url || ''
      if (!url) continue
      // append to textarea
      publishForm.value.media_text = [publishForm.value.media_text.trim(), url].filter(Boolean).join('\n')
      // add preview thumbnail
      publishMediaPreviews.value.push(url)
      // auto-switch post type
      const lines = publishForm.value.media_text.split('\n').filter(Boolean)
      if (lines.length >= 2 && publishForm.value.post_type === 'feed') {
        publishForm.value.post_type = 'carousel'
      }
    }
    toast.success('تم رفع الصورة وإضافة رابطها')
  } catch (err: any) {
    toast.error('تعذر رفع الملف', extractErrorMessage(err))
  } finally {
    uploadingMediaFile.value = false
  }
}

/** Remove a thumbnail and its corresponding URL line */
const removePublishMediaPreview = (index: number) => {
  const lines = publishForm.value.media_text.split('\n').filter(Boolean)
  // find and remove the matching URL line
  const url = publishMediaPreviews.value[index]
  const lineIdx = lines.findIndex(l => l.trim() === url)
  if (lineIdx !== -1) lines.splice(lineIdx, 1)
  publishForm.value.media_text = lines.join('\n')
  publishMediaPreviews.value.splice(index, 1)
  // revert to feed if only 1 image left
  if (lines.length <= 1 && publishForm.value.post_type === 'carousel') {
    publishForm.value.post_type = 'feed'
  }
}

const generateAiCaption = async () => {
  if (!publishTarget.value) return
  generatingCaption.value = true
  try {
    const res = await request<any>(`/company/catalog/${publishTarget.value.id}/generate-caption`, { method: 'POST' })
    publishForm.value.caption = res.caption || ''
  } catch (err: any) {
    toast.error('تعذر التوليد', extractErrorMessage(err))
  } finally {
    generatingCaption.value = false
  }
}

const submitPublishToInstagram = async () => {
  if (!publishTarget.value) return
  const mediaUrls = publishForm.value.media_text.split(/\r?\n/).map(s => s.trim()).filter(Boolean)
  publishingPost.value = true
  try {
    const res = await request<any>('/company/channels/instagram/posts', {
      method: 'POST',
      body: {
        catalog_item_id: publishTarget.value.id,
        post_type: publishForm.value.post_type,
        caption: publishForm.value.caption,
        media_urls: mediaUrls,
        action: publishForm.value.action,
        scheduled_at: publishForm.value.action === 'schedule' ? publishForm.value.scheduled_at : null,
      },
    })
    toast.success(res.message)
    publishModalOpen.value = false
    await loadCatalog()
  } catch (err: any) {
    toast.error('تعذر النشر على إنستقرام', extractErrorMessage(err))
  } finally {
    publishingPost.value = false
  }
}

const saveItem = async () => {
  if (!String(form.value.name || '').trim()) {
    toast.warning('تنبيه', `يرجى إدخال ${fieldLabel('name', 'اسم المنتج أو الخدمة')}`)
    return
  }
  for (const cf of enabledCustomFields.value) {
    if (cf.required && !String(form.value.extra_fields?.[cf.key] ?? '').trim()) {
      toast.warning('تنبيه', `الحقل «${cf.label}» مطلوب حسب الإعدادات`)
      return
    }
  }

  saving.value = true
  try {
    const splitList = (raw: string) => String(raw || '').split(/[,،\n]+/).map(s => s.trim()).filter(Boolean)
    const payload = {
      ...form.value,
      gallery_urls: String(form.value.gallery_text || '').split(/\r?\n/).map((s: string) => s.trim()).filter(Boolean),
      stock_quantity: String(form.value.stock_quantity ?? '').trim() !== '' ? Number(form.value.stock_quantity) : null,
      variants: {
        colors: splitList(form.value.colors_text),
        sizes: splitList(form.value.sizes_text),
      },
      customization_options: Array.isArray(form.value.customization_options) ? form.value.customization_options : [],
    }
    const url = editingId.value ? `/company/catalog/${editingId.value}` : '/company/catalog'
    const method = editingId.value ? 'PUT' : 'POST'
    const res = await request<any>(url, { method, body: payload })
    toast.success(res.message)
    modalOpen.value = false
    await loadCatalog()
  } catch (err: any) {
    toast.error('تعذر الحفظ', extractErrorMessage(err))
  } finally {
    saving.value = false
  }
}

const openImportModal = () => {
  selectedFile.value = null
  previewItems.value = []
  importWarnings.value = []
  replaceExistingOnImport.value = false
  if (fileInputRef.value) fileInputRef.value.value = ''
  importModalOpen.value = true
}

const onFileSelected = (e: Event) => {
  const input = e.target as HTMLInputElement
  selectedFile.value = input.files?.[0] || null
  previewItems.value = []
  importWarnings.value = []
}

const previewImport = async () => {
  if (!selectedFile.value) return
  previewingImport.value = true
  importWarnings.value = []
  try {
    const fd = new FormData()
    fd.append('file', selectedFile.value)
    const res = await request<any>('/company/catalog/import/preview', {
      method: 'POST',
      body: fd,
    })
    previewItems.value = res.items || []
    importWarnings.value = res.warnings || []
  } catch (err: any) {
    toast.error('تعذر قراءة الملف', extractErrorMessage(err))
  } finally {
    previewingImport.value = false
  }
}

const confirmImport = async () => {
  if (!previewItems.value.length) return
  confirmingImport.value = true
  try {
    const res = await request<any>('/company/catalog/import', {
      method: 'POST',
      body: {
        items: previewItems.value,
        replace_existing: replaceExistingOnImport.value,
      },
    })
    toast.success(res.message)
    importModalOpen.value = false
    await loadCatalog()
  } catch (err: any) {
    toast.error('تعذر الاستيراد', extractErrorMessage(err))
  } finally {
    confirmingImport.value = false
  }
}

const toggleAvailability = async (it: any) => {
  try {
    const res = await request<any>(`/company/catalog/${it.id}`, {
      method: 'PUT',
      body: { is_available: !it.is_available },
    })
    toast.success(res.message)
    await loadCatalog()
  } catch (err: any) {
    toast.error('تعذر التحديث', extractErrorMessage(err))
  }
}

const removeItem = async (it: any) => {
  if (!confirm(`هل تريد حذف "${it.name}" من الكتالوج؟`)) return
  try {
    const res = await request<any>(`/company/catalog/${it.id}`, { method: 'DELETE' })
    toast.success(res.message)
    await loadCatalog()
  } catch (err: any) {
    toast.error('تعذر الحذف', extractErrorMessage(err))
  }
}

onMounted(loadCatalog)
</script>
