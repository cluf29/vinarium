<template>
	<NcModal v-if="open" :labelId="titleId" @keydown.esc="(e: KeyboardEvent) => escCloses(e, () => $emit('close'))" @close="$emit('close')">
		<div class="edit-modal">
			<h2 :id="titleId">{{ title }}</h2>

			<template v-if="type === 'producer' && producer">
				<label class="field"><span>{{ t('vinarium_app', 'Name *') }}</span><input v-model="producer.name" class="input" /></label>
				<label class="field"><span>{{ t('vinarium_app', 'Land') }}</span><input v-model.lazy="producerCountry" class="input" /></label>
				<label class="field"><span>{{ t('vinarium_app', 'Region') }}</span><input v-model.lazy="producerRegion" class="input" /></label>
				<label class="field"><span>{{ t('vinarium_app', 'Website') }}</span><input v-model.lazy="producerWebsite" class="input" /></label>
				<label class="field"><span>{{ t('vinarium_app', 'Notizen') }}</span><textarea v-model.lazy="producerNotes" class="input" rows="3" /></label>
			</template>

			<template v-else-if="type === 'wine' && wine">
				<label class="field"><span>{{ t('vinarium_app', 'Name *') }}</span><input v-model="wine.name" class="input" /></label>
				<label class="field"><span>{{ t('vinarium_app', 'Farbe *') }}</span>
					<select v-model="wine.color" class="input">
						<option v-for="c in WINE_COLORS" :key="c" :value="c">{{ t('vinarium_app', WINE_COLOR_LABELS[c]) }}</option>
					</select>
				</label>
				<label class="field"><span>{{ t('vinarium_app', 'Appellation') }}</span><input v-model.lazy="wineAppellation" class="input" /></label>
				<div class="field">
					<span>{{ t('vinarium_app', 'Barcode') }}</span>
					<div class="barcode-row">
						<input v-model="wineBarcode" class="input" :aria-label="t('vinarium_app', 'Barcode')">
						<BarcodeScannerButton @detected="onBarcodeScanned" />
						<BarcodeLookupButton :code="wineBarcode" @found="onWineLookupFound" />
					</div>
				</div>
				<label class="field"><span>{{ t('vinarium_app', 'Notizen zur Cuvée') }}</span><textarea v-model.lazy="wineNotes" class="input" rows="3" /></label>
			</template>

			<template v-else-if="type === 'purchase' && purchase">
				<label class="field">
					<span>{{ t('vinarium_app', 'Kaufdatum *') }}</span>
					<input v-model="purchaseDate" type="date" class="input" />
				</label>
				<div class="field-row">
					<label class="field"><span>{{ t('vinarium_app', 'Stückpreis') }}</span>
						<input v-model.number="purchaseUnitPrice" type="number" step="0.01" class="input" />
					</label>
					<label class="field"><span>{{ t('vinarium_app', 'Währung') }}</span>
						<select v-model="purchaseCurrency" class="input">
							<option v-for="code in currencyOptions" :key="code" :value="code">{{ code }}</option>
						</select>
					</label>
				</div>
				<label class="field"><span>{{ t('vinarium_app', 'Händler') }}</span>
					<input v-model="purchaseVendor" class="input" list="vinarium-vendor-list" />
					<datalist id="vinarium-vendor-list">
						<option v-for="v in knownVendors" :key="v" :value="v" />
					</datalist>
				</label>
				<label class="field"><span>{{ t('vinarium_app', 'Notizen') }}</span>
					<textarea v-model="purchaseNotes" class="input" rows="2" />
				</label>
				<p class="hint">
					{{ t('vinarium_app', 'Anzahl ({n}) und Flaschengröße ({size} ml) sind nach Anlegen nicht änderbar — Kauf neu anlegen.', { n: purchase.quantity, size: purchase.bottle_size_ml }) }}
				</p>
			</template>

			<template v-else-if="type === 'vintage' && vintage">
				<label class="field"><span>{{ t('vinarium_app', 'Jahr *') }}</span><input v-model.number="vintage.year" type="number" class="input" /></label>
				<label class="field"><span>{{ t('vinarium_app', 'Alkohol %') }}</span><input v-model.number="vintageAlcohol" type="number" step="0.1" class="input" /></label>
				<label class="field">
					<span>{{ t('vinarium_app', 'Rebsorten (jahrgangsspezifisch)') }}</span>
					<input v-model.lazy="vintageGrapeVarieties" class="input" :placeholder="t('vinarium_app', 'z. B. Merlot 70%, Cabernet Franc 30%')" />
				</label>
				<label class="field">
					<span>{{ t('vinarium_app', 'Süße') }}</span>
					<select v-model="vintageSweetness" class="input">
						<option value="">{{ t('vinarium_app', '— nicht angegeben —') }}</option>
						<option v-for="s in SWEETNESS_VALUES" :key="s" :value="s">{{ t('vinarium_app', SWEETNESS_LABELS[s]) }}</option>
					</select>
				</label>
				<div class="field-row">
					<label class="field"><span>{{ t('vinarium_app', 'Trinken ab (Jahr)') }}</span><input v-model.number="vintageDrinkFromYear" type="number" min="1900" class="input" :placeholder="t('vinarium_app', 'z. B. 2025')" /></label>
					<label class="field"><span>{{ t('vinarium_app', 'Trinken bis (Jahr)') }}</span><input v-model.number="vintageDrinkUntilYear" type="number" min="1900" class="input" :placeholder="t('vinarium_app', 'z. B. 2032')" /></label>
				</div>
				<div class="field-row">
					<label class="field"><span>{{ t('vinarium_app', 'Externe Bewertung') }}</span><input v-model.number="vintageExternalRating" type="number" step="0.1" class="input" /></label>
					<label class="field"><span>{{ t('vinarium_app', 'Bewertungsquelle') }}</span><input v-model.lazy="vintageRatingSource" class="input" :placeholder="t('vinarium_app', 'z. B. Parker, Vinous')" /></label>
				</div>
				<label class="field"><span>{{ t('vinarium_app', 'Referenz-URL') }}</span><input v-model.lazy="vintageReferenceUrl" class="input" /></label>
				<label class="field"><span>{{ t('vinarium_app', 'Beschreibung') }}</span><textarea v-model.lazy="vintageDescription" class="input" rows="3" /></label>
				<div v-if="vintage.id" class="field">
					<span>{{ t('vinarium_app', 'Etikett') }}</span>
					<LabelPhotoEditor
						:vintageId="vintage.id"
						:frontFileId="vintage.photoFrontFileId"
						:backFileId="vintage.photoBackFileId"
						:showScopeHint="false"
						@changed="onLabelPhotoChanged"
					/>
				</div>
			</template>

			<div class="actions">
				<NcButton @click="$emit('close')">{{ t('vinarium_app', 'Abbrechen') }}</NcButton>
				<NcButton variant="primary" :disabled="saving || !isValid" @click="save">{{ t('vinarium_app', 'Speichern') }}</NcButton>
			</div>
		</div>
	</NcModal>
