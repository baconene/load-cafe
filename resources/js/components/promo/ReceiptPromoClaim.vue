<script setup lang="ts">
import { computed } from 'vue'
import { Link, router, useForm } from '@inertiajs/vue3'
import { promoAccent } from '@/lib/promoColor'
import { Stamp, Gift, CheckCircle2, AlertCircle, LogIn, UserPlus, Sparkles } from 'lucide-vue-next'

export interface ReceiptPromoEvent {
    id: number
    name: string
    reward_description: string | null
    stamps_required: number | null
    ends_at: string
    accent_color: string | null
    stamps: number
    claimed: boolean
    claimed_by_you: boolean
    claimed_count: number | null
}

export interface ReceiptPromo {
    token: string
    customer: { name: string; email: string } | null
    block_reason: string | null
    result: {
        claimed: { event: string; stamps: number }[]
        skipped: { event: string; reason: string }[]
        error: string | null
    } | null
    events: ReceiptPromoEvent[]
}

const props = defineProps<{ promo: ReceiptPromo }>()

const claimable = computed(() => props.promo.events.filter((e) => !e.claimed && e.stamps > 0))
const claimableStamps = computed(() => claimable.value.reduce((n, e) => n + e.stamps, 0))
const canClaim = computed(() => !props.promo.block_reason && claimable.value.length > 0)

const loginForm = useForm({
    email: '',
    password: '',
    remember: true,
    claim_token: props.promo.token,
})

const claiming = useForm({})

function submitLogin() {
    loginForm.post('/customer/login', {
        preserveScroll: true,
        onFinish: () => loginForm.reset('password'),
    })
}

function claim() {
    claiming.post(`/public/orders/${props.promo.token}/claim`, { preserveScroll: true })
}

function logout() {
    router.post('/customer/logout', { redirect: `/public/orders/${props.promo.token}` }, { preserveScroll: true })
}

const accent = (e: ReceiptPromoEvent) => promoAccent(e.accent_color)
const plural = (n: number, w: string) => `${n} ${w}${n === 1 ? '' : 's'}`
</script>

