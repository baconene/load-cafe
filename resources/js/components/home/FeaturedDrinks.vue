<script setup lang="ts">
import {
    ArrowDown,
    ArrowUpRight,
    ChevronLeft,
    ChevronRight,
} from 'lucide-vue-next';
import { computed, onMounted, onUnmounted, ref } from 'vue';

interface MenuProduct {
    id: number;
    name: string;
    description: string | null;
    price: number;
    image: string | null;
    category?: { name: string };
}
const props = defineProps<{
    categories: { name: string; products: MenuProduct[] }[];
}>();
const emit = defineEmits<{
    select: [product: MenuProduct & { category: { name: string } }];
}>();
const drinks = [
    {
        name: 'Caramel Cold',
        short: 'Caramel',
        label: 'A LITTLE CARAMEL MOMENT',
        note: 'Golden swirls. Your coffee break, reimagined.',
        color: '#d9a26b',
        image: 'caramel-cold',
        match: ['caramelcold', 'caramel'],
    },
    {
        name: 'Ceremonial Matcha',
        short: 'Matcha',
        label: 'MAKE ROOM FOR MATCHA',
        note: 'Layers of green. A little pause in your day.',
        color: '#b8c98e',
        image: 'ceremonial-matcha',
        match: ['ceremonialmatcha', 'matcha'],
    },
    {
        name: 'Lychee Iced Tea',
        short: 'Lychee tea',
        label: 'TAKE THE LIGHTER SIP',
        note: 'An amber afternoon. Meet your next tea break.',
        color: '#edbc70',
        image: 'lychee-iced-tea',
        match: ['lycheeicedtea', 'lycheeicetea', 'lychee'],
    },
];
const section = ref<HTMLElement | null>(null);
const active = ref(0);
const tilt = ref(0);
const reducedMotion = ref(false);
const current = computed(() => drinks[active.value]);
const normalize = (value: string) =>
    value.toLowerCase().replace(/[^a-z0-9]/g, '');
const liveProduct = computed(() => {
    const products = props.categories.flatMap((category) =>
        category.products.map((product) => ({
            ...product,
            category: { name: category.name },
        })),
    );

    for (const name of current.value.match) {
        const product = products.find((item) => normalize(item.name) === name);

        if (product) {
            return product;
        }
    }

    return undefined;
});
let frame = 0;
let manuallySelected = false;
let touchX = 0;
let touchY = 0;
let observer: IntersectionObserver | undefined;
let media: MediaQueryList | undefined;
let visible = false;
let artworkPreloaded = false;

function select(index: number) {
    active.value = (index + drinks.length) % drinks.length;
    manuallySelected = true;
}
function touchStart(event: TouchEvent) {
    touchX = event.touches[0].clientX;
    touchY = event.touches[0].clientY;
}
function touchEnd(event: TouchEvent) {
    const x = event.changedTouches[0].clientX - touchX;
    const y = event.changedTouches[0].clientY - touchY;

    if (Math.abs(x) > 45 && Math.abs(x) > Math.abs(y) * 1.4) {
        select(active.value + (x < 0 ? 1 : -1));
    }
}
function update() {
    frame = 0;

    if (!section.value || !visible || reducedMotion.value) {
        return;
    }

    const rect = section.value.getBoundingClientRect();
    const progress = Math.max(
        0,
        Math.min(
            1,
            (window.innerHeight * 0.75 - rect.top) /
                (rect.height + window.innerHeight * 0.1),
        ),
    );
    tilt.value = (progress - 0.5) * 18;

    // Mobile keeps the chosen cup in place; desktop scrolling previews each drink.
    // Explicit choices remain in place for the rest of this visit to the section.
    if (!manuallySelected && window.innerWidth > 760) {
        active.value = Math.min(2, Math.floor(progress * 3));
    }
}
function queueUpdate() {
    if (visible && !frame) {
        frame = requestAnimationFrame(update);
    }
}
function motionChanged() {
    reducedMotion.value = media?.matches ?? false;
    tilt.value = 0;
    queueUpdate();
}
onMounted(() => {
    // Warm adjacent artwork once the section approaches the viewport.
    media = window.matchMedia('(prefers-reduced-motion: reduce)');
    motionChanged();
    media.addEventListener('change', motionChanged);
    observer = new IntersectionObserver(([entry]) => {
        visible = entry.isIntersecting;

        if (visible && !artworkPreloaded) {
            artworkPreloaded = true;
            drinks.forEach((drink) => {
                const image = new Image();
                image.src = `/images/load-cafe/featured/${drink.image}.webp`;
            });
        }

        if (!visible) {
            manuallySelected = false;
        } else {
            queueUpdate();
        }
    });

    if (section.value) {
        observer.observe(section.value);
    }

    window.addEventListener('scroll', queueUpdate, { passive: true });
    window.addEventListener('resize', queueUpdate, { passive: true });
});
onUnmounted(() => {
    cancelAnimationFrame(frame);
    observer?.disconnect();
    media?.removeEventListener('change', motionChanged);
    window.removeEventListener('scroll', queueUpdate);
    window.removeEventListener('resize', queueUpdate);
});
</script>

