<template>
	<NcDialog :open="open" :name="t('vinarium_app', 'Neues Regal anlegen')" @update:open="$emit('close')">
		<div class="wizard">
			<!-- Step 1: type + name -->
			<div v-if="step === 1" class="wizard__step">
				<h3 class="wizard__title">{{ t('vinarium_app', 'Regal-Grunddaten') }}</h3>
				<div class="kind-cards" role="radiogroup" :aria-label="t('vinarium_app', 'Aufbewahrungstyp')">
					<button
						v-for="k in SHELF_KINDS"
						:key="k"
						type="button"
						class="kind-card"
						:class="{ 'kind-card--active': kind === k }"
						role="radio"
						:aria-checked="kind === k"
						:data-kind="k"
						@click="selectKind(k)"
					>
						<ShelfKindIcon :kind="k" :size="28" />
						<span class="kind-card__label">{{ shelfKindLabel(k) }}</span>
					</button>
				</div>
				<label class="wizard__label">
					{{ t('vinarium_app', 'Name des Regals') }}
					<input
						v-model="name"
						type="text"
						class="wizard__input"
						placeholder="z. B. Holzregal Keller"
						@input="nameTouched = true"
					>
				</label>
			</div>

			<!-- Step 2: dimensions, preview and advanced settings -->
			<div v-else-if="step === 2" class="wizard__step">
				<h3 class="wizard__title">{{ t('vinarium_app', 'Abmessungen') }}</h3>
				<div class="dims">
					<label class="wizard__label">
						{{ t('vinarium_app', 'Anzahl Ebenen (1–10)') }}
						<input
							:value="levelCount"
							type="number"
							min="1"
							max="10"
							class="wizard__input wizard__input--short"
							@input="onLevelCountInput"
							@blur="onNumberBlur($event, levelCount)"
						>
					</label>
					<label class="wizard__label">
						{{ t('vinarium_app', 'Flaschen pro Ebene (1–30)') }}
						<input
							:value="bottlesPerLevel"
							type="number"
							min="1"
							max="30"
							class="wizard__input wizard__input--short"
							@input="onBottlesPerLevelInput"
							@blur="onNumberBlur($event, bottlesPerLevel)"
						>
					</label>
				</div>
				<label class="dims__toggle">
					<input
						type="checkbox"
						:checked="doubleDepth"
						@change="onDoubleDepthChange"
					>
					<span>{{ t('vinarium_app', 'Doppelte Tiefe') }}</span>
				</label>

				<div class="preview">
					<span class="preview__label">{{ t('vinarium_app', 'Vorschau') }}</span>
					<p class="preview__dims">{{ levelCount }} × {{ bottlesPerLevel }} · {{ placesLabel }}</p>
					<div class="preview__grid">
						<div v-for="(level, idx) in previewLevels" :key="idx" class="preview__level">
							<div v-if="level.columnsBack !== null && level.columnsBack > 0" class="preview__row preview__row--back">
								<span v-for="col in level.columnsBack" :key="`b-${col}`" class="preview__bottle preview__bottle--back"></span>
							</div>
							<div class="preview__row preview__row--front">
								<span v-for="col in level.columnsFront" :key="`f-${col}`" class="preview__bottle"></span>
							</div>
						</div>
					</div>
				</div>

				<button
					type="button"
					class="advanced__toggle"
					:aria-expanded="showAdvanced"
					@click="showAdvanced = !showAdvanced"
				>
					<span class="advanced__arrow">{{ showAdvanced ? '▾' : '▸' }}</span>
					{{ t('vinarium_app', 'Erweitert') }}
				</button>

				<div v-if="showAdvanced" class="advanced">
					<label class="wizard__label">
						{{ t('vinarium_app', 'Anzahl Fächer (1–20)') }}
						<input
							:value="compartmentCount"
							type="number"
							min="1"
							max="20"
							class="wizard__input wizard__input--short"
							@input="onCompartmentCountInput"
							@blur="onNumberBlur($event, compartmentCount)"
						>
					</label>
					<h4 class="advanced__subtitle">{{ t('vinarium_app', 'Ebenen konfigurieren') }}</h4>
					<p class="wizard__hint">{{ t('vinarium_app', 'Diese Konfiguration gilt für alle {n} Fächer.', { n: compartmentCount }) }}</p>
					<div class="levels-config">
						<div class="levels-config__header">
							<span>{{ t('vinarium_app', 'Ebene') }}</span>
							<span>{{ t('vinarium_app', 'Vorne') }}</span>
							<span>{{ t('vinarium_app', 'Hinten (leer = keine)') }}</span>
						</div>
						<div v-for="(level, idx) in levelsConfig" :key="idx" class="levels-config__row">
							<span class="levels-config__label">{{ t('vinarium_app', 'Ebene {n}', { n: idx + 1 }) }}</span>
							<input v-model.number="level.columnsFront" type="number" min="1" max="30" class="wizard__input wizard__input--short">
							<input
								:value="level.columnsBack ?? ''"
								type="number"
								min="0"
								max="30"
								class="wizard__input wizard__input--short"
								placeholder="—"
								@input="onBackInput(idx, $event)"
							>
							<button v-if="levelsConfig.length > 1" type="button" class="levels-config__remove" @click="removeLevel(idx)">✕</button>
						</div>
						<button
							type="button"
							class="wizard__add-level"
							:disabled="levelsConfig.length >= MAX_LEVELS"
							@click="addLevel"
						>{{ t('vinarium_app', '+ Ebene hinzufügen') }}</button>
					</div>
				</div>
			</div>

			<!-- Step 3: summary -->
			<div v-else-if="step === 3" class="wizard__step">
				<h3 class="wizard__title">{{ t('vinarium_app', 'Zusammenfassung') }}</h3>
				<table class="wizard__summary">
					<tbody>
						<tr><td>{{ t('vinarium_app', 'Name') }}</td><td><strong>{{ name }}</strong></td></tr>
						<tr><td>{{ t('vinarium_app', 'Typ') }}</td><td><strong>{{ shelfKindLabel(kind) }}</strong></td></tr>
						<tr><td>{{ t('vinarium_app', 'Fächer') }}</td><td><strong>{{ compartmentCount }}</strong></td></tr>
						<tr><td>{{ t('vinarium_app', 'Ebenen') }}</td><td><strong>{{ levelsConfig.length }}</strong></td></tr>
						<tr>
							<td>{{ t('vinarium_app', 'Slots gesamt') }}</td>
							<td><strong>{{ totalSlots }}</strong></td>
						</tr>
					</tbody>
				</table>
			</div>

			<p v-if="errorMsg" class="wizard__error">{{ errorMsg }}</p>
		</div>

		<template #actions>
			<NcButton v-if="step > 1" variant="secondary" :disabled="saving" @click="step--">{{ t('vinarium_app', 'Zurück') }}</NcButton>
			<NcButton v-if="step < 3" variant="primary" :disabled="!canProceed" @click="step++">{{ t('vinarium_app', 'Weiter') }}</NcButton>
			<NcButton v-else variant="primary" :disabled="saving" @click="submit">
				{{ saving ? t('vinarium_app', 'Wird angelegt…') : t('vinarium_app', 'Regal anlegen') }}
			</NcButton>
		</template>
	</NcDialog>
