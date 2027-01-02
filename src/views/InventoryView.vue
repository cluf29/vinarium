<template>
	<div class="inventory-view">
		<header class="inventory-view__header">
			<h2>{{ t('vinarium_app', 'Bestand') }}</h2>
			<span v-if="stats" class="inventory-view__subtitle">
				{{ headerSubtitle }}
			</span>
			<div class="inventory-view__sp"></div>
			<NcButton variant="primary" @click="wizardOpen = true">{{ t('vinarium_app', '+ Kauf erfassen') }}</NcButton>
			<NcActions :aria-label="t('vinarium_app', 'Weitere Aktionen')">
				<NcActionLink :href="csvUrl">
					<template #icon><DownloadIcon :size="20" /></template>
					{{ t('vinarium_app', 'CSV-Export herunterladen') }}
				</NcActionLink>
			</NcActions>
		</header>

		<!-- 5 flache Sub-Tabs (v4 .subtabs) -->
		<nav class="subtabs" role="tablist" :aria-label="t('vinarium_app', 'Bestand-Ansicht')">
			<button
				v-for="tab in subTabs"
				:key="tab.key"
				role="tab"
				:aria-selected="activeTab === tab.key"
				:class="['subtab', { 'subtab--active': activeTab === tab.key }]"
				@click="setTab(tab.key)"
			>
				{{ tab.label }} <span class="subtab__count">· {{ tab.count }}</span>
			</button>
		</nav>

		<!-- Filter nur im Flaschen-Tab -->
		<section v-if="activeTab === 'bottles'" class="filters">
			<label>
				{{ t('vinarium_app', 'Kategorie') }}
				<select v-model="filterColor" class="input" @change="applyFilter">
					<option value="">{{ t('vinarium_app', 'alle') }}</option>
					<option v-for="c in WINE_COLORS" :key="c" :value="c">{{ t('vinarium_app', WINE_COLOR_LABELS[c]) }}</option>
				</select>
			</label>
			<label>
				{{ t('vinarium_app', 'Süße') }}
				<select v-model="filterSweetness" class="input" @change="applyFilter">
					<option value="">{{ t('vinarium_app', 'alle') }}</option>
					<option v-for="s in SWEETNESS_VALUES" :key="s" :value="s">{{ t('vinarium_app', SWEETNESS_LABELS[s]) }}</option>
				</select>
			</label>
			<label>
				{{ t('vinarium_app', 'Status') }}
				<select v-model="filterStatus" class="input" @change="applyFilter">
					<option value="">{{ t('vinarium_app', 'alle') }}</option>
					<option v-for="(label, key) in BOTTLE_STATUS_LABELS" :key="key" :value="key">{{ t('vinarium_app', label) }}</option>
				</select>
			</label>
			<label>
				{{ t('vinarium_app', 'Jahrgang') }}
				<input v-model.number.lazy="filterYear" type="number" class="input" :placeholder="t('vinarium_app', 'z. B. 2020')" @change="applyFilter" />
			</label>
			<label>
				{{ t('vinarium_app', 'Weingut') }}
				<select v-model.number="filterProducerId" class="input" @change="applyFilter">
					<option :value="null">{{ t('vinarium_app', 'alle') }}</option>
					<option v-for="p in wineStore.producers" :key="p.id" :value="p.id">{{ p.name }}</option>
				</select>
			</label>
			<label>
				{{ t('vinarium_app', 'Trinkfenster') }}
				<select v-model.number="filterDrinkUntil" class="input" @change="applyFilter">
					<option :value="null">{{ t('vinarium_app', 'alle') }}</option>
					<option v-for="y in drinkUntilOptions" :key="y" :value="y">{{ t('vinarium_app', 'läuft bis {y}', { y }) }}</option>
				</select>
			</label>
			<button class="reset" @click="resetFilter">{{ t('vinarium_app', 'Filter zurücksetzen') }}</button>
		</section>

		<!-- Bottles-Tab -->
		<div v-show="activeTab === 'bottles'">
			<div v-if="store.bottles.length > 0" class="bottles-card">
				<table class="bottles">
					<thead>
						<tr>
							<th class="photo-col"></th>
							<th>{{ t('vinarium_app', 'Weingut') }}</th>
							<th>{{ t('vinarium_app', 'Wein') }}</th>
							<th>{{ t('vinarium_app', 'Jahrgang') }}</th>
							<th>{{ t('vinarium_app', 'Status') }}</th>
							<th>{{ t('vinarium_app', 'Slot') }}</th>
							<th class="rating-col">{{ t('vinarium_app', 'Bewertung') }}</th>
							<th class="actions-col"></th>
						</tr>
					</thead>
					<tbody>
						<tr
							v-for="b in store.bottles"
							:key="b.id"
							class="bottle-row"
							@click="openDetail(b.id)"
						>
							<td class="photo-cell">
								<span class="bottle-tile" :class="'bottle-tile--' + b.wine_color" :title="t('vinarium_app', WINE_COLOR_LABELS[b.wine_color])">
									<span
										v-if="b.photo_front_file_id !== null"
										class="bottle-tile__photo-indicator"
										:title="t('vinarium_app', 'Foto hinterlegt')"
									>
										<CameraIcon :size="10" />
									</span>
								</span>
							</td>
							<td>{{ b.producer_name }}</td>
							<td>
								{{ b.wine_name }}
								<span v-if="b.sweetness" class="chip chip--swt">{{ t('vinarium_app', SWEETNESS_LABELS[b.sweetness]) }}</span>
							</td>
							<td>{{ b.year }}</td>
							<td>
								<span class="chip" :class="chipClass(b.status)">{{ t('vinarium_app', BOTTLE_STATUS_LABELS[b.status]) }}</span>
								<span v-if="b.status === 'gifted' && b.event_recipient" class="event-info" :title="giftTooltip(b)">→ {{ b.event_recipient }}</span>
								<span v-else-if="b.status === 'lost' && b.event_note" class="event-info">({{ b.event_note }})</span>
							</td>
							<td>{{ formatSlotLabel(b) }}</td>
							<td class="rating-col">
								<span v-if="b.avg_rating !== null" class="rat">
									<span class="rat__val">{{ Number(b.avg_rating).toFixed(1) }}</span>
									<span class="rat__bar"><i :style="{ width: ratingPct(b.avg_rating) + '%' }"></i></span>
								</span>
								<span v-else class="muted">—</span>
							</td>
							<td class="actions-col" @click.stop>
								<NcActions
									v-if="b.status === 'in_storage'"
									:aria-label="t('vinarium_app', 'Aktionen')"
									:forceName="false"
								>
									<NcActionButton @click="openTasting(b.id)">
										<template #icon><GlassCorkIcon :size="20" /></template>
										{{ t('vinarium_app', 'Entkorken') }}
									</NcActionButton>
									<NcActionButton @click="openEvent(b.id, 'gift')">
										<template #icon><Gift :size="20" /></template>
										{{ t('vinarium_app', 'Verschenken') }}
									</NcActionButton>
									<NcActionButton @click="openEvent(b.id, 'lost')">
										<template #icon><CloseCircleOutline :size="20" /></template>
										{{ t('vinarium_app', 'Verloren') }}
									</NcActionButton>
								</NcActions>
								<NcActions
									v-else-if="b.status === 'gifted' || b.status === 'lost'"
									:aria-label="t('vinarium_app', 'Aktionen')"
								>
									<NcActionButton @click="doRestore(b.id)">
										<template #icon><Restore :size="20" /></template>
										{{ t('vinarium_app', 'Zurück in Bestand') }}
									</NcActionButton>
								</NcActions>
							</td>
						</tr>
					</tbody>
				</table>
			</div>
			<p v-else class="empty">{{ t('vinarium_app', 'Keine Flaschen gefunden.') }}</p>
			<p v-if="restoreError" class="restore-error">{{ restoreError }}</p>
		</div>

		<!-- Stammdaten-Tabs -->
		<div v-show="activeTab === 'producers'">
			<MasterDataPanel entityType="producers" @data-changed="loadStats" />
		</div>
		<div v-show="activeTab === 'wines'">
			<MasterDataPanel entityType="wines" @data-changed="loadStats" />
		</div>
		<div v-show="activeTab === 'purchases'">
			<MasterDataPanel entityType="purchases" @data-changed="loadStats" />
		</div>

		<!-- Detail-Modal mit Reitern + Prev/Next-Navigation -->
		<BottleDetailPanel
			:bottleId="detailBottleId"
			:bottleIds="bottleIdsInOrder"
			@close="closeDetail"
			@uncork="onDetailUncork"
			@gift="onDetailGift"
			@lose="onDetailLose"
			@photo-changed="onPhotoChanged"
			@data-changed="onPhotoChanged"
			@navigate="detailBottleId = $event"
		/>

		<!-- Modals -->
		<TastingDialog
			:open="tastingOpen"
			:bottleId="tastingBottleId"
			@close="tastingOpen = false"
			@consumed="onConsumed"
		/>
		<BottleEventDialog
			:open="eventOpen"
			:bottleId="eventBottleId"
			:mode="eventMode"
			@close="eventOpen = false"
			@done="onEventDone"
		/>
		<PurchaseWizardModal :open="wizardOpen" @close="wizardOpen = false" @complete="onWizardComplete" />
	</div>
