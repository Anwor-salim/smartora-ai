<template>
  <div class="space-y-6">
    <!-- Top Header -->
    <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
      <div>
        <div class="flex flex-wrap items-center gap-2.5">
          <h1 class="text-2xl font-black text-[#181A1F] sm:text-[28px]">صحة النظام (System Health)</h1>
          <span
            v-if="health"
            class="inline-flex items-center gap-1.5 rounded-full px-3 py-1 text-xs font-black"
            :class="overallBadgeClass"
          >
            <span class="h-2 w-2 rounded-full" :class="overallDotClass"></span>
            <span>{{ overallLabel }}</span>
          </span>
        </div>
        <p class="mt-1 text-xs font-medium text-slate-500 sm:text-sm">
          مراقبة حية لخدمات Gemini AI وWAHA وn8n والوكيل البرمجي وقاعدة البيانات والقرص الصلب، مع إدارة فورية لجلسات الواتساب.
        </p>
      </div>

      <div class="flex flex-wrap items-center gap-2">
        <button
          type="button"
          :disabled="testingGemini"
          class="inline-flex items-center gap-2 rounded-xl bg-[#10B981] px-4 py-2.5 text-xs font-black text-white shadow-xs transition hover:bg-[#059669] disabled:opacity-60"
          @click="runGeminiTest"
        >
          <Sparkles class="h-4 w-4" :class="testingGemini ? 'animate-spin' : ''" />
          <span>{{ testingGemini ? 'جاري اختبار Gemini...' : 'اختبار توليد رد Gemini' }}</span>
        </button>

        <button
          type="button"
          class="inline-flex items-center gap-2 rounded-xl border px-3.5 py-2.5 text-xs font-bold transition"
          :class="autoRefresh
            ? 'border-emerald-200 bg-emerald-50 text-emerald-700'
            : 'border-gray-200 bg-white text-slate-700 hover:bg-slate-50'"
          @click="toggleAutoRefresh"
        >
          <span class="h-2 w-2 rounded-full" :class="autoRefresh ? 'animate-pulse bg-emerald-500' : 'bg-slate-300'"></span>
          <span>{{ autoRefresh ? 'تحديث تلقائي (15ث)' : 'تحديث تلقائي' }}</span>
        </button>

        <button
          type="button"
          :disabled="loading"
          class="inline-flex items-center gap-2 rounded-xl border border-gray-200 bg-white px-3.5 py-2.5 text-xs font-bold text-slate-700 transition hover:bg-slate-50 disabled:opacity-60"
          @click="loadHealth"
        >
          <RefreshCw class="h-4 w-4" :class="loading ? 'animate-spin' : ''" />
          <span>فحص الآن</span>
        </button>
      </div>
    </div>

    <!-- Gemini Live Test Result Banner -->
    <div
      v-if="geminiTestResult"
      class="flex flex-col gap-2 rounded-2xl border px-4 py-3.5 text-xs font-bold sm:flex-row sm:items-center sm:justify-between"
      :class="geminiTestResult.ok
        ? 'border-emerald-200 bg-emerald-50/80 text-emerald-800'
        : 'border-rose-200 bg-rose-50/80 text-rose-700'"
    >
      <div class="flex items-center gap-2.5">
        <CheckCircle2 v-if="geminiTestResult.ok" class="h-5 w-5 shrink-0 text-emerald-600" />
        <XCircle v-else class="h-5 w-5 shrink-0 text-rose-600" />
        <div>
          <p class="font-black">{{ geminiTestResult.message }}</p>
          <p v-if="geminiTestResult.model" class="mt-0.5 font-mono text-[11px] opacity-80" dir="ltr">
            Model: {{ geminiTestResult.model }} · HTTP {{ geminiTestResult.http_status }} · {{ geminiTestResult.latency_ms }}ms
          </p>
        </div>
      </div>
      <button type="button" class="self-end text-[11px] underline sm:self-center" @click="geminiTestResult = null">
        إغلاق
      </button>
    </div>

    <!-- Loading Skeleton -->
    <div v-if="loading && !health" class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
      <div v-for="n in 6" :key="n" class="h-36 animate-pulse rounded-2xl border border-gray-100 bg-white"></div>
    </div>

    <template v-else-if="health">
      <!-- 6 Core Service Status Cards -->
      <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
        <!-- 1. Gemini AI -->
        <div class="rounded-2xl border border-gray-100 bg-white p-5">
          <div class="flex items-start justify-between gap-3">
            <div class="flex items-center gap-3">
              <div
                class="flex h-10 w-10 items-center justify-center rounded-xl"
                :class="health.services.gemini.online ? 'bg-emerald-50 text-emerald-600' : 'bg-rose-50 text-rose-600'"
              >
                <Sparkles class="h-5 w-5" />
              </div>
              <div>
                <h3 class="text-sm font-black text-[#181A1F]">Google Gemini AI</h3>
                <p class="font-mono text-[11px] text-slate-400" dir="ltr">
                  {{ health.services.gemini.masked_key || 'Not configured' }}
                </p>
              </div>
            </div>
            <span
              class="rounded-full px-2.5 py-0.5 text-[11px] font-black"
              :class="health.services.gemini.online ? 'bg-emerald-100 text-emerald-700' : 'bg-rose-100 text-rose-700'"
            >
              {{ health.services.gemini.online ? 'متصل' : 'مشكلة' }}
            </span>
          </div>
          <p class="mt-3 text-xs font-medium text-slate-600">{{ health.services.gemini.message }}</p>
          <div class="mt-3 flex items-center justify-between border-t border-gray-100 pt-2.5 text-[11px] text-slate-400">
            <span>زمن الاستجابة</span>
            <span class="font-mono font-bold text-slate-600" dir="ltr">
              {{ health.services.gemini.latency_ms != null ? `${health.services.gemini.latency_ms} ms` : '—' }}
            </span>
          </div>
        </div>

        <!-- 2. WAHA WhatsApp -->
        <div class="rounded-2xl border border-gray-100 bg-white p-5">
          <div class="flex items-start justify-between gap-3">
            <div class="flex items-center gap-3">
              <div
                class="flex h-10 w-10 items-center justify-center rounded-xl"
                :class="health.services.waha.online ? 'bg-emerald-50 text-emerald-600' : 'bg-rose-50 text-rose-600'"
              >
                <Wifi class="h-5 w-5" />
              </div>
              <div>
                <h3 class="text-sm font-black text-[#181A1F]">خادم WAHA (واتساب)</h3>
                <p class="text-[11px] text-slate-400">إجمالي {{ health.services.waha.counts.total }} جلسة</p>
              </div>
            </div>
            <span
              class="rounded-full px-2.5 py-0.5 text-[11px] font-black"
              :class="health.services.waha.online ? 'bg-emerald-100 text-emerald-700' : 'bg-rose-100 text-rose-700'"
            >
              {{ health.services.waha.online ? 'متصل' : 'متوقف' }}
            </span>
          </div>
          <div class="mt-3 flex flex-wrap items-center gap-2 text-[11px] font-extrabold">
            <span class="rounded-lg bg-emerald-50 px-2 py-0.5 text-emerald-700">
              {{ health.services.waha.counts.working }} شغالة
            </span>
            <span
              v-if="health.services.waha.counts.failed > 0"
              class="rounded-lg bg-rose-50 px-2 py-0.5 text-rose-700"
            >
              {{ health.services.waha.counts.failed }} متوقفة (FAILED)
            </span>
            <span
              v-if="health.services.waha.counts.scan_qr > 0"
              class="rounded-lg bg-amber-50 px-2 py-0.5 text-amber-700"
            >
              {{ health.services.waha.counts.scan_qr }} بانتظار QR
            </span>
          </div>
          <div class="mt-3 flex items-center justify-between border-t border-gray-100 pt-2.5 text-[11px] text-slate-400">
            <span>زمن الاستجابة</span>
            <span class="font-mono font-bold text-slate-600" dir="ltr">{{ health.services.waha.latency_ms }} ms</span>
          </div>
        </div>

        <!-- 3. n8n Automation -->
        <div class="rounded-2xl border border-gray-100 bg-white p-5">
          <div class="flex items-start justify-between gap-3">
            <div class="flex items-center gap-3">
              <div
                class="flex h-10 w-10 items-center justify-center rounded-xl"
                :class="health.services.n8n.online ? 'bg-emerald-50 text-emerald-600' : 'bg-rose-50 text-rose-600'"
              >
                <Workflow class="h-5 w-5" />
              </div>
              <div>
                <h3 class="text-sm font-black text-[#181A1F]">محرك الأتمتة n8n</h3>
                <p class="font-mono text-[11px] text-slate-400" dir="ltr">smartora-n8n:5678</p>
              </div>
            </div>
            <span
              class="rounded-full px-2.5 py-0.5 text-[11px] font-black"
              :class="health.services.n8n.online ? 'bg-emerald-100 text-emerald-700' : 'bg-rose-100 text-rose-700'"
            >
              {{ health.services.n8n.online ? 'متصل' : 'متوقف' }}
            </span>
          </div>
          <p class="mt-3 text-xs font-medium text-slate-600">{{ health.services.n8n.message }}</p>
          <div class="mt-3 flex items-center justify-between border-t border-gray-100 pt-2.5 text-[11px] text-slate-400">
            <span>زمن الاستجابة</span>
            <span class="font-mono font-bold text-slate-600" dir="ltr">{{ health.services.n8n.latency_ms }} ms</span>
          </div>
        </div>

        <!-- 4. AI Fixer Bridge -->
        <div class="rounded-2xl border border-gray-100 bg-white p-5">
          <div class="flex items-start justify-between gap-3">
            <div class="flex items-center gap-3">
              <div
                class="flex h-10 w-10 items-center justify-center rounded-xl"
                :class="health.services.fixer_bridge.online ? 'bg-emerald-50 text-emerald-600' : 'bg-amber-50 text-amber-600'"
              >
                <Bot class="h-5 w-5" />
              </div>
              <div>
                <h3 class="text-sm font-black text-[#181A1F]">الوكيل البرمجي (AI Fixer)</h3>
                <p class="font-mono text-[11px] text-slate-400" dir="ltr">
                  {{ health.services.fixer_bridge.model || 'gemini-cli' }}
                </p>
              </div>
            </div>
            <span
              class="rounded-full px-2.5 py-0.5 text-[11px] font-black"
              :class="health.services.fixer_bridge.online ? 'bg-emerald-100 text-emerald-700' : 'bg-rose-100 text-rose-700'"
            >
              {{ health.services.fixer_bridge.online ? (health.services.fixer_bridge.busy ? 'يعمل الآن' : 'جاهز') : 'غير متصل' }}
            </span>
          </div>
          <p class="mt-3 text-xs font-medium text-slate-600">{{ health.services.fixer_bridge.message }}</p>
          <div class="mt-3 flex items-center justify-between border-t border-gray-100 pt-2.5 text-[11px]">
            <span class="text-slate-400">تذاكر التحليل والإصلاح</span>
            <NuxtLink to="/admin/logs" class="font-extrabold text-emerald-600 hover:underline">
              فتح سجل الأخطاء ←
            </NuxtLink>
          </div>
        </div>

        <!-- 5. Database -->
        <div class="rounded-2xl border border-gray-100 bg-white p-5">
          <div class="flex items-start justify-between gap-3">
            <div class="flex items-center gap-3">
              <div
                class="flex h-10 w-10 items-center justify-center rounded-xl"
                :class="health.services.database.online ? 'bg-emerald-50 text-emerald-600' : 'bg-rose-50 text-rose-600'"
              >
                <Database class="h-5 w-5" />
              </div>
              <div>
                <h3 class="text-sm font-black text-[#181A1F]">قاعدة البيانات والطابور</h3>
                <p class="font-mono text-[11px] uppercase text-slate-400">
                  {{ health.services.database.driver }}<span v-if="health.services.database.journal_mode"> · {{ health.services.database.journal_mode }}</span>
                </p>
              </div>
            </div>
            <span
              class="rounded-full px-2.5 py-0.5 text-[11px] font-black"
              :class="health.services.database.online ? 'bg-emerald-100 text-emerald-700' : 'bg-rose-100 text-rose-700'"
            >
              {{ health.services.database.online ? 'سليمة' : 'خطأ' }}
            </span>
          </div>
          <p class="mt-3 text-xs font-medium text-slate-600">
            الحجم:
            <span class="font-mono font-black text-[#181A1F]" dir="ltr">
              {{ health.services.database.size_formatted || '—' }}
            </span>
            <span v-if="health.services.database.queue" class="mr-2 text-[11px] text-slate-500">
              · Queue ({{ health.services.database.queue.connection }}): {{ health.services.database.queue.pending_jobs }} معلّق / {{ health.services.database.queue.failed_jobs }} فاشل
            </span>
          </p>
          <div class="mt-3 flex items-center justify-between border-t border-gray-100 pt-2.5 text-[11px] text-slate-400">
            <span>زمن الاستعلام</span>
            <span class="font-mono font-bold text-slate-600" dir="ltr">{{ health.services.database.latency_ms }} ms</span>
          </div>
        </div>

        <!-- 6. Scheduler Heartbeat -->
        <div class="rounded-2xl border border-gray-100 bg-white p-5">
          <div class="flex items-start justify-between gap-3">
            <div class="flex items-center gap-3">
              <div
                class="flex h-10 w-10 items-center justify-center rounded-xl"
                :class="health.services.scheduler.online ? 'bg-emerald-50 text-emerald-600' : 'bg-amber-50 text-amber-600'"
              >
                <Clock class="h-5 w-5" />
              </div>
              <div>
                <h3 class="text-sm font-black text-[#181A1F]">مجدول المهام (Scheduler)</h3>
                <p class="text-[11px] text-slate-400">التذكيرات والإغلاق التلقائي</p>
              </div>
            </div>
            <span
              class="rounded-full px-2.5 py-0.5 text-[11px] font-black"
              :class="health.services.scheduler.online ? 'bg-emerald-100 text-emerald-700' : 'bg-amber-100 text-amber-700'"
            >
              {{ health.services.scheduler.online ? 'نشط' : 'تنبيه' }}
            </span>
          </div>
          <p class="mt-3 text-xs font-medium text-slate-600">{{ health.services.scheduler.message }}</p>
          <div class="mt-3 flex items-center justify-between border-t border-gray-100 pt-2.5 text-[11px] text-slate-400">
            <span>آخر نبضة</span>
            <span class="font-bold text-slate-600">{{ health.services.scheduler.last_tick_human || '—' }}</span>
          </div>
        </div>
      </div>

      <!-- WAHA Sessions Management Panel -->
      <div class="overflow-hidden rounded-2xl border border-gray-100 bg-white">
        <div class="flex flex-col gap-3 border-b border-gray-100 px-5 py-4 sm:flex-row sm:items-center sm:justify-between">
          <div>
            <h2 class="text-sm font-black text-[#181A1F] sm:text-base">جلسات الواتساب على خادم WAHA</h2>
            <p class="mt-0.5 text-xs text-slate-500">
              عرض كل الجلسات المسجلة مع إمكانية إعادة تشغيل جلسة أو تنظيف الجلسات المتوقفة (FAILED) بضغطة زر.
            </p>
          </div>

          <button
            v-if="health.services.waha.counts.failed > 0"
            type="button"
            class="inline-flex items-center gap-2 rounded-xl bg-rose-50 px-3.5 py-2 text-xs font-black text-rose-600 transition hover:bg-rose-100"
            @click="cleanupModalOpen = true"
          >
            <Trash2 class="h-4 w-4" />
            <span>تنظيف الجلسات المتوقفة ({{ health.services.waha.counts.failed }})</span>
          </button>
        </div>

        <div v-if="!health.services.waha.online" class="p-8 text-center text-xs font-bold text-rose-600">
          تعذر جلب الجلسات لأن خادم WAHA غير متصل حالياً ({{ health.services.waha.error }}).
        </div>
        <div v-else-if="!health.services.waha.sessions.length" class="p-8 text-center text-xs font-bold text-slate-400">
          لا توجد جلسات مسجلة في WAHA حالياً.
        </div>
        <div v-else class="overflow-x-auto">
          <table class="w-full text-right text-xs">
            <thead class="bg-slate-50/70 text-[11px] font-extrabold text-slate-500">
              <tr>
                <th class="px-5 py-3">اسم الجلسة</th>
                <th class="px-4 py-3">المنشأة المرتبطة</th>
                <th class="px-4 py-3">الحالة</th>
                <th class="px-4 py-3">الرقم / الحساب</th>
                <th class="px-5 py-3 text-left">إجراءات</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
              <tr v-for="s in health.services.waha.sessions" :key="s.name" class="hover:bg-slate-50/50">
                <td class="px-5 py-3 font-mono font-bold text-[#181A1F]" dir="ltr">{{ s.name }}</td>
                <td class="px-4 py-3 font-bold text-slate-700">
                  {{ s.company_name || (s.name === 'default' ? 'الجلسة الافتراضية' : '—') }}
                </td>
                <td class="px-4 py-3">
                  <span
                    class="inline-flex items-center rounded-lg px-2 py-0.5 text-[10px] font-black uppercase"
                    :class="wahaStatusClass(s.status)"
                  >
                    {{ s.status }}
                  </span>
                </td>
                <td class="px-4 py-3">
                  <span v-if="s.phone" class="font-mono font-bold text-slate-700" dir="ltr">{{ s.phone }}</span>
                  <span v-else class="text-slate-400">غير مربوط</span>
                  <span v-if="s.push_name" class="mr-1.5 text-[11px] text-slate-400">({{ s.push_name }})</span>
                </td>
                <td class="px-5 py-3 text-left">
                  <div class="inline-flex items-center gap-1.5">
                    <button
                      type="button"
                      :disabled="busySession === s.name"
                      class="rounded-lg bg-slate-100 px-2.5 py-1 text-[11px] font-extrabold text-slate-700 transition hover:bg-slate-200 disabled:opacity-50"
                      @click="restartSession(s.name)"
                    >
                      {{ busySession === s.name ? '...' : 'إعادة تشغيل' }}
                    </button>
                    <button
                      v-if="s.name !== 'default' && s.status !== 'WORKING'"
                      type="button"
                      :disabled="busySession === s.name"
                      class="rounded-lg bg-rose-50 px-2.5 py-1 text-[11px] font-extrabold text-rose-600 transition hover:bg-rose-100 disabled:opacity-50"
                      @click="deleteSession(s.name)"
                    >
                      حذف
                    </button>
                  </div>
                </td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>

      <!-- Storage, Disk, Logs & Runtime Row -->
      <div class="grid grid-cols-1 gap-5 lg:grid-cols-2">
        <!-- Disk & Logs -->
        <div class="rounded-2xl border border-gray-100 bg-white p-5 space-y-4">
          <div class="flex items-center justify-between">
            <h3 class="text-sm font-black text-[#181A1F]">مساحة القرص وملفات السجلات</h3>
            <span class="font-mono text-xs font-extrabold text-slate-600" dir="ltr">
              {{ health.storage.disk_used_percent }}% مستخدم
            </span>
          </div>

          <div>
            <div class="h-3 w-full overflow-hidden rounded-full bg-slate-100">
              <div
                class="h-full rounded-full transition-all"
                :class="health.storage.disk_used_percent >= 85 ? 'bg-rose-500' : (health.storage.disk_used_percent >= 70 ? 'bg-amber-500' : 'bg-[#10B981]')"
                :style="{ width: `${Math.min(100, health.storage.disk_used_percent)}%` }"
              ></div>
            </div>
            <div class="mt-2 flex flex-wrap items-center justify-between gap-2 text-xs text-slate-500">
              <span>المستخدم: <strong class="font-mono text-[#181A1F]" dir="ltr">{{ health.storage.disk_used_formatted }}</strong></span>
              <span>المتاح: <strong class="font-mono text-emerald-700" dir="ltr">{{ health.storage.disk_free_formatted }}</strong></span>
              <span>الإجمالي: <strong class="font-mono text-[#181A1F]" dir="ltr">{{ health.storage.disk_total_formatted }}</strong></span>
            </div>
          </div>

          <div class="grid grid-cols-2 gap-3 border-t border-gray-100 pt-4 text-xs">
            <div class="rounded-xl bg-slate-50 p-3">
              <p class="text-[11px] font-bold text-slate-500">إجمالي ملفات السجل</p>
              <p class="mt-1 font-mono text-base font-black text-[#181A1F]" dir="ltr">
                {{ health.storage.logs_total_formatted }}
              </p>
              <p class="mt-0.5 text-[11px] text-slate-400">
                {{ health.storage.logs_files_count }} ملف · نظام {{ health.logs.channel }} ({{ health.logs.daily_days }} يوم)
              </p>
            </div>

            <div class="rounded-xl bg-slate-50 p-3">
              <p class="text-[11px] font-bold text-slate-500">أخطاء السجل الحالي</p>
              <p class="mt-1 text-base font-black" :class="health.logs.errors_count > 0 ? 'text-rose-600' : 'text-emerald-600'">
                {{ health.logs.errors_count }} خطأ
              </p>
              <NuxtLink to="/admin/logs" class="mt-0.5 inline-block text-[11px] font-extrabold text-emerald-600 hover:underline">
                عرض وتحليل السجلات ←
              </NuxtLink>
            </div>
          </div>
        </div>

        <!-- DB Tables & Runtime Info -->
        <div class="rounded-2xl border border-gray-100 bg-white p-5 space-y-4">
          <div class="flex items-center justify-between">
            <h3 class="text-sm font-black text-[#181A1F]">ملخص البيانات وبيئة التشغيل</h3>
            <span class="font-mono text-[11px] text-slate-400" dir="ltr">آخر فحص: {{ health.checked_at }}</span>
          </div>

          <div class="grid grid-cols-2 gap-2.5 sm:grid-cols-4">
            <div v-for="stat in dbTableStats" :key="stat.label" class="rounded-xl bg-slate-50 p-2.5 text-center">
              <p class="text-[11px] font-bold text-slate-500">{{ stat.label }}</p>
              <p class="mt-1 text-base font-black text-[#181A1F]">{{ stat.value }}</p>
            </div>
          </div>

          <div class="grid grid-cols-2 gap-2 border-t border-gray-100 pt-3 text-xs">
            <div class="flex items-center justify-between rounded-lg bg-slate-50/70 px-3 py-2">
              <span class="text-slate-500">PHP</span>
              <span class="font-mono font-bold text-[#181A1F]" dir="ltr">{{ health.runtime.php_version }}</span>
            </div>
            <div class="flex items-center justify-between rounded-lg bg-slate-50/70 px-3 py-2">
              <span class="text-slate-500">Laravel</span>
              <span class="font-mono font-bold text-[#181A1F]" dir="ltr">{{ health.runtime.laravel_version }}</span>
            </div>
            <div class="flex items-center justify-between rounded-lg bg-slate-50/70 px-3 py-2">
              <span class="text-slate-500">البيئة</span>
              <span class="font-mono font-bold text-emerald-700" dir="ltr">{{ health.runtime.app_env }}</span>
            </div>
            <div class="flex items-center justify-between rounded-lg bg-slate-50/70 px-3 py-2">
              <span class="text-slate-500">Debug</span>
              <span class="font-mono font-bold" :class="health.runtime.app_debug ? 'text-amber-600' : 'text-slate-700'" dir="ltr">
                {{ health.runtime.app_debug ? 'ON' : 'OFF' }}
              </span>
            </div>
          </div>
        </div>
      </div>
    </template>

    <!-- Confirm Cleanup Failed WAHA Sessions Modal -->
    <UiModalDialog :open="cleanupModalOpen" title="تأكيد تنظيف جلسات WAHA المتوقفة" @close="cleanupModalOpen = false">
      <div class="space-y-4">
        <p class="text-sm leading-relaxed text-slate-600">
          سيتم حذف جميع الجلسات التي حالتها <span class="font-mono font-black text-rose-600">FAILED</span> من خادم WAHA
          ({{ health?.services?.waha?.counts?.failed || 0 }} جلسة)، ولن يتم المساس بأي جلسة شغالة (<span class="font-mono font-bold text-emerald-700">WORKING</span>) أو بالجلسة الافتراضية <span class="font-mono font-bold">default</span>.
        </p>

        <div class="flex justify-end gap-2 pt-2">
          <button
            type="button"
            class="rounded-xl border border-gray-200 px-4 py-2 text-xs font-bold text-slate-600 hover:bg-slate-50"
            @click="cleanupModalOpen = false"
          >
            إلغاء
          </button>
          <button
            type="button"
            :disabled="cleaningUp"
            class="rounded-xl bg-rose-600 px-5 py-2 text-xs font-black text-white transition hover:bg-rose-700 disabled:opacity-60"
            @click="confirmCleanupFailed"
          >
            {{ cleaningUp ? 'جاري التنظيف...' : 'نعم، تنظيف المتوقفة' }}
          </button>
        </div>
      </div>
    </UiModalDialog>
  </div>
