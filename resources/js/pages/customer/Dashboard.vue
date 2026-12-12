<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3'
import { computed, ref, watch, onMounted, onBeforeUnmount } from 'vue'
import QRCode from 'qrcode'
import {
    ArrowLeft, Coffee, Gift, Mail, Phone, CalendarDays, LogOut, Stamp, Tag, PartyPopper,
    ChevronDown, CheckCircle2, Maximize2, X, Sparkles, Receipt, Info, KeyRound, AlertCircle,
} from 'lucide-vue-next'
import CustomerShell from '@/components/promo/CustomerShell.vue'
import { promoAccent, onAccent, alpha } from '@/lib/promoColor'

interface Progress {
    total_stamps: number; stamps_required: number
    rewards_unlocked: number; rewards_redeemed: number; rewards_available: number
    current_card: number; next_card_stamps: number
    card_number: number; claimable_card: number | null
}
interface Card {
    id: number; slug: string; name: string; type: 'stamp_card' | 'discount' | 'event'
    description: string | null; terms: string | null; reward_description: string | null
    accent_color: string | null; stamp_icon_url?: string | null; status: string
    starts_at: string; ends_at: string; claim_deadline: string
    progress: Progress | null
    history: { order_id: number; stamps: number; claimed_at: string }[]
    redemptions: { card_number: number; reward: string | null; redeemed_at: string }[]
    redeem_url: string | null
    redeem_code: string | null
}

const props = defineProps<{
    customer: { name: string; email: string; phone: string | null; member_since: string; total_stamps: number }
    cards: Card[]
    codeClaim?: { claimed: { event: string; stamps: number }[]; error: string | null } | null
}>()

// ── Stamp code (no printed receipt: cashier reads out a 7-character code) ────
const codeForm = useForm({ code: '' })
const codeDisplay = computed({
    get: () => codeForm.code.length > 3 ? `${codeForm.code.slice(0, 3)} ${codeForm.code.slice(3)}` : codeForm.code,
    set: (v: string) => { codeForm.code = v.toUpperCase().replace(/[^A-Z0-9]/g, '').slice(0, 7) },
})
// The alphabet skips look-alikes, so any of these means a mis-heard character.
const codeBadChars = computed(() => /[01OIL]/.test(codeForm.code))
const codeResult = ref(props.codeClaim ?? null)
watch(() => props.codeClaim, (v) => { if (v) codeResult.value = v })
function submitCode() {
    if (codeForm.code.length !== 7) return
    codeForm.post('/customer/claim-code', {
        preserveScroll: true,
        onSuccess: () => { if (!codeResult.value?.error) codeForm.reset('code') },
    })
}

// ── Header bits ───────────────────────────────────────────────────────────────
const firstName = computed(() => props.customer.name.trim().split(/\s+/)[0] || props.customer.name)
const initials = computed(() => props.customer.name.trim().split(/\s+/).slice(0, 2).map((w) => w[0]?.toUpperCase()).join(''))
const greeting = computed(() => {
    const h = new Date().getHours()
    return h < 5 ? 'Up late' : h < 12 ? 'Good morning' : h < 18 ? 'Good afternoon' : 'Good evening'
})
const rewardsReady = computed(() => props.cards.reduce((n, c) => n + (c.progress?.rewards_available ?? 0), 0))
const cardsCompleted = computed(() => props.cards.reduce((n, c) => n + (c.progress?.rewards_unlocked ?? 0), 0))
const showDetails = ref(false)

function logout() {
    router.post('/customer/logout')
}

// Count-up for the stat tiles
const shown = ref({ stamps: 0, ready: 0, done: 0 })
function countUp() {
    const target = { stamps: props.customer.total_stamps, ready: rewardsReady.value, done: cardsCompleted.value }
    const start = performance.now()
    const dur = 700
    const step = (t: number) => {
        const k = Math.min(1, (t - start) / dur)
        const e = 1 - Math.pow(1 - k, 3)
        shown.value = {
            stamps: Math.round(target.stamps * e),
            ready: Math.round(target.ready * e),
            done: Math.round(target.done * e),
        }
        if (k < 1) requestAnimationFrame(step)
    }
    requestAnimationFrame(step)
}