</template>

<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { translate as t } from '@nextcloud/l10n'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcActions from '@nextcloud/vue/components/NcActions'
import NcActionButton from '@nextcloud/vue/components/NcActionButton'
import NcActionLink from '@nextcloud/vue/components/NcActionLink'
import DownloadIcon from 'vue-material-design-icons/Download.vue'
import Gift from 'vue-material-design-icons/Gift.vue'
import CloseCircleOutline from 'vue-material-design-icons/CloseCircleOutline.vue'
import GlassCorkIcon from 'vue-material-design-icons/BottleWine.vue'
import Restore from 'vue-material-design-icons/Restore.vue'
import CameraIcon from 'vue-material-design-icons/Camera.vue'
import TastingDialog from '@/components/TastingDialog.vue'
import BottleEventDialog from '@/components/BottleEventDialog.vue'
import PurchaseWizardModal from '@/components/PurchaseWizardModal.vue'
import MasterDataPanel from '@/components/MasterDataPanel.vue'
import BottleDetailPanel from '@/components/BottleDetailPanel.vue'
import { BOTTLE_STATUS_LABELS, SWEETNESS_LABELS, SWEETNESS_VALUES, WINE_COLORS, WINE_COLOR_LABELS, type BottleFilter, type BottleListItem, type BottleStatus, type Sweetness, type WineColor } from '@/types/api'
import { useBottleStore } from '@/stores/bottleStore'
import { useWineStore } from '@/stores/wineStore'
import { exportCsvUrl, fetchStats, type DashboardStats } from '@/api/dashboard'
import { errorMessage } from '@/utils/errorMessage'