</template>

<script setup lang="ts">
import { escCloses } from '@/utils/modalEsc'
import { computed, ref, watch, useId } from 'vue'
import { translate as t } from '@nextcloud/l10n'
import LabelPhotoEditor from '@/components/LabelPhotoEditor.vue'
import BarcodeScannerButton from '@/components/BarcodeScannerButton.vue'
import BarcodeLookupButton from '@/components/BarcodeLookupButton.vue'
import type { LabelSide } from '@/api/vintages'
import NcModal from '@nextcloud/vue/components/NcModal'
import NcButton from '@nextcloud/vue/components/NcButton'
import { SWEETNESS_LABELS, SWEETNESS_VALUES, WINE_COLORS, WINE_COLOR_LABELS, type BarcodeLookupResult, type Producer, type PurchaseListItem, type Sweetness, type Vintage, type Wine } from '@/types/api'
import { useWineStore } from '@/stores/wineStore'
import { useCellarStore } from '@/stores/cellarStore'
import { currencyChoices } from '@/utils/currency'
import { listVendors } from '@/api/purchases'

// NcModal :name baut eine Kopfzeile, die ueber der Nextcloud-Leiste schwebt (#314).
const titleId = useId()

type EntityType = 'producer' | 'wine' | 'vintage' | 'purchase'

const props = defineProps<{
	open: boolean
	type: EntityType
	entityId: number | null
}>()
const emit = defineEmits<{
	(e: 'close'): void
	(e: 'saved'): void
}>()

const store = useWineStore()
const cellarStore = useCellarStore()
const saving = ref(false)
const producer = ref<Producer | null>(null)
const wine = ref<Wine | null>(null)
const vintage = ref<Vintage | null>(null)

/**
 * Photos are stored the moment they are uploaded, not on Save — the file already
 * lives in the user's storage by then. Mirroring the ids into the local copy
 * keeps the form showing what the server has.
 */
function onLabelPhotoChanged(side: LabelSide, fileId: number | null) {
	if (!vintage.value) return
	if (side === 'front') {
		vintage.value.photoFrontFileId = fileId
		return
	}
	vintage.value.photoBackFileId = fileId
}
const purchase = ref<PurchaseListItem | null>(null)
const knownVendors = ref<string[]>([])