// ── Card look ────────────────────────────────────────────────────────────────
const accent = (c: Card) => promoAccent(c.accent_color)
const statusLabel = (s: string) => ({
    running: 'Ongoing', claim_window: 'Last days to claim', ended: 'Ended', upcoming: 'Coming soon', inactive: 'Paused',
}[s] ?? s)
const typeLabel = (t: Card['type']) => (t === 'stamp_card' ? 'Stamp card' : t === 'discount' ? 'Promo' : 'Event')
const typeIcon = (t: Card['type']) => (t === 'stamp_card' ? Stamp : t === 'discount' ? Tag : PartyPopper)
// Slight, fixed tilt per slot so filled stamps look hand-pressed
const TILT = [-9, 6, -4, 8, -6, 5, -3, 7, -7, 4, -5, 9]
const tilt = (n: number) => TILT[(n - 1) % TILT.length]
const toGo = (p: Progress) => Math.max(0, p.stamps_required - p.current_card)

const open = ref<Record<number, boolean>>({})

// Stamps animate in once, on first load
const animate = ref(true)

// ── Reward QR (scanned by the cashier) ────────────────────────────────────────
const qr = ref<Record<number, string>>({})
const bigQr = ref<Card | null>(null)
const justClaimed = ref<Record<number, boolean>>({})

// One QR per completed card: when a card is claimed, the next card's QR replaces it.
const qrFor = ref<Record<number, string>>({})
async function renderQrs() {
    for (const c of props.cards) {
        if (!c.redeem_url) {
            delete qr.value[c.id]
            delete qrFor.value[c.id]
            continue
        }
        if (qrFor.value[c.id] === c.redeem_url) continue
        qr.value[c.id] = await QRCode.toDataURL(c.redeem_url, {
            width: 640, margin: 1, errorCorrectionLevel: 'M', color: { dark: '#19120f', light: '#ffffff' },
        })
        qrFor.value[c.id] = c.redeem_url
    }
}

// While a reward is waiting, check every few seconds so the card updates
// as soon as the cashier marks it claimed.
let timer: ReturnType<typeof setInterval> | undefined
const hasReward = () => props.cards.some((c) => (c.progress?.rewards_available ?? 0) > 0)
function startPolling() {
    stopPolling()
    if (!hasReward()) return
    timer = setInterval(() => {
        if (document.visibilityState === 'visible') router.reload({ only: ['cards', 'customer'], showProgress: false })
    }, 4000)
}
function stopPolling() {
    if (timer) clearInterval(timer)
    timer = undefined
}

watch(() => props.cards, (now, before) => {
    animate.value = false
    for (const c of now) {
        const prev = before?.find((b) => b.id === c.id)
        if (prev?.progress && c.progress && c.progress.rewards_redeemed > prev.progress.rewards_redeemed) {
            justClaimed.value[c.id] = true
            if (bigQr.value?.id === c.id) bigQr.value = null
            setTimeout(() => (justClaimed.value[c.id] = false), 6000)
        }
    }
    renderQrs()
    startPolling()
})

onMounted(() => {
    renderQrs()
    startPolling()
    countUp()
})
onBeforeUnmount(stopPolling)

// Confetti pieces (pure CSS animation)
const confetti = Array.from({ length: 26 }, (_, i) => ({
    x: Math.round(Math.cos((i / 26) * Math.PI * 2) * (90 + (i % 4) * 25)),
    y: Math.round(Math.sin((i / 26) * Math.PI * 2) * (70 + (i % 3) * 25)) - 40,
    r: (i * 47) % 360,
    c: ['#cf9a65', '#edc6a0', '#fff9ed', '#7fc89a', '#e8836b'][i % 5],
    d: (i % 6) * 30,
}))
</script>

