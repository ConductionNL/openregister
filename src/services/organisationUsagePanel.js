/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The text of an organisation's usage panel: its quota lines, its lifecycle
 * line and the labels and messages of its lifecycle actions, which the
 * organisation detail page's usage panel shows.
 *
 * @spec openspec/changes/declarative-pages-own-gap-1/specs/openregister-app-manifest/spec.md
 */

import { getCanonicalLocale, translate as t } from '@nextcloud/l10n'
import { formatUsageAmount, usageLines } from './organisationUsage.js'

/**
 * The panel's quota lines: one per quota with a limit, "used of limit" or
 * "Not measured".
 *
 * @param {object|null} organisation The organisation with quota and usage
 * @return {Array<{kind: string, label: string, text: string}>} The lines
 * @spec openspec/changes/declarative-pages-own-gap-1/specs/openregister-app-manifest/spec.md#requirement-the-objects-and-organisations-pages-are-declared-index-pages
 */
export function usagePanelRows(organisation) {
	const labels = {
		objects: t('openregister', 'Records'),
		storage: t('openregister', 'Storage'),
		users: t('openregister', 'Members'),
	}
	return usageLines(organisation).map((line) => ({
		kind: line.kind,
		label: labels[line.kind],
		text: line.used === null
			? t('openregister', 'Not measured')
			: t('openregister', '{used} of {limit}', {
				used: formatUsageAmount(line.kind, line.used),
				limit: formatUsageAmount(line.kind, line.limit),
			}),
	}))
}

/** Per lifecycle status: the field that holds since when, and the line that says it. */
const LIFECYCLE_LINES = {
	suspended: ['suspendedAt', (date) => t('openregister', 'Suspended since {date}, API blocked', { date })],
	deprovisioning: ['deprovisionedAt', (date) => t('openregister', 'Being removed since {date}', { date })],
	retained: ['retainedAt', (date) => t('openregister', 'Retained since {date}', { date })],
}

/**
 * The line that says since when an organisation is suspended, being removed
 * or retained; empty for an active one or without the date.
 *
 * @param {object|null} organisation The organisation
 * @param {string} [locale] The locale to write the date in
 * @return {string} The line
 * @spec openspec/changes/declarative-pages-own-gap-1/specs/openregister-app-manifest/spec.md#requirement-the-objects-and-organisations-pages-are-declared-index-pages
 */
export function lifecycleLine(organisation, locale = getCanonicalLocale()) {
	const line = LIFECYCLE_LINES[organisation?.status] ?? null
	const since = line ? organisation[line[0]] : null
	if (!since) {
		return ''
	}
	return line[1](new Date(since).toLocaleDateString(locale, { day: 'numeric', month: 'short' }))
}

/**
 * The button label of a lifecycle action.
 *
 * @param {string} action suspend, activate or deprovision
 * @return {string} The label, the action itself when unknown
 * @spec openspec/changes/declarative-pages-own-gap-1/specs/openregister-app-manifest/spec.md#requirement-the-objects-and-organisations-pages-are-declared-index-pages
 */
export function lifecycleActionLabel(action) {
	return {
		suspend: t('openregister', 'Suspend'),
		activate: t('openregister', 'Reactivate'),
		deprovision: t('openregister', 'Remove organisation'),
	}[action] ?? action
}

/**
 * The success message of a lifecycle action.
 *
 * @param {{action: string, name: string}} args The action and the organisation name
 * @return {string} The message, empty for an unknown action
 * @spec openspec/changes/declarative-pages-own-gap-1/specs/openregister-app-manifest/spec.md#requirement-the-objects-and-organisations-pages-are-declared-index-pages
 */
export function lifecycleDoneMessage({ action, name }) {
	const messages = {
		suspend: () => t('openregister', '{organisation} is suspended', { organisation: name }),
		activate: () => t('openregister', '{organisation} is active again', { organisation: name }),
		deprovision: () => t('openregister', '{organisation} is being removed', { organisation: name }),
	}
	return messages[action]?.() ?? ''
}
