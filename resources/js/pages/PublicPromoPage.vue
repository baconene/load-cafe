<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3'
import { computed, onBeforeUnmount, onMounted, ref } from 'vue'
import {
    UserPlus, Coffee, QrCode, Hand, Stamp, Gift, ChevronLeft, ChevronRight, Check, CalendarDays, Info, User,
    Ban, ShieldCheck, Clock, Layers, ScanLine, ChevronDown, Share2, LogIn, ArrowRight, Sparkles, Receipt,
} from 'lucide-vue-next'
import CustomerShell from '@/components/promo/CustomerShell.vue'
import { promoAccent, onAccent, alpha } from '@/lib/promoColor'

interface Promo {
    name: string; slug: string; type: 'stamp_card' | 'discount' | 'event'
    description: string | null; terms: string | null; accent_color: string | null; status: string
    starts_at: string; ends_at: string; starts_at_iso: string; ends_at_iso: string; claim_deadline: string
    stamps_required: number | null; reward_description: string | null; max_stamps_per_order: number | null
    categories: string[]; reward_products: string[]; reward_cash: number | null; coverage: string
}
const props = defineProps<{
    promo: Promo
    mechanics: { icon: string; title: string; text: string }[]
    faqs: { q: string; a: string }[]
    customer: { name: string } | null
}>()

const acc = promoAccent(props.promo.accent_color)
const vars = { '--acc': acc, '--acc-ink': onAccent(acc), '--acc-soft': alpha(acc, 0.16), '--acc-glow': alpha(acc, 0.45) }
const isStamp = computed(() => props.promo.type === 'stamp_card')
const need = computed(() => props.promo.stamps_required ?? 10)

// ── Countdown ───────────────────────────────────────────────────────────────
const timeLabel = computed(() => {
    const now = Date.now()
    const s = new Date(props.promo.starts_at_iso).getTime()
    const e = new Date(props.promo.ends_at_iso).getTime()
    const d = (ms: number) => Math.max(1, Math.ceil(ms / 86_400_000))
    if (now < s) return `Starts in ${d(s - now)} day${d(s - now) === 1 ? '' : 's'}`
    if (now <= e) return d(e - now) <= 1 ? 'Last day!' : `${d(e - now)} days left`
    return props.promo.status === 'claim_window' ? `Claim until ${props.promo.claim_deadline}` : 'Promo ended'
})
const statusNote = computed(() => ({
    upcoming: 'This promo hasn\'t started yet — you can sign up now so you\'re ready.',
    claim_window: `The promo period is over, but you can still claim receipts until ${props.promo.claim_deadline}.`,
    ended: 'This promo has ended. Follow us for the next one!',
}[props.promo.status] ?? null))

// ── How it works (interactive steps) ────────────────────────────────────────
const steps = computed(() => isStamp.value
    ? [
        { icon: UserPlus, title: 'Create your free account', text: 'Sign up with your name, email and a password. You only do this once.' },
        { icon: Coffee, title: 'Order at the counter', text: props.promo.categories.length
            ? `Every ${props.promo.categories.join(', ')} item you buy = 1 stamp.`
            : 'Every item you buy = 1 stamp. 2 lattes and a cake = 3 stamps.' },
        { icon: QrCode, title: 'Scan the QR on your receipt', text: 'Open your phone camera and point it at the QR code on your receipt.' },
        { icon: Hand, title: 'Log in & tap "Claim"', text: 'Your stamps are added instantly. Each receipt can be claimed once.' },
        { icon: Stamp, title: `Fill your card — ${need.value} stamps`, text: 'Watch your card fill up in "My promo cards". Extra stamps roll over to your next card.' },
        { icon: Gift, title: 'Show your reward QR', text: `Your reward QR appears when the card is full. Show it to the cashier for ${props.promo.reward_description || 'your reward'}.` },
    ]
    : [
        { icon: UserPlus, title: 'Create your free account', text: 'Sign up with your name, email and a password.' },
        { icon: Sparkles, title: 'Enjoy the promo', text: props.promo.description || 'Visit us during the promo period.' },
    ])
const step = ref(0)
const go = (i: number) => (step.value = Math.max(0, Math.min(steps.value.length - 1, i)))
const next = () => go(step.value + 1)
const prev = () => go(step.value - 1)
let touchX = 0
const onTouchStart = (e: TouchEvent) => (touchX = e.touches[0].clientX)
const onTouchEnd = (e: TouchEvent) => {
    const dx = e.changedTouches[0].clientX - touchX
    if (Math.abs(dx) > 40) (dx < 0 ? next : prev)()
}
function onKey(e: KeyboardEvent) {
    const tag = (e.target as HTMLElement)?.tagName
    if (tag === 'INPUT' || tag === 'TEXTAREA') return
    if (e.key === 'ArrowRight') next()
    if (e.key === 'ArrowLeft') prev()
}
onMounted(() => window.addEventListener('keydown', onKey))
onBeforeUnmount(() => window.removeEventListener('keydown', onKey))