<template>
    <Head title="My promo cards" />

    <CustomerShell wide>
        <template #header-action>
            <button type="button" class="lc-avatar" :aria-expanded="showDetails" aria-label="My details" @click="showDetails = !showDetails">
                {{ initials }}
            </button>
        </template>

        <!-- Greeting -->
        <section class="lc-rise pt-2">
            <Link href="/" class="inline-flex items-center gap-1.5 rounded-full border border-[var(--border)] px-3 py-1 text-xs font-semibold text-[var(--muted-foreground)] transition hover:border-[var(--lc-amber)] hover:text-[var(--foreground)]">
                <ArrowLeft class="h-3.5 w-3.5" /> Back to menu
            </Link>
            <p class="mt-5 text-[11px] font-bold uppercase tracking-[0.22em] text-[var(--lc-amber)]">{{ greeting }}</p>
            <h1 class="lc-serif mt-1 text-5xl sm:text-6xl">{{ firstName }}<span class="text-[var(--lc-amber)]">.</span></h1>
            <p class="mt-2 text-sm text-[var(--muted-foreground)]">Every cup gets you closer to a free one.</p>
        </section>

        <!-- Stat tiles -->
        <section class="grid grid-cols-3 gap-2.5 lc-rise" style="animation-delay: 80ms">
            <div class="lc-stat">
                <Stamp class="h-4 w-4 text-[var(--lc-amber)]" />
                <p class="lc-stat-num">{{ shown.stamps }}</p>
                <p class="lc-stat-label">Stamps</p>
            </div>
            <div class="lc-stat" :class="{ 'lc-stat-hot': rewardsReady > 0 }">
                <Gift class="h-4 w-4" :class="rewardsReady ? 'text-[#1d140f]' : 'text-[var(--lc-amber)]'" />
                <p class="lc-stat-num">{{ shown.ready }}</p>
                <p class="lc-stat-label">Ready</p>
            </div>
            <div class="lc-stat">
                <Coffee class="h-4 w-4 text-[var(--lc-amber)]" />
                <p class="lc-stat-num">{{ shown.done }}</p>
                <p class="lc-stat-label">Cards done</p>
            </div>
        </section>

        <!-- My details (from the avatar) -->
        <Transition name="lc-drop">
            <section v-if="showDetails" class="lc-panel p-4">
                <div class="flex items-start justify-between gap-3">
                    <div class="min-w-0">
                        <p class="lc-label">My details</p>
                        <p class="mt-1 text-lg font-bold truncate">{{ customer.name }}</p>
                    </div>
                    <button type="button" class="flex items-center gap-1.5 rounded-full border border-[var(--border)] px-3 py-1.5 text-xs font-semibold text-[var(--muted-foreground)] transition hover:border-red-400/60 hover:text-red-300" @click="logout">
                        <LogOut class="h-3.5 w-3.5" /> Log out
                    </button>
                </div>
                <div class="mt-3 grid gap-2 text-sm">
                    <p class="flex items-center gap-2.5"><Mail class="h-4 w-4 text-[var(--lc-amber)]" /> {{ customer.email }}</p>
                    <p v-if="customer.phone" class="flex items-center gap-2.5"><Phone class="h-4 w-4 text-[var(--lc-amber)]" /> {{ customer.phone }}</p>
                    <p class="flex items-center gap-2.5"><CalendarDays class="h-4 w-4 text-[var(--lc-amber)]" /> Member since {{ customer.member_since }}</p>
                </div>
            </section>
        </Transition>

        <!-- Enter a stamp code (no printed receipt) -->
        <section class="lc-panel p-4 lc-rise" style="animation-delay: 120ms">
            <div class="flex items-center gap-2">
                <KeyRound class="h-4 w-4 text-[var(--lc-amber)]" />
                <p class="lc-label">Got a stamp code?</p>
            </div>
            <p class="mt-1 text-sm text-[var(--muted-foreground)]">No receipt? Ask the cashier for your 7-character code and enter it here.</p>
            <form class="mt-3 flex gap-2" @submit.prevent="submitCode">
                <input
                    v-model="codeDisplay"
                    class="lc-input !w-auto min-w-0 flex-1 text-center font-mono text-xl font-bold uppercase tracking-[0.25em]"
                    inputmode="text" autocomplete="off" autocapitalize="characters" spellcheck="false"
                    maxlength="8" placeholder="ABC DEFG" aria-label="Stamp code"
                />
                <button type="submit" class="lc-btn !w-auto shrink-0 px-6" :disabled="codeForm.code.length !== 7 || codeForm.processing">
                    {{ codeForm.processing ? '…' : 'Claim' }}
                </button>
            </form>
            <p v-if="codeBadChars" class="mt-2 text-xs text-[var(--muted-foreground)]">Codes never use 0, 1, O, I or L — double-check those with the cashier.</p>
            <Transition name="lc-drop">
                <div v-if="codeResult" class="mt-3 flex items-start gap-2 rounded-xl px-3 py-2.5 text-sm"
                    :class="codeResult.error ? 'bg-red-500/10 text-red-200' : 'bg-emerald-500/10 text-emerald-200'">
                    <AlertCircle v-if="codeResult.error" class="mt-0.5 h-4 w-4 shrink-0" />
                    <CheckCircle2 v-else class="mt-0.5 h-4 w-4 shrink-0" />
                    <div class="min-w-0 flex-1">
                        <p v-if="codeResult.error">{{ codeResult.error }}</p>
                        <template v-else>
                            <p class="font-semibold">Stamps added!</p>
                            <p v-for="c in codeResult.claimed" :key="c.event" class="text-xs opacity-90">+{{ c.stamps }} on {{ c.event }}</p>
                        </template>
                    </div>
                    <button type="button" class="opacity-70 hover:opacity-100" aria-label="Dismiss" @click="codeResult = null"><X class="h-4 w-4" /></button>
                </div>
            </Transition>
        </section>

        <!-- Cards -->
        <div class="flex items-end justify-between pt-3">
            <h2 class="lc-serif text-3xl">Your cards</h2>
            <span class="text-xs text-[var(--muted-foreground)]">{{ cards.length }} active</span>
        </div>

        <div v-if="!cards.length" class="lc-panel p-8 text-center">
            <div class="mx-auto grid h-16 w-16 place-items-center rounded-full bg-[rgba(207,154,101,0.12)] ring-1 ring-[rgba(207,154,101,0.3)]">
                <Coffee class="h-7 w-7 text-[var(--lc-amber)]" />
            </div>
            <p class="lc-serif mt-4 text-2xl">Good things are brewing.</p>
            <p class="mt-1 text-sm text-[var(--muted-foreground)]">No promos running right now. Check back soon!</p>
        </div>

        <article
            v-for="(c, ci) in cards" :key="c.id"
            class="lc-card lc-rise"
            :style="{ '--acc': accent(c), '--acc-ink': onAccent(accent(c)), '--acc-soft': alpha(accent(c), 0.16), '--acc-glow': alpha(accent(c), 0.45), animationDelay: `${140 + ci * 90}ms` }"
        >
            <!-- Band -->
            <header class="lc-band">
                <div class="lc-beans" aria-hidden="true" />
                <div class="relative flex items-center justify-between gap-2">
                    <span class="inline-flex items-center gap-1.5 text-[10px] font-extrabold uppercase tracking-[0.2em] opacity-90">
                        <component :is="typeIcon(c.type)" class="h-3.5 w-3.5" /> {{ typeLabel(c.type) }}
                    </span>
                    <span class="lc-chip">{{ statusLabel(c.status) }}</span>
                </div>
                <h3 class="lc-serif relative mt-2 text-3xl sm:text-4xl">{{ c.name }}</h3>
                <p class="relative mt-1 text-xs font-medium opacity-80">{{ c.starts_at }} – {{ c.ends_at }}</p>
            </header>

            <!-- Paper body -->
            <div class="lc-paper">
                <p v-if="c.description" class="text-sm leading-relaxed text-[#4a3527]">{{ c.description }}</p>

                <template v-if="c.progress">
                    <!-- Stamp grid -->
                    <div
                        class="grid grid-cols-5 gap-2.5 sm:gap-3"
                        role="img"
                        :aria-label="`${c.progress.current_card} of ${c.progress.stamps_required} stamps on this card`"
                    >
                        <div
                            v-for="n in c.progress.stamps_required" :key="n"
                            class="lc-slot"
                            :class="{
                                'lc-slot-filled': n <= c.progress.current_card,
                                'lc-slot-next': n === c.progress.current_card + 1 && !c.progress.rewards_available,
                                'lc-pop': animate && n <= c.progress.current_card,
                            }"
                            :style="n <= c.progress.current_card ? { '--tilt': `${tilt(n)}deg`, animationDelay: `${300 + n * 70}ms` } : {}"
                        >
                            <template v-if="n <= c.progress.current_card">
                                <Gift v-if="n === c.progress.stamps_required" class="h-[42%] w-[42%]" />
                                <img v-else-if="c.stamp_icon_url" :src="c.stamp_icon_url" alt="" class="lc-stamp-img" loading="lazy" />
                                <Coffee v-else class="h-[42%] w-[42%]" />
                            </template>
                            <Gift v-else-if="n === c.progress.stamps_required" class="h-[38%] w-[38%]" />
                            <span v-else class="text-[11px] font-bold">{{ n }}</span>
                        </div>
                    </div>

                    <!-- Progress -->
                    <div class="space-y-1.5">
                        <div class="flex items-baseline justify-between gap-2 text-[#2c2019]">
                            <p class="text-sm">
                                <b v-if="c.progress.rewards_available">Card complete!</b>
                                <template v-else><b class="text-lg">{{ toGo(c.progress) }}</b> more to go</template>
                            </p>
                            <p class="text-xs font-bold tabular-nums text-[#7a5f4a]">
                                <span class="mr-1.5 rounded-full bg-[var(--acc-soft)] px-2 py-0.5 text-[10px] uppercase tracking-wider text-[#2c2019]">Card #{{ c.progress.card_number }}</span>
                                {{ c.progress.current_card }} / {{ c.progress.stamps_required }}
                            </p>
                        </div>
                        <div class="lc-track"><div class="lc-fill" :style="{ width: `${(c.progress.current_card / c.progress.stamps_required) * 100}%` }" /></div>
                        <p v-if="c.reward_description" class="flex items-center gap-1.5 text-xs text-[#7a5f4a]">
                            <Gift class="h-3.5 w-3.5 shrink-0" /> Reward: <b class="text-[#2c2019]">{{ c.reward_description }}</b>
                        </p>
                    </div>

                    <!-- Reward ticket with QR -->
                    <div v-if="c.progress.rewards_available > 0" class="lc-ticket">
                        <div class="lc-ticket-inner">
                            <p class="flex items-center justify-center gap-1.5 text-[11px] font-extrabold uppercase tracking-[0.22em] text-[var(--lc-amber)]">
                                <Sparkles class="h-3.5 w-3.5" />
                                {{ c.progress.rewards_available > 1 ? `${c.progress.rewards_available} rewards ready` : 'Reward ready' }}
                                <Sparkles class="h-3.5 w-3.5" />
                            </p>
                            <p class="lc-serif mt-2 text-2xl text-[#fff9ed]">{{ c.reward_description || 'Your reward' }}</p>
                            <p class="mt-1 text-xs text-[#b4a392]">Card #{{ c.progress.claimable_card }} · show this to the cashier to claim it.</p>
                            <button type="button" class="lc-qr" aria-label="Enlarge QR code" @click="bigQr = c">
                                <img v-if="qr[c.id]" :src="qr[c.id]" alt="Reward QR code for the cashier" class="h-full w-full" />
                                <span v-else class="grid h-full w-full place-items-center text-[#19120f]/40"><Coffee class="h-10 w-10 animate-pulse" /></span>
                                <span class="lc-qr-hint"><Maximize2 class="h-3 w-3" /> Tap to enlarge</span>
                            </button>
                            <p v-if="c.redeem_code" class="mt-5 text-[10px] font-bold uppercase tracking-[0.2em] text-[#8b7766]">
                                Code <span class="ml-1 rounded-md bg-[#fff9ed]/10 px-2 py-0.5 font-mono text-xs tracking-[0.12em] text-[#fff9ed]">{{ c.redeem_code }}</span>
                            </p>
                            <p v-if="c.progress.next_card_stamps > 0" class="mt-3 text-xs text-[#b4a392]">
                                +{{ c.progress.next_card_stamps }} stamp{{ c.progress.next_card_stamps > 1 ? 's' : '' }} already waiting on your next card
                            </p>
                        </div>
                    </div>

                    <!-- Celebration after the cashier claims it -->
                    <Transition name="lc-drop">
                        <div v-if="justClaimed[c.id]" class="lc-claimed" role="status">
                            <span v-for="(p, i) in confetti" :key="i" class="lc-confetti"
                                :style="{ '--x': `${p.x}px`, '--y': `${p.y}px`, '--r': `${p.r}deg`, background: p.c, animationDelay: `${p.d}ms` }" />
                            <CheckCircle2 class="h-6 w-6 shrink-0" />
                            <div>
                                <p class="font-extrabold">Reward claimed — enjoy!</p>
                                <p v-if="c.redemptions[0]?.reward" class="text-xs font-semibold">You got: {{ c.redemptions[0].reward }}</p>
                                <p class="text-xs opacity-80">
                                    {{ c.progress.rewards_available ? `Card #${c.progress.claimable_card} is also ready — new QR below.` : `Card #${c.progress.card_number} has started.` }}
                                </p>
                            </div>
                        </div>
                    </Transition>

                    <p v-if="!c.progress.rewards_available && (c.status === 'running' || c.status === 'claim_window')"
                        class="flex items-center justify-center gap-1.5 rounded-xl bg-[#efe2d1] px-3 py-2 text-center text-xs text-[#6b5242]">
                        <Receipt class="h-3.5 w-3.5 shrink-0" /> Scan your receipt QR or enter a stamp code · until {{ c.claim_deadline }}
                    </p>
                </template>

                <a :href="`/promo/${c.slug}`" class="inline-flex items-center gap-1.5 justify-self-start text-xs font-bold text-[#8b5a3c] hover:underline">
                    <Info class="h-3.5 w-3.5" /> How this promo works
                </a>

                <!-- Perforation -->
                <div v-if="c.terms || c.history.length || c.redemptions.length" class="lc-perf" aria-hidden="true" />

                <!-- Details -->
                <button
                    v-if="c.terms || c.history.length || c.redemptions.length"
                    type="button"
                    class="flex w-full items-center justify-between text-xs font-bold uppercase tracking-[0.14em] text-[#7a5f4a] transition hover:text-[#2c2019]"
                    :aria-expanded="!!open[c.id]"
                    @click="open[c.id] = !open[c.id]"
                >
                    History &amp; terms
                    <ChevronDown :class="['h-4 w-4 transition-transform duration-300', open[c.id] && 'rotate-180']" />
                </button>
                <div class="lc-collapse" :class="open[c.id] && 'is-open'">
                    <div class="overflow-hidden">
                        <div class="space-y-3 pt-1 text-sm text-[#2c2019]">
                            <div v-if="c.redemptions.length" class="space-y-1.5">
                                <div v-for="r in c.redemptions" :key="'r' + r.card_number" class="flex items-start gap-2.5 rounded-xl bg-[#e9f4ec] px-3 py-2.5">
                                    <Gift class="mt-0.5 h-4 w-4 shrink-0 text-[#2f7a4a]" />
                                    <div class="min-w-0 flex-1">
                                        <p class="font-semibold">Card #{{ r.card_number }} reward claimed</p>
                                        <p v-if="r.reward" class="text-xs text-[#3e5e48]">{{ r.reward }}</p>
                                        <p class="text-[11px] text-[#5e7a66]">{{ r.redeemed_at }}</p>
                                    </div>
                                </div>
                            </div>
                            <div v-if="c.history.length" class="divide-y divide-[#e7d8c6] rounded-xl border border-[#e7d8c6] bg-[#fffaf3]">
                                <div v-for="h in c.history" :key="h.order_id" class="flex items-center justify-between gap-2 px-3 py-2">
                                    <span>Receipt #{{ h.order_id }} <span class="block text-[11px] text-[#8b725e]">{{ h.claimed_at }}</span></span>
                                    <span class="rounded-full bg-[var(--acc-soft)] px-2 py-0.5 text-xs font-extrabold text-[#2c2019]">+{{ h.stamps }}</span>
                                </div>
                            </div>
                            <p v-if="c.terms" class="whitespace-pre-line text-xs leading-relaxed text-[#7a5f4a]">{{ c.terms }}</p>
                        </div>
                    </div>
                </div>
            </div>
        </article>

        <!-- Full-screen QR for easy scanning -->
        <Transition name="lc-fade">
            <div v-if="bigQr" class="fixed inset-0 z-50 grid place-items-center bg-[#0d0907]/90 p-6 backdrop-blur-sm" role="dialog" aria-modal="true" aria-label="Reward QR code" @click.self="bigQr = null">
                <div class="w-full max-w-sm rounded-3xl bg-white p-5 text-center text-[#19120f] shadow-2xl lc-zoom">
                    <div class="flex items-center justify-between">
                        <p class="text-[11px] font-extrabold uppercase tracking-[0.2em] text-[#9a6c45]">Show to cashier</p>
                        <button type="button" class="rounded-full p-1.5 hover:bg-black/5" aria-label="Close" @click="bigQr = null"><X class="h-5 w-5" /></button>
                    </div>
                    <img v-if="qr[bigQr.id]" :src="qr[bigQr.id]" alt="Reward QR code for the cashier" class="mx-auto mt-2 w-full" />
                    <p class="lc-serif mt-2 text-2xl">{{ bigQr.reward_description || 'Your reward' }}</p>
                    <p class="mt-1 text-xs text-[#7a5f4a]">{{ bigQr.name }} · Card #{{ bigQr.progress?.claimable_card }} · {{ customer.name }}</p>
                    <p v-if="bigQr.redeem_code" class="mt-3 inline-block rounded-lg bg-[#f6ecdf] px-3 py-1.5 font-mono text-base font-bold tracking-[0.14em]">{{ bigQr.redeem_code }}</p>
                    <p class="mt-3 text-[11px] text-[#9b8574]">Tip: turn up your screen brightness if it doesn't scan.</p>
                </div>
            </div>
        </Transition>
    </CustomerShell>
