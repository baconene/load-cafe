<script setup lang="ts">
import { ref, reactive, onMounted, onBeforeUnmount, computed } from 'vue'
import { Head, Link } from '@inertiajs/vue3'
import { toast } from 'vue-sonner'
import api from '@/utils/api'
import { promoAccent, onAccent, alpha } from '@/lib/promoColor'
import ProductPicker, { type PickerProduct, type PickedLine } from '@/components/promo/ProductPicker.vue'
import QRCode from 'qrcode'
import {
    Sparkles, Plus, Pencil, Trash2, X, Copy, Users, Stamp, Receipt, Gift, ChevronRight, ChevronDown,
    ScanLine, RefreshCw, Search, CalendarClock, Tag, PartyPopper, Coffee, Check, Link2,
    QrCode, Download, ExternalLink, Share2,
    ImagePlus,
} from 'lucide-vue-next'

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
    reward_product_ids: number[]; reward_cash_amount: number | null
    reward_discount_percent: number; reward_discount_cap: number | null
    accent_color: string | null; stamp_icon_url?: string | null; is_active: boolean; status: string
    claims_count: number; stamps_count: number; customers_count?: number; redemptions_count: number
}
interface Claim { id: number; order_id: number; stamps: number; customer: { name: string; email: string } | null; claimed_at: string }

const props = defineProps<{ categories: { id: number; name: string }[]; products: PickerProduct[]; registrationUrl: string }>()

const events = ref<PromoEvent[]>([])
const loading = ref(true)
const refreshing = ref(false)

const typeLabel: Record<PromoType, string> = { stamp_card: 'Stamp card', discount: 'Promo / discount', event: 'Event' }
const typeIcon = (t: PromoType) => (t === 'stamp_card' ? Stamp : t === 'discount' ? Tag : PartyPopper)
const statusLabel = (s: string) => ({ running: 'Running', claim_window: 'Claim window', upcoming: 'Upcoming', ended: 'Ended', inactive: 'Inactive' }[s] ?? s)
const fmtDate = (v: string) => new Date(v).toLocaleDateString('en-PH', { month: 'short', day: 'numeric', year: 'numeric' })
const fmtDateTime = (v: string) => new Date(v).toLocaleString('en-PH', { month: 'short', day: 'numeric', year: 'numeric', hour: 'numeric', minute: '2-digit' })

async function load(quiet = false) {
    if (quiet) refreshing.value = true
    else loading.value = true
    try {
        events.value = (await api.get('/api/v1/promo-events')).data.data
    } catch {
        toast.error('Could not load promos.')
    } finally {
        loading.value = false
        refreshing.value = false
    }
}
onMounted(() => load())

// ── Summary metrics ─────────────────────────────────────────────────────────
const metrics = computed(() => {
    const live = events.value.filter((e) => e.status === 'running' || e.status === 'claim_window')
    return {
        live: live.length,
        stamps: events.value.reduce((n, e) => n + e.stamps_count, 0),
        receipts: events.value.reduce((n, e) => n + e.claims_count, 0),
        customers: events.value.reduce((n, e) => n + (e.customers_count ?? 0), 0),
        rewards: events.value.reduce((n, e) => n + e.redemptions_count, 0),
    }
})

// ── List filter ─────────────────────────────────────────────────────────────
type ListFilter = 'all' | 'live' | 'upcoming' | 'ended'
const listFilter = ref<ListFilter>('all')
const listSearch = ref('')
const groupOf = (e: PromoEvent): ListFilter =>
    e.status === 'running' || e.status === 'claim_window' ? 'live' : e.status === 'upcoming' ? 'upcoming' : 'ended'
const listCounts = computed(() => ({
    all: events.value.length,
    live: events.value.filter((e) => groupOf(e) === 'live').length,
    upcoming: events.value.filter((e) => groupOf(e) === 'upcoming').length,
    ended: events.value.filter((e) => groupOf(e) === 'ended').length,
}))
const visibleEvents = computed(() => {
    const q = listSearch.value.trim().toLowerCase()
    return events.value.filter((e) =>
        (listFilter.value === 'all' || groupOf(e) === listFilter.value) &&
        (!q || e.name.toLowerCase().includes(q) || (e.reward_description ?? '').toLowerCase().includes(q)))
})
const listTabs: { key: ListFilter; label: string }[] = [
    { key: 'all', label: 'All' }, { key: 'live', label: 'Live' }, { key: 'upcoming', label: 'Upcoming' }, { key: 'ended', label: 'Ended' },
]

// Time through the promo period
function period(e: PromoEvent) {
    const s = new Date(e.starts_at).getTime()
    const end = new Date(e.ends_at).getTime()
    const now = Date.now()
    const pct = Math.max(0, Math.min(100, ((now - s) / Math.max(1, end - s)) * 100))
    const day = 86_400_000
    let label: string
    if (now < s) label = `Starts in ${Math.ceil((s - now) / day)} day${Math.ceil((s - now) / day) === 1 ? '' : 's'}`
    else if (now <= end) {
        const left = Math.ceil((end - now) / day)
        label = left <= 1 ? 'Ends today' : `${left} days left`
    } else label = `Ended ${fmtDate(e.ends_at)}`
    return { pct, label }
}
const accentOf = (e: { accent_color: string | null }) => promoAccent(e.accent_color)

// ── Create / edit ───────────────────────────────────────────────────────────
const SWATCHES = ['#cf9a65', '#c3441c', '#8b5a3c', '#6f8f5e', '#b5476b', '#3f7ea6', '#d4a017']
const blank = () => ({
    id: null as number | null,
    name: '', type: 'stamp_card' as PromoType, description: '', terms: '',
    starts_at: '', ends_at: '', claim_grace_days: 0,
    stamps_required: 10 as number | null, reward_description: '',
    eligible_category_ids: [] as number[], max_stamps_per_order: null as number | null,
    reward_product_ids: [] as number[], reward_cash_amount: null as number | null,
    reward_discount_percent: 100 as number, reward_discount_cap: null as number | null,
    accent_color: '#cf9a65', is_active: true,
})
const form = reactive(blank())

// ── Stamp icon: chosen file is uploaded right after the promo saves ──
const iconCurrent = ref<string | null>(null)   // saved URL
const iconFile = ref<File | null>(null)          // picked, not uploaded yet
const iconPreview = ref<string | null>(null)     // object URL of iconFile
const iconRemove = ref(false)
const iconInput = ref<HTMLInputElement | null>(null)
const shownIcon = computed(() => iconPreview.value ?? (iconRemove.value ? null : iconCurrent.value))
function resetIcon(url: string | null = null) {
    if (iconPreview.value) URL.revokeObjectURL(iconPreview.value)
    iconCurrent.value = url; iconFile.value = null; iconPreview.value = null; iconRemove.value = false
    if (iconInput.value) iconInput.value.value = ''
}
function pickIcon(ev: Event) {
    const f = (ev.target as HTMLInputElement).files?.[0]
    if (!f) return
    if (!['image/png', 'image/jpeg', 'image/webp'].includes(f.type)) { toast.error('Use a PNG, JPG or WebP image.'); return }
    if (f.size > 1024 * 1024) { toast.error('Image must be 1 MB or smaller.'); return }
    if (iconPreview.value) URL.revokeObjectURL(iconPreview.value)
    iconFile.value = f
    iconPreview.value = URL.createObjectURL(f)
    iconRemove.value = false
}
function clearIcon() {
    if (iconPreview.value) URL.revokeObjectURL(iconPreview.value)
    iconFile.value = null; iconPreview.value = null
    iconRemove.value = !!iconCurrent.value
    if (iconInput.value) iconInput.value.value = ''
}
async function syncIcon(id: number) {
    if (iconFile.value) {
        const fd = new FormData()
        fd.append('icon', iconFile.value)
        await api.post(`/api/v1/promo-events/${id}/stamp-icon`, fd, { headers: { 'Content-Type': 'multipart/form-data' } })
    } else if (iconRemove.value) {
        await api.delete(`/api/v1/promo-events/${id}/stamp-icon`)
    }
}
const showForm = ref(false)
const saving = ref(false)
const errors = ref<Record<string, string[]>>({})