type SubTab = 'bottles' | 'producers' | 'wines' | 'purchases'

const TAB_QUERY: Record<SubTab, string | undefined> = {
	bottles: undefined,
	producers: 'weinguter',
	wines: 'weine',
	purchases: 'kaufe',
}

const QUERY_TO_TAB: Record<string, SubTab> = {
	flaschen: 'bottles',
	weinguter: 'producers',
	weine: 'wines',
	// "Jahrgänge"-Tab gibt es nicht mehr — Jahrgänge sind im Weine-Tab integriert.
	jahrgange: 'wines',
	kaufe: 'purchases',
	// Legacy redirect
	stammdaten: 'producers',
	masterdata: 'producers',
}

const route = useRoute()
const router = useRouter()
const csvUrl = exportCsvUrl()
const store = useBottleStore()
const wineStore = useWineStore()

const tastingOpen = ref(false)
const tastingBottleId = ref<number | null>(null)
const eventOpen = ref(false)
const eventBottleId = ref<number | null>(null)
const eventMode = ref<'gift' | 'lost'>('gift')
const restoreError = ref<string | null>(null)
const wizardOpen = ref(false)
const currentYear = new Date().getFullYear()
const filterColor = ref<WineColor | ''>('')
const filterStatus = ref<BottleStatus | ''>('in_storage')
const filterYear = ref<number | null>(null)
const filterProducerId = ref<number | null>(null)
const filterDrinkUntil = ref<number | null>(null)
const filterSweetness = ref<Sweetness | ''>('')
const drinkUntilOptions = [currentYear, currentYear + 1, currentYear + 2]
const stats = ref<DashboardStats | null>(null)
const detailBottleId = ref<number | null>(null)

