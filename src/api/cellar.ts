/**
 * SPDX-FileCopyrightText: 2026 cpcMomentum
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { apiDelete, apiGet, apiPatch, apiPost, apiPut } from './client'
import type { Cellar, Compartment, CompartmentWithLevels, Shelf, ShelfKind, Slot } from '@/types/api'

export interface CellarResponse {
	cellar: Cellar
	shelves: Array<{
		shelf: Shelf
		compartments: CompartmentWithLevels[]
	}>
	isShared: boolean
	canManageShares: boolean
}

export interface CellarShare {
	userId: string
	displayName: string
}

/** Entry returned by `GET /api/v1/cellars` (oldest first). */
export interface CellarListEntry {
	id: number
	uuid: string
	name: string
	currency: string
	location: string | null
	createdAt: string
}

export interface LevelConfig {
	columnsFront: number
	columnsBack: number | null
}

export function fetchCellar(): Promise<CellarResponse> {
	return apiGet<CellarResponse>('/cellar')
}

export async function fetchCellars(): Promise<CellarListEntry[]> {
	const data = await apiGet<{ cellars: CellarListEntry[] }>('/cellars')
	return data.cellars
}

export function fetchCellarById(cellarId: number): Promise<CellarResponse> {
	return apiGet<CellarResponse>(`/cellars/${cellarId}`)
}

export function createCellar(name: string, currency: string, location: string | null = null): Promise<Cellar> {
	return apiPost<Cellar>('/cellars', { name, currency, location })
}

export function updateCellar(
	cellarId: number,
	data: { name?: string; currency?: string; location?: string | null },
): Promise<Cellar> {
	return apiPatch<Cellar>(`/cellars/${cellarId}`, data)
}

export function deleteCellar(cellarId: number): Promise<void> {
	return apiDelete<void>(`/cellars/${cellarId}`)
}

export function createShelfInCellar(
	cellarId: number,
	name: string,
	compartmentCount: number,
	levelsConfig: LevelConfig[],
	kind: ShelfKind = 'shelf',
): Promise<Shelf> {
	return apiPost<Shelf>(`/cellars/${cellarId}/shelves`, { name, compartmentCount, levelsConfig, kind })
}

export function listCellarShares(): Promise<CellarShare[]> {
	return apiGet<CellarShare[]>('/cellar/shares')
}

export function addCellarShare(userId: string): Promise<CellarShare> {
	return apiPost<CellarShare>('/cellar/shares', { userId })
}

export function removeCellarShare(userId: string): Promise<void> {
	return apiDelete<void>(`/cellar/shares/${encodeURIComponent(userId)}`)
}

export function createShelf(
	name: string,
	compartmentCount: number,
	levelsConfig: LevelConfig[],
	kind: ShelfKind = 'shelf',
): Promise<Shelf> {
	return apiPost<Shelf>('/cellar/shelves', { name, compartmentCount, levelsConfig, kind })
}

/**
 * Schreibt die Regal-Reihenfolge eines Kellers neu.
 *
 * Erwartet die vollständige Zielreihenfolge, nicht das verschobene Regal:
 * Der Server nummeriert daraus in einer Transaktion durch. Einzelne PATCHes
 * würden Zwischenzustände mit doppelten sort_order-Werten hinterlassen.
 */
export function reorderShelves(cellarId: number, shelfIds: number[]): Promise<Shelf[]> {
	return apiPut<Shelf[]>(`/cellar/${cellarId}/shelves/order`, { shelfIds })
}

export function updateShelf(shelfId: number, data: { name?: string; kind?: ShelfKind }): Promise<Shelf> {
	return apiPatch<Shelf>(`/cellar/shelves/${shelfId}`, data)
}

export function destroyShelf(shelfId: number): Promise<{ movedToParkzone: number }> {
	return apiDelete<{ movedToParkzone: number }>(`/cellar/shelves/${shelfId}`)
}

export function fetchSlots(compartmentId: number): Promise<Slot[]> {
	return apiGet<Slot[]>(`/compartments/${compartmentId}/slots`)
}

export function reconfigureCompartment(
	compartmentId: number,
	levelsConfig: LevelConfig[],
): Promise<{ movedToParkzone: number }> {
	return apiPatch<{ movedToParkzone: number }>(`/compartments/${compartmentId}/reconfigure`, { levelsConfig })
}

export function addCompartment(
	shelfId: number,
	levelsConfig: LevelConfig[],
	label?: string,
): Promise<Compartment> {
	return apiPost<Compartment>(`/cellar/shelves/${shelfId}/compartments`, { levelsConfig, label })
}

export function updateCompartment(compartmentId: number, label: string): Promise<Compartment> {
	return apiPatch<Compartment>(`/compartments/${compartmentId}`, { label })
}

export function destroyCompartment(compartmentId: number): Promise<{ movedToParkzone: number }> {
	return apiDelete<{ movedToParkzone: number }>(`/compartments/${compartmentId}`)
}