<template>
    <section
        v-if="promo.events.length || promo.result"
        class="rounded-xl border bg-card shadow-sm overflow-hidden"
        aria-labelledby="promo-heading"
    >
        <div class="p-4 border-b flex items-center gap-2">
            <Sparkles class="h-4 w-4 text-primary" />
            <h2 id="promo-heading" class="font-bold text-sm">Promos &amp; Events</h2>
        </div>

        <div class="p-4 space-y-4">
            <!-- Result of the last claim -->
            <div v-if="promo.result" class="space-y-2">
                <div
                    v-for="c in promo.result.claimed" :key="'c' + c.event"
                    class="flex items-start gap-2 rounded-lg border border-green-200 bg-green-50 p-3 text-sm text-green-800 dark:border-green-800 dark:bg-green-950/30 dark:text-green-300"
                >
                    <CheckCircle2 class="h-4 w-4 mt-0.5 shrink-0" />
                    <span><b>{{ plural(c.stamps, 'stamp') }}</b> added to {{ c.event }}!</span>
                </div>
                <div
                    v-for="s in promo.result.skipped" :key="'s' + s.event"
                    class="flex items-start gap-2 rounded-lg border border-amber-200 bg-amber-50 p-3 text-sm text-amber-800 dark:border-amber-800 dark:bg-amber-950/30 dark:text-amber-300"
                >
                    <AlertCircle class="h-4 w-4 mt-0.5 shrink-0" />
                    <span><b>{{ s.event }}:</b> {{ s.reason }}</span>
                </div>
                <div
                    v-if="promo.result.error"
                    class="flex items-start gap-2 rounded-lg border border-red-200 bg-red-50 p-3 text-sm text-red-700 dark:border-red-800 dark:bg-red-950/30 dark:text-red-300"
                >
                    <AlertCircle class="h-4 w-4 mt-0.5 shrink-0" />
                    <span>{{ promo.result.error }}</span>
                </div>
            </div>

            <!-- Events this receipt counts toward -->
            <div v-for="e in promo.events" :key="e.id" class="rounded-lg border p-3" :style="{ borderLeft: `4px solid ${accent(e)}` }">
                <div class="flex items-start justify-between gap-3">
                    <div class="min-w-0">
                        <p class="font-semibold">{{ e.name }}</p>
                        <p v-if="e.reward_description" class="text-xs text-muted-foreground mt-0.5 flex items-center gap-1">
                            <Gift class="h-3 w-3 shrink-0" />
                            {{ e.stamps_required }} stamps = {{ e.reward_description }}
                        </p>
                        <p class="text-xs text-muted-foreground mt-0.5">Promo ends {{ e.ends_at }}</p>
                    </div>
                    <div class="text-right shrink-0">
                        <p class="text-2xl font-black leading-none" :style="{ color: accent(e) }">
                            {{ e.claimed ? e.claimed_count : e.stamps }}
                        </p>
                        <p class="text-[10px] font-bold uppercase tracking-wider text-muted-foreground mt-1 flex items-center gap-0.5 justify-end">
                            <Stamp class="h-3 w-3" /> stamps
                        </p>
                    </div>
                </div>
                <p v-if="e.claimed_by_you" class="mt-2 text-xs font-semibold text-green-600 flex items-center gap-1">
                    <CheckCircle2 class="h-3.5 w-3.5" /> Claimed on your card
                </p>
                <p v-else-if="e.claimed" class="mt-2 text-xs font-semibold text-amber-600 flex items-center gap-1">
                    <AlertCircle class="h-3.5 w-3.5" /> This receipt was already claimed
                </p>
            </div>

            <p v-if="promo.block_reason && claimable.length" class="text-sm text-muted-foreground">
                {{ promo.block_reason }}
            </p>

            <!-- Signed in: one-tap claim -->
            <template v-if="promo.customer">
                <button
                    v-if="canClaim"
                    type="button"
                    :disabled="claiming.processing"
                    class="w-full rounded-lg bg-primary px-4 py-3 text-sm font-bold text-primary-foreground shadow-sm transition hover:opacity-90 disabled:opacity-60"
                    @click="claim"
                >
                    {{ claiming.processing ? 'Claiming…' : `Claim ${plural(claimableStamps, 'stamp')}` }}
                </button>
                <div class="flex items-center justify-between gap-2 text-xs text-muted-foreground">
                    <span class="truncate">Signed in as <b class="text-foreground">{{ promo.customer.name }}</b></span>
                    <span class="flex items-center gap-3 shrink-0">
                        <Link href="/customer" class="font-semibold text-primary hover:underline">My promo cards</Link>
                        <button type="button" class="hover:underline" @click="logout">Not you?</button>
                    </span>
                </div>
            </template>

            <!-- Guest: log in below to claim -->
            <form v-else-if="canClaim" class="space-y-3 border-t pt-4" @submit.prevent="submitLogin">
                <div>
                    <p class="font-semibold text-sm">Log in to claim {{ plural(claimableStamps, 'stamp') }}</p>
                    <p class="text-xs text-muted-foreground">Your stamps are saved to your customer account.</p>
                </div>
                <div class="space-y-1">
                    <label for="promo-email" class="text-xs font-medium">Email</label>
                    <input
                        id="promo-email" v-model="loginForm.email" type="email" required autocomplete="email"
                        class="w-full rounded-md border bg-background px-3 py-2 text-sm outline-none focus:ring-2 focus:ring-primary/40"
                    />
                </div>
                <div class="space-y-1">
                    <label for="promo-password" class="text-xs font-medium">Password</label>
                    <input
                        id="promo-password" v-model="loginForm.password" type="password" required autocomplete="current-password"
                        class="w-full rounded-md border bg-background px-3 py-2 text-sm outline-none focus:ring-2 focus:ring-primary/40"
                    />
                </div>
                <p v-if="loginForm.errors.email || loginForm.errors.password" class="text-xs text-red-600">
                    {{ loginForm.errors.email || loginForm.errors.password }}
                </p>
                <button
                    type="submit"
                    :disabled="loginForm.processing"
                    class="w-full rounded-lg bg-primary px-4 py-3 text-sm font-bold text-primary-foreground shadow-sm flex items-center justify-center gap-2 transition hover:opacity-90 disabled:opacity-60"
                >
                    <LogIn class="h-4 w-4" />
                    {{ loginForm.processing ? 'Logging in…' : 'Log in & claim stamps' }}
                </button>
                <Link
                    :href="`/customer/register?claim=${promo.token}`"
                    class="w-full rounded-lg border px-4 py-2.5 text-sm font-semibold flex items-center justify-center gap-2 hover:bg-muted"
                >
                    <UserPlus class="h-4 w-4" /> New here? Create an account
                </Link>
            </form>
        </div>
    </section>
</template>
