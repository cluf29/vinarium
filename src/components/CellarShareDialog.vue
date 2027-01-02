<template>
	<NcDialog :open="open" :name="t('vinarium_app', 'Weinkeller teilen')" @update:open="onUpdateOpen">
		<div class="share-dialog">
			<p class="share-dialog__hint">
				{{ t('vinarium_app', 'Diese Benutzer haben vollen Zugriff auf deinen Weinkeller: ansehen, hinzufügen, ändern und löschen (Flaschen, Weine, Regale, Verkostungen) sowie exportieren.') }}
			</p>

			<p v-if="loading" class="share-dialog__hint">{{ t('vinarium_app', 'Wird geladen…') }}</p>
			<ul v-else-if="shares.length > 0" class="share-dialog__list">
				<li v-for="share in shares" :key="share.userId" class="share-dialog__item">
					<div class="share-dialog__who">
						<strong>{{ share.displayName }}</strong>
						<span class="share-dialog__userId">{{ share.userId }}</span>
					</div>
					<NcButton
						variant="tertiary"
						:disabled="removingUserId === share.userId"
						@click="remove(share.userId)"
					>
						{{ t('vinarium_app', 'Entfernen') }}
					</NcButton>
				</li>
			</ul>
			<p v-else class="share-dialog__empty">{{ t('vinarium_app', 'Noch keine Freigaben.') }}</p>

			<div class="share-dialog__add">
				<input
					v-model="newUserId"
					type="text"
					class="share-dialog__input"
					:placeholder="t('vinarium_app', 'Nextcloud-Benutzername')"
					:aria-label="t('vinarium_app', 'Nextcloud-Benutzername')"
					@keyup.enter="add"
				>
				<NcButton
					variant="primary"
					:disabled="adding || newUserId.trim() === ''"
					@click="add"
				>
					{{ t('vinarium_app', 'Hinzufügen') }}
				</NcButton>
			</div>

			<p v-if="errorMsg" class="share-dialog__error">{{ errorMsg }}</p>
		</div>

		<template #actions>
			<NcButton variant="secondary" @click="$emit('close')">{{ t('vinarium_app', 'Schließen') }}</NcButton>
		</template>
	</NcDialog>
</template>

<script setup lang="ts">
import { ref, watch } from 'vue'
import { translate as t } from '@nextcloud/l10n'
import NcDialog from '@nextcloud/vue/components/NcDialog'
import NcButton from '@nextcloud/vue/components/NcButton'
import { addCellarShare, listCellarShares, removeCellarShare, type CellarShare } from '@/api/cellar'
import { errorMessage } from '@/utils/errorMessage'

const props = defineProps<{ open: boolean }>()
const emit = defineEmits<{ close: [] }>()

const shares = ref<CellarShare[]>([])
const newUserId = ref('')
const loading = ref(false)
const adding = ref(false)
const removingUserId = ref<string | null>(null)
const errorMsg = ref('')

watch(() => props.open, (open) => {
	if (open) {
		reset()
		void load()
	}
}, { immediate: true })

function reset() {
	shares.value = []
	newUserId.value = ''
	errorMsg.value = ''
	loading.value = false
	adding.value = false
	removingUserId.value = null
}

function onUpdateOpen(value: boolean) {
	if (!value) emit('close')
}

async function load() {
	loading.value = true
	errorMsg.value = ''
	try {
		shares.value = await listCellarShares()
	} catch (e) {
		errorMsg.value = errorMessage(e, t('vinarium_app', 'Fehler beim Laden'))
	} finally {
		loading.value = false
	}
}

async function add() {
	const userId = newUserId.value.trim()
	if (userId === '' || adding.value) return
	adding.value = true
	errorMsg.value = ''
	try {
		const share = await addCellarShare(userId)
		const idx = shares.value.findIndex(s => s.userId === share.userId)
		if (idx >= 0) {
			shares.value[idx] = share
		} else {
			shares.value = [...shares.value, share]
		}
		newUserId.value = ''
	} catch (e) {
		errorMsg.value = errorMessage(e, t('vinarium_app', 'Freigabe konnte nicht hinzugefügt werden'))
	} finally {
		adding.value = false
	}
}

async function remove(userId: string) {
	if (removingUserId.value !== null) return
	removingUserId.value = userId
	errorMsg.value = ''
	try {
		await removeCellarShare(userId)
		shares.value = shares.value.filter(s => s.userId !== userId)
	} catch (e) {
		errorMsg.value = errorMessage(e, t('vinarium_app', 'Freigabe konnte nicht entfernt werden'))
	} finally {
		removingUserId.value = null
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
.share-dialog__hint {
	margin: 0 0 1rem 0;
	font-size: 0.85rem;
	color: var(--color-text-maxcontrast);
}
.share-dialog__list {
	list-style: none;
	padding: 0;
	margin: 0 0 1rem 0;
	display: flex;
	flex-direction: column;
	gap: 0.5rem;
}
.share-dialog__item {
	display: flex;
	align-items: center;
	justify-content: space-between;
	gap: 0.75rem;
	padding: 0.5rem 0.75rem;
	border: 1px solid var(--color-border);
	border-radius: var(--border-radius);
	background: var(--color-main-background);
}
.share-dialog__who {
	display: flex;
	flex-direction: column;
	min-width: 0;
}
.share-dialog__userId {
	font-size: 0.8rem;
	color: var(--color-text-maxcontrast);
	overflow: hidden;
	text-overflow: ellipsis;
}
.share-dialog__empty {
	margin: 0 0 1rem 0;
	font-size: 0.85rem;
	color: var(--color-text-maxcontrast);
	font-style: italic;
}
.share-dialog__add {
	display: flex;
	gap: 0.5rem;
	align-items: center;
}
.share-dialog__input {
	flex: 1;
	min-width: 0;
	padding: 0.4rem 0.6rem;
	border: 1px solid var(--color-border);
	border-radius: var(--border-radius);
	background: var(--color-main-background);
	color: var(--color-main-text);
	font-size: 0.9rem;
}
.share-dialog__error {
	margin: 0.75rem 0 0 0;
	font-size: 0.85rem;
	color: var(--color-error-text);
}
</style>
