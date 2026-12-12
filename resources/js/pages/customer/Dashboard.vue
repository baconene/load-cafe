<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3'
import { ref, watch, onMounted, onBeforeUnmount } from 'vue'
import QRCode from 'qrcode'
import { ArrowLeft, Coffee, Gift, Mail, Phone, CalendarDays, LogOut, Stamp, Tag, PartyPopper, ChevronDown, CheckCircle2, QrCode } from 'lucide-vue-next'
import CustomerShell from '@/components/promo/CustomerShell.vue'

interface Progress {
    total_stamps: number; stamps_required: number
    rewards_unlocked: number; rewards_redeemed: number; rewards_available: number
    current_card: number; next_card_stamps: number
}
interface Card {
    id: number; name: string; type: 'stamp_card' | 'discount' | 'event'
    description: string | null; terms: string | null; reward_description: string | null
    accent_color: string | null; status: string
    starts_at: string; ends_at: string; claim_deadline: string
    progress: Progress | null
    history: { order_id: number; stamps: number; claimed_at: string }[]
    redemptions: { card_number: number; reward: string | null; redeemed_at: string }[]
    redeem_url: string | null
}

const props = defineProps<{
    customer: { name: string; email: string; phone: string | null; member_since: string; total_stamps: number }
    cards: Card[]
}>()

const open = ref<Record<number, boolean>>({})
const accent = (c: Card) => c.accent_color || '#c99258'
const statusLabel = (s: string) => ({
    running: 'Ongoing', claim_window: 'Claiming closes soon', ended: 'Ended', upcoming: 'Upcoming', inactive: 'Inactive',
}[s] ?? s)
const typeIcon = (t: Card['type']) => (t === 'stamp_card' ? Stamp : t === 'discount' ? Tag : PartyPopper)

function logout() {
    router.post('/customer/logout')
}

// ── Reward QR (scanned by the cashier) ────────────────────────────────────────
const qr = ref<Record<number, string>>({})
const justClaimed = ref<Record<number, boolean>>({})

async function renderQrs() {
    for (const c of props.cards) {
        if (c.redeem_url && c.progress && c.progress.rewards_available > 0 && !qr.value[c.id]) {
            qr.value[c.id] = await QRCode.toDataURL(c.redeem_url, { width: 480, margin: 1, errorCorrectionLevel: 'M' })
        }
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
        if (document.visibilityState === 'visible') router.reload({ only: ['cards'], showProgress: false })
    }, 4000)
}
function stopPolling() {
    if (timer) clearInterval(timer)
    timer = undefined
}

watch(() => props.cards, (now, before) => {
    for (const c of now) {
        const prev = before?.find((b) => b.id === c.id)
        if (prev?.progress && c.progress && c.progress.rewards_redeemed > prev.progress.rewards_redeemed) {
            justClaimed.value[c.id] = true
            delete qr.value[c.id]
        }
    }
    renderQrs()
    startPolling()
})

onMounted(() => {
    renderQrs()
    startPolling()
})
onBeforeUnmount(stopPolling)
</script>

