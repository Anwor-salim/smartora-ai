<template>
  <div class="space-y-5">
    <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
      <div>
        <h1 class="text-2xl font-black text-[#181A1F] sm:text-[28px]">إدارة الطلبات والمبيعات</h1>
        <p class="mt-1 text-xs font-medium text-slate-500 sm:text-sm">استقبل طلبات العملاء التلقائية من البوت، خصّص بيانات الطلب المطلوبة، وتابع حالات التجهيز والتوصيل.</p>
      </div>
      <div class="flex flex-wrap items-center gap-2 self-start">
        <button
          v-if="activeView === 'orders'"
          type="button"
          class="inline-flex items-center gap-2 rounded-xl border border-gray-200 bg-white px-4 py-2.5 text-xs font-extrabold text-slate-700 transition hover:bg-slate-50 sm:text-sm"
          @click="activeView = 'settings'"
        >
          <Settings2 class="h-4 w-4 text-emerald-600" />
          <span>إعدادات نموذج الطلب</span>
        </button>
        <button
          type="button"
          class="inline-flex items-center gap-2 rounded-xl bg-[#10B981] px-4 py-2.5 text-xs font-black text-white shadow-xs transition hover:bg-[#059669] sm:text-sm"
          @click="openCreateModal"
        >
          <Plus class="h-4 w-4" />
          <span>تسجيل طلب يدوي</span>
        </button>
      </div>
    </div>

    <!-- Top View Switcher -->
    <div class="rounded-2xl border border-gray-100 bg-white px-5 pt-3">
      <div class="flex items-center gap-6 overflow-x-auto text-xs font-bold sm:text-sm">
        <button
          type="button"
          class="flex shrink-0 items-center gap-2 border-b-2 pb-3 transition"
          :class="activeView === 'orders' ? 'border-[#10B981] text-[#181A1F]' : 'border-transparent text-slate-400 hover:text-slate-700'"
          @click="activeView = 'orders'"
        >
          <ShoppingBag class="h-4 w-4" />
          <span>الطلبات والمبيعات</span>
          <span class="rounded-full bg-slate-100 px-2 py-0.5 text-[11px] font-extrabold text-slate-600">{{ counts.all ?? 0 }}</span>
        </button>

        <button
          type="button"
          class="flex shrink-0 items-center gap-2 border-b-2 pb-3 transition"
          :class="activeView === 'settings' ? 'border-[#10B981] text-[#181A1F]' : 'border-transparent text-slate-400 hover:text-slate-700'"
          @click="activeView = 'settings'"
        >
          <Settings2 class="h-4 w-4" />
          <span>إعدادات نموذج الطلب</span>
          <span class="rounded-full bg-emerald-50 px-2 py-0.5 text-[11px] font-extrabold text-emerald-700">{{ settingsForm.fields.length }} حقول</span>
        </button>
      </div>
    </div>

    <!-- VIEW 1: ORDERS -->
    <template v-if="activeView === 'orders'">

    <!-- Search + Status Tabs -->
    <div class="rounded-2xl border border-gray-100 bg-white">
      <div class="border-b border-gray-100 p-4">
        <div class="relative max-w-md">
          <Search class="pointer-events-none absolute right-3.5 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" />
          <input
            v-model="search"
            type="text"
            placeholder="بحث برقم الطلب، اسم العميل، الهاتف، أو المنتجات..."
            class="w-full rounded-xl border border-gray-200 bg-slate-50/50 py-2.5 pr-10 pl-4 text-xs font-medium focus:border-[#10B981] focus:bg-white focus:outline-none sm:text-sm"
            @input="debouncedLoad"
          />
        </div>
      </div>

      <div class="flex items-center gap-6 overflow-x-auto px-5 pt-3 text-xs font-bold sm:text-sm">
        <button
          v-for="tab in tabs"
          :key="tab.key"
          type="button"
          class="flex shrink-0 items-center gap-2 border-b-2 pb-3 transition"
          :class="statusFilter === tab.key ? 'border-[#10B981] text-[#181A1F]' : 'border-transparent text-slate-400 hover:text-slate-700'"
          @click="statusFilter = tab.key; loadOrders()"
        >
          <span>{{ tab.label }}</span>
          <span class="rounded-full px-2 py-0.5 text-[11px] font-extrabold" :class="statusFilter === tab.key ? 'bg-emerald-50 text-emerald-700' : 'bg-slate-100 text-slate-500'">
            {{ counts[tab.key] ?? 0 }}
          </span>
        </button>
      </div>
    </div>

    <!-- Orders Table -->
    <div class="overflow-hidden rounded-2xl border border-gray-100 bg-white">
      <div v-if="loading" class="p-10 text-center text-sm font-bold text-slate-400">جاري تحميل الطلبات...</div>
      <div v-else-if="!orders.length" class="p-12 text-center text-sm font-bold text-slate-400">لا توجد طلبات مسجلة حالياً.</div>
      <div v-else class="overflow-x-auto">
        <table class="w-full min-w-[880px] text-start text-sm">
          <thead class="border-b border-gray-100 bg-slate-50/70 text-xs font-extrabold text-slate-500">
            <tr>
              <th class="px-4 py-3.5 text-start">رقم الطلب</th>
              <th class="px-4 py-3.5 text-start">العميل</th>
              <th class="px-4 py-3.5 text-start">تفاصيل الطلب</th>
              <th class="px-4 py-3.5 text-start">العنوان</th>
              <th class="px-4 py-3.5 text-start">الحالة</th>
              <th class="px-4 py-3.5 text-start">الوقت</th>
              <th class="px-4 py-3.5 text-end">الإجراءات</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-gray-100">
            <tr v-for="o in orders" :key="o.id" class="transition hover:bg-slate-50/50">
              <td class="px-4 py-3.5 font-mono text-xs font-extrabold text-[#181A1F]">
                <p>{{ o.order_code }}</p>
                <span class="mt-1 inline-block rounded bg-slate-100 px-1.5 py-0.5 font-sans text-[10px] font-bold text-slate-500">
                  {{ sourceLabel(o.source || o.channel) }}
                </span>
              </td>
              <td class="px-4 py-3.5">
                <p class="font-bold text-[#181A1F]">{{ o.customer_name }}</p>
                <p class="font-mono text-xs text-slate-400" dir="ltr">{{ o.customer_phone }}</p>
              </td>
              <td class="px-4 py-3.5 max-w-[300px]">
                <div v-if="Array.isArray(o.line_items) && o.line_items.length" class="space-y-1">
                  <div
                    v-for="(li, lIdx) in o.line_items.slice(0, 3)"
                    :key="lIdx"
                    class="flex items-center justify-between gap-2 rounded-lg bg-slate-50 px-2 py-1 text-[11px]"
                  >
                    <span class="truncate font-bold text-[#181A1F]">
                      {{ li.name }}<span v-if="li.variant_choice" class="text-slate-500"> ({{ li.variant_choice }})</span>
                    </span>
                    <span class="shrink-0 font-extrabold text-emerald-700">×{{ li.quantity }}</span>
                  </div>
                  <p v-if="o.line_items.length > 3" class="text-[10px] font-bold text-slate-400">+{{ o.line_items.length - 3 }} منتجات أخرى</p>
                </div>
                <p v-else class="line-clamp-2 text-xs font-medium text-slate-700">{{ o.items_summary }}</p>
                <p v-if="o.estimated_total !== null && o.estimated_total !== undefined" class="mt-1 text-xs font-black text-emerald-700">
                  الإجمالي: {{ o.estimated_total }} {{ o.line_items?.[0]?.currency || 'ر.س' }}
                </p>
                <div v-if="Array.isArray(o.custom_fields) && o.custom_fields.length" class="mt-1 flex flex-wrap gap-1">
                  <span
                    v-for="(cf, ci) in o.custom_fields.filter((x: any) => !['items', 'customer_name', 'address'].includes(x.key))"
                    :key="ci"
                    class="rounded-md bg-slate-100 px-1.5 py-0.5 text-[10px] font-bold text-slate-600"
                  >
                    {{ cf.label }}: {{ cf.value }}
                  </span>
                </div>
              </td>
              <td class="px-4 py-3.5 max-w-[200px]">
                <p class="truncate text-xs text-slate-500">{{ o.delivery_address || '—' }}</p>
              </td>
              <td class="px-4 py-3.5">
                <UiStatusBadge :label="o.status_label" :tone="statusTone(o.status)" dot />
              </td>
              <td class="px-4 py-3.5 text-xs text-slate-500">{{ o.created_at_human }}</td>
              <td class="px-4 py-3.5">
                <div class="flex items-center justify-end gap-1.5">
                  <button
                    type="button"
                    class="rounded-lg border border-gray-200 bg-white px-2.5 py-1.5 text-xs font-bold text-slate-700 hover:bg-slate-50"
                    @click="openPreviewModal(o)"
                  >
                    معاينة
                  </button>
                  <button
                    type="button"
                    class="rounded-lg bg-[#10B981] px-2.5 py-1.5 text-xs font-black text-white hover:bg-[#059669]"
                    @click="openStatusModal(o)"
                  >
                    تحديث الحالة
                  </button>
                  <button
                    type="button"
                    class="rounded-lg bg-rose-50 p-1.5 text-rose-600 hover:bg-rose-100"
                    title="حذف"
                    @click="removeOrder(o)"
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

    <!-- VIEW 2: ORDER FORM SETTINGS -->
    <template v-else>
      <div class="grid grid-cols-1 gap-5 lg:grid-cols-12">
        <div class="space-y-5 lg:col-span-8">
          <div class="rounded-2xl border border-gray-100 bg-white p-5 space-y-4">
            <div class="flex flex-wrap items-center justify-between gap-2">
              <div>
                <h2 class="text-base font-black text-[#181A1F]">الحقول المطلوبة من العميل عند الطلب</h2>
                <p class="text-xs text-slate-500">سيطلب البوت هذه المعلومات من العميل تلقائياً ويسجل الطلب في قائمة الطلبات فور اكتمالها.</p>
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
                  <div class="sm:col-span-5">
                    <label class="mb-1 block text-[11px] font-extrabold text-slate-600">عنوان الحقل *</label>
                    <input
                      v-model="field.label"
                      type="text"
                      placeholder="مثال: طريقة الاستلام"
                      class="w-full rounded-xl border border-gray-200 bg-white px-3 py-2 text-sm focus:border-[#10B981] focus:outline-none"
                    />
                  </div>
                  <div class="sm:col-span-5">
                    <label class="mb-1 block text-[11px] font-extrabold text-slate-600">وصف / مثال للعميل (اختياري)</label>
                    <input
                      v-model="field.prompt"
                      type="text"
                      placeholder="مثال: توصيل أو استلام من المتجر"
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
          </div>

          <div class="rounded-2xl border border-gray-100 bg-white p-5 space-y-4">
            <h3 class="text-sm font-black text-[#181A1F]">أسلوب جمع بيانات الطلب والترحيب</h3>
            <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
              <label
                class="flex items-start gap-2.5 rounded-xl border p-3 cursor-pointer transition"
                :class="settingsForm.collection_mode === 'step_by_step' ? 'border-[#10B981] bg-emerald-50/40' : 'border-gray-200'"
              >
                <input v-model="settingsForm.collection_mode" value="step_by_step" type="radio" class="mt-0.5 h-4 w-4 accent-[#10B981]" />
                <div>
                  <p class="text-xs font-extrabold text-[#181A1F]">سؤال العميل معلومة بمعلومة</p>
                  <p class="text-[11px] text-slate-500">يسأل البوت عن كل حقل على حدة بالترتيب.</p>
                </div>
              </label>

              <label
                class="flex items-start gap-2.5 rounded-xl border p-3 cursor-pointer transition"
                :class="settingsForm.collection_mode === 'all_at_once' ? 'border-[#10B981] bg-emerald-50/40' : 'border-gray-200'"
              >
                <input v-model="settingsForm.collection_mode" value="all_at_once" type="radio" class="mt-0.5 h-4 w-4 accent-[#10B981]" />
                <div>
                  <p class="text-xs font-extrabold text-[#181A1F]">جمع جميع البيانات مرة واحدة</p>
                  <p class="text-[11px] text-slate-500">يعرض البوت القائمة كاملة ويكمل أي حقل ناقص تلقائياً.</p>
                </div>
              </label>
            </div>

            <div>
              <label class="mb-1 block text-xs font-extrabold text-slate-700">رسالة الترحيب عند بدء الطلب (اختياري)</label>
              <input
                v-model="settingsForm.welcome_message"
                type="text"
                placeholder="مثال: أهلاً بك! نسعد بتجهيز طلبك فوراً."
                class="w-full rounded-xl border border-gray-200 px-3 py-2 text-sm focus:border-[#10B981] focus:outline-none"
              />
            </div>

            <div class="flex justify-end pt-1">
              <button
                type="button"
                :disabled="savingSettings"
                class="inline-flex items-center gap-2 rounded-xl bg-[#10B981] px-5 py-2.5 text-xs font-black text-white shadow-xs transition hover:bg-[#059669] disabled:opacity-60"
                @click="saveSettings"
              >
                <Save class="h-4 w-4" />
                <span>{{ savingSettings ? 'جاري الحفظ...' : 'حفظ إعدادات الطلبات' }}</span>
              </button>
            </div>
          </div>
        </div>

        <!-- Live Bot Preview -->
        <div class="lg:col-span-4">
          <div class="sticky top-24 rounded-2xl border border-gray-100 bg-white p-5 space-y-3">
            <h3 class="text-sm font-black text-[#181A1F]">معاينة رد البوت المباشر</h3>
            <p class="text-xs text-slate-500">هكذا سيطلب البوت البيانات عندما يطلب العميل من إنستقرام أو واتساب أو ماسنجر:</p>
            <div class="rounded-2xl border border-emerald-100 bg-emerald-50/40 p-4 text-xs leading-relaxed text-slate-700 whitespace-pre-line">
              {{ previewBotReply }}
            </div>
          </div>
        </div>
      </div>
    </template>

    <!-- Create Order Modal -->
    <UiModalDialog :open="createOpen" title="تسجيل طلب جديد يدوياً" @close="createOpen = false">
      <div class="space-y-3">
        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
          <div>
            <label class="mb-1 block text-xs font-extrabold text-slate-700">اسم العميل *</label>
            <input v-model="createForm.customer_name" type="text" class="w-full rounded-xl border border-gray-200 px-3 py-2 text-sm focus:border-[#10B981] focus:outline-none" />
          </div>
          <div>
            <label class="mb-1 block text-xs font-extrabold text-slate-700">رقم الهاتف / المعرف *</label>
            <input v-model="createForm.customer_phone" type="text" dir="ltr" class="w-full rounded-xl border border-gray-200 px-3 py-2 text-sm focus:border-[#10B981] focus:outline-none" />
          </div>
        </div>
        <div>
          <label class="mb-1 block text-xs font-extrabold text-slate-700">تفاصيل المنتجات والكمية *</label>
          <textarea v-model="createForm.items_summary" rows="3" class="w-full rounded-xl border border-gray-200 px-3 py-2 text-sm focus:border-[#10B981] focus:outline-none"></textarea>
        </div>
        <div>
          <label class="mb-1 block text-xs font-extrabold text-slate-700">العنوان / التوصيل</label>
          <input v-model="createForm.delivery_address" type="text" class="w-full rounded-xl border border-gray-200 px-3 py-2 text-sm focus:border-[#10B981] focus:outline-none" />
        </div>
        <div class="flex justify-end gap-2 pt-2">
          <button type="button" class="rounded-xl border border-gray-200 px-4 py-2 text-xs font-bold text-slate-600" @click="createOpen = false">إلغاء</button>
          <button type="button" class="rounded-xl bg-[#10B981] px-5 py-2 text-xs font-black text-white hover:bg-[#059669]" @click="submitCreate">حفظ الطلب</button>
        </div>
      </div>
    </UiModalDialog>

    <!-- Status Update Modal -->
    <UiModalDialog :open="Boolean(statusTarget)" :title="`تحديث حالة الطلب: ${statusTarget?.order_code || ''}`" @close="statusTarget = null">
      <div class="space-y-4">
        <div>
          <label class="mb-1 block text-xs font-extrabold text-slate-700">الحالة الجديدة</label>
          <select v-model="statusForm.status" class="w-full rounded-xl border border-gray-200 px-3 py-2.5 text-sm focus:border-[#10B981] focus:outline-none">
            <option value="new">طلب جديد</option>
            <option value="processing">قيد التجهيز (موافقة)</option>
            <option value="ready">جاهز</option>
            <option value="shipped">قيد التوصيل</option>
            <option value="completed">تم التسليم</option>
            <option value="rejected">مرفوض</option>
            <option value="cancelled">ملغي</option>
          </select>
        </div>
        <div>
          <label class="mb-1 block text-xs font-extrabold text-slate-700">
            {{ statusForm.status === 'rejected' ? 'سبب الرفض (إلزامي ليصل للعميل) *' : 'ملاحظة للعميل (اختياري)' }}
          </label>
          <textarea
            v-model="statusForm.admin_notes"
            rows="2"
            :placeholder="statusForm.status === 'rejected' ? 'مثال: المنتج غير متوفر حالياً أو خارج نطاق التوصيل...' : ''"
            class="w-full rounded-xl border border-gray-200 p-3 text-sm focus:border-[#10B981] focus:outline-none"
          ></textarea>
        </div>
        <label class="flex items-center gap-2 text-xs font-bold text-slate-700 cursor-pointer">
          <input v-model="statusForm.notify_customer" type="checkbox" class="h-4 w-4 accent-[#10B981]" />
          <span>إرسال إشعار فوري للعميل بتحديث الحالة عبر قناته</span>
        </label>
        <div class="flex justify-end gap-2">
          <button type="button" class="rounded-xl border border-gray-200 px-4 py-2 text-xs font-bold text-slate-600" @click="statusTarget = null">إلغاء</button>
          <button type="button" class="rounded-xl bg-[#10B981] px-5 py-2 text-xs font-black text-white hover:bg-[#059669]" @click="submitStatus">حفظ وإرسال</button>
        </div>
      </div>
    </UiModalDialog>

    <!-- Order Preview & Lifecycle Modal -->
    <UiModalDialog :open="Boolean(invoiceTarget)" :title="`معاينة الطلب: ${invoiceTarget?.order_code || ''}`" @close="invoiceTarget = null; rejectReasonOpen = false">
      <div v-if="invoiceTarget" class="space-y-4 text-xs">
        <div class="flex flex-wrap items-center justify-between gap-2 rounded-xl border border-gray-100 bg-slate-50 px-3 py-2.5">
          <div class="flex items-center gap-2">
            <span class="font-bold text-slate-500">الحالة الحالية:</span>
            <UiStatusBadge :label="invoiceTarget.status_label" :tone="statusTone(invoiceTarget.status)" dot />
          </div>
          <span class="font-bold text-slate-400">{{ invoiceTarget.created_at_formatted }}</span>
        </div>

        <div class="grid grid-cols-2 gap-3 rounded-xl bg-slate-50 p-3">
          <div>
            <p class="font-bold text-slate-400">العميل</p>
            <p class="mt-0.5 font-extrabold text-[#181A1F]">{{ invoiceTarget.customer_name }}</p>
            <p class="font-mono text-slate-500" dir="ltr">{{ invoiceTarget.customer_phone }}</p>
          </div>
          <div>
            <p class="font-bold text-slate-400">المصدر / القناة</p>
            <p class="mt-0.5 font-extrabold text-emerald-700">{{ sourceLabel(invoiceTarget.source || invoiceTarget.channel) }}</p>
          </div>
        </div>

        <div v-if="Array.isArray(invoiceTarget.line_items) && invoiceTarget.line_items.length" class="overflow-hidden rounded-xl border border-gray-200">
          <table class="w-full text-start">
            <thead class="bg-slate-50 text-[11px] font-extrabold text-slate-500">
              <tr>
                <th class="px-3 py-2 text-start">المنتج</th>
                <th class="px-3 py-2 text-center">الكمية</th>
                <th class="px-3 py-2 text-end">المجموع</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
              <tr v-for="(li, i) in invoiceTarget.line_items" :key="i">
                <td class="px-3 py-2">
                  <p class="font-bold text-[#181A1F]">{{ li.name }}</p>
                  <p v-if="li.variant_choice || li.sku" class="text-[11px] text-slate-400">
                    {{ [li.sku, li.variant_choice].filter(Boolean).join(' • ') }}
                  </p>
                </td>
                <td class="px-3 py-2 text-center font-bold">{{ li.quantity }} × {{ li.unit_price }}</td>
                <td class="px-3 py-2 text-end font-black text-emerald-700">{{ li.subtotal }} {{ li.currency || 'ر.س' }}</td>
              </tr>
            </tbody>
          </table>
        </div>
        <div v-else class="rounded-xl border border-gray-200 p-3 font-bold text-slate-700">
          {{ invoiceTarget.items_summary }}
        </div>

        <div class="space-y-1.5 rounded-xl bg-emerald-50/60 p-3">
          <p v-if="invoiceTarget.delivery_address"><span class="font-bold text-slate-600">الاستلام / العنوان:</span> {{ invoiceTarget.delivery_address }}</p>
          <p v-if="invoiceTarget.payment_method"><span class="font-bold text-slate-600">الدفع:</span> {{ invoiceTarget.payment_method }}</p>
          <p v-if="invoiceTarget.notes"><span class="font-bold text-slate-600">ملاحظات:</span> {{ invoiceTarget.notes }}</p>
          <div v-if="Array.isArray(invoiceTarget.custom_fields) && invoiceTarget.custom_fields.length" class="space-y-1 pt-1 border-t border-emerald-100">
            <p v-for="(cf, ci) in invoiceTarget.custom_fields" :key="ci">
              <span class="font-bold text-slate-600">{{ cf.label }}:</span> {{ cf.value }}
            </p>
          </div>
          <p v-if="invoiceTarget.estimated_total !== null" class="pt-1 text-sm font-black text-emerald-800">
            الإجمالي النهائي: {{ invoiceTarget.estimated_total }} {{ invoiceTarget.line_items?.[0]?.currency || 'ر.س' }}
          </p>
        </div>

        <div v-if="invoiceTarget.admin_notes" class="rounded-xl border border-amber-200 bg-amber-50 p-3">
          <p class="font-extrabold text-amber-800">{{ invoiceTarget.status === 'rejected' ? 'سبب الرفض:' : 'ملاحظة الإدارة:' }}</p>
          <p class="mt-0.5 text-amber-900">{{ invoiceTarget.admin_notes }}</p>
        </div>

        <!-- Inline Reject Reason Box -->
        <div v-if="rejectReasonOpen" class="space-y-2 rounded-xl border border-rose-200 bg-rose-50/70 p-3">
          <label class="block text-xs font-extrabold text-rose-800">اكتب سبب الرفض (سيتم إرساله للعميل تلقائياً) *</label>
          <textarea
            v-model="rejectReasonText"
            rows="2"
            placeholder="مثال: المنتج غير متوفر حالياً أو العنوان خارج نطاق التوصيل..."
            class="w-full rounded-xl border border-rose-200 bg-white p-2.5 text-xs focus:border-rose-400 focus:outline-none"
          ></textarea>
          <div class="flex justify-end gap-2">
            <button type="button" class="rounded-lg border border-gray-200 bg-white px-3 py-1.5 text-xs font-bold text-slate-600" @click="rejectReasonOpen = false">تراجع</button>
            <button
              type="button"
              :disabled="updatingStage"
              class="rounded-lg bg-rose-600 px-3.5 py-1.5 text-xs font-black text-white hover:bg-rose-700 disabled:opacity-60"
              @click="transitionOrderStage(invoiceTarget, 'rejected', rejectReasonText)"
            >
              تأكيد الرفض وإشعار العميل
            </button>
          </div>
        </div>

        <!-- Quick Lifecycle Stage Actions -->
        <div class="flex flex-wrap items-center justify-between gap-2 border-t border-gray-100 pt-3">
          <div class="flex flex-wrap gap-2">
            <button
              v-if="invoiceTarget.status === 'new'"
              type="button"
              :disabled="updatingStage"
              class="rounded-xl bg-[#10B981] px-3.5 py-2 text-xs font-black text-white hover:bg-[#059669] disabled:opacity-60"
              @click="transitionOrderStage(invoiceTarget, 'processing')"
            >
              ✅ موافقة ونقل للتجهيز
            </button>
            <button
              v-if="invoiceTarget.status === 'new' && !rejectReasonOpen"
              type="button"
              :disabled="updatingStage"
              class="rounded-xl bg-rose-50 px-3.5 py-2 text-xs font-black text-rose-700 hover:bg-rose-100 disabled:opacity-60"
              @click="rejectReasonOpen = true; rejectReasonText = ''"
            >
              ❌ رفض مع السبب
            </button>

            <button
              v-if="invoiceTarget.status === 'processing'"
              type="button"
              :disabled="updatingStage"
              class="rounded-xl bg-sky-600 px-3.5 py-2 text-xs font-black text-white hover:bg-sky-700 disabled:opacity-60"
              @click="transitionOrderStage(invoiceTarget, 'ready')"
            >
              📦 جاهز
            </button>
            <button
              v-if="invoiceTarget.status === 'ready'"
              type="button"
              :disabled="updatingStage"
              class="rounded-xl bg-indigo-600 px-3.5 py-2 text-xs font-black text-white hover:bg-indigo-700 disabled:opacity-60"
              @click="transitionOrderStage(invoiceTarget, 'shipped')"
            >
              🚚 قيد التوصيل
            </button>
            <button
              v-if="['processing', 'ready', 'shipped'].includes(invoiceTarget.status)"
              type="button"
              :disabled="updatingStage"
              class="rounded-xl bg-[#10B981] px-3.5 py-2 text-xs font-black text-white hover:bg-[#059669] disabled:opacity-60"
              @click="transitionOrderStage(invoiceTarget, 'completed')"
            >
              ✅ تم التسليم
            </button>
            <button
              v-if="['new', 'processing', 'ready', 'shipped'].includes(invoiceTarget.status)"
              type="button"
              :disabled="updatingStage"
              class="rounded-xl border border-gray-200 bg-white px-3 py-2 text-xs font-bold text-slate-600 hover:bg-slate-50 disabled:opacity-60"
              @click="transitionOrderStage(invoiceTarget, 'cancelled')"
            >
              🚫 إلغاء الطلب
            </button>
          </div>
          <button
            type="button"
            class="rounded-xl border border-gray-200 px-3.5 py-2 text-xs font-bold text-slate-600 hover:bg-slate-50"
            @click="invoiceTarget = null; rejectReasonOpen = false"
          >
            إغلاق
          </button>
        </div>
      </div>
    </UiModalDialog>
  </div>
