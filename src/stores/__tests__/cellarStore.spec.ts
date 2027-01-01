/**
 * SPDX-FileCopyrightText: 2026 cpcMomentum
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { createPinia, setActivePinia } from 'pinia'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import type { CellarListEntry } from '@/api/cellar'

vi.mock('@/api/cellar', () => ({
	fetchCellars: vi.fn(),
}))

import * as cellarApi from '@/api/cellar'
import {
	ACTIVE_CELLAR_STORAGE_KEY,
	pickActiveCellarId,
	useCellarStore,
} from '@/stores/cellarStore'

const cellar = (id: number, name: string, currency: string, location: string | null = null): CellarListEntry => ({
	id,
	uuid: `123e4567-e89b-42d3-a456-42661417400${id}`,
	name,
	currency,
	location,
	createdAt: '2027-01-01T10:00:00+00:00',
})

const CELLARS = [
	cellar(1, 'Suisse', 'CHF', 'Venthône'),
	cellar(2, 'Espagne', 'EUR', 'Vespella de Gaia'),
]

describe('cellarStore', () => {
	beforeEach(() => {
		setActivePinia(createPinia())
		localStorage.clear()
		vi.clearAllMocks()
	})

	it('wählt ohne gespeicherte Auswahl die erste (älteste) Cave', async () => {
		vi.mocked(cellarApi.fetchCellars).mockResolvedValue(CELLARS)
		const store = useCellarStore()

		await store.loadCellars()

		expect(store.cellars).toHaveLength(2)
		expect(store.activeCellarId).toBe(1)
		expect(store.activeCurrency).toBe('CHF')
		expect(localStorage.getItem(ACTIVE_CELLAR_STORAGE_KEY)).toBe('1')
	})

	it('stellt die gespeicherte Cave aus localStorage wieder her', async () => {
		localStorage.setItem(ACTIVE_CELLAR_STORAGE_KEY, '2')
		vi.mocked(cellarApi.fetchCellars).mockResolvedValue(CELLARS)
		const store = useCellarStore()

		await store.loadCellars()

		expect(store.activeCellarId).toBe(2)
		expect(store.activeCurrency).toBe('EUR')
		expect(localStorage.getItem(ACTIVE_CELLAR_STORAGE_KEY)).toBe('2')
	})

	it('fällt auf die erste Cave zurück, wenn die gespeicherte ID nicht mehr existiert', async () => {
		localStorage.setItem(ACTIVE_CELLAR_STORAGE_KEY, '99')
		vi.mocked(cellarApi.fetchCellars).mockResolvedValue(CELLARS)
		const store = useCellarStore()

		await store.loadCellars()

		expect(store.activeCellarId).toBe(1)
		expect(store.activeCurrency).toBe('CHF')
		expect(localStorage.getItem(ACTIVE_CELLAR_STORAGE_KEY)).toBe('1')
	})

	it('ignoriert eine ungültige gespeicherte ID', async () => {
		localStorage.setItem(ACTIVE_CELLAR_STORAGE_KEY, 'keine-zahl')
		vi.mocked(cellarApi.fetchCellars).mockResolvedValue(CELLARS)
		const store = useCellarStore()

		await store.loadCellars()

		expect(store.activeCellarId).toBe(1)
	})

	it('selectCellar merkt die Auswahl und ignoriert unbekannte IDs', async () => {
		vi.mocked(cellarApi.fetchCellars).mockResolvedValue(CELLARS)
		const store = useCellarStore()
		await store.loadCellars()

		store.selectCellar(2)
		expect(store.activeCellarId).toBe(2)
		expect(store.activeCurrency).toBe('EUR')
		expect(localStorage.getItem(ACTIVE_CELLAR_STORAGE_KEY)).toBe('2')

		store.selectCellar(99)
		expect(store.activeCellarId).toBe(2)
		expect(localStorage.getItem(ACTIVE_CELLAR_STORAGE_KEY)).toBe('2')
	})

	it('fällt ohne Cave auf EUR zurück und leert die gespeicherte ID', async () => {
		localStorage.setItem(ACTIVE_CELLAR_STORAGE_KEY, '1')
		vi.mocked(cellarApi.fetchCellars).mockResolvedValue([])
		const store = useCellarStore()

		await store.loadCellars()

		expect(store.activeCellarId).toBeNull()
		expect(store.activeCurrency).toBe('EUR')
		expect(localStorage.getItem(ACTIVE_CELLAR_STORAGE_KEY)).toBeNull()
	})

	it('ensureLoaded lädt die Cave-Liste nur einmal', async () => {
		vi.mocked(cellarApi.fetchCellars).mockResolvedValue(CELLARS)
		const store = useCellarStore()

		await store.ensureLoaded()
		await store.ensureLoaded()

		expect(cellarApi.fetchCellars).toHaveBeenCalledTimes(1)
	})

	it('pickActiveCellarId bevorzugt die gespeicherte Cave und fällt sonst auf die erste zurück', () => {
		expect(pickActiveCellarId(CELLARS, 2)).toBe(2)
		expect(pickActiveCellarId(CELLARS, 99)).toBe(1)
		expect(pickActiveCellarId(CELLARS, null)).toBe(1)
		expect(pickActiveCellarId([], 1)).toBeNull()
	})
})
