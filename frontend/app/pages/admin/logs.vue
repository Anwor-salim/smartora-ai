<template>
  <div class="space-y-5">
    <!-- Header -->
    <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
      <div>
        <div class="flex flex-wrap items-center gap-2.5">
          <h1 class="text-2xl font-black text-[#181A1F] sm:text-[28px]">سجل أخطاء النظام والإصلاح الذكي</h1>
          <span
            class="inline-flex items-center gap-1.5 rounded-full border px-2.5 py-1 text-[11px] font-extrabold"
            :class="bridge.online
              ? (bridge.busy ? 'border-amber-200 bg-amber-50 text-amber-700' : 'border-emerald-200 bg-emerald-50 text-emerald-700')
              : 'border-rose-200 bg-rose-50 text-rose-600'"
            :title="bridge.message"
          >
            <span
              class="h-2 w-2 rounded-full"
              :class="bridge.online
                ? (bridge.busy ? 'animate-pulse bg-amber-500' : 'bg-emerald-500')
                : 'bg-rose-500'"
            ></span>
            <span>
              {{ bridge.online ? (bridge.busy ? 'الوكيل يعمل حالياً' : 'الوكيل البرمجي متصل') : 'الوكيل غير متصل' }}
            </span>
          </span>
        </div>
        <p class="mt-1 text-xs font-medium text-slate-500 sm:text-sm">
          استعرض أخطاء Laravel، اطلب تحليلاً وشرحاً فورياً من الوكيل البرمجي، ثم اعتمد الإصلاح التلقائي بخطوة ثانية آمنة.
        </p>
      </div>

      <div class="flex flex-wrap items-center gap-2">
        <button
          v-if="activeView === 'logs'"
          type="button"
          class="inline-flex items-center gap-2 rounded-xl border px-3.5 py-2.5 text-xs font-bold transition"
          :class="autoRefresh
            ? 'border-emerald-200 bg-emerald-50 text-emerald-700'
            : 'border-gray-200 bg-white text-slate-700 hover:bg-slate-50'"
          @click="toggleAutoRefresh"
        >
          <span
            class="h-2 w-2 rounded-full"
            :class="autoRefresh ? 'animate-pulse bg-emerald-500' : 'bg-slate-300'"
          ></span>
          <span>{{ autoRefresh ? 'تحديث تلقائي (10ث)' : 'تحديث تلقائي' }}</span>
        </button>

        <button
          type="button"
          :disabled="loading || ticketsLoading"
          class="inline-flex items-center gap-2 rounded-xl border border-gray-200 bg-white px-3.5 py-2.5 text-xs font-bold text-slate-700 transition hover:bg-slate-50 disabled:opacity-60"
          @click="refreshActiveView"
        >
          <RefreshCw class="h-4 w-4" :class="loading || ticketsLoading ? 'animate-spin' : ''" />
          <span>تحديث</span>
        </button>

        <button
          v-if="activeView === 'logs' && currentFile.exists && currentFile.size_bytes > 0"
          type="button"
          class="inline-flex items-center gap-2 rounded-xl bg-rose-50 px-3.5 py-2.5 text-xs font-black text-rose-600 transition hover:bg-rose-100"
          @click="clearModalOpen = true"
        >
          <Trash2 class="h-4 w-4" />
          <span>تفريغ السجل</span>
        </button>
      </div>
    </div>

    <!-- Main View Switcher -->
    <div class="flex flex-wrap items-center gap-2 rounded-2xl border border-gray-100 bg-white p-2">
      <button
        type="button"
        class="inline-flex items-center gap-2 rounded-xl px-4 py-2.5 text-xs font-extrabold transition sm:text-sm"
        :class="activeView === 'logs'
          ? 'bg-[#1F2227] text-white shadow-xs'
          : 'text-slate-600 hover:bg-slate-100'"
        @click="activeView = 'logs'"
      >
        <Terminal class="h-4 w-4" />
        <span>سجل الأخطاء (Laravel Logs)</span>
        <span
          v-if="counts.errors > 0"
          class="rounded-full px-2 py-0.5 text-[11px] font-black"
          :class="activeView === 'logs' ? 'bg-rose-500 text-white' : 'bg-rose-100 text-rose-700'"
        >
          {{ counts.errors }}
        </span>
      </button>

      <button
        type="button"
        class="inline-flex items-center gap-2 rounded-xl px-4 py-2.5 text-xs font-extrabold transition sm:text-sm"
        :class="activeView === 'tickets'
          ? 'bg-[#10B981] text-white shadow-xs'
          : 'text-slate-600 hover:bg-slate-100'"
        @click="activeView = 'tickets'; loadTickets()"
      >
        <Sparkles class="h-4 w-4" />
        <span>التحليل والإصلاح بالذكاء الاصطناعي</span>
        <span
          v-if="activeTicketsAttentionCount > 0"
          class="rounded-full px-2 py-0.5 text-[11px] font-black"
          :class="activeView === 'tickets' ? 'bg-white/20 text-white' : 'bg-emerald-100 text-emerald-700'"
        >
          {{ activeTicketsAttentionCount }}
        </span>
      </button>
    </div>

    <!-- ==================== VIEW 1: LARAVEL LOGS ==================== -->
    <template v-if="activeView === 'logs'">
      <!-- Summary KPI Cards -->
      <div class="grid grid-cols-2 gap-3 lg:grid-cols-4">
        <button
          type="button"
          class="rounded-2xl border bg-white p-4 text-start transition hover:shadow-xs"
          :class="level === 'all' ? 'border-[#10B981] ring-2 ring-emerald-500/15' : 'border-gray-100'"
          @click="setLevel('all')"
        >
          <div class="flex items-center justify-between">
            <span class="text-xs font-bold text-slate-500">إجمالي السجلات</span>
            <span class="flex h-8 w-8 items-center justify-center rounded-xl bg-slate-100 text-slate-600">
              <Terminal class="h-4 w-4" />
            </span>
          </div>
          <p class="mt-2 text-2xl font-black text-[#181A1F]">{{ counts.all }}</p>
          <p class="mt-0.5 text-[11px] text-slate-400">{{ currentFile.name }} · {{ currentFile.size_formatted }}</p>
        </button>

        <button
          type="button"
          class="rounded-2xl border bg-white p-4 text-start transition hover:shadow-xs"
          :class="level === 'errors' ? 'border-rose-500 ring-2 ring-rose-500/15' : 'border-gray-100'"
          @click="setLevel('errors')"
        >
          <div class="flex items-center justify-between">
            <span class="text-xs font-bold text-slate-500">الأخطاء الحرجة</span>
            <span class="flex h-8 w-8 items-center justify-center rounded-xl bg-rose-50 text-rose-600">
              <XCircle class="h-4 w-4" />
            </span>
          </div>
          <p class="mt-2 text-2xl font-black" :class="counts.errors > 0 ? 'text-rose-600' : 'text-[#181A1F]'">
            {{ counts.errors }}
          </p>
          <p class="mt-0.5 text-[11px] text-slate-400">ERROR / CRITICAL / ALERT</p>
        </button>

        <button
          type="button"
          class="rounded-2xl border bg-white p-4 text-start transition hover:shadow-xs"
          :class="level === 'warning' ? 'border-amber-500 ring-2 ring-amber-500/15' : 'border-gray-100'"
          @click="setLevel('warning')"
        >
          <div class="flex items-center justify-between">
            <span class="text-xs font-bold text-slate-500">التحذيرات</span>
            <span class="flex h-8 w-8 items-center justify-center rounded-xl bg-amber-50 text-amber-600">
              <AlertTriangle class="h-4 w-4" />
            </span>
          </div>
          <p class="mt-2 text-2xl font-black" :class="counts.warning > 0 ? 'text-amber-600' : 'text-[#181A1F]'">
            {{ counts.warning }}
          </p>
          <p class="mt-0.5 text-[11px] text-slate-400">WARNING (مثل فشل Gemini / Webhook)</p>
        </button>

        <button
          type="button"
          class="rounded-2xl border bg-white p-4 text-start transition hover:shadow-xs"
          :class="level === 'info' ? 'border-sky-500 ring-2 ring-sky-500/15' : 'border-gray-100'"
          @click="setLevel('info')"
        >
          <div class="flex items-center justify-between">
            <span class="text-xs font-bold text-slate-500">معلومات وأحداث</span>
            <span class="flex h-8 w-8 items-center justify-center rounded-xl bg-sky-50 text-sky-600">
              <Info class="h-4 w-4" />
            </span>
          </div>
          <p class="mt-2 text-2xl font-black text-[#181A1F]">{{ counts.info }}</p>
          <p class="mt-0.5 text-[11px] text-slate-400">INFO / NOTICE</p>
        </button>
      </div>

      <!-- Filters & Search Toolbar -->
      <div class="rounded-2xl border border-gray-100 bg-white p-4 space-y-4">
        <div class="flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between">
          <div class="relative flex-1">
            <Search class="pointer-events-none absolute top-1/2 right-3.5 h-4 w-4 -translate-y-1/2 text-slate-400" />
            <input
              v-model="search"
              type="text"
              placeholder="ابحث في السجلات (مثلاً: Gemini، 429، 403، WhatsApp، WAHA، SQLSTATE...)"
              class="w-full rounded-xl border border-gray-200 bg-slate-50/50 py-2.5 pr-10 pl-4 text-xs font-medium text-[#181A1F] placeholder:text-slate-400 focus:border-[#10B981] focus:bg-white focus:outline-none sm:text-sm"
              @input="onSearchInput"
            />
          </div>

          <div class="flex flex-wrap items-center gap-2">
            <select
              v-if="files.length > 0"
              v-model="selectedFile"
              class="rounded-xl border border-gray-200 bg-white px-3 py-2.5 text-xs font-bold text-slate-700 focus:border-[#10B981] focus:outline-none"
              @change="loadLogs"
            >
              <option v-for="f in files" :key="f.name" :value="f.name">
                {{ f.name }} ({{ f.size_formatted }})
              </option>
            </select>

            <select
              v-model.number="limit"
              class="rounded-xl border border-gray-200 bg-white px-3 py-2.5 text-xs font-bold text-slate-700 focus:border-[#10B981] focus:outline-none"
              @change="loadLogs"
            >
              <option :value="50">آخر 50 سجل</option>
              <option :value="100">آخر 100 سجل</option>
              <option :value="250">آخر 250 سجل</option>
              <option :value="500">آخر 500 سجل</option>
            </select>
          </div>
        </div>

        <!-- Date & Time Filter Row -->
        <div class="flex flex-col gap-3 border-t border-gray-100 pt-3 lg:flex-row lg:items-center lg:justify-between">
          <!-- Quick Date Presets -->
          <div class="flex flex-wrap items-center gap-1.5">
            <span class="ml-1 inline-flex items-center gap-1 text-[11px] font-extrabold text-slate-500">
              <Calendar class="h-3.5 w-3.5" />
              <span>الفترة:</span>
            </span>
            <button
              v-for="preset in datePresets"
              :key="preset.key"
              type="button"
              class="rounded-lg px-2.5 py-1 text-[11px] font-extrabold transition"
              :class="activeDatePreset === preset.key
                ? 'bg-[#10B981] text-white'
                : 'bg-slate-100 text-slate-600 hover:bg-slate-200'"
              @click="applyDatePreset(preset.key)"
            >
              {{ preset.label }}
            </button>
          </div>

          <!-- Custom Date & Time Inputs -->
          <div class="flex flex-wrap items-center gap-2 text-xs">
            <label class="inline-flex items-center gap-1.5 rounded-xl border border-gray-200 bg-slate-50/60 px-2.5 py-1.5">
              <span class="text-[11px] font-bold text-slate-500">من يوم</span>
              <input
                v-model="dateFrom"
                type="date"
                class="bg-transparent font-mono text-xs font-bold text-[#181A1F] focus:outline-none"
                @change="onManualDateTimeChange"
              />
            </label>

            <label class="inline-flex items-center gap-1.5 rounded-xl border border-gray-200 bg-slate-50/60 px-2.5 py-1.5">
              <span class="text-[11px] font-bold text-slate-500">إلى يوم</span>
              <input
                v-model="dateTo"
                type="date"
                class="bg-transparent font-mono text-xs font-bold text-[#181A1F] focus:outline-none"
                @change="onManualDateTimeChange"
              />
            </label>

            <label class="inline-flex items-center gap-1.5 rounded-xl border border-gray-200 bg-slate-50/60 px-2.5 py-1.5">
              <Clock class="h-3.5 w-3.5 text-slate-400" />
              <span class="text-[11px] font-bold text-slate-500">من</span>
              <input
                v-model="timeFrom"
                type="time"
                class="bg-transparent font-mono text-xs font-bold text-[#181A1F] focus:outline-none"
                @change="onManualDateTimeChange"
              />
            </label>

            <label class="inline-flex items-center gap-1.5 rounded-xl border border-gray-200 bg-slate-50/60 px-2.5 py-1.5">
              <span class="text-[11px] font-bold text-slate-500">إلى</span>
              <input
                v-model="timeTo"
                type="time"
                class="bg-transparent font-mono text-xs font-bold text-[#181A1F] focus:outline-none"
                @change="onManualDateTimeChange"
              />
            </label>

            <button
              v-if="hasActiveDateTimeFilter || search.trim()"
              type="button"
              class="rounded-xl bg-rose-50 px-2.5 py-1.5 text-[11px] font-extrabold text-rose-600 transition hover:bg-rose-100"
              @click="resetFilters"
            >
              مسح الفلاتر
            </button>
          </div>
        </div>

        <div class="flex items-center gap-5 overflow-x-auto border-t border-gray-100 pt-3 text-xs font-bold sm:text-sm">
          <button
            v-for="tab in levelTabs"
            :key="tab.key"
            type="button"
            class="flex shrink-0 items-center gap-2 border-b-2 pb-2 transition"
            :class="level === tab.key
              ? 'border-[#10B981] text-[#181A1F]'
              : 'border-transparent text-slate-400 hover:text-slate-700'"
            @click="setLevel(tab.key)"
          >
            <span>{{ tab.label }}</span>
            <span
              class="rounded-full px-2 py-0.5 text-[11px] font-extrabold"
              :class="tabBadgeClass(tab.key)"
            >
              {{ counts[tab.key] ?? 0 }}
            </span>
          </button>
        </div>
      </div>

      <!-- Truncated Tail Notice -->
      <div
        v-if="currentFile.truncated"
        class="flex items-center gap-2.5 rounded-2xl border border-amber-200 bg-amber-50/70 px-4 py-3 text-xs font-bold text-amber-800"
      >
        <AlertTriangle class="h-4 w-4 shrink-0 text-amber-600" />
        <span>
          حجم ملف السجل ({{ currentFile.size_formatted }}) كبير، لذلك يتم عرض أحدث 2 MB من السجل لضمان سرعة التصفح.
        </span>
      </div>

      <!-- Log Entries List -->
      <div class="overflow-hidden rounded-2xl border border-gray-100 bg-white">
        <div class="flex flex-wrap items-center justify-between gap-2 border-b border-gray-100 bg-slate-50/60 px-5 py-3 text-xs">
          <span class="font-bold text-slate-600">
            عرض {{ entries.length }} من أصل {{ totalMatched }} نتيجة مطابقة
          </span>
          <span v-if="currentFile.modified_at" class="font-mono text-[11px] text-slate-400" dir="ltr">
            Last updated: {{ currentFile.modified_at }}
          </span>
        </div>

        <div v-if="loading && !entries.length" class="p-12 text-center text-sm font-bold text-slate-400">
          جاري قراءة سجل النظام...
        </div>

        <div v-else-if="!entries.length" class="p-12 text-center">
          <div class="mx-auto mb-3 flex h-12 w-12 items-center justify-center rounded-2xl bg-emerald-50 text-emerald-600">
            <CheckCircle2 class="h-6 w-6" />
          </div>
          <p class="text-sm font-extrabold text-[#181A1F]">لا توجد سجلات مطابقة</p>
          <p class="mt-1 text-xs text-slate-400">
            {{ currentFile.exists ? 'لا توجد أخطاء أو إدخالات تطابق الفلتر الحالي.' : 'لم يتم إنشاء ملف laravel.log بعد.' }}
          </p>
        </div>

        <div v-else class="divide-y divide-gray-100">
          <div
            v-for="entry in entries"
            :key="entry.id"
            class="p-4 transition hover:bg-slate-50/60"
            :class="entry.is_error ? 'bg-rose-50/15' : ''"
          >
            <div class="flex flex-col gap-2.5 sm:flex-row sm:items-start sm:justify-between">
              <div class="min-w-0 flex-1 space-y-1.5">
                <div class="flex flex-wrap items-center gap-2">
                  <span
                    class="inline-flex items-center rounded-lg px-2 py-0.5 text-[11px] font-black uppercase tracking-wide"
                    :class="levelBadgeClass(entry.level)"
                  >
                    {{ entry.level }}
                  </span>

                  <span class="font-mono text-xs font-semibold text-slate-500" dir="ltr">
                    {{ entry.timestamp }}
                  </span>

                  <span class="rounded-md bg-slate-100 px-2 py-0.5 font-mono text-[10px] font-bold text-slate-500">
                    {{ entry.environment }}
                  </span>
                </div>

                <p
                  class="break-words text-xs font-bold leading-relaxed text-[#181A1F] sm:text-[13px]"
                  dir="auto"
                >
                  {{ entry.message }}
                </p>
              </div>

              <!-- Entry Actions -->
              <div class="flex shrink-0 flex-wrap items-center gap-1.5 self-end sm:self-start">
                <button
                  type="button"
                  :disabled="analyzingEntryId === entry.id"
                  class="inline-flex items-center gap-1.5 rounded-lg bg-[#10B981] px-3 py-1.5 text-[11px] font-black text-white shadow-xs transition hover:bg-[#059669] disabled:opacity-60"
                  title="إرسال هذا الخطأ للوكيل البرمجي للشرح والتحليل أولاً"
                  @click="startAnalyzeEntry(entry)"
                >
                  <Sparkles class="h-3.5 w-3.5" :class="analyzingEntryId === entry.id ? 'animate-spin' : ''" />
                  <span>{{ analyzingEntryId === entry.id ? 'جاري الإرسال...' : 'تحليل وشرح بالـ AI' }}</span>
                </button>

                <button
                  type="button"
                  class="inline-flex items-center gap-1 rounded-lg border border-gray-200 bg-white px-2.5 py-1.5 text-[11px] font-bold text-slate-600 transition hover:bg-slate-50"
                  title="نسخ تفاصيل الخطأ"
                  @click="copyEntry(entry)"
                >
                  <Check v-if="copiedId === entry.id" class="h-3.5 w-3.5 text-emerald-600" />
                  <Copy v-else class="h-3.5 w-3.5" />
                  <span>{{ copiedId === entry.id ? 'تم النسخ' : 'نسخ' }}</span>
                </button>

                <button
                  v-if="entry.has_context"
                  type="button"
                  class="inline-flex items-center gap-1 rounded-lg px-2.5 py-1.5 text-[11px] font-extrabold transition"
                  :class="expandedIds[entry.id]
                    ? 'bg-[#1F2227] text-white'
                    : 'bg-slate-100 text-slate-700 hover:bg-slate-200'"
                  @click="toggleExpand(entry.id)"
                >
                  <span>{{ expandedIds[entry.id] ? 'إخفاء التتبع' : 'Stack Trace' }}</span>
                  <ChevronUp v-if="expandedIds[entry.id]" class="h-3.5 w-3.5" />
                  <ChevronDown v-else class="h-3.5 w-3.5" />
                </button>
              </div>
            </div>

            <div
              v-if="entry.has_context && expandedIds[entry.id]"
              class="mt-3 overflow-x-auto rounded-xl bg-[#181A1F] p-4 text-left"
              dir="ltr"
            >
              <pre class="max-h-96 overflow-y-auto whitespace-pre-wrap break-all font-mono text-[11px] leading-relaxed text-slate-200">{{ entry.context }}</pre>
            </div>
          </div>
        </div>
      </div>
    </template>

    <!-- ==================== VIEW 2: AI ANALYSIS & FIX TICKETS ==================== -->
    <template v-else>
      <!-- Ticket Filter Bar -->
      <div class="rounded-2xl border border-gray-100 bg-white px-5 pt-3">
        <div class="flex items-center gap-5 overflow-x-auto text-xs font-bold sm:text-sm">
          <button
            v-for="tab in ticketTabs"
            :key="tab.key"
            type="button"
            class="flex shrink-0 items-center gap-2 border-b-2 pb-3 transition"
            :class="ticketStatusFilter === tab.key
              ? 'border-[#10B981] text-[#181A1F]'
              : 'border-transparent text-slate-400 hover:text-slate-700'"
            @click="ticketStatusFilter = tab.key; loadTickets()"
          >
            <span>{{ tab.label }}</span>
            <span
              class="rounded-full px-2 py-0.5 text-[11px] font-extrabold"
              :class="ticketStatusFilter === tab.key ? 'bg-emerald-50 text-emerald-700' : 'bg-slate-100 text-slate-500'"
            >
              {{ ticketCounts[tab.key] ?? 0 }}
            </span>
          </button>
        </div>
      </div>

      <!-- Tickets List -->
      <div v-if="ticketsLoading && !tickets.length" class="rounded-2xl border border-gray-100 bg-white p-12 text-center text-sm font-bold text-slate-400">
        جاري تحميل تذاكر التحليل والإصلاح...
      </div>

      <div v-else-if="!tickets.length" class="rounded-2xl border border-gray-100 bg-white p-12 text-center">
        <div class="mx-auto mb-3 flex h-12 w-12 items-center justify-center rounded-2xl bg-emerald-50 text-emerald-600">
          <Sparkles class="h-6 w-6" />
        </div>
        <p class="text-sm font-extrabold text-[#181A1F]">لا توجد تذاكر تحليل بعد</p>
        <p class="mt-1 text-xs text-slate-400">
          انتقل إلى تبويب «سجل الأخطاء» واضغط زر «تحليل وشرح بالـ AI» بجانب أي خطأ لتبدأ الخطوة الأولى.
        </p>
      </div>

      <div v-else class="space-y-4">
        <div
          v-for="ticket in tickets"
          :key="ticket.id"
          class="overflow-hidden rounded-2xl border bg-white transition"
          :class="ticket.status === 'awaiting_approval' ? 'border-emerald-200 ring-1 ring-emerald-500/15' : 'border-gray-100'"
        >
          <!-- Ticket Header -->
          <div class="flex flex-col gap-3 border-b border-gray-100 bg-slate-50/60 px-5 py-3.5 sm:flex-row sm:items-center sm:justify-between">
            <div class="flex flex-wrap items-center gap-2">
              <span class="font-mono text-xs font-black text-slate-500">#{{ ticket.id }}</span>
              <span
                class="inline-flex items-center gap-1.5 rounded-lg px-2.5 py-1 text-[11px] font-black"
                :class="ticketStatusClass(ticket.status)"
              >
                <Loader2 v-if="ticket.status === 'analyzing' || ticket.status === 'fixing'" class="h-3.5 w-3.5 animate-spin" />
                <span>{{ ticketStatusLabel(ticket.status) }}</span>
              </span>

              <span
                v-if="ticket.severity"
                class="rounded-lg px-2 py-0.5 text-[10px] font-black"
                :class="severityClass(ticket.severity)"
              >
                {{ severityLabel(ticket.severity) }}
              </span>

              <span
                v-if="ticket.status !== 'analyzing'"
                class="rounded-lg px-2 py-0.5 text-[10px] font-bold"
                :class="ticket.needs_code_fix ? 'bg-indigo-50 text-indigo-700' : 'bg-slate-100 text-slate-600'"
              >
                {{ ticket.needs_code_fix ? 'يحتاج تعديل كود' : 'عابر / لا يحتاج تعديل كود' }}
              </span>

              <span class="text-[11px] text-slate-400">{{ ticket.created_at_formatted }} ({{ ticket.created_at_human }})</span>
            </div>

            <div class="flex items-center gap-2">
              <a
                v-if="ticket.pr_url"
                :href="ticket.pr_url"
                target="_blank"
                rel="noopener"
                class="inline-flex items-center gap-1 rounded-lg bg-[#1F2227] px-2.5 py-1.5 text-[11px] font-extrabold text-white transition hover:bg-[#2A2E35]"
              >
                <GitPullRequest class="h-3.5 w-3.5 text-emerald-400" />
                <span>PR #{{ ticket.pr_number }}</span>
                <ExternalLink class="h-3 w-3" />
              </a>

              <button
                type="button"
                class="rounded-lg bg-rose-50 p-1.5 text-rose-600 transition hover:bg-rose-100"
                title="حذف التذكرة"
                @click="deleteTicket(ticket.id)"
              >
                <Trash2 class="h-4 w-4" />
              </button>
            </div>
          </div>

          <!-- Ticket Body -->
          <div class="space-y-4 p-5">
            <!-- Original Log Box -->
            <div class="rounded-xl border border-gray-100 bg-slate-50/70 p-3.5">
              <div class="mb-1 flex flex-wrap items-center gap-2">
                <span class="rounded-md px-1.5 py-0.5 text-[10px] font-black uppercase" :class="levelBadgeClass(ticket.log_level)">
                  {{ ticket.log_level }}
                </span>
                <span class="font-mono text-[11px] text-slate-400" dir="ltr">{{ ticket.log_timestamp || ticket.log_file }}</span>
              </div>
              <p class="break-words text-xs font-bold text-[#181A1F]" dir="auto">{{ ticket.log_message }}</p>
            </div>

            <!-- In-Progress Banner (Step 1 or Step 2) -->
            <div
              v-if="ticket.status === 'analyzing' || ticket.status === 'fixing'"
              class="flex items-center gap-3 rounded-xl border border-sky-200 bg-sky-50/70 px-4 py-3.5 text-xs font-bold text-sky-800"
            >
              <Loader2 class="h-5 w-5 shrink-0 animate-spin text-sky-600" />
              <div>
                <p class="font-black">
                  {{ ticket.status === 'analyzing'
                    ? 'الخطوة 1: جاري قراءة الكود وتحليل سبب الخطأ (وضع القراءة فقط — بدون تعديل أي ملف)...'
                    : 'الخطوة 2: جاري تنفيذ الإصلاح المعتمد على فرع مستقل وتشغيل الفحوصات التلقائية...' }}
                </p>
                <p class="mt-0.5 text-[11px] font-medium text-sky-700/80">
                  يتم تحديث الحالة تلقائياً كل 4 ثوانٍ، وستصلك أيضاً رسالة في التنبيهات الفورية عند الانتهاء.
                </p>
              </div>
            </div>

            <!-- Error Banner -->
            <div
              v-if="ticket.error_message"
              class="rounded-xl border border-rose-200 bg-rose-50/70 px-4 py-3 text-xs font-bold text-rose-700"
            >
              {{ ticket.error_message }}
            </div>

            <!-- Step 1 Analysis Output -->
            <div v-if="ticket.analysis_summary || ticket.root_cause || ticket.proposed_plan" class="grid grid-cols-1 gap-3 lg:grid-cols-3">
              <div class="rounded-xl border border-gray-100 bg-white p-4">
                <p class="text-[11px] font-black text-emerald-700">1. شرح المشكلة</p>
                <p class="mt-1.5 whitespace-pre-line text-xs leading-relaxed text-slate-700">{{ ticket.analysis_summary }}</p>
              </div>

              <div class="rounded-xl border border-gray-100 bg-white p-4">
                <p class="text-[11px] font-black text-amber-700">2. السبب الجذري التقني</p>
                <p class="mt-1.5 whitespace-pre-line text-xs leading-relaxed text-slate-700">{{ ticket.root_cause || '—' }}</p>
                <div v-if="ticket.affected_files?.length" class="mt-2.5 flex flex-wrap gap-1.5" dir="ltr">
                  <span
                    v-for="f in ticket.affected_files"
                    :key="f"
                    class="rounded-md bg-slate-100 px-2 py-0.5 font-mono text-[10px] font-bold text-slate-600"
                  >
                    {{ f }}
                  </span>
                </div>
              </div>

              <div class="rounded-xl border border-gray-100 bg-white p-4">
                <p class="text-[11px] font-black text-sky-700">3. خطة الإصلاح المقترحة</p>
                <p class="mt-1.5 whitespace-pre-line text-xs leading-relaxed text-slate-700">{{ ticket.proposed_plan || '—' }}</p>
              </div>
            </div>

            <!-- Step 2: Explicit Admin Approval Box -->
            <div
              v-if="ticket.status === 'awaiting_approval' || (ticket.status === 'failed' && ticket.analysis_summary)"
              class="rounded-2xl border border-emerald-200 bg-emerald-50/40 p-4 space-y-3"
            >
              <div class="flex flex-wrap items-center justify-between gap-2">
                <div>
                  <p class="text-xs font-black text-[#181A1F]">الخطوة 2: إصدار أمر الإصلاح المباشر</p>
                  <p class="text-[11px] font-medium text-slate-500">
                    لن يقوم الوكيل بتعديل أي ملف إلا بعد ضغطك على زر الاعتماد أدناه، وسيتم التحقق التلقائي من صياغة الكود قبل الرفع.
                  </p>
                </div>
              </div>

              <div class="grid grid-cols-1 gap-3 lg:grid-cols-3">
                <div class="lg:col-span-2">
                  <label class="mb-1 block text-[11px] font-extrabold text-slate-700">تعليمات إضافية للوكيل (اختياري)</label>
                  <textarea
                    v-model="getApproveForm(ticket.id).admin_note"
                    rows="2"
                    placeholder="مثلاً: حافظ على السلوك الحالي للجلسات المتصلة، أو أضف رسالة خطأ أوضح..."
                    class="w-full rounded-xl border border-gray-200 bg-white px-3 py-2 text-xs text-[#181A1F] focus:border-[#10B981] focus:outline-none"
                  ></textarea>
                </div>

                <div>
                  <label class="mb-1 block text-[11px] font-extrabold text-slate-700">طريقة تطبيق الإصلاح</label>
                  <select
                    v-model="getApproveForm(ticket.id).fix_mode"
                    class="w-full rounded-xl border border-gray-200 bg-white px-3 py-2.5 text-xs font-bold text-slate-700 focus:border-[#10B981] focus:outline-none"
                  >
                    <option value="pr">إنشاء Pull Request للمراجعة أولاً (موصى به)</option>
                    <option value="direct_main">إصلاح ونشر مباشر على main فوراً</option>
                  </select>
                </div>
              </div>

              <div class="flex flex-wrap items-center justify-end gap-2 pt-1">
                <button
                  type="button"
                  class="rounded-xl border border-gray-200 bg-white px-3.5 py-2 text-xs font-bold text-slate-600 transition hover:bg-slate-50"
                  @click="reanalyzeTicket(ticket.id)"
                >
                  إعادة التحليل
                </button>
                <button
                  type="button"
                  class="rounded-xl border border-rose-200 bg-white px-3.5 py-2 text-xs font-bold text-rose-600 transition hover:bg-rose-50"
                  @click="rejectTicket(ticket.id)"
                >
                  تجاهل / إغلاق
                </button>
                <button
                  type="button"
                  :disabled="actionBusyId === ticket.id"
                  class="inline-flex items-center gap-2 rounded-xl bg-[#10B981] px-4 py-2 text-xs font-black text-white shadow-xs transition hover:bg-[#059669] disabled:opacity-60"
                  @click="approveFix(ticket.id)"
                >
                  <Wrench class="h-4 w-4" />
                  <span>{{ actionBusyId === ticket.id ? 'جاري الإرسال...' : 'اعتماد وتنفيذ الإصلاح الآن' }}</span>
                </button>
              </div>
            </div>

            <!-- Failed without analysis: Retry button -->
            <div v-else-if="ticket.status === 'failed'" class="flex justify-end gap-2">
              <button
                type="button"
                class="rounded-xl bg-[#1F2227] px-4 py-2 text-xs font-black text-white transition hover:bg-[#2A2E35]"
                @click="reanalyzeTicket(ticket.id)"
              >
                إعادة محاولة التحليل
              </button>
            </div>

            <!-- Step 2/3 Fix Result (PR Open or Fixed) -->
            <div
              v-if="ticket.fix_summary || ticket.git_diff || ticket.verification_output"
              class="space-y-3 rounded-2xl border border-gray-100 bg-slate-50/50 p-4"
            >
              <div class="flex flex-wrap items-center justify-between gap-2">
                <div class="flex flex-wrap items-center gap-2">
                  <span class="text-xs font-black text-[#181A1F]">نتيجة التنفيذ والتغييرات</span>
                  <span v-if="ticket.git_branch" class="rounded-md bg-slate-200/70 px-2 py-0.5 font-mono text-[10px] font-bold text-slate-700" dir="ltr">
                    {{ ticket.git_branch }}
                  </span>
                  <span v-if="ticket.git_commit" class="rounded-md bg-emerald-100 px-2 py-0.5 font-mono text-[10px] font-bold text-emerald-700" dir="ltr">
                    {{ ticket.git_commit }}
                  </span>
                </div>

                <div class="flex flex-wrap items-center gap-2">
                  <button
                    v-if="ticket.git_diff"
                    type="button"
                    class="rounded-lg border border-gray-200 bg-white px-2.5 py-1 text-[11px] font-bold text-slate-700 hover:bg-slate-50"
                    @click="diffOpenIds[ticket.id] = !diffOpenIds[ticket.id]"
                  >
                    {{ diffOpenIds[ticket.id] ? 'إخفاء Git Diff' : 'عرض Git Diff' }}
                  </button>

                  <button
                    v-if="ticket.status === 'pr_open' && ticket.pr_number"
                    type="button"
                    :disabled="actionBusyId === ticket.id"
                    class="inline-flex items-center gap-1.5 rounded-xl bg-[#10B981] px-4 py-2 text-xs font-black text-white shadow-xs transition hover:bg-[#059669] disabled:opacity-60"
                    @click="mergePr(ticket.id)"
                  >
                    <GitMerge class="h-4 w-4" />
                    <span>{{ actionBusyId === ticket.id ? 'جاري الدمج...' : 'دمج الـ PR ونشر التحديث على السيرفر' }}</span>
                  </button>
                </div>
              </div>

              <p v-if="ticket.fix_summary" class="whitespace-pre-line text-xs leading-relaxed text-slate-700">
                {{ ticket.fix_summary }}
              </p>

              <!-- Verification Output -->
              <div v-if="ticket.verification_output" class="rounded-xl bg-[#181A1F] p-3 text-left" dir="ltr">
                <p class="mb-1 text-[10px] font-bold uppercase text-emerald-400">Verification Output</p>
                <pre class="max-h-40 overflow-auto whitespace-pre-wrap break-all font-mono text-[11px] text-slate-200">{{ ticket.verification_output }}</pre>
              </div>

              <!-- Colored Git Diff Viewer -->
              <div v-if="ticket.git_diff && diffOpenIds[ticket.id]" class="overflow-x-auto rounded-xl bg-[#181A1F] p-3.5 text-left" dir="ltr">
                <p class="mb-2 text-[10px] font-bold uppercase text-slate-400">Git Diff</p>
                <div class="max-h-96 overflow-y-auto font-mono text-[11px] leading-relaxed">
                  <div
                    v-for="(line, idx) in ticket.git_diff.split('\n')"
                    :key="idx"
                    class="whitespace-pre-wrap break-all px-1.5"
                    :class="diffLineClass(line)"
                  >{{ line }}</div>
                </div>
              </div>
            </div>
          </div>
        </div>
      </div>
    </template>

    <!-- Confirm Clear Log Modal -->
    <UiModalDialog :open="clearModalOpen" title="تأكيد تفريغ ملف السجل" @close="clearModalOpen = false">
      <div class="space-y-4">
        <p class="text-sm leading-relaxed text-slate-600">
          هل أنت متأكد من رغبتك في تفريغ محتوى ملف السجل
          <span class="font-mono font-extrabold text-[#181A1F]" dir="ltr">{{ currentFile.name }}</span>؟
          سيتم مسح جميع السطور الحالية نهائياً ولن يؤثر ذلك على عمل النظام أو تذاكر الإصلاح المحفوظة.
        </p>

        <div class="flex justify-end gap-2 pt-2">
          <button
            type="button"
            class="rounded-xl border border-gray-200 px-4 py-2 text-xs font-bold text-slate-600 hover:bg-slate-50"
            @click="clearModalOpen = false"
          >
            إلغاء
          </button>
          <button
            type="button"
            :disabled="clearing"
            class="rounded-xl bg-rose-600 px-5 py-2 text-xs font-black text-white transition hover:bg-rose-700 disabled:opacity-60"
            @click="confirmClearLogs"
          >
            {{ clearing ? 'جاري التفريغ...' : 'نعم، تفريغ السجل' }}
          </button>
        </div>
      </div>
    </UiModalDialog>
  </div>
