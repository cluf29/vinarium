/**
 * SPDX-FileCopyrightText: 2026 cpcMomentum
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { COMMON_CURRENCIES } from '@/types/api'

/** Common currency codes plus any additional currency already in use. */
export function currencyChoices(...extra: Array<string | null | undefined>): string[] {
	const choices = [...COMMON_CURRENCIES]
	for (const code of extra) {
		if (code && !choices.includes(code)) {
			choices.push(code)
		}
	}
	return choices
}
