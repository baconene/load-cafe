<script setup lang="ts">
import { computed, ref } from 'vue'
import { Banknote, Gift, StickyNote } from 'lucide-vue-next'
import ProductPicker, { type PickedLine, type PickerProduct } from '@/components/promo/ProductPicker.vue'

export interface RewardValue { items: PickedLine[]; cash_amount: number | null; notes: string }

const props = defineProps<{
    products: PickerProduct[]
    modelValue: RewardValue
    error?: string | null
}>()
const emit = defineEmits<{ 'update:modelValue': [RewardValue] }>()

const set = (patch: Partial<RewardValue>) => emit('update:modelValue', { ...props.modelValue, ...patch })
const showCash = ref((props.modelValue.cash_amount ?? 0) > 0)
const showNotes = ref(!!props.modelValue.notes)

const byId = computed(() => new Map(props.products.map((p) => [p.id, p])))
const productValue = computed(() => props.modelValue.items.reduce((n, l) => n + (byId.value.get(l.product_id)?.price ?? 0) * l.quantity, 0))
const peso = (n: number) => '₱' + n.toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 })

function toggleCash() {
    showCash.value = !showCash.value
    if (!showCash.value) set({ cash_amount: null })
}
</script>

<template>
    <div class="space-y-3 rounded-xl border bg-muted/30 p-3">
        <div class="flex items-center justify-between gap-2">
            <p class="flex items-center gap-1.5 text-sm font-bold"><Gift class="h-4 w-4 text-primary" /> What are you giving?</p>
            <p v-if="productValue || (modelValue.cash_amount ?? 0) > 0" class="text-xs text-muted-foreground">
                Value <b class="text-foreground">{{ peso(productValue + (modelValue.cash_amount ?? 0)) }}</b>
            </p>
        </div>

        <ProductPicker
            :products="products" :model-value="modelValue.items" input-id="reward-products"
            placeholder="Search products to add…" @update:model-value="set({ items: $event })"
        />

        <div class="flex flex-wrap gap-2">
            <button type="button"
                :class="['inline-flex items-center gap-1.5 rounded-full border px-3 py-1.5 text-xs font-semibold transition', showCash ? 'border-primary bg-primary/10 text-primary' : 'hover:bg-muted']"
                :aria-pressed="showCash" @click="toggleCash">
                <Banknote class="h-3.5 w-3.5" /> Cash reward
            </button>
            <button type="button"
                :class="['inline-flex items-center gap-1.5 rounded-full border px-3 py-1.5 text-xs font-semibold transition', showNotes ? 'border-primary bg-primary/10 text-primary' : 'hover:bg-muted']"
                :aria-pressed="showNotes" @click="showNotes = !showNotes">
                <StickyNote class="h-3.5 w-3.5" /> Note
            </button>
        </div>

        <div v-if="showCash" class="space-y-1">
            <label for="reward-cash" class="text-xs font-semibold text-muted-foreground">Cash given</label>
            <div class="flex items-center gap-2 rounded-lg border bg-background px-3 py-2 focus-within:ring-2 focus-within:ring-primary/40">
                <span class="text-sm font-bold text-muted-foreground">₱</span>
                <input id="reward-cash" :value="modelValue.cash_amount ?? ''" type="number" inputmode="decimal" min="0" step="0.01" placeholder="0.00"
                    class="min-w-0 flex-1 bg-transparent text-sm font-semibold outline-none"
                    @input="set({ cash_amount: ($event.target as HTMLInputElement).value === '' ? null : Number(($event.target as HTMLInputElement).value) })" />
            </div>
            <p class="text-[11px] text-muted-foreground">Logged as an expense from the cash drawer.</p>
        </div>

        <div v-if="showNotes" class="space-y-1">
            <label for="reward-notes" class="text-xs font-semibold text-muted-foreground">Note (optional)</label>
            <input id="reward-notes" :value="modelValue.notes" maxlength="255" placeholder="e.g. Upsized to large"
                class="w-full rounded-lg border bg-background px-3 py-2 text-sm outline-none focus:ring-2 focus:ring-primary/40"
                @input="set({ notes: ($event.target as HTMLInputElement).value })" />
        </div>

        <p v-if="error" class="text-xs font-semibold text-red-500" role="alert">{{ error }}</p>
    </div>
</template>