</template>

<script setup lang="ts">
import {
  Terminal,
  RefreshCw,
  Trash2,
  Search,
  XCircle,
  AlertTriangle,
  Info,
  CheckCircle2,
  Copy,
  Check,
  ChevronDown,
  ChevronUp,
  Sparkles,
  Wrench,
  Loader2,
  GitPullRequest,
  GitMerge,
  ExternalLink,
  Calendar,
  Clock,
} from 'lucide-vue-next'

definePageMeta({
  layout: 'admin',
  middleware: 'admin',
})

const { request, extractErrorMessage } = useApi()
const toast = useToast()

const activeView = ref<'logs' | 'tickets'>('logs')

// Logs state
const loading = ref(true)
const clearing = ref(false)
const clearModalOpen = ref(false)
const autoRefresh = ref(false)
const level = ref('all')
const search = ref('')
const limit = ref(100)
const selectedFile = ref('')
const dateFrom = ref('')
const dateTo = ref('')
const timeFrom = ref('')
const timeTo = ref('')
const activeDatePreset = ref<'all' | 'today' | 'yesterday' | '7d' | 'custom'>('all')

const datePresets = [
  { key: 'all', label: 'الكل' },
  { key: 'today', label: 'اليوم' },
  { key: 'yesterday', label: 'أمس' },
  { key: '7d', label: 'آخر 7 أيام' },
] as const