</template>

<script setup lang="ts">
import { ArrowDown, ArrowUp, Plus, Save, Search, Settings2, ShoppingBag, Trash2 } from 'lucide-vue-next'

definePageMeta({
  layout: 'company',
  middleware: 'auth',
})

const { request, extractErrorMessage } = useApi()
const { hasModule } = useAuth()
const toast = useToast()

const activeView = ref<'orders' | 'settings'>('orders')
const loading = ref(true)
const savingSettings = ref(false)
const orders = ref<any[]>([])
const counts = ref<any>({ all: 0, new: 0, processing: 0, ready: 0, shipped: 0, completed: 0, rejected: 0, cancelled: 0 })
const statusFilter = ref('all')
const search = ref('')
const presets = ref<any[]>([])
const settingsForm = ref<{
  fields: Array<{ key: string; label: string; required: boolean; prompt: string }>
  collection_mode: 'all_at_once' | 'step_by_step'
  welcome_message: string
}>({
  fields: [],
  collection_mode: 'step_by_step',
  welcome_message: '',
})

const createOpen = ref(false)
const createForm = ref({ customer_name: '', customer_phone: '', items_summary: '', delivery_address: '' })
const statusTarget = ref<any>(null)
const invoiceTarget = ref<any>(null)
const rejectReasonOpen = ref(false)
const rejectReasonText = ref('')
const updatingStage = ref(false)
const statusForm = ref({ status: 'processing', admin_notes: '', notify_customer: true })