</template>

<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { translate as t } from '@nextcloud/l10n'
import NcDialog from '@nextcloud/vue/components/NcDialog'
import NcButton from '@nextcloud/vue/components/NcButton'
import ShelfKindIcon from '@/components/ShelfKindIcon.vue'
import { createShelf, createShelfInCellar, type LevelConfig } from '@/api/cellar'
import type { Shelf, ShelfKind } from '@/types/api'
import { errorMessage } from '@/utils/errorMessage'
import {
	SHELF_KINDS,
	defaultShelfName,
	formatShelfPlaces,
	shelfKindLabel,
} from '@/utils/shelf'

const MIN_LEVELS = 1
const MAX_LEVELS = 10
const MIN_BOTTLES = 1
const MAX_BOTTLES = 30
const MAX_COMPARTMENTS = 20
const DEFAULT_LEVELS = 3
const DEFAULT_BOTTLES = 6

const props = withDefaults(defineProps<{
	open: boolean
	cellarId: number | null
	existingShelves?: Shelf[]
}>(), {
	existingShelves: () => [],
})
const emit = defineEmits<{ close: []; created: [] }>()

const step = ref(1)
const kind = ref<ShelfKind>('shelf')
const name = ref('')
const nameTouched = ref(false)
const compartmentCount = ref(1)
const levelsConfig = ref<LevelConfig[]>(uniformLevels(DEFAULT_LEVELS, DEFAULT_BOTTLES, false))
const showAdvanced = ref(false)
const saving = ref(false)
const errorMsg = ref('')

