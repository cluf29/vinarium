/**
 * SPDX-FileCopyrightText: 2026 cpcMomentum
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

/** Label used in the cellar selector: name, optional location, currency. */
export function formatCellarLabel(cellar: { name: string; location?: string | null; currency: string }): string {
	const parts = [cellar.name]
	if (cellar.location) parts.push(cellar.location)
	return `${parts.join(' — ')} (${cellar.currency})`
}