</template>

<script setup lang="ts">
import {
  Activity,
  Sparkles,
  RefreshCw,
  Wifi,
  Workflow,
  Bot,
  Database,
  Clock,
  Trash2,
  CheckCircle2,
  XCircle,
} from 'lucide-vue-next'

definePageMeta({
  layout: 'admin',
  middleware: 'admin',
})

const { request, extractErrorMessage } = useApi()
const toast = useToast()

const loading = ref(true)
const testingGemini = ref(false)
const cleaningUp = ref(false)
const cleanupModalOpen = ref(false)
const autoRefresh = ref(false)
const busySession = ref<string | null>(null)

const health = ref<any>(null)
const geminiTestResult = ref<any>(null)
let refreshTimer: ReturnType<typeof setInterval> | null = null

const overallLabel = computed(() => ({
  healthy: 'النظام يعمل بكفاءة',
  warning: 'يعمل مع بعض التنبيهات',
  degraded: 'يوجد تعطل في خدمة أساسية',
}[health.value?.overall_status] || 'جاري الفحص'))

const overallBadgeClass = computed(() => ({
  healthy: 'bg-emerald-100 text-emerald-800',
  warning: 'bg-amber-100 text-amber-800',
  degraded: 'bg-rose-100 text-rose-700',
}[health.value?.overall_status] || 'bg-slate-100 text-slate-600'))