// Demo stamp card in the scenes
const demoFilled = computed(() => [0, 0, 0, Math.min(3, need.value), need.value, need.value][step.value] ?? 0)

// ── Mechanics checklist ─────────────────────────────────────────────────────
const read = ref<Record<number, boolean>>({})
const readCount = computed(() => props.mechanics.filter((_, i) => read.value[i]).length)
const allRead = computed(() => readCount.value === props.mechanics.length)
const toggleRead = (i: number) => (read.value[i] = !read.value[i])
const markAll = () => props.mechanics.forEach((_, i) => (read.value[i] = true))
const icons: Record<string, unknown> = {
    calendar: CalendarDays, info: Info, user: User, coffee: Coffee, limit: Ban, qr: QrCode,
    shield: ShieldCheck, clock: Clock, gift: Gift, layers: Layers, scan: ScanLine,
}

const openFaq = ref<number | null>(null)
const showTerms = ref(false)

// ── Share ───────────────────────────────────────────────────────────────────
const shared = ref(false)
async function share() {
    const url = window.location.href
    try {
        if (navigator.share) await navigator.share({ title: props.promo.name, text: `Join ${props.promo.name}!`, url })
        else {
            await navigator.clipboard.writeText(url)
            shared.value = true
            setTimeout(() => (shared.value = false), 2000)
        }
    } catch { /* cancelled */ }
}

const confetti = Array.from({ length: 18 }, (_, i) => ({
    x: Math.round(Math.cos((i / 18) * Math.PI * 2) * (70 + (i % 3) * 20)),
    y: Math.round(Math.sin((i / 18) * Math.PI * 2) * (50 + (i % 4) * 14)) - 20,
    r: (i * 61) % 360, c: ['#cf9a65', '#edc6a0', '#fff9ed', '#7fc89a'][i % 4], d: (i % 5) * 30,
}))
</script>

