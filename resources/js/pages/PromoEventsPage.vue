<script setup lang="ts">
import { ref, reactive, onMounted, computed } from 'vue'
import { Head } from '@inertiajs/vue3'
import { toast } from 'vue-sonner'
import api from '@/utils/api'
import { Sparkles, Plus, Pencil, Trash2, X, Copy, Users, Stamp, Receipt, Link2, Gift } from 'lucide-vue-next'

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Dashboard', href: '/dashboard' },
            { title: 'Promos & Events', href: '/promos' },
        ],
    },
})

type PromoType = 'stamp_card' | 'discount' | 'event'
interface PromoEvent {
    id: number; name: string; slug: string; type: PromoType
    description: string | null; terms: string | null
    starts_at: string; ends_at: string; claim_grace_days: number
    stamps_required: number | null; reward_description: string | null
    eligible_category_ids: number[]; max_stamps_per_order: number | null
    accent_color: string | null; is_active: boolean; status: string
    claims_count: number; stamps_count: number; customers_count?: number; redemptions_count: number
}
interface Claim { id: number; order_id: number; stamps: number; customer: { name: string; email: string } | null; claimed_at: string }

const props = defineProps<{ categories: { id: number; name: string }[]; registrationUrl: string }>()

const events = ref<PromoEvent[]>([])
const loading = ref(true)

const typeLabel: Record<PromoType, string> = { stamp_card: 'Stamp card', discount: 'Promo / discount', event: 'Event' }
const statusClass = (s: string) => ({
    running: 'bg-green-100 text-green-700 dark:bg-green-950/40 dark:text-green-300',
    claim_window: 'bg-amber-100 text-amber-700 dark:bg-amber-950/40 dark:text-amber-300',
    upcoming: 'bg-blue-100 text-blue-700 dark:bg-blue-950/40 dark:text-blue-300',
}[s] ?? 'bg-muted text-muted-foreground')
const statusLabel = (s: string) => ({ running: 'Running', claim_window: 'Claim window', upcoming: 'Upcoming', ended: 'Ended', inactive: 'Inactive' }[s] ?? s)
const fmtDate = (v: string) => new Date(v).toLocaleString('en-PH', { month: 'short', day: 'numeric', year: 'numeric', hour: 'numeric', minute: '2-digit' })

async function load() {
    loading.value = true
    try {
        events.value = (await api.get('/api/v1/promo-events')).data.data
    } catch {
        toast.error('Could not load promos.')
    } finally {
        loading.value = false
    }
}
onMounted(load)

// ── Create / edit ───────────────────────────────────────────────────────────
const blank = () => ({
    id: null as number | null,
    name: '', type: 'stamp_card' as PromoType, description: '', terms: '',
    starts_at: '', ends_at: '', claim_grace_days: 0,
    stamps_required: 10 as number | null, reward_description: '',
    eligible_category_ids: [] as number[], max_stamps_per_order: null as number | null,
    accent_color: '#c99258', is_active: true,
})
const form = reactive(blank())
const showForm = ref(false)
const saving = ref(false)
const errors = ref<Record<string, string[]>>({})

function openCreate() {
    Object.assign(form, blank())
    errors.value = {}
    showForm.value = true
}
function openEdit(e: PromoEvent) {
    Object.assign(form, blank(), {
        ...e,
        description: e.description ?? '', terms: e.terms ?? '', reward_description: e.reward_description ?? '',
        accent_color: e.accent_color ?? '#c99258',
    })
    errors.value = {}
    showForm.value = true
}
async function save() {
    saving.value = true
    errors.value = {}
    const payload = { ...form, stamps_required: form.type === 'stamp_card' ? form.stamps_required : null }
    try {
        if (form.id) await api.put(`/api/v1/promo-events/${form.id}`, payload)
        else await api.post('/api/v1/promo-events', payload)
        toast.success(form.id ? 'Promo updated.' : 'Promo created.')
        showForm.value = false
        await load()
    } catch (e: any) {
        errors.value = e.response?.data?.errors ?? {}
        toast.error(e.response?.data?.message ?? 'Could not save.')
    } finally {
        saving.value = false
    }
}
async function remove(e: PromoEvent) {
    if (!window.confirm(`Delete "${e.name}"? Events with claims are deactivated instead.`)) return
    try {
        const res = await api.delete(`/api/v1/promo-events/${e.id}`)
        toast.success(res.data.message)
        await load()
    } catch {
        toast.error('Could not delete.')
    }
}
function toggleCategory(id: number) {
    const i = form.eligible_category_ids.indexOf(id)
    if (i === -1) form.eligible_category_ids.push(id)
    else form.eligible_category_ids.splice(i, 1)
}

