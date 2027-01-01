/**
 * SPDX-FileCopyrightText: 2026 cpcMomentum
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { flushPromises, mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { beforeEach, describe, expect, it, vi } from 'vitest'

const { stub } = vi.hoisted(() => ({
	stub: (name: string, template = '<div />') => ({ default: { name, template } }),
}))

vi.mock('@/api/cellar', () => ({
	fetchCellars: vi.fn(),
	fetchCellarById: vi.fn(),
	fetchSlots: vi.fn().mockResolvedValue([]),
	addCompartment: vi.fn(),
	deleteCellar: vi.fn(),
	destroyCompartment: vi.fn(),
	destroyShelf: vi.fn(),
	reorderShelves: vi.fn(),
	updateCompartment: vi.fn(),
	updateShelf: vi.fn(),
}))
vi.mock('@/api/vintages', () => ({
	getVintagePhotoUrl: () => '/photo.jpg',
}))
vi.mock('@/stores/bottleStore', () => ({
	useBottleStore: () => ({
		bottles: [],
		fetchBottles: vi.fn(),
		moveBottle: vi.fn(),
		swapBottles: vi.fn(),
	}),
}))
vi.mock('@nextcloud/vue/components/NcButton', () => ({
	default: {
		name: 'NcButton',
		props: ['variant', 'disabled'],
		emits: ['click'],
		template: '<button :disabled="disabled" @click="$emit(\'click\')"><slot /></button>',
	},
}))
vi.mock('@/components/NewShelfDialog.vue', () => stub('NewShelfDialog'))
vi.mock('@/components/ShelfConfigDialog.vue', () => stub('ShelfConfigDialog'))
vi.mock('@/components/BottleDetailPanel.vue', () => stub('BottleDetailPanel'))
vi.mock('@/components/TastingDialog.vue', () => stub('TastingDialog'))
vi.mock('@/components/BottleEventDialog.vue', () => stub('BottleEventDialog'))
vi.mock('@/components/ConfirmDialog.vue', () => stub('ConfirmDialog'))
vi.mock('@/components/CellarShareDialog.vue', () => stub('CellarShareDialog'))
vi.mock('@/components/CellarFormDialog.vue', () => stub('CellarFormDialog'))

import * as cellarApi from '@/api/cellar'
import SimpleShelfView from '@/views/SimpleShelfView.vue'

describe('SimpleShelfView cellar selector', () => {
	beforeEach(() => {
		setActivePinia(createPinia())
		localStorage.clear()
		vi.clearAllMocks()
		vi.mocked(cellarApi.fetchSlots).mockResolvedValue([])
	})

	it('zeigt Name, Localisation und Währung der Caves im Auswahlfeld', async () => {
		vi.mocked(cellarApi.fetchCellars).mockResolvedValue([
			{
				id: 1, uuid: 'u1', name: 'Venthône', currency: 'CHF', location: 'Venthône',
				createdAt: '2027-01-01T10:00:00+00:00',
			},
			{
				id: 2, uuid: 'u2', name: 'Vespella de Gaia', currency: 'EUR', location: null,
				createdAt: '2027-01-01T10:00:00+00:00',
			},
		])
		vi.mocked(cellarApi.fetchCellarById).mockResolvedValue({
			cellar: {
				id: 1, uuid: 'u1', ownerUserId: 'alice', name: 'Venthône', currency: 'CHF',
				location: 'Venthône', createdAt: '2027-01-01T10:00:00+00:00',
			},
			shelves: [],
			isShared: false,
			canManageShares: true,
		})

		const wrapper = mount(SimpleShelfView)
		await flushPromises()

		const options = wrapper.findAll('.shelf-view__cellar-select option').map(o => o.text())
		expect(options).toEqual(['Venthône — Venthône (CHF)', 'Vespella de Gaia (EUR)'])
		expect((wrapper.find('.shelf-view__cellar-select').element as HTMLSelectElement).value).toBe('1')
	})

	it('zeigt Symbol und Abmessungen der Regale in Tab und Kopfzeile', async () => {
		vi.mocked(cellarApi.fetchCellars).mockResolvedValue([
			{
				id: 1, uuid: 'u1', name: 'Cave', currency: 'EUR', location: null,
				createdAt: '2027-01-01T10:00:00+00:00',
			},
		])
		const levels = Array.from({ length: 6 }, (_, i) => ({
			id: i + 1, compartmentId: 10, levelNumber: i, columnsFront: 6, columnsBack: null, sortOrder: i,
		}))
		vi.mocked(cellarApi.fetchCellarById).mockResolvedValue({
			cellar: {
				id: 1, uuid: 'u1', ownerUserId: 'alice', name: 'Cave', currency: 'EUR',
				location: null, createdAt: '2027-01-01T10:00:00+00:00',
			},
			shelves: [
				{
					shelf: { id: 7, cellarId: 1, name: 'Frigo 1', sortOrder: 0, kind: 'fridge' },
					compartments: [
						{
							compartment: { id: 10, shelfId: 7, label: 'Fach 1', sortOrder: 0 },
							levels,
						},
					],
				},
			],
			isShared: false,
			canManageShares: true,
		})

		const wrapper = mount(SimpleShelfView)
		await flushPromises()

		expect(wrapper.find('.shelf-tab__dims').text()).toBe('6 × 6')
		expect(wrapper.find('.shelf-kind-icon--fridge').exists()).toBe(true)
		expect(wrapper.find('.shelf-unit-header__name').text()).toBe('Frigo 1')
		expect(wrapper.find('.shelf-unit-header__dims').text()).toMatch(/^6 × 6 · /)
	})
})
