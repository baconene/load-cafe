<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { toast } from 'vue-sonner'
import api from '@/utils/api'
import { RefreshCw, BarChart3, Download, Sparkles, Lightbulb, Users, Stamp, Gift, Receipt } from 'lucide-vue-next'

interface Summary {
    new_customers: number; active_customers: number; repeat_customers: number; repeat_rate: number
    receipts_claimed: number; stamps_issued: number; paid_orders: number; claim_rate: number
    participant_sales: number; participant_share: number; avg_ticket_members: number; avg_ticket_others: number
    rewards_given: number; reward_product_value: number; reward_discount: number; reward_cash: number
    reward_customer_paid: number; reward_cost: number; cost_pct_of_sales: number; cost_per_stamp: number
}
interface Report {
    period: { start: string; end: string }
    promo: { id: number; name: string; stamps_required: number | null; reward_description: string | null } | null
    promos: { id: number; name: string }[]
    summary: Summary
    daily: { date: string; stamps: number; receipts: number; rewards: number; signups: number }[]
    funnel: { label: string; value: number }[]
    by_promo: { id: number; name: string; status: string; receipts: number; stamps: number; customers: number; rewards: number; sales: number; cost: number }[]
    top_customers: { name: string; receipts: number; stamps: number; rewards: number; spend: number }[]
    reward_products: { name: string; qty: number; value: number }[]
    outstanding: { rewards: number; customers: number }
}

const toManila = (d: Date) => d.toLocaleDateString('en-CA', { timeZone: 'Asia/Manila' })
const daysAgo = (n: number) => toManila(new Date(Date.now() - n * 864e5))
const dateFrom = ref(daysAgo(29))
const dateTo = ref(toManila(new Date()))
const promoId = ref<number | ''>('')
const data = ref<Report | null>(null)
const loading = ref(true)
const error = ref<string | null>(null)

const presets = [
    { label: '7 days', from: () => daysAgo(6) },
    { label: '30 days', from: () => daysAgo(29) },
    { label: '90 days', from: () => daysAgo(89) },
    { label: 'This month', from: () => toManila(new Date()).slice(0, 8) + '01' },
]
function preset(p: (typeof presets)[number]) {
    dateFrom.value = p.from()
    dateTo.value = toManila(new Date())
    load()
}

async function load() {
    loading.value = true
    error.value = null
    try {
        const res = await api.get('/api/v1/reports/promos', {
            params: { date_from: dateFrom.value, date_to: dateTo.value, promo_id: promoId.value || undefined },
        })
        data.value = res.data
    } catch (e: any) {
        error.value = e.response?.data?.message ?? 'Could not load the promo report.'
    } finally {
        loading.value = false
    }
}
onMounted(load)

const peso = (n: number) => '₱' + (n ?? 0).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 })
const num = (n: number) => (n ?? 0).toLocaleString('en-PH')
const s = computed(() => data.value?.summary)
const ticketLift = computed(() => {
    if (!s.value || !s.value.avg_ticket_others) return null
    return Math.round(((s.value.avg_ticket_members - s.value.avg_ticket_others) / s.value.avg_ticket_others) * 1000) / 10
})
const hasActivity = computed(() => !!s.value && (s.value.receipts_claimed + s.value.rewards_given + s.value.new_customers) > 0)

// ── Plain-language insights ─────────────────────────────────────────────────
const insights = computed(() => {
    const x = s.value
    if (!x) return []
    const out: string[] = []
    if (ticketLift.value !== null && x.receipts_claimed > 0) {
        out.push(ticketLift.value >= 0
            ? `Promo members spend ${ticketLift.value}% more per visit (${peso(x.avg_ticket_members)} vs ${peso(x.avg_ticket_others)}).`
            : `Promo members spend ${Math.abs(ticketLift.value)}% less per visit than other customers.`)
    }
    if (x.paid_orders > 0) out.push(`${x.claim_rate}% of paid orders were claimed for stamps — ${x.claim_rate < 30 ? 'remind guests to scan their receipt' : 'good uptake'}.`)
    if (x.active_customers > 0) out.push(`${x.repeat_rate}% of collectors came back more than once in this period.`)
    if (x.reward_cost > 0) out.push(`Rewards cost ${peso(x.reward_cost)} — ${x.cost_pct_of_sales}% of member sales (${peso(x.cost_per_stamp)} per stamp).`)
    if (data.value && data.value.outstanding.rewards > 0) out.push(`${data.value.outstanding.rewards} reward${data.value.outstanding.rewards === 1 ? ' is' : 's are'} earned but not claimed yet (${data.value.outstanding.customers} customer${data.value.outstanding.customers === 1 ? '' : 's'}).`)
    return out
})

