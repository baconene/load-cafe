<script setup lang="ts">
import { computed } from 'vue'
import { Link, router, useForm } from '@inertiajs/vue3'
import { promoAccent } from '@/lib/promoColor'
import { Gift, CheckCircle2, AlertCircle, LogIn, UserPlus, Scissors, Coffee, ArrowRight, Sparkles } from 'lucide-vue-next'

export interface ReceiptPromoEvent {
    id: number
    slug: string
    name: string
    reward_description: string | null
    stamps_required: number | null
    ends_at: string
    accent_color: string | null
    stamps: number
}

export interface ReceiptPromo {
    token: string
    customer: { name: string } | null
    block_reason: string | null
    /** Outcome of a claim just made here (stamps added, or a problem). Never "already claimed". */
    result: {
        claimed: { event: string; stamps: number }[]
        error: string | null
    } | null
    /** Only promos this receipt can still earn — claimed ones are not sent. */
    events: ReceiptPromoEvent[]
}

const props = defineProps<{ promo: ReceiptPromo }>()

const totalStamps = computed(() => props.promo.events.reduce((n, e) => n + e.stamps, 0))
const canClaim = computed(() => !props.promo.block_reason && props.promo.events.length > 0)
const justClaimed = computed(() => props.promo.result?.claimed ?? [])
const claimedTotal = computed(() => justClaimed.value.reduce((n, c) => n + c.stamps, 0))
const visible = computed(() => props.promo.events.length > 0 || justClaimed.value.length > 0 || !!props.promo.result?.error)

const loginForm = useForm({
    email: '',
    password: '',
    remember: true,
    claim_token: props.promo.token,
})
const claiming = useForm({})

function submitLogin() {
    loginForm.post('/customer/login', { preserveScroll: true, onFinish: () => loginForm.reset('password') })
}
function claim() {
    claiming.post(`/public/orders/${props.promo.token}/claim`, { preserveScroll: true })
}
function logout() {
    router.post('/customer/logout', { redirect: `/public/orders/${props.promo.token}` }, { preserveScroll: true })
}

const accent = (e: ReceiptPromoEvent) => promoAccent(e.accent_color)
const plural = (n: number, w: string) => `${n} ${w}${n === 1 ? '' : 's'}`

const confetti = Array.from({ length: 22 }, (_, i) => ({
    x: Math.round(Math.cos((i / 22) * Math.PI * 2) * (80 + (i % 4) * 22)),
    y: Math.round(Math.sin((i / 22) * Math.PI * 2) * (60 + (i % 3) * 20)) - 30,
    r: (i * 53) % 360,
    c: ['#cf9a65', '#edc6a0', '#fff9ed', '#7fc89a', '#e8836b'][i % 5],
    d: (i % 5) * 35,
}))
</script>