function openCreate() {
    Object.assign(form, blank())
    resetIcon()
    errors.value = {}
    showForm.value = true
}
function openEdit(e: PromoEvent) {
    Object.assign(form, blank(), {
        ...e,
        eligible_category_ids: [...e.eligible_category_ids],
        reward_product_ids: [...(e.reward_product_ids ?? [])],
        description: e.description ?? '', terms: e.terms ?? '', reward_description: e.reward_description ?? '',
        accent_color: e.accent_color ?? '#cf9a65',
    })
    resetIcon(e.stamp_icon_url ?? null)
    errors.value = {}
    showForm.value = true
}
async function save() {
    saving.value = true
    errors.value = {}
    const payload = { ...form, stamps_required: form.type === 'stamp_card' ? form.stamps_required : null }
    try {
        const res = form.id
            ? await api.put(`/api/v1/promo-events/${form.id}`, payload)
            : await api.post('/api/v1/promo-events', payload)
        try {
            await syncIcon(res.data.data.id)
        } catch (e: any) {
            const msg = e.response?.data?.errors?.icon?.[0] ?? e.response?.data?.message ?? 'upload failed'
            toast.error(`Promo saved, but the stamp icon wasn't: ${msg}`)
        }
        toast.success(form.id ? 'Promo updated.' : 'Promo created.')
        showForm.value = false
        await load(true)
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
        await load(true)
    } catch {
        toast.error('Could not delete.')
    }
}
function toggleCategory(id: number) {
    const i = form.eligible_category_ids.indexOf(id)
    if (i === -1) form.eligible_category_ids.push(id)
    else form.eligible_category_ids.splice(i, 1)
}
// Default reward products, shown in the picker as lines (no quantities here)
const rewardLines = computed<PickedLine[]>({
    get: () => form.reward_product_ids.map((id) => ({ product_id: id, quantity: 1 })),
    set: (lines) => { form.reward_product_ids = lines.map((l) => l.product_id) },
})
const productName = (id: number) => props.products.find((p) => p.id === id)?.name ?? 'Product'
const coverageLabel = (pct: number | null | undefined, cap: number | null | undefined) => {
    const p = pct ?? 100
    if (cap != null) return `${p}% covered, up to ₱${Number(cap).toLocaleString('en-PH')}`
    return p === 100 ? 'Free (100% covered)' : `${p}% off`
}
const coverageExample = computed(() => {
    const price = 250
    const pct = Math.max(0, Math.min(100, form.reward_discount_percent ?? 100))
    let d = (price * pct) / 100
    if (form.reward_discount_cap != null && (form.reward_discount_cap as unknown) !== '') d = Math.min(d, Number(form.reward_discount_cap))
    const pays = Math.max(0, price - d)
    return `e.g. a ₱${price} order → ₱${d.toFixed(0)} off, customer pays ${pays > 0 ? `₱${pays.toFixed(0)}` : 'nothing'}`
})
const previewAccent = computed(() => promoAccent(form.accent_color))
const previewFilled = computed(() => Math.min(form.stamps_required ?? 10, Math.max(1, Math.round((form.stamps_required ?? 10) * 0.4))))

// ── Promo detail: customers & receipts ──────────────────────────────────────
type CustomerStatus = 'reward_ready' | 'claimed' | 'in_progress'
interface Progress {
    total_stamps: number; stamps_required: number; rewards_unlocked: number
    rewards_redeemed: number; rewards_available: number; current_card: number; next_card_stamps: number
    card_number: number; claimable_card: number | null
}
interface PromoCustomer {
    id: number; name: string; email: string; phone: string | null; receipts: number
    status: CustomerStatus; progress: Progress; last_claimed_at: string | null; last_redeemed_at: string | null
}
interface CustomerDetail {
    receipts: { order_id: number; stamps: number; claimed_at: string }[]
    rewards: { card_number: number; reward: string | null; items: { name: string; quantity: number }[]; cash: number; order_id: number | null; cashier: string | null; redeemed_at: string }[]
}

const detailFor = ref<PromoEvent | null>(null)
const detailTab = ref<'customers' | 'receipts'>('customers')
const customers = ref<PromoCustomer[]>([])
const claims = ref<Claim[]>([])
const detailLoading = ref(false)
const statusFilter = ref<'all' | CustomerStatus>('all')
const search = ref('')
const expanded = ref<number | null>(null)
const customerDetail = ref<Record<number, CustomerDetail>>({})

async function openDetail(e: PromoEvent) {
    detailFor.value = e
    detailTab.value = 'customers'
    statusFilter.value = 'all'
    search.value = ''
    expanded.value = null
    customerDetail.value = {}
    customers.value = []
    claims.value = []
    detailLoading.value = true
    try {
        const [c, r] = await Promise.all([
            api.get(`/api/v1/promo-events/${e.id}/customers`),
            api.get(`/api/v1/promo-events/${e.id}/claims`),
        ])
        customers.value = c.data.data
        claims.value = r.data.data
    } catch {
        toast.error('Could not load this promo\'s customers.')
    } finally {
        detailLoading.value = false
    }
}

async function toggleCustomer(c: PromoCustomer) {
    expanded.value = expanded.value === c.id ? null : c.id
    if (expanded.value && !customerDetail.value[c.id] && detailFor.value) {
        try {
            customerDetail.value[c.id] = (await api.get(`/api/v1/promo-events/${detailFor.value.id}/customers/${c.id}`)).data.data
        } catch {
            toast.error('Could not load customer history.')
        }
    }
}

const statusCounts = computed(() => ({
    all: customers.value.length,
    reward_ready: customers.value.filter((c) => c.status === 'reward_ready').length,
    claimed: customers.value.filter((c) => c.status === 'claimed').length,
    in_progress: customers.value.filter((c) => c.status === 'in_progress').length,
}))
const filteredCustomers = computed(() => {
    const q = search.value.trim().toLowerCase()
    return customers.value.filter((c) =>
        (statusFilter.value === 'all' || c.status === statusFilter.value) &&
        (!q || c.name.toLowerCase().includes(q) || c.email.toLowerCase().includes(q) || (c.phone ?? '').includes(q)))
})
const customerStatusLabel: Record<CustomerStatus, string> = { reward_ready: 'Reward ready', claimed: 'Reward claimed', in_progress: 'In progress' }
const filterChips: { key: 'all' | CustomerStatus; label: string }[] = [
    { key: 'all', label: 'All' },
    { key: 'reward_ready', label: 'Reward ready' },
    { key: 'claimed', label: 'Claimed' },
    { key: 'in_progress', label: 'In progress' },
]
const initials = (n: string) => n.trim().split(/\s+/).slice(0, 2).map((w) => w[0]?.toUpperCase()).join('')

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

// ── Public "how to join" page: own link + QR per promo ──────────────────────
const shareFor = ref<PromoEvent | null>(null)
const shareQr = ref('')
const publicUrl = (e: PromoEvent) => `${window.location.origin}/promo/${e.slug}`
async function openShare(e: PromoEvent) {
    shareFor.value = e
    shareQr.value = ''
    shareQr.value = await QRCode.toDataURL(publicUrl(e), { width: 900, margin: 2, errorCorrectionLevel: 'M', color: { dark: '#19120f', light: '#ffffff' } })
}
async function copyPublic() {
    if (!shareFor.value) return
    try {
        await navigator.clipboard.writeText(publicUrl(shareFor.value))
        toast.success('Link copied.')
    } catch {
        toast.error('Copy failed — select the link and copy it manually.')
    }
}
async function sharePublic() {
    if (!shareFor.value) return
    const e = shareFor.value
    try {
        if (navigator.share) await navigator.share({ title: e.name, text: `How to join ${e.name}`, url: publicUrl(e) })
        else await copyPublic()
    } catch { /* cancelled */ }
}
function downloadQr() {
    if (!shareFor.value || !shareQr.value) return
    const a = document.createElement('a')
    a.href = shareQr.value
    a.download = `${shareFor.value.slug}-qr.png`
    a.click()
}

// Esc closes whatever is open
function onKey(e: KeyboardEvent) {
    if (e.key !== 'Escape') return
    if (shareFor.value) shareFor.value = null
    else if (showForm.value) showForm.value = false
    else if (detailFor.value) detailFor.value = null
}
onMounted(() => window.addEventListener('keydown', onKey))
onBeforeUnmount(() => window.removeEventListener('keydown', onKey))
</script>