// Order of bottle ids in the current filtered view — used by the detail modal
// for prev/next navigation through the same list the user sees in the table.
const bottleIdsInOrder = computed(() => store.bottles.map(b => b.id))

const activeTab = ref<SubTab>(resolveTab(route.query.tab))

function resolveTab(q: unknown): SubTab {
	if (typeof q !== 'string') return 'bottles'
	return QUERY_TO_TAB[q] ?? 'bottles'
}

watch(() => route.query.tab, (q) => {
	activeTab.value = resolveTab(q)
})

const subTabs = computed(() => [
	{ key: 'bottles' as SubTab, label: t('vinarium_app', 'Flaschen'), count: stats.value?.inStorage ?? store.totalCount },
	{ key: 'producers' as SubTab, label: t('vinarium_app', 'Weingüter'), count: stats.value?.producerCount ?? 0 },
	{ key: 'wines' as SubTab, label: t('vinarium_app', 'Weine'), count: stats.value?.wineCount ?? 0 },
	{ key: 'purchases' as SubTab, label: t('vinarium_app', 'Käufe'), count: stats.value?.purchaseCount ?? 0 },
])

const headerSubtitle = computed(() => {
	const s = stats.value
	if (!s) return ''
	return t('vinarium_app', '{f} Flaschen · {w} Weine · {p} Weingüter', {
		f: s.inStorage,
		w: s.wineCount,
		p: s.producerCount,
	})
})

function setTab(tab: SubTab) {
	activeTab.value = tab
	const target = TAB_QUERY[tab]
	router.replace({ query: { ...route.query, tab: target } })
}

// --- Filter ↔ URL-Query (#90) ---
const STATUS_KEYS = Object.keys(BOTTLE_STATUS_LABELS) as BottleStatus[]

function intParam(v: unknown): number | null {
	return typeof v === 'string' && /^\d+$/.test(v) ? Number(v) : null
}

// Liest die Filter-Query-Parameter und initialisiert die Filter-Refs.
// Ohne jeglichen Filter-Parameter bleibt der Default-Status „in_storage".
function initFiltersFromQuery() {
	const q = route.query
	filterColor.value = typeof q.color === 'string' && (WINE_COLORS as readonly string[]).includes(q.color)
		? q.color as WineColor : ''
	// Status folgt dem View-Default „im Bestand", sofern nicht explizit in der URL
	// gesetzt (so zeigt der „Bald trinken"-Deep-Link nur Flaschen im Bestand).
	if (typeof q.status === 'string') {
		filterStatus.value = STATUS_KEYS.includes(q.status as BottleStatus) ? q.status as BottleStatus : ''
	} else {
		filterStatus.value = 'in_storage'
	}
	filterYear.value = intParam(q.year)
	filterProducerId.value = intParam(q.producer)
	filterDrinkUntil.value = intParam(q.drink_until)
	filterSweetness.value = typeof q.sweetness === 'string' && (SWEETNESS_VALUES as readonly string[]).includes(q.sweetness)
		? q.sweetness as Sweetness : ''
}

function currentFilter(): BottleFilter {
	return {
		color: filterColor.value || undefined,
		status: filterStatus.value || undefined,
		year: filterYear.value ?? undefined,
		producerId: filterProducerId.value ?? undefined,
		drinkUntilYearBefore: filterDrinkUntil.value ?? undefined,
		sweetness: filterSweetness.value || undefined,
	}
}

