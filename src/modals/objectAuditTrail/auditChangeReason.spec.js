/**
 * The reason of an audit row is read from `changed._reason` and kept out of the field changes.
 *
 * @license EUPL-1.2
 * @copyright 2026 Conduction B.V.
 */
import { changeReasonOf, fieldChangesOf } from './auditChangeReason.js'

describe('changeReasonOf', () => {
	it('reads the reason from changed._reason', () => {
		expect(changeReasonOf({ changed: { _reason: 'Typo', title: { old: 'a', new: 'b' } } })).toBe('Typo')
	})

	it('answers null for a row without a usable reason', () => {
		expect(changeReasonOf({ changed: { title: { old: 'a', new: 'b' } } })).toBeNull()
		expect(changeReasonOf({ changed: { _reason: '   ' } })).toBeNull()
		expect(changeReasonOf({ changed: { _reason: 42 } })).toBeNull()
		expect(changeReasonOf(null)).toBeNull()
	})
})

describe('fieldChangesOf', () => {
	it('keeps every field change and drops the reason', () => {
		const row = { changed: { _reason: 'Typo', title: { old: 'a', new: 'b' }, status: { old: 'x', new: 'y' } } }

		expect(fieldChangesOf(row)).toEqual({ title: { old: 'a', new: 'b' }, status: { old: 'x', new: 'y' } })
	})

	it('answers an empty map for a row without changes', () => {
		expect(fieldChangesOf({})).toEqual({})
		expect(fieldChangesOf({ changed: [] })).toEqual({})
		expect(fieldChangesOf(undefined)).toEqual({})
	})
})
