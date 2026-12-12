<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3'
import { promoAccent } from '@/lib/promoColor'
import { ScanLine, Gift, User, Mail, Phone, CheckCircle2, AlertCircle, Stamp, History } from 'lucide-vue-next'

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Dashboard', href: '/dashboard' },
            { title: 'Scan reward', href: '/promos/scan' },
        ],
    },
})

interface Progress {
    total_stamps: number; stamps_required: number
    rewards_unlocked: number; rewards_redeemed: number; rewards_available: number
    current_card: number; next_card_stamps: number
    card_number: number; claimable_card: number | null
}

const props = defineProps<{
    invalid?: boolean
    card?: { number: number; state: 'ready' | 'claimed' | 'not_ready'; claimed_at: string | null; claimed_by: string | null }
    event?: { id: number; name: string; reward_description: string | null; accent_color: string | null; status: string; is_stamp_card: boolean }
    customer?: { name: string; email: string; phone: string | null }
    progress?: Progress
    redemptions?: { card_number: number; cashier: string | null; redeemed_at: string }[]
    redeemUrl?: string
    result?: { ok: boolean; message: string } | null
}>()

const form = useForm({})
const accent = promoAccent(props.event?.accent_color)

function markClaimed() {
    if (props.redeemUrl) form.post(props.redeemUrl, { preserveScroll: true })
}
</script>