<template>
    <Head title="Promos & Events" />

    <div class="promo-admin">
        <!-- Heading -->
        <header class="pa-heading pa-rise">
            <div>
                <p class="eyebrow"><Sparkles class="h-3 w-3" /> PROMOS &amp; EVENTS · LOYALTY</p>
                <h1>Stamp cards &amp; <em>promos</em></h1>
                <p class="intro">Guests scan their receipt QR to collect stamps — 1 item = 1 stamp, each receipt once. When a card is full, scan the customer's reward QR to approve it.</p>
            </div>
            <div class="heading-meta">
                <button type="button" class="pa-btn-outline" :disabled="refreshing" aria-label="Refresh" @click="load(true)">
                    <RefreshCw class="h-3.5 w-3.5" :class="refreshing && 'animate-spin'" /> <span class="pa-hide-sm">Refresh</span>
                </button>
            </div>
        </header>

        <!-- Reward desk -->
        <section class="work-bar pa-rise" style="animation-delay: 60ms">
            <div class="work-bar-copy">
                <strong>Reward desk</strong>
                <span>Scan a completed stamp card to give the reward, or share the sign-up link so more guests collect stamps.</span>
            </div>
            <div class="work-actions">
                <Link href="/promos/scan" class="primary-action"><ScanLine class="h-4 w-4" /> Scan reward</Link>
                <button type="button" class="secondary-action" @click="copyLink"><Link2 class="h-4 w-4" /> Copy sign-up link</button>
                <button type="button" class="secondary-action" @click="openCreate"><Plus class="h-4 w-4" /> New promo</button>
            </div>
        </section>

        <!-- Metrics -->
        <section class="metric-grid pa-rise" style="animation-delay: 120ms">
            <div class="metric">
                <p>Live promos</p>
                <strong>{{ loading ? '—' : metrics.live }}</strong>
                <span>Running or still claimable</span>
            </div>
            <div class="metric metric-featured">
                <p>Stamps given</p>
                <strong>{{ loading ? '—' : metrics.stamps.toLocaleString() }}</strong>
                <span>From {{ metrics.receipts.toLocaleString() }} claimed receipts</span>
            </div>
            <div class="metric">
                <p>Customer cards</p>
                <strong>{{ loading ? '—' : metrics.customers.toLocaleString() }}</strong>
                <span>Customers collecting, per promo</span>
            </div>
            <div class="metric">
                <p>Rewards given</p>
                <strong>{{ loading ? '—' : metrics.rewards.toLocaleString() }}</strong>
                <span>Approved at the counter</span>
            </div>
        </section>

        <!-- Promos panel -->
        <section class="panel pa-rise" style="animation-delay: 180ms">
            <div class="panel-heading">
                <div>
                    <p class="eyebrow">ALL PROMOS</p>
                    <h2>Promos &amp; events <span class="count-badge">{{ events.length }}</span></h2>
                </div>
                <label class="pa-search">
                    <Search class="h-4 w-4" />
                    <input v-model="listSearch" type="search" placeholder="Search promos" aria-label="Search promos" />
                </label>
            </div>

            <div class="pa-tabs" role="tablist" aria-label="Filter promos">
                <button
                    v-for="t in listTabs" :key="t.key" type="button" role="tab"
                    :aria-selected="listFilter === t.key" :class="['pa-tab', listFilter === t.key && 'is-on']"
                    @click="listFilter = t.key"
                >{{ t.label }} <span>{{ listCounts[t.key] }}</span></button>
            </div>

            <!-- Loading -->
            <div v-if="loading" class="pa-grid">
                <div v-for="n in 4" :key="n" class="pa-card pa-skel"><div /><div /><div /></div>
            </div>

            <!-- Empty -->
            <div v-else-if="!events.length" class="empty-state">
                <div class="empty-icon"><Coffee class="h-6 w-6" /></div>
                <p class="font-bold">No promos yet</p>
                <p class="text-sm text-[#68665f]">Create a stamp card so every cup brings guests back.</p>
                <button type="button" class="primary-action mt-3" @click="openCreate"><Plus class="h-4 w-4" /> New promo</button>
            </div>
            <div v-else-if="!visibleEvents.length" class="empty-state">
                <p class="font-bold">Nothing here</p>
                <p class="text-sm text-[#68665f]">No promos match this filter.</p>
            </div>

            <!-- Cards -->
            <TransitionGroup v-else tag="div" name="pa-list" class="pa-grid">
                <article
                    v-for="(e, i) in visibleEvents" :key="e.id"
                    role="button" tabindex="0" :aria-label="`View customers for ${e.name}`"
                    class="pa-card"
                    :style="{ '--acc': accentOf(e), '--acc-soft': alpha(accentOf(e), 0.14), '--acc-ink': onAccent(accentOf(e)), animationDelay: `${i * 50}ms` }"
                    @click="openDetail(e)" @keydown.enter.self="openDetail(e)" @keydown.space.self.prevent="openDetail(e)"
                >
                    <div class="pa-card-top">
                        <span class="pa-type"><component :is="typeIcon(e.type)" class="h-3.5 w-3.5" /> {{ typeLabel[e.type] }}</span>
                        <span :class="['status', `is-${e.status}`]"><i /> {{ statusLabel(e.status) }}</span>
                    </div>

                    <h3>{{ e.name }}</h3>
                    <p v-if="e.type === 'stamp_card'" class="pa-reward">
                        <Gift class="h-3.5 w-3.5 shrink-0" />
                        <span>
                            <b>{{ e.stamps_required }} stamps</b> = {{ e.reward_description || 'reward' }}
                            <span v-if="e.reward_product_ids?.length || e.reward_cash_amount" class="block text-[11px] text-[#777268]">
                                Gives: {{ [...(e.reward_product_ids ?? []).map(productName), ...(e.reward_cash_amount ? [`₱${e.reward_cash_amount} cash`] : [])].join(', ') }}
                            </span>
                            <span class="block text-[11px] text-[#777268]">Reward orders: {{ coverageLabel(e.reward_discount_percent, e.reward_discount_cap) }}</span>
                        </span>
                    </p>
                    <p v-else-if="e.description" class="pa-reward line-clamp-2">{{ e.description }}</p>

                    <!-- Period -->
                    <div class="pa-period">
                        <div class="flex items-center justify-between gap-2 text-[11px] text-[#68665f]">
                            <span class="flex items-center gap-1.5"><CalendarClock class="h-3.5 w-3.5" /> {{ fmtDate(e.starts_at) }} – {{ fmtDate(e.ends_at) }}</span>
                            <b class="shrink-0 whitespace-nowrap text-[#24231e]">{{ period(e).label }}</b>
                        </div>
                        <div class="pa-bar"><div :style="{ width: `${period(e).pct}%` }" /></div>
                        <p v-if="e.type === 'stamp_card'" class="text-[10px] text-[#777268]">
                            Counts: {{ categoryNames(e.eligible_category_ids) }}
                            <template v-if="e.max_stamps_per_order"> · max {{ e.max_stamps_per_order }}/receipt</template>
                            <template v-if="e.claim_grace_days"> · +{{ e.claim_grace_days }}d to claim</template>
                        </p>
                    </div>

                    <!-- Stats -->
                    <div class="pa-stats">
                        <div><Receipt class="h-3.5 w-3.5" /><b>{{ e.claims_count }}</b><span>Receipts</span></div>
                        <div><Stamp class="h-3.5 w-3.5" /><b>{{ e.stamps_count }}</b><span>Stamps</span></div>
                        <div><Users class="h-3.5 w-3.5" /><b>{{ e.customers_count ?? 0 }}</b><span>Customers</span></div>
                        <div><Gift class="h-3.5 w-3.5" /><b>{{ e.redemptions_count }}</b><span>Rewards</span></div>
                    </div>

                    <div class="pa-actions">
                        <span class="text-link">View customers <ChevronRight class="h-3.5 w-3.5 pa-arrow" /></span>
                        <div class="flex gap-1.5">
                            <button type="button" class="pa-icon-btn" aria-label="Public page and QR" title="Public page & QR" @click.stop="openShare(e)"><QrCode class="h-4 w-4" /></button>
                            <button type="button" class="pa-icon-btn" aria-label="Edit" title="Edit" @click.stop="openEdit(e)"><Pencil class="h-4 w-4" /></button>
                            <button type="button" class="pa-icon-btn is-danger" aria-label="Delete" title="Delete" @click.stop="remove(e)"><Trash2 class="h-4 w-4" /></button>
                        </div>
                    </div>
                </article>
            </TransitionGroup>
        </section>

        <!-- ── Create / edit ── -->
        <Transition name="pa-fade">
            <div v-if="showForm" class="pa-overlay" @click.self="showForm = false">
                <form class="pa-sheet pa-sheet-form" @submit.prevent="save">
                    <div class="pa-sheet-head">
                        <div>
                            <p class="eyebrow">{{ form.id ? 'EDIT PROMO' : 'NEW PROMO' }}</p>
                            <h2>{{ form.id ? form.name || 'Edit promo' : 'Create a promo' }}</h2>
                        </div>
                        <button type="button" class="pa-icon-btn" aria-label="Close" @click="showForm = false"><X class="h-5 w-5" /></button>
                    </div>

                    <div class="pa-sheet-body grid gap-4">
                        <!-- Live preview -->
                        <div class="pa-preview" :style="{ '--acc': previewAccent, '--acc-ink': onAccent(previewAccent) }" aria-hidden="true">
                            <div class="pa-preview-band">
                                <span class="text-[9px] font-black tracking-[0.2em] opacity-80">{{ typeLabel[form.type].toUpperCase() }}</span>
                                <p class="font-serif text-xl leading-tight">{{ form.name || 'Your promo name' }}</p>
                            </div>
                            <div v-if="form.type === 'stamp_card'" class="pa-preview-body">
                                <span v-for="n in Math.min(form.stamps_required ?? 10, 12)" :key="n" :class="['pa-dot', n <= previewFilled && 'is-on']">
                                    <template v-if="n <= previewFilled">
                                        <img v-if="shownIcon" :src="shownIcon" alt="" class="pa-dot-img" />
                                        <Coffee v-else class="h-2.5 w-2.5" />
                                    </template>
                                </span>
                                <p class="w-full text-[10px] text-[#7a5f4a]">{{ form.stamps_required || 10 }} stamps = {{ form.reward_description || 'reward' }}</p>
                            </div>
                            <p class="pa-preview-tag">Customer preview</p>
                        </div>

                        <div class="pa-field">
                            <label>Name</label>
                            <input v-model="form.name" required placeholder="e.g. Holiday Brew Stamp Card" />
                            <p v-if="err('name')" class="pa-err">{{ err('name') }}</p>
                        </div>

                        <div class="pa-field">
                            <label>Type</label>
                            <div class="pa-seg">
                                <button v-for="t in (['stamp_card', 'discount', 'event'] as PromoType[])" :key="t" type="button"
                                    :class="form.type === t && 'is-on'" @click="form.type = t">
                                    <component :is="typeIcon(t)" class="h-4 w-4" /> {{ t === 'stamp_card' ? 'Stamp card' : t === 'discount' ? 'Promo' : 'Event' }}
                                </button>
                            </div>
                        </div>

                        <div class="grid grid-cols-2 gap-3">
                            <div class="pa-field">
                                <label>Starts</label>
                                <input v-model="form.starts_at" type="datetime-local" required />
                                <p v-if="err('starts_at')" class="pa-err">{{ err('starts_at') }}</p>
                            </div>
                            <div class="pa-field">
                                <label>Ends</label>
                                <input v-model="form.ends_at" type="datetime-local" required />
                                <p v-if="err('ends_at')" class="pa-err">{{ err('ends_at') }}</p>
                            </div>
                        </div>

                        <div class="pa-field">
                            <label>Description</label>
                            <textarea v-model="form.description" rows="2" placeholder="Shown on the customer's card" />
                        </div>

                        <template v-if="form.type === 'stamp_card'">
                            <div class="grid grid-cols-2 gap-3">
                                <div class="pa-field">
                                    <label>Stamps for reward</label>
                                    <input v-model.number="form.stamps_required" type="number" min="1" max="100" required />
                                    <p v-if="err('stamps_required')" class="pa-err">{{ err('stamps_required') }}</p>
                                </div>
                                <div class="pa-field">
                                    <label>Max stamps / receipt</label>
                                    <input v-model.number="form.max_stamps_per_order" type="number" min="1" placeholder="No limit" />
                                </div>
                            </div>
                            <div class="pa-field">
                                <label>Reward</label>
                                <input v-model="form.reward_description" placeholder="e.g. 1 free regular coffee" />
                            </div>
                            <div class="pa-field">
                                <label>Default reward products <span class="normal-case tracking-normal font-normal text-[#777268]">(pre-filled for the cashier, who can change them)</span></label>
                                <ProductPicker v-model="rewardLines" :products="products" :with-quantity="false" input-id="default-reward-products" placeholder="Search products…" />
                            </div>
                            <div class="pa-field">
                                <label>Reward order discount <span class="normal-case tracking-normal font-normal text-[#777268]">(product rewards become an order with this discount)</span></label>
                                <div class="grid grid-cols-2 gap-3">
                                    <div class="pa-money">
                                        <input v-model.number="form.reward_discount_percent" type="number" min="0" max="100" step="1" aria-label="Discount percent" />
                                        <span>% off</span>
                                    </div>
                                    <div class="pa-money">
                                        <span>up to ₱</span>
                                        <input v-model.number="form.reward_discount_cap" type="number" min="0" step="0.01" placeholder="No cap" aria-label="Discount cap in pesos" />
                                    </div>
                                </div>
                                <div class="flex flex-wrap gap-1.5">
                                    <button type="button" :class="['pa-chip', form.reward_discount_percent === 100 && form.reward_discount_cap == null && 'is-on']" @click="form.reward_discount_percent = 100; form.reward_discount_cap = null">Free (100%)</button>
                                    <button type="button" :class="['pa-chip', form.reward_discount_percent === 50 && form.reward_discount_cap == null && 'is-on']" @click="form.reward_discount_percent = 50; form.reward_discount_cap = null">50% off</button>
                                    <button type="button" :class="['pa-chip', form.reward_discount_percent === 100 && form.reward_discount_cap === 150 && 'is-on']" @click="form.reward_discount_percent = 100; form.reward_discount_cap = 150">Free up to ₱150</button>
                                </div>
                                <p class="text-[11px] text-[#777268]">{{ coverageLabel(form.reward_discount_percent, form.reward_discount_cap) }} · {{ coverageExample }}</p>
                            </div>
                            <div class="pa-field">
                                <label>Default cash reward <span class="normal-case tracking-normal font-normal text-[#777268]">(optional · logged as an expense)</span></label>
                                <div class="pa-money">
                                    <span>₱</span>
                                    <input v-model.number="form.reward_cash_amount" type="number" min="0" step="0.01" placeholder="0.00" />
                                </div>
                            </div>
                            <div class="pa-field">
                                <label>Days after end to still claim</label>
                                <input v-model.number="form.claim_grace_days" type="number" min="0" max="365" />
                            </div>
                            <div class="pa-field">
                                <label>Items that earn stamps <span class="normal-case tracking-normal font-normal text-[#777268]">(none selected = all items)</span></label>
                                <div class="flex flex-wrap gap-1.5">
                                    <button v-for="c in categories" :key="c.id" type="button"
                                        :class="['pa-chip', form.eligible_category_ids.includes(c.id) && 'is-on']" @click="toggleCategory(c.id)">
                                        <Check v-if="form.eligible_category_ids.includes(c.id)" class="h-3 w-3" /> {{ c.name }}
                                    </button>
                                </div>
                            </div>
                        </template>

                        <div class="pa-field">
                            <label>Terms</label>
                            <textarea v-model="form.terms" rows="3" />
                        </div>

                        <div v-if="form.type === 'stamp_card'" class="pa-field">
                            <label>Stamp icon</label>
                            <div class="pa-icon-pick" :style="{ '--acc': previewAccent, '--acc-ink': onAccent(previewAccent) }">
                                <button type="button" class="pa-icon-stamp" :aria-label="shownIcon ? 'Change stamp icon' : 'Upload stamp icon'" @click="iconInput?.click()">
                                    <img v-if="shownIcon" :src="shownIcon" alt="" />
                                    <Coffee v-else class="h-7 w-7" />
                                </button>
                                <div class="min-w-0 flex-1">
                                    <p class="text-xs text-[#24231e]"><b>{{ shownIcon ? (iconFile ? iconFile.name : 'Custom icon') : 'Default cup' }}</b></p>
                                    <p class="text-[11px] text-[#777268]">Shown in each filled stamp. Square PNG with a transparent background works best · max 1 MB.</p>
                                    <div class="mt-1.5 flex gap-1.5">
                                        <button type="button" class="pa-chip" @click="iconInput?.click()"><ImagePlus class="h-3.5 w-3.5" /> {{ shownIcon ? 'Change' : 'Upload' }}</button>
                                        <button v-if="shownIcon" type="button" class="pa-chip" @click="clearIcon"><Trash2 class="h-3.5 w-3.5" /> Use default</button>
                                    </div>
                                </div>
                                <input ref="iconInput" type="file" accept="image/png,image/jpeg,image/webp" class="sr-only" @change="pickIcon" />
                            </div>
                            <p v-if="iconFile || iconRemove" class="text-[11px] font-semibold text-[#ad3b19]">Saved when you press {{ form.id ? 'Save changes' : 'Create promo' }}.</p>
                        </div>

                        <div class="pa-field">
                            <label>Card color</label>
                            <div class="flex flex-wrap items-center gap-2">
                                <button v-for="c in SWATCHES" :key="c" type="button" class="pa-swatch" :class="form.accent_color === c && 'is-on'"
                                    :style="{ background: c }" :aria-label="`Use color ${c}`" @click="form.accent_color = c" />
                                <label class="pa-swatch pa-swatch-custom" title="Custom color">
                                    <input v-model="form.accent_color" type="color" class="sr-only" />
                                    <Plus class="h-3.5 w-3.5" />
                                </label>
                            </div>
                            <p class="text-[11px] text-[#777268]">Very dark or light colors show as café amber to customers.</p>
                        </div>

                        <label class="pa-switch">
                            <input v-model="form.is_active" type="checkbox" class="sr-only" />
                            <span class="pa-switch-track"><span /></span>
                            <span><b>Active</b> <span class="text-[#777268]">— customers can see and earn</span></span>
                        </label>
                    </div>

                    <div class="pa-sheet-foot">
                        <button type="button" class="pa-btn-outline" @click="showForm = false">Cancel</button>
                        <button type="submit" class="primary-action flex-1" :disabled="saving">{{ saving ? 'Saving…' : form.id ? 'Save changes' : 'Create promo' }}</button>
                    </div>
                </form>
            </div>
        </Transition>

        <!-- ── Public page: link + QR ── -->
        <Transition name="pa-fade">
            <div v-if="shareFor" class="pa-overlay" style="z-index: 60" @click.self="shareFor = null">
                <div class="pa-sheet" :style="{ '--acc': accentOf(shareFor), '--acc-ink': onAccent(accentOf(shareFor)) }">
                    <div class="pa-sheet-head">
                        <div>
                            <p class="eyebrow">PUBLIC PAGE · HOW TO JOIN</p>
                            <h2>{{ shareFor.name }}</h2>
                        </div>
                        <button type="button" class="pa-icon-btn" aria-label="Close" @click="shareFor = null"><X class="h-5 w-5" /></button>
                    </div>
                    <div class="pa-sheet-body grid gap-4">
                        <p class="text-sm text-[#68665f]">Customers scan this to see the mechanics and how to register, order and claim stamps from their receipt. Print it on a table tent, poster or the counter.</p>
                        <div class="pa-poster">
                            <p class="text-[10px] font-black tracking-[0.25em] opacity-80">SCAN TO JOIN</p>
                            <p class="mt-1 font-serif text-2xl leading-tight">{{ shareFor.name }}</p>
                            <p v-if="shareFor.type === 'stamp_card'" class="text-xs opacity-85">{{ shareFor.stamps_required }} stamps = {{ shareFor.reward_description || 'a reward' }}</p>
                            <div class="pa-poster-qr">
                                <img v-if="shareQr" :src="shareQr" :alt="`QR code for ${shareFor.name}`" class="h-full w-full" />
                            </div>
                        </div>
                        <div class="pa-linkbox">
                            <Link2 class="h-4 w-4 shrink-0 text-[#ad3b19]" />
                            <code class="min-w-0 flex-1 truncate text-xs">{{ publicUrl(shareFor) }}</code>
                            <button type="button" class="text-link" @click="copyPublic"><Copy class="h-3.5 w-3.5" /> Copy</button>
                        </div>
                        <p v-if="!shareFor.is_active" class="text-xs font-semibold text-[#9a6514]">This promo is inactive, so the page won't open for customers until you turn it on.</p>
                    </div>
                    <div class="pa-sheet-foot">
                        <a :href="publicUrl(shareFor)" target="_blank" rel="noopener" class="pa-btn-outline"><ExternalLink class="h-4 w-4" /> Open</a>
                        <button type="button" class="pa-btn-outline" @click="sharePublic"><Share2 class="h-4 w-4" /> Share</button>
                        <button type="button" class="primary-action flex-1" :disabled="!shareQr" @click="downloadQr"><Download class="h-4 w-4" /> Download QR</button>
                    </div>
                </div>
            </div>
        </Transition>

        <!-- ── Detail drawer: customers & receipts ── -->
        <Transition name="pa-drawer">
            <div v-if="detailFor" class="pa-overlay pa-overlay-drawer" @click.self="detailFor = null">
                <aside class="pa-drawer" :style="{ '--acc': accentOf(detailFor), '--acc-ink': onAccent(accentOf(detailFor)) }" aria-label="Promo customers">
                    <div class="pa-drawer-band">
                        <div class="flex items-start justify-between gap-3">
                            <div class="min-w-0">
                                <p class="text-[10px] font-black tracking-[0.2em] opacity-80">{{ typeLabel[detailFor.type].toUpperCase() }} · {{ statusLabel(detailFor.status).toUpperCase() }}</p>
                                <h2 class="mt-1 text-xl font-black leading-tight">{{ detailFor.name }}</h2>
                                <p v-if="detailFor.type === 'stamp_card'" class="text-xs opacity-85">{{ detailFor.stamps_required }} stamps = {{ detailFor.reward_description || 'reward' }}</p>
                            </div>
                            <button type="button" class="pa-icon-btn is-on-band" aria-label="Close" @click="detailFor = null"><X class="h-5 w-5" /></button>
                        </div>
                        <div class="pa-drawer-stats">
                            <div><b>{{ detailFor.claims_count }}</b><span>Receipts</span></div>
                            <div><b>{{ detailFor.stamps_count }}</b><span>Stamps</span></div>
                            <div><b>{{ detailFor.customers_count ?? 0 }}</b><span>Customers</span></div>
                            <div><b>{{ detailFor.redemptions_count }}</b><span>Rewards</span></div>
                        </div>
                    </div>

                    <div class="px-5 pt-4 space-y-3">
                        <div class="pa-seg">
                            <button type="button" :class="detailTab === 'customers' && 'is-on'" @click="detailTab = 'customers'"><Users class="h-4 w-4" /> Customers ({{ customers.length }})</button>
                            <button type="button" :class="detailTab === 'receipts' && 'is-on'" @click="detailTab = 'receipts'"><Receipt class="h-4 w-4" /> Receipts ({{ claims.length }})</button>
                        </div>
                        <template v-if="detailTab === 'customers'">
                            <div class="flex gap-1.5 overflow-x-auto pb-0.5">
                                <button v-for="f in filterChips" :key="f.key" type="button"
                                    :class="['pa-chip shrink-0', statusFilter === f.key && 'is-on']" @click="statusFilter = f.key">
                                    {{ f.label }} · {{ statusCounts[f.key] }}
                                </button>
                            </div>
                            <label class="pa-search w-full">
                                <Search class="h-4 w-4" />
                                <input v-model="search" type="search" placeholder="Search name, email or phone" aria-label="Search customers" />
                            </label>
                        </template>
                    </div>

                    <div class="flex-1 overflow-y-auto px-5 py-4">
                        <div v-if="detailLoading" class="space-y-2">
                            <div v-for="n in 3" :key="n" class="pa-row pa-skel h-20" />
                        </div>

                        <template v-else-if="detailTab === 'customers'">
                            <div v-if="!customers.length" class="empty-state"><Users class="h-6 w-6 text-[#ad3b19]" /><p>No customers on this promo yet.</p></div>
                            <p v-else-if="!filteredCustomers.length" class="text-sm text-[#68665f]">No customers match.</p>
                            <div v-else class="space-y-2.5">
                                <div v-for="c in filteredCustomers" :key="c.id" class="pa-row" :class="expanded === c.id && 'is-open'">
                                    <button type="button" class="w-full p-3.5 text-left" :aria-expanded="expanded === c.id" @click="toggleCustomer(c)">
                                        <div class="flex items-start gap-3">
                                            <span class="pa-avatar">{{ initials(c.name) }}</span>
                                            <div class="min-w-0 flex-1">
                                                <div class="flex items-start justify-between gap-2">
                                                    <p class="font-bold truncate">{{ c.name }}</p>
                                                    <span :class="['status', `is-${c.status}`]"><i /> {{ customerStatusLabel[c.status] }}<template v-if="c.progress.rewards_available > 1"> ×{{ c.progress.rewards_available }}</template></span>
                                                </div>
                                                <p class="text-xs text-[#68665f] truncate">{{ c.email }}<template v-if="c.phone"> · {{ c.phone }}</template></p>
                                                <div class="mt-2 flex items-center gap-2">
                                                    <div class="pa-bar flex-1"><div :style="{ width: `${Math.min(100, (c.progress.current_card / c.progress.stamps_required) * 100)}%` }" /></div>
                                                    <span class="text-xs font-bold tabular-nums"><span class="mr-1 text-[10px] font-extrabold uppercase text-[#68665f]">Card #{{ c.progress.card_number }}</span>{{ c.progress.current_card }}/{{ c.progress.stamps_required }}</span>
                                                </div>
                                                <div class="mt-1.5 flex flex-wrap items-center gap-x-3 gap-y-0.5 text-[11px] text-[#68665f]">
                                                    <span>{{ c.progress.total_stamps }} stamps</span>
                                                    <span>{{ c.receipts }} receipt{{ c.receipts === 1 ? '' : 's' }}</span>
                                                    <span>{{ c.progress.rewards_redeemed }} claimed</span>
                                                    <span v-if="c.progress.rewards_available" class="font-bold text-[#2f7a4a]">{{ c.progress.rewards_available }} waiting</span>
                                                    <ChevronDown :class="['ml-auto h-4 w-4 transition-transform', expanded === c.id && 'rotate-180']" />
                                                </div>
                                            </div>
                                        </div>
                                    </button>

                                    <div class="pa-collapse" :class="expanded === c.id && 'is-open'">
                                        <div class="overflow-hidden">
                                            <div class="border-t border-[#ece5da] bg-[#faf6ee] p-3.5 space-y-3 text-sm">
                                                <p v-if="!customerDetail[c.id]" class="text-xs text-[#68665f]">Loading…</p>
                                                <template v-else>
                                                    <div>
                                                        <p class="eyebrow mb-1.5">REWARDS</p>
                                                        <p v-if="!customerDetail[c.id].rewards.length" class="text-xs text-[#68665f]">
                                                            {{ c.progress.rewards_available ? 'Reward ready — not claimed yet.' : 'No rewards yet.' }}
                                                        </p>
                                                        <div v-for="r in customerDetail[c.id].rewards" :key="r.card_number" class="flex items-start gap-2 py-1">
                                                            <Gift class="h-4 w-4 mt-0.5 shrink-0 text-[#2f7a4a]" />
                                                            <div class="min-w-0">
                                                                <p class="font-semibold">Card #{{ r.card_number }} reward claimed</p>
                                                                <p v-if="r.reward" class="text-xs font-semibold text-[#2f7a4a]">{{ r.reward }}</p>
                                                                <a v-if="r.order_id" :href="`/orders/${r.order_id}`" class="text-link text-xs" @click.stop>Order #{{ r.order_id }}</a>
                                                                <p class="text-xs text-[#68665f]">by {{ r.cashier ?? '—' }} · {{ r.redeemed_at }}</p>
                                                            </div>
                                                        </div>
                                                    </div>
                                                    <div>
                                                        <p class="eyebrow mb-1.5">RECEIPTS</p>
                                                        <div v-for="r in customerDetail[c.id].receipts" :key="r.order_id" class="flex items-center justify-between gap-2 py-1">
                                                            <a :href="`/orders/${r.order_id}`" class="text-link" @click.stop>Order #{{ r.order_id }}</a>
                                                            <span class="text-xs text-[#68665f]">{{ r.claimed_at }} · <b class="text-[#24231e]">+{{ r.stamps }}</b></span>
                                                        </div>
                                                    </div>
                                                </template>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </template>

                        <template v-else>
                            <div v-if="!claims.length" class="empty-state"><Receipt class="h-6 w-6 text-[#ad3b19]" /><p>No receipts claimed yet.</p></div>
                            <div v-else class="pa-list">
                                <div v-for="c in claims" :key="c.id" class="flex items-center justify-between gap-3">
                                    <div class="min-w-0">
                                        <a :href="`/orders/${c.order_id}`" class="text-link">Order #{{ c.order_id }}</a>
                                        <p class="text-xs text-[#68665f] truncate">{{ c.customer?.name ?? '—' }} · {{ c.claimed_at }}</p>
                                    </div>
                                    <strong>+{{ c.stamps }}</strong>
                                </div>
                            </div>
                        </template>
                    </div>

                    <div class="pa-sheet-foot">
                        <button type="button" class="pa-btn-outline" aria-label="Public page and QR" @click="openShare(detailFor)"><QrCode class="h-4 w-4" /></button>
                        <button type="button" class="pa-btn-outline" @click="openEdit(detailFor); detailFor = null"><Pencil class="h-4 w-4" /> Edit promo</button>
                        <Link href="/promos/scan" class="primary-action flex-1"><ScanLine class="h-4 w-4" /> Scan reward</Link>
                    </div>
                </aside>
            </div>
        </Transition>
    </div>