const hasActiveDateTimeFilter = computed(() =>
  Boolean(dateFrom.value || dateTo.value || timeFrom.value || timeTo.value)
)

const formatLocalDate = (d: Date) => {
  const y = d.getFullYear()
  const m = String(d.getMonth() + 1).padStart(2, '0')
  const day = String(d.getDate()).padStart(2, '0')
  return `${y}-${m}-${day}`
}

const applyDatePreset = (preset: 'all' | 'today' | 'yesterday' | '7d') => {
  activeDatePreset.value = preset
  const now = new Date()
  if (preset === 'all') {
    dateFrom.value = ''
    dateTo.value = ''
    timeFrom.value = ''
    timeTo.value = ''
  } else if (preset === 'today') {
    const today = formatLocalDate(now)
    dateFrom.value = today
    dateTo.value = today
  } else if (preset === 'yesterday') {
    const yest = new Date(now)
    yest.setDate(now.getDate() - 1)
    const str = formatLocalDate(yest)
    dateFrom.value = str
    dateTo.value = str
  } else if (preset === '7d') {
    const start = new Date(now)
    start.setDate(now.getDate() - 6)
    dateFrom.value = formatLocalDate(start)
    dateTo.value = formatLocalDate(now)
  }
  loadLogs()
}

const onManualDateTimeChange = () => {
  activeDatePreset.value = hasActiveDateTimeFilter.value ? 'custom' : 'all'
  loadLogs()
}

