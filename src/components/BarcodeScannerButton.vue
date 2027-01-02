<!--
  - SPDX-FileCopyrightText: 2026 cpcMomentum
  - SPDX-License-Identifier: AGPL-3.0-or-later
  -->
<template>
	<NcButton
		variant="tertiary"
		:disabled="disabled"
		:aria-label="t('vinarium_app', 'Barcode scannen')"
		:title="t('vinarium_app', 'Barcode scannen')"
		class="barcode-scanner__trigger"
		@click="openScanner"
	>
		<template #icon>
			<BarcodeScanIcon :size="20" />
		</template>
	</NcButton>

	<NcDialog
		:open="open"
		:name="t('vinarium_app', 'Barcode scannen')"
		@update:open="onUpdateOpen"
	>
		<div class="barcode-scanner">
			<template v-if="mode === 'camera'">
				<p class="barcode-scanner__hint">{{ t('vinarium_app', 'Barcode vor die Kamera halten') }}</p>
				<video ref="videoEl" class="barcode-scanner__video" playsinline muted autoplay />
			</template>
			<template v-else>
				<p v-if="message" class="barcode-scanner__message">{{ message }}</p>
				<div class="barcode-scanner__manual">
					<input
						v-model="manualCode"
						type="text"
						class="barcode-scanner__input"
						inputmode="numeric"
						autocomplete="off"
						:placeholder="t('vinarium_app', 'Barcode eingeben')"
						:aria-label="t('vinarium_app', 'Barcode eingeben')"
						@keyup.enter="submitManual"
					>
					<NcButton variant="primary" :disabled="normalizedManual === ''" @click="submitManual">
						{{ t('vinarium_app', 'Übernehmen') }}
					</NcButton>
				</div>
			</template>
		</div>

		<template #actions>
			<NcButton variant="secondary" @click="close">
				{{ t('vinarium_app', 'Abbrechen') }}
			</NcButton>
		</template>
	</NcDialog>
</template>

<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, ref, watch } from 'vue'
import { translate as t } from '@nextcloud/l10n'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcDialog from '@nextcloud/vue/components/NcDialog'
import BarcodeScanIcon from 'vue-material-design-icons/BarcodeScan.vue'

/** The DOM lib does not ship BarcodeDetector types yet; keep the shape minimal. */
interface DetectedBarcode {
	rawValue?: string
}

interface BarcodeDetectorLike {
	detect(source: CanvasImageSource): Promise<DetectedBarcode[]>
}

interface BarcodeDetectorCtor {
	new (options?: { formats?: string[] }): BarcodeDetectorLike
	getSupportedFormats?: () => Promise<string[]>
}

const EAN_FORMATS = ['ean_13', 'ean_8', 'upc_a', 'upc_e']
const SCAN_INTERVAL_MS = 250

const props = withDefaults(defineProps<{ disabled?: boolean }>(), { disabled: false })
const emit = defineEmits<{ (e: 'detected', code: string): void }>()

const open = ref(false)
const mode = ref<'camera' | 'manual'>('camera')
const message = ref('')
const manualCode = ref('')
const videoEl = ref<HTMLVideoElement | null>(null)

let stream: MediaStream | null = null
let timer: number | null = null
let generation = 0
let detecting = false

const normalizedManual = computed(() => normalizeCode(manualCode.value))

function normalizeCode(value: string): string {
	return value.replace(/\s+/g, '')
}

function getDetectorCtor(): BarcodeDetectorCtor | null {
	if (!('BarcodeDetector' in window)) return null
	const ctor = (window as unknown as { BarcodeDetector?: BarcodeDetectorCtor }).BarcodeDetector
	return typeof ctor === 'function' ? ctor : null
}

async function createDetector(ctor: BarcodeDetectorCtor): Promise<BarcodeDetectorLike | null> {
	let formats = EAN_FORMATS
	if (typeof ctor.getSupportedFormats === 'function') {
		try {
			const supported = await ctor.getSupportedFormats()
			const eanFormats = EAN_FORMATS.filter(f => supported.includes(f))
			if (eanFormats.length > 0) formats = eanFormats
		} catch {
			// Unbrauchbare Formatliste: mit den EAN/UPC-Standardformaten versuchen.
		}
	}
	try {
		return new ctor({ formats })
	} catch {
		try {
			return new ctor()
		} catch {
			return null
		}
	}
}

function stopCamera() {
	if (timer !== null) {
		window.clearInterval(timer)
		timer = null
	}
	if (stream) {
		for (const track of stream.getTracks()) track.stop()
		stream = null
	}
	if (videoEl.value) videoEl.value.srcObject = null
	detecting = false
}

function close() {
	generation++
	stopCamera()
	open.value = false
	manualCode.value = ''
	message.value = ''
	mode.value = 'camera'
}