// ── Chart ───────────────────────────────────────────────────────────────────
const shortDate = (d: string) => new Date(d + 'T00:00:00').toLocaleDateString('en-PH', { month: 'short', day: 'numeric' })
const chartSeries = computed(() => data.value ? [
    { name: 'Stamps', type: 'column', data: data.value.daily.map((d) => d.stamps) },
    { name: 'Receipts claimed', type: 'line', data: data.value.daily.map((d) => d.receipts) },
    { name: 'Rewards given', type: 'line', data: data.value.daily.map((d) => d.rewards) },
    { name: 'Sign-ups', type: 'line', data: data.value.daily.map((d) => d.signups) },
] : [])
const chartOptions = computed(() => ({
    chart: { toolbar: { show: false }, fontFamily: 'Arial, Helvetica, sans-serif', zoom: { enabled: false } },
    colors: ['#ef5b2a', '#24231e', '#3f7a33', '#8b5cf6'],
    stroke: { width: [0, 2.5, 2.5, 2], curve: 'smooth' },
    plotOptions: { bar: { columnWidth: '55%', borderRadius: 3 } },
    dataLabels: { enabled: false },
    xaxis: { categories: data.value?.daily.map((d) => shortDate(d.date)) ?? [], labels: { rotate: -45, hideOverlappingLabels: true, style: { fontSize: '10px', colors: '#68665f' } }, tickAmount: 10 },
    yaxis: { labels: { style: { colors: '#68665f' }, formatter: (v: number) => Math.round(v).toString() }, min: 0, forceNiceScale: true },
    grid: { borderColor: '#ece5da', strokeDashArray: 3 },
    legend: { position: 'top', horizontalAlign: 'left', fontSize: '12px', markers: { size: 6 } },
    tooltip: { shared: true, intersect: false },
}))

// ── Funnel & cost ───────────────────────────────────────────────────────────
const funnelMax = computed(() => Math.max(1, ...(data.value?.funnel.map((f) => f.value) ?? [1])))
const costParts = computed(() => {
    const x = s.value
    if (!x) return []
    return [
        { label: 'Discount on reward orders', value: x.reward_discount, color: '#ef5b2a' },
        { label: 'Cash rewards', value: x.reward_cash, color: '#c3441c' },
        { label: 'Paid by customers (over cap)', value: x.reward_customer_paid, color: '#b9a98f' },
    ]
})
const costTotal = computed(() => costParts.value.reduce((n, p) => n + p.value, 0))
const statusLabel = (st: string) => ({ running: 'Running', claim_window: 'Claim window', upcoming: 'Upcoming', ended: 'Ended', inactive: 'Inactive' }[st] ?? st)

