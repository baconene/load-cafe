<script setup lang="ts">
import { Head, router, usePage } from '@inertiajs/vue3'
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { Check, ChefHat, Clock, Coffee, PackageCheck, XCircle } from 'lucide-vue-next'
import CustomerShell from '@/components/promo/CustomerShell.vue'
import ReceiptPromoClaim, { type ReceiptPromo } from '@/components/promo/ReceiptPromoClaim.vue'


const page = usePage()
const brandName = computed(() => (page.props as any).brandName || (page.props as any).name || 'Load Cafe')
const logoUrl = computed(() => (page.props as any).logoUrl as string | null)

interface OrderItem { name: string; quantity: number; unit_price: number; subtotal: number }
interface OrderPayment { method: string; amount: number; change: number; status: string }
interface Order {
    id: number; queue_number: number | null; order_type: string; status: string
    payment_status: string; table_number: string | null
    customer_name: string | null; customer_contact: string | null; customer_address: string | null
    notes: string | null; cashier: string | null; created_at: string
    subtotal: number; discount_amount: number; tax_amount: number; total_amount: number
    items: OrderItem[]; payment: OrderPayment | null
}

const props = defineProps<{ order: Order; promo?: ReceiptPromo }>()

const fmt = (v: number) => '₱' + v.toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 })
const orderTypeLabel = (t: string) => ({ dine_in: 'Dine in', takeout: 'Takeout', delivery: 'Delivery' }[t] ?? t)
const itemCount = computed(() => props.order.items.reduce((n, i) => n + i.quantity, 0))

// ── Live order status ─────────────────────────────────────────────────────────
const steps = [
    { key: 'pending', label: 'Received', icon: Clock },
    { key: 'preparing', label: 'Preparing', icon: ChefHat },
    { key: 'ready', label: 'Ready', icon: Coffee },
    { key: 'completed', label: 'Done', icon: PackageCheck },
]
const stepIndex = computed(() => steps.findIndex((s) => s.key === props.order.status))
const cancelled = computed(() => props.order.status === 'cancelled')
const statusMessage = computed(() => ({
    pending: 'We got your order.',
    preparing: 'Your order is being made.',
    ready: 'Your order is ready — come grab it!',
    completed: 'Enjoy! Thanks for stopping by.',
    cancelled: 'This order was cancelled.',
}[props.order.status] ?? props.order.status))

const isPaid = computed(() => props.order.payment_status === 'paid')
const stampLabel = computed(() => ({ paid: 'Paid', refunded: 'Refunded', voided: 'Void' }[props.order.payment_status] ?? 'Unpaid'))

// Refresh quietly while the order is still being worked on.
let timer: ReturnType<typeof setInterval> | undefined
const live = () => ['pending', 'preparing', 'ready'].includes(props.order.status)
function startPolling() {
    if (timer) clearInterval(timer)
    timer = undefined
    if (!live()) return
    timer = setInterval(() => {
        if (document.visibilityState === 'visible') router.reload({ only: ['order'], showProgress: false })
    }, 8000)
}
const statusBump = ref(false)
watch(() => props.order.status, (now, before) => {
    if (before && now !== before) {
        statusBump.value = true
        setTimeout(() => (statusBump.value = false), 900)
    }
    startPolling()
})
onMounted(startPolling)
onBeforeUnmount(() => timer && clearInterval(timer))

// Decorative barcode from the order number (stable per order)
const bars = computed(() => {
    const seed = String(props.order.id).padStart(6, '0') + '7319'
    return Array.from({ length: 46 }, (_, i) => 1 + ((seed.charCodeAt(i % seed.length) * (i + 3)) % 3))
})
</script>

