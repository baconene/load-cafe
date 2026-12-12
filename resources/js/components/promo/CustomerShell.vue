<script setup lang="ts">
import { computed } from 'vue'
import { Link, usePage } from '@inertiajs/vue3'

defineProps<{ title?: string; subtitle?: string; wide?: boolean }>()

const page = usePage()
const brandName = computed(() => (page.props as any).brandName || (page.props as any).name || 'Load Cafe')
const logoUrl = computed(() => (page.props as any).logoUrl as string | null)
</script>

<template>
    <!-- Café look for every customer page, matching the homepage (always warm/dark). -->
    <div class="load-customer min-h-screen text-[var(--foreground)]">
        <div class="lc-glow" aria-hidden="true" />

        <header class="relative z-10 mx-auto flex w-full items-center justify-between px-4 pt-5" :class="wide ? 'max-w-2xl' : 'max-w-md'">
            <Link href="/" class="flex items-center gap-2.5 group" :aria-label="`${brandName} home`">
                <span class="lc-logo">
                    <img v-if="logoUrl" :src="logoUrl" alt="" class="h-full w-full rounded-full object-cover" />
                    <span v-else class="text-[10px] font-black leading-none tracking-tight">LOAD</span>
                </span>
                <span class="leading-tight">
                    <span class="block text-sm font-bold tracking-tight group-hover:text-[var(--lc-amber)] transition-colors">{{ brandName }}</span>
                    <span class="block text-[9px] font-semibold uppercase tracking-[0.2em] text-[var(--muted-foreground)]">Coffee cart · Luisiana</span>
                </span>
            </Link>
            <slot name="header-action" />
        </header>

        <main class="relative z-10 mx-auto w-full px-4 pb-14 pt-6 space-y-5" :class="wide ? 'max-w-2xl' : 'max-w-md'">
            <div v-if="title" class="text-center pt-4 pb-1 lc-rise">
                <h1 class="lc-serif text-4xl sm:text-5xl">{{ title }}<span class="text-[var(--lc-amber)]">.</span></h1>
                <p v-if="subtitle" class="mt-2 text-sm text-[var(--muted-foreground)]">{{ subtitle }}</p>
            </div>
            <slot />
        </main>
    </div>
</template>

<style>
/* Brand tokens, scoped to customer pages. Tailwind theme classes inside
   (bg-card, text-muted-foreground, bg-primary, border…) pick these up. */
