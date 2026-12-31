/**
 * SPDX-FileCopyrightText: 2026 cpcMomentum
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { apiGet } from './client'
import type { BarcodeLookupResult } from '@/types/api'

/** Explicit online lookup of a barcode on Open Food Facts (server-side). */
export const lookupBarcode = (code: string): Promise<BarcodeLookupResult> =>
	apiGet<BarcodeLookupResult>(`/barcode/lookup?code=${encodeURIComponent(code)}`)
