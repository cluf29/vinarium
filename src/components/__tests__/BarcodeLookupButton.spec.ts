/**
 * SPDX-FileCopyrightText: 2026 cpcMomentum
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { flushPromises, mount } from '@vue/test-utils'
import { nextTick } from 'vue'

vi.mock('@nextcloud/vue/components/NcButton', () => ({
	default: {
		name: 'NcButton',
		props: ['variant', 'disabled', 'ariaLabel', 'title', 'size'],
		emits: ['click'],
		template: '<button class="stub-button" :disabled="disabled" :aria-label="ariaLabel" :title="title" @click="$emit(\'click\')"><slot name="icon" /><slot /></button>',
	},
}))
vi.mock('@/api/barcode')

import * as barcodeApi from '@/api/barcode'
import BarcodeLookupButton from '@/components/BarcodeLookupButton.vue'
import type { BarcodeLookupResult } from '@/types/api'

const foundResult: BarcodeLookupResult = {
	found: true,
	name: 'Château Rouge',
	brands: 'Maison A',
	categories: ['en:red-wines'],
	color: 'red',
	imageUrl: 'https://images.openfoodfacts.org/front.jpg',
	code: '4001234567890',
}

function button(wrapper: ReturnType<typeof mount>) {
	return wrapper.find('.barcode-lookup__trigger')
}

describe('BarcodeLookupButton', () => {
	beforeEach(() => {
		vi.clearAllMocks()
	})

	afterEach(() => {
		vi.unstubAllGlobals()
	})

	it('ist nur bei gueltigem EAN aktiv und ruft nichts automatisch auf', async () => {
		const wrapper = mount(BarcodeLookupButton, { props: { code: '12345' } })
		expect(button(wrapper).attributes('disabled')).toBeDefined()
		expect(barcodeApi.lookupBarcode).not.toHaveBeenCalled()

		await button(wrapper).trigger('click')
		expect(barcodeApi.lookupBarcode).not.toHaveBeenCalled()

		for (const code of ['12345678', '123456789012', '1234567890123', '12345678901234']) {
			await wrapper.setProps({ code })
			expect(button(wrapper).attributes('disabled')).toBeUndefined()
		}

		for (const code of ['', '1234567', '123456789', '1234567890a', '123456789012345']) {
			await wrapper.setProps({ code })
			expect(button(wrapper).attributes('disabled')).toBeDefined()
		}
	})

	it('ist bei disabled nicht bedienbar', async () => {
		const wrapper = mount(BarcodeLookupButton, { props: { code: '4001234567890', disabled: true } })
		expect(button(wrapper).attributes('disabled')).toBeDefined()
		await button(wrapper).trigger('click')
		expect(barcodeApi.lookupBarcode).not.toHaveBeenCalled()
	})

	it('sucht genau einmal, zeigt den Ladezustand und emittiert einen Treffer', async () => {
		let resolveLookup: (result: BarcodeLookupResult) => void = () => {}
		vi.mocked(barcodeApi.lookupBarcode).mockImplementation(() => new Promise((resolve) => {
			resolveLookup = resolve
		}))
		const wrapper = mount(BarcodeLookupButton, { props: { code: ' 4001234567890 ' } })

		await button(wrapper).trigger('click')
		await nextTick()

		expect(barcodeApi.lookupBarcode).toHaveBeenCalledTimes(1)
		expect(barcodeApi.lookupBarcode).toHaveBeenCalledWith('4001234567890')
		expect(button(wrapper).text()).toContain('Suche läuft …')
		expect(button(wrapper).attributes('disabled')).toBeDefined()

		await button(wrapper).trigger('click')
		expect(barcodeApi.lookupBarcode).toHaveBeenCalledTimes(1)

		resolveLookup(foundResult)
		await flushPromises()

		expect(wrapper.emitted('found')).toEqual([[foundResult]])
		expect(button(wrapper).text()).toContain('Online suchen')
		expect(wrapper.find('.barcode-lookup__message').exists()).toBe(false)
	})

	it('zeigt bei Nichtfund eine kurze Meldung', async () => {
		vi.mocked(barcodeApi.lookupBarcode).mockResolvedValue({
			found: false, name: null, brands: null, categories: [], color: null, imageUrl: null, code: '4001234567890',
		})
		const wrapper = mount(BarcodeLookupButton, { props: { code: '4001234567890' } })

		await button(wrapper).trigger('click')
		await flushPromises()

		expect(wrapper.emitted('found')).toBeUndefined()
		expect(wrapper.find('.barcode-lookup__message').text()).toBe('Nicht in Open Food Facts gefunden')
	})

	it('zeigt bei einem Netzwerkfehler eine lesbare Meldung', async () => {
		vi.mocked(barcodeApi.lookupBarcode).mockRejectedValue(new Error('Network Error'))
		const wrapper = mount(BarcodeLookupButton, { props: { code: '4001234567890' } })

		await button(wrapper).trigger('click')
		await flushPromises()

		expect(wrapper.emitted('found')).toBeUndefined()
		const message = wrapper.find('.barcode-lookup__message')
		expect(message.text()).toBe('Online-Suche nicht möglich (offline oder Server nicht erreichbar)')
		expect(message.classes()).toContain('barcode-lookup__message--error')
		expect(button(wrapper).attributes('disabled')).toBeUndefined()
	})

	it('ignoriert eine spaete Antwort, wenn der Code inzwischen geaendert wurde', async () => {
		let resolveLookup: (result: BarcodeLookupResult) => void = () => {}
		vi.mocked(barcodeApi.lookupBarcode).mockImplementation(() => new Promise((resolve) => {
			resolveLookup = resolve
		}))
		const wrapper = mount(BarcodeLookupButton, { props: { code: '4001234567890' } })

		await button(wrapper).trigger('click')
		await wrapper.setProps({ code: '4001234567891' })
		await nextTick()
		expect(button(wrapper).attributes('disabled')).toBeUndefined()

		resolveLookup(foundResult)
		await flushPromises()

		expect(wrapper.emitted('found')).toBeUndefined()
	})

	it('loescht eine Meldung, sobald der Code geaendert wird', async () => {
		vi.mocked(barcodeApi.lookupBarcode).mockResolvedValue({
			found: false, name: null, brands: null, categories: [], color: null, imageUrl: null, code: '4001234567890',
		})
		const wrapper = mount(BarcodeLookupButton, { props: { code: '4001234567890' } })

		await button(wrapper).trigger('click')
		await flushPromises()
		expect(wrapper.find('.barcode-lookup__message').exists()).toBe(true)

		await wrapper.setProps({ code: '4001234567891' })
		await nextTick()
		expect(wrapper.find('.barcode-lookup__message').exists()).toBe(false)
	})
})