<template>
    <section
        id="featured"
        ref="section"
        class="featured-drinks"
        aria-labelledby="featured-title"
        :style="{ '--drink-accent': current.color }"
    >
        <div class="featured-wrap">
            <div class="featured-heading">
                <p class="featured-eyebrow">
                    THE FEATURED SIPS <span>01 — 03</span>
                </p>
                <h2 id="featured-title">
                    Find your<br /><em>kind of cup.</em>
                </h2>
                <p class="featured-intro">
                    Three different moods. One good reason to take a break.
                </p>
            </div>
            <div
                class="drink-showcase"
                @touchstart.passive="touchStart"
                @touchend.passive="touchEnd"
            >
                <div class="drink-orbit" aria-hidden="true"></div>
                <span class="drink-backdrop" aria-hidden="true">{{
                    current.short
                }}</span>
                <div
                    class="drink-art"
                    :style="{
                        transform: `perspective(1000px) rotateY(${tilt}deg) rotateZ(${tilt * 0.35}deg)`,
                    }"
                >
                    <Transition name="drink" mode="out-in">
                        <img
                            :key="current.image"
                            :src="`/images/load-cafe/featured/${current.image}.webp`"
                            :alt="`${current.name} in a Load Cafe cup with a matching splash — artist's rendering based on our drink photo`"
                            width="1254"
                            height="1254"
                            loading="lazy"
                            decoding="async"
                            draggable="false"
                        />
                    </Transition>
                </div>
                <div class="drink-shadow" aria-hidden="true"></div>
                <span class="drink-art-note">A LITTLE SPLASH OF LOAD CAFE</span>
            </div>
            <div class="drink-info">
                <p class="featured-eyebrow">{{ current.label }}</p>
                <h3>{{ current.name }}</h3>
                <p class="drink-note">{{ current.note }}</p>
                <button
                    v-if="liveProduct"
                    type="button"
                    class="drink-cta"
                    @click="emit('select', liveProduct)"
                >
                    View drink details
                    <ArrowUpRight :size="18" aria-hidden="true" />
                </button>
                <a v-else href="#menu" class="drink-cta"
                    >Explore the menu
                    <ArrowUpRight :size="18" aria-hidden="true"
                /></a>
            </div>
            <div class="drink-controls">
                <div
                    class="drink-selectors"
                    role="group"
                    aria-label="Choose a featured drink"
                >
                    <button
                        v-for="(drink, index) in drinks"
                        :key="drink.image"
                        type="button"
                        :aria-pressed="index === active"
                        :class="{ selected: index === active }"
                        @click="select(index)"
                    >
                        <span class="selector-number">0{{ index + 1 }}</span
                        ><span>{{ drink.short }}</span
                        ><span class="selector-dot" aria-hidden="true"></span>
                    </button>
                </div>
                <div class="drink-navigation">
                    <p>
                        <span class="scroll-hint"
                            ><ArrowDown :size="13" aria-hidden="true" /> Scroll
                            to discover</span
                        >
                        <span class="swipe-hint">Swipe the cup to switch</span>
                    </p>
                    <div>
                        <button
                            type="button"
                            aria-label="Previous featured drink"
                            @click="select(active - 1)"
                        >
                            <ChevronLeft
                                :size="20"
                                aria-hidden="true"
                            /></button
                        ><span aria-hidden="true">0{{ active + 1 }} / 03</span
                        ><button
                            type="button"
                            aria-label="Next featured drink"
                            @click="select(active + 1)"
                        >
                            <ChevronRight :size="20" aria-hidden="true" />
                        </button>
                    </div>
                </div>
                <p class="render-note">
                    Drink artwork inspired by our real cups. See the menu for
                    current details.
                </p>
            </div>
        </div>
    </section>
</template>