<template>
    <Head title="Claim reward" />

    <div class="p-4 md:p-6 flex justify-center">
        <div v-if="invalid || !event || !customer || !progress" class="w-full max-w-md rounded-xl border bg-card p-6 text-center shadow-sm space-y-3">
            <AlertCircle class="mx-auto h-10 w-10 text-amber-500" />
            <p class="text-lg font-black">This reward QR isn't valid</p>
            <p class="text-sm text-muted-foreground">It may be cut off or from an old card. Ask the customer to open their stamp card again, then scan it with the in-app scanner.</p>
            <Link href="/promos/scan" class="inline-flex items-center gap-2 rounded-lg bg-primary px-4 py-2.5 text-sm font-bold text-primary-foreground hover:opacity-90">
                <ScanLine class="h-4 w-4" /> Open scanner
            </Link>
        </div>
        <div v-else class="w-full max-w-md space-y-4">
            <Link href="/promos/scan" class="inline-flex items-center gap-1.5 text-sm font-semibold text-primary hover:underline">
                <ScanLine class="h-4 w-4" /> Scan another
            </Link>
            <!-- Result banner -->
            <div
                v-if="result"
                :class="['flex items-start gap-2 rounded-xl border p-4 text-sm font-semibold',
                    result.ok
                        ? 'border-green-200 bg-green-50 text-green-800 dark:border-green-800 dark:bg-green-950/30 dark:text-green-300'
                        : 'border-red-200 bg-red-50 text-red-700 dark:border-red-800 dark:bg-red-950/30 dark:text-red-300']"
                role="status"
            >
                <CheckCircle2 v-if="result.ok" class="h-5 w-5 shrink-0" />
                <AlertCircle v-else class="h-5 w-5 shrink-0" />
                <span>{{ result.message }}<template v-if="result.ok"> Hand over: {{ event.reward_description || 'the reward' }}.</template></span>
            </div>

            <div class="rounded-xl border bg-card shadow-sm overflow-hidden">
                <div class="p-4 text-white" :style="{ background: `linear-gradient(135deg, ${accent}, ${accent}cc)` }">
                    <div class="flex items-center justify-between gap-2">
                        <p class="text-[11px] font-bold uppercase tracking-wider opacity-90">Stamp card</p>
                        <span v-if="card" class="rounded-full bg-white/25 px-2.5 py-0.5 text-xs font-black">Card #{{ card.number }}</span>
                    </div>
                    <p class="text-xl font-black leading-tight">{{ event.name }}</p>
                </div>

                <div class="p-4 space-y-4">
                    <!-- Customer -->
                    <div class="space-y-1 text-sm">
                        <p class="flex items-center gap-2 font-bold text-base"><User class="h-4 w-4 text-muted-foreground" /> {{ customer.name }}</p>
                        <p class="flex items-center gap-2 text-muted-foreground"><Mail class="h-3.5 w-3.5" /> {{ customer.email }}</p>
                        <p v-if="customer.phone" class="flex items-center gap-2 text-muted-foreground"><Phone class="h-3.5 w-3.5" /> {{ customer.phone }}</p>
                    </div>

                    <!-- Numbers -->
                    <div class="grid grid-cols-3 gap-2 text-center">
                        <div class="rounded-lg bg-muted/60 py-2">
                            <Stamp class="mx-auto h-4 w-4 text-muted-foreground" />
                            <p class="font-black text-lg">{{ progress.total_stamps }}</p>
                            <p class="text-[10px] uppercase text-muted-foreground">Stamps</p>
                        </div>
                        <div class="rounded-lg bg-muted/60 py-2">
                            <History class="mx-auto h-4 w-4 text-muted-foreground" />
                            <p class="font-black text-lg">{{ progress.rewards_redeemed }}</p>
                            <p class="text-[10px] uppercase text-muted-foreground">Claimed</p>
                        </div>
                        <div class="rounded-lg py-2" :class="progress.rewards_available ? 'bg-green-500/15 ring-1 ring-green-500/40 text-green-600 dark:text-green-400' : 'bg-muted/60'">
                            <Gift class="mx-auto h-4 w-4" :class="progress.rewards_available ? 'text-current' : 'text-muted-foreground'" />
                            <p class="font-black text-lg">{{ progress.rewards_available }}</p>
                            <p class="text-[10px] uppercase text-muted-foreground">Available</p>
                        </div>
                    </div>

                    <template v-if="event.is_stamp_card">
                        <div v-if="card?.state === 'claimed'" class="rounded-lg border border-red-400/60 bg-red-500/10 p-3 text-sm text-red-500" role="alert">
                            <p class="font-bold">Card #{{ card.number }}'s reward was already claimed.</p>
                            <p class="mt-0.5 text-xs">{{ card.claimed_at }}<template v-if="card.claimed_by"> · by {{ card.claimed_by }}</template>. This QR can't be used again.</p>
                            <p v-if="progress.claimable_card" class="mt-2 text-xs font-semibold">Card #{{ progress.claimable_card }} is complete — ask the customer to refresh their stamp card for its new QR.</p>
                        </div>
                        <div v-else-if="card?.state === 'ready'" class="space-y-2">
                            <p class="text-sm text-center">
                                Card #{{ card.number }} complete — give <b>{{ event.reward_description || 'the reward' }}</b>, then mark it claimed.
                            </p>
                            <button
                                type="button"
                                :disabled="form.processing"
                                class="w-full rounded-lg bg-green-600 px-4 py-3.5 text-base font-black text-white shadow-sm flex items-center justify-center gap-2 hover:bg-green-700 disabled:opacity-60"
                                @click="markClaimed"
                            >
                                <CheckCircle2 class="h-5 w-5" />
                                {{ form.processing ? 'Saving…' : 'Mark reward as claimed' }}
                            </button>

                        </div>
                        <div v-else class="rounded-lg border border-amber-200 bg-amber-50 p-3 text-sm text-amber-800 dark:border-amber-800 dark:bg-amber-950/30 dark:text-amber-300">
                            Card #{{ card?.number }} isn't complete yet — {{ progress.next_card_stamps }} / {{ progress.stamps_required }} stamps.
                        </div>
                    </template>
                    <p v-else class="text-sm text-muted-foreground">This promo has no stamp-card reward.</p>

                    <!-- History -->
                    <div v-if="redemptions?.length" class="space-y-1.5">
                        <p class="text-xs font-bold uppercase tracking-wider text-muted-foreground">Previous rewards</p>
                        <div class="divide-y rounded-lg border text-sm">
                            <div v-for="r in redemptions ?? []" :key="r.card_number" class="flex justify-between gap-3 px-3 py-2">
                                <span>Card {{ r.card_number }} <span class="text-xs text-muted-foreground">· {{ r.cashier ?? '—' }}</span></span>
                                <span class="text-xs text-muted-foreground shrink-0">{{ r.redeemed_at }}</span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</template>