const resetFilters = () => {
  search.value = ''
  dateFrom.value = ''
  dateTo.value = ''
  timeFrom.value = ''
  timeTo.value = ''
  activeDatePreset.value = 'all'
  level.value = 'all'
  loadLogs()
}

const files = ref<any[]>([])
const currentFile = ref<any>({
  name: 'laravel.log',
  exists: false,
  size_bytes: 0,
  size_formatted: '0 B',
  modified_at: null,
  truncated: false,
})
const counts = ref<any>({ all: 0, errors: 0, warning: 0, info: 0, debug: 0 })
const totalMatched = ref(0)
const entries = ref<any[]>([])
const expandedIds = ref<Record<string, boolean>>({})
const copiedId = ref<string | null>(null)
const errorLogsBadge = useState<number>('admin_error_logs_badge', () => 0)

// AI Fixer Tickets state
const ticketsLoading = ref(false)
const ticketStatusFilter = ref('all')
const tickets = ref<any[]>([])
const ticketCounts = ref<any>({
  all: 0,
  analyzing: 0,
  awaiting_approval: 0,
  fixing: 0,
  pr_open: 0,
  fixed: 0,
  failed: 0,
  rejected: 0,
})
const bridge = ref<any>({ configured: false, online: false, busy: false, message: '' })
const analyzingEntryId = ref<string | null>(null)
const actionBusyId = ref<number | null>(null)
const approveForms = ref<Record<number, { admin_note: string; fix_mode: 'pr' | 'direct_main' }>>({})
const diffOpenIds = ref<Record<number, boolean>>({})

