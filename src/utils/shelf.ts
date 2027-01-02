/**
 * SPDX-FileCopyrightText: 2026 cpcMomentum
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { translate as t, translatePlural as n } from '@nextcloud/l10n'
import type { Level, ShelfKind } from '@/types/api'

export const SHELF_KINDS: readonly ShelfKind[] = ['fridge', 'shelf', 'other']

export function normalizeShelfKind(value: string | null | undefined): ShelfKind {
	return value === 'fridge' || value === 'other' ? value : 'shelf'
}

export function shelfKindLabel(kind: string | null | undefined): string {
	switch (normalizeShelfKind(kind)) {
	case 'fridge':
		return t('vinarium_app', 'Kühlschrank')
	case 'other':
		return t('vinarium_app', 'Sonstiges')
	case 'shelf':
	default:
		return t('vinarium_app', 'Regal')
	}
}

export interface ShelfNameLike {
	name: string
	kind?: string | null
}

/** Next default name for a kind: highest trailing number of that kind + 1. */
export function defaultShelfName(kind: ShelfKind, existing: ShelfNameLike[]): string {
	const sameKind = existing.filter(s => normalizeShelfKind(s.kind) === kind)
	let max = 0
	for (const shelf of sameKind) {
		const match = /(\d+)\s*$/u.exec(shelf.name.trim())
		if (match) max = Math.max(max, parseInt(match[1], 10))
	}
	const next = max > 0 ? max + 1 : sameKind.length + 1
	return `${shelfKindLabel(kind)} ${next}`
}

export interface ShelfDimensions {
	levels: number
	bottlesPerLevel: number
	places: number
}

export function shelfDimensions(shelf: { compartments: Array<{ levels: Level[] }> }): ShelfDimensions {
	let levels = 0
	let bottlesPerLevel = 0
	let places = 0
	for (const comp of shelf.compartments) {
		levels = Math.max(levels, comp.levels.length)
		for (const level of comp.levels) {
			const row = level.columnsFront + (level.columnsBack ?? 0)
			bottlesPerLevel = Math.max(bottlesPerLevel, row)
			places += row
		}
	}
	return { levels, bottlesPerLevel, places }
}

/** Short "6 × 6" label (levels × bottles per level). */
export function formatShelfDimensions(dims: ShelfDimensions): string {
	return `${dims.levels} × ${dims.bottlesPerLevel}`
}

export function formatShelfPlaces(places: number): string {
	return n('vinarium_app', '{n} Platz', '{n} Plätze', places, { n: places })
}
