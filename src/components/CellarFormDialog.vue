<template>
	<NcDialog :open="open" :name="title" @update:open="onUpdateOpen">
		<div class="cellar-form">
			<label class="cellar-form__field">
				<span>{{ t('vinarium_app', 'Name') }}</span>
				<input
					v-model="name"
					type="text"
					class="cellar-form__input"
					maxlength="255"
					:aria-label="t('vinarium_app', 'Name')"
				>
			</label>
			<label class="cellar-form__field">
				<span>{{ t('vinarium_app', 'Standort') }}</span>
				<input
					v-model="location"
					type="text"
					class="cellar-form__input"
					maxlength="255"
					:aria-label="t('vinarium_app', 'Standort')"
				>
			</label>
			<label class="cellar-form__field">
				<span>{{ t('vinarium_app', 'Währung') }}</span>
				<input
					v-model="currency"
					type="text"
					class="cellar-form__input cellar-form__input--currency"
					maxlength="3"
					list="vinarium-cellar-currencies"
					:aria-label="t('vinarium_app', 'Währung')"
				>
				<datalist id="vinarium-cellar-currencies">
					<option v-for="code in COMMON_CURRENCIES" :key="code" :value="code" />
				</datalist>
				<small class="cellar-form__hint">{{ t('vinarium_app', '3-stelliger Code, z. B. CHF') }}</small>
			</label>

			<p v-if="errorMsg" class="cellar-form__error">{{ errorMsg }}</p>
		</div>

		<template #actions>
			<NcButton variant="secondary" @click="$emit('close')">{{ t('vinarium_app', 'Abbrechen') }}</NcButton>
			<NcButton variant="primary" :disabled="saving || !canSave" @click="save">
				{{ t('vinarium_app', 'Speichern') }}
			</NcButton>
		</template>
	</NcDialog>
</template>

<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { translate as t } from '@nextcloud/l10n'
import NcDialog from '@nextcloud/vue/components/NcDialog'
import NcButton from '@nextcloud/vue/components/NcButton'
import { createCellar, updateCellar, type CellarListEntry } from '@/api/cellar'
import { COMMON_CURRENCIES, type Cellar } from '@/types/api'
import { errorMessage } from '@/utils/errorMessage'

const props = defineProps<{
	open: boolean
	cellar: CellarListEntry | null
}>()
const emit = defineEmits<{
	close: []
	saved: [cellar: Cellar]
}>()

const name = ref('')
const location = ref('')
const currency = ref('EUR')
const saving = ref(false)
const errorMsg = ref('')

const title = computed(() => props.cellar
	? t('vinarium_app', 'Weinkeller bearbeiten')
	: t('vinarium_app', 'Neuer Weinkeller'))

const normalizedCurrency = computed(() => currency.value.trim().toUpperCase())
const normalizedLocation = computed(() => location.value.trim() || null)
const canSave = computed(() => name.value.trim() !== '' && /^[A-Z]{3}$/.test(normalizedCurrency.value))

watch(() => props.open, (open) => {
	if (!open) return
	name.value = props.cellar?.name ?? ''
	location.value = props.cellar?.location ?? ''
	currency.value = props.cellar?.currency ?? 'EUR'
	errorMsg.value = ''
	saving.value = false
}, { immediate: true })

function onUpdateOpen(value: boolean) {
	if (!value) emit('close')
}

async function save() {
	if (!canSave.value || saving.value) return
	saving.value = true
	errorMsg.value = ''
	try {
		const saved = props.cellar
			? await updateCellar(props.cellar.id, {
				name: name.value.trim(),
				currency: normalizedCurrency.value,
				location: normalizedLocation.value,
			})
			: await createCellar(name.value.trim(), normalizedCurrency.value, normalizedLocation.value)
		emit('saved', saved)
		emit('close')
	} catch (e) {
		errorMsg.value = errorMessage(e, t('vinarium_app', 'Speichern fehlgeschlagen'))
	} finally {
		saving.value = false
	}
}
</script>

<style scoped>
.cellar-form {
	display: flex;
	flex-direction: column;
	gap: 1rem;
	padding-top: 0.5rem;
	padding-bottom: 0.5rem;
}
.cellar-form__field {
	display: flex;
	flex-direction: column;
	gap: 0.3rem;
}
.cellar-form__field > span {
	font-size: 0.85rem;
	color: var(--color-text-maxcontrast);
}
.cellar-form__input {
	width: 100%;
	padding: 0.5rem;
	border: 1px solid var(--color-border);
	border-radius: var(--border-radius);
	background: var(--color-main-background);
	color: var(--color-main-text);
	font-family: inherit;
}
.cellar-form__input--currency {
	max-width: 8rem;
	text-transform: uppercase;
}
.cellar-form__hint {
	font-size: 0.8rem;
	color: var(--color-text-maxcontrast);
}
.cellar-form__error {
	margin: 0;
	font-size: 0.85rem;
	color: var(--color-error-text);
}
</style>