let searchDebounce: ReturnType<typeof setTimeout> | null = null
let refreshTimer: ReturnType<typeof setInterval> | null = null
let ticketPollTimer: ReturnType<typeof setInterval> | null = null

const levelTabs = [
  { key: 'all', label: 'الكل' },
  { key: 'errors', label: 'الأخطاء فقط' },
  { key: 'warning', label: 'تحذيرات' },
  { key: 'info', label: 'معلومات' },
  { key: 'debug', label: 'تصحيح (Debug)' },
]

const ticketTabs = [
  { key: 'all', label: 'الكل' },
  { key: 'awaiting_approval', label: 'بانتظار موافقتك' },
  { key: 'analyzing', label: 'قيد التحليل' },
  { key: 'fixing', label: 'قيد الإصلاح' },
  { key: 'pr_open', label: 'PR جاهز للدمج' },
  { key: 'fixed', label: 'تم الإصلاح' },
  { key: 'failed', label: 'فشل' },
]

const activeTicketsAttentionCount = computed(() => {
  return (ticketCounts.value.awaiting_approval || 0)
    + (ticketCounts.value.pr_open || 0)
    + (ticketCounts.value.analyzing || 0)
    + (ticketCounts.value.fixing || 0)
})

const hasInProgressTickets = computed(() => {
  return (ticketCounts.value.analyzing || 0) > 0 || (ticketCounts.value.fixing || 0) > 0
})