// ── Claims ──────────────────────────────────────────────────────────────────
const claimsFor = ref<PromoEvent | null>(null)
const claims = ref<Claim[]>([])
async function openClaims(e: PromoEvent) {
    claimsFor.value = e
    claims.value = []
    try {
        claims.value = (await api.get(`/api/v1/promo-events/${e.id}/claims`)).data.data
    } catch {
        toast.error('Could not load claims.')
    }
}

async function copyLink() {
    try {
        await navigator.clipboard.writeText(props.registrationUrl)
        toast.success('Registration link copied.')
    } catch {
        toast.error('Copy failed — select the link and copy it manually.')
    }
}

const categoryNames = (ids: number[]) =>
    ids.length ? props.categories.filter((c) => ids.includes(c.id)).map((c) => c.name).join(', ') : 'All items'
const err = (k: string) => errors.value[k]?.[0]
const field = 'w-full rounded-md border bg-background px-3 py-2 text-sm outline-none focus:ring-2 focus:ring-primary/40'
const hasEvents = computed(() => events.value.length > 0)
</script>

<template>
    <Head title="Promos & Events" />

    <div class="p-4 md:p-6 space-y-5">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <h1 class="text-2xl font-black flex items-center gap-2"><Sparkles class="h-6 w-6 text-primary" /> Promos &amp; Events</h1>
                <p class="text-sm text-muted-foreground">Guests scan their receipt QR and log in to collect stamps (1 item = 1 stamp; each receipt once). When a card is full, scan the QR on the customer's card to give the reward.</p>
            </div>
            <button type="button" class="rounded-lg bg-primary px-4 py-2 text-sm font-bold text-primary-foreground flex items-center gap-1.5 hover:opacity-90" @click="openCreate">
                <Plus class="h-4 w-4" /> New promo
            </button>
        </div>

        <!-- Customer registration link -->
        <div class="rounded-xl border bg-card p-4 flex flex-wrap items-center gap-3">
            <Link2 class="h-5 w-5 text-primary shrink-0" />
            <div class="min-w-0 flex-1">
                <p class="text-sm font-semibold">Customer registration link</p>
                <p class="text-xs text-muted-foreground">Creates customer accounts only — no staff access. Share it on posters, social media, or a table QR.</p>
                <code class="mt-1 block truncate text-xs">{{ registrationUrl }}</code>
            </div>
            <button type="button" class="rounded-lg border px-3 py-2 text-sm font-semibold flex items-center gap-1.5 hover:bg-muted" @click="copyLink">
                <Copy class="h-4 w-4" /> Copy
            </button>
        </div>

        <div v-if="loading" class="text-sm text-muted-foreground">Loading…</div>
        <div v-else-if="!hasEvents" class="rounded-xl border bg-card p-8 text-center text-sm text-muted-foreground">
            No promos yet. Create one to start giving stamps.
        </div>

        <div v-else class="grid gap-4 md:grid-cols-2">
            <div v-for="e in events" :key="e.id" class="rounded-xl border bg-card shadow-sm overflow-hidden" :style="{ borderTop: `4px solid ${e.accent_color || '#c99258'}` }">
                <div class="p-4 space-y-3">
                    <div class="flex items-start justify-between gap-2">
                        <div class="min-w-0">
                            <p class="text-[11px] font-bold uppercase tracking-wider text-muted-foreground">{{ typeLabel[e.type] }}</p>
                            <p class="font-black text-lg leading-tight">{{ e.name }}</p>
                        </div>
                        <span :class="['rounded-full px-2 py-0.5 text-xs font-semibold shrink-0', statusClass(e.status)]">{{ statusLabel(e.status) }}</span>
                    </div>
                    <p class="text-xs text-muted-foreground">
                        {{ fmtDate(e.starts_at) }} → {{ fmtDate(e.ends_at) }}
                        <template v-if="e.claim_grace_days"> · +{{ e.claim_grace_days }}d to claim</template>
                    </p>
                    <p v-if="e.type === 'stamp_card'" class="text-sm">
                        <b>{{ e.stamps_required }} stamps</b> = {{ e.reward_description || 'reward' }}
                        <span class="block text-xs text-muted-foreground">Counts: {{ categoryNames(e.eligible_category_ids) }}<template v-if="e.max_stamps_per_order"> · max {{ e.max_stamps_per_order }}/receipt</template></span>
                    </p>
                    <div class="grid grid-cols-4 gap-2 text-center">
                        <div class="rounded-lg bg-muted/60 py-2"><Receipt class="mx-auto h-4 w-4 text-muted-foreground" /><p class="font-black">{{ e.claims_count }}</p><p class="text-[10px] uppercase text-muted-foreground">Receipts</p></div>
                        <div class="rounded-lg bg-muted/60 py-2"><Stamp class="mx-auto h-4 w-4 text-muted-foreground" /><p class="font-black">{{ e.stamps_count }}</p><p class="text-[10px] uppercase text-muted-foreground">Stamps</p></div>
                        <div class="rounded-lg bg-muted/60 py-2"><Users class="mx-auto h-4 w-4 text-muted-foreground" /><p class="font-black">{{ e.customers_count ?? 0 }}</p><p class="text-[10px] uppercase text-muted-foreground">Customers</p></div>
                        <div class="rounded-lg bg-muted/60 py-2"><Gift class="mx-auto h-4 w-4 text-muted-foreground" /><p class="font-black">{{ e.redemptions_count }}</p><p class="text-[10px] uppercase text-muted-foreground">Rewards</p></div>
                    </div>
                    <div class="flex gap-2">
                        <button type="button" class="flex-1 rounded-lg border px-3 py-1.5 text-sm font-semibold hover:bg-muted" @click="openClaims(e)">Claims</button>
                        <button type="button" class="rounded-lg border px-3 py-1.5 hover:bg-muted" aria-label="Edit" @click="openEdit(e)"><Pencil class="h-4 w-4" /></button>
                        <button type="button" class="rounded-lg border px-3 py-1.5 text-red-600 hover:bg-red-50 dark:hover:bg-red-950/30" aria-label="Delete" @click="remove(e)"><Trash2 class="h-4 w-4" /></button>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Create / edit modal -->
    <div v-if="showForm" class="fixed inset-0 z-50 flex items-end sm:items-center justify-center bg-black/50 p-0 sm:p-4" @click.self="showForm = false">
        <form class="w-full sm:max-w-lg max-h-[92vh] overflow-y-auto rounded-t-2xl sm:rounded-2xl bg-card p-5 space-y-4" @submit.prevent="save">
            <div class="flex items-center justify-between">
                <h2 class="text-lg font-black">{{ form.id ? 'Edit promo' : 'New promo' }}</h2>
                <button type="button" aria-label="Close" @click="showForm = false"><X class="h-5 w-5" /></button>
            </div>

            <div class="space-y-1">
                <label class="text-xs font-medium">Name</label>
                <input v-model="form.name" required :class="field" />
                <p v-if="err('name')" class="text-xs text-red-600">{{ err('name') }}</p>
            </div>
            <div class="space-y-1">
                <label class="text-xs font-medium">Type</label>
                <select v-model="form.type" :class="field">
                    <option value="stamp_card">Stamp card (earn stamps from receipts)</option>
                    <option value="discount">Promo / discount (info card)</option>
                    <option value="event">Event (info card)</option>
                </select>
            </div>
            <div class="grid grid-cols-2 gap-3">
                <div class="space-y-1">
                    <label class="text-xs font-medium">Starts</label>
                    <input v-model="form.starts_at" type="datetime-local" required :class="field" />
                    <p v-if="err('starts_at')" class="text-xs text-red-600">{{ err('starts_at') }}</p>
                </div>
                <div class="space-y-1">
                    <label class="text-xs font-medium">Ends</label>
                    <input v-model="form.ends_at" type="datetime-local" required :class="field" />
                    <p v-if="err('ends_at')" class="text-xs text-red-600">{{ err('ends_at') }}</p>
                </div>
            </div>
            <div class="space-y-1">
                <label class="text-xs font-medium">Description</label>
                <textarea v-model="form.description" rows="2" :class="field" />
            </div>

            <template v-if="form.type === 'stamp_card'">
                <div class="grid grid-cols-2 gap-3">
                    <div class="space-y-1">
                        <label class="text-xs font-medium">Stamps for reward</label>
                        <input v-model.number="form.stamps_required" type="number" min="1" max="100" required :class="field" />
                        <p v-if="err('stamps_required')" class="text-xs text-red-600">{{ err('stamps_required') }}</p>
                    </div>
                    <div class="space-y-1">
                        <label class="text-xs font-medium">Max stamps / receipt</label>
                        <input v-model.number="form.max_stamps_per_order" type="number" min="1" placeholder="No limit" :class="field" />
                    </div>
                </div>
                <div class="space-y-1">
                    <label class="text-xs font-medium">Reward</label>
                    <input v-model="form.reward_description" placeholder="e.g. 1 free regular coffee" :class="field" />
                </div>
                <div class="space-y-1">
                    <label class="text-xs font-medium">Days after end to still claim</label>
                    <input v-model.number="form.claim_grace_days" type="number" min="0" max="365" :class="field" />
                </div>
                <div class="space-y-1">
                    <p class="text-xs font-medium">Items that earn stamps <span class="text-muted-foreground">(none selected = all items)</span></p>
                    <div class="flex flex-wrap gap-1.5">
                        <button
                            v-for="c in categories" :key="c.id" type="button"
                            :class="['rounded-full border px-2.5 py-1 text-xs font-medium', form.eligible_category_ids.includes(c.id) ? 'bg-primary text-primary-foreground border-primary' : 'hover:bg-muted']"
                            @click="toggleCategory(c.id)"
                        >{{ c.name }}</button>
                    </div>
                </div>
            </template>

            <div class="space-y-1">
                <label class="text-xs font-medium">Terms</label>
                <textarea v-model="form.terms" rows="3" :class="field" />
            </div>
            <div class="flex items-center justify-between gap-3">
                <label class="flex items-center gap-2 text-sm"><input v-model="form.accent_color" type="color" class="h-8 w-10 rounded border" /> Card color</label>
                <label class="flex items-center gap-2 text-sm"><input v-model="form.is_active" type="checkbox" /> Active</label>
            </div>

            <button type="submit" :disabled="saving" class="w-full rounded-lg bg-primary px-4 py-3 text-sm font-bold text-primary-foreground hover:opacity-90 disabled:opacity-60">
                {{ saving ? 'Saving…' : 'Save promo' }}
            </button>
        </form>
    </div>

    <!-- Claims modal -->
    <div v-if="claimsFor" class="fixed inset-0 z-50 flex items-end sm:items-center justify-center bg-black/50 p-0 sm:p-4" @click.self="claimsFor = null">
        <div class="w-full sm:max-w-lg max-h-[85vh] overflow-y-auto rounded-t-2xl sm:rounded-2xl bg-card p-5 space-y-3">
            <div class="flex items-center justify-between">
                <h2 class="text-lg font-black">Claims · {{ claimsFor.name }}</h2>
                <button type="button" aria-label="Close" @click="claimsFor = null"><X class="h-5 w-5" /></button>
            </div>
            <p v-if="!claims.length" class="text-sm text-muted-foreground">No receipts claimed yet.</p>
            <div v-else class="divide-y rounded-lg border text-sm">
                <div v-for="c in claims" :key="c.id" class="flex items-center justify-between gap-3 px-3 py-2">
                    <div class="min-w-0">
                        <p class="font-semibold truncate">{{ c.customer?.name ?? '—' }}</p>
                        <p class="text-xs text-muted-foreground truncate">{{ c.customer?.email }} · Order #{{ c.order_id }} · {{ c.claimed_at }}</p>
                    </div>
                    <span class="font-black shrink-0">+{{ c.stamps }}</span>
                </div>
            </div>
        </div>
    </div>
</template>