<template>
    <section v-if="visible" class="cp-wrap" aria-labelledby="cp-heading">
        <!-- Tear-off line -->
        <div class="cp-tear" aria-hidden="true">
            <Scissors class="h-3.5 w-3.5" />
            <span>stamp coupon</span>
        </div>

        <div class="cp">
            <!-- Just claimed on this device -->
            <div v-if="justClaimed.length" class="relative text-center py-2" role="status">
                <span v-for="(p, i) in confetti" :key="i" class="cp-confetti"
                    :style="{ '--x': `${p.x}px`, '--y': `${p.y}px`, '--r': `${p.r}deg`, background: p.c, animationDelay: `${p.d}ms` }" />
                <div class="cp-check"><CheckCircle2 class="h-8 w-8" /></div>
                <p id="cp-heading" class="lc-serif mt-3 text-3xl text-[#fff9ed]">+{{ claimedTotal }} stamp{{ claimedTotal === 1 ? '' : 's' }}!</p>
                <p class="mt-1 text-sm text-[#b4a392]">
                    Added to <b class="text-[#fff9ed]">{{ justClaimed.map((c) => c.event).join(', ') }}</b>.
                </p>
                <Link href="/customer" class="lc-btn mt-4">
                    View my stamp cards <ArrowRight class="h-4 w-4" />
                </Link>
            </div>

            <template v-else-if="promo.events.length">
                <p class="flex items-center gap-1.5 text-[10px] font-extrabold uppercase tracking-[0.22em] text-[var(--lc-amber)]">
                    <Sparkles class="h-3.5 w-3.5" /> Promos &amp; events
                </p>
                <h2 id="cp-heading" class="lc-serif mt-1.5 text-3xl text-[#fff9ed]">
                    This receipt earns <span class="text-[var(--lc-amber)]">{{ totalStamps }}</span> stamp{{ totalStamps === 1 ? '' : 's' }}
                </h2>

                <!-- Events -->
                <div class="mt-4 space-y-2.5">
                    <div v-for="e in promo.events" :key="e.id" class="cp-event" :style="{ '--acc': accent(e) }">
                        <div class="min-w-0 flex-1">
                            <p class="font-bold text-[#fff9ed] truncate">{{ e.name }}</p>
                            <p v-if="e.reward_description" class="mt-0.5 flex items-center gap-1 text-xs text-[#b4a392]">
                                <Gift class="h-3 w-3 shrink-0" /> {{ e.stamps_required }} stamps = {{ e.reward_description }}
                            </p>
                            <div class="mt-2 flex flex-wrap gap-1" aria-hidden="true">
                                <span v-for="n in Math.min(e.stamps, 10)" :key="n" class="cp-mini" :style="{ animationDelay: `${1000 + n * 60}ms` }">
                                    <Coffee class="h-2.5 w-2.5" />
                                </span>
                                <span v-if="e.stamps > 10" class="text-[11px] font-bold text-[#b4a392]">+{{ e.stamps - 10 }}</span>
                            </div>
                        </div>
                        <div class="cp-plus">+{{ e.stamps }}</div>
                    </div>
                </div>

                <p v-if="promo.result?.error" class="cp-note is-error mt-3"><AlertCircle class="h-4 w-4 shrink-0" /> {{ promo.result.error }}</p>
                <p v-if="promo.block_reason" class="cp-note mt-3"><AlertCircle class="h-4 w-4 shrink-0" /> {{ promo.block_reason }}</p>

                <!-- Signed in: one tap -->
                <div v-if="canClaim && promo.customer" class="mt-4 space-y-2.5">
                    <button type="button" class="lc-btn" :disabled="claiming.processing" @click="claim">
                        <Gift class="h-4 w-4" />
                        {{ claiming.processing ? 'Claiming…' : `Claim ${plural(totalStamps, 'stamp')}` }}
                    </button>
                    <p class="flex items-center justify-between gap-2 text-xs text-[#b4a392]">
                        <span class="truncate">Signed in as <b class="text-[#fff9ed]">{{ promo.customer.name }}</b></span>
                        <button type="button" class="shrink-0 hover:text-[#fff9ed] hover:underline" @click="logout">Not you?</button>
                    </p>
                </div>

                <!-- Guest: log in below to claim -->
                <form v-else-if="canClaim" class="mt-4 space-y-3" @submit.prevent="submitLogin">
                    <p class="text-sm text-[#b4a392]">Log in to save them to your stamp card.</p>
                    <div class="space-y-1">
                        <label for="promo-email" class="lc-label">Email</label>
                        <input id="promo-email" v-model="loginForm.email" type="email" required autocomplete="email" class="lc-input" />
                    </div>
                    <div class="space-y-1">
                        <label for="promo-password" class="lc-label">Password</label>
                        <input id="promo-password" v-model="loginForm.password" type="password" required autocomplete="current-password" class="lc-input" />
                    </div>
                    <p v-if="loginForm.errors.email || loginForm.errors.password" class="text-xs text-red-300">
                        {{ loginForm.errors.email || loginForm.errors.password }}
                    </p>
                    <button type="submit" class="lc-btn" :disabled="loginForm.processing">
                        <LogIn class="h-4 w-4" />
                        {{ loginForm.processing ? 'Logging in…' : 'Log in & claim stamps' }}
                    </button>
                    <Link :href="`/customer/register?claim=${promo.token}`" class="lc-btn-ghost text-[#fff9ed]">
                        <UserPlus class="h-4 w-4" /> New here? Create an account
                    </Link>
                </form>

                <p class="mt-4 text-center text-[11px] text-[#8b7766]">
                    One claim per receipt · promo ends {{ promo.events[0].ends_at }} ·
                    <a :href="`/promo/${promo.events[0].slug}`" class="font-bold text-[var(--lc-amber)] hover:underline">How it works</a>
                </p>
            </template>

            <!-- Only a problem to report (e.g. unpaid when trying) -->
            <p v-else-if="promo.result?.error" class="cp-note is-error"><AlertCircle class="h-4 w-4 shrink-0" /> {{ promo.result.error }}</p>
        </div>
    </section>
</template>