const sourceLabel = (s: string) => ({
  storefront: 'رابط المتجر 🛍️',
  instagram_comment: 'تعليق إنستقرام 💬',
  instagram_story_reply: 'رد ستوري إنستقرام 📸',
  instagram_share: 'مشاركة منشور 📩',
  instagram: 'إنستقرام DM',
  whatsapp: 'واتساب',
  messenger: 'ماسنجر',
}[s] || s || 'واتساب')

const tabs = [
  { key: 'all', label: 'الكل' },
  { key: 'new', label: 'جديد' },
  { key: 'processing', label: 'قيد التجهيز' },
  { key: 'ready', label: 'جاهز' },
  { key: 'shipped', label: 'قيد التوصيل' },
  { key: 'completed', label: 'تم التسليم' },
  { key: 'rejected', label: 'مرفوض' },
  { key: 'cancelled', label: 'ملغي' },
]

const statusTone = (s: string): any => ({
  new: 'amber',
  processing: 'sky',
  ready: 'cyan',
  shipped: 'indigo',
  completed: 'emerald',
  rejected: 'rose',
  cancelled: 'slate',
}[s] || 'slate')

let timer: any = null
const debouncedLoad = () => {
  clearTimeout(timer)
  timer = setTimeout(loadOrders, 350)
}

