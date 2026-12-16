/**
 * Usage against quota for the organisations page: the quota column's share
 * and the usage panel's "X of Y" lines.
 *
 * The organisation list serves the configured quotas but only the member and
 * group counts of the usage; records and storage are measured by
 * GET /api/organisations/{uuid}. A share is only claimed for a quota whose
 * usage was measured, never guessed.
 *
 * @spec openspec/specs/organisation-quota/spec.md
 * @license EUPL-1.2
 * @copyright 2026 Conduction B.V.
 */

import { getCanonicalLocale } from '@nextcloud/l10n'
import { generateUrl } from '@nextcloud/router'

/**
 * The quota kinds the page shows, in panel order. Requests are left out: their
 * quota is per day while the measured count is this hour's.
 */
export const USAGE_KINDS = ['objects', 'storage', 'users']

/**
 * Whether a value is a positive limit (0 and null mean unlimited).
 *
 * @param {number|null|undefined} value The quota value
 * @return {boolean} True for a limit
 */
function isLimit(value) {
	return typeof value === 'number' && value > 0
}

/**
 * The share of one quota that is used, null when it has no limit or no
 * measured usage.
 *
 * @param {object} organisation The organisation with quota and usage
 * @param {string} kind One of USAGE_KINDS
 * @return {number|null} The share, 0 to 1 or more
 */
export function usageShare(organisation, kind) {
	const limit = organisation?.quota?.[kind]
	const used = organisation?.usage?.[kind]
	if (!isLimit(limit) || typeof used !== 'number') {
		return null
	}
	return used / limit
}

/**
 * The highest share used over every quota that has a limit and a measured
 * usage, as a whole percentage; null when there is none.
 *
 * @param {object} organisation The organisation with quota and usage
 * @return {number|null} The percentage
 */
export function quotaPercent(organisation) {
	const shares = USAGE_KINDS.map((kind) => usageShare(organisation, kind)).filter(
		(share) => share !== null,
	)
	if (shares.length === 0) {
		return null
	}
	return Math.round(Math.max(...shares) * 100)
}

/**
 * Whether the organisation has a quota that only a measurement can fill in
 * (records or storage), so the page reads its measured usage.
 *
 * @param {object} organisation The organisation
 * @return {boolean} True when a measurement is needed
 */
export function needsMeasuredUsage(organisation) {
	return (
		isLimit(organisation?.quota?.objects)
		|| isLimit(organisation?.quota?.storage)
	)
}

/**
 * The lines of the usage panel: one per quota with a limit, with the used
 * amount when it was measured.
 *
 * @param {object} organisation The organisation with quota and usage
 * @return {Array<{kind: string, used: number|null, limit: number, share: number|null}>} The lines
 */
export function usageLines(organisation) {
	return USAGE_KINDS.filter((kind) => isLimit(organisation?.quota?.[kind])).map(
		(kind) => {
			const used = organisation?.usage?.[kind]
			return {
				kind,
				used: typeof used === 'number' ? used : null,
				limit: organisation.quota[kind],
				share: usageShare(organisation, kind),
			}
		},
	)
}

/**
 * Read the measured usage of one organisation.
 *
 * @param {string} uuid The organisation uuid
 * @param {typeof fetch} [fetcher] The fetch implementation
 * @return {Promise<object|null>} The usage block, null when it could not be read
 */
export async function fetchMeasuredUsage(uuid, fetcher = fetch) {
	try {
		const response = await fetcher(
			generateUrl(
				`/apps/openregister/api/organisations/${encodeURIComponent(uuid)}`,
			),
			{
				method: 'GET',
				headers: { Accept: 'application/json' },
			},
		)
		if (!response.ok) {
			return null
		}
		const data = await response.json()
		return data?.organisation?.usage ?? null
	} catch {
		return null
	}
}

/** The binary units storage is shown in, smallest first. */
const STORAGE_UNITS = ['B', 'KB', 'MB', 'GB', 'TB']

/**
 * A byte count scaled to the largest binary unit it reaches, at most TB.
 *
 * @param {number} value The amount in bytes
 * @return {{amount: number, unit: number}} The scaled amount and the index of its unit
 */
function scaleToStorageUnit(value) {
	let amount = Number(value)
	let unit = 0
	while (amount >= 1024 && unit < STORAGE_UNITS.length - 1) {
		amount /= 1024
		unit++
	}
	return { amount, unit }
}

/**
 * A storage amount in binary units, with one decimal below 10 of any unit above bytes.
 *
 * @param {number} value The amount in bytes
 * @param {string} locale The reader's locale
 * @return {string} The amount
 */
function formatStorageAmount(value, locale) {
	const { amount, unit } = scaleToStorageUnit(value)
	const digits = amount < 10 && unit > 0 ? 1 : 0
	return `${amount.toLocaleString(locale, { maximumFractionDigits: digits })} ${STORAGE_UNITS[unit]}`
}

/**
 * An amount of one quota kind as shown on the page: storage in binary units
 * (GB = 1024 MB, as the edit dialog enters it), every other kind as a whole number in the reader's locale.
 *
 * @param {string} kind One of USAGE_KINDS
 * @param {number} value The amount
 * @return {string} The amount
 */
export function formatUsageAmount(kind, value) {
	const locale = getCanonicalLocale()
	if (kind === 'storage') {
		return formatStorageAmount(value, locale)
	}
	return Number(value).toLocaleString(locale)
}
