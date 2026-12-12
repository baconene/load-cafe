<script setup lang="ts">
import { computed } from 'vue'
import { usePage } from '@inertiajs/vue3'

defineProps<{ title?: string; subtitle?: string; wide?: boolean }>()

const page = usePage()
const brandName = computed(() => (page.props as any).brandName || (page.props as any).name || 'Load Cafe')
const logoUrl = computed(() => (page.props as any).logoUrl as string | null)
</script>

<template>
    <div class="min-h-screen bg-background flex justify-center px-3 py-6 sm:py-10">
        <div :class="['w-full space-y-4', wide ? 'max-w-2xl' : 'max-w-md']">
            <div class="text-center">
                <img v-if="logoUrl" :src="logoUrl" :alt="brandName" class="mx-auto mb-2 h-14 w-14 rounded-full object-cover" />
                <p class="text-2xl font-black tracking-tight">{{ brandName.toUpperCase() }}</p>
                <p v-if="title" class="mt-3 text-lg font-bold">{{ title }}</p>
                <p v-if="subtitle" class="text-sm text-muted-foreground">{{ subtitle }}</p>
            </div>
            <slot />
        </div>
    </div>
</template>