function onUpdateOpen(value: boolean) {
	if (!value) close()
}

function showManual(text: string) {
	stopCamera()
	mode.value = 'manual'
	message.value = text
	manualCode.value = ''
}

function describeCameraError(err: unknown): string {
	const name = typeof err === 'object' && err !== null && 'name' in err
		? String((err as { name?: unknown }).name)
		: ''
	if (name === 'NotAllowedError' || name === 'PermissionDeniedError' || name === 'SecurityError') {
		return t('vinarium_app', 'Kamerazugriff verweigert. Bitte erlaube den Zugriff oder gib den Barcode manuell ein.')
	}
	return t('vinarium_app', 'Kamera konnte nicht gestartet werden. Bitte gib den Barcode manuell ein.')
}

function finish(code: string, gen: number) {
	if (!open.value || gen !== generation) return
	const normalized = normalizeCode(code)
	if (normalized === '') return
	close()
	emit('detected', normalized)
}

async function detectFrame(detector: BarcodeDetectorLike, gen: number) {
	if (detecting || !open.value || gen !== generation) return
	const video = videoEl.value
	if (!video) return
	detecting = true
	try {
		const codes = await detector.detect(video)
		if (!open.value || gen !== generation) return
		const code = codes
			.map(c => normalizeCode(c.rawValue ?? ''))
			.find(c => /^\d+$/.test(c))
		if (code) finish(code, gen)
	} catch {
		// Noch kein lesbarer Frame: beim naechsten Intervall erneut versuchen.
	} finally {
		detecting = false
	}
}

async function startCamera(ctor: BarcodeDetectorCtor, gen: number) {
	try {
		const detector = await createDetector(ctor)
		if (!open.value || gen !== generation) return
		if (!detector || !navigator.mediaDevices?.getUserMedia) {
			showManual(t('vinarium_app', 'Kamera nicht verfügbar. Bitte gib den Barcode manuell ein.'))
			return
		}
		const mediaStream = await navigator.mediaDevices.getUserMedia({ video: { facingMode: 'environment' }, audio: false })
		if (!open.value || gen !== generation) {
			for (const track of mediaStream.getTracks()) track.stop()
			return
		}
		stream = mediaStream
		await nextTick()
		if (!open.value || gen !== generation) {
			stopCamera()
			return
		}
		const video = videoEl.value
		if (!video) {
			showManual(t('vinarium_app', 'Kamera konnte nicht gestartet werden. Bitte gib den Barcode manuell ein.'))
			return
		}
		video.srcObject = mediaStream
		video.muted = true
		try {
			const playResult = typeof video.play === 'function' ? video.play() : undefined
			if (playResult && typeof playResult.catch === 'function') playResult.catch(() => {})
		} catch {
			// Autoplay-Restriktionen duerfen den Scan nicht abbrechen.
		}
		timer = window.setInterval(() => { void detectFrame(detector, gen) }, SCAN_INTERVAL_MS)
	} catch (err) {
		if (!open.value || gen !== generation) return
		showManual(describeCameraError(err))
	}
}

async function openScanner() {
	if (props.disabled) return
	generation++
	const gen = generation
	open.value = true
	manualCode.value = ''
	message.value = ''
	const ctor = getDetectorCtor()
	if (!ctor) {
		showManual(t('vinarium_app', 'Kamera nicht verfügbar. Bitte gib den Barcode manuell ein.'))
		return
	}
	mode.value = 'camera'
	await startCamera(ctor, gen)
}

function submitManual() {
	const code = normalizedManual.value
	if (code === '') return
	finish(code, generation)
}

watch(() => props.disabled, (disabled) => {
	if (disabled) close()
})

onBeforeUnmount(() => {
	generation++
	stopCamera()
})
</script>

<style scoped>
.barcode-scanner {
	display: flex;
	flex-direction: column;
	gap: 0.75rem;
}
.barcode-scanner__hint,
.barcode-scanner__message {
	margin: 0;
	font-size: 0.9rem;
	color: var(--color-text-maxcontrast);
}
.barcode-scanner__message {
	color: var(--color-main-text);
}
.barcode-scanner__video {
	display: block;
	width: 100%;
	max-height: 60vh;
	background: var(--color-background-dark);
	border: 1px solid var(--color-border);
	border-radius: var(--border-radius);
	object-fit: contain;
}
.barcode-scanner__manual {
	display: flex;
	align-items: center;
	gap: 0.5rem;
}
.barcode-scanner__input {
	flex: 1;
	min-width: 0;
	padding: 0.4rem 0.6rem;
	border: 1px solid var(--color-border-dark, var(--color-border));
	border-radius: var(--border-radius);
	background: var(--color-main-background);
	color: var(--color-main-text);
	font-size: 0.9rem;
}
</style>