<template>
    <Head :title="`${promo.name} — how to join`" />

    <CustomerShell wide>
        <template #header-action>
            <button type="button" class="pp-share" :aria-label="shared ? 'Link copied' : 'Share this promo'" @click="share">
                <Check v-if="shared" class="h-4 w-4" /><Share2 v-else class="h-4 w-4" />
                <span class="text-xs font-bold">{{ shared ? 'Copied' : 'Share' }}</span>
            </button>
        </template>

        <div :style="vars" class="space-y-6 pb-24">
            <!-- Hero -->
            <section class="pp-hero lc-rise">
                <div class="pp-beans" aria-hidden="true" />
                <div class="relative flex items-center justify-between gap-2">
                    <span class="text-[10px] font-extrabold uppercase tracking-[0.22em] opacity-90">
                        {{ isStamp ? 'Stamp card promo' : promo.type === 'discount' ? 'Promo' : 'Event' }}
                    </span>
                    <span class="pp-chip"><Clock class="h-3 w-3" /> {{ timeLabel }}</span>
                </div>
                <h1 class="lc-serif relative mt-3 text-4xl sm:text-5xl">{{ promo.name }}</h1>
                <p class="relative mt-1 text-xs font-medium opacity-85">{{ promo.starts_at }} – {{ promo.ends_at }}</p>

                <div v-if="isStamp" class="pp-headline relative">
                    <div class="pp-big">{{ need }}</div>
                    <div class="min-w-0">
                        <p class="text-[10px] font-black uppercase tracking-[0.2em] opacity-80">stamps =</p>
                        <p class="lc-serif text-2xl leading-tight">{{ promo.reward_description || 'a reward' }}</p>
                        <p class="text-xs opacity-85">{{ promo.coverage }}</p>
                    </div>
                </div>
                <p v-if="promo.description" class="relative mt-4 text-sm leading-relaxed opacity-95">{{ promo.description }}</p>
            </section>

            <p v-if="statusNote" class="flex items-start gap-2 rounded-2xl border border-[var(--border)] bg-[rgba(207,154,101,0.1)] p-3 text-sm text-[#f0d9bd]">
                <Info class="mt-0.5 h-4 w-4 shrink-0" /> {{ statusNote }}
            </p>

            <!-- How it works -->
            <section class="lc-rise" style="animation-delay: 80ms" aria-labelledby="how-heading">
                <div class="flex items-end justify-between">
                    <h2 id="how-heading" class="lc-serif text-3xl">How it works</h2>
                    <span class="text-xs font-bold text-[var(--muted-foreground)]">Step {{ step + 1 }} of {{ steps.length }}</span>
                </div>
                <div class="pp-progress mt-3" aria-hidden="true"><div :style="{ width: `${((step + 1) / steps.length) * 100}%` }" /></div>

                <div class="pp-stepper mt-4" @touchstart.passive="onTouchStart" @touchend="onTouchEnd">
                    <!-- Scene -->
                    <div class="pp-scene" aria-hidden="true">
                        <Transition name="pp-scene" mode="out-in">
                            <div :key="step" class="pp-scene-inner">
                                <!-- 1. Sign up -->
                                <div v-if="isStamp && step === 0 || !isStamp && step === 0" class="pp-phone">
                                    <p class="pp-phone-title">Create account</p>
                                    <div class="pp-field"><span>Name</span><i class="pp-type" style="--w: 70%" /></div>
                                    <div class="pp-field"><span>Email</span><i class="pp-type" style="--w: 85%; animation-delay: .5s" /></div>
                                    <div class="pp-field"><span>Password</span><i class="pp-type pp-dots" style="--w: 55%; animation-delay: 1s" /></div>
                                    <div class="pp-phone-btn">Sign up</div>
                                </div>
                                <!-- 2. Order -->
                                <div v-else-if="isStamp && step === 1" class="pp-receipt">
                                    <p class="text-center text-[10px] font-black tracking-[0.2em]">RECEIPT</p>
                                    <div v-for="(it, i) in ['Iced Latte', 'Iced Latte', 'Cheesecake']" :key="i" class="pp-rline" :style="{ animationDelay: `${i * 350}ms` }">
                                        <span>1× {{ it }}</span><b class="pp-plus">+1 <Stamp class="h-3 w-3" /></b>
                                    </div>
                                    <div class="mt-2 border-t border-dashed border-[#d9c6b0] pt-2 text-center text-xs font-black">= 3 stamps</div>
                                </div>
                                <!-- 3. Scan receipt QR -->
                                <div v-else-if="isStamp && step === 2" class="pp-scan">
                                    <div class="pp-receipt pp-receipt-sm">
                                        <QrCode class="mx-auto h-16 w-16" />
                                        <p class="text-center text-[9px] font-bold tracking-widest">SCAN FOR STAMPS</p>
                                    </div>
                                    <div class="pp-cam"><span class="pp-laser" /></div>
                                </div>
                                <!-- 4. Claim -->
                                <div v-else-if="isStamp && step === 3" class="pp-phone">
                                    <p class="pp-phone-title">This receipt earns 3 stamps</p>
                                    <div class="pp-phone-btn pp-tap">Claim 3 stamps</div>
                                    <div class="mt-3 flex justify-center gap-1.5">
                                        <span v-for="n in 3" :key="n" class="pp-mini" :style="{ animationDelay: `${600 + n * 180}ms` }"><Coffee class="h-3 w-3" /></span>
                                    </div>
                                    <p class="mt-2 text-center text-[11px] font-bold text-[#2f7a4a]">+3 stamps added!</p>
                                </div>
                                <!-- 5. Fill card -->
                                <div v-else-if="isStamp && step === 4" class="pp-card">
                                    <div class="grid grid-cols-5 gap-1.5">
                                        <span v-for="n in need" :key="n" :class="['pp-slot', n <= demoFilled && 'is-on']" :style="{ animationDelay: `${n * 90}ms` }">
                                            <Gift v-if="n === need" class="h-3 w-3" /><Coffee v-else-if="n <= demoFilled" class="h-3 w-3" />
                                        </span>
                                    </div>
                                    <p class="mt-2 text-center text-[11px] font-black text-[#2c2019]">{{ need }} / {{ need }} · Card complete!</p>
                                </div>
                                <!-- 6. Reward QR -->
                                <div v-else-if="isStamp && step === 5" class="pp-ticket">
                                    <p class="text-[9px] font-black tracking-[0.2em] text-[var(--lc-amber)]">REWARD READY</p>
                                    <div class="pp-qr"><QrCode class="h-20 w-20" /></div>
                                    <p class="pp-approved"><Check class="h-3 w-3" /> Approved by cashier</p>
                                </div>
                                <!-- Non-stamp promo -->
                                <div v-else class="pp-phone grid place-items-center">
                                    <Sparkles class="h-14 w-14 text-[var(--acc)]" />
                                    <p class="mt-2 text-center text-xs font-bold">{{ promo.name }}</p>
                                </div>
                            </div>
                        </Transition>
                    </div>

                    <!-- Copy -->
                    <Transition name="pp-copy" mode="out-in">
                        <div :key="step" class="pp-copy" aria-live="polite">
                            <span class="pp-step-icon"><component :is="steps[step].icon" class="h-5 w-5" /></span>
                            <p class="text-[10px] font-black uppercase tracking-[0.2em] text-[var(--lc-amber)]">Step {{ step + 1 }}</p>
                            <h3 class="lc-serif mt-1 text-2xl">{{ steps[step].title }}</h3>
                            <p class="mt-1.5 text-sm leading-relaxed text-[var(--muted-foreground)]">{{ steps[step].text }}</p>
                            <Link v-if="step === 0 && !customer" href="/customer/register" class="mt-3 inline-flex items-center gap-1.5 text-sm font-bold text-[var(--lc-amber)] hover:underline">
                                Create my account <ArrowRight class="h-4 w-4" />
                            </Link>
                        </div>
                    </Transition>

                    <!-- Controls -->
                    <div class="pp-controls">
                        <button type="button" class="pp-nav" :disabled="step === 0" aria-label="Previous step" @click="prev"><ChevronLeft class="h-5 w-5" /></button>
                        <div class="flex gap-1.5" role="tablist" aria-label="Steps">
                            <button v-for="(s, i) in steps" :key="i" type="button" role="tab" :aria-selected="i === step" :aria-label="`Step ${i + 1}: ${s.title}`"
                                :class="['pp-dot', i === step && 'is-on', i < step && 'is-done']" @click="go(i)" />
                        </div>
                        <button v-if="step < steps.length - 1" type="button" class="pp-nav is-primary" aria-label="Next step" @click="next"><ChevronRight class="h-5 w-5" /></button>
                        <button v-else type="button" class="pp-nav is-primary" aria-label="Back to first step" @click="go(0)"><Check class="h-5 w-5" /></button>
                    </div>
                </div>
            </section>

            <!-- Mechanics checklist -->
            <section class="lc-rise" style="animation-delay: 140ms" aria-labelledby="rules-heading">
                <div class="flex items-end justify-between gap-3">
                    <div>
                        <h2 id="rules-heading" class="lc-serif text-3xl">The mechanics</h2>
                        <p class="mt-1 text-xs text-[var(--muted-foreground)]">Tap each one once you've read it.</p>
                    </div>
                    <button v-if="!allRead" type="button" class="text-xs font-bold text-[var(--lc-amber)] hover:underline" @click="markAll">Mark all read</button>
                </div>
                <div class="mt-3 flex items-center gap-3">
                    <div class="pp-progress flex-1"><div :style="{ width: `${(readCount / mechanics.length) * 100}%` }" /></div>
                    <span class="text-xs font-black tabular-nums">{{ readCount }}/{{ mechanics.length }}</span>
                </div>

                <ol class="mt-4 space-y-2.5">
                    <li v-for="(m, i) in mechanics" :key="i">
                        <button type="button" :class="['pp-rule', read[i] && 'is-read']" :aria-pressed="!!read[i]" @click="toggleRead(i)">
                            <span class="pp-rule-icon"><component :is="icons[m.icon] ?? Info" class="h-4 w-4" /></span>
                            <span class="min-w-0 flex-1 text-left">
                                <span class="block font-bold">{{ m.title }}</span>
                                <span class="mt-0.5 block text-sm leading-relaxed text-[var(--muted-foreground)]">{{ m.text }}</span>
                            </span>
                            <span class="pp-check"><Check class="h-3.5 w-3.5" /></span>
                        </button>
                    </li>
                </ol>

                <Transition name="pp-pop">
                    <div v-if="allRead" class="pp-allset" role="status">
                        <span v-for="(p, i) in confetti" :key="i" class="pp-confetti"
                            :style="{ '--x': `${p.x}px`, '--y': `${p.y}px`, '--r': `${p.r}deg`, background: p.c, animationDelay: `${p.d}ms` }" />
                        <Sparkles class="h-6 w-6 shrink-0" />
                        <div class="min-w-0 flex-1">
                            <p class="font-black">You're all set!</p>
                            <p class="text-xs opacity-85">{{ customer ? 'Scan your next receipt to collect stamps.' : 'Create your free account and start collecting.' }}</p>
                        </div>
                        <Link :href="customer ? '/customer' : '/customer/register'" class="pp-allset-btn">{{ customer ? 'My card' : 'Join' }}</Link>
                    </div>
                </Transition>
            </section>

            <!-- FAQ -->
            <section v-if="faqs.length" class="lc-rise" style="animation-delay: 200ms" aria-labelledby="faq-heading">
                <h2 id="faq-heading" class="lc-serif text-3xl">Questions</h2>
                <div class="mt-3 space-y-2">
                    <div v-for="(f, i) in faqs" :key="i" class="pp-faq" :class="openFaq === i && 'is-open'">
                        <button type="button" class="flex w-full items-center justify-between gap-3 p-4 text-left font-bold" :aria-expanded="openFaq === i" @click="openFaq = openFaq === i ? null : i">
                            {{ f.q }} <ChevronDown class="h-4 w-4 shrink-0 transition-transform" :class="openFaq === i && 'rotate-180'" />
                        </button>
                        <div class="pp-collapse" :class="openFaq === i && 'is-open'">
                            <div class="overflow-hidden"><p class="px-4 pb-4 text-sm leading-relaxed text-[var(--muted-foreground)]">{{ f.a }}</p></div>
                        </div>
                    </div>
                </div>
            </section>

            <!-- Terms -->
            <section v-if="promo.terms" class="pp-faq" :class="showTerms && 'is-open'">
                <button type="button" class="flex w-full items-center justify-between gap-3 p-4 text-left font-bold" :aria-expanded="showTerms" @click="showTerms = !showTerms">
                    <span class="flex items-center gap-2"><Receipt class="h-4 w-4 text-[var(--lc-amber)]" /> Terms &amp; conditions</span>
                    <ChevronDown class="h-4 w-4 transition-transform" :class="showTerms && 'rotate-180'" />
                </button>
                <div class="pp-collapse" :class="showTerms && 'is-open'">
                    <div class="overflow-hidden"><p class="whitespace-pre-line px-4 pb-4 text-xs leading-relaxed text-[var(--muted-foreground)]">{{ promo.terms }}</p></div>
                </div>
            </section>
        </div>

        <!-- Sticky join bar -->
        <div class="pp-bar">
            <div class="mx-auto flex max-w-2xl items-center gap-2 px-4">
                <template v-if="customer">
                    <p class="min-w-0 flex-1 truncate text-xs text-[var(--muted-foreground)]">Hi <b class="text-[var(--foreground)]">{{ customer.name }}</b> — you're in.</p>
                    <Link href="/customer" class="lc-btn !w-auto px-5"><Stamp class="h-4 w-4" /> My stamp card</Link>
                </template>
                <template v-else>
                    <Link href="/signin" class="lc-btn-ghost !w-auto px-4 text-[var(--foreground)]"><LogIn class="h-4 w-4" /> Log in</Link>
                    <Link href="/customer/register" class="lc-btn flex-1"><UserPlus class="h-4 w-4" /> Join free</Link>
                </template>
            </div>
        </div>
    </CustomerShell>