const getApproveForm = (ticketId: number) => {
  if (!approveForms.value[ticketId]) {
    approveForms.value[ticketId] = { admin_note: '', fix_mode: 'pr' }
  }
  return approveForms.value[ticketId]
}

const tabBadgeClass = (key: string) => {
  if (key === 'errors' && (counts.value.errors ?? 0) > 0) return 'bg-rose-100 text-rose-700'
  if (key === 'warning' && (counts.value.warning ?? 0) > 0) return 'bg-amber-100 text-amber-700'
  return level.value === key ? 'bg-emerald-50 text-emerald-700' : 'bg-slate-100 text-slate-500'
}

const levelBadgeClass = (lvl: string) => {
  switch (lvl) {
    case 'emergency':
    case 'alert':
    case 'critical':
    case 'error':
      return 'bg-rose-100 text-rose-700'
    case 'warning':
      return 'bg-amber-100 text-amber-700'
    case 'info':
    case 'notice':
      return 'bg-sky-100 text-sky-700'
    default:
      return 'bg-slate-100 text-slate-600'
  }
}

const ticketStatusLabel = (status: string) => ({
  analyzing: 'قيد التحليل والشرح',
  awaiting_approval: 'بانتظار موافقتك للإصلاح',
  fixing: 'جاري تنفيذ الإصلاح',
  pr_open: 'PR جاهز للمراجعة والدمج',
  fixed: 'تم الإصلاح والنشر',
  failed: 'فشل',
  rejected: 'مغلق بدون تعديل',
}[status] || status)