<style scoped>
.cp-wrap { margin-top: 4px; animation: cp-rise 0.6s 0.9s cubic-bezier(0.2, 0.8, 0.2, 1) both; }
@keyframes cp-rise { from { opacity: 0; transform: translateY(14px); } to { opacity: 1; transform: none; } }
.cp-tear {
    display: flex; align-items: center; justify-content: center; gap: 6px; margin-bottom: 10px;
    font-size: 10px; font-weight: 800; letter-spacing: 0.25em; text-transform: uppercase; color: #8b7766;
}
.cp-tear::before, .cp-tear::after { content: ''; flex: 1; border-top: 2px dashed rgba(255, 236, 214, 0.18); }
.cp {
    position: relative; border-radius: 22px; padding: 20px 18px;
    background:
        radial-gradient(90% 60% at 100% 0%, rgba(207, 154, 101, 0.22), transparent 60%),
        linear-gradient(180deg, #2c2018, #1d1510);
    border: 1px solid rgba(207, 154, 101, 0.25);
    box-shadow: 0 1px 1px rgba(0,0,0,.3), 0 18px 34px -10px rgba(0, 0, 0, 0.7), 0 0 50px -20px rgba(207, 154, 101, 0.35);
}
/* Ticket notches */
.cp::before, .cp::after {
    content: ''; position: absolute; top: 38px; width: 22px; height: 22px; border-radius: 9999px;
    background: var(--lc-ink, #19120f); border: 1px solid rgba(207, 154, 101, 0.25);
}
.cp::before { left: -12px; clip-path: inset(0 0 0 50%); }
.cp::after { right: -12px; clip-path: inset(0 50% 0 0); }

.cp-event {
    display: flex; align-items: center; gap: 12px; border-radius: 16px; padding: 12px 14px;
    background: rgba(255, 236, 214, 0.04); border: 1px solid rgba(255, 236, 214, 0.08);
    box-shadow: inset 3px 0 0 var(--acc);
    transition: transform 0.2s, background 0.2s;
}
.cp-event:hover { transform: translateX(2px); background: rgba(255, 236, 214, 0.07); }
.cp-plus {
    display: grid; place-items: center; min-width: 58px; height: 58px; border-radius: 9999px; padding: 0 6px;
    font-family: Georgia, serif; font-size: 24px; color: #1d140f;
    background: radial-gradient(circle at 35% 30%, color-mix(in srgb, var(--acc) 70%, #fff), var(--acc) 60%, color-mix(in srgb, var(--acc) 75%, #19120f));
    box-shadow: inset 0 0 0 3px rgba(255, 255, 255, 0.25), 0 8px 18px -6px color-mix(in srgb, var(--acc) 60%, transparent);
    transform: rotate(-8deg);
    animation: cp-thump 0.5s 1.2s cubic-bezier(0.3, 1.6, 0.5, 1) both;
}
.cp-mini {
    display: grid; place-items: center; width: 18px; height: 18px; border-radius: 9999px; color: #1d140f;
    background: var(--acc); animation: cp-pop 0.35s cubic-bezier(0.3, 1.6, 0.5, 1) both;
}
@keyframes cp-pop { from { opacity: 0; transform: scale(0.2); } to { opacity: 1; transform: none; } }
@keyframes cp-thump { 0% { opacity: 0; transform: scale(1.8) rotate(-20deg); } 70% { opacity: 1; transform: scale(0.94) rotate(-8deg); } 100% { transform: rotate(-8deg); } }

.cp-note {
    display: flex; align-items: flex-start; gap: 8px; border-radius: 12px; padding: 10px 12px; font-size: 13px;
    color: #f0d9bd; background: rgba(207, 154, 101, 0.1); border: 1px solid rgba(207, 154, 101, 0.25);
}
.cp-note.is-error { color: #fecaca; background: rgba(220, 80, 60, 0.12); border-color: rgba(220, 80, 60, 0.3); }

.cp-check {
    margin: 0 auto; display: grid; place-items: center; width: 64px; height: 64px; border-radius: 9999px; color: #1f5a35;
    background: linear-gradient(145deg, #d8f2df, #9fd8b1); box-shadow: 0 0 0 6px rgba(127, 200, 154, 0.15), 0 12px 24px -8px rgba(0,0,0,.6);
    animation: cp-thump 0.6s cubic-bezier(0.3, 1.6, 0.5, 1) both;
}
.cp-confetti {
    position: absolute; left: 50%; top: 40px; width: 8px; height: 12px; border-radius: 2px; opacity: 0;
    animation: cp-burst 1.1s cubic-bezier(0.2, 0.8, 0.3, 1) forwards;
}
@keyframes cp-burst {
    0% { opacity: 1; transform: translate(-50%, -50%) rotate(0) scale(0.6); }
    100% { opacity: 0; transform: translate(calc(-50% + var(--x)), calc(-50% + var(--y) + 60px)) rotate(var(--r)) scale(1); }
}
</style>
