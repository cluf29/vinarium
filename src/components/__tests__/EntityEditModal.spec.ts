/**
 * SPDX-FileCopyrightText: 2026 cpcMomentum
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { flushPromises, mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { beforeEach, describe, expect, it, vi } from 'vitest'

vi.mock('@/api/barcode')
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
import EntityEditModal from '@/components/EntityEditModal.vue'
import { useWineStore } from '@/stores/wineStore'

describe('EntityEditModal', () => {
	beforeEach(() => {
		setActivePinia(createPinia())
		vi.clearAllMocks()
	})

	it('übernimmt die Online-Suche in Weinname und Farbe', async () => {
		const store = useWineStore()
		store.wines = [{
			id: 1, producerId: 1, name: 'Alt', color: 'red', appellation: null, notes: null, barcode: null,
		}]
		vi.mocked(barcodeApi.lookupBarcode).mockResolvedValue({
			found: true,
			name: 'Château Rouge',
			brands: 'Maison A',
			categories: ['en:white-wines'],
			color: 'white',
			imageUrl: null,
			code: '4001234567890',
		})
		const wrapper = mount(EntityEditModal, {
			props: { open: true, type: 'wine', entityId: 1 },
		})
		await flushPromises()

		await wrapper.find('input[aria-label="Barcode"]').setValue('4001234567890')
		await wrapper.findAll('button').find(b => b.text() === 'Online suchen')!.trigger('click')
		await flushPromises()

		const nameInput = wrapper.find('label.field input.input')
		expect((nameInput.element as HTMLInputElement).value).toBe('Château Rouge')
		expect((wrapper.find('select').element as HTMLSelectElement).value).toBe('white')
	})
})