const purchaseDate = computed({
	get: () => purchase.value?.purchased_at?.slice(0, 10) ?? '',
	set: (v: string) => { if (purchase.value) purchase.value.purchased_at = v },
})
const purchaseUnitPrice = computed({
	get: () => purchase.value?.unit_price ?? null,
	set: (v: number | null) => { if (purchase.value) purchase.value.unit_price = v },
})
const purchaseCurrency = computed({
	get: () => purchase.value?.currency ?? cellarStore.activeCurrency,
	set: (v: string) => { if (purchase.value) purchase.value.currency = v },
})
const currencyOptions = computed(() => currencyChoices(cellarStore.activeCurrency, purchase.value?.currency))
const purchaseVendor = computed({
	get: () => purchase.value?.vendor ?? '',
	set: (v: string) => { if (purchase.value) purchase.value.vendor = v || null },
})
const purchaseNotes = computed({
	get: () => purchase.value?.notes ?? '',
	set: (v: string) => { if (purchase.value) purchase.value.notes = v || null },
})

const producerCountry = computed({
	get: () => producer.value?.country ?? '',
	set: (v: string) => { if (producer.value) producer.value.country = v || null },
})
const producerRegion = computed({
	get: () => producer.value?.region ?? '',
	set: (v: string) => { if (producer.value) producer.value.region = v || null },
})
const producerWebsite = computed({
	get: () => producer.value?.website ?? '',
	set: (v: string) => { if (producer.value) producer.value.website = v || null },
})
const producerNotes = computed({
	get: () => producer.value?.notes ?? '',
	set: (v: string) => { if (producer.value) producer.value.notes = v || null },
})
const wineAppellation = computed({
	get: () => wine.value?.appellation ?? '',
	set: (v: string) => { if (wine.value) wine.value.appellation = v || null },
})
const wineBarcode = computed({
	get: () => wine.value?.barcode ?? '',
	set: (v: string) => { if (wine.value) wine.value.barcode = v || null },
})
const wineNotes = computed({
	get: () => wine.value?.notes ?? '',
	set: (v: string) => { if (wine.value) wine.value.notes = v || null },
})
const vintageAlcohol = computed({
	get: () => vintage.value?.alcoholPercent ?? null,
	set: (v: number | null) => { if (vintage.value) vintage.value.alcoholPercent = v },
})
const vintageGrapeVarieties = computed({
	get: () => vintage.value?.grapeVarieties ?? '',
	set: (v: string) => { if (vintage.value) vintage.value.grapeVarieties = v || null },
})
const vintageDrinkFromYear = computed({
	get: () => vintage.value?.drinkFromYear ?? null,
	set: (v: number | null) => { if (vintage.value) vintage.value.drinkFromYear = v },
})
const vintageDrinkUntilYear = computed({
	get: () => vintage.value?.drinkUntilYear ?? null,
	set: (v: number | null) => { if (vintage.value) vintage.value.drinkUntilYear = v },
})
const vintageExternalRating = computed({
	get: () => vintage.value?.externalRating ?? null,
	set: (v: number | null) => { if (vintage.value) vintage.value.externalRating = v },
})
const vintageRatingSource = computed({
	get: () => vintage.value?.externalRatingSource ?? '',
	set: (v: string) => { if (vintage.value) vintage.value.externalRatingSource = v || null },
})
const vintageReferenceUrl = computed({
	get: () => vintage.value?.referenceUrl ?? '',
	set: (v: string) => { if (vintage.value) vintage.value.referenceUrl = v || null },
})
const vintageDescription = computed({
	get: () => vintage.value?.description ?? '',
	set: (v: string) => { if (vintage.value) vintage.value.description = v || null },
})
const vintageSweetness = computed({
	get: () => vintage.value?.sweetness ?? '',
	set: (v: Sweetness | '') => { if (vintage.value) vintage.value.sweetness = v || null },
})

const title = computed(() => {
	const isCreate = props.entityId === null
	if (props.type === 'producer') return isCreate ? t('vinarium_app', 'Weingut erfassen') : t('vinarium_app', 'Weingut bearbeiten')
	if (props.type === 'wine') return isCreate ? t('vinarium_app', 'Wein erfassen') : t('vinarium_app', 'Wein bearbeiten')
	if (props.type === 'purchase') return t('vinarium_app', 'Kauf bearbeiten')
	return isCreate ? t('vinarium_app', 'Jahrgang erfassen') : t('vinarium_app', 'Jahrgang bearbeiten')
})

const isValid = computed(() => {
	if (props.type === 'producer') return !!producer.value?.name?.trim()
	if (props.type === 'wine') return !!wine.value?.name?.trim()
	if (props.type === 'vintage') {
		const y = vintage.value?.year ?? 0
		return y >= 1900 && y <= new Date().getFullYear() + 2
	}
	if (props.type === 'purchase') return !!purchase.value?.purchased_at
	return false
})

