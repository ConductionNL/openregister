/*!
 * A connected item's card names its kind as its create section does: dossiq
 * offers its case dialog as "Zaak", so the card reads ZAAK and the lines that
 * name the item say "zaak", where they read the stored schema title "Case"
 * (Zuiddrecht movie, Lars's Mail panel).
 *
 * @spec openspec/specs/mail-sidebar/spec.md
 * @license EUPL-1.2
 * @copyright 2026 Conduction B.V.
 */

import ObjectsTab from './ObjectsTab.vue'
import { subjectLineText } from '../composables/useSubjectLine.js'

jest.mock('@nextcloud/axios', () => ({
	__esModule: true,
	default: { get: jest.fn(), delete: jest.fn(), post: jest.fn() },
}))
jest.mock('@nextcloud/dialogs', () => ({
	showError: jest.fn(),
	showSuccess: jest.fn(),
}))
jest.mock('@nextcloud/l10n', () => ({
	translate: (app, text, vars = {}) =>
		text.replace(/\{(\w+)\}/g, (all, key) => vars[key] ?? all),
	translatePlural: (app, one, many, count) =>
		(count === 1 ? one : many).replace('%n', count),
}))
jest.mock('@nextcloud/router', () => ({ generateUrl: (path) => path }))
jest.mock('@nextcloud/vue', () => ({}))
jest.mock('vue-material-design-icons/Close.vue', () => ({}))
jest.mock('../../dialogs/mail/RemoveConnectionDialog.vue', () => ({}))
jest.mock('../icons.js', () => ({ schemaIconComponent: jest.fn() }))

/**
 * A tab context with the tab's methods bound to it.
 *
 * @param {object} state Extra state
 * @return {object} The context
 */
function tab(state = {}) {
	const emitted = []
	const ctx = {
		...ObjectsTab.data.call({}),
		kindNames: {},
		emitted,
		$emit: (...args) => emitted.push(args),
		...state,
	}
	for (const [name, method] of Object.entries(ObjectsTab.methods)) {
		ctx[name] = method.bind(ctx)
	}
	return ctx
}

const CASE = {
	uuid: 'c1',
	schema: 'Case',
	schemaId: 49,
	register: 27,
	identifier: '2026-4871',
}

describe('ObjectsTab kind of a connected item', () => {
	it('reads the section name for the schema, else the stored title', () => {
		expect(tab({ kindNames: { 49: 'Zaak' } }).kindOf(CASE)).toBe('Zaak')
		expect(tab({ kindNames: { 50: 'Zaak' } }).kindOf(CASE)).toBe('Case')
		expect(tab({ kindNames: { 49: ' ' } }).kindOf(CASE)).toBe('Case')
		expect(tab().kindOf({ uuid: 'x' })).toBe('')
	})

	it('hands the items on with their kind, and again when the names arrive', () => {
		const ctx = tab({ objects: [CASE, { uuid: 'bare' }] })
		expect(ctx.namedObjects()).toEqual([
			{ ...CASE, kind: 'Case' },
			{ uuid: 'bare' },
		])
		ctx.kindNames = { 49: 'Zaak' }
		ObjectsTab.watch.kindNames.call(ctx)
		expect(ctx.emitted).toEqual([
			['objects', [{ ...CASE, kind: 'Zaak' }, { uuid: 'bare' }]],
		])
	})

	it('names the kind in the line under the subject', () => {
		expect(
			subjectLineText({
				messages: 1,
				mailbox: 'Postvak in',
				connected: [{ ...CASE, kind: 'Zaak' }],
			}),
		).toBe('1 message · Postvak in · connected to zaak #2026-4871')
	})
})