</template>

<style scoped>
/* Same look as the staff dashboard (café-dashboard): cream, ink, rust accent. */
.promo-admin {
    --ink: #24231e; --pa-muted: #68665f; --line: #ded7cb; --paper: #fffcf6; --rust: #ad3b19; --rust-btn: #c3441c;
    --shadow: 0 1px 2px rgba(36, 35, 30, 0.06), 0 6px 16px -6px rgba(36, 35, 30, 0.12), 0 18px 40px -22px rgba(36, 35, 30, 0.22);
    --shadow-lift: 0 2px 4px rgba(36, 35, 30, 0.07), 0 14px 28px -10px rgba(36, 35, 30, 0.2), 0 30px 60px -28px rgba(36, 35, 30, 0.35);
    /* Theme tokens for shared components (product picker) inside this page */
    --background: #fff; --foreground: #24231e; --card: #fff; --card-foreground: #24231e;
    --popover: #fff; --popover-foreground: #24231e; --muted: #f2ede4; --muted-foreground: #68665f;
    --border: #ded7cb; --input: #d4cdbf; --primary: #c3441c; --primary-foreground: #fff; --ring: #ad3b19;
    background: #f6f2e9; color: var(--ink); min-height: 100%;
    padding: 34px clamp(16px, 3vw, 44px) 60px; font-family: Arial, Helvetica, sans-serif; color-scheme: light;
}
.pa-rise { animation: pa-rise 0.5s cubic-bezier(0.2, 0.8, 0.2, 1) both; }
@keyframes pa-rise { from { opacity: 0; transform: translateY(10px); } to { opacity: 1; transform: none; } }