<template>
    <Head :title="`Order #${order.id} — ${brandName}`" />

    <CustomerShell>
        <!-- Printer slot -->
        <div class="rc-slot" aria-hidden="true" />

        <div class="rc-wrap">
            <article class="rc-paper rc-print" aria-label="Order receipt">
                <!-- Brand -->
                <header class="text-center">
                    <span class="rc-logo">
                        <img v-if="logoUrl" :src="logoUrl" alt="" class="h-full w-full rounded-full object-cover" />
                        <span v-else class="text-[11px] font-black">LOAD</span>
                    </span>
                    <p class="mt-2 text-lg font-black tracking-[0.18em]">{{ brandName.toUpperCase() }}</p>
                    <p class="text-[10px] font-semibold uppercase tracking-[0.25em] text-[#8b725e]">Coffee cart · Luisiana</p>
                    <p class="mt-1 text-[10px] uppercase tracking-[0.2em] text-[#a8917c]">Official e-receipt</p>
                </header>

                <div class="rc-rule" />

                <!-- Order no. + queue stamp -->
                <div class="flex items-center justify-between gap-3">
                    <div>
                        <p class="rc-k">Order</p>
                        <p class="rc-mono text-3xl font-black leading-none">#{{ order.id }}</p>
                    </div>
                    <div v-if="order.queue_number" class="rc-queue" :aria-label="`Queue number ${order.queue_number}`">
                        <span class="text-[9px] font-black tracking-[0.2em]">QUEUE</span>
                        <span class="rc-mono text-2xl font-black leading-none">{{ order.queue_number }}</span>
                    </div>
                </div>

                <!-- Status tracker -->
                <div class="mt-4 rounded-2xl p-3" :class="cancelled ? 'bg-[#fbe9e5]' : 'bg-[#f6ecdf]'">
                    <div v-if="cancelled" class="flex items-center gap-2 text-sm font-bold text-[#9b3a28]">
                        <XCircle class="h-5 w-5" /> {{ statusMessage }}
                    </div>
                    <template v-else>
                        <ol class="rc-steps" role="list" :aria-label="`Order status: ${order.status}`">
                            <li
                                v-for="(s, i) in steps" :key="s.key"
                                class="rc-step"
                                :class="{ 'is-done': i < stepIndex, 'is-now': i === stepIndex, 'is-bump': statusBump && i === stepIndex }"
                                :aria-current="i === stepIndex ? 'step' : undefined"
                            >
                                <span class="rc-dot">
                                    <Check v-if="i < stepIndex" class="h-3.5 w-3.5" />
                                    <component :is="s.icon" v-else class="h-3.5 w-3.5" />
                                </span>
                                <span class="rc-step-label">{{ s.label }}</span>
                            </li>
                        </ol>
                        <p class="mt-2.5 text-center text-xs font-semibold text-[#5c4535]">
                            {{ statusMessage }}
                            <span v-if="['pending', 'preparing', 'ready'].includes(order.status)" class="rc-live">live</span>
                        </p>
                    </template>
                </div>

                <!-- Details -->
                <dl class="mt-4 space-y-1.5 text-[13px]">
                    <div class="rc-line"><dt>Date</dt><dd>{{ order.created_at }}</dd></div>
                    <div class="rc-line"><dt>Type</dt><dd>{{ orderTypeLabel(order.order_type) }}<template v-if="order.table_number"> · Table {{ order.table_number }}</template></dd></div>
                    <div class="rc-line"><dt>Cashier</dt><dd>{{ order.cashier ?? '—' }}</dd></div>
                    <template v-if="order.customer_name || order.customer_contact">
                        <div v-if="order.customer_name" class="rc-line"><dt>Customer</dt><dd>{{ order.customer_name }}</dd></div>
                        <div v-if="order.customer_contact" class="rc-line"><dt>Contact</dt><dd>{{ order.customer_contact }}</dd></div>
                    </template>
                    <div v-if="order.customer_address" class="pt-1 text-[12px] text-[#6b5242]">
                        <span class="rc-k">Deliver to</span>
                        <p class="mt-0.5">{{ order.customer_address }}</p>
                    </div>
                </dl>

                <div class="rc-rule" />

                <!-- Items -->
                <div class="flex items-center justify-between">
                    <p class="rc-k">Items</p>
                    <p class="rc-k">{{ itemCount }} pc{{ itemCount === 1 ? '' : 's' }}</p>
                </div>
                <ul class="mt-2 space-y-2.5" role="list">
                    <li v-for="(item, idx) in order.items" :key="idx" class="rc-item" :style="{ animationDelay: `${450 + idx * 80}ms` }">
                        <div class="rc-line text-[14px]">
                            <dt class="font-semibold text-[#2a1f18]"><span class="rc-mono mr-1.5 text-[#a26e47]">{{ item.quantity }}×</span><span>{{ item.name }}</span></dt>
                            <dd class="rc-mono font-bold">{{ fmt(item.subtotal) }}</dd>
                        </div>
                        <p v-if="item.quantity > 1" class="rc-mono pl-6 text-[11px] text-[#9b8574]">@ {{ fmt(item.unit_price) }}</p>
                    </li>
                </ul>

                <div class="rc-rule" />

                <!-- Totals -->
                <dl class="space-y-1.5 text-[13px]">
                    <div class="rc-line"><dt>Subtotal</dt><dd class="rc-mono">{{ fmt(order.subtotal) }}</dd></div>
                    <div v-if="order.discount_amount > 0" class="rc-line text-[#b04a35]"><dt>Discount</dt><dd class="rc-mono">−{{ fmt(order.discount_amount) }}</dd></div>
                    <div v-if="order.tax_amount > 0" class="rc-line"><dt>Tax</dt><dd class="rc-mono">{{ fmt(order.tax_amount) }}</dd></div>
                </dl>
                <div class="rc-total">
                    <span>TOTAL</span>
                    <span class="rc-mono">{{ fmt(order.total_amount) }}</span>
                </div>

                <!-- Payment -->
                <div class="relative mt-3">
                    <dl v-if="order.payment" class="space-y-1.5 text-[13px]">
                        <div class="rc-line"><dt>Paid via</dt><dd class="capitalize">{{ order.payment.method.replace('_', ' ') }}</dd></div>
                        <div class="rc-line"><dt>Amount paid</dt><dd class="rc-mono">{{ fmt(order.payment.amount) }}</dd></div>
                        <div v-if="order.payment.change > 0" class="rc-line font-bold text-[#2f7a4a]"><dt>Change</dt><dd class="rc-mono">{{ fmt(order.payment.change) }}</dd></div>
                    </dl>
                    <p v-else class="text-[13px] text-[#8b725e]">Payment pending</p>
                    <span class="rc-stamp" :class="isPaid ? 'is-paid' : 'is-unpaid'">{{ stampLabel }}</span>
                </div>

                <div v-if="order.notes" class="mt-4 rounded-xl border border-dashed border-[#dcc8b2] bg-[#fbf4ea] p-3 text-[13px]">
                    <p class="rc-k mb-1">Notes</p>
                    <p class="text-[#4a3527]">{{ order.notes }}</p>
                </div>

                <div class="rc-rule" />

                <!-- Footer -->
                <div class="text-center">
                    <div class="rc-barcode" aria-hidden="true">
                        <span v-for="(w, i) in bars" :key="i" :style="{ width: `${w}px` }" :class="i % 2 ? 'opacity-0' : ''" />
                    </div>
                    <p class="rc-mono mt-1 text-[11px] tracking-[0.35em] text-[#6b5242]">{{ String(order.id).padStart(8, '0') }}</p>
                    <p class="mt-3 font-serif text-xl italic text-[#a26e47]">Thank you ♥</p>
                    <p class="text-[11px] text-[#8b725e]">Any mood. There's coffee.</p>
                </div>
            </article>
        </div>

        <!-- Promo & Events: tear-off stamp coupon (only while this receipt can still earn stamps) -->
        <ReceiptPromoClaim v-if="promo" :promo="promo" />
    </CustomerShell>