const hasFieldKey = (key: string) => settingsForm.value.fields.some(f => f.key === key)

const addPresetField = (preset: any) => {
  if (hasFieldKey(preset.key)) return
  settingsForm.value.fields.push({
    key: preset.key,
    label: preset.label,
    required: preset.required !== false,
    prompt: preset.prompt || '',
  })
}

const addEmptyField = () => {
  settingsForm.value.fields.push({
    key: '',
    label: '',
    required: true,
    prompt: '',
  })
}

const moveField = (idx: number, dir: number) => {
  const target = idx + dir
  if (target < 0 || target >= settingsForm.value.fields.length) return
  const arr = [...settingsForm.value.fields]
  const [item] = arr.splice(idx, 1)
  arr.splice(target, 0, item)
  settingsForm.value.fields = arr
}

const removeField = (idx: number) => {
  if (settingsForm.value.fields.length <= 1) return
  settingsForm.value.fields.splice(idx, 1)
}

const previewBotReply = computed(() => {
  const welcome = settingsForm.value.welcome_message.trim() || 'بكل سرور! لتسجيل طلبك'
  const requiredFields = settingsForm.value.fields.filter(f => f.label.trim() && f.required)
  const list = requiredFields.length ? requiredFields : settingsForm.value.fields.filter(f => f.label.trim())
  if (!list.length) return welcome

  if (settingsForm.value.collection_mode === 'all_at_once' && list.length > 1) {
    const lines = list.map(f => `• ${f.label}${f.prompt ? ` (${f.prompt})` : ''}`).join('\n')
    return `${welcome} يرجى تزويدي بالبيانات التالية:\n${lines}`
  }

  const first = list[0]
  return `${welcome}\nيرجى تزويدي بـ ${first.label} للمتابعة.${first.prompt ? `\n(${first.prompt})` : ''}`
})