watch(() => props.open, (v) => {
	if (v) reset()
}, { immediate: true })

function uniformLevels(levels: number, bottles: number, doubleDepth: boolean): LevelConfig[] {
	return Array.from({ length: levels }, () => ({
		columnsFront: bottles,
		columnsBack: doubleDepth ? bottles : null,
	}))
}

function reset() {
	step.value = 1
	kind.value = 'shelf'
	nameTouched.value = false
	name.value = defaultShelfName('shelf', props.existingShelves)
	compartmentCount.value = 1
	levelsConfig.value = uniformLevels(DEFAULT_LEVELS, DEFAULT_BOTTLES, false)
	showAdvanced.value = false
	errorMsg.value = ''
	saving.value = false
}

function clamp(value: number, min: number, max: number): number {
	return Math.min(max, Math.max(min, Math.round(value)))
}

function selectKind(next: ShelfKind) {
	kind.value = next
	if (!nameTouched.value) {
		name.value = defaultShelfName(next, props.existingShelves)
	}
}

const levelCount = computed(() => levelsConfig.value.length)
const bottlesPerLevel = computed(() => levelsConfig.value[0]?.columnsFront ?? DEFAULT_BOTTLES)
const doubleDepth = computed(() =>
	levelsConfig.value.length > 0
	&& levelsConfig.value.every(l => l.columnsBack !== null && l.columnsBack === l.columnsFront)
)

const previewLevels = computed(() => [...levelsConfig.value].reverse())

const totalSlots = computed(() =>
	compartmentCount.value * levelsConfig.value.reduce(
		(sum, l) => sum + l.columnsFront + (l.columnsBack ?? 0),
		0,
	)
)

const placesLabel = computed(() => formatShelfPlaces(totalSlots.value))

const canProceed = computed(() => {
	if (step.value === 1) return name.value.trim() !== ''
	if (step.value === 2) {
		return compartmentCount.value >= 1 && compartmentCount.value <= MAX_COMPARTMENTS
			&& levelsConfig.value.length >= MIN_LEVELS && levelsConfig.value.length <= MAX_LEVELS
			&& levelsConfig.value.every(l =>
				Number.isInteger(l.columnsFront)
				&& l.columnsFront >= MIN_BOTTLES && l.columnsFront <= MAX_BOTTLES
				&& (l.columnsBack === null
					|| (Number.isInteger(l.columnsBack) && l.columnsBack >= 0 && l.columnsBack <= MAX_BOTTLES))
			)
	}
	return true
})

function readNumber(event: Event): number | null {
	const raw = (event.target as HTMLInputElement).value
	if (raw.trim() === '') return null
	const value = Number.parseInt(raw, 10)
	return Number.isNaN(value) ? null : value
}

function onNumberBlur(event: Event, value: number) {
	(event.target as HTMLInputElement).value = String(value)
}

function setLevelCount(count: number) {
	const target = clamp(count, MIN_LEVELS, MAX_LEVELS)
	const next = [...levelsConfig.value]
	if (target > next.length) {
		const last = next[next.length - 1] ?? { columnsFront: bottlesPerLevel.value, columnsBack: null }
		for (let i = next.length; i < target; i++) {
			next.push({ ...last })
		}
	} else if (target < next.length) {
		next.length = target
	}
	levelsConfig.value = next
}

function setBottlesPerLevel(count: number) {
	const target = clamp(count, MIN_BOTTLES, MAX_BOTTLES)
	const keepDouble = doubleDepth.value
	levelsConfig.value = levelsConfig.value.map(l => ({
		columnsFront: target,
		columnsBack: keepDouble ? target : l.columnsBack,
	}))
}

