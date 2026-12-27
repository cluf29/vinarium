/**
 * SPDX-FileCopyrightText: 2026 cpcMomentum
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { flushPromises, mount } from '@vue/test-utils'
import { nextTick } from 'vue'

vi.mock('@nextcloud/vue/components/NcDialog', () => ({
	default: {
		name: 'NcDialog',
		props: ['open', 'name'],
		emits: ['update:open'],
		template: '<div v-if="open" class="stub-dialog"><slot /><slot name="actions" /></div>',
	},
}))
vi.mock('@nextcloud/vue/components/NcButton', () => ({
	default: {
		name: 'NcButton',
		props: ['variant', 'disabled', 'ariaLabel', 'title', 'size'],
		emits: ['click'],
		template: '<button class="stub-button" :disabled="disabled" :aria-label="ariaLabel" :title="title" @click="$emit(\'click\')"><slot name="icon" /><slot /></button>',
	},
}))

import BarcodeScannerButton from '@/components/BarcodeScannerButton.vue'

interface FakeBarcode {
	rawValue?: string
}

class FakeDetector {
	static supported: string[] = ['ean_13', 'ean_8', 'upc_a', 'upc_e']
	static lastFormats: string[] | undefined
	static detectImpl: () => Promise<FakeBarcode[]> = async () => []
	static detectCalls = 0

	static async getSupportedFormats(): Promise<string[]> {
		return FakeDetector.supported
	}

	constructor(options?: { formats?: string[] }) {
		FakeDetector.lastFormats = options?.formats
	}

	detect(_source: unknown): Promise<FakeBarcode[]> {
		FakeDetector.detectCalls++
		return FakeDetector.detectImpl()
	}
}

const mediaDevicesDescriptor = Object.getOwnPropertyDescriptor(navigator, 'mediaDevices')

function stubDetector(value: unknown) {
	vi.stubGlobal('BarcodeDetector', value)
	Object.defineProperty(window, 'BarcodeDetector', { configurable: true, writable: true, value })
}

function stubMediaDevices(value: unknown) {
	Object.defineProperty(navigator, 'mediaDevices', { configurable: true, value })
}

function fakeStream() {
	const track = { stop: vi.fn() }
	const stream = new MediaStream()
	stream.getTracks = () => [track as unknown as MediaStreamTrack]
	return { stream, track }
}

function clickTrigger(wrapper: ReturnType<typeof mount>) {
	return wrapper.find('.barcode-scanner__trigger').trigger('click')
}

function findButton(wrapper: ReturnType<typeof mount>, text: string) {
	return wrapper.findAll('button').find(b => b.text() === text)
}

describe('BarcodeScannerButton', () => {
	beforeEach(() => {
		FakeDetector.supported = ['ean_13', 'ean_8', 'upc_a', 'upc_e']
		FakeDetector.lastFormats = undefined
		FakeDetector.detectImpl = async () => []
		FakeDetector.detectCalls = 0
	})

	afterEach(() => {
		vi.useRealTimers()
		vi.unstubAllGlobals()
		delete (window as unknown as { BarcodeDetector?: unknown }).BarcodeDetector
		if (mediaDevicesDescriptor) {
			Object.defineProperty(navigator, 'mediaDevices', mediaDevicesDescriptor)
		} else {
			delete (navigator as unknown as { mediaDevices?: unknown }).mediaDevices
		}
	})

	it('zeigt ohne BarcodeDetector die manuelle Eingabe und emittiert den Code', async () => {
		stubDetector(undefined)
		const wrapper = mount(BarcodeScannerButton)

		await clickTrigger(wrapper)
		await nextTick()

		expect(wrapper.find('.stub-dialog').exists()).toBe(true)
		expect(wrapper.find('.barcode-scanner__message').text()).toContain('Kamera nicht verfügbar')
		const input = wrapper.find('.barcode-scanner__input')
		expect(input.exists()).toBe(true)
		expect(findButton(wrapper, 'Übernehmen')?.attributes('disabled')).toBeDefined()

		await input.setValue(' 4001234567890 ')
		await findButton(wrapper, 'Übernehmen')?.trigger('click')

		expect(wrapper.emitted('detected')).toEqual([['4001234567890']])
		expect(wrapper.find('.stub-dialog').exists()).toBe(false)
	})

	it('ist bei disabled nicht bedienbar', async () => {
		stubDetector(undefined)
		const wrapper = mount(BarcodeScannerButton, { props: { disabled: true } })

		expect(wrapper.find('.barcode-scanner__trigger').attributes('disabled')).toBeDefined()
		await clickTrigger(wrapper)
		await nextTick()
		expect(wrapper.find('.stub-dialog').exists()).toBe(false)
	})

	it('zeigt bei verweigertem Kamerazugriff eine Meldung und die manuelle Eingabe', async () => {
		stubDetector(FakeDetector)
		const getUserMedia = vi.fn().mockRejectedValue(Object.assign(new Error('denied'), { name: 'NotAllowedError' }))
		stubMediaDevices({ getUserMedia })
		const wrapper = mount(BarcodeScannerButton)

		await clickTrigger(wrapper)
		await flushPromises()

		expect(getUserMedia).toHaveBeenCalledWith({ video: { facingMode: 'environment' }, audio: false })
		expect(wrapper.find('.barcode-scanner__message').text()).toContain('Kamerazugriff verweigert')
		const input = wrapper.find('.barcode-scanner__input')
		await input.setValue('4001234567890')
		await input.trigger('keyup.enter')

		expect(wrapper.emitted('detected')).toEqual([['4001234567890']])
	})

	it('filtert die Formate auf EAN/UPC und stoppt die Kamera nach einem Treffer', async () => {
		FakeDetector.supported = ['qr_code', 'ean_13', 'upc_a']
		FakeDetector.detectImpl = async () => [{ rawValue: ' 4001234567890 ' }]
		stubDetector(FakeDetector)
		const { stream, track } = fakeStream()
		const getUserMedia = vi.fn().mockResolvedValue(stream)
		stubMediaDevices({ getUserMedia })
		const wrapper = mount(BarcodeScannerButton)

		await clickTrigger(wrapper)
		await flushPromises()

		expect(wrapper.find('video').exists()).toBe(true)
		expect(FakeDetector.lastFormats).toEqual(['ean_13', 'upc_a'])

		await vi.waitFor(() => expect(wrapper.emitted('detected')).toBeTruthy())
		expect(wrapper.emitted('detected')).toEqual([['4001234567890']])
		expect(track.stop).toHaveBeenCalledTimes(1)
		expect(wrapper.find('.stub-dialog').exists()).toBe(false)

		const callsAtDetection = FakeDetector.detectCalls
		await new Promise(resolve => setTimeout(resolve, 350))
		expect(FakeDetector.detectCalls).toBe(callsAtDetection)
	})

	it('stoppt die Kamera beim Schliessen und emittiert danach nichts mehr', async () => {
		let resolveDetect: (codes: FakeBarcode[]) => void = () => {}
		const pendingDetect = new Promise<FakeBarcode[]>((resolve) => { resolveDetect = resolve })
		FakeDetector.detectImpl = () => pendingDetect
		stubDetector(FakeDetector)
		const { stream, track } = fakeStream()
		const getUserMedia = vi.fn().mockResolvedValue(stream)
		stubMediaDevices({ getUserMedia })
		const wrapper = mount(BarcodeScannerButton)

		await clickTrigger(wrapper)
		await flushPromises()
		await vi.waitFor(() => expect(FakeDetector.detectCalls).toBeGreaterThan(0))

		await findButton(wrapper, 'Abbrechen')?.trigger('click')
		expect(track.stop).toHaveBeenCalledTimes(1)
		expect(wrapper.find('.stub-dialog').exists()).toBe(false)

		resolveDetect([{ rawValue: '4001234567890' }])
		await flushPromises()
		expect(wrapper.emitted('detected')).toBeUndefined()
	})

	it('stoppt die Kamera beim Unmount', async () => {
		stubDetector(FakeDetector)
		FakeDetector.detectImpl = () => new Promise<FakeBarcode[]>(() => {})
		const { stream, track } = fakeStream()
		stubMediaDevices({ getUserMedia: vi.fn().mockResolvedValue(stream) })
		const wrapper = mount(BarcodeScannerButton)

		await clickTrigger(wrapper)
		await flushPromises()
		wrapper.unmount()

		expect(track.stop).toHaveBeenCalledTimes(1)
	})
})