.load-customer {
    --lc-ink: #19120f;
    --lc-ink-soft: #241a15;
    --lc-wood: #35251b;
    --lc-amber: #cf9a65;
    --lc-amber-soft: #edc6a0;
    --lc-cream: #f6ecdf;
    --lc-paper: #fbf4ea;

    --background: var(--lc-ink);
    --foreground: #fff9ed;
    --card: #231912;
    --card-foreground: #fff9ed;
    --muted: #2e221a;
    --muted-foreground: #b4a392;
    --primary: var(--lc-amber);
    --primary-foreground: #1d140f;
    --border: rgba(255, 236, 214, 0.1);
    --input: rgba(255, 236, 214, 0.16);
    --ring: var(--lc-amber);

    --lc-shadow: 0 1px 1px rgba(0, 0, 0, 0.25), 0 10px 24px -6px rgba(0, 0, 0, 0.55), 0 28px 60px -20px rgba(0, 0, 0, 0.65);
    --lc-shadow-lift: 0 2px 2px rgba(0, 0, 0, 0.25), 0 18px 34px -8px rgba(0, 0, 0, 0.6), 0 40px 80px -24px rgba(0, 0, 0, 0.75);

    position: relative;
    background: var(--lc-ink);
    font-family: Inter, 'Instrument Sans', system-ui, sans-serif;
    overflow-x: clip;
}
.load-customer .lc-glow {
    position: fixed;
    inset: 0;
    pointer-events: none;
    background:
        radial-gradient(60% 40% at 85% -5%, rgba(207, 154, 101, 0.22), transparent 70%),
        radial-gradient(50% 35% at -10% 30%, rgba(120, 72, 40, 0.28), transparent 70%),
        radial-gradient(70% 50% at 50% 110%, rgba(53, 37, 27, 0.9), transparent 70%);
}
.load-customer .lc-serif {
    font-family: Georgia, 'Times New Roman', serif;
    font-weight: 400;
    letter-spacing: -0.04em;
    line-height: 1;
}
.load-customer .lc-logo {
    display: grid;
    place-items: center;
    width: 40px;
    height: 40px;
    border-radius: 9999px;
    background: #fff9ed;
    color: var(--lc-ink);
    box-shadow: 0 0 0 3px rgba(207, 154, 101, 0.35), 0 6px 16px -4px rgba(0, 0, 0, 0.6);
    overflow: hidden;
}
/* Raised surface used for forms and info panels */
.load-customer .lc-panel {
    background: linear-gradient(180deg, #2a1e16 0%, #211711 100%);
    border: 1px solid rgba(255, 236, 214, 0.08);
    border-radius: 20px;
    box-shadow: var(--lc-shadow);
}
.load-customer .lc-input {
    width: 100%;
    border-radius: 12px;
    border: 1px solid var(--input);
    background: rgba(0, 0, 0, 0.25);
    padding: 0.7rem 0.9rem;
    font-size: 0.9rem;
    color: var(--foreground);
    outline: none;
    transition: border-color 0.2s, box-shadow 0.2s, background 0.2s;
}
.load-customer .lc-input:focus {
    border-color: var(--lc-amber);
    background: rgba(0, 0, 0, 0.35);
    box-shadow: 0 0 0 4px rgba(207, 154, 101, 0.18);
}
.load-customer .lc-btn {
    display: flex;
    width: 100%;
    align-items: center;
    justify-content: center;
    gap: 0.5rem;
    border-radius: 14px;
    padding: 0.85rem 1rem;
    font-weight: 800;
    font-size: 0.9rem;
    color: #1d140f;
    background: linear-gradient(180deg, #e2b07c 0%, #cf9a65 55%, #b9844f 100%);
    box-shadow: 0 1px 0 rgba(255, 255, 255, 0.35) inset, 0 10px 22px -8px rgba(207, 154, 101, 0.65);
    transition: transform 0.15s, box-shadow 0.2s, filter 0.2s;
}
.load-customer .lc-btn:hover { filter: brightness(1.05); box-shadow: 0 1px 0 rgba(255,255,255,.35) inset, 0 14px 28px -8px rgba(207,154,101,.75); }
.load-customer .lc-btn:active { transform: translateY(1px) scale(0.99); }
.load-customer .lc-btn:disabled { opacity: 0.6; }
.load-customer .lc-btn-ghost {
    display: flex;
    width: 100%;
    align-items: center;
    justify-content: center;
    gap: 0.5rem;
    border-radius: 14px;
    padding: 0.75rem 1rem;
    font-weight: 700;
    font-size: 0.875rem;
    border: 1px solid rgba(255, 236, 214, 0.16);
    transition: background 0.2s, border-color 0.2s;
}
.load-customer .lc-btn-ghost:hover { background: rgba(255, 236, 214, 0.06); border-color: rgba(207, 154, 101, 0.5); }
.load-customer .lc-label { font-size: 0.72rem; font-weight: 700; letter-spacing: 0.08em; text-transform: uppercase; color: var(--muted-foreground); }

@keyframes lc-rise { from { opacity: 0; transform: translateY(12px); } to { opacity: 1; transform: none; } }
.load-customer .lc-rise { animation: lc-rise 0.6s cubic-bezier(0.2, 0.8, 0.2, 1) both; }

@media (prefers-reduced-motion: reduce) {
    .load-customer *, .load-customer *::before, .load-customer *::after {
        animation-duration: 0.01ms !important;
        animation-iteration-count: 1 !important;
        transition-duration: 0.01ms !important;
    }
}
</style>
