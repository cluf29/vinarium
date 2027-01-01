/**
 * SPDX-FileCopyrightText: 2026 cpcMomentum
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { flushPromises, mount } from '@vue/test-utils'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import type { Shelf } from '@/types/api'

const createShelf = vi.fn()
const createShelfInCellar = vi.fn()

vi.mock('@/api/cellar', () => ({
	createShelf: (...args: unknown[]) => createShelf(...args),
	createShelfInCellar: (...args: unknown[]) => createShelfInCellar(...args),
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

import NewShelfDialog from '@/components/NewShelfDialog.vue'

const existing: Shelf[] = [
	{ id: 1, cellarId: 1, name: 'Kühlschrank 1', sortOrder: 0, kind: 'fridge' },
	{ id: 2, cellarId: 1, name: 'Regal 1', sortOrder: 1, kind: 'shelf' },
	{ id: 3, cellarId: 1, name: 'Kühlschrank 3', sortOrder: 2, kind: 'fridge' },
]

function actionButton(wrapper: ReturnType<typeof mount>, label: string) {
	const button = wrapper.findAll('.stub-button').find(b => b.text() === label)
	if (!button) throw new Error(`button not found: ${label}`)
	return button
}

async function goToDimensions(wrapper: ReturnType<typeof mount>) {
	await actionButton(wrapper, 'Weiter').trigger('click')
}

describe('NewShelfDialog', () => {
	beforeEach(() => {
		createShelf.mockReset()
		createShelfInCellar.mockReset()
	})

	it('propose un nom par défaut localisé, numéroté par type, modifiable', async () => {
		const wrapper = mount(NewShelfDialog, {
			props: { open: true, cellarId: 1, existingShelves: existing },
		})
		const nameInput = wrapper.find('input[type="text"]')
		expect((nameInput.element as HTMLInputElement).value).toBe('Regal 2')

		await wrapper.find('.kind-card[data-kind="fridge"]').trigger('click')
		expect((nameInput.element as HTMLInputElement).value).toBe('Kühlschrank 4')

		await wrapper.find('.kind-card[data-kind="other"]').trigger('click')
		expect((nameInput.element as HTMLInputElement).value).toBe('Sonstiges 1')

		await nameInput.setValue('Mon meuble')
		await wrapper.find('.kind-card[data-kind="shelf"]').trigger('click')
		expect((nameInput.element as HTMLInputElement).value).toBe('Mon meuble')
	})

	it('bloque la suite tant que le nom est vide', async () => {
		const wrapper = mount(NewShelfDialog, { props: { open: true, cellarId: 1 } })
		await wrapper.find('input[type="text"]').setValue('   ')
		expect(actionButton(wrapper, 'Weiter').attributes('disabled')).toBeDefined()
	})

	it('met à jour l’aperçu et crée 1 casier avec le type choisi', async () => {
		createShelfInCellar.mockResolvedValue({
			id: 9, cellarId: 4, name: 'Kühlschrank 1', sortOrder: 0, kind: 'fridge',
		})
		const wrapper = mount(NewShelfDialog, { props: { open: true, cellarId: 4 } })
		await wrapper.find('.kind-card[data-kind="fridge"]').trigger('click')
		await goToDimensions(wrapper)

		expect(wrapper.text()).toContain('Abmessungen')
		expect(wrapper.findAll('.preview__bottle')).toHaveLength(18)

		const numberInputs = wrapper.findAll('.dims input[type="number"]')
		await numberInputs[0].setValue('4')
		await numberInputs[1].setValue('8')
		expect(wrapper.findAll('.preview__bottle')).toHaveLength(32)
		expect(wrapper.find('.preview__dims').text()).toContain('4 × 8')

		await wrapper.find('.dims__toggle input[type="checkbox"]').setValue(true)
		expect(wrapper.findAll('.preview__bottle')).toHaveLength(64)

		await actionButton(wrapper, 'Weiter').trigger('click')
		expect(wrapper.text()).toContain('Kühlschrank')
		await actionButton(wrapper, 'Regal anlegen').trigger('click')
		await flushPromises()

		expect(createShelfInCellar).toHaveBeenCalledWith(4, 'Kühlschrank 1', 1, [
			{ columnsFront: 8, columnsBack: 8 },
			{ columnsFront: 8, columnsBack: 8 },
			{ columnsFront: 8, columnsBack: 8 },
			{ columnsFront: 8, columnsBack: 8 },
		], 'fridge')
		expect(wrapper.emitted('created')).toBeTruthy()
		expect(wrapper.emitted('close')).toBeTruthy()
	})

	it('garde les réglages avancés repliés puis accessibles', async () => {
		createShelfInCellar.mockResolvedValue({
			id: 9, cellarId: 4, name: 'Regal 1', sortOrder: 0, kind: 'shelf',
		})
		const wrapper = mount(NewShelfDialog, { props: { open: true, cellarId: 4 } })
		await goToDimensions(wrapper)

		expect(wrapper.find('.advanced').exists()).toBe(false)
		await wrapper.find('.advanced__toggle').trigger('click')
		expect(wrapper.find('.advanced').exists()).toBe(true)
		expect(wrapper.find('.levels-config').exists()).toBe(true)

		const compartments = wrapper.find('.advanced > .wizard__label input[type="number"]')
		await compartments.setValue('2')
		await actionButton(wrapper, 'Weiter').trigger('click')
		await actionButton(wrapper, 'Regal anlegen').trigger('click')
		await flushPromises()

		expect(createShelfInCellar).toHaveBeenCalledWith(4, 'Regal 1', 2, [
			{ columnsFront: 6, columnsBack: null },
			{ columnsFront: 6, columnsBack: null },
			{ columnsFront: 6, columnsBack: null },
		], 'shelf')
	})
})