function setDoubleDepth(enabled: boolean) {
	levelsConfig.value = levelsConfig.value.map(l => ({
		columnsFront: l.columnsFront,
		columnsBack: enabled ? l.columnsFront : null,
	}))
}

function onLevelCountInput(event: Event) {
	const value = readNumber(event)
	if (value !== null) setLevelCount(value)
}

function onBottlesPerLevelInput(event: Event) {
	const value = readNumber(event)
	if (value !== null) setBottlesPerLevel(value)
}

function onDoubleDepthChange(event: Event) {
	setDoubleDepth((event.target as HTMLInputElement).checked)
}

function onCompartmentCountInput(event: Event) {
	const value = readNumber(event)
	if (value !== null) compartmentCount.value = clamp(value, 1, MAX_COMPARTMENTS)
}

function addLevel() {
	if (levelsConfig.value.length >= MAX_LEVELS) return
	const last = levelsConfig.value[levelsConfig.value.length - 1]
	levelsConfig.value.push({
		columnsFront: last?.columnsFront ?? DEFAULT_BOTTLES,
		columnsBack: last?.columnsBack ?? null,
	})
}

function removeLevel(idx: number) {
	if (levelsConfig.value.length <= MIN_LEVELS) return
	levelsConfig.value.splice(idx, 1)
}

function onBackInput(idx: number, event: Event) {
	const val = (event.target as HTMLInputElement).value
	if (val === '') {
		levelsConfig.value[idx].columnsBack = null
		return
	}
	const parsed = parseInt(val, 10)
	levelsConfig.value[idx].columnsBack = Number.isNaN(parsed)
		? null
		: clamp(parsed, 0, MAX_BOTTLES)
}

async function submit() {
	saving.value = true
	errorMsg.value = ''
	try {
		if (props.cellarId !== null) {
			await createShelfInCellar(
				props.cellarId,
				name.value.trim(),
				compartmentCount.value,
				levelsConfig.value,
				kind.value,
			)
		} else {
			await createShelf(
				name.value.trim(),
				compartmentCount.value,
				levelsConfig.value,
				kind.value,
			)
		}
		emit('created')
		emit('close')
	} catch (e) {
		errorMsg.value = errorMessage(e, t('vinarium_app', 'Fehler beim Anlegen'))
	} finally {
		saving.value = false
	}
}
</script>

<style scoped>
:deep(.dialog__content) {
	padding-top: 1.25rem;
	padding-bottom: 1.25rem;
}
:deep(.dialog__actions) {
	padding-bottom: 0.75rem;
}
.wizard {
	padding: 0;
}
.wizard__title {
	font-size: 1rem;
	margin: 0 0 1.25rem 0;
}
.wizard__hint {
	font-size: 0.85rem;
	color: var(--color-text-maxcontrast);
	margin: 0 0 1.25rem 0;
}
.wizard__label {
	display: flex;
	flex-direction: column;
	gap: 0.25rem;
	margin-bottom: 1rem;
	font-size: 0.9rem;
}
.wizard__input {
	padding: 0.4rem 0.6rem;
	border: 1px solid var(--color-border);
	border-radius: var(--border-radius);
	background: var(--color-main-background);
	color: var(--color-main-text);
	font-size: 0.9rem;
}
.wizard__input--short { width: 80px; }

.kind-cards {
	display: grid;
	grid-template-columns: repeat(3, 1fr);
	gap: 0.75rem;
	margin-bottom: 1.25rem;
}
.kind-card {
	display: flex;
	flex-direction: column;
	align-items: center;
	gap: 0.5rem;
	padding: 0.9rem 0.5rem;
	border: 1px solid var(--color-border);
	border-radius: var(--border-radius-large);
	background: var(--color-main-background);
	color: var(--color-text-maxcontrast);
	cursor: pointer;
	font-size: 0.85rem;
	font-family: inherit;
	transition: border-color 0.1s, background 0.1s, color 0.1s;
}
.kind-card:hover {
	border-color: var(--color-primary-element);
	color: var(--color-main-text);
}
.kind-card--active {
	border-color: var(--color-primary-element);
	background: var(--color-primary-element-light);
	color: var(--color-main-text);
	box-shadow: inset 0 0 0 1px var(--color-primary-element);
}
.kind-card__label {
	font-weight: 600;
}

