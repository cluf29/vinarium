/**
 * SPDX-FileCopyrightText: 2026 cpcMomentum
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { flushPromises, mount } from '@vue/test-utils'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import type { CellarListEntry } from '@/api/cellar'

const createCellar = vi.fn()
const updateCellar = vi.fn()

vi.mock('@/api/cellar', () => ({
	createCellar: (...args: unknown[]) => createCellar(...args),
	updateCellar: (...args: unknown[]) => updateCellar(...args),
}))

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
		props: ['variant', 'disabled'],
		emits: ['click'],
		template: '<button class="stub-button" :disabled="disabled" @click="$emit(\'click\')"><slot /></button>',
	},
}))

import CellarFormDialog from '@/components/CellarFormDialog.vue'

const existing: CellarListEntry = {
	id: 2,
	uuid: 'u2',
	name: 'Venthône',
	currency: 'CHF',
	location: 'Venthône',
	createdAt: '2027-01-01T10:00:00+00:00',
}

describe('CellarFormDialog', () => {
	beforeEach(() => {
		createCellar.mockReset()
		updateCellar.mockReset()
	})

	it('legt eine Cave mit Name, Localisation und Währung an', async () => {
		createCellar.mockResolvedValue({
			id: 3, uuid: 'u3', ownerUserId: 'alice', name: 'Espagne', currency: 'EUR',
			location: 'Vespella de Gaia', createdAt: '2027-01-01T10:00:00+00:00',
		})
		const wrapper = mount(CellarFormDialog, { props: { open: true, cellar: null } })
		const inputs = wrapper.findAll('input')
		await inputs[0].setValue('  Espagne  ')
		await inputs[1].setValue('  Vespella de Gaia  ')
		await inputs[2].setValue('eur')
		await wrapper.findAll('button').find(b => b.text() === 'Speichern')!.trigger('click')
		await flushPromises()

		expect(createCellar).toHaveBeenCalledWith('Espagne', 'EUR', 'Vespella de Gaia')
		expect(wrapper.emitted('saved')).toBeTruthy()
		expect(wrapper.emitted('close')).toBeTruthy()
	})

	it('efface la localisation en édition en envoyant null', async () => {
		updateCellar.mockResolvedValue({ ...existing, location: null })
		const wrapper = mount(CellarFormDialog, { props: { open: true, cellar: existing } })
		const inputs = wrapper.findAll('input')
		expect((inputs[1].element as HTMLInputElement).value).toBe('Venthône')
		await inputs[1].setValue('')
		await wrapper.findAll('button').find(b => b.text() === 'Speichern')!.trigger('click')
		await flushPromises()

		expect(updateCellar).toHaveBeenCalledWith(2, {
			name: 'Venthône',
			currency: 'CHF',
			location: null,
		})
	})

	it('désactive l’enregistrement si la devise est invalide', async () => {
		const wrapper = mount(CellarFormDialog, { props: { open: true, cellar: null } })
		const inputs = wrapper.findAll('input')
		await inputs[0].setValue('Cave')
		await inputs[2].setValue('EU')
		const save = wrapper.findAll('button').find(b => b.text() === 'Speichern')!
		expect(save.attributes('disabled')).toBeDefined()
	})
})