watch([() => props.open, () => props.entityId, () => props.type], async () => {
	if (!props.open) return
	if (props.entityId === null) {
		if (props.type === 'producer') {
			producer.value = { id: 0, ownerUserId: '', name: '', country: null, region: null, website: null, notes: null }
		}
		return
	}
	if (props.type === 'producer') {
		const found = store.producers.find(p => p.id === props.entityId)
		producer.value = found ? { ...found } : null
	} else if (props.type === 'wine') {
		const found = store.wines.find(w => w.id === props.entityId)
		wine.value = found ? { ...found } : null
	} else if (props.type === 'vintage') {
		const found = store.vintages.find(v => v.id === props.entityId)
		vintage.value = found ? { ...found } : null
	} else if (props.type === 'purchase') {
		const found = store.purchases.find(p => p.id === props.entityId)
		purchase.value = found ? { ...found } : null
		try {
			await cellarStore.ensureLoaded()
		} catch {
			// fall back to EUR when the cellar list is unavailable
		}
		try {
			knownVendors.value = await listVendors()
		} catch {
			knownVendors.value = []
		}
	}
}, { immediate: true })

function onBarcodeScanned(code: string) {
	wineBarcode.value = code
}

function onWineLookupFound(result: BarcodeLookupResult) {
	if (!wine.value) return
	if (result.name) wine.value.name = result.name
	if (result.color) wine.value.color = result.color
}

async function save() {
	saving.value = true
	try {
		if (props.entityId === null) {
			if (props.type === 'producer' && producer.value) {
				await store.createProducer({
					name: producer.value.name,
					country: producer.value.country,
					region: producer.value.region,
					website: producer.value.website,
					notes: producer.value.notes,
				})
				emit('saved')
			}
		} else if (props.type === 'producer' && producer.value) {
			await store.updateProducer(producer.value.id, {
				name: producer.value.name,
				country: producer.value.country,
				region: producer.value.region,
				website: producer.value.website,
				notes: producer.value.notes,
			})
		} else if (props.type === 'wine' && wine.value) {
			await store.updateWine(wine.value.id, {
				name: wine.value.name,
				color: wine.value.color,
				data: {
					appellation: wine.value.appellation,
					barcode: wine.value.barcode,
					notes: wine.value.notes,
				},
			})
		} else if (props.type === 'purchase' && purchase.value) {
			await store.updatePurchase(purchase.value.id, {
				purchasedAt: purchase.value.purchased_at,
				unitPrice: purchase.value.unit_price,
				currency: purchase.value.currency,
				vendor: purchase.value.vendor,
				notes: purchase.value.notes,
			})
		} else if (props.type === 'vintage' && vintage.value) {
			await store.updateVintage(vintage.value.id, {
				year: vintage.value.year,
				data: {
					alcoholPercent: vintage.value.alcoholPercent,
					grapeVarieties: vintage.value.grapeVarieties,
					drinkFromYear: vintage.value.drinkFromYear,
					drinkUntilYear: vintage.value.drinkUntilYear,
					externalRating: vintage.value.externalRating,
					externalRatingSource: vintage.value.externalRatingSource,
					description: vintage.value.description,
					referenceUrl: vintage.value.referenceUrl,
					sweetness: vintage.value.sweetness,
				},
			})
		}
		emit('close')
	} finally {
		saving.value = false
	}
}
</script>

<style scoped>
.edit-modal {
	padding: 2rem;
	min-width: 420px;
}
.field-row {
	display: flex;
	gap: 12px;
}
.field-row .field { flex: 1; }
.hint {
	font-size: 12.5px;
	color: var(--color-text-maxcontrast);
	margin: 6px 0 12px;
	padding: 8px 10px;
	background: var(--color-background-hover);
	border-left: 3px solid var(--color-border);
	border-radius: 4px;
}
.edit-modal h2 {
	margin-bottom: 1.5rem;
}
.field {
	display: block;
	margin-bottom: 1rem;
}
.field span {
	display: block;
	font-size: 0.85rem;
	color: var(--color-text-maxcontrast);
	margin-bottom: 0.25rem;
}
.input {
	width: 100%;
	padding: 0.5rem;
	border: 1px solid var(--color-border);
	border-radius: var(--border-radius);
	background: var(--color-main-background);
	color: var(--color-main-text);
	font-family: inherit;
}
.field-row {
	display: grid;
	grid-template-columns: 1fr 1fr;
	gap: 1rem;
}
.barcode-row {
	display: flex;
	flex-wrap: wrap;
	align-items: center;
	gap: 0.5rem;
}
.barcode-row .input {
	flex: 1;
	min-width: 0;
}
.actions {
	display: flex;
	justify-content: flex-end;
	gap: 0.5rem;
	margin-top: 1.5rem;
}
</style>
