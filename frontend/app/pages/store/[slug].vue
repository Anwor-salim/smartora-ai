<template>
  <div class="min-h-screen bg-[#F8FAFC] text-[#181A1F] pb-24" dir="rtl">
    <!-- Loading / Error States -->
    <div v-if="loading" class="mx-auto max-w-5xl px-4 py-20 text-center">
      <div class="mx-auto h-10 w-10 animate-spin rounded-full border-4 border-emerald-200 border-t-[#10B981]"></div>
      <p class="mt-4 text-sm font-bold text-slate-500">جاري تحميل المتجر...</p>
    </div>

    <div v-else-if="loadError" class="mx-auto max-w-lg px-4 py-20 text-center">
      <div class="rounded-3xl border border-gray-100 bg-white p-8 shadow-sm">
        <ShoppingBag class="mx-auto h-12 w-12 text-slate-300" />
        <h1 class="mt-4 text-xl font-black text-[#181A1F]">المتجر غير متاح حالياً</h1>
        <p class="mt-2 text-sm text-slate-500">{{ loadError }}</p>
      </div>
    </div>

    <template v-else-if="store">
      <!-- Top Store Header -->
      <header class="sticky top-0 z-30 border-b border-gray-100 bg-white/95 backdrop-blur">
        <div class="mx-auto flex max-w-6xl items-center justify-between gap-3 px-4 py-3.5 sm:px-6">
          <div class="min-w-0">
            <div class="flex items-center gap-2">
              <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-2xl bg-[#10B981] text-white shadow-xs">
                <ShoppingBag class="h-5 w-5" />
              </div>
              <div class="min-w-0">
                <h1 class="truncate text-lg font-black text-[#181A1F] sm:text-xl">{{ store.company.name }}</h1>
                <p class="truncate text-[11px] font-semibold text-slate-500">
                  {{ [store.company.address, store.company.working_hours].filter(Boolean).join(' • ') || 'اطلب بسهولة عبر السلة الإلكترونية' }}
                </p>
              </div>
            </div>
          </div>

          <div class="flex items-center gap-2">
            <a
              v-if="store.company.whatsapp_number"
              :href="`https://wa.me/${String(store.company.whatsapp_number).replace(/\\D/g, '')}`"
              target="_blank"
              class="hidden sm:inline-flex items-center gap-1.5 rounded-xl border border-gray-200 bg-white px-3 py-2 text-xs font-extrabold text-slate-700 hover:bg-slate-50"
            >
              <MessageCircle class="h-4 w-4 text-[#10B981]" />
              <span>تواصل واتساب</span>
            </a>

            <button
              type="button"
              class="relative inline-flex items-center gap-2 rounded-xl bg-[#181A1F] px-4 py-2.5 text-xs font-black text-white shadow-xs transition hover:bg-slate-800"
              @click="cartOpen = true"
            >
              <ShoppingCart class="h-4 w-4 text-[#10B981]" />
              <span>السلة</span>
              <span v-if="totalCartCount > 0" class="rounded-full bg-[#10B981] px-2 py-0.5 text-[11px] font-black text-white">
                {{ totalCartCount }}
              </span>
            </button>
          </div>
        </div>
      </header>

      <!-- Main Storefront Body -->
      <main class="mx-auto max-w-6xl px-4 py-6 sm:px-6 space-y-6">
        <!-- Order Success Banner/Receipt -->
        <div v-if="completedOrder" class="rounded-3xl border border-emerald-200 bg-white p-6 shadow-sm space-y-4">
          <div class="flex items-start justify-between gap-4">
            <div class="flex items-center gap-3">
              <div class="flex h-12 w-12 items-center justify-center rounded-2xl bg-emerald-50 text-[#10B981]">
                <CheckCircle2 class="h-7 w-7" />
              </div>
              <div>
                <h2 class="text-lg font-black text-[#181A1F]">تم استلام طلبك بنجاح!</h2>
                <p class="text-xs font-bold text-slate-500">احتفظ برقم الطلب لمتابعة التجهيز والتوصيل</p>
              </div>
            </div>
            <button type="button" class="rounded-xl bg-slate-100 px-3 py-1.5 text-xs font-black text-slate-700" @click="completedOrder = null">
              طلب جديد
            </button>
          </div>

          <div class="grid grid-cols-1 gap-3 rounded-2xl bg-emerald-50/70 p-4 sm:grid-cols-3 text-xs">
            <div>
              <p class="font-bold text-slate-500">رقم الطلب</p>
              <p class="mt-0.5 font-mono text-base font-black text-emerald-800">{{ completedOrder.order_code }}</p>
            </div>
            <div>
              <p class="font-bold text-slate-500">الاستلام / العنوان</p>
              <p class="mt-0.5 font-bold text-[#181A1F]">{{ completedOrder.delivery_address }}</p>
            </div>
            <div>
              <p class="font-bold text-slate-500">الإجمالي</p>
              <p class="mt-0.5 text-base font-black text-[#10B981]">{{ completedOrder.estimated_total }} {{ completedOrder.currency }}</p>
            </div>
          </div>

          <div class="space-y-1.5 text-xs">
            <div v-for="(li, idx) in completedOrder.line_items" :key="idx" class="flex items-center justify-between rounded-xl border border-gray-100 px-3 py-2">
              <span class="font-bold text-[#181A1F]">
                {{ li.name }}<span v-if="li.variant_choice" class="text-slate-500"> ({{ li.variant_choice }})</span>
              </span>
              <span class="font-black text-emerald-700">{{ li.quantity }} × {{ li.unit_price }} = {{ li.subtotal }} {{ li.currency }}</span>
            </div>
          </div>
        </div>

        <!-- Search + Category Filters -->
        <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
          <div class="relative w-full sm:max-w-sm">
            <Search class="pointer-events-none absolute right-3.5 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" />
            <input
              v-model="search"
              type="text"
              placeholder="ابحث باسم المنتج أو الكود..."
              class="w-full rounded-2xl border border-gray-200 bg-white py-2.5 pr-10 pl-4 text-xs font-medium focus:border-[#10B981] focus:outline-none sm:text-sm"
            />
          </div>

          <div class="flex items-center gap-2 overflow-x-auto pb-1">
            <button
              type="button"
              class="shrink-0 rounded-full px-4 py-1.5 text-xs font-extrabold transition"
              :class="activeCategory === '' ? 'bg-[#10B981] text-white' : 'bg-white text-slate-600 border border-gray-200 hover:bg-slate-50'"
              @click="activeCategory = ''"
            >
              الكل ({{ store.items.length }})
            </button>
            <button
              v-for="cat in store.categories"
              :key="cat"
              type="button"
              class="shrink-0 rounded-full px-4 py-1.5 text-xs font-extrabold transition"
              :class="activeCategory === cat ? 'bg-[#10B981] text-white' : 'bg-white text-slate-600 border border-gray-200 hover:bg-slate-50'"
              @click="activeCategory = cat"
            >
              {{ cat }}
            </button>
          </div>
        </div>

        <!-- Product Grid -->
        <div v-if="!filteredItems.length" class="rounded-3xl border border-gray-100 bg-white p-12 text-center text-sm font-bold text-slate-400">
          لا توجد منتجات مطابقة لبحثك.
        </div>

        <div v-else class="grid grid-cols-1 gap-5 sm:grid-cols-2 lg:grid-cols-3">
          <div
            v-for="item in filteredItems"
            :key="item.id"
            class="flex flex-col overflow-hidden rounded-3xl border border-gray-100 bg-white shadow-2xs transition hover:shadow-md"
          >
            <div class="relative aspect-4/3 bg-slate-100 overflow-hidden">
              <img v-if="item.image_url" :src="item.image_url" :alt="item.name" class="h-full w-full object-cover" />
              <div v-else class="flex h-full w-full items-center justify-center text-slate-300">
                <Package class="h-14 w-14" />
              </div>
              <span v-if="item.category" class="absolute top-3 right-3 rounded-full bg-white/90 px-3 py-1 text-[11px] font-black text-[#181A1F] backdrop-blur">
                {{ item.category }}
              </span>
              <span
                v-if="item.stock_quantity !== null"
                class="absolute bottom-3 left-3 rounded-full px-2.5 py-0.5 text-[11px] font-black"
                :class="item.stock_quantity <= 3 ? 'bg-rose-600 text-white' : 'bg-[#181A1F]/80 text-white'"
              >
                {{ item.stock_quantity <= 3 ? `متبقي ${item.stock_quantity} فقط` : `متوفر (${item.stock_quantity})` }}
              </span>
            </div>

            <div class="flex flex-1 flex-col justify-between p-5 space-y-4">
              <div class="space-y-1.5">
                <div class="flex items-start justify-between gap-2">
                  <h3 class="text-base font-black text-[#181A1F]">{{ item.name }}</h3>
                  <span class="shrink-0 text-base font-black text-[#10B981]">{{ item.price }} {{ item.currency }}</span>
                </div>
                <p v-if="item.sku" class="font-mono text-[11px] font-bold text-slate-400">{{ item.sku }}</p>
                <p v-if="item.description" class="line-clamp-2 text-xs leading-relaxed text-slate-500">{{ item.description }}</p>

                <!-- Variant Chips -->
                <div v-if="itemVariants(item).length" class="pt-2">
                  <p class="mb-1.5 text-[11px] font-extrabold text-slate-600">اختر اللون / المقاس:</p>
                  <div class="flex flex-wrap gap-1.5">
                    <button
                      v-for="opt in itemVariants(item)"
                      :key="opt"
                      type="button"
                      class="rounded-lg border px-2.5 py-1 text-[11px] font-bold transition"
                      :class="selectedVariant[item.id] === opt
                        ? 'border-[#10B981] bg-emerald-50 text-emerald-800'
                        : 'border-gray-200 bg-slate-50 text-slate-600 hover:border-emerald-200'"
                      @click="selectedVariant[item.id] = opt"
                    >
                      {{ opt }}
                    </button>
                  </div>
                </div>
              </div>

              <!-- Qty + Add to Cart -->
              <div class="flex items-center gap-2 pt-2 border-t border-gray-100">
                <div class="flex items-center rounded-xl border border-gray-200 bg-slate-50">
                  <button
                    type="button"
                    class="px-2.5 py-2 text-xs font-black text-slate-700 hover:text-[#10B981]"
                    @click="stepCardQty(item.id, -1)"
                  >
                    -
                  </button>
                  <span class="w-7 text-center text-xs font-black">{{ cardQty[item.id] || 1 }}</span>
                  <button
                    type="button"
                    class="px-2.5 py-2 text-xs font-black text-slate-700 hover:text-[#10B981]"
                    @click="stepCardQty(item.id, 1, item.stock_quantity)"
                  >
                    +
                  </button>
                </div>

                <button
                  type="button"
                  class="flex-1 inline-flex items-center justify-center gap-1.5 rounded-xl bg-[#10B981] px-4 py-2.5 text-xs font-black text-white transition hover:bg-[#059669]"
                  @click="addToCart(item)"
                >
                  <ShoppingCart class="h-4 w-4" />
                  <span>أضف للسلة</span>
                </button>
              </div>
            </div>
          </div>
        </div>
      </main>

      <!-- Floating Bottom Cart Bar (Mobile & Quick Access) -->
      <div
        v-if="totalCartCount > 0 && !cartOpen"
        class="fixed bottom-4 inset-x-0 z-30 mx-auto max-w-md px-4"
      >
        <button
          type="button"
          class="flex w-full items-center justify-between rounded-2xl bg-[#181A1F] px-5 py-3.5 text-white shadow-xl transition hover:bg-slate-800"
          @click="cartOpen = true"
        >
          <div class="flex items-center gap-2.5">
            <span class="rounded-lg bg-[#10B981] px-2.5 py-1 text-xs font-black">{{ totalCartCount }}</span>
            <span class="text-xs font-extrabold">عرض السلة وإتمام الطلب</span>
          </div>
          <span class="text-sm font-black text-[#10B981]">{{ cartTotal }} {{ store.company.default_currency }}</span>
        </button>
      </div>

      <!-- Slide-Over Cart & Checkout Drawer -->
      <div v-if="cartOpen" class="fixed inset-0 z-50 flex justify-end bg-black/45 backdrop-blur-xs" @click.self="cartOpen = false">
        <div class="flex h-full w-full max-w-md flex-col bg-white shadow-2xl">
          <div class="flex items-center justify-between border-b border-gray-100 px-5 py-4">
            <h2 class="text-base font-black text-[#181A1F]">سلة المشتريات ({{ totalCartCount }})</h2>
            <button type="button" class="rounded-xl bg-slate-100 p-2 text-slate-600 hover:bg-slate-200" @click="cartOpen = false">
              <X class="h-4 w-4" />
            </button>
          </div>

          <div class="flex-1 overflow-y-auto p-5 space-y-5">
            <div v-if="!cart.length" class="py-12 text-center space-y-2">
              <ShoppingCart class="mx-auto h-10 w-10 text-slate-300" />
              <p class="text-sm font-bold text-slate-400">سلتك فارغة حالياً. أضف منتجاتك المفضلة!</p>
            </div>

            <template v-else>
              <!-- Cart Items -->
              <div class="space-y-3">
                <div
                  v-for="(ci, idx) in cart"
                  :key="ci.key"
                  class="flex items-center justify-between gap-3 rounded-2xl border border-gray-100 bg-slate-50/70 p-3"
                >
                  <div class="min-w-0 flex-1">
                    <p class="truncate text-xs font-black text-[#181A1F]">{{ ci.name }}</p>
                    <p v-if="ci.variant_choice" class="text-[11px] font-bold text-slate-500">الخيار: {{ ci.variant_choice }}</p>
                    <p class="mt-0.5 text-xs font-black text-[#10B981]">{{ ci.unit_price * ci.quantity }} {{ ci.currency }}</p>
                  </div>

                  <div class="flex items-center gap-1.5">
                    <button type="button" class="rounded-lg border border-gray-200 bg-white px-2 py-1 text-xs font-black" @click="updateCartQty(idx, -1)">-</button>
                    <span class="w-5 text-center text-xs font-black">{{ ci.quantity }}</span>
                    <button type="button" class="rounded-lg border border-gray-200 bg-white px-2 py-1 text-xs font-black" @click="updateCartQty(idx, 1)">+</button>
                    <button type="button" class="rounded-lg bg-rose-50 p-1.5 text-rose-600" @click="cart.splice(idx, 1)">
                      <Trash2 class="h-3.5 w-3.5" />
                    </button>
                  </div>
                </div>
              </div>

              <!-- Smart Cross-Sell inside Drawer -->
              <div v-if="crossSellItems.length" class="rounded-2xl border border-emerald-100 bg-emerald-50/60 p-3.5 space-y-2.5">
                <p class="text-xs font-black text-emerald-900">✨ أكمل طلبك مع:</p>
                <div class="space-y-2">
                  <div
                    v-for="rec in crossSellItems"
                    :key="rec.id"
                    class="flex items-center justify-between gap-2 rounded-xl bg-white p-2.5 text-xs"
                  >
                    <div class="min-w-0">
                      <p class="truncate font-bold text-[#181A1F]">{{ rec.name }}</p>
                      <p class="font-black text-[#10B981]">{{ rec.price }} {{ rec.currency }}</p>
                    </div>
                    <button
                      type="button"
                      class="shrink-0 rounded-lg bg-[#10B981] px-3 py-1.5 text-[11px] font-black text-white hover:bg-[#059669]"
                      @click="quickAddCrossSell(rec)"
                    >
                      + أضف
                    </button>
                  </div>
                </div>
              </div>

              <!-- Checkout Form -->
              <div class="space-y-3 border-t border-gray-100 pt-4">
                <h3 class="text-sm font-black text-[#181A1F]">بيانات إتمام الطلب</h3>

                <div>
                  <label class="mb-1 block text-xs font-extrabold text-slate-700">الاسم الكامل *</label>
                  <input v-model="checkoutForm.customer_name" type="text" class="w-full rounded-xl border border-gray-200 px-3 py-2 text-sm focus:border-[#10B981] focus:outline-none" />
                </div>

                <div>
                  <label class="mb-1 block text-xs font-extrabold text-slate-700">رقم الجوال *</label>
                  <input v-model="checkoutForm.customer_phone" type="text" dir="ltr" placeholder="9665xxxxxxxx" class="w-full rounded-xl border border-gray-200 px-3 py-2 text-sm focus:border-[#10B981] focus:outline-none" />
                </div>

                <div>
                  <label class="mb-1.5 block text-xs font-extrabold text-slate-700">طريقة الاستلام *</label>
                  <div class="grid grid-cols-2 gap-2">
                    <button
                      type="button"
                      class="rounded-xl border py-2 text-xs font-black transition"
                      :class="checkoutForm.delivery_type === 'delivery' ? 'border-[#10B981] bg-emerald-50 text-emerald-800' : 'border-gray-200 text-slate-600'"
                      @click="checkoutForm.delivery_type = 'delivery'"
                    >
                      توصيل للعنوان 🚚
                    </button>
                    <button
                      type="button"
                      class="rounded-xl border py-2 text-xs font-black transition"
                      :class="checkoutForm.delivery_type === 'pickup' ? 'border-[#10B981] bg-emerald-50 text-emerald-800' : 'border-gray-200 text-slate-600'"
                      @click="checkoutForm.delivery_type = 'pickup'"
                    >
                      استلام من المتجر 🏪
                    </button>
                  </div>
                </div>

                <div v-if="checkoutForm.delivery_type === 'delivery'">
                  <label class="mb-1 block text-xs font-extrabold text-slate-700">العنوان / الحي بالتفصيل *</label>
                  <input v-model="checkoutForm.delivery_address" type="text" placeholder="المدينة - الحي - الشارع" class="w-full rounded-xl border border-gray-200 px-3 py-2 text-sm focus:border-[#10B981] focus:outline-none" />
                </div>

                <div>
                  <label class="mb-1 block text-xs font-extrabold text-slate-700">طريقة الدفع</label>
                  <select v-model="checkoutForm.payment_method" class="w-full rounded-xl border border-gray-200 px-3 py-2 text-sm focus:border-[#10B981] focus:outline-none">
                    <option value="عند الاستلام">الدفع عند الاستلام</option>
                    <option value="تحويل بنكي">تحويل بنكي</option>
                    <option value="شبكة / مدى">شبكة / مدى</option>
                  </select>
                </div>

                <div>
                  <label class="mb-1 block text-xs font-extrabold text-slate-700">ملاحظات (تغليف هدية إلخ)</label>
                  <textarea v-model="checkoutForm.notes" rows="2" class="w-full rounded-xl border border-gray-200 p-2.5 text-sm focus:border-[#10B981] focus:outline-none"></textarea>
                </div>

                <p v-if="checkoutError" class="rounded-xl bg-rose-50 px-3 py-2 text-xs font-bold text-rose-600">{{ checkoutError }}</p>
              </div>
            </template>
          </div>

          <div v-if="cart.length" class="border-t border-gray-100 bg-slate-50 p-5 space-y-3">
            <div class="flex items-center justify-between text-sm font-black">
              <span>الإجمالي</span>
              <span class="text-lg text-[#10B981]">{{ cartTotal }} {{ store.company.default_currency }}</span>
            </div>
            <button
              type="button"
              :disabled="submitting"
              class="w-full rounded-2xl bg-[#10B981] py-3 text-sm font-black text-white shadow-sm transition hover:bg-[#059669] disabled:opacity-60"
              @click="submitCheckout"
            >
              {{ submitting ? 'جاري إرسال الطلب...' : 'تأكيد وإرسال الطلب الآن' }}
            </button>
          </div>
        </div>
      </div>
    </template>
  </div>
</template>

<script setup lang="ts">
import { CheckCircle2, MessageCircle, Package, Search, ShoppingBag, ShoppingCart, Trash2, X } from 'lucide-vue-next'

definePageMeta({
  layout: false,
})

const route = useRoute()
const { apiBase, extractErrorMessage } = useApi()
const toast = useToast()

const slug = computed(() => String(route.params.slug || ''))
const loading = ref(true)
const loadError = ref('')
const store = ref<any>(null)
const search = ref('')
const activeCategory = ref('')
const cardQty = reactive<Record<number, number>>({})
const selectedVariant = reactive<Record<number, string>>({})

const cart = ref<Array<{
  key: string
  catalog_item_id: number
  name: string
  category?: string
  unit_price: number
  quantity: number
  variant_choice: string | null
  currency: string
  stock_quantity: number | null
}>>([])

const cartOpen = ref(false)
const submitting = ref(false)
const checkoutError = ref('')
const completedOrder = ref<any>(null)
const checkoutForm = ref({
  customer_name: '',
  customer_phone: '',
  delivery_type: 'delivery' as 'delivery' | 'pickup',
  delivery_address: '',
  payment_method: 'عند الاستلام',
  notes: '',
})

const itemVariants = (item: any): string[] => {
  const colors = Array.isArray(item?.variants?.colors) ? item.variants.colors : []
  const sizes = Array.isArray(item?.variants?.sizes) ? item.variants.sizes : []
  return [...colors, ...sizes].filter((v: any) => String(v).trim() !== '')
}

const filteredItems = computed(() => {
  if (!store.value?.items) return []
  const q = search.value.trim().toLowerCase()
  return store.value.items.filter((it: any) => {
    if (activeCategory.value && it.category !== activeCategory.value) return false
    if (q) {
      const hay = `${it.name} ${it.sku || ''} ${it.category || ''} ${it.description || ''}`.toLowerCase()
      if (!hay.includes(q)) return false
    }
    return true
  })
})

const totalCartCount = computed(() => cart.value.reduce((acc, ci) => acc + ci.quantity, 0))
const cartTotal = computed(() => Number(cart.value.reduce((acc, ci) => acc + ci.unit_price * ci.quantity, 0).toFixed(2)))

const crossSellItems = computed(() => {
  if (!store.value?.items || !cart.value.length) return []
  const inIds = new Set(cart.value.map(c => c.catalog_item_id))
  const inCats = new Set(cart.value.map(c => c.category).filter(Boolean))
  const candidates = store.value.items.filter((it: any) => !inIds.has(it.id))
  const complementary = candidates.filter((it: any) => it.category && !inCats.has(it.category))
  const rest = candidates.filter((it: any) => !complementary.includes(it))
  return [...complementary, ...rest].slice(0, 2)
})

const stepCardQty = (id: number, delta: number, maxStock: number | null = null) => {
  const current = cardQty[id] || 1
  const next = Math.max(1, current + delta)
  cardQty[id] = maxStock !== null ? Math.min(maxStock, next) : next
}

const addToCart = (item: any) => {
  const variants = itemVariants(item)
  const chosenVariant = selectedVariant[item.id] || (variants.length === 1 ? variants[0] : null)
  if (variants.length > 1 && !chosenVariant) {
    toast.warning('اختر الخيار أولاً', `يرجى تحديد اللون أو المقاس لـ ${item.name}`)
    return
  }

  const qty = cardQty[item.id] || 1
  const key = `${item.id}::${chosenVariant || ''}`
  const existing = cart.value.find(c => c.key === key)
  if (existing) {
    const target = existing.quantity + qty
    if (item.stock_quantity !== null && target > item.stock_quantity) {
      toast.warning(`المتوفر بالمخزون ${item.stock_quantity} فقط`)
      return
    }
    existing.quantity = target
  } else {
    cart.value.push({
      key,
      catalog_item_id: item.id,
      name: item.name,
      category: item.category,
      unit_price: Number(item.price),
      quantity: qty,
      variant_choice: chosenVariant,
      currency: item.currency || store.value?.company?.default_currency || 'ر.س',
      stock_quantity: item.stock_quantity,
    })
  }
  toast.success(`تمت إضافة ${item.name} للسلة`)
}

const quickAddCrossSell = (item: any) => {
  const variants = itemVariants(item)
  const chosen = variants[0] || null
  cart.value.push({
    key: `${item.id}::${chosen || ''}`,
    catalog_item_id: item.id,
    name: item.name,
    category: item.category,
    unit_price: Number(item.price),
    quantity: 1,
    variant_choice: chosen,
    currency: item.currency || 'ر.س',
    stock_quantity: item.stock_quantity,
  })
}

const updateCartQty = (idx: number, delta: number) => {
  const ci = cart.value[idx]
  if (!ci) return
  const next = ci.quantity + delta
  if (next <= 0) {
    cart.value.splice(idx, 1)
    return
  }
  if (ci.stock_quantity !== null && next > ci.stock_quantity) {
    toast.warning(`المتوفر بالمخزون ${ci.stock_quantity} فقط`)
    return
  }
  ci.quantity = next
}

const loadStore = async () => {
  loading.value = true
  loadError.value = ''
  try {
    const res = await $fetch<any>(`${apiBase}/store/${encodeURIComponent(slug.value)}`, {
      headers: { Accept: 'application/json' },
    })
    store.value = res
    useHead({ title: `${res.company?.name || 'المتجر'} — التسوق السريع` })
  } catch (err: any) {
    loadError.value = extractErrorMessage(err, 'تعذر تحميل بيانات المتجر.')
  } finally {
    loading.value = false
  }
}

const submitCheckout = async () => {
  checkoutError.value = ''
  if (!checkoutForm.value.customer_name.trim() || !checkoutForm.value.customer_phone.trim()) {
    checkoutError.value = 'يرجى إدخال الاسم الكامل ورقم الجوال.'
    return
  }
  if (checkoutForm.value.delivery_type === 'delivery' && !checkoutForm.value.delivery_address.trim()) {
    checkoutError.value = 'يرجى إدخال عنوان التوصيل أو اختيار الاستلام من المتجر.'
    return
  }

  submitting.value = true
  try {
    const endpoint = typeof window !== 'undefined'
      ? `/api/store/${encodeURIComponent(slug.value)}/checkout`
      : `${apiBase}/store/${encodeURIComponent(slug.value)}/checkout`

    const res = await $fetch<any>(endpoint, {
      method: 'POST',
      headers: { Accept: 'application/json' },
      retry: 1,
      timeout: 20000,
      body: {
        ...checkoutForm.value,
        items: cart.value.map(c => ({
          catalog_item_id: c.catalog_item_id,
          quantity: c.quantity,
          variant_choice: c.variant_choice,
        })),
      },
    })
    completedOrder.value = res.order
    cart.value = []
    cartOpen.value = false
    await loadStore()
  } catch (err: any) {
    const raw = String(err?.message || '')
    if (raw.includes('Failed to fetch') || raw.includes('NetworkError') || raw.includes('no response')) {
      checkoutError.value = 'تعذر الاتصال بالخادم حالياً، يرجى التأكد من اتصال الإنترنت والمحاولة مرة أخرى.'
    } else {
      checkoutError.value = extractErrorMessage(err, 'تعذر إتمام الطلب، يرجى المحاولة مجدداً.')
    }
  } finally {
    submitting.value = false
  }
}

onMounted(loadStore)
</script>
