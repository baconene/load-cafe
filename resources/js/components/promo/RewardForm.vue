<script setup lang="ts">
import { computed, ref } from 'vue'
import { Banknote, Gift, StickyNote, Receipt, Utensils, ShoppingBag } from 'lucide-vue-next'
import ProductPicker, { type PickedLine, type PickerProduct } from '@/components/promo/ProductPicker.vue'

export interface RewardValue { items: PickedLine[]; cash_amount: number | null; notes: string; order_type: 'dine_in' | 'takeout' }

const props = withDefaults(defineProps<{
    products: PickerProduct[]
    modelValue: RewardValue
    error?: string | null
    /** How much of a product reward the promo covers: % (100 = free), optional peso cap */
    discountPercent?: number
    discountCap?: number | null
}>(), { discountPercent: 100, discountCap: null })
const emit = defineEmits<{ 'update:modelValue': [RewardValue] }>()

const set = (patch: Partial<RewardValue>) => emit('update:modelValue', { ...props.modelValue, ...patch })
const showCash = ref((props.modelValue.cash_amount ?? 0) > 0)
const showNotes = ref(!!props.modelValue.notes)

const byId = computed(() => new Map(props.products.map((p) => [p.id, p])))
const productValue = computed(() => props.modelValue.items.reduce((n, l) => n + (byId.value.get(l.product_id)?.price ?? 0) * l.quantity, 0))
// Same rule as the server (PromoEvent::rewardDiscountFor)
const discount = computed(() => {
    const pct = Math.max(0, Math.min(100, props.discountPercent ?? 100))
    let d = Math.round(productValue.value * pct) / 100
    if (props.discountCap !== null && props.discountCap !== undefined) d = Math.min(d, props.discountCap)
    return Math.max(0, Math.min(productValue.value, d))
})
const customerPays = computed(() => Math.max(0, Math.round((productValue.value - discount.value) * 100) / 100))
const coverage = computed(() =>
    props.discountCap != null ? `${props.discountPercent}% up to ${peso(props.discountCap)}` : props.discountPercent === 100 ? 'Free (100%)' : `${props.discountPercent}% off`)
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
                Value <b class="text-foreground">{{ peso(discount + (modelValue.cash_amount ?? 0)) }}</b>
            </p>
        </div>

        <ProductPicker
            :products="products" :model-value="modelValue.items" input-id="reward-products"
            placeholder="Search products to add…" @update:model-value="set({ items: $event })"
        />

        <!-- Reward order: created like a POS order (queue number, kitchen, stock) -->
        <div v-if="modelValue.items.length" class="space-y-2 rounded-lg border bg-background p-3">
            <div class="flex items-center justify-between gap-2">
                <p class="flex shrink-0 items-center gap-1.5 whitespace-nowrap text-xs font-bold"><Receipt class="h-3.5 w-3.5 text-primary" /> Creates an order</p>
                <div class="flex rounded-full border p-0.5 text-[11px] font-bold">
                    <button type="button" :class="['inline-flex items-center gap-1 whitespace-nowrap rounded-full px-2.5 py-1', modelValue.order_type === 'dine_in' ? 'bg-primary text-primary-foreground' : 'text-muted-foreground']" @click="set({ order_type: 'dine_in' })"><Utensils class="h-3 w-3" /> Dine in</button>
                    <button type="button" :class="['inline-flex items-center gap-1 whitespace-nowrap rounded-full px-2.5 py-1', modelValue.order_type === 'takeout' ? 'bg-primary text-primary-foreground' : 'text-muted-foreground']" @click="set({ order_type: 'takeout' })"><ShoppingBag class="h-3 w-3" /> Takeout</button>
                </div>
            </div>
            <dl class="space-y-1 text-xs">
                <div class="flex justify-between"><dt class="text-muted-foreground">Subtotal</dt><dd class="tabular-nums">{{ peso(productValue) }}</dd></div>
                <div class="flex justify-between text-green-600 dark:text-green-400"><dt>Promo discount · {{ coverage }}</dt><dd class="tabular-nums">−{{ peso(discount) }}</dd></div>
                <div class="flex justify-between border-t pt-1.5 text-sm font-black"><dt>Customer pays</dt><dd class="tabular-nums">{{ customerPays > 0 ? peso(customerPays) : 'Free' }}</dd></div>
            </dl>
            <p class="text-[11px] text-muted-foreground">
                {{ customerPays > 0 ? 'The order stays open — collect the rest in POS.' : 'Marked paid automatically.' }} Gets a queue number and goes to the kitchen.
            </p>
        </div>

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