</template>

<style scoped>
/* Printer slot the receipt "comes out" of */
.rc-slot {
    height: 14px; margin: 4px 6px -10px; border-radius: 9999px; position: relative; z-index: 2;
    background: linear-gradient(180deg, #0b0806, #2a1e16);
    box-shadow: inset 0 2px 4px rgba(0, 0, 0, 0.9), 0 1px 0 rgba(255, 236, 214, 0.08);
}
.rc-wrap {
    /* drop-shadow follows the zigzag edges (box-shadow would be clipped by the mask) */
    filter: drop-shadow(0 2px 2px rgba(0, 0, 0, 0.35)) drop-shadow(0 22px 28px rgba(0, 0, 0, 0.55));
    overflow: hidden; padding: 0 0 30px; margin-bottom: -18px;
}
.rc-paper {
    --zz: 12px;
    position: relative; color: #2a1f18; padding: 30px 22px 34px;
    background:
        repeating-linear-gradient(180deg, transparent 0 27px, rgba(160, 120, 80, 0.035) 27px 28px),
        radial-gradient(120% 60% at 50% 0%, #fffefb, #fff9f0 60%, #fbf1e3);
    -webkit-mask:
        conic-gradient(from 135deg at top, #0000, #000 1deg 89deg, #0000 90deg) top / var(--zz) 51% repeat-x,
        conic-gradient(from -45deg at bottom, #0000, #000 1deg 89deg, #0000 90deg) bottom / var(--zz) 51% repeat-x;
    mask:
        conic-gradient(from 135deg at top, #0000, #000 1deg 89deg, #0000 90deg) top / var(--zz) 51% repeat-x,
        conic-gradient(from -45deg at bottom, #0000, #000 1deg 89deg, #0000 90deg) bottom / var(--zz) 51% repeat-x;
}
.rc-print { animation: rc-print 0.9s cubic-bezier(0.2, 0.8, 0.2, 1) both; transform-origin: top; }
@keyframes rc-print {
    from { transform: translateY(-60%); clip-path: inset(60% 0 0 0); }
    to { transform: none; clip-path: inset(0 0 0 0); }
}
.rc-logo {
    display: inline-grid; place-items: center; width: 52px; height: 52px; border-radius: 9999px; overflow: hidden;
    background: #19120f; color: #fff9ed; box-shadow: 0 0 0 3px #f1e3cf, 0 6px 14px -6px rgba(0, 0, 0, 0.5);
}
.rc-mono { font-family: ui-monospace, 'SF Mono', 'Roboto Mono', Menlo, monospace; font-variant-numeric: tabular-nums; }
.rc-k { font-size: 10px; font-weight: 800; letter-spacing: 0.2em; text-transform: uppercase; color: #9b8574; }
.rc-rule { margin: 18px -6px; border-top: 2px dashed #e2d2bf; }

/* Label ........ value */
.rc-line { display: flex; align-items: baseline; }
.rc-line > dt { display: flex; align-items: baseline; flex: 1; min-width: 0; color: #7a5f4a; }
.rc-line > dt::after {
    content: ''; flex: 1; min-width: 14px; margin: 0 8px; border-bottom: 2px dotted #dfcdb8; transform: translateY(-4px);
}
.rc-line > dd { flex-shrink: 0; max-width: 62%; text-align: right; color: #2a1f18; font-weight: 600; }
.rc-item { animation: rc-in 0.4s ease both; }
@keyframes rc-in { from { opacity: 0; transform: translateX(-6px); } to { opacity: 1; transform: none; } }

.rc-total {
    margin-top: 12px; display: flex; justify-content: space-between; align-items: baseline;
    padding: 12px 14px; border-radius: 14px; font-weight: 900; font-size: 22px; letter-spacing: 0.02em;
    color: #fff9ed; background: linear-gradient(135deg, #2a1e16, #19120f);
    box-shadow: 0 10px 20px -10px rgba(25, 18, 15, 0.7), inset 0 1px 0 rgba(255, 255, 255, 0.06);
}
.rc-total span:first-child { font-size: 12px; letter-spacing: 0.3em; color: #cf9a65; }

/* Rubber stamps */
.rc-queue {
    display: grid; place-items: center; width: 74px; height: 74px; border-radius: 9999px; color: #a26e47;
    border: 3px double #cf9a65; transform: rotate(-8deg);
    background: radial-gradient(circle, rgba(207, 154, 101, 0.1), transparent 70%);
    animation: rc-thump 0.5s 0.7s cubic-bezier(0.3, 1.6, 0.5, 1) both;
}
.rc-stamp {
    position: absolute; left: 50%; top: 50%; padding: 4px 12px; border-radius: 8px; pointer-events: none;
    font-weight: 900; font-size: 18px; letter-spacing: 0.18em; text-transform: uppercase;
    border: 3px solid currentColor; transform: translate(-50%, -50%) rotate(-12deg); opacity: 0.8;
    mix-blend-mode: multiply; animation: rc-thump 0.5s 1s cubic-bezier(0.3, 1.6, 0.5, 1) both;
}
.rc-stamp.is-paid { color: #2f8a52; }
.rc-stamp.is-unpaid { color: #c27a2c; }
@keyframes rc-thump {
    0% { opacity: 0; scale: 1.8; }
    70% { opacity: 0.9; scale: 0.95; }
    100% { opacity: 0.85; scale: 1; }
}

/* Status steps */
.rc-steps { display: grid; grid-template-columns: repeat(4, 1fr); position: relative; }
.rc-steps::before {
    content: ''; position: absolute; left: 12.5%; right: 12.5%; top: 13px; height: 3px; border-radius: 3px; background: #e2d2bf;
}
.rc-step { position: relative; display: grid; justify-items: center; gap: 4px; }
.rc-step::before {
    content: ''; position: absolute; top: 13px; right: 50%; width: 100%; height: 3px; border-radius: 3px; background: transparent;
}
.rc-step.is-done::before, .rc-step.is-now::before { background: linear-gradient(90deg, #cf9a65, #a26e47); }
.rc-step:first-child::before { display: none; }
.rc-dot {
    position: relative; z-index: 1; display: grid; place-items: center; width: 28px; height: 28px; border-radius: 9999px;
    color: #b39b84; background: #fffaf2; border: 2px solid #e2d2bf; transition: all 0.3s;
}
.rc-step.is-done .rc-dot { color: #fff; background: #a26e47; border-color: #a26e47; }
.rc-step.is-now .rc-dot {
    color: #1d140f; background: #cf9a65; border-color: #cf9a65;
    box-shadow: 0 0 0 5px rgba(207, 154, 101, 0.25); animation: rc-pulse 1.8s ease-in-out infinite;
}
.rc-step.is-bump .rc-dot { animation: rc-thump 0.6s cubic-bezier(0.3, 1.6, 0.5, 1); }
.rc-step-label { font-size: 10px; font-weight: 800; letter-spacing: 0.06em; color: #9b8574; }
.rc-step.is-now .rc-step-label, .rc-step.is-done .rc-step-label { color: #4a3527; }
@keyframes rc-pulse { 0%, 100% { box-shadow: 0 0 0 4px rgba(207, 154, 101, 0.3); } 50% { box-shadow: 0 0 0 8px rgba(207, 154, 101, 0.05); } }
.rc-live {
    margin-left: 6px; display: inline-flex; align-items: center; gap: 4px; padding: 1px 7px; border-radius: 9999px;
    font-size: 9px; font-weight: 900; letter-spacing: 0.15em; text-transform: uppercase; color: #2f7a4a; background: #e3f2e7;
}
.rc-live::before { content: ''; width: 6px; height: 6px; border-radius: 9999px; background: #2f8a52; animation: rc-blink 1.4s infinite; }
@keyframes rc-blink { 50% { opacity: 0.25; } }

.rc-barcode { display: flex; justify-content: center; align-items: stretch; height: 46px; gap: 0; }
.rc-barcode span { background: #2a1f18; display: block; }
</style>