// ── CSV ─────────────────────────────────────────────────────────────────────
function exportCSV() {
    if (!data.value) return
    const x = data.value.summary
    const rows: (string | number)[][] = [
        ['Promo report', data.value.promo?.name ?? 'All promos', `${data.value.period.start} to ${data.value.period.end}`],
        [],
        ['Metric', 'Value'],
        ['New sign-ups', x.new_customers], ['Active collectors', x.active_customers], ['Repeat rate %', x.repeat_rate],
        ['Receipts claimed', x.receipts_claimed], ['Stamps issued', x.stamps_issued], ['Claim rate % of paid orders', x.claim_rate],
        ['Member sales', x.participant_sales], ['Member share of sales %', x.participant_share],
        ['Avg ticket (members)', x.avg_ticket_members], ['Avg ticket (others)', x.avg_ticket_others],
        ['Rewards given', x.rewards_given], ['Reward discount', x.reward_discount], ['Cash rewards', x.reward_cash],
        ['Reward cost', x.reward_cost], ['Cost % of member sales', x.cost_pct_of_sales], ['Cost per stamp', x.cost_per_stamp],
        [],
        ['Date', 'Stamps', 'Receipts claimed', 'Rewards given', 'Sign-ups'],
        ...data.value.daily.map((d) => [d.date, d.stamps, d.receipts, d.rewards, d.signups]),
        [],
        ['Promo', 'Status', 'Receipts', 'Stamps', 'Customers', 'Rewards', 'Member sales', 'Reward cost'],
        ...data.value.by_promo.map((p) => [p.name, statusLabel(p.status), p.receipts, p.stamps, p.customers, p.rewards, p.sales, p.cost]),
    ]
    const csv = rows.map((r) => r.map((c) => `"${String(c ?? '').replace(/"/g, '""')}"`).join(',')).join('\n')
    const a = document.createElement('a')
    a.href = URL.createObjectURL(new Blob([csv], { type: 'text/csv;charset=utf-8' }))
    a.download = `promo-report-${data.value.period.start}-to-${data.value.period.end}.csv`
    a.click()
    toast.success('CSV downloaded.')
}
</script>