/* Heading */
.pa-heading { display: flex; justify-content: space-between; align-items: flex-start; gap: 24px; margin-bottom: 24px; }
.eyebrow { display: flex; align-items: center; gap: 7px; font-size: 9px; font-weight: 800; letter-spacing: 1.6px; color: var(--rust); }
.pa-heading h1 { font-size: clamp(30px, 3.5vw, 46px); font-weight: 850; letter-spacing: -1.6px; line-height: 1.08; margin: 12px 0 10px; }
.pa-heading h1 em { font-family: Georgia, serif; font-weight: 400; color: var(--rust); }
.intro { font-size: 13px; line-height: 1.6; color: var(--pa-muted); max-width: 620px; }
.heading-meta { display: flex; flex-direction: column; align-items: flex-end; gap: 10px; flex-shrink: 0; }

/* Buttons */
.pa-btn-outline {
    display: inline-flex; align-items: center; justify-content: center; gap: 7px; border: 1px solid #d4cdbf; border-radius: 6px;
    padding: 10px 13px; background: var(--paper); font-size: 12px; font-weight: 700; color: var(--ink);
    box-shadow: 0 1px 2px rgba(36, 35, 30, 0.06); transition: background 0.15s, box-shadow 0.15s, transform 0.1s;
}
.pa-btn-outline:hover { background: #fff; box-shadow: 0 4px 10px -4px rgba(36, 35, 30, 0.2); }
.pa-btn-outline:active { transform: translateY(1px); }
.pa-btn-outline:disabled { opacity: 0.6; cursor: wait; }
.primary-action, .secondary-action {
    display: inline-flex; align-items: center; justify-content: center; gap: 8px; border-radius: 6px;
    font-size: 12px; font-weight: 800; padding: 12px 15px; transition: background 0.15s, transform 0.1s, box-shadow 0.15s;
}
.primary-action { background: var(--rust-btn); color: #fff; box-shadow: 0 8px 18px -8px rgba(195, 68, 28, 0.7); }
.primary-action:hover { background: #a73513; }
.primary-action:active { transform: translateY(1px); }
.primary-action:disabled { opacity: 0.6; }
.secondary-action { border: 1px solid #ffffff40; color: #f6f2e9; }
.secondary-action:hover { background: #ffffff14; }
.text-link { display: inline-flex; align-items: center; gap: 5px; font-size: 12px; font-weight: 700; color: var(--rust); }
.text-link:hover { text-decoration: underline; text-underline-offset: 4px; }

/* Reward desk */
.work-bar {
    display: flex; align-items: center; justify-content: space-between; gap: 20px; background: var(--ink); color: #f6f2e9;
    border-radius: 10px; padding: 22px 24px; margin-bottom: 22px; position: relative; overflow: hidden;
    box-shadow: 0 16px 34px -18px rgba(36, 35, 30, 0.75);
}
.work-bar::after {
    content: ''; position: absolute; right: -60px; top: -80px; width: 260px; height: 260px; border-radius: 9999px;
    background: radial-gradient(circle, rgba(195, 68, 28, 0.35), transparent 65%); pointer-events: none;
}
.work-bar-copy strong { font-size: 16px; display: block; }
.work-bar-copy span { font-size: 11px; color: #c3bfb3; display: block; line-height: 1.7; margin-top: 5px; max-width: 460px; }
.work-actions { display: flex; gap: 10px; flex-shrink: 0; flex-wrap: wrap; position: relative; z-index: 1; }

/* Metrics */
.metric-grid { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 14px; margin-bottom: 22px; }
.metric {
    background: var(--paper); border: 1px solid var(--line); padding: 20px; border-radius: 10px; box-shadow: var(--shadow);
    transition: transform 0.25s, box-shadow 0.25s;
}
.metric:hover { transform: translateY(-2px); box-shadow: var(--shadow-lift); }
.metric-featured { background: #f2e5d8; border-color: #e4c4ab; }
.metric p { font-size: 11px; font-weight: 700; color: var(--pa-muted); }
.metric strong { display: block; font-size: clamp(24px, 2.4vw, 32px); letter-spacing: -1px; line-height: 1.25; margin: 10px 0 6px; font-variant-numeric: tabular-nums; }
.metric-featured strong { color: var(--rust); }
.metric > span { font-size: 10px; line-height: 1.6; color: #777268; display: block; }

/* Panel */
.panel { background: var(--paper); border: 1px solid var(--line); border-radius: 12px; padding: 22px; box-shadow: var(--shadow); }
.panel-heading { display: flex; justify-content: space-between; align-items: center; gap: 15px; margin-bottom: 16px; flex-wrap: wrap; }
.panel h2 { font-size: 18px; font-weight: 800; letter-spacing: -0.5px; margin-top: 6px; }
.count-badge { display: inline-block; margin-left: 6px; font-size: 10px; font-weight: 700; background: #f2e5d8; color: var(--rust); padding: 4px 8px; border-radius: 20px; vertical-align: middle; }
.pa-search {
    display: flex; align-items: center; gap: 8px; border: 1px solid #d4cdbf; border-radius: 8px; padding: 8px 11px;
    background: #fff; color: #8a857a; min-width: 220px; transition: border-color 0.15s, box-shadow 0.15s;
}
.pa-search:focus-within { border-color: var(--rust); box-shadow: 0 0 0 3px rgba(173, 59, 25, 0.12); }
.pa-search input { border: 0; outline: 0; background: transparent; font-size: 13px; color: var(--ink); width: 100%; }

.pa-tabs { display: flex; gap: 6px; border-bottom: 1px solid #ece5da; margin-bottom: 18px; overflow-x: auto; }
.pa-tab {
    position: relative; padding: 9px 12px 11px; font-size: 12px; font-weight: 700; color: var(--pa-muted); white-space: nowrap; transition: color 0.15s;
}
.pa-tab span { margin-left: 4px; font-size: 10px; padding: 2px 6px; border-radius: 10px; background: #efeadf; color: var(--pa-muted); }
.pa-tab::after { content: ''; position: absolute; left: 8px; right: 8px; bottom: -1px; height: 2px; border-radius: 2px; background: var(--rust); transform: scaleX(0); transition: transform 0.2s; }
.pa-tab:hover { color: var(--ink); }
.pa-tab.is-on { color: var(--ink); }
.pa-tab.is-on::after { transform: scaleX(1); }
.pa-tab.is-on span { background: #f2e5d8; color: var(--rust); }

/* Promo cards */
.pa-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(300px, 1fr)); gap: 16px; }
.pa-card {
    position: relative; display: flex; flex-direction: column; gap: 12px; padding: 18px 18px 14px 20px; cursor: pointer;
    background: #fff; border: 1px solid var(--line); border-radius: 12px; box-shadow: var(--shadow); overflow: hidden;
    transition: transform 0.25s cubic-bezier(0.2, 0.8, 0.2, 1), box-shadow 0.25s, border-color 0.25s;
    animation: pa-rise 0.45s cubic-bezier(0.2, 0.8, 0.2, 1) both;
}
.pa-card::before { content: ''; position: absolute; left: 0; top: 0; bottom: 0; width: 5px; background: var(--acc); }
.pa-card::after {
    content: ''; position: absolute; right: -40px; top: -40px; width: 140px; height: 140px; border-radius: 9999px;
    background: radial-gradient(circle, var(--acc-soft), transparent 70%); pointer-events: none; transition: transform 0.4s;
}
.pa-card:hover { transform: translateY(-4px); box-shadow: var(--shadow-lift); border-color: #d2c8b8; }
.pa-card:hover::after { transform: scale(1.4); }
.pa-card:hover .pa-arrow { transform: translateX(3px); }
.pa-card:active { transform: translateY(-1px); }
.pa-card:focus-visible { outline: 3px solid rgba(173, 59, 25, 0.35); outline-offset: 2px; }
.pa-card h3 { font-size: 18px; font-weight: 850; letter-spacing: -0.4px; line-height: 1.2; }
.pa-card-top { display: flex; justify-content: space-between; align-items: center; gap: 8px; }
.pa-type { display: inline-flex; align-items: center; gap: 5px; font-size: 10px; font-weight: 800; letter-spacing: 1.2px; text-transform: uppercase; color: var(--pa-muted); }
.pa-reward { display: flex; gap: 6px; align-items: flex-start; font-size: 13px; color: #47443c; }
.pa-arrow { transition: transform 0.2s; }

.status {
    display: inline-flex; align-items: center; gap: 6px; padding: 3px 9px; border-radius: 20px; font-size: 10px; font-weight: 800; white-space: nowrap;
    background: #efeadf; color: var(--pa-muted);
}
.status i { width: 6px; height: 6px; border-radius: 9999px; background: currentColor; }
.status.is-running, .status.is-reward_ready { background: #e3f1e6; color: #2f7a4a; }
.status.is-running i, .status.is-reward_ready i { animation: pa-blink 1.6s infinite; }
.status.is-claim_window { background: #fbefd9; color: #9a6514; }
.status.is-upcoming { background: #e5eef6; color: #2f6390; }
.status.is-claimed { background: #e5eef6; color: #2f6390; }
@keyframes pa-blink { 50% { opacity: 0.3; } }

.pa-period { display: grid; gap: 6px; padding: 10px 12px; border-radius: 9px; background: #faf6ee; border: 1px solid #efe8dc; }
.pa-bar { height: 6px; border-radius: 6px; background: #ece4d6; overflow: hidden; }
.pa-bar > div { height: 100%; border-radius: inherit; background: linear-gradient(90deg, color-mix(in srgb, var(--acc, #c3441c) 65%, #fff), var(--acc, #c3441c)); transition: width 0.8s cubic-bezier(0.2, 0.8, 0.2, 1); }

.pa-stats { display: grid; grid-template-columns: repeat(4, 1fr); gap: 6px; }
.pa-stats > div {
    display: grid; justify-items: center; gap: 1px; padding: 8px 4px; border-radius: 8px; background: #f7f3eb; color: #8a857a;
    transition: background 0.2s, transform 0.2s;
}
.pa-card:hover .pa-stats > div { background: var(--acc-soft); }
.pa-stats b { font-size: 16px; color: var(--ink); font-variant-numeric: tabular-nums; }
.pa-stats span { font-size: 9px; font-weight: 700; letter-spacing: 0.5px; text-transform: uppercase; }

.pa-actions { display: flex; align-items: center; justify-content: space-between; border-top: 1px solid #ece5da; padding-top: 11px; margin-top: 2px; }
.pa-icon-btn {
    display: grid; place-items: center; width: 34px; height: 34px; border-radius: 8px; color: var(--pa-muted);
    border: 1px solid #e6dfd3; background: #fff; transition: all 0.15s;
}
.pa-icon-btn:hover { color: var(--ink); border-color: #cfc6b6; box-shadow: 0 4px 10px -5px rgba(36, 35, 30, 0.3); }
.pa-icon-btn.is-danger:hover { color: #b3261e; border-color: #efc2bb; background: #fdf1ef; }
.pa-icon-btn.is-on-band { background: rgba(255, 255, 255, 0.2); border-color: rgba(255, 255, 255, 0.3); color: var(--acc-ink); }

.empty-state { display: grid; justify-items: center; gap: 4px; text-align: center; padding: 36px 16px; color: var(--ink); }
.empty-icon { display: grid; place-items: center; width: 54px; height: 54px; border-radius: 9999px; background: #f2e5d8; color: var(--rust); margin-bottom: 6px; }

/* Skeleton */
.pa-skel { cursor: default; animation: none; min-height: 210px; }
.pa-skel > div { height: 14px; border-radius: 6px; background: linear-gradient(90deg, #f0ebe1, #f8f4ec, #f0ebe1); background-size: 200% 100%; animation: pa-shimmer 1.2s infinite; }
.pa-skel > div:nth-child(1) { width: 40%; }
.pa-skel > div:nth-child(2) { width: 75%; height: 22px; }
.pa-skel > div:nth-child(3) { width: 100%; height: 60px; }
.pa-row.pa-skel { min-height: 0; background: linear-gradient(90deg, #f0ebe1, #f8f4ec, #f0ebe1); background-size: 200% 100%; animation: pa-shimmer 1.2s infinite; }
@keyframes pa-shimmer { to { background-position: -200% 0; } }

/* Overlays */
.pa-overlay { position: fixed; inset: 0; z-index: 50; display: flex; align-items: flex-end; justify-content: center; background: rgba(36, 35, 30, 0.45); backdrop-filter: blur(3px); }
@media (min-width: 640px) { .pa-overlay { align-items: center; padding: 20px; } }
.pa-overlay-drawer { justify-content: flex-end; align-items: stretch; padding: 0; }
.pa-sheet, .pa-drawer {
    display: flex; flex-direction: column; background: #f6f2e9; color: var(--ink); width: 100%;
    box-shadow: 0 30px 80px -20px rgba(0, 0, 0, 0.5);
}
.pa-sheet { max-height: 94vh; border-radius: 18px 18px 0 0; max-width: 100vw; min-width: 0; overflow: hidden; }
@media (min-width: 640px) { .pa-sheet { max-width: 560px; border-radius: 16px; } }
.pa-drawer { max-width: 520px; height: 100%; margin-top: auto; }
@media (max-width: 639px) { .pa-drawer { height: 94vh; border-radius: 18px 18px 0 0; overflow: hidden; } }
.pa-sheet-head { display: flex; justify-content: space-between; align-items: flex-start; gap: 12px; padding: 20px 22px 14px; border-bottom: 1px solid #e6dfd3; }
.pa-sheet-head h2 { font-size: 20px; font-weight: 850; letter-spacing: -0.5px; margin-top: 6px; }
.pa-sheet-body { padding: 18px 22px; overflow-y: auto; overflow-x: hidden; min-width: 0; grid-template-columns: minmax(0, 1fr); }
.pa-sheet-foot { display: flex; gap: 10px; padding: 14px 22px 18px; border-top: 1px solid #e6dfd3; background: var(--paper); }

.pa-drawer-band {
    padding: 20px; color: var(--acc-ink);
    background: radial-gradient(120% 140% at 100% 0%, rgba(255, 255, 255, 0.25), transparent 55%), linear-gradient(135deg, var(--acc), color-mix(in srgb, var(--acc) 72%, #24231e));
}
.pa-drawer-stats { display: grid; grid-template-columns: repeat(4, 1fr); gap: 6px; margin-top: 14px; }
.pa-drawer-stats > div { display: grid; justify-items: center; padding: 8px 4px; border-radius: 9px; background: rgba(255, 255, 255, 0.18); box-shadow: inset 0 0 0 1px rgba(255, 255, 255, 0.22); }
.pa-drawer-stats b { font-size: 17px; }
.pa-drawer-stats span { font-size: 9px; font-weight: 800; letter-spacing: 0.6px; text-transform: uppercase; opacity: 0.85; }

.pa-row { background: #fff; border: 1px solid var(--line); border-radius: 11px; box-shadow: 0 1px 2px rgba(36, 35, 30, 0.05); transition: box-shadow 0.2s, border-color 0.2s, transform 0.2s; overflow: hidden; }
.pa-row:hover { box-shadow: var(--shadow); border-color: #d2c8b8; }
.pa-row.is-open { box-shadow: var(--shadow-lift); border-color: #d2c8b8; }
.pa-avatar { display: grid; place-items: center; width: 36px; height: 36px; flex-shrink: 0; border-radius: 9999px; font-size: 12px; font-weight: 800; color: var(--acc-ink); background: var(--acc); box-shadow: 0 4px 10px -4px rgba(36, 35, 30, 0.35); }
.pa-collapse { display: grid; grid-template-rows: 0fr; transition: grid-template-rows 0.3s ease; }
.pa-collapse.is-open { grid-template-rows: 1fr; }
.pa-list { background: #fff; border: 1px solid var(--line); border-radius: 11px; box-shadow: var(--shadow); }
.pa-list > div { padding: 11px 14px; border-top: 1px solid #ece5da; }
.pa-list > div:first-child { border-top: 0; }
.pa-list strong { background: #efeadf; min-width: 44px; padding: 4px 9px; text-align: center; border-radius: 4px; font-size: 12px; }

/* Form */
.pa-field { display: grid; gap: 6px; }
.pa-field > label { font-size: 10px; font-weight: 800; letter-spacing: 1.2px; text-transform: uppercase; color: var(--pa-muted); }
.pa-field input:not([type='color']):not(.sr-only), .pa-field textarea {
    width: 100%; border: 1px solid #d4cdbf; border-radius: 8px; padding: 10px 12px; font-size: 14px; background: #fff; color: var(--ink);
    outline: none; transition: border-color 0.15s, box-shadow 0.15s;
}
.pa-field input:focus, .pa-field textarea:focus { border-color: var(--rust); box-shadow: 0 0 0 3px rgba(173, 59, 25, 0.12); }
.pa-err { font-size: 12px; color: #b3261e; }
.pa-poster {
    display: grid; justify-items: center; text-align: center; padding: 20px; border-radius: 16px; color: var(--acc-ink);
    background: radial-gradient(120% 140% at 100% 0%, rgba(255, 255, 255, 0.28), transparent 55%), linear-gradient(135deg, var(--acc), color-mix(in srgb, var(--acc) 70%, #19120f));
    box-shadow: var(--shadow-lift);
}
.pa-poster-qr { width: min(210px, 62vw); height: auto; aspect-ratio: 1; margin-top: 14px; padding: 8px; border-radius: 14px; background: #fff; box-shadow: 0 12px 26px -10px rgba(0, 0, 0, 0.5); }
.pa-linkbox { display: flex; align-items: center; gap: 10px; min-width: 0; padding: 10px 12px; border-radius: 10px; border: 1px solid #ded7cb; background: #fff; }
.pa-linkbox code { min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
@media (max-width: 420px) { .pa-sheet-foot { flex-wrap: wrap; } .pa-sheet-foot .primary-action { flex-basis: 100%; } }
.pa-money { display: flex; align-items: center; gap: 8px; border: 1px solid #d4cdbf; border-radius: 8px; padding: 0 12px; background: #fff; transition: border-color 0.15s, box-shadow 0.15s; }
.pa-money:focus-within { border-color: var(--rust); box-shadow: 0 0 0 3px rgba(173, 59, 25, 0.12); }
.pa-money span { font-weight: 800; color: var(--pa-muted); }
.pa-money input { border: 0 !important; box-shadow: none !important; padding-left: 0 !important; padding-right: 0 !important; min-width: 0; }
.pa-money span { white-space: nowrap; font-size: 12px; }
.pa-seg { display: grid; grid-auto-flow: column; grid-auto-columns: 1fr; gap: 4px; padding: 4px; border-radius: 10px; background: #ebe4d7; }
.pa-seg button { display: inline-flex; align-items: center; justify-content: center; gap: 6px; padding: 8px 6px; border-radius: 7px; font-size: 12px; font-weight: 700; color: var(--pa-muted); transition: all 0.15s; }
.pa-seg button:hover { color: var(--ink); }
.pa-seg button.is-on { background: #fff; color: var(--ink); box-shadow: 0 2px 6px -2px rgba(36, 35, 30, 0.25); }
.pa-chip {
    display: inline-flex; align-items: center; gap: 5px; padding: 6px 11px; border-radius: 20px; font-size: 12px; font-weight: 700;
    border: 1px solid #d9d1c3; background: #fff; color: #47443c; transition: all 0.15s;
}
.pa-chip:hover { border-color: #c9bfae; }
.pa-chip.is-on { background: var(--ink); border-color: var(--ink); color: #f6f2e9; }
.pa-swatch { width: 30px; height: 30px; border-radius: 9999px; box-shadow: inset 0 0 0 2px rgba(255, 255, 255, 0.6), 0 2px 6px -2px rgba(0, 0, 0, 0.35); transition: transform 0.15s, box-shadow 0.15s; cursor: pointer; }
.pa-swatch:hover { transform: scale(1.1); }
.pa-swatch.is-on { box-shadow: 0 0 0 3px #f6f2e9, 0 0 0 5px var(--ink); }
.pa-swatch-custom { display: grid; place-items: center; background: conic-gradient(#e85d5d, #e8c35d, #6fbf6f, #5d9de8, #b45de8, #e85d5d); color: #fff; }
.pa-switch { display: flex; align-items: center; gap: 10px; font-size: 13px; cursor: pointer; }
.pa-switch-track { position: relative; width: 40px; height: 22px; border-radius: 22px; background: #d4cdbf; transition: background 0.2s; flex-shrink: 0; }
.pa-switch-track > span { position: absolute; top: 3px; left: 3px; width: 16px; height: 16px; border-radius: 9999px; background: #fff; box-shadow: 0 1px 3px rgba(0, 0, 0, 0.3); transition: transform 0.2s; }
.pa-switch input:checked + .pa-switch-track { background: #2f7a4a; }
.pa-switch input:checked + .pa-switch-track > span { transform: translateX(18px); }
.pa-switch input:focus-visible + .pa-switch-track { outline: 3px solid rgba(173, 59, 25, 0.35); outline-offset: 2px; }

/* Live preview */
.pa-preview { position: relative; border-radius: 14px; overflow: hidden; box-shadow: var(--shadow-lift); }
.pa-preview-band { padding: 14px 16px; color: var(--acc-ink); background: radial-gradient(120% 140% at 100% 0%, rgba(255, 255, 255, 0.28), transparent 55%), linear-gradient(135deg, var(--acc), color-mix(in srgb, var(--acc) 70%, #19120f)); }
.pa-preview-body { display: flex; flex-wrap: wrap; gap: 6px; padding: 12px 16px 14px; background: #fbf4ea; }
.pa-dot { display: grid; place-items: center; width: 22px; height: 22px; border-radius: 9999px; border: 2px dashed #d9c6b0; color: var(--acc-ink); }
.pa-dot-img { width: 70%; height: 70%; object-fit: contain; }
.pa-icon-pick { display: flex; align-items: center; gap: 12px; padding: 10px; border-radius: 12px; background: #fffcf6; border: 1px solid #e3dccf; }
.pa-icon-stamp {
    flex-shrink: 0; width: 64px; height: 64px; border-radius: 9999px; display: grid; place-items: center;
    color: var(--acc-ink); border: 0; cursor: pointer; transform: rotate(-6deg); transition: transform .2s;
    background: radial-gradient(circle at 35% 30%, color-mix(in srgb, var(--acc) 75%, #fff), var(--acc) 55%, color-mix(in srgb, var(--acc) 75%, #19120f));
    box-shadow: inset 0 0 0 3px rgba(255,255,255,.28), inset 0 -3px 6px rgba(0,0,0,.18), 0 6px 12px -4px rgba(0,0,0,.35);
}
.pa-icon-stamp:hover { transform: rotate(0) scale(1.06); }
.pa-icon-stamp img { width: 64%; height: 64%; object-fit: contain; }
.pa-dot.is-on { border: 0; background: var(--acc); box-shadow: inset 0 0 0 2px rgba(255, 255, 255, 0.3); }
.pa-preview-tag { position: absolute; right: 10px; top: 10px; font-size: 9px; font-weight: 800; letter-spacing: 1px; text-transform: uppercase; padding: 3px 7px; border-radius: 10px; background: rgba(255, 255, 255, 0.25); color: var(--acc-ink); }

/* Transitions */
.pa-fade-enter-active, .pa-fade-leave-active { transition: opacity 0.2s; }
.pa-fade-enter-active .pa-sheet, .pa-fade-leave-active .pa-sheet { transition: transform 0.25s cubic-bezier(0.2, 0.8, 0.2, 1); }
.pa-fade-enter-from, .pa-fade-leave-to { opacity: 0; }
.pa-fade-enter-from .pa-sheet, .pa-fade-leave-to .pa-sheet { transform: translateY(24px) scale(0.98); }
.pa-drawer-enter-active, .pa-drawer-leave-active { transition: opacity 0.25s; }
.pa-drawer-enter-active .pa-drawer, .pa-drawer-leave-active .pa-drawer { transition: transform 0.3s cubic-bezier(0.2, 0.8, 0.2, 1); }
.pa-drawer-enter-from, .pa-drawer-leave-to { opacity: 0; }
.pa-drawer-enter-from .pa-drawer, .pa-drawer-leave-to .pa-drawer { transform: translateX(100%); }
@media (max-width: 639px) { .pa-drawer-enter-from .pa-drawer, .pa-drawer-leave-to .pa-drawer { transform: translateY(100%); } }
.pa-list-move { transition: transform 0.3s; }
.pa-list-enter-from, .pa-list-leave-to { opacity: 0; transform: scale(0.97); }
.pa-list-leave-active { position: absolute; }

@media (max-width: 900px) {
    .metric-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); }
    .work-bar { flex-direction: column; align-items: stretch; }
}
@media (max-width: 560px) {
    .pa-heading { position: relative; }
    .heading-meta { position: absolute; right: 0; top: -10px; }
    .pa-hide-sm { display: none; }
    .pa-heading h1 { padding-right: 0; }
    .pa-search { min-width: 0; width: 100%; }
    .work-actions { display: grid; grid-template-columns: 1fr 1fr; }
    .work-actions > :first-child { grid-column: 1 / -1; padding-block: 14px; font-size: 13px; }
    .pa-grid { grid-template-columns: 1fr; }
}
@media (prefers-reduced-motion: reduce) {
    .promo-admin *, .promo-admin *::before, .promo-admin *::after { animation-duration: 0.01ms !important; transition-duration: 0.01ms !important; }
}
</style>
