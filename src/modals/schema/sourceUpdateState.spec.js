/*!
 * The "Update from source" logic: diff rows with breaking marks, when apply
 * is allowed, the confirmed conflicts, and the Source panel state.
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-008
 * @license EUPL-1.2
 * @copyright 2026 Conduction B.V.
 */

import {
	breakingProperty,
	canApplyUpdate,
	diffRows,
	relinkBody,
	relinkTarget,
	resolvedConflicts,
	sourceState,
} from './sourceUpdateState.js'

const preview = {
	classification: 'breaking',
	diff: {
		added: ['email'],
		removed: ['fax'],
		changed: [],
		keptLocal: ['name'],
		conflicts: ['phone'],
		excluded: ['note'],
	},
	breaking: [
		{ kind: 'removed', property: 'fax' },
		{ kind: 'type_changed', path: 'properties.phone.type' },
	],
}

describe('diffRows', () => {
	it('lists conflicts first and marks breaking rows', () => {
		const rows = diffRows(preview)
		expect(rows.map((row) => `${row.change}:${row.property}`)).toEqual([
			'conflicts:phone',
			'removed:fax',
			'added:email',
			'keptLocal:name',
			'excluded:note',
		])
		expect(
			rows.filter((row) => row.breaking).map((row) => row.property),
		).toEqual(['phone', 'fax'])
		expect(diffRows(null)).toEqual([])
	})

	it('reads the property of a breaking change from its path', () => {
		expect(breakingProperty({ path: 'properties.phone.type' })).toBe('phone')
		expect(breakingProperty({ field: 'x' })).toBe('x')
		expect(breakingProperty(null)).toBe('')
	})
})

describe('canApplyUpdate', () => {
	const choice = (decisions, acknowledged, relinking = false) => ({
		decisions,
		acknowledged,
		relinking,
	})

	it('needs every conflict taken from upstream and a breaking update acknowledged', () => {
		expect(canApplyUpdate(preview, choice({}, true))).toBe(false)
		expect(canApplyUpdate(preview, choice({ phone: 'local' }, true))).toBe(false)
		expect(canApplyUpdate(preview, choice({ phone: 'upstream' }, false))).toBe(
			false,
		)
		expect(canApplyUpdate(preview, choice({ phone: 'upstream' }, true))).toBe(
			true,
		)
	})

	it('lets a relink apply without a change, but not without a preview', () => {
		const unchanged = { classification: 'safe', diff: {} }
		expect(canApplyUpdate(unchanged, choice({}, false, true))).toBe(true)
		expect(canApplyUpdate(null, choice({}, false, true))).toBe(false)
		expect(canApplyUpdate(preview, choice({}, true, true))).toBe(false)
	})

	it('has nothing to apply without a change', () => {
		expect(canApplyUpdate(null, choice({}, true))).toBe(false)
		expect(
			canApplyUpdate({ classification: 'safe', diff: {} }, choice({}, false)),
		).toBe(false)
		expect(
			canApplyUpdate(
				{ classification: 'safe', diff: { added: ['a'] } },
				choice({}, false),
			),
		).toBe(true)
		expect(
			canApplyUpdate({ classification: 'safe', diff: { added: ['a'] } }),
		).toBe(true)
	})

	it('sends the conflicts taken from upstream', () => {
		expect(resolvedConflicts({ phone: 'upstream', fax: 'local' })).toEqual([
			'phone',
		])
		expect(resolvedConflicts(undefined)).toEqual([])
	})
})

describe('sourceState', () => {
	it('reads the last check', () => {
		expect(sourceState(undefined)).toBe('none')
		expect(sourceState({ dialect: 'ggm' })).toBe('none')
		expect(sourceState({ provider: 'don' })).toBe('unchecked')
		expect(sourceState({ provider: 'don', lastCheck: { at: 't' } })).toBe(
			'up-to-date',
		)
		expect(
			sourceState({
				provider: 'don',
				lastCheck: { at: 't', updateAvailable: true },
			}),
		).toBe('update-available')
		expect(
			sourceState({
				provider: 'don',
				lastCheck: { at: 't', error: 'provider_unreachable' },
			}),
		).toBe('error')
		expect(
			sourceState({
				provider: 'don',
				lastCheck: { error: 'reference_not_found', updateAvailable: true },
			}),
		).toBe('not-found')
	})
})

describe('relink', () => {
	it('hands the wizard the schema and its provider', () => {
		expect(
			relinkTarget({
				id: 4,
				configuration: { importSource: { provider: 'ggm' } },
			}),
		).toEqual({ id: 4, provider: 'ggm' })
		expect(relinkTarget({ id: 4, configuration: {} })).toBeNull()
		expect(
			relinkTarget({ configuration: { importSource: { provider: 'ggm' } } }),
		).toBeNull()
	})

	it('adds the picked reference to the reimport body only when there is one', () => {
		expect(relinkBody('v3.0.0/Kern#Ingeschrevenpersoon')).toEqual({
			relink: 'v3.0.0/Kern#Ingeschrevenpersoon',
		})
		expect(relinkBody(null)).toEqual({})
		expect(relinkBody('')).toEqual({})
	})
})