// Schreibt die aktiven Filter als Query-Parameter in die URL (Deep-Link-fähig),
// behält den aktiven Tab bei.
function syncUrl() {
	const query: Record<string, string> = {}
	if (typeof route.query.tab === 'string') query.tab = route.query.tab
	if (filterColor.value) query.color = filterColor.value
	// Always write status so the URL encodes the current state accurately.
	// Empty string = all bottles; absent param = 'in_storage' default (used by deep links).
	query.status = filterStatus.value
	if (filterYear.value != null) query.year = String(filterYear.value)
	if (filterProducerId.value != null) query.producer = String(filterProducerId.value)
	if (filterDrinkUntil.value != null) query.drink_until = String(filterDrinkUntil.value)
	if (filterSweetness.value) query.sweetness = filterSweetness.value
	router.replace({ query })
}

onMounted(async () => {
	initFiltersFromQuery()
	await Promise.all([
		store.fetchBottles(currentFilter()),
		wineStore.fetchAll(),
	])
	loadStats()
})

function ratingPct(rating: number | null): number {
	if (rating === null) return 0
	return Math.round((rating / 10) * 100)
}

function openDetail(id: number) {
	detailBottleId.value = id
}
function closeDetail() {
	detailBottleId.value = null
}

function onDetailUncork(id: number) {
	closeDetail()
	openTasting(id)
}
function onDetailGift(id: number) {
	closeDetail()
	openEvent(id, 'gift')
}
function onDetailLose(id: number) {
	closeDetail()
	openEvent(id, 'lost')
}

async function loadStats() {
	try {
		stats.value = await fetchStats()
	} catch (e) {
		console.error('Inventory stats error:', e)
	}
}

async function applyFilter() {
	syncUrl()
	await store.fetchBottles(currentFilter())
}

async function resetFilter() {
	filterColor.value = ''
	filterStatus.value = ''
	filterYear.value = null
	filterProducerId.value = null
	filterDrinkUntil.value = null
	filterSweetness.value = ''
	syncUrl()
	await store.fetchBottles({})
}

function openTasting(bottleId: number) {
	tastingBottleId.value = bottleId
	tastingOpen.value = true
}

async function onConsumed() {
	await store.fetchBottles(store.filter)
	wineStore.fetchVintageStock()
	loadStats()
}

function openEvent(bottleId: number, mode: 'gift' | 'lost') {
	eventBottleId.value = bottleId
	eventMode.value = mode
	eventOpen.value = true
}

async function onEventDone() {
	await store.fetchBottles(store.filter)
	wineStore.fetchVintageStock()
	loadStats()
}

async function onPhotoChanged() {
	await store.fetchBottles(store.filter)
}

async function onWizardComplete(_payload: { purchaseId: number; bottleCount: number }) {
	wizardOpen.value = false
	await store.fetchBottles(store.filter)
	wineStore.fetchVintageStock()
	loadStats()
}

function giftTooltip(b: BottleListItem): string {
	const parts: string[] = []
	if (b.event_recipient) parts.push(b.event_recipient)
	if (b.event_date) parts.push(b.event_date)
	if (b.event_note) parts.push(b.event_note)
	return parts.join(' · ')
}

async function doRestore(id: number) {
	restoreError.value = null
	try {
		await store.restoreBottle(id)
		wineStore.fetchVintageStock()
	} catch (e) {
		restoreError.value = errorMessage(e, t('vinarium_app', 'Zurücksetzen fehlgeschlagen'))
	}
}

function chipClass(status: BottleStatus): string {
	switch (status) {
		case 'in_storage': return 'chip--stk'
		case 'consumed': return 'chip--csm'
		case 'gifted': return 'chip--gft'
		case 'lost': return 'chip--lst'
	}
	return ''
}

function formatSlotLabel(b: { status: BottleStatus; slot_id: number | null; slot_level: number | null; slot_row: string | null; slot_column: number | null; compartment_label: string | null }): string {
	if (b.status !== 'in_storage') return '—'
	if (!b.slot_id) return t('vinarium_app', 'Parkzone')
	const level = (b.slot_level ?? 0) + 1
	const col = (b.slot_column ?? 0) + 1
	const label = b.compartment_label ?? '?'
	if (b.slot_row === 'back') {
		return t('vinarium_app', '{label}, E{level}, H{col}', { label, level, col })
	}
	return t('vinarium_app', '{label}, E{level}, V{col}', { label, level, col })
}
</script>