.dims {
	display: flex;
	gap: 1.25rem;
	flex-wrap: wrap;
}
.dims__toggle {
	display: inline-flex;
	align-items: center;
	gap: 0.5rem;
	margin-bottom: 1rem;
	font-size: 0.9rem;
	cursor: pointer;
}

.preview {
	border: 1px solid var(--color-border);
	border-radius: var(--border-radius-large);
	background: var(--color-background-hover);
	padding: 0.75rem;
	margin-bottom: 1rem;
}
.preview__label {
	font-size: 0.8rem;
	font-weight: 600;
	color: var(--color-text-maxcontrast);
	text-transform: uppercase;
	letter-spacing: 0.04em;
}
.preview__dims {
	margin: 0.25rem 0 0.6rem;
	font-size: 0.9rem;
	font-weight: 600;
}
.preview__grid {
	display: flex;
	flex-direction: column;
	gap: 4px;
	max-height: 220px;
	overflow: auto;
}
.preview__level {
	display: flex;
	flex-direction: column;
	gap: 2px;
	padding: 2px 0;
	border-bottom: 1px solid var(--color-border);
}
.preview__level:last-child { border-bottom: none; }
.preview__row {
	display: flex;
	gap: 2px;
}
.preview__row--back {
	margin-left: 3px;
	opacity: 0.5;
}
.preview__bottle {
	flex: 0 0 auto;
	width: 10px;
	height: 16px;
	border-radius: 3px;
	background: var(--color-primary-element);
	border: 1px solid var(--color-primary-element-dark, var(--color-primary-element));
	box-sizing: border-box;
}
.preview__bottle--back {
	background: transparent;
}

.advanced__toggle {
	display: inline-flex;
	align-items: center;
	gap: 0.4rem;
	background: none;
	border: none;
	padding: 0.25rem 0;
	color: var(--color-text-maxcontrast);
	font-size: 0.9rem;
	font-weight: 600;
	font-family: inherit;
	cursor: pointer;
	margin-bottom: 0.5rem;
}
.advanced__toggle:hover { color: var(--color-main-text); }
.advanced__arrow { font-size: 0.75rem; }
.advanced {
	border-top: 1px solid var(--color-border);
	padding-top: 0.9rem;
}
.advanced__subtitle {
	font-size: 0.9rem;
	margin: 0.5rem 0 0.5rem;
}

.levels-config__header {
	display: grid;
	grid-template-columns: 55px 1fr 1fr 36px;
	gap: 0.5rem;
	font-size: 0.8rem;
	color: var(--color-text-maxcontrast);
	margin-bottom: 0.5rem;
}
.levels-config__row {
	display: grid;
	grid-template-columns: 55px 1fr 1fr 36px;
	gap: 0.5rem;
	align-items: center;
	margin-bottom: 0.4rem;
}
.levels-config__label {
	font-size: 0.85rem;
}
.levels-config__remove {
	background: none;
	border: none;
	cursor: pointer;
	color: var(--color-element-error);
	font-size: 1rem;
	font-weight: bold;
	padding: 0 4px;
	line-height: 1;
}
.wizard__add-level {
	margin-top: 0.5rem;
	background: none;
	border: 1px dashed var(--color-border);
	border-radius: var(--border-radius);
	padding: 0.3rem 0.75rem;
	cursor: pointer;
	color: var(--color-text-maxcontrast);
	font-size: 0.85rem;
	font-family: inherit;
}
.wizard__add-level:disabled {
	opacity: 0.4;
	cursor: default;
}
.wizard__summary {
	width: 100%;
	border-collapse: collapse;
}
.wizard__summary td {
	padding: 0.4rem 0.5rem;
	border-bottom: 1px solid var(--color-border);
	font-size: 0.9rem;
}
.wizard__error {
	color: var(--color-error-text);
	margin-top: 0.75rem;
	font-size: 0.85rem;
}
</style>
