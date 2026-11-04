<script setup lang="ts">
import { Head } from '@inertiajs/vue3';

const props = defineProps<{ id: string }>();

const menuItems = [
    {
        name: 'Espresso',
        price: '85.00',
        description: 'A concentrated shot of premium Arabica coffee, pulled fresh to order. Rich, bold, and aromatic — the foundation of every great cup.',
        note: 'Single or double shot available'
    },
    {
        name: 'Cafe Latte',
        price: '120.00',
        description: 'Smooth espresso balanced with velvety steamed milk and a light layer of microfoam. Creamy, comforting, and perfect any time of day.',
        note: 'Hot or iced'
    },
    {
        name: 'Cappuccino',
        price: '115.00',
        description: 'Equal parts espresso, steamed milk, and thick milk foam — classic Italian coffeehouse style served with care by our baristas.',
        note: 'Hot or iced'
    },
    {
        name: 'Cold Brew',
        price: '130.00',
        description: 'Steeped for 12 hours in cold water for a naturally smooth, low-acidity brew. Bold and refreshing — served over ice.',
        note: 'Available all day'
    }
];
</script>

<template>
    <Head :title="`Load Cafe — Menu`" />

    <div class="min-h-screen bg-black text-white">
        <!-- Warm glow background -->
        <div class="absolute inset-0 opacity-20 pointer-events-none"
            style="background: radial-gradient(ellipse at top, rgba(180,120,60,0.3) 0%, transparent 65%);"></div>

        <div class="relative z-10">
            <!-- Header -->
            <div class="border-b border-white/10 bg-gradient-to-r from-black via-zinc-900 to-black px-4 py-12 sm:px-6 lg:px-8">
                <div class="mx-auto max-w-7xl">
                    <div class="flex items-center justify-between mb-8 gap-8">
                        <!-- Branding -->
                        <div class="flex items-center gap-4">
                            <div class="flex h-16 w-16 items-center justify-center rounded-full border border-white/20 text-center bg-white/5">
                                <div class="text-xs font-bold text-white/70 leading-tight tracking-widest">
                                    <div>LOAD</div>
                                    <div>CAFE</div>
                                </div>
                            </div>
                        </div>

                        <!-- Headings -->
                        <div class="flex-1 text-center">
                            <h1 class="text-5xl sm:text-6xl font-black tracking-wider text-white mb-4">
                                FRESHLY BREWED
                            </h1>
                            <p class="text-3xl text-white/40 font-light tracking-wide">
                                Signature Coffee Selections
                            </p>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Menu Items -->
            <div class="px-4 py-16 sm:px-6 lg:px-8">
                <div class="mx-auto max-w-7xl">
                    <div class="grid gap-12 lg:grid-cols-2">
                        <div v-for="(item, index) in menuItems.slice(0, 2)" :key="index" class="group">
                            <div class="flex gap-6 items-start">
                                <div class="flex-shrink-0 w-40 h-40 bg-gradient-to-br from-zinc-800 to-zinc-900 rounded-full flex items-center justify-center shadow-lg border border-white/10">
                                    <div class="w-16 h-16 rounded-full bg-white/5 border border-white/10 flex items-center justify-center">
                                        <span class="text-2xl font-black text-white/20">{{ item.name[0] }}</span>
                                    </div>
                                </div>
                                <div class="flex-1">
                                    <div class="flex items-baseline gap-3 mb-2">
                                        <h2 class="text-2xl font-bold text-white">{{ item.name }}</h2>
                                        <span class="text-2xl font-bold text-white/50">₱{{ item.price }}</span>
                                    </div>
                                    <p class="text-zinc-400 text-sm leading-relaxed mb-3">{{ item.description }}</p>
                                    <p class="text-xs text-white/35 font-semibold uppercase tracking-widest">{{ item.note }}</p>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="grid gap-12 lg:grid-cols-2 mt-16">
                        <div v-for="(item, index) in menuItems.slice(2)" :key="index + 2" class="group">
                            <div class="flex gap-6 items-start">
                                <div class="flex-shrink-0 w-40 h-40 bg-gradient-to-br from-zinc-800 to-zinc-900 rounded-full flex items-center justify-center shadow-lg border border-white/10">
                                    <div class="w-16 h-16 rounded-full bg-white/5 border border-white/10 flex items-center justify-center">
                                        <span class="text-2xl font-black text-white/20">{{ item.name[0] }}</span>
                                    </div>
                                </div>
                                <div class="flex-1">
                                    <div class="flex items-baseline gap-3 mb-2">
                                        <h2 class="text-2xl font-bold text-white">{{ item.name }}</h2>
                                        <span class="text-2xl font-bold text-white/50">₱{{ item.price }}</span>
                                    </div>
                                    <p class="text-zinc-400 text-sm leading-relaxed mb-3">{{ item.description }}</p>
                                    <p class="text-xs text-white/35 font-semibold uppercase tracking-widest">{{ item.note }}</p>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Footer -->
            <div class="border-t border-white/10 bg-gradient-to-r from-black via-zinc-900 to-black px-4 py-8 sm:px-6 lg:px-8">
                <div class="mx-auto max-w-7xl text-center">
                    <p class="text-xl font-semibold text-white/40 tracking-wide">
                        Best enjoyed fresh — savor every sip.
                    </p>
                </div>
            </div>
        </div>
    </div>
</template>