<style scoped>
.featured-drinks {
    position: relative;
    background: #211813;
    color: #fff9ed;
    overflow: clip;
    scroll-margin-top: 88px;
    --drink-accent: #d9a26b;
}
.featured-wrap {
    width: min(1240px, 100%);
    margin: auto;
    padding: 84px 40px 42px;
    display: grid;
    grid-template-columns: 1fr 1.1fr;
    column-gap: 48px;
    align-items: center;
}
.featured-heading {
    grid-column: 1;
    grid-row: 1;
    align-self: start;
    padding-top: 28px;
}
.featured-eyebrow {
    display: flex;
    gap: 24px;
    color: var(--drink-accent);
    font-size: 10px;
    font-weight: 600;
    letter-spacing: 0.17em;
    line-height: 1.5;
    transition: color 0.3s;
}
.featured-eyebrow span {
    color: #ac9b89;
}
h2 {
    font-size: clamp(42px, 5.5vw, 76px);
    line-height: 1.03;
    font-weight: 500;
    letter-spacing: -0.05em;
    margin: 22px 0;
}
h2 em {
    font-family: Georgia, serif;
    font-weight: 400;
    color: var(--drink-accent);
    transition: color 0.3s;
}
.featured-intro {
    font-size: 15px;
    line-height: 1.7;
    color: #c1b09e;
    max-width: 300px;
}
.drink-showcase {
    grid-column: 2;
    grid-row: 1 / 3;
    position: relative;
    display: grid;
    place-items: center;
    height: 560px;
    min-width: 0;
    isolation: isolate;
    touch-action: pan-y;
}
.drink-orbit {
    position: absolute;
    width: 90%;
    aspect-ratio: 1;
    border: 1px solid #ffffff13;
    border-radius: 50%;
    background: radial-gradient(
        ellipse,
        color-mix(in srgb, var(--drink-accent) 14%, transparent),
        transparent 67%
    );
    transform: rotate(-18deg);
    z-index: -1;
    transition: background 0.4s;
}
.drink-orbit:after {
    content: '';
    position: absolute;
    inset: 9%;
    border: 1px solid #ffffff09;
    border-radius: 50%;
}
.drink-backdrop {
    position: absolute;
    top: 8%;
    font-family: Georgia, serif;
    font-style: italic;
    font-size: clamp(56px, 7vw, 106px);
    letter-spacing: -0.06em;
    white-space: nowrap;
    color: var(--drink-accent);
    opacity: 0.12;
    z-index: -1;
}
.drink-art {
    position: relative;
    height: 100%;
    width: 100%;
    display: grid;
    place-items: center;
    will-change: transform;
    transition: transform 0.16s ease-out;
}
.drink-art img {
    position: absolute;
    width: 100%;
    height: 100%;
    object-fit: contain;
    filter: drop-shadow(0 24px 24px #0005);
    user-select: none;
}
.drink-shadow {
    position: absolute;
    bottom: 3%;
    width: 48%;
    height: 20px;
    background: #0007;
    border-radius: 50%;
    filter: blur(13px);
    z-index: -1;
}
.drink-art-note {
    position: absolute;
    bottom: -10px;
    font-size: 9px;
    letter-spacing: 0.21em;
    color: #bba58d;
}
.drink-info {
    grid-column: 1;
    grid-row: 2;
    align-self: end;
    padding: 28px 0 40px;
    min-height: 214px;
}
h3 {
    font-family: Georgia, serif;
    font-size: clamp(28px, 3vw, 40px);
    font-weight: 400;
    line-height: 1.15;
    margin: 12px 0;
}
.drink-note {
    font-size: 14px;
    line-height: 1.6;
    color: #c1b09e;
    min-height: 23px;
}
.drink-cta {
    display: inline-flex;
    align-items: center;
    gap: 22px;
    color: #fff1dc;
    background: none;
    border: 0;
    border-bottom: 1px solid #84654b;
    padding: 10px 0;
    font-size: 13px;
    font-weight: 500;
    text-decoration: none;
    cursor: pointer;
    min-height: 44px;
}
.drink-controls {
    grid-column: 1 / -1;
    margin-top: 34px;
}
.drink-selectors {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 12px;
}
.drink-selectors button {
    display: flex;
    align-items: center;
    gap: 14px;
    background: #ffffff04;
    border: 1px solid #ffffff17;
    color: #b7a593;
    padding: 18px 20px;
    min-height: 62px;
    cursor: pointer;
    text-align: left;
    border-radius: 3px;
    font-size: 13px;
}
.drink-selectors button.selected {
    border-color: var(--drink-accent);
    background: color-mix(in srgb, var(--drink-accent) 9%, transparent);
    color: #fff5e7;
}
.selector-number {
    font-size: 10px;
    opacity: 0.65;
}
.selector-dot {
    width: 6px;
    height: 6px;
    border-radius: 50%;
    margin-left: auto;
    background: currentColor;
    opacity: 0.2;
}
.selected .selector-dot {
    background: var(--drink-accent);
    opacity: 1;
}
.drink-navigation {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    margin-top: 15px;
}
.drink-navigation p {
    display: flex;
    align-items: center;
    gap: 8px;
    font-size: 10px;
    letter-spacing: 0.04em;
    color: #bba58d;
}
.drink-navigation p .swipe-hint {
    color: #867363;
}
.drink-navigation > div {
    display: flex;
    align-items: center;
    gap: 14px;
    font-size: 10px;
    color: #bba58d;
}
.drink-navigation button {
    display: grid;
    place-items: center;
    width: 44px;
    height: 44px;
    border: 1px solid #ffffff24;
    border-radius: 50%;
    background: transparent;
    color: #fff5e7;
    cursor: pointer;
}
.render-note {
    font-size: 10px;
    color: #ad9b89;
    line-height: 1.5;
    margin: 8px 0 0;
}
button:focus-visible,
a:focus-visible {
    outline: 2px solid var(--drink-accent);
    outline-offset: 4px;
}
.drink-enter-active,
.drink-leave-active {
    transition:
        transform 0.36s ease,
        opacity 0.28s ease;
}
.drink-enter-from {
    opacity: 0;
    transform: translateY(45px) rotate(5deg);
}
.drink-leave-to {
    opacity: 0;
    transform: translateY(-40px) rotate(-5deg);
}
@media (max-width: 760px) {
    .featured-wrap {
        display: flex;
        flex-direction: column;
        gap: 0;
        padding: 46px 22px 26px;
    }
    .featured-heading {
        padding: 0;
        width: 100%;
    }
    .featured-eyebrow {
        font-size: 9px;
        justify-content: space-between;
    }
    h2 {
        font-size: 32px;
        margin: 14px 0 10px;
    }
    h2 br {
        display: none;
    }
    h2 em {
        display: inline;
        margin-left: 0.18em;
    }
    .featured-intro {
        font-size: 13px;
        line-height: 1.55;
        max-width: 280px;
        margin-bottom: 0;
    }
    .drink-showcase {
        order: 2;
        height: 300px;
        width: 100%;
        max-width: 440px;
        margin-top: 12px;
    }
    .drink-backdrop {
        font-size: 70px;
        top: 6%;
    }
    .drink-orbit {
        width: 78%;
    }
    .drink-art-note {
        bottom: 0;
        font-size: 8px;
    }
    .drink-info {
        order: 3;
        padding: 24px 0 12px;
        min-height: 166px;
        width: 100%;
    }
    .drink-info .featured-eyebrow {
        margin: 0;
    }
    h3 {
        font-size: 29px;
        margin: 8px 0;
    }
    .drink-note {
        font-size: 12px;
        line-height: 1.5;
        margin: 8px 0;
        min-height: 18px;
    }
    .drink-cta {
        font-size: 12px;
        min-height: 44px;
        padding: 8px 0;
    }
    .drink-controls {
        order: 1;
        margin-top: 14px;
        width: 100%;
    }
    .drink-selectors {
        gap: 7px;
    }
    .drink-selectors button {
        padding: 12px 10px;
        min-height: 54px;
        font-size: 11px;
        gap: 7px;
    }
    .selector-number {
        font-size: 8px;
    }
    .selector-dot {
        display: none;
    }
    .drink-navigation {
        margin-top: 10px;
    }
    .drink-navigation p {
        font-size: 9px;
        display: flex;
        flex-wrap: wrap;
        max-width: 160px;
        gap: 5px;
    }
    .drink-navigation p .scroll-hint {
        display: none;
    }
    .drink-navigation p .swipe-hint {
        padding: 0;
    }
    .drink-navigation > div {
        gap: 8px;
    }
    .render-note {
        font-size: 9px;
    }
    .drink-art img {
        width: 100%;
        max-width: 390px;
    }
}
@media (max-width: 360px) {
    .featured-wrap {
        padding-inline: 16px;
    }
    h2 {
        font-size: 28px;
    }
    .drink-showcase {
        height: 285px;
    }
    .drink-selectors button {
        font-size: 10px;
        padding-inline: 8px;
    }
}
@media (prefers-reduced-motion: reduce) {
    .drink-art {
        transform: none !important;
        will-change: auto;
    }
    .drink-enter-active,
    .drink-leave-active,
    .featured-eyebrow,
    h2 em,
    .drink-orbit {
        transition: none;
    }
    .drink-enter-from,
    .drink-leave-to {
        transform: none;
    }
    .drink-navigation .scroll-hint {
        display: none;
    }
}
</style>