<template>
    <Head title="My promo cards" />

    <CustomerShell wide>
        <Link href="/" class="inline-flex items-center gap-1 text-sm text-muted-foreground hover:text-foreground">
            <ArrowLeft class="h-4 w-4" /> Back to menu
        </Link>
        <!-- My details -->
        <div class="rounded-xl border bg-card shadow-sm p-4">
            <div class="flex items-start justify-between gap-3">
                <div class="min-w-0">
                    <p class="text-xs font-bold uppercase tracking-wider text-muted-foreground">My details</p>
                    <p class="text-lg font-black truncate mt-1">{{ customer.name }}</p>
                </div>
                <button type="button" class="flex items-center gap-1 text-xs text-muted-foreground hover:text-foreground" @click="logout">
                    <LogOut class="h-3.5 w-3.5" /> Log out
                </button>
            </div>
            <div class="mt-3 space-y-1.5 text-sm">
                <p class="flex items-center gap-2"><Mail class="h-3.5 w-3.5 text-muted-foreground" /> {{ customer.email }}</p>
                <p v-if="customer.phone" class="flex items-center gap-2"><Phone class="h-3.5 w-3.5 text-muted-foreground" /> {{ customer.phone }}</p>
                <p class="flex items-center gap-2"><CalendarDays class="h-3.5 w-3.5 text-muted-foreground" /> Member since {{ customer.member_since }}</p>
                <p class="flex items-center gap-2"><Stamp class="h-3.5 w-3.5 text-muted-foreground" /> {{ customer.total_stamps }} stamps collected</p>
            </div>
        </div>

        <!-- Promo cards -->
        <p class="text-xs font-bold uppercase tracking-wider text-muted-foreground pt-2">My promo cards</p>

        <div v-if="!cards.length" class="rounded-xl border bg-card p-6 text-center text-sm text-muted-foreground">
            No promos running right now. Check back soon!
        </div>

        <div
            v-for="c in cards" :key="c.id"
            class="rounded-xl border bg-card shadow-sm overflow-hidden"
        >
            <div class="p-4 text-white" :style="{ background: `linear-gradient(135deg, ${accent(c)}, ${accent(c)}cc)` }">
                <div class="flex items-center justify-between gap-2">
                    <p class="flex items-center gap-1.5 text-[11px] font-bold uppercase tracking-wider opacity-90">
                        <component :is="typeIcon(c.type)" class="h-3.5 w-3.5" />
                        {{ c.type === 'stamp_card' ? 'Stamp card' : c.type === 'discount' ? 'Promo' : 'Event' }}
                    </p>
                    <span class="rounded-full bg-white/20 px-2 py-0.5 text-[11px] font-semibold">{{ statusLabel(c.status) }}</span>
                </div>
                <p class="mt-1 text-xl font-black leading-tight">{{ c.name }}</p>
                <p class="text-xs opacity-90 mt-0.5">{{ c.starts_at }} – {{ c.ends_at }}</p>
            </div>

            <div class="p-4 space-y-3">
                <p v-if="c.description" class="text-sm">{{ c.description }}</p>

                <template v-if="c.progress">
                    <!-- Stamp grid -->
                    <div class="grid grid-cols-5 gap-2 max-w-xs mx-auto" role="img"
                        :aria-label="`${c.progress.current_card} of ${c.progress.stamps_required} stamps on this card`">
                        <div
                            v-for="n in c.progress.stamps_required" :key="n"
                            class="aspect-square rounded-full border-2 flex items-center justify-center transition"
                            :style="n <= c.progress.current_card
                                ? { background: accent(c), borderColor: accent(c), color: '#fff' }
                                : { borderColor: accent(c) + '55', color: accent(c) + '88' }"
                        >
                            <Coffee v-if="n <= c.progress.current_card" class="h-4 w-4" />
                            <span v-else class="text-[11px] font-bold">{{ n }}</span>
                        </div>
                    </div>
                    <p class="text-center text-sm">
                        <b>{{ c.progress.current_card }}</b> / {{ c.progress.stamps_required }} stamps
                        <span v-if="c.reward_description" class="text-muted-foreground"> · {{ c.reward_description }}</span>
                    </p>

                    <!-- Reward ready: QR for the cashier -->
                    <div
                        v-if="c.progress.rewards_available > 0"
                        class="rounded-xl border-2 border-dashed p-4 text-center space-y-2"
                        :style="{ borderColor: accent(c) }"
                    >
                        <p class="flex items-center justify-center gap-1.5 font-black text-green-700 dark:text-green-400">
                            <Gift class="h-5 w-5" />
                            {{ c.progress.rewards_available > 1 ? `${c.progress.rewards_available} rewards ready!` : 'Reward ready!' }}
                        </p>
                        <p class="text-sm">Show this QR to the cashier to claim <b>{{ c.reward_description || 'your reward' }}</b>.</p>
                        <div class="mx-auto w-56 rounded-lg bg-white p-2">
                            <img v-if="qr[c.id]" :src="qr[c.id]" alt="Reward QR code for the cashier" class="w-full" />
                            <div v-else class="aspect-square flex items-center justify-center text-muted-foreground"><QrCode class="h-10 w-10" /></div>
                        </div>
                        <p v-if="c.progress.next_card_stamps > 0" class="text-xs text-muted-foreground">
                            +{{ c.progress.next_card_stamps }} stamp{{ c.progress.next_card_stamps > 1 ? 's' : '' }} already on your next card
                        </p>
                    </div>

                    <div
                        v-if="justClaimed[c.id]"
                        class="flex items-center gap-2 rounded-lg border border-green-200 bg-green-50 p-3 text-sm text-green-800 dark:border-green-800 dark:bg-green-950/30 dark:text-green-300"
                    >
                        <CheckCircle2 class="h-4 w-4 shrink-0" />
                        <span><b>Reward claimed!</b> Enjoy — your next card has started.</span>
                    </div>

                    <p v-if="c.status === 'running' || c.status === 'claim_window'" class="text-xs text-muted-foreground text-center">
                        Scan the QR on your receipt to add stamps · claim until {{ c.claim_deadline }}
                    </p>
                </template>

                <!-- Details -->
                <button
                    v-if="c.terms || c.history.length || c.redemptions.length"
                    type="button"
                    class="w-full flex items-center justify-between text-xs font-semibold text-muted-foreground hover:text-foreground"
                    @click="open[c.id] = !open[c.id]"
                >
                    Details &amp; history
                    <ChevronDown :class="['h-4 w-4 transition', open[c.id] && 'rotate-180']" />
                </button>
                <div v-if="open[c.id]" class="space-y-3 text-sm">
                    <div v-if="c.history.length" class="divide-y rounded-lg border">
                        <div v-for="h in c.history" :key="h.order_id" class="flex justify-between px-3 py-2">
                            <span>Receipt #{{ h.order_id }} <span class="text-xs text-muted-foreground">· {{ h.claimed_at }}</span></span>
                            <span class="font-semibold">+{{ h.stamps }}</span>
                        </div>
                    </div>
                    <div v-if="c.redemptions.length" class="divide-y rounded-lg border">
                        <div v-for="r in c.redemptions" :key="'r' + r.card_number" class="flex justify-between gap-3 px-3 py-2">
                            <span class="flex items-center gap-1.5"><Gift class="h-3.5 w-3.5 text-green-600" /> Card {{ r.card_number }} reward claimed</span>
                            <span class="text-xs text-muted-foreground shrink-0">{{ r.redeemed_at }}</span>
                        </div>
                    </div>
                    <p v-if="c.terms" class="whitespace-pre-line text-xs text-muted-foreground">{{ c.terms }}</p>
                </div>
            </div>
        </div>
    </CustomerShell>
</template>