<template>
<div class="space-y-4">
    <!-- Filters -->
    <div class="pr-panel">
        <div class="flex flex-wrap items-end gap-3">
            <div class="flex flex-wrap gap-1">
                <button v-for="p in presets" :key="p.label" type="button" class="pr-chip" @click="preset(p)">{{ p.label }}</button>
            </div>
            <div><label class="pr-label">From</label><input v-model="dateFrom" type="date" class="pr-input" /></div>
            <div><label class="pr-label">To</label><input v-model="dateTo" type="date" class="pr-input" /></div>
            <div class="min-w-[180px]">
                <label class="pr-label">Promo</label>
                <select v-model="promoId" class="pr-input w-full" @change="load">
                    <option value="">All promos</option>
                    <option v-for="p in data?.promos ?? []" :key="p.id" :value="p.id">{{ p.name }}</option>
                </select>
            </div>
            <button type="button" class="pr-btn" :disabled="loading" @click="load">
                <RefreshCw v-if="loading" class="h-3.5 w-3.5 animate-spin" /><BarChart3 v-else class="h-3.5 w-3.5" /> Generate
            </button>
            <button type="button" class="pr-btn-ghost" :disabled="!data" @click="exportCSV"><Download class="h-3.5 w-3.5" /> Export CSV</button>
        </div>
    </div>

    <div v-if="loading && !data" class="pr-panel py-14 text-center text-sm text-[#68665f]">
        <RefreshCw class="mx-auto mb-2 h-5 w-5 animate-spin text-[#ef5b2a]" /> Loading promo report…
    </div>
    <div v-else-if="error" class="pr-panel border-[#edc4b7] bg-[#fbe9e4] text-center text-sm text-[#c0391b]">
        {{ error }} <button type="button" class="ml-2 underline" @click="load">Retry</button>
    </div>

    <template v-else-if="data && s">
        <div v-if="!hasActivity" class="pr-panel py-12 text-center">
            <Sparkles class="mx-auto mb-2 h-7 w-7 text-[#c9bfae]" />
            <p class="font-bold">No promo activity in this period</p>
            <p class="text-sm text-[#68665f]">Try a wider date range, or share the promo's QR so guests start collecting.</p>
        </div>

        <!-- Insights -->
        <div v-if="insights.length" class="pr-panel pr-insights">
            <p class="pr-kicker"><Lightbulb class="h-3 w-3" /> WHAT THIS MEANS</p>
            <ul class="mt-2 space-y-1.5">
                <li v-for="(t, i) in insights" :key="i" class="flex gap-2 text-sm"><span class="mt-2 h-1.5 w-1.5 shrink-0 rounded-full bg-[#ef5b2a]" />{{ t }}</li>
            </ul>
        </div>

        <!-- Reach -->
        <div class="pr-kpis">
            <div class="pr-kpi"><p><Users class="h-3.5 w-3.5" /> New sign-ups</p><strong>{{ num(s.new_customers) }}</strong><span>Customer accounts created</span></div>
            <div class="pr-kpi"><p><Users class="h-3.5 w-3.5" /> Active collectors</p><strong>{{ num(s.active_customers) }}</strong><span>{{ s.repeat_rate }}% came back 2+ times</span></div>
            <div class="pr-kpi"><p><Receipt class="h-3.5 w-3.5" /> Receipts claimed</p><strong>{{ num(s.receipts_claimed) }}</strong><span>{{ s.claim_rate }}% of {{ num(s.paid_orders) }} paid orders</span></div>
            <div class="pr-kpi"><p><Stamp class="h-3.5 w-3.5" /> Stamps issued</p><strong>{{ num(s.stamps_issued) }}</strong><span>{{ s.receipts_claimed ? (s.stamps_issued / s.receipts_claimed).toFixed(1) : 0 }} per receipt</span></div>
        </div>

        <!-- Value -->
        <div class="pr-kpis">
            <div class="pr-kpi is-featured"><p>Member sales</p><strong>{{ peso(s.participant_sales) }}</strong><span>{{ s.participant_share }}% of all paid sales</span></div>
            <div class="pr-kpi">
                <p>Avg ticket · members</p><strong>{{ peso(s.avg_ticket_members) }}</strong>
                <span>Others {{ peso(s.avg_ticket_others) }}
                    <b v-if="ticketLift !== null" :class="ticketLift >= 0 ? 'text-[#3f7a33]' : 'text-[#c0391b]'">{{ ticketLift >= 0 ? '+' : '' }}{{ ticketLift }}%</b>
                </span>
            </div>
            <div class="pr-kpi"><p><Gift class="h-3.5 w-3.5" /> Rewards given</p><strong>{{ num(s.rewards_given) }}</strong><span>{{ data.outstanding.rewards }} earned, not claimed yet</span></div>
            <div class="pr-kpi is-cost"><p>Promo cost</p><strong>{{ peso(s.reward_cost) }}</strong><span>{{ s.cost_pct_of_sales }}% of member sales · {{ peso(s.cost_per_stamp) }}/stamp</span></div>
        </div>

        <!-- Trend -->
        <div class="pr-panel">
            <div class="pr-head"><div><p class="pr-kicker">DAY BY DAY</p><h2>Stamps, claims &amp; rewards</h2></div><small>{{ data.period.start }} → {{ data.period.end }}</small></div>
            <apexchart type="line" height="300" :options="chartOptions" :series="chartSeries" />
        </div>

        <div class="grid gap-4 lg:grid-cols-2">
            <!-- Funnel -->
            <div class="pr-panel">
                <div class="pr-head"><div><p class="pr-kicker">CUSTOMER JOURNEY · ALL TIME</p><h2>From sign-up to reward</h2></div></div>
                <div class="space-y-3">
                    <div v-for="(f, i) in data.funnel" :key="f.label">
                        <div class="flex items-baseline justify-between text-sm">
                            <span class="font-semibold">{{ f.label }}</span>
                            <span class="tabular-nums"><b>{{ num(f.value) }}</b>
                                <small v-if="i > 0" class="ml-1 text-[#68665f]">{{ data.funnel[i - 1].value ? Math.round((f.value / data.funnel[i - 1].value) * 100) : 0 }}% of previous</small>
                            </span>
                        </div>
                        <div class="pr-bar mt-1"><div :style="{ width: `${(f.value / funnelMax) * 100}%`, opacity: 1 - i * 0.18 }" /></div>
                    </div>
                </div>
            </div>

            <!-- Cost breakdown -->
            <div class="pr-panel">
                <div class="pr-head"><div><p class="pr-kicker">WHAT THE REWARDS WERE WORTH</p><h2>Reward value</h2></div><small>{{ num(s.rewards_given) }} rewards</small></div>
                <p class="-mt-2 mb-3 text-xs text-[#68665f]">Cost to the café: <b class="text-[#c0391b]">{{ peso(s.reward_cost) }}</b> (discounts + cash). Amounts customers paid above a cap are sales, not cost.</p>
                <div v-if="costTotal > 0" class="pr-stack">
                    <div v-for="p in costParts" :key="p.label" :style="{ width: `${(p.value / costTotal) * 100}%`, background: p.color }" :title="`${p.label}: ${peso(p.value)}`" />
                </div>
                <dl class="mt-3 space-y-1.5 text-sm">
                    <div v-for="p in costParts" :key="p.label" class="flex items-center justify-between gap-3">
                        <dt class="flex items-center gap-2"><span class="h-2.5 w-2.5 rounded-sm" :style="{ background: p.color }" />{{ p.label }}</dt>
                        <dd class="tabular-nums font-semibold">{{ peso(p.value) }}</dd>
                    </div>
                    <div class="flex justify-between border-t border-[#ece5da] pt-1.5 text-xs text-[#68665f]">
                        <dt>Menu value of products given</dt><dd class="tabular-nums">{{ peso(s.reward_product_value) }}</dd>
                    </div>
                </dl>
            </div>
        </div>

        <!-- By promo -->
        <div class="pr-panel">
            <div class="pr-head"><div><p class="pr-kicker">COMPARE</p><h2>By promo</h2></div><small>In this period</small></div>
            <div class="overflow-x-auto">
                <table class="pr-table">
                    <thead><tr><th>Promo</th><th>Status</th><th>Receipts</th><th>Stamps</th><th>Customers</th><th>Rewards</th><th>Member sales</th><th>Cost</th></tr></thead>
                    <tbody>
                        <tr v-for="p in data.by_promo" :key="p.id" :class="promoId === p.id && 'is-on'" class="cursor-pointer" @click="promoId = p.id; load()">
                            <td class="font-semibold">{{ p.name }}</td><td>{{ statusLabel(p.status) }}</td>
                            <td>{{ num(p.receipts) }}</td><td>{{ num(p.stamps) }}</td><td>{{ num(p.customers) }}</td><td>{{ num(p.rewards) }}</td>
                            <td>{{ peso(p.sales) }}</td><td>{{ peso(p.cost) }}</td>
                        </tr>
                        <tr v-if="!data.by_promo.length"><td colspan="8" class="text-center text-[#68665f]">No promos yet.</td></tr>
                    </tbody>
                </table>
            </div>
        </div>

        <div class="grid gap-4 lg:grid-cols-2">
            <!-- Top customers -->
            <div class="pr-panel">
                <div class="pr-head"><div><p class="pr-kicker">LOYAL GUESTS</p><h2>Top customers</h2></div></div>
                <div class="overflow-x-auto">
                    <table class="pr-table">
                        <thead><tr><th>#</th><th>Customer</th><th>Receipts</th><th>Stamps</th><th>Rewards</th><th>Spend</th></tr></thead>
                        <tbody>
                            <tr v-for="(c, i) in data.top_customers" :key="i">
                                <td class="text-[#68665f]">{{ i + 1 }}</td><td class="font-semibold">{{ c.name }}</td>
                                <td>{{ c.receipts }}</td><td>{{ c.stamps }}</td><td>{{ c.rewards }}</td><td>{{ peso(c.spend) }}</td>
                            </tr>
                            <tr v-if="!data.top_customers.length"><td colspan="6" class="text-center text-[#68665f]">No claims in this period.</td></tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Reward products -->
            <div class="pr-panel">
                <div class="pr-head"><div><p class="pr-kicker">WHAT WAS HANDED OVER</p><h2>Reward products</h2></div></div>
                <div class="overflow-x-auto">
                    <table class="pr-table">
                        <thead><tr><th>Product</th><th>Qty</th><th>Menu value</th></tr></thead>
                        <tbody>
                            <tr v-for="r in data.reward_products" :key="r.name"><td class="font-semibold">{{ r.name }}</td><td>{{ r.qty }}</td><td>{{ peso(r.value) }}</td></tr>
                            <tr v-if="!data.reward_products.length"><td colspan="3" class="text-center text-[#68665f]">No product rewards in this period.</td></tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </template>
