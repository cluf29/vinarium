/**
 * SPDX-FileCopyrightText: 2026 cpcMomentum
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { computed, ref } from 'vue'
import { defineStore } from 'pinia'
import { fetchCellars, type CellarListEntry } from '@/api/cellar'

export const ACTIVE_CELLAR_STORAGE_KEY = 'vinarium.activeCellarId'
const DEFAULT_CURRENCY = 'EUR'

function readStoredCellarId(): number | null {
	try {
		const raw = localStorage.getItem(ACTIVE_CELLAR_STORAGE_KEY)
		if (raw === null) return null
		const parsed = Number(raw)
		return Number.isInteger(parsed) && parsed > 0 ? parsed : null
	} catch {
		return null
	}
}

function storeCellarId(id: number | null): void {
	try {
		if (id === null) {
			localStorage.removeItem(ACTIVE_CELLAR_STORAGE_KEY)
		} else {
			localStorage.setItem(ACTIVE_CELLAR_STORAGE_KEY, String(id))
		}
	} catch {
		// private mode / storage disabled: selection stays in memory only
	}
}

/** Keeps the remembered cellar when it still exists, otherwise falls back to the oldest. */
export function pickActiveCellarId(cellars: CellarListEntry[], stored: number | null): number | null {
	if (stored !== null && cellars.some(c => c.id === stored)) return stored
	return cellars[0]?.id ?? null
}

export const useCellarStore = defineStore('cellar', () => {
	const cellars = ref<CellarListEntry[]>([])
	const activeCellarId = ref<number | null>(null)
	const loaded = ref(false)

	const activeCellar = computed(() => cellars.value.find(c => c.id === activeCellarId.value) ?? null)
	const activeCurrency = computed(() => activeCellar.value?.currency || DEFAULT_CURRENCY)

	async function loadCellars(): Promise<void> {
		cellars.value = await fetchCellars()
		activeCellarId.value = pickActiveCellarId(cellars.value, readStoredCellarId())
		storeCellarId(activeCellarId.value)
		loaded.value = true
	}

	async function ensureLoaded(): Promise<void> {
		if (!loaded.value) await loadCellars()
	}

	function selectCellar(id: number): void {
		if (!cellars.value.some(c => c.id === id)) return
		activeCellarId.value = id
		storeCellarId(id)
	}

	function reset(): void {
		cellars.value = []
		activeCellarId.value = null
		loaded.value = false
	}

	return {
		cellars,
		activeCellarId,
		loaded,
		activeCellar,
		activeCurrency,
		loadCellars,
		ensureLoaded,
		selectCellar,
		reset,
	}
})