const overallDotClass = computed(() => ({
  healthy: 'bg-emerald-500',
  warning: 'bg-amber-500',
  degraded: 'bg-rose-500',
}[health.value?.overall_status] || 'bg-slate-400'))

const dbTableStats = computed(() => {
  const t = health.value?.services?.database?.tables || {}
  return [
    { label: 'المنشآت', value: t.companies ?? 0 },
    { label: 'المستخدمون', value: t.users ?? 0 },
    { label: 'المحادثات', value: t.conversations ?? 0 },
    { label: 'الرسائل', value: t.messages ?? 0 },
    { label: 'الحجوزات', value: t.appointments ?? 0 },
    { label: 'التنبيهات', value: t.notifications ?? 0 },
    { label: 'تذاكر الإصلاح', value: t.fix_tickets ?? 0 },
  ]
})

const wahaStatusClass = (status: string) => {
  switch (status) {
    case 'WORKING':
      return 'bg-emerald-100 text-emerald-700'
    case 'SCAN_QR_CODE':
    case 'STARTING':
      return 'bg-amber-100 text-amber-700'
    case 'FAILED':
      return 'bg-rose-100 text-rose-700'
    default:
      return 'bg-slate-100 text-slate-600'
  }
}

const loadHealth = async () => {
  loading.value = true
  try {
    health.value = await request<any>('/admin/system-health')
  } catch (err: any) {
    toast.error('تعذر فحص صحة النظام', extractErrorMessage(err))
  } finally {
    loading.value = false
  }
}