</div>
</template>

<style scoped>
.pr-panel { min-width: 0; padding: 18px; border: 1px solid #ded7cb; border-radius: 6px; background: #fffcf6; }
.pr-head { display: flex; justify-content: space-between; align-items: flex-start; flex-wrap: wrap; gap: 6px 14px; margin-bottom: 14px; }
.pr-head h2 { font-size: 18px; font-weight: 800; letter-spacing: -0.4px; }
.pr-head small { padding-top: 4px; font-size: 10px; color: #777268; }
.pr-kicker { display: flex; align-items: center; gap: 5px; margin-bottom: 5px; font-size: 8px; font-weight: 800; letter-spacing: 1.6px; color: #c3441c; }
.pr-label { display: block; margin-bottom: 4px; font-size: 11px; font-weight: 600; color: #68665f; }
.pr-input { border: 1px solid #d4cdbf; border-radius: 6px; padding: 8px 10px; font-size: 13px; background: #fff; color: #24231e; }
.pr-input:focus { outline: 2px solid #c3441c; outline-offset: 1px; }
.pr-chip { border: 1px solid #d4cdbf; border-radius: 6px; padding: 8px 11px; font-size: 12px; font-weight: 700; background: #fff; }
.pr-chip:hover { background: #efeadf; }
.pr-btn { display: inline-flex; align-items: center; gap: 6px; border-radius: 6px; padding: 9px 16px; font-size: 13px; font-weight: 800; color: #fff; background: #ef5b2a; }
.pr-btn:hover { background: #c3441c; }
.pr-btn:disabled, .pr-btn-ghost:disabled { opacity: 0.5; }
.pr-btn-ghost { display: inline-flex; align-items: center; gap: 6px; border: 1px solid #d4cdbf; border-radius: 6px; padding: 8px 14px; font-size: 13px; font-weight: 600; background: #fff; }
.pr-btn-ghost:hover { background: #efeadf; }
.pr-insights { background: #f2e5d8; border-color: #e4c4ab; }

.pr-kpis { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 10px; }
@media (min-width: 900px) { .pr-kpis { grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 12px; } }
@media (max-width: 480px) { .pr-kpi { padding: 13px; } .pr-kpi strong { font-size: 20px; } }
.pr-kpi { min-width: 0; padding: 16px; border: 1px solid #ded7cb; border-radius: 6px; background: #fffcf6; }
.pr-kpi p { display: flex; align-items: center; gap: 5px; font-size: 11px; font-weight: 700; color: #68665f; }
.pr-kpi strong { display: block; margin: 9px 0 4px; font-size: clamp(20px, 2.2vw, 28px); letter-spacing: -1px; line-height: 1.2; font-variant-numeric: tabular-nums; overflow-wrap: anywhere; }
.pr-kpi > span { display: block; font-size: 10px; line-height: 1.6; color: #777268; }
.pr-kpi.is-featured { background: #f2e5d8; border-color: #e4c4ab; }
.pr-kpi.is-featured strong { color: #c3441c; }
.pr-kpi.is-cost strong { color: #c0391b; }

.pr-bar { height: 10px; border-radius: 3px; background: #efeadf; overflow: hidden; }
.pr-bar > div { height: 100%; background: #ef5b2a; border-radius: 3px; transition: width 0.6s ease; }
.pr-stack { display: flex; gap: 3px; height: 30px; border-radius: 4px; overflow: hidden; }
.pr-stack > div { min-width: 3px; transition: width 0.6s ease; }

.pr-table { width: 100%; border-collapse: collapse; font-size: 13px; white-space: nowrap; }
.pr-table th { padding: 8px 10px; text-align: left; font-size: 10px; font-weight: 800; letter-spacing: 0.6px; text-transform: uppercase; color: #68665f; border-bottom: 1px solid #ded7cb; }
.pr-table td { padding: 9px 10px; border-bottom: 1px solid #ece5da; font-variant-numeric: tabular-nums; }
.pr-table tbody tr:hover { background: #f6f2e9; }
.pr-table tr.is-on { background: #f2e5d8; }
</style>