const ticketStatusClass = (status: string) => ({
  analyzing: 'bg-sky-100 text-sky-700',
  awaiting_approval: 'bg-amber-100 text-amber-800',
  fixing: 'bg-indigo-100 text-indigo-700',
  pr_open: 'bg-emerald-100 text-emerald-700',
  fixed: 'bg-emerald-600 text-white',
  failed: 'bg-rose-100 text-rose-700',
  rejected: 'bg-slate-200 text-slate-600',
}[status] || 'bg-slate-100 text-slate-600')

const severityLabel = (s: string) => ({
  critical: 'حرج جداً',
  high: 'أولوية عالية',
  medium: 'متوسط',
  low: 'منخفض',
  transient: 'مؤقت / عابر',
}[s] || s)

const severityClass = (s: string) => ({
  critical: 'bg-rose-600 text-white',
  high: 'bg-rose-100 text-rose-700',
  medium: 'bg-amber-100 text-amber-700',
  low: 'bg-sky-100 text-sky-700',
  transient: 'bg-slate-100 text-slate-600',
}[s] || 'bg-slate-100 text-slate-600')

const diffLineClass = (line: string) => {
  if (line.startsWith('+++') || line.startsWith('---')) return 'text-slate-400 font-bold'
  if (line.startsWith('@@')) return 'text-sky-400 bg-sky-950/40'
  if (line.startsWith('+')) return 'text-emerald-300 bg-emerald-950/40'
  if (line.startsWith('-')) return 'text-rose-300 bg-rose-950/40'
  return 'text-slate-300'
}

const loadLogs = async () => {
  loading.value = true
  try {
    const params = new URLSearchParams()
    params.set('level', level.value)
    params.set('limit', String(limit.value))
    if (search.value.trim()) params.set('search', search.value.trim())
    if (selectedFile.value) params.set('file', selectedFile.value)
    if (dateFrom.value) params.set('date_from', dateFrom.value)
    if (dateTo.value) params.set('date_to', dateTo.value)
    if (timeFrom.value) params.set('time_from', timeFrom.value)
    if (timeTo.value) params.set('time_to', timeTo.value)

    const res = await request<any>(`/admin/logs?${params.toString()}`)
    files.value = res.files || []
    currentFile.value = res.current_file || currentFile.value
    if (!selectedFile.value && currentFile.value?.name) {
      selectedFile.value = currentFile.value.name
    }
    counts.value = res.counts || { all: 0, errors: 0, warning: 0, info: 0, debug: 0 }
    totalMatched.value = res.total_matched ?? 0
    entries.value = res.entries || []
    errorLogsBadge.value = counts.value.errors ?? 0
  } catch (err: any) {
    toast.error('تعذر قراءة سجل الأخطاء', extractErrorMessage(err))
  } finally {
    loading.value = false
  }
}