const runGeminiTest = async () => {
  testingGemini.value = true
  try {
    const res = await request<any>('/admin/system-health/test-gemini', { method: 'POST' })
    geminiTestResult.value = res
    toast.success(res.message)
  } catch (err: any) {
    geminiTestResult.value = err?.data || { ok: false, message: extractErrorMessage(err) }
    toast.error('فشل اختبار Gemini', extractErrorMessage(err))
  } finally {
    testingGemini.value = false
  }
}

const restartSession = async (session: string) => {
  busySession.value = session
  try {
    const res = await request<any>(`/admin/system-health/waha/sessions/${encodeURIComponent(session)}/restart`, {
      method: 'POST',
    })
    toast.success(res.message)
    await loadHealth()
  } catch (err: any) {
    toast.error('تعذرت إعادة التشغيل', extractErrorMessage(err))
  } finally {
    busySession.value = null
  }
}

const deleteSession = async (session: string) => {
  busySession.value = session
  try {
    const res = await request<any>(`/admin/system-health/waha/sessions/${encodeURIComponent(session)}`, {
      method: 'DELETE',
    })
    toast.success(res.message)
    await loadHealth()
  } catch (err: any) {
    toast.error('تعذر حذف الجلسة', extractErrorMessage(err))
  } finally {
    busySession.value = null
  }
}

const confirmCleanupFailed = async () => {
  cleaningUp.value = true
  try {
    const res = await request<any>('/admin/system-health/waha/cleanup-failed', { method: 'POST' })
    toast.success(res.message)
    cleanupModalOpen.value = false
    await loadHealth()
  } catch (err: any) {
    toast.error('تعذر تنظيف الجلسات', extractErrorMessage(err))
  } finally {
    cleaningUp.value = false
  }
}

const toggleAutoRefresh = () => {
  autoRefresh.value = !autoRefresh.value
  if (refreshTimer) {
    clearInterval(refreshTimer)
    refreshTimer = null
  }
  if (autoRefresh.value) {
    refreshTimer = setInterval(() => {
      if (!loading.value) loadHealth()
    }, 15000)
  }
}

onMounted(loadHealth)

onBeforeUnmount(() => {
  if (refreshTimer) clearInterval(refreshTimer)
})
</script>