const applySettingsPayload = (s: any) => {
  if (!s) return
  presets.value = s.presets || []
  settingsForm.value = {
    fields: (s.fields || []).map((f: any) => ({
      key: f.key || '',
      label: f.label || '',
      required: f.required !== false,
      prompt: f.prompt || '',
    })),
    collection_mode: s.collection_mode === 'all_at_once' ? 'all_at_once' : 'step_by_step',
    welcome_message: s.welcome_message || '',
  }
}

const loadOrders = async () => {
  loading.value = true
  try {
    const params = new URLSearchParams()
    if (statusFilter.value !== 'all') params.set('status', statusFilter.value)
    if (search.value.trim()) params.set('search', search.value.trim())

    const res = await request<any>(`/company/orders?${params.toString()}`)
    orders.value = res.orders || []
    counts.value = res.counts || {}
    if (res.settings) {
      applySettingsPayload(res.settings)
    }
  } catch (err: any) {
    toast.error('تعذر تحميل الطلبات', extractErrorMessage(err))
  } finally {
    loading.value = false
  }
}

const saveSettings = async () => {
  const validFields = settingsForm.value.fields.filter(f => f.label.trim() !== '')
  if (!validFields.length) {
    toast.error('يرجى إضافة حقل واحد على الأقل')
    return
  }

  savingSettings.value = true
  try {
    const res = await request<any>('/company/orders/settings', {
      method: 'PUT',
      body: {
        fields: validFields,
        collection_mode: settingsForm.value.collection_mode,
        welcome_message: settingsForm.value.welcome_message,
      },
    })
    applySettingsPayload(res.settings)
    toast.success(res.message)
  } catch (err: any) {
    toast.error('تعذر حفظ الإعدادات', extractErrorMessage(err))
  } finally {
    savingSettings.value = false
  }
}