const loadTickets = async (silent = false) => {
  if (!silent) ticketsLoading.value = true
  try {
    const res = await request<any>(`/admin/logs/tickets?status=${encodeURIComponent(ticketStatusFilter.value)}`)
    tickets.value = res.tickets || []
    ticketCounts.value = res.counts || ticketCounts.value
    if (res.bridge) bridge.value = res.bridge
    syncTicketPolling()
  } catch (err: any) {
    if (!silent) toast.error('تعذر تحميل تذاكر الإصلاح', extractErrorMessage(err))
  } finally {
    if (!silent) ticketsLoading.value = false
  }
}

const syncTicketPolling = () => {
  if (hasInProgressTickets.value) {
    if (!ticketPollTimer) {
      ticketPollTimer = setInterval(() => {
        loadTickets(true)
      }, 4000)
    }
  } else if (ticketPollTimer) {
    clearInterval(ticketPollTimer)
    ticketPollTimer = null
  }
}

const refreshActiveView = () => {
  if (activeView.value === 'logs') {
    loadLogs()
    loadTickets(true)
  } else {
    loadTickets()
  }
}

const startAnalyzeEntry = async (entry: any) => {
  analyzingEntryId.value = entry.id
  try {
    const res = await request<any>('/admin/logs/tickets/analyze', {
      method: 'POST',
      body: {
        log_file: currentFile.value?.name || 'laravel.log',
        log_level: entry.level,
        log_timestamp: entry.timestamp,
        log_message: entry.message,
        log_context: entry.context || '',
      },
    })
    toast.success(res.message || 'بدأ التحليل والشرح للخطأ')
    activeView.value = 'tickets'
    ticketStatusFilter.value = 'all'
    await loadTickets()
  } catch (err: any) {
    toast.error('تعذر إرسال الخطأ للتحليل', extractErrorMessage(err))
    await loadTickets(true)
  } finally {
    analyzingEntryId.value = null
  }
}

const reanalyzeTicket = async (id: number) => {
  actionBusyId.value = id
  try {
    const res = await request<any>(`/admin/logs/tickets/${id}/reanalyze`, { method: 'POST' })
    toast.success(res.message || 'تمت إعادة إرسال التذكرة للتحليل')
    await loadTickets()
  } catch (err: any) {
    toast.error('تعذر إعادة التحليل', extractErrorMessage(err))
  } finally {
    actionBusyId.value = null
  }
}

const approveFix = async (id: number) => {
  actionBusyId.value = id
  const form = getApproveForm(id)
  try {
    const res = await request<any>(`/admin/logs/tickets/${id}/approve`, {
      method: 'POST',
      body: {
        admin_note: form.admin_note,
        fix_mode: form.fix_mode,
      },
    })
    toast.success(res.message || 'تم اعتماد وتنفيذ الإصلاح')
    await loadTickets()
  } catch (err: any) {
    toast.error('تعذر تنفيذ الإصلاح', extractErrorMessage(err))
  } finally {
    actionBusyId.value = null
  }
}

const mergePr = async (id: number) => {
  actionBusyId.value = id
  try {
    const res = await request<any>(`/admin/logs/tickets/${id}/merge`, { method: 'POST' })
    toast.success(res.message || 'تم إرسال أمر دمج الـ Pull Request')
    await loadTickets()
  } catch (err: any) {
    toast.error('تعذر الدمج', extractErrorMessage(err))
  } finally {
    actionBusyId.value = null
  }
}

const rejectTicket = async (id: number) => {
  actionBusyId.value = id
  const form = getApproveForm(id)
  try {
    const res = await request<any>(`/admin/logs/tickets/${id}/reject`, {
      method: 'POST',
      body: { admin_note: form.admin_note },
    })
    toast.success(res.message || 'تم إغلاق التذكرة')
    await loadTickets()
  } catch (err: any) {
    toast.error('تعذر الإغلاق', extractErrorMessage(err))
  } finally {
    actionBusyId.value = null
  }
}

const deleteTicket = async (id: number) => {
  try {
    const res = await request<any>(`/admin/logs/tickets/${id}`, { method: 'DELETE' })
    toast.success(res.message || 'تم حذف التذكرة')
    await loadTickets()
  } catch (err: any) {
    toast.error('تعذر الحذف', extractErrorMessage(err))
  }
}

const setLevel = (next: string) => {
  level.value = next
  loadLogs()
}

const onSearchInput = () => {
  if (searchDebounce) clearTimeout(searchDebounce)
  searchDebounce = setTimeout(() => {
    loadLogs()
  }, 300)
}

const toggleExpand = (id: string) => {
  expandedIds.value[id] = !expandedIds.value[id]
}

const copyEntry = async (entry: any) => {
  const fullText = [
    `[${entry.timestamp}] ${entry.environment}.${String(entry.level).toUpperCase()}: ${entry.message}`,
    entry.context ? entry.context : '',
  ]
    .filter(Boolean)
    .join('\n')

  try {
    await navigator.clipboard.writeText(fullText)
    copiedId.value = entry.id
    toast.success('تم نسخ تفاصيل السجل')
    setTimeout(() => {
      if (copiedId.value === entry.id) copiedId.value = null
    }, 1800)
  } catch {
    toast.error('تعذر النسخ إلى الحافظة')
  }
}

const confirmClearLogs = async () => {
  clearing.value = true
  try {
    const query = selectedFile.value ? `?file=${encodeURIComponent(selectedFile.value)}` : ''
    const res = await request<any>(`/admin/logs${query}`, { method: 'DELETE' })
    toast.success(res.message || 'تم تفريغ السجل بنجاح')
    clearModalOpen.value = false
    expandedIds.value = {}
    await loadLogs()
  } catch (err: any) {
    toast.error('تعذر تفريغ السجل', extractErrorMessage(err))
  } finally {
    clearing.value = false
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
      if (!loading.value) loadLogs()
    }, 10000)
  }
}

onMounted(() => {
  loadLogs()
  loadTickets(true)
})

onBeforeUnmount(() => {
  if (searchDebounce) clearTimeout(searchDebounce)
  if (refreshTimer) clearInterval(refreshTimer)
  if (ticketPollTimer) clearInterval(ticketPollTimer)
})
</script>
