<script setup lang="ts">
import { computed, nextTick, ref } from 'vue'
import { Search, Plus, Minus, X, Package } from 'lucide-vue-next'

export interface PickerProduct { id: number; name: string; price: number; category?: string | null }
export interface PickedLine { product_id: number; quantity: number }

const props = withDefaults(defineProps<{
    products: PickerProduct[]
    modelValue: PickedLine[]
    /** Show quantity steppers (cashier). Off = just pick products (admin defaults). */
    withQuantity?: boolean
    placeholder?: string
    inputId?: string
}>(), { withQuantity: true, placeholder: 'Search products…', inputId: 'product-picker' })

const emit = defineEmits<{ 'update:modelValue': [PickedLine[]] }>()

const query = ref('')
const open = ref(false)
const active = ref(0)
const input = ref<HTMLInputElement | null>(null)

const byId = computed(() => new Map(props.products.map((p) => [p.id, p])))
const results = computed(() => {
    const q = query.value.trim().toLowerCase()
    const list = q
        ? props.products.filter((p) => p.name.toLowerCase().includes(q) || (p.category ?? '').toLowerCase().includes(q))
        : props.products
    return list.slice(0, 8)
})
const peso = (n: number) => '₱' + n.toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 })

function add(p: PickerProduct) {
    const lines = props.modelValue.map((l) => ({ ...l }))
    const found = lines.find((l) => l.product_id === p.id)
    if (found) {
        if (props.withQuantity) found.quantity = Math.min(50, found.quantity + 1)
    } else {
        lines.push({ product_id: p.id, quantity: 1 })
    }
    emit('update:modelValue', lines)
    query.value = ''
    active.value = 0
    open.value = false // close so the picked list is visible; typing reopens it
    nextTick(() => input.value?.focus())
}
function setQty(id: number, q: number) {
    emit('update:modelValue', props.modelValue
        .map((l) => (l.product_id === id ? { ...l, quantity: Math.max(1, Math.min(50, q)) } : l)))
}
function remove(id: number) {
    emit('update:modelValue', props.modelValue.filter((l) => l.product_id !== id))
}

function onKey(e: KeyboardEvent) {
    if (e.key === 'ArrowDown') { e.preventDefault(); open.value = true; active.value = Math.min(results.value.length - 1, active.value + 1) }
    else if (e.key === 'ArrowUp') { e.preventDefault(); active.value = Math.max(0, active.value - 1) }
    else if (e.key === 'Enter') { e.preventDefault(); const p = results.value[active.value]; if (p) add(p) }
    else if (e.key === 'Escape') { open.value = false }
}
function onBlur() {
    setTimeout(() => (open.value = false), 150) // let a click on a result land first
}
const inList = (id: number) => props.modelValue.some((l) => l.product_id === id)
</script>

<template>
    <div class="space-y-2">
        <!-- Search -->
        <div class="relative">
            <div class="flex items-center gap-2 rounded-lg border bg-background px-3 py-2 focus-within:ring-2 focus-within:ring-primary/40">
                <Search class="h-4 w-4 shrink-0 text-muted-foreground" />
                <input
                    :id="inputId" ref="input" v-model="query" type="search" autocomplete="off" :placeholder="placeholder"
                    role="combobox" :aria-expanded="open" :aria-controls="`${inputId}-list`"
                    class="min-w-0 flex-1 bg-transparent text-sm outline-none"
                    @focus="open = true" @click="open = true" @input="open = true; active = 0" @keydown="onKey" @blur="onBlur"
                />
            </div>
            <ul
                v-if="open && results.length" :id="`${inputId}-list`" role="listbox"
                class="absolute left-0 right-0 top-full z-20 mt-1 max-h-64 overflow-y-auto rounded-lg border bg-popover p-1 text-popover-foreground shadow-xl"
            >
                <li
                    v-for="(p, i) in results" :key="p.id" role="option" :aria-selected="i === active"
                    :class="['flex cursor-pointer items-center justify-between gap-3 rounded-md px-2.5 py-2 text-sm', i === active ? 'bg-muted' : 'hover:bg-muted/60']"
                    @mousedown.prevent="add(p)" @mouseenter="active = i"
                >
                    <span class="min-w-0">
                        <span class="block truncate font-medium">{{ p.name }}</span>
                        <span v-if="p.category" class="block text-[11px] text-muted-foreground">{{ p.category }}</span>
                    </span>
                    <span class="flex shrink-0 items-center gap-2 text-xs text-muted-foreground">
                        {{ peso(p.price) }}
                        <span :class="['grid h-6 w-6 place-items-center rounded-full', inList(p.id) ? 'bg-primary text-primary-foreground' : 'border']"><Plus class="h-3.5 w-3.5" /></span>
                    </span>
                </li>
            </ul>
            <div v-else-if="open && query" class="absolute left-0 right-0 top-full z-20 mt-1 rounded-lg border bg-popover p-3 text-sm text-muted-foreground shadow-xl">
                No product matches "{{ query }}".
            </div>
        </div>

        <!-- Picked -->
        <TransitionGroup v-if="withQuantity" tag="div" name="pp" class="space-y-1.5">
            <div v-for="l in modelValue" :key="l.product_id" class="flex items-center gap-2 rounded-lg border bg-card px-2.5 py-2 shadow-sm">
                <Package class="h-4 w-4 shrink-0 text-muted-foreground" />
                <span class="min-w-0 flex-1">
                    <span class="block truncate text-sm font-semibold">{{ byId.get(l.product_id)?.name ?? 'Product' }}</span>
                    <span class="block text-[11px] text-muted-foreground">{{ peso((byId.get(l.product_id)?.price ?? 0) * l.quantity) }}</span>
                </span>
                <div class="flex items-center rounded-full border">
                    <button type="button" class="grid h-7 w-7 place-items-center rounded-full hover:bg-muted disabled:opacity-40" :disabled="l.quantity <= 1" aria-label="Less" @click="setQty(l.product_id, l.quantity - 1)"><Minus class="h-3.5 w-3.5" /></button>
                    <span class="w-6 text-center text-sm font-bold tabular-nums">{{ l.quantity }}</span>
                    <button type="button" class="grid h-7 w-7 place-items-center rounded-full hover:bg-muted" aria-label="More" @click="setQty(l.product_id, l.quantity + 1)"><Plus class="h-3.5 w-3.5" /></button>
                </div>
                <button type="button" class="grid h-7 w-7 place-items-center rounded-full text-muted-foreground hover:bg-red-500/10 hover:text-red-500" :aria-label="`Remove ${byId.get(l.product_id)?.name}`" @click="remove(l.product_id)"><X class="h-4 w-4" /></button>
            </div>
        </TransitionGroup>
        <div v-else class="flex flex-wrap gap-1.5">
            <span v-for="l in modelValue" :key="l.product_id" class="inline-flex items-center gap-1 rounded-full border bg-card py-1 pl-3 pr-1 text-xs font-semibold shadow-sm">
                {{ byId.get(l.product_id)?.name ?? 'Product' }}
                <button type="button" class="grid h-5 w-5 place-items-center rounded-full hover:bg-muted" :aria-label="`Remove ${byId.get(l.product_id)?.name}`" @click="remove(l.product_id)"><X class="h-3 w-3" /></button>
            </span>
        </div>
    </div>
</template>

<style scoped>
.pp-enter-active, .pp-leave-active { transition: opacity 0.2s, transform 0.2s; }
.pp-enter-from, .pp-leave-to { opacity: 0; transform: translateY(-4px); }
</style>