const openCreateModal = () => {
  createForm.value = { customer_name: '', customer_phone: '', items_summary: '', delivery_address: '' }
  createOpen.value = true
}

const submitCreate = async () => {
  try {
    const res = await request<any>('/company/orders', { method: 'POST', body: createForm.value })
    toast.success(res.message)
    createOpen.value = false
    await loadOrders()
  } catch (err: any) {
    toast.error('تعذر الحفظ', extractErrorMessage(err))
  }
}

const openPreviewModal = (o: any) => {
  invoiceTarget.value = o
  rejectReasonOpen.value = false
  rejectReasonText.value = ''
}

const transitionOrderStage = async (o: any, nextStatus: string, notes?: string) => {
  if (nextStatus === 'rejected' && !String(notes || '').trim()) {
    toast.warning('تنبيه', 'يرجى كتابة سبب الرفض ليصل للعميل')
    return
  }
  updatingStage.value = true
  try {
    const res = await request<any>(`/company/orders/${o.id}/status`, {
      method: 'POST',
      body: {
        status: nextStatus,
        admin_notes: notes !== undefined ? String(notes).trim() : (o.admin_notes || ''),
        notify_customer: true,
      },
    })
    toast.success(res.message)
    rejectReasonOpen.value = false
    invoiceTarget.value = null
    await loadOrders()
  } catch (err: any) {
    toast.error('تعذر تحديث المرحلة', extractErrorMessage(err))
  } finally {
    updatingStage.value = false
  }
}

