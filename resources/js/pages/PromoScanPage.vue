<script setup lang="ts">
import { Head } from '@inertiajs/vue3'
import { nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import jsQR from 'jsqr'
import api from '@/utils/api'
import { promoAccent } from '@/lib/promoColor'
import RewardForm, { type RewardValue } from '@/components/promo/RewardForm.vue'
import type { PickerProduct } from '@/components/promo/ProductPicker.vue'
import {
    ScanLine, Camera, CameraOff, Keyboard, Gift, CheckCircle2, AlertCircle, User, Mail, Phone,
    Stamp, History, RotateCcw, Loader2, ImageUp,
} from 'lucide-vue-next'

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
interface RewardDetails {
    items: { product_id: number | null; name: string; quantity: number; unit_price: number }[]; cash: number; summary: string; notes: string | null
    order: { id: number; subtotal: number; discount: number; total: number; payment_status: string } | null
}
interface Card {
    code: string
    card: { number: number; state: 'ready' | 'claimed' | 'not_ready'; claimed_at: string | null; claimed_by: string | null; reward: RewardDetails | null }
    event: {
        id: number; name: string; reward_description: string | null; accent_color: string | null; status: string; is_stamp_card: boolean
        reward_products: { id: number; name: string; price: number }[]; reward_cash_amount: number | null
        reward_discount_percent: number; reward_discount_cap: number | null
    }
    customer: { name: string; email: string; phone: string | null }
    progress: Progress
    redemptions: { card_number: number; cashier: string | null; redeemed_at: string; reward: RewardDetails }[]
}

defineProps<{ products: PickerProduct[] }>()

type Phase = 'scanning' | 'looking' | 'card' | 'approving' | 'done'

const phase = ref<Phase>('scanning')
const card = ref<Card | null>(null)
const error = ref<string | null>(null)
const approvedMessage = ref<string | null>(null)
const manualCode = ref('')
const showManual = ref(false)

// What the cashier is giving for this card (pre-filled from the promo's defaults)
const reward = ref<RewardValue>({ items: [], cash_amount: null, notes: '', order_type: 'dine_in' })
const approvedOrder = ref<RewardDetails['order']>(null)
const rewardError = ref<string | null>(null)
watch(reward, () => (rewardError.value = null), { deep: true })
function prefillReward(c: Card) {
    reward.value = {
        items: c.event.reward_products.map((p) => ({ product_id: p.id, quantity: 1 })),
        cash_amount: c.event.reward_cash_amount,
        notes: '',
        order_type: 'dine_in',
    }
    rewardError.value = null
}

// ── Camera ──────────────────────────────────────────────────────────────────
const video = ref<HTMLVideoElement | null>(null)
const canvas = document.createElement('canvas')
const ctx = canvas.getContext('2d', { willReadFrequently: true })
let stream: MediaStream | null = null
let raf = 0
let lastScan = 0
const cameraState = ref<'idle' | 'starting' | 'on' | 'blocked' | 'unsupported'>('idle')

// Native detector where the browser has one (Chrome/Android), jsQR everywhere else.
const Detector = (window as any).BarcodeDetector
let detector: any = null

async function startCamera() {
    error.value = null
    if (!navigator.mediaDevices?.getUserMedia) {
        cameraState.value = 'unsupported'
        showManual.value = true
        return
    }
    cameraState.value = 'starting'
    try {
        stream = await navigator.mediaDevices.getUserMedia({
            video: { facingMode: { ideal: 'environment' }, width: { ideal: 1280 }, height: { ideal: 720 } },
            audio: false,
        })
        await nextTick()
        if (!video.value) return
        video.value.srcObject = stream
        await video.value.play()
        cameraState.value = 'on'
        if (Detector && !detector) {
            try {
                const formats: string[] = await Detector.getSupportedFormats?.() ?? []
                if (formats.includes('qr_code')) detector = new Detector({ formats: ['qr_code'] })
            } catch { detector = null }
        }
        loop()
    } catch (e: any) {
        cameraState.value = e?.name === 'NotAllowedError' ? 'blocked' : 'unsupported'
        showManual.value = true
    }
}

function stopCamera() {
    cancelAnimationFrame(raf)
    stream?.getTracks().forEach((t) => t.stop())
    stream = null
    if (cameraState.value === 'on' || cameraState.value === 'starting') cameraState.value = 'idle'
}

function loop() {
    raf = requestAnimationFrame(async (t) => {
        if (phase.value !== 'scanning' || !video.value || cameraState.value !== 'on') return
        if (t - lastScan > 160 && video.value.readyState >= 2) {
            lastScan = t
            const text = await decodeFrame(video.value)
            if (text) {
                navigator.vibrate?.(60)
                await lookup(text)
                return
            }
        }
        loop()
    })
}

async function decodeFrame(v: HTMLVideoElement): Promise<string | null> {
    if (detector) {
        try {
            const found = await detector.detect(v)
            if (found?.[0]?.rawValue) return found[0].rawValue
        } catch { detector = null }
    }
    if (!ctx || !v.videoWidth) return null
    const scale = Math.min(1, 640 / v.videoWidth)
    canvas.width = Math.round(v.videoWidth * scale)
    canvas.height = Math.round(v.videoHeight * scale)
    ctx.drawImage(v, 0, 0, canvas.width, canvas.height)
    const img = ctx.getImageData(0, 0, canvas.width, canvas.height)
    return jsQR(img.data, img.width, img.height, { inversionAttempts: 'dontInvert' })?.data ?? null
}

// ── Lookup / approve ────────────────────────────────────────────────────────
async function lookup(code: string) {
    phase.value = 'looking'
    error.value = null
    try {
        const res = await api.post('/promos/redeem/lookup', { code })
        card.value = res.data.data
        if (card.value) prefillReward(card.value)
        phase.value = 'card'
        stopCamera()
    } catch (e: any) {
        error.value = e.response?.data?.message ?? 'Could not read that code. Try again.'
        phase.value = 'scanning'
        if (cameraState.value === 'on') setTimeout(loop, 1200) // pause, then keep scanning
    }
}

function submitManual() {
    if (manualCode.value.trim()) lookup(manualCode.value.trim())
}

// ── Upload a photo / screenshot of the QR ───────────────────────────────────
const fileInput = ref<HTMLInputElement | null>(null)
const reading = ref(false)

async function onPhoto(e: Event) {
    const input = e.target as HTMLInputElement
    const file = input.files?.[0]
    input.value = '' // allow picking the same file again
    if (!file) return
    reading.value = true
    error.value = null
    try {
        const text = await decodeImageFile(file)
        if (text) {
            await lookup(text)
        } else {
            error.value = 'No QR code found in that photo. Make sure the whole QR is in the picture and not blurry, or type the code.'
        }
    } catch {
        error.value = 'Could not open that image. Try another photo or type the code.'
    } finally {
        reading.value = false
    }
}

/** Reads a QR from a photo: tries the native detector, then jsQR at a few sizes. */
async function decodeImageFile(file: File): Promise<string | null> {
    const bitmap = await createImageBitmap(file, { imageOrientation: 'from-image' } as ImageBitmapOptions)
    try {
        if (detector) {
            try {
                const found = await detector.detect(bitmap)
                if (found?.[0]?.rawValue) return found[0].rawValue
            } catch { /* fall back to jsQR */ }
        }
        const c = document.createElement('canvas')
        const g = c.getContext('2d', { willReadFrequently: true })
        if (!g) return null
        // Big photos are slow and small QRs get lost when shrunk too far, so try a few sizes.
        for (const max of [1600, 1000, 700, 450]) {
            const scale = Math.min(1, max / Math.max(bitmap.width, bitmap.height))
            c.width = Math.max(1, Math.round(bitmap.width * scale))
            c.height = Math.max(1, Math.round(bitmap.height * scale))
            g.fillStyle = '#fff'
            g.fillRect(0, 0, c.width, c.height) // transparent PNGs → white background
            g.drawImage(bitmap, 0, 0, c.width, c.height)
            const img = g.getImageData(0, 0, c.width, c.height)
            const hit = jsQR(img.data, img.width, img.height, { inversionAttempts: 'attemptBoth' })
            if (hit?.data) return hit.data
        }
        return null
    } finally {
        bitmap.close?.()
    }
}

async function approve() {
    if (!card.value) return
    phase.value = 'approving'
    error.value = null
    rewardError.value = null
    try {
        const res = await api.post('/promos/redeem/approve', {
            code: card.value.code,
            items: reward.value.items,
            cash_amount: reward.value.cash_amount,
            notes: reward.value.notes || null,
            order_type: reward.value.order_type,
        })
        card.value = res.data.data
        approvedOrder.value = card.value?.card.reward?.order ?? null
        approvedMessage.value = card.value?.card.reward?.summary || card.value?.event.reward_description || 'the reward'
        phase.value = 'done'
        navigator.vibrate?.([40, 60, 40])
    } catch (e: any) {
        const errs = e.response?.data?.errors
        if (e.response?.status === 422 && errs) {
            rewardError.value = errs.reward?.[0] ?? Object.values(errs).flat()[0] as string
        } else {
            if (e.response?.data?.data) card.value = e.response.data.data
            error.value = e.response?.data?.message ?? 'Could not approve. Try again.'
        }
        phase.value = 'card'
    }
}

function scanNext() {
    card.value = null
    error.value = null
    approvedMessage.value = null
    approvedOrder.value = null
    manualCode.value = ''
    phase.value = 'scanning'
    startCamera()
}

onMounted(startCamera)
onBeforeUnmount(stopCamera)

const accent = () => promoAccent(card.value?.event.accent_color)
</script>

<template>
    <Head title="Scan reward" />

    <div class="p-4 md:p-6 flex justify-center">
        <div class="w-full max-w-md space-y-4">
            <div>
                <h1 class="text-2xl font-black flex items-center gap-2"><ScanLine class="h-6 w-6 text-primary" /> Scan reward</h1>
                <p class="text-sm text-muted-foreground">Scan the QR on the customer's completed stamp card — or upload a photo of it — then approve the reward.</p>
            </div>

            <!-- ── Scanner ── -->
            <template v-if="phase === 'scanning' || phase === 'looking'">
                <div class="relative aspect-square overflow-hidden rounded-2xl bg-black shadow-xl ring-1 ring-black/10">
                    <video ref="video" class="h-full w-full object-cover" playsinline muted autoplay />

                    <!-- Frame -->
                    <div v-if="cameraState === 'on'" class="pointer-events-none absolute inset-0 grid place-items-center">
                        <div class="sc-frame">
                            <span class="sc-corner tl" /><span class="sc-corner tr" /><span class="sc-corner bl" /><span class="sc-corner br" />
                            <span class="sc-laser" />
                        </div>
                    </div>

                    <div v-if="phase === 'looking'" class="absolute inset-0 grid place-items-center bg-black/60 text-white">
                        <p class="flex items-center gap-2 font-semibold"><Loader2 class="h-5 w-5 animate-spin" /> Checking card…</p>
                    </div>

                    <div v-if="cameraState !== 'on'" class="absolute inset-0 grid place-items-center p-6 text-center text-white">
                        <div class="space-y-3">
                            <template v-if="cameraState === 'starting'">
                                <Loader2 class="mx-auto h-8 w-8 animate-spin" />
                                <p class="text-sm">Starting camera…</p>
                            </template>
                            <template v-else-if="cameraState === 'blocked'">
                                <CameraOff class="mx-auto h-9 w-9 text-amber-300" />
                                <p class="font-semibold">Camera access is blocked</p>
                                <p class="text-xs text-white/70">Allow camera for this site in your browser settings, or upload a photo / type the code below.</p>
                            </template>
                            <template v-else-if="cameraState === 'unsupported'">
                                <CameraOff class="mx-auto h-9 w-9 text-amber-300" />
                                <p class="font-semibold">No camera available</p>
                                <p class="text-xs text-white/70">Upload a photo of the customer's QR, or type the code under it.</p>
                            </template>
                            <button v-if="cameraState !== 'starting'" type="button"
                                class="inline-flex items-center gap-2 rounded-lg bg-white px-4 py-2 text-sm font-bold text-black hover:bg-white/90"
                                @click="startCamera">
                                <Camera class="h-4 w-4" /> {{ cameraState === 'idle' ? 'Start camera' : 'Try again' }}
                            </button>
                        </div>
                    </div>
                </div>

                <div v-if="error" class="flex items-start gap-2 rounded-xl border border-red-200 bg-red-50 p-3 text-sm text-red-700 dark:border-red-800 dark:bg-red-950/30 dark:text-red-300" role="alert">
                    <AlertCircle class="h-4 w-4 mt-0.5 shrink-0" /> {{ error }}
                </div>

                <!-- Other ways in: upload a photo, or type the code -->
                <input ref="fileInput" type="file" accept="image/*" class="sr-only" aria-label="Upload a photo of the QR code" @change="onPhoto" />
                <div class="grid grid-cols-2 gap-2">
                    <button type="button" :disabled="reading || phase === 'looking'"
                        class="flex items-center justify-center gap-2 rounded-lg border px-3 py-2.5 text-sm font-semibold hover:bg-muted disabled:opacity-60"
                        @click="fileInput?.click()">
                        <Loader2 v-if="reading" class="h-4 w-4 animate-spin" />
                        <ImageUp v-else class="h-4 w-4" />
                        {{ reading ? 'Reading…' : 'Upload photo' }}
                    </button>
                    <button type="button"
                        class="flex items-center justify-center gap-2 rounded-lg border px-3 py-2.5 text-sm font-semibold hover:bg-muted"
                        :class="showManual && 'bg-muted'"
                        @click="showManual = !showManual">
                        <Keyboard class="h-4 w-4" /> Type code
                    </button>
                </div>
                <form v-if="showManual" class="rounded-xl border bg-card p-4 shadow-sm space-y-2" @submit.prevent="submitManual">
                    <label for="code" class="text-xs font-semibold text-muted-foreground">Code under the customer's QR</label>
                    <div class="flex gap-2">
                        <input id="code" v-model="manualCode" placeholder="e.g. 1-7-K3P9QX2M" autocomplete="off" autocapitalize="characters"
                            class="min-w-0 flex-1 rounded-lg border bg-background px-3 py-2 font-mono text-sm uppercase tracking-wider outline-none focus:ring-2 focus:ring-primary/40" />
                        <button type="submit" :disabled="phase === 'looking'" class="rounded-lg bg-primary px-4 py-2 text-sm font-bold text-primary-foreground disabled:opacity-60">Check</button>
                    </div>
                </form>
            </template>

            <!-- ── Customer card ── -->
            <template v-else-if="card">
                <div v-if="phase === 'done'" class="sc-done" role="status">
                    <CheckCircle2 class="h-12 w-12" />
                    <p class="text-xl font-black">Card #{{ card.card.number }} reward approved!</p>
                    <p class="text-sm">Hand over: <b>{{ approvedMessage }}</b></p>
                    <a v-if="approvedOrder" :href="`/orders/${approvedOrder.id}`" class="mt-1 inline-flex items-center gap-1.5 rounded-full bg-white/60 px-3 py-1 text-xs font-bold text-green-900 hover:bg-white">
                        Order #{{ approvedOrder.id }} · {{ approvedOrder.total > 0 ? `customer pays ₱${approvedOrder.total.toFixed(2)} — collect in POS` : 'free · paid' }}
                    </a>
                    <p class="text-xs opacity-80">This QR is now used up.</p>
                </div>

                <div class="overflow-hidden rounded-2xl border bg-card shadow-lg">
                    <div class="p-4 text-white" :style="{ background: `linear-gradient(135deg, ${accent()}, ${accent()}cc)` }">
                        <div class="flex items-center justify-between gap-2">
                            <p class="text-[11px] font-bold uppercase tracking-wider opacity-90">Stamp card</p>
                            <span class="rounded-full bg-white/25 px-2.5 py-0.5 text-xs font-black">Card #{{ card.card.number }}</span>
                        </div>
                        <p class="text-xl font-black leading-tight">{{ card.event.name }}</p>
                    </div>
                    <div class="p-4 space-y-4">
                        <div class="space-y-1 text-sm">
                            <p class="flex items-center gap-2 text-base font-bold"><User class="h-4 w-4 text-muted-foreground" /> {{ card.customer.name }}</p>
                            <p class="flex items-center gap-2 text-muted-foreground"><Mail class="h-3.5 w-3.5" /> {{ card.customer.email }}</p>
                            <p v-if="card.customer.phone" class="flex items-center gap-2 text-muted-foreground"><Phone class="h-3.5 w-3.5" /> {{ card.customer.phone }}</p>
                        </div>

                        <div class="grid grid-cols-3 gap-2 text-center">
                            <div class="rounded-xl bg-muted/60 py-2"><Stamp class="mx-auto h-4 w-4 text-muted-foreground" /><p class="text-lg font-black">{{ card.progress.total_stamps }}</p><p class="text-[10px] uppercase text-muted-foreground">Stamps</p></div>
                            <div class="rounded-xl bg-muted/60 py-2"><History class="mx-auto h-4 w-4 text-muted-foreground" /><p class="text-lg font-black">{{ card.progress.rewards_redeemed }}</p><p class="text-[10px] uppercase text-muted-foreground">Claimed</p></div>
                            <div class="rounded-xl py-2" :class="card.progress.rewards_available ? 'bg-green-500/15 ring-1 ring-green-500/40 text-green-600 dark:text-green-400' : 'bg-muted/60'">
                                <Gift class="mx-auto h-4 w-4" :class="card.progress.rewards_available ? 'text-current' : 'text-muted-foreground'" />
                                <p class="text-lg font-black">{{ card.progress.rewards_available }}</p><p class="text-[10px] uppercase text-muted-foreground">Available</p>
                            </div>
                        </div>

                        <div v-if="error" class="flex items-start gap-2 rounded-xl border border-red-200 bg-red-50 p-3 text-sm text-red-700 dark:border-red-800 dark:bg-red-950/30 dark:text-red-300" role="alert">
                            <AlertCircle class="h-4 w-4 mt-0.5 shrink-0" /> {{ error }}
                        </div>

                        <template v-if="phase !== 'done'">
                            <!-- This card's QR was already used -->
                            <div v-if="card.card.state === 'claimed'" class="rounded-xl border border-red-400/60 bg-red-500/10 p-3 text-sm text-red-500" role="alert">
                                <p class="font-bold">Card #{{ card.card.number }}'s reward was already claimed.</p>
                                <p v-if="card.card.reward" class="mt-1 text-xs">Given: <b>{{ card.card.reward.summary }}</b></p>
                                <p class="mt-0.5 text-xs">
                                    {{ card.card.claimed_at }}<template v-if="card.card.claimed_by"> · by {{ card.card.claimed_by }}</template>. This QR can't be used again.
                                </p>
                                <p v-if="card.progress.claimable_card" class="mt-2 text-xs font-semibold">
                                    Card #{{ card.progress.claimable_card }} is complete — ask the customer to refresh their stamp card for its new QR.
                                </p>
                            </div>
                            <div v-else-if="card.card.state === 'ready'" class="space-y-3">
                                <p class="text-center text-sm">Card #{{ card.card.number }} complete<template v-if="card.event.reward_description"> — <b>{{ card.event.reward_description }}</b></template>.</p>
                                <RewardForm v-model="reward" :products="products" :error="rewardError"
                                    :discount-percent="card.event.reward_discount_percent" :discount-cap="card.event.reward_discount_cap" />
                                <button type="button" :disabled="phase === 'approving'"
                                    class="flex w-full items-center justify-center gap-2 rounded-xl bg-green-600 px-4 py-4 text-lg font-black text-white shadow-lg shadow-green-600/30 transition hover:bg-green-700 active:scale-[0.99] disabled:opacity-60"
                                    @click="approve">
                                    <Loader2 v-if="phase === 'approving'" class="h-5 w-5 animate-spin" />
                                    <CheckCircle2 v-else class="h-5 w-5" />
                                    {{ phase === 'approving' ? 'Approving…' : 'Approve reward' }}
                                </button>
                                <p v-if="card.progress.rewards_available > 1" class="text-center text-xs text-muted-foreground">{{ card.progress.rewards_available - 1 }} more full card{{ card.progress.rewards_available > 2 ? 's' : '' }} after this — each has its own QR.</p>
                            </div>
                            <div v-else class="rounded-xl border border-amber-300/60 bg-amber-500/10 p-3 text-sm text-amber-800 dark:text-amber-300">
                                Card #{{ card.card.number }} isn't complete yet — {{ card.progress.next_card_stamps }} / {{ card.progress.stamps_required }} stamps.
                            </div>
                        </template>

                        <div v-if="card.redemptions.length" class="space-y-1.5">
                            <p class="text-xs font-bold uppercase tracking-wider text-muted-foreground">Previous rewards</p>
                            <div class="divide-y rounded-lg border text-sm">
                                <div v-for="r in card.redemptions" :key="r.card_number" class="px-3 py-2">
                                    <div class="flex justify-between gap-3">
                                        <span class="font-semibold">Card {{ r.card_number }} <span class="text-xs font-normal text-muted-foreground">· {{ r.cashier ?? '—' }}</span></span>
                                        <span class="text-xs text-muted-foreground shrink-0">{{ r.redeemed_at }}</span>
                                    </div>
                                    <p class="mt-0.5 text-xs text-muted-foreground">
                                        {{ r.reward.summary }}
                                        <a v-if="r.reward.order" :href="`/orders/${r.reward.order.id}`" class="ml-1 font-semibold text-primary hover:underline">Order #{{ r.reward.order.id }}</a>
                                    </p>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <button type="button" class="flex w-full items-center justify-center gap-2 rounded-xl border px-4 py-3 text-sm font-bold hover:bg-muted" @click="scanNext">
                    <RotateCcw class="h-4 w-4" /> Scan next customer
                </button>
            </template>
        </div>
    </div>
</template>

<style scoped>
.sc-frame { position: relative; width: 66%; aspect-ratio: 1; border-radius: 18px; box-shadow: 0 0 0 9999px rgba(0, 0, 0, 0.45); }
.sc-corner { position: absolute; width: 28px; height: 28px; border-color: #cf9a65; border-style: solid; border-width: 0; }
.sc-corner.tl { left: 0; top: 0; border-top-width: 4px; border-left-width: 4px; border-top-left-radius: 18px; }
.sc-corner.tr { right: 0; top: 0; border-top-width: 4px; border-right-width: 4px; border-top-right-radius: 18px; }
.sc-corner.bl { left: 0; bottom: 0; border-bottom-width: 4px; border-left-width: 4px; border-bottom-left-radius: 18px; }
.sc-corner.br { right: 0; bottom: 0; border-bottom-width: 4px; border-right-width: 4px; border-bottom-right-radius: 18px; }
.sc-laser {
    position: absolute; left: 8%; right: 8%; height: 2px; border-radius: 2px; top: 10%;
    background: linear-gradient(90deg, transparent, #edc6a0, transparent); box-shadow: 0 0 12px #cf9a65;
    animation: sc-sweep 2s ease-in-out infinite alternate;
}
@keyframes sc-sweep { to { top: 90%; } }
.sc-done {
    display: grid; justify-items: center; gap: 4px; text-align: center; border-radius: 18px; padding: 20px;
    color: #14532d; background: linear-gradient(135deg, #dcfce7, #bbf7d0); box-shadow: 0 12px 28px -10px rgba(22, 101, 52, 0.5);
    animation: sc-pop 0.45s cubic-bezier(0.3, 1.6, 0.5, 1) both;
}
@keyframes sc-pop { from { opacity: 0; transform: scale(0.9); } to { opacity: 1; transform: none; } }
</style>
