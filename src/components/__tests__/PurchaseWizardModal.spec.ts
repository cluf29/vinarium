/**
 * SPDX-FileCopyrightText: 2026 cpcMomentum
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { flushPromises, mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { nextTick } from 'vue'

vi.mock('@/api/producers')
vi.mock('@/api/wines')
vi.mock('@/api/vintages')
vi.mock('@/api/barcode')
vi.mock('@/api/cellar', () => ({
	fetchCellars: vi.fn(),
}))
vi.mock('@/api/purchases', () => ({
	listVendors: vi.fn().mockResolvedValue(['Weingut A', 'Weingut B']),
	createPurchaseViaWizard: vi.fn(),
}))
vi.mock('@nextcloud/vue/components/NcModal', () => ({
	default: { name: 'NcModal', template: '<div class="nc-modal"><slot /></div>' },
}))
vi.mock('@nextcloud/vue/components/NcButton', () => ({
	default: {
		name: 'NcButton',
		props: ['disabled'],
		emits: ['click'],
		template: '<button :disabled="disabled" @click="$emit(\'click\')"><slot /></button>',
	},
}))
vi.mock('@nextcloud/vue/components/NcDialog', () => ({
	default: {
		name: 'NcDialog',
		props: ['open', 'name'],
		emits: ['update:open'],
		template: '<div v-if="open" class="stub-dialog"><slot /><slot name="actions" /></div>',
	},
}))

import * as barcodeApi from '@/api/barcode'
import * as cellarApi from '@/api/cellar'
import * as producersApi from '@/api/producers'
import * as purchasesApi from '@/api/purchases'
import PurchaseWizardModal from '@/components/PurchaseWizardModal.vue'
import { ACTIVE_CELLAR_STORAGE_KEY } from '@/stores/cellarStore'

const makeProducer = (id: number, name: string) => ({
	id, ownerUserId: 'alice', name, country: null, region: null, website: null, notes: null,
})

describe('PurchaseWizardModal', () => {
	beforeEach(() => {
		setActivePinia(createPinia())
		localStorage.clear()
		vi.clearAllMocks()
		vi.mocked(producersApi.listProducers).mockResolvedValue([makeProducer(1, 'Weingut A')])
		vi.mocked(cellarApi.fetchCellars).mockResolvedValue([
			{ id: 1, uuid: 'u1', name: 'Europa', currency: 'EUR', location: null, createdAt: '2027-01-01T10:00:00+00:00' },
		])
	})

	async function advanceToStep4(wrapper: ReturnType<typeof mount>) {
		await wrapper.find('input').setValue('Domaine')
		await wrapper.findAll('button').find(b => b.text() === 'Weiter')!.trigger('click')
		await wrapper.find('input').setValue('Cuvée')
		await wrapper.findAll('button').find(b => b.text() === 'Weiter')!.trigger('click')
		await wrapper.findAll('button').find(b => b.text() === 'Weiter')!.trigger('click')
		await nextTick()
	}

	it('renders step 1 title when open=true', async () => {
		const wrapper = mount(PurchaseWizardModal, { props: { open: true } })
		await nextTick()
		expect(wrapper.html()).toContain('Schritt 1')
	})

	it('does not render when open=false', () => {
		const wrapper = mount(PurchaseWizardModal, { props: { open: false } })
		expect(wrapper.find('.wizard').exists()).toBe(false)
	})

	it('emits close when cancel clicked', async () => {
		const wrapper = mount(PurchaseWizardModal, { props: { open: true } })
		await nextTick()
		const cancelBtn = wrapper.findAll('button').find(b => b.text() === 'Abbrechen')
		await cancelBtn?.trigger('click')
		expect(wrapper.emitted('close')).toBeTruthy()
	})

	it('fetchProducers is triggered on open', async () => {
		mount(PurchaseWizardModal, { props: { open: true } })
		await flushPromises()
		expect(producersApi.listProducers).toHaveBeenCalled()
	})

	it('displays stepper with 4 steps', async () => {
		const wrapper = mount(PurchaseWizardModal, { props: { open: true } })
		await nextTick()
		expect(wrapper.findAll('.step')).toHaveLength(4)
	})

	it('calls listVendors on open', async () => {
		mount(PurchaseWizardModal, { props: { open: true } })
		await flushPromises()
		expect(purchasesApi.listVendors).toHaveBeenCalled()
	})

	it('verwendet die Währung der ausgewählten Cave als Standard und lässt sie ändern', async () => {
		localStorage.setItem(ACTIVE_CELLAR_STORAGE_KEY, '2')
		vi.mocked(cellarApi.fetchCellars).mockResolvedValue([
			{ id: 1, uuid: 'u1', name: 'Europa', currency: 'EUR', location: null, createdAt: '2027-01-01T10:00:00+00:00' },
			{ id: 2, uuid: 'u2', name: 'Schweiz', currency: 'CHF', location: 'Venthône', createdAt: '2027-01-01T10:00:00+00:00' },
		])
		const wrapper = mount(PurchaseWizardModal, { props: { open: true } })
		await flushPromises()
		await advanceToStep4(wrapper)

		const currencySelect = wrapper.findAll('select').at(-1)!
		expect((currencySelect.element as HTMLSelectElement).value).toBe('CHF')
		await currencySelect.setValue('USD')
		expect((currencySelect.element as HTMLSelectElement).value).toBe('USD')
	})

	it('fällt ohne Cave auf EUR zurück', async () => {
		vi.mocked(cellarApi.fetchCellars).mockResolvedValue([])
		const wrapper = mount(PurchaseWizardModal, { props: { open: true } })
		await flushPromises()
		await advanceToStep4(wrapper)

		const currencySelect = wrapper.findAll('select').at(-1)!
		expect((currencySelect.element as HTMLSelectElement).value).toBe('EUR')
	})

	it('übernimmt die Online-Suche in Weinname, Farbe und neues Weingut', async () => {
		vi.mocked(barcodeApi.lookupBarcode).mockResolvedValue({
			found: true,
			name: 'Château Rouge',
			brands: 'Maison A',
			categories: ['en:white-wines'],
			color: 'white',
			imageUrl: null,
			code: '4001234567890',
		})
		const wrapper = mount(PurchaseWizardModal, { props: { open: true } })
		await flushPromises()

		await wrapper.find('input').setValue('Alt')
		await wrapper.findAll('button').find(b => b.text() === 'Weiter')!.trigger('click')
		await wrapper.find('input[aria-label="Barcode"]').setValue('4001234567890')
		await wrapper.findAll('button').find(b => b.text() === 'Online suchen')!.trigger('click')
		await flushPromises()

		expect((wrapper.find('input[placeholder*="Chateau"]').element as HTMLInputElement).value).toBe('Château Rouge')
		expect((wrapper.find('select').element as HTMLSelectElement).value).toBe('white')

		await wrapper.findAll('button').find(b => b.text() === 'Zurück')!.trigger('click')
		expect((wrapper.find('input').element as HTMLInputElement).value).toBe('Maison A')
	})
})