<style scoped>
.inventory-view {
	padding: 20px 24px;
	max-width: 1400px;
}
@media (max-width: 1024px) {
	.inventory-view { padding-left: 56px; }
}
.inventory-view__header {
	display: flex;
	align-items: baseline;
	gap: 12px;
	margin-bottom: 12px;
	flex-wrap: wrap;
}
.inventory-view__header h2 {
	font-size: 24px;
	font-weight: 600;
	letter-spacing: -0.01em;
}
.inventory-view__subtitle {
	color: var(--color-text-maxcontrast);
	font-size: 13px;
	font-variant-numeric: tabular-nums;
}
.inventory-view__sp { flex: 1; }

/* 5 flache Sub-Tabs nach v4 .subtabs */
.subtabs {
	display: flex;
	gap: 2px;
	border-bottom: 1px solid var(--color-border, #d2d4d7);
	margin-bottom: 16px;
}
.subtab {
	font-family: inherit;
	font-size: 14px;
	font-weight: 600;
	color: var(--color-text-maxcontrast);
	background: none;
	border: none;
	border-bottom: 2px solid transparent;
	border-radius: 0;
	box-shadow: none;
	padding: 10px 16px;
	cursor: pointer;
	margin-bottom: -1px;
	outline: none;
	min-height: 0;
	min-width: 0;
}
.subtab:hover {
	background: transparent;
	color: var(--color-main-text);
	box-shadow: none;
}
.subtab:focus-visible {
	box-shadow: inset 0 0 0 2px var(--color-primary-element, #0082c9);
}
.subtab--active {
	color: var(--color-primary-element, #0082c9);
	border-bottom-color: var(--color-primary-element, #0082c9);
}
.subtab__count {
	color: var(--color-text-maxcontrast);
	font-weight: 400;
}
.subtab--active .subtab__count { color: inherit; opacity: 0.85; }

.cat {
	display: inline-flex;
	align-items: center;
	gap: 7px;
	white-space: nowrap;
}
.dot {
	display: inline-block;
	width: 10px;
	height: 10px;
	border-radius: 50%;
	flex-shrink: 0;
}

/* Filter-Bar als helle Card */
.filters {
	display: flex;
	flex-wrap: wrap;
	gap: 1rem;
	align-items: end;
	margin-bottom: 0;
	padding: 0.875rem 1rem;
	background: var(--color-main-background);
	border: 1px solid var(--color-border, #d2d4d7);
	border-radius: var(--border-radius);
}
.filters label {
	display: flex;
	flex-direction: column;
	font-size: 0.85rem;
	color: var(--color-text-maxcontrast);
	font-weight: 600;
}
.input {
	margin-top: 0.25rem;
	padding: 0.4rem 0.6rem;
	border: 1px solid var(--color-border);
	border-radius: var(--border-radius-element, 8px);
	background: var(--color-main-background);
	color: var(--color-main-text);
	min-width: 140px;
}
.reset {
	background: none;
	border: none;
	color: var(--color-text-maxcontrast);
	font-size: 0.85rem;
	padding: 0.5rem 0.25rem;
	cursor: pointer;
	align-self: end;
}
.reset:hover { color: var(--color-main-text); }

/* Tabelle in Card-Wrapper (v4) */
.bottles-card {
	background: var(--color-main-background, #fff);
	border: 1px solid var(--color-border, #d2d4d7);
	border-radius: var(--border-radius, 8px);
	overflow: hidden;
}
.bottles {
	width: 100%;
	border-collapse: collapse;
	font-size: 14px;
}
.bottles tbody tr:hover {
	background: var(--color-background-hover);
}
.bottle-row { cursor: pointer; }

.bottles .rating-col { width: 110px; }
.bottles .actions-col { width: 56px; text-align: right; }

/* Bewertungs-Bar (analog DashboardView .rat) */
.rat {
	display: inline-flex;
	align-items: center;
	gap: 7px;
	font-variant-numeric: tabular-nums;
}
.rat__val {
	font-weight: 700;
	color: var(--color-primary-element, #0082c9);
	font-size: 14px;
	min-width: 30px;
	text-align: right;
}
.rat__bar {
	width: 70px;
	height: 7px;
	background: var(--color-background-dark, #e9eaec);
	border-radius: var(--border-radius-element, 8px);
	overflow: hidden;
}
.rat__bar > i {
	display: block;
	height: 100%;
	background: var(--color-primary-element, #0082c9);
	border-radius: var(--border-radius-element, 8px);
}
.muted { color: var(--color-text-maxcontrast); }

/* Status-Chips (analog Dashboard) */
.chip {
	font-size: 11.5px;
	font-weight: 600;
	border-radius: var(--border-radius-element, 8px);
	padding: 3px 10px;
	display: inline-flex;
	align-items: center;
	gap: 5px;
	white-space: nowrap;
}
.chip--stk { background: var(--color-success); color: var(--color-success-text); }
.chip--csm { background: var(--color-background-dark); color: var(--color-text-maxcontrast); }
.chip--gft { background: var(--color-warning); color: var(--color-warning-text); }
.chip--lst { background: var(--color-error); color: var(--color-error-text); }
/* Süße ist eine Zusatzinfo neben dem Weinnamen, kein Status — daher
   zurückhaltender als die Status-Chips (#89). */
.chip--swt {
	background: var(--color-background-dark);
	color: var(--color-text-maxcontrast);
	font-weight: 500;
	margin-left: 6px;
}

/* Fallback-Tile, wenn keine Foto-URL existiert */
.bottle-tile {
	position: relative;
	display: inline-block;
	width: 40px;
	height: 40px;
	border-radius: 4px;
	box-shadow: 0 1px 2px rgba(0, 0, 0, 0.08);
}
.bottle-tile__photo-indicator {
	position: absolute;
	right: 2px;
	bottom: 2px;
	width: 14px;
	height: 14px;
	border-radius: 50%;
	background: rgba(0, 0, 0, 0.55);
	color: #fff;
	display: inline-flex;
	align-items: center;
	justify-content: center;
	line-height: 0;
}
.bottle-tile__photo-indicator :deep(.material-design-icon__svg) {
	width: 10px;
	height: 10px;
}
.bottle-tile--red { background: linear-gradient(135deg, #efd9d8, #7a2a28); }
.bottle-tile--white { background: linear-gradient(135deg, #f7f1d4, #c9b85a); }
.bottle-tile--rose { background: linear-gradient(135deg, #f6e0e1, #cf8c8d); }
.bottle-tile--sparkling { background: linear-gradient(135deg, #f4ecbf, #b8a64e); }
.bottle-tile--dessert { background: linear-gradient(135deg, #f0dcb8, #b07d3a); }
.bottle-tile--fortified { background: linear-gradient(135deg, #dec1ad, #6e3a2a); }

.event-info {
	color: var(--color-text-maxcontrast);
	font-size: 0.85rem;
	margin-left: 0.25rem;
}
.restore-error {
	margin: 1rem 0 0;
	padding: 0.5rem 0.75rem;
	background: var(--color-error);
	border-left: 3px solid var(--color-element-error);
	border-radius: var(--border-radius);
	color: var(--color-error-text);
	font-size: 0.9rem;
}
.actions-cell {
	display: flex;
	flex-wrap: nowrap;
	align-items: center;
	gap: 0.25rem;
}
.bottles th, .bottles td {
	text-align: left;
	padding: 11px 10px;
	vertical-align: middle;
}
.bottles td {
	border-bottom: 1px solid var(--color-border, #d2d4d7);
}
.bottles tbody tr:last-child td { border-bottom: none; }
.bottles th {
	background: transparent;
	font-weight: 600;
	font-size: 12px;
	color: var(--color-text-maxcontrast);
	padding: 9px 10px;
	border-bottom: 1px solid var(--color-border, #d2d4d7);
}
.empty {
	color: var(--color-text-maxcontrast);
	font-style: italic;
	padding: 2rem;
	text-align: center;
}
.photo-col { width: 48px; }
.photo-cell {
	padding: 0.25rem 0.5rem;
	width: 48px;
}
</style>
