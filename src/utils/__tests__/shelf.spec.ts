/**
 * SPDX-FileCopyrightText: 2026 cpcMomentum
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import type { Level } from '@/types/api'
import {
	defaultShelfName,
	formatShelfDimensions,
	formatShelfPlaces,
	normalizeShelfKind,
	shelfDimensions,
	shelfKindLabel,
} from '@/utils/shelf'

function interpolate(text: string, vars?: Record<string, unknown>): string {
	if (!vars) return text
	return text.replace(/\{(\w+)\}/g, (_, key: string) => String(vars[key] ?? `{${key}}`))
}

describe('shelf utils', () => {
	beforeEach(() => {
		vi.stubGlobal('OC', {
			L10N: {
				translate: (_app: string, text: string, vars?: Record<string, unknown>) => interpolate(text, vars),
				translatePlural: (
					_app: string,
					singular: string,
					plural: string,
					count: number,
					vars?: Record<string, unknown>,
				) => interpolate(count === 1 ? singular : plural, vars),
			},
		})
	})

	afterEach(() => {
		vi.unstubAllGlobals()
	})

	it('normalise les types inconnus vers shelf', () => {
		expect(normalizeShelfKind('fridge')).toBe('fridge')
		expect(normalizeShelfKind('other')).toBe('other')
		expect(normalizeShelfKind('shelf')).toBe('shelf')
		expect(normalizeShelfKind('garage')).toBe('shelf')
		expect(normalizeShelfKind(null)).toBe('shelf')
	})

	it('traduit les libellés de type et les noms par défaut', () => {
		expect(shelfKindLabel('fridge')).toBe('Kühlschrank')
		expect(shelfKindLabel('shelf')).toBe('Regal')
		expect(shelfKindLabel('other')).toBe('Sonstiges')
		expect(defaultShelfName('fridge', [])).toBe('Kühlschrank 1')
		expect(defaultShelfName('shelf', [])).toBe('Regal 1')
		expect(defaultShelfName('other', [])).toBe('Sonstiges 1')
	})

	it('numérote par type dans la cave', () => {
		const existing = [
			{ name: 'Kühlschrank 1', kind: 'fridge' },
			{ name: 'Kühlschrank 3', kind: 'fridge' },
			{ name: 'Regal 1', kind: 'shelf' },
			{ name: 'Autre', kind: 'other' },
		]
		expect(defaultShelfName('fridge', existing)).toBe('Kühlschrank 4')
		expect(defaultShelfName('shelf', existing)).toBe('Regal 2')
		expect(defaultShelfName('other', existing)).toBe('Sonstiges 2')
	})

	it('calcule les dimensions et le total des places', () => {
		const level = (columnsFront: number, columnsBack: number | null): Level => ({
			id: 1, compartmentId: 1, levelNumber: 0, columnsFront, columnsBack, sortOrder: 0,
		})
		const dims = shelfDimensions({
			compartments: [
				{ levels: [level(6, 6), level(6, 6)] },
				{ levels: [level(6, 6), level(6, 6)] },
			],
		})
		expect(dims).toEqual({ levels: 2, bottlesPerLevel: 12, places: 48 })
		expect(formatShelfDimensions(dims)).toBe('2 × 12')
		expect(formatShelfPlaces(1)).toBe('1 Platz')
		expect(formatShelfPlaces(48)).toBe('48 Plätze')
	})
})
