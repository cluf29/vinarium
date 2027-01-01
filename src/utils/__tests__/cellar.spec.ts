/**
 * SPDX-FileCopyrightText: 2026 cpcMomentum
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { describe, expect, it } from 'vitest'
import { formatCellarLabel } from '@/utils/cellar'

describe('formatCellarLabel', () => {
	it('zeigt Name, Localisation und Währung', () => {
		expect(formatCellarLabel({ name: 'Venthône', location: 'Venthône', currency: 'CHF' }))
			.toBe('Venthône — Venthône (CHF)')
	})

	it('lässt die Localisation weg, wenn sie leer ist', () => {
		expect(formatCellarLabel({ name: 'Ma cave', location: null, currency: 'EUR' }))
			.toBe('Ma cave (EUR)')
		expect(formatCellarLabel({ name: 'Ma cave', location: '', currency: 'EUR' }))
			.toBe('Ma cave (EUR)')
	})
})
