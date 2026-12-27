/**
 * SPDX-FileCopyrightText: 2026 cpcMomentum
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { beforeEach, describe, expect, it, vi } from 'vitest'
import { flushPromises, mount } from '@vue/test-utils'
import type { CellarShare } from '@/api/cellar'

const listCellarShares = vi.fn<() => Promise<CellarShare[]>>()
const addCellarShare = vi.fn<(userId: string) => Promise<CellarShare>>()
const removeCellarShare = vi.fn<(userId: string) => Promise<void>>()

vi.mock('@/api/cellar', () => ({
	listCellarShares: () => listCellarShares(),
	addCellarShare: (userId: string) => addCellarShare(userId),
	removeCellarShare: (userId: string) => removeCellarShare(userId),
}))

vi.mock('@nextcloud/vue/components/NcDialog', () => ({
	default: {
		name: 'NcDialog',
		props: ['open', 'name'],
		emits: ['update:open'],
		template: '<div class="stub-dialog"><slot /><slot name="actions" /></div>',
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

import CellarShareDialog from '@/components/CellarShareDialog.vue'

function buttonsByText(wrapper: ReturnType<typeof mount>, text: string) {
	return wrapper.findAll('button').filter(b => b.text() === text)
}

describe('CellarShareDialog', () => {
	beforeEach(() => {
		listCellarShares.mockReset()
		addCellarShare.mockReset()
		removeCellarShare.mockReset()
		removeCellarShare.mockResolvedValue(undefined)
	})

	it('laedt und zeigt bestehende Freigaben beim Oeffnen', async () => {
		listCellarShares.mockResolvedValue([{ userId: 'marina', displayName: 'Marina Muster' }])

		const wrapper = mount(CellarShareDialog, { props: { open: true } })
		await flushPromises()

		expect(listCellarShares).toHaveBeenCalledTimes(1)
		expect(wrapper.text()).toContain('Marina Muster')
		expect(wrapper.text()).toContain('marina')
	})

	it('zeigt einen Leerzustand ohne Freigaben', async () => {
		listCellarShares.mockResolvedValue([])

		const wrapper = mount(CellarShareDialog, { props: { open: true } })
		await flushPromises()

		expect(wrapper.find('.share-dialog__empty').text()).toBe('Noch keine Freigaben.')
	})

	it('fuegt eine Freigabe mit getrimmter Benutzer-ID hinzu', async () => {
		listCellarShares.mockResolvedValue([])
		addCellarShare.mockResolvedValue({ userId: 'marina', displayName: 'Marina' })

		const wrapper = mount(CellarShareDialog, { props: { open: true } })
		await flushPromises()

		await wrapper.find('.share-dialog__input').setValue('  marina  ')
		await buttonsByText(wrapper, 'Hinzufügen')[0].trigger('click')
		await flushPromises()

		expect(addCellarShare).toHaveBeenCalledWith('marina')
		expect(wrapper.findAll('.share-dialog__item')).toHaveLength(1)
		expect(wrapper.text()).toContain('Marina')
		expect((wrapper.find('.share-dialog__input').element as HTMLInputElement).value).toBe('')
	})

	it('zeigt die Servermeldung, wenn das Hinzufuegen scheitert', async () => {
		listCellarShares.mockResolvedValue([])
		addCellarShare.mockRejectedValue({ status: 400, message: 'User not found' })

		const wrapper = mount(CellarShareDialog, { props: { open: true } })
		await flushPromises()

		await wrapper.find('.share-dialog__input').setValue('ghost')
		await buttonsByText(wrapper, 'Hinzufügen')[0].trigger('click')
		await flushPromises()

		expect(wrapper.find('.share-dialog__error').text()).toBe('User not found')
	})

	it('entfernt eine Freigabe', async () => {
		listCellarShares.mockResolvedValue([{ userId: 'marina', displayName: 'Marina' }])

		const wrapper = mount(CellarShareDialog, { props: { open: true } })
		await flushPromises()

		await buttonsByText(wrapper, 'Entfernen')[0].trigger('click')
		await flushPromises()

		expect(removeCellarShare).toHaveBeenCalledWith('marina')
		expect(wrapper.findAll('.share-dialog__item')).toHaveLength(0)
		expect(wrapper.find('.share-dialog__empty').exists()).toBe(true)
	})

	it('emittiert close über den Schliessen-Knopf', async () => {
		listCellarShares.mockResolvedValue([])

		const wrapper = mount(CellarShareDialog, { props: { open: true } })
		await flushPromises()

		await buttonsByText(wrapper, 'Schließen')[0].trigger('click')

		expect(wrapper.emitted('close')).toBeTruthy()
	})
})
