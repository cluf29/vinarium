<!--
  - SPDX-FileCopyrightText: 2026 cpcMomentum
  - SPDX-License-Identifier: AGPL-3.0-or-later
  -->
<template>
	<NcButton
		variant="secondary"
		:disabled="!canLookup"
		:aria-label="buttonLabel"
		:title="buttonLabel"
		class="barcode-lookup__trigger"
		@click="lookup"
	>
		<template #icon>
			<MagnifyIcon :size="20" />
		</template>
		{{ buttonLabel }}
	</NcButton>

	<p
		v-if="message"
		:class="['barcode-lookup__message', { 'barcode-lookup__message--error': messageKind === 'error' }]"
		:role="messageKind === 'error' ? 'alert' : 'status'"
	>
		{{ message }}
	</p>
</template>

<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { translate as t } from '@nextcloud/l10n'
import NcButton from '@nextcloud/vue/components/NcButton'
import MagnifyIcon from 'vue-material-design-icons/Magnify.vue'
import { lookupBarcode } from '@/api/barcode'
import type { BarcodeLookupResult } from '@/types/api'

const LOOKUPABLE_LENGTHS = [8, 12, 13, 14]

const props = withDefaults(defineProps<{ code: string; disabled?: boolean }>(), { disabled: false })
const emit = defineEmits<{ (e: 'found', result: BarcodeLookupResult): void }>()

const loading = ref(false)
const message = ref('')
const messageKind = ref<'info' | 'error'>('info')
let requestId = 0

const normalizedCode = computed(() => props.code.trim())
const isValidCode = computed(() =>
	/^\d+$/.test(normalizedCode.value) && LOOKUPABLE_LENGTHS.includes(normalizedCode.value.length),
)
const canLookup = computed(() => !props.disabled && !loading.value && isValidCode.value)
const buttonLabel = computed(() => loading.value
	? t('vinarium_app', 'Suche läuft …')
	: t('vinarium_app', 'Online suchen'))

watch(() => props.code, () => {
	// A response for an earlier barcode must not overwrite the new input.
	requestId++
	loading.value = false
	message.value = ''
})

async function lookup() {
	if (!canLookup.value) return
	const code = normalizedCode.value
	const id = ++requestId
	loading.value = true
	message.value = ''
	try {
		const result = await lookupBarcode(code)
		if (id !== requestId) return
		if (result.found) {
			emit('found', result)
			return
		}
		messageKind.value = 'info'
		message.value = t('vinarium_app', 'Nicht in Open Food Facts gefunden')
	} catch {
		if (id !== requestId) return
		messageKind.value = 'error'
		message.value = t('vinarium_app', 'Online-Suche nicht möglich (offline oder Server nicht erreichbar)')
	} finally {
		if (id === requestId) loading.value = false
	}
}
</script>

<style scoped>
.barcode-lookup__message {
	flex: 1 0 100%;
	margin: 0;
	font-size: 0.85rem;
	color: var(--color-text-maxcontrast);
}
.barcode-lookup__message--error {
	color: var(--color-error-text);
}
</style>