</template>

<style scoped>
.pp-share {
    display: inline-flex; align-items: center; gap: 6px; padding: 8px 12px; border-radius: 9999px;
    color: #fff9ed; border: 1px solid rgba(255, 236, 214, 0.18); background: rgba(255, 236, 214, 0.05);
    transition: background 0.2s, border-color 0.2s;
}
.pp-share:hover { background: rgba(255, 236, 214, 0.1); border-color: var(--lc-amber); }

/* Hero */
.pp-hero {
    position: relative; overflow: hidden; border-radius: 26px; padding: 22px 20px; color: var(--acc-ink);
    background: radial-gradient(120% 140% at 100% 0%, rgba(255, 255, 255, 0.28), transparent 55%), linear-gradient(135deg, var(--acc), color-mix(in srgb, var(--acc) 68%, #19120f));
    box-shadow: var(--lc-shadow), 0 0 60px -20px var(--acc-glow);
}
.pp-beans {
    position: absolute; inset: -40%; opacity: 0.12; transform: rotate(-12deg);
    background-image: radial-gradient(ellipse 7px 10px at 50% 50%, currentColor 60%, transparent 62%); background-size: 34px 30px;
    -webkit-mask-image: linear-gradient(90deg, transparent 30%, #000); mask-image: linear-gradient(90deg, transparent 30%, #000);
}
.pp-chip { display: inline-flex; align-items: center; gap: 5px; border-radius: 9999px; padding: 4px 10px; font-size: 11px; font-weight: 800; background: rgba(255, 255, 255, 0.22); box-shadow: inset 0 0 0 1px rgba(255, 255, 255, 0.25); }
.pp-headline { display: flex; align-items: center; gap: 14px; margin-top: 18px; padding: 14px; border-radius: 18px; background: rgba(255, 255, 255, 0.16); box-shadow: inset 0 0 0 1px rgba(255, 255, 255, 0.22); }
.pp-big {
    display: grid; place-items: center; flex-shrink: 0; width: 64px; height: 64px; border-radius: 9999px;
    font-family: Georgia, serif; font-size: 30px; color: var(--acc); background: #fff9ed;
    box-shadow: 0 8px 18px -6px rgba(0, 0, 0, 0.45); transform: rotate(-8deg); animation: pp-thump 0.6s 0.4s cubic-bezier(0.3, 1.6, 0.5, 1) both;
}

/* Progress */
.pp-progress { height: 6px; border-radius: 9999px; background: rgba(255, 236, 214, 0.1); overflow: hidden; }
.pp-progress > div { height: 100%; border-radius: inherit; background: linear-gradient(90deg, #edc6a0, var(--lc-amber)); box-shadow: 0 0 12px rgba(207, 154, 101, 0.5); transition: width 0.45s cubic-bezier(0.2, 0.8, 0.2, 1); }

/* Stepper */
.pp-stepper {
    display: grid; gap: 16px; padding: 16px; border-radius: 24px; touch-action: pan-y;
    background: linear-gradient(180deg, #2a1e16, #1f1611); border: 1px solid rgba(255, 236, 214, 0.08); box-shadow: var(--lc-shadow);
}
@media (min-width: 640px) { .pp-stepper { grid-template-columns: 1fr 1fr; align-items: center; } .pp-controls { grid-column: 1 / -1; } }
.pp-scene {
    position: relative; display: grid; place-items: center; height: 230px; border-radius: 18px; overflow: hidden;
    background: radial-gradient(80% 70% at 50% 30%, rgba(207, 154, 101, 0.22), transparent 70%), #15100c;
    box-shadow: inset 0 0 0 1px rgba(255, 236, 214, 0.06);
}
.pp-scene-inner { display: grid; place-items: center; width: 100%; height: 100%; }
.pp-copy { min-height: 150px; }
.pp-step-icon { display: grid; place-items: center; width: 42px; height: 42px; margin-bottom: 10px; border-radius: 14px; color: #1d140f; background: linear-gradient(145deg, #edc6a0, #cf9a65); box-shadow: 0 8px 18px -8px rgba(207, 154, 101, 0.8); }
.pp-controls { display: flex; align-items: center; justify-content: space-between; gap: 12px; }
.pp-nav {
    display: grid; place-items: center; width: 46px; height: 46px; border-radius: 9999px; color: #fff9ed;
    border: 1px solid rgba(255, 236, 214, 0.16); transition: all 0.2s;
}
.pp-nav:not(.is-primary):hover:not(:disabled) { border-color: var(--lc-amber); background: rgba(207, 154, 101, 0.1); }
.pp-nav.is-primary:hover { filter: brightness(1.06); }
.pp-nav:disabled { opacity: 0.3; }
.pp-nav.is-primary { color: #1d140f; border: 0; background: linear-gradient(180deg, #e2b07c, #cf9a65 55%, #b9844f); box-shadow: 0 10px 22px -8px rgba(207, 154, 101, 0.7); }
.pp-nav.is-primary:active { transform: scale(0.95); }
.pp-dot { width: 8px; height: 8px; border-radius: 9999px; background: rgba(255, 236, 214, 0.2); transition: all 0.3s; }
.pp-dot.is-done { background: rgba(207, 154, 101, 0.55); }
.pp-dot.is-on { width: 24px; background: var(--lc-amber); }

/* Scenes */
.pp-phone {
    width: 170px; padding: 14px 12px; border-radius: 22px; color: #2c2019; background: #fbf4ea;
    box-shadow: 0 0 0 5px #2b1f17, 0 18px 34px -10px rgba(0, 0, 0, 0.8);
}
.pp-phone-title { font-size: 11px; font-weight: 900; text-align: center; margin-bottom: 8px; }
.pp-field { margin-bottom: 7px; }
.pp-field span { display: block; font-size: 8px; font-weight: 800; letter-spacing: 0.1em; text-transform: uppercase; color: #9b8574; }
.pp-type { display: block; height: 14px; margin-top: 2px; border-radius: 5px; border: 1px solid #e2d2bf; background: linear-gradient(90deg, #cf9a65 0 0) no-repeat 4px 50% / 0 4px, #fff; animation: pp-typing 0.9s steps(12) forwards; }
.pp-dots { background: radial-gradient(circle, #2c2019 1.5px, transparent 2px) 4px 50% / 7px 7px repeat-x, #fff; clip-path: inset(0 100% 0 0); animation: pp-reveal 0.9s steps(8) forwards; }
@keyframes pp-typing { to { background-size: calc(var(--w) - 8px) 4px, auto; } }
@keyframes pp-reveal { to { clip-path: inset(0 calc(100% - var(--w)) 0 0); } }
.pp-phone-btn { margin-top: 8px; padding: 7px; border-radius: 9px; text-align: center; font-size: 10px; font-weight: 900; color: #1d140f; background: linear-gradient(180deg, #e2b07c, #cf9a65); }
.pp-tap { animation: pp-tap 0.5s 0.3s ease both; }
@keyframes pp-tap { 40% { transform: scale(0.92); filter: brightness(0.9); } 100% { transform: none; } }

.pp-receipt {
    width: 180px; padding: 12px; color: #2c2019; background: #fffaf2; font-family: ui-monospace, Menlo, monospace; font-size: 11px;
    -webkit-mask: conic-gradient(from -45deg at bottom, #0000, #000 1deg 89deg, #0000 90deg) bottom / 10px 51% repeat-x, linear-gradient(#000 0 0) top / 100% 51% no-repeat;
    mask: conic-gradient(from -45deg at bottom, #0000, #000 1deg 89deg, #0000 90deg) bottom / 10px 51% repeat-x, linear-gradient(#000 0 0) top / 100% 51% no-repeat;
    filter: drop-shadow(0 14px 18px rgba(0, 0, 0, 0.6)); padding-bottom: 18px;
}
.pp-rline { display: flex; justify-content: space-between; align-items: center; margin-top: 6px; animation: pp-in 0.4s ease both; }
.pp-plus { display: inline-flex; align-items: center; gap: 2px; padding: 1px 6px; border-radius: 9999px; color: #1d140f; background: var(--acc); font-size: 10px; animation: pp-thump 0.5s ease both; animation-delay: inherit; }
.pp-receipt-sm { width: 130px; }
.pp-scan { position: relative; display: grid; place-items: center; }
.pp-cam { position: absolute; inset: -14px -24px; border-radius: 18px; border: 3px solid var(--lc-amber); box-shadow: 0 0 0 9999px rgba(0, 0, 0, 0.35); }
.pp-laser { position: absolute; left: 10%; right: 10%; top: 12%; height: 2px; background: linear-gradient(90deg, transparent, #edc6a0, transparent); box-shadow: 0 0 10px #cf9a65; animation: pp-sweep 1.6s ease-in-out infinite alternate; }
@keyframes pp-sweep { to { top: 86%; } }
.pp-mini { display: grid; place-items: center; width: 22px; height: 22px; border-radius: 9999px; color: var(--acc-ink); background: var(--acc); animation: pp-pop-in 0.4s cubic-bezier(0.3, 1.6, 0.5, 1) both; }

.pp-card { width: 200px; padding: 14px; border-radius: 16px; background: #fbf4ea; box-shadow: 0 18px 34px -10px rgba(0, 0, 0, 0.8); }
.pp-slot { display: grid; place-items: center; aspect-ratio: 1; border-radius: 9999px; color: #c4ab93; border: 2px dashed #dcc8b2; }
.pp-slot.is-on { border: 0; color: var(--acc-ink); background: var(--acc); box-shadow: inset 0 0 0 2px rgba(255, 255, 255, 0.3); animation: pp-pop-in 0.4s cubic-bezier(0.3, 1.6, 0.5, 1) both; }

.pp-ticket { display: grid; justify-items: center; gap: 8px; padding: 14px 18px; border-radius: 16px; background: radial-gradient(120% 80% at 50% 0%, #3a291e, #19120f 70%); box-shadow: 0 0 0 2px rgba(207, 154, 101, 0.5), 0 18px 34px -10px rgba(0, 0, 0, 0.8); }
.pp-qr { padding: 6px; border-radius: 10px; color: #19120f; background: #fff; }
.pp-approved { display: inline-flex; align-items: center; gap: 4px; padding: 3px 9px; border-radius: 9999px; font-size: 10px; font-weight: 900; color: #1f5a35; background: #cdebd6; animation: pp-thump 0.5s 0.6s cubic-bezier(0.3, 1.6, 0.5, 1) both; }

/* Mechanics */
.pp-rule {
    display: flex; width: 100%; align-items: flex-start; gap: 12px; padding: 14px; border-radius: 18px;
    background: linear-gradient(180deg, #2a1e16, #211711); border: 1px solid rgba(255, 236, 214, 0.08); box-shadow: var(--lc-shadow);
    transition: transform 0.2s, border-color 0.2s, background 0.2s, box-shadow 0.2s;
}
.pp-rule:hover { transform: translateY(-2px); border-color: rgba(207, 154, 101, 0.35); }
.pp-rule:active { transform: scale(0.99); }
.pp-rule-icon { display: grid; place-items: center; flex-shrink: 0; width: 36px; height: 36px; border-radius: 12px; color: var(--lc-amber); background: rgba(207, 154, 101, 0.12); transition: all 0.25s; }
.pp-check { display: grid; place-items: center; flex-shrink: 0; width: 24px; height: 24px; border-radius: 9999px; color: transparent; border: 2px solid rgba(255, 236, 214, 0.25); transition: all 0.25s; }
.pp-rule.is-read { border-color: rgba(127, 200, 154, 0.35); background: linear-gradient(180deg, #22281f, #1b2019); }
.pp-rule.is-read .pp-rule-icon { color: #1f5a35; background: #9fd8b1; }
.pp-rule.is-read .pp-check { color: #1f5a35; border-color: #9fd8b1; background: #9fd8b1; animation: pp-thump 0.4s cubic-bezier(0.3, 1.6, 0.5, 1); }
.pp-allset {
    position: relative; display: flex; align-items: center; gap: 12px; margin-top: 14px; padding: 14px; border-radius: 18px;
    color: #1f5a35; background: linear-gradient(135deg, #e3f5e8, #b9e3c6); box-shadow: 0 14px 30px -12px rgba(31, 90, 53, 0.6);
}
.pp-allset-btn { flex-shrink: 0; padding: 9px 16px; border-radius: 12px; font-size: 13px; font-weight: 900; color: #fff; background: #2f7a4a; box-shadow: 0 8px 16px -8px rgba(31, 90, 53, 0.8); }
.pp-confetti { position: absolute; left: 50%; top: 50%; width: 7px; height: 11px; border-radius: 2px; opacity: 0; animation: pp-burst 1s cubic-bezier(0.2, 0.8, 0.3, 1) forwards; }
@keyframes pp-burst { 0% { opacity: 1; transform: translate(-50%, -50%) scale(0.6); } 100% { opacity: 0; transform: translate(calc(-50% + var(--x)), calc(-50% + var(--y) + 50px)) rotate(var(--r)); } }

/* FAQ / terms */
.pp-faq { border-radius: 18px; background: linear-gradient(180deg, #2a1e16, #211711); border: 1px solid rgba(255, 236, 214, 0.08); box-shadow: var(--lc-shadow); transition: border-color 0.2s; }
.pp-faq.is-open { border-color: rgba(207, 154, 101, 0.35); }
.pp-collapse { display: grid; grid-template-rows: 0fr; transition: grid-template-rows 0.3s ease; }
.pp-collapse.is-open { grid-template-rows: 1fr; }

/* Sticky bar */
.pp-bar {
    position: fixed; left: 0; right: 0; bottom: 0; z-index: 30; padding: 12px 0 calc(12px + env(safe-area-inset-bottom));
    background: linear-gradient(180deg, rgba(25, 18, 15, 0), rgba(25, 18, 15, 0.92) 30%); backdrop-filter: blur(8px);
}

/* Motion */
@keyframes pp-thump { 0% { opacity: 0; transform: scale(1.7) rotate(-14deg); } 70% { opacity: 1; transform: scale(0.94) rotate(-8deg); } 100% { transform: rotate(-8deg); } }
@keyframes pp-pop-in { from { opacity: 0; transform: scale(0.2); } to { opacity: 1; transform: none; } }
@keyframes pp-in { from { opacity: 0; transform: translateX(-8px); } to { opacity: 1; transform: none; } }
.pp-scene-enter-active, .pp-scene-leave-active { transition: opacity 0.25s, transform 0.25s; }
.pp-scene-enter-from { opacity: 0; transform: translateX(24px) scale(0.96); }
.pp-scene-leave-to { opacity: 0; transform: translateX(-24px) scale(0.96); }
.pp-copy-enter-active, .pp-copy-leave-active { transition: opacity 0.2s, transform 0.2s; }
.pp-copy-enter-from { opacity: 0; transform: translateY(8px); }
.pp-copy-leave-to { opacity: 0; transform: translateY(-6px); }
.pp-pop-enter-active { transition: opacity 0.3s, transform 0.35s cubic-bezier(0.3, 1.6, 0.5, 1); }
.pp-pop-enter-from { opacity: 0; transform: scale(0.92); }
</style>