</template>

<style scoped>
.lc-avatar {
    display: grid; place-items: center; width: 40px; height: 40px; border-radius: 9999px;
    font-size: 13px; font-weight: 800; color: #1d140f;
    background: linear-gradient(145deg, #edc6a0, #cf9a65);
    box-shadow: 0 0 0 3px rgba(207, 154, 101, 0.25), 0 8px 18px -6px rgba(0, 0, 0, 0.7);
    transition: transform 0.15s, box-shadow 0.2s;
}
.lc-avatar:hover { transform: translateY(-1px); box-shadow: 0 0 0 4px rgba(207,154,101,.4), 0 10px 22px -6px rgba(0,0,0,.7); }

/* Stat tiles */
.lc-stat {
    border-radius: 18px; padding: 12px 12px 10px;
    background: linear-gradient(180deg, #2b1f17, #211812);
    border: 1px solid rgba(255, 236, 214, 0.08);
    box-shadow: var(--lc-shadow);
}
.lc-stat-num { margin-top: 6px; font-family: Georgia, serif; font-size: 30px; line-height: 1; letter-spacing: -0.04em; }
.lc-stat-label { margin-top: 4px; font-size: 10px; font-weight: 800; letter-spacing: 0.16em; text-transform: uppercase; color: var(--muted-foreground); }
.lc-stat-hot {
    color: #1d140f; border-color: transparent;
    background: linear-gradient(160deg, #f0c999, #cf9a65 60%, #b47c48);
    box-shadow: 0 12px 30px -8px rgba(207, 154, 101, 0.6), var(--lc-shadow);
}
.lc-stat-hot .lc-stat-label { color: #4a2f1c; }

/* Card */
.lc-card {
    border-radius: 24px; overflow: hidden; position: relative;
    box-shadow: var(--lc-shadow), 0 0 0 1px rgba(255, 236, 214, 0.06);
    transition: transform 0.35s cubic-bezier(0.2, 0.8, 0.2, 1), box-shadow 0.35s;
}
@media (hover: hover) {
    .lc-card:hover { transform: translateY(-4px); box-shadow: var(--lc-shadow-lift), 0 0 40px -14px var(--acc-glow), 0 0 0 1px rgba(255,236,214,.08); }
}
.lc-band {
    position: relative; padding: 18px 20px 22px; color: var(--acc-ink); overflow: hidden;
    background:
        radial-gradient(120% 140% at 100% 0%, rgba(255, 255, 255, 0.28), transparent 55%),
        linear-gradient(135deg, var(--acc), color-mix(in srgb, var(--acc) 70%, #19120f));
}
.lc-beans {
    position: absolute; inset: -40%; opacity: 0.12;
    background-image: radial-gradient(ellipse 7px 10px at 50% 50%, currentColor 60%, transparent 62%);
    background-size: 34px 30px;
    -webkit-mask-image: linear-gradient(90deg, transparent 35%, #000);
    mask-image: linear-gradient(90deg, transparent 35%, #000);
    transform: rotate(-12deg);
}
.lc-chip {
    border-radius: 9999px; padding: 3px 10px; font-size: 11px; font-weight: 700;
    background: rgba(255, 255, 255, 0.22); backdrop-filter: blur(6px);
    box-shadow: inset 0 0 0 1px rgba(255, 255, 255, 0.25);
}
.lc-paper {
    position: relative; padding: 20px; display: grid; gap: 16px; color: #2c2019;
    background:
        radial-gradient(circle at 20% 10%, rgba(255, 255, 255, 0.7), transparent 40%),
        radial-gradient(circle at 80% 90%, rgba(214, 190, 160, 0.35), transparent 45%),
        var(--lc-paper);
}

/* Stamp slots */
.lc-slot {
    aspect-ratio: 1; border-radius: 9999px; display: grid; place-items: center;
    color: #b39b84; border: 2px dashed #d9c6b0; background: rgba(255, 255, 255, 0.45);
    transition: transform 0.2s;
}
.lc-slot-filled {
    border: 0; color: var(--acc-ink);
    background: radial-gradient(circle at 35% 30%, color-mix(in srgb, var(--acc) 75%, #fff), var(--acc) 55%, color-mix(in srgb, var(--acc) 75%, #19120f));
    box-shadow: inset 0 0 0 3px rgba(255, 255, 255, 0.28), inset 0 -3px 6px rgba(0, 0, 0, 0.18), 0 6px 12px -4px var(--acc-glow);
    transform: rotate(var(--tilt, 0deg));
}
.lc-stamp-img { width: 62%; height: 62%; object-fit: contain; filter: drop-shadow(0 1px 1px rgba(0, 0, 0, 0.25)); pointer-events: none; }
.lc-slot-filled:hover { transform: rotate(0deg) scale(1.06); }
.lc-slot-next { border-color: var(--acc); color: var(--acc); animation: lc-breathe 1.8s ease-in-out infinite; }
.lc-pop { animation: lc-stamp 0.5s cubic-bezier(0.3, 1.6, 0.5, 1) both; }
@keyframes lc-stamp {
    0% { opacity: 0; transform: scale(1.8) rotate(calc(var(--tilt, 0deg) - 20deg)); }
    60% { opacity: 1; transform: scale(0.92) rotate(var(--tilt, 0deg)); }
    100% { opacity: 1; transform: scale(1) rotate(var(--tilt, 0deg)); }
}
@keyframes lc-breathe {
    0%, 100% { box-shadow: 0 0 0 0 var(--acc-glow); }
    50% { box-shadow: 0 0 0 6px transparent; }
}

/* Progress */
.lc-track { height: 8px; border-radius: 9999px; background: #ead9c4; overflow: hidden; box-shadow: inset 0 1px 2px rgba(0,0,0,.08); }
.lc-fill {
    height: 100%; border-radius: inherit; transition: width 1s cubic-bezier(0.2, 0.8, 0.2, 1);
    background: linear-gradient(90deg, color-mix(in srgb, var(--acc) 70%, #fff), var(--acc));
    box-shadow: 0 0 10px var(--acc-glow);
}

/* Reward ticket */
.lc-ticket {
    position: relative; border-radius: 20px; padding: 2px;
    background: conic-gradient(from var(--lc-angle, 0deg), #cf9a65, #fff2df, #cf9a65, #6b4a33, #cf9a65);
    animation: lc-spin 4s linear infinite;
    box-shadow: 0 18px 34px -12px rgba(25, 18, 15, 0.55);
}
@property --lc-angle { syntax: '<angle>'; initial-value: 0deg; inherits: false; }
@keyframes lc-spin { to { --lc-angle: 360deg; } }
.lc-ticket-inner {
    position: relative; border-radius: 18px; padding: 18px 16px 16px; text-align: center;
    background: radial-gradient(120% 80% at 50% 0%, #3a291e, #19120f 70%);
}
.lc-ticket-inner::before, .lc-ticket-inner::after {
    content: ''; position: absolute; top: 50%; width: 22px; height: 22px; border-radius: 9999px;
    background: var(--lc-paper); transform: translateY(-50%);
}
.lc-ticket-inner::before { left: -13px; }
.lc-ticket-inner::after { right: -13px; }
.lc-qr {
    position: relative; display: block; margin: 14px auto 0; width: 200px; height: 200px;
    border-radius: 16px; background: #fff; padding: 10px;
    box-shadow: 0 0 0 6px rgba(207, 154, 101, 0.15), 0 14px 30px -10px rgba(0, 0, 0, 0.7);
    transition: transform 0.2s;
}
.lc-qr:hover { transform: scale(1.03); }
.lc-qr-hint {
    position: absolute; left: 50%; bottom: -11px; transform: translateX(-50%);
    display: inline-flex; align-items: center; gap: 4px; white-space: nowrap;
    border-radius: 9999px; padding: 3px 9px; font-size: 10px; font-weight: 800;
    color: #1d140f; background: #cf9a65; box-shadow: 0 4px 10px -2px rgba(0,0,0,.5);
}

/* Claimed celebration */
.lc-claimed {
    position: relative; display: flex; align-items: center; gap: 10px; border-radius: 16px; padding: 14px;
    color: #1f5a35; background: linear-gradient(135deg, #e3f5e8, #cdebd6);
    box-shadow: 0 10px 24px -10px rgba(31, 90, 53, 0.5);
}
.lc-confetti {
    position: absolute; left: 50%; top: 50%; width: 8px; height: 12px; border-radius: 2px; opacity: 0;
    animation: lc-burst 1.1s cubic-bezier(0.2, 0.8, 0.3, 1) forwards;
}
@keyframes lc-burst {
    0% { opacity: 1; transform: translate(-50%, -50%) rotate(0) scale(0.6); }
    100% { opacity: 0; transform: translate(calc(-50% + var(--x)), calc(-50% + var(--y) + 60px)) rotate(var(--r)) scale(1); }
}

/* Perforation + collapse */
.lc-perf { height: 0; margin: 0 -20px; border-top: 2px dashed #dcc8b2; position: relative; }
.lc-perf::before, .lc-perf::after {
    content: ''; position: absolute; top: -11px; width: 20px; height: 20px; border-radius: 9999px; background: var(--lc-ink);
}
.lc-perf::before { left: -10px; }
.lc-perf::after { right: -10px; }
.lc-collapse { display: grid; grid-template-rows: 0fr; transition: grid-template-rows 0.35s ease; margin-top: -10px; }
.lc-collapse.is-open { grid-template-rows: 1fr; margin-top: 0; }

/* Transitions */
.lc-drop-enter-active, .lc-drop-leave-active { transition: opacity 0.25s, transform 0.25s; }
.lc-drop-enter-from, .lc-drop-leave-to { opacity: 0; transform: translateY(-8px); }
.lc-fade-enter-active, .lc-fade-leave-active { transition: opacity 0.2s; }
.lc-fade-enter-from, .lc-fade-leave-to { opacity: 0; }
.lc-zoom { animation: lc-zoom 0.3s cubic-bezier(0.2, 0.9, 0.3, 1.2) both; }
@keyframes lc-zoom { from { opacity: 0; transform: scale(0.92); } to { opacity: 1; transform: none; } }
</style>