const openStatusModal = (o: any) => {
  statusTarget.value = o
  statusForm.value = { status: o.status, admin_notes: o.admin_notes || '', notify_customer: true }
}

const submitStatus = async () => {
  if (!statusTarget.value) return
  if (statusForm.value.status === 'rejected' && !statusForm.value.admin_notes.trim()) {
    toast.warning('تنبيه', 'يرجى كتابة سبب الرفض ليصل للعميل')
    return
  }
  try {
    const res = await request<any>(`/company/orders/${statusTarget.value.id}/status`, { method: 'POST', body: statusForm.value })
    toast.success(res.message)
    statusTarget.value = null
    await loadOrders()
  } catch (err: any) {
    toast.error('تعذر التحديث', extractErrorMessage(err))
  }
}

const removeOrder = async (o: any) => {
  try {
    const res = await request<any>(`/company/orders/${o.id}`, { method: 'DELETE' })
    toast.success(res.message)
    await loadOrders()
  } catch (err: any) {
    toast.error('تعذر الحذف', extractErrorMessage(err))
  }
}

onMounted(async () => {
  if (!hasModule('orders')) {
    toast.warning('هذه الميزة غير مفعّلة لمنشأتك', 'يمكنك طلب تفعيلها من قسم الإضافات.')
    await navigateTo('/company/addons', { replace: true })
    return
  }
  await loadOrders()
})
</script>
