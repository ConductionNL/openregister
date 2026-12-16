/**
 * The registered source types a type list appends (newTypeOptions).
 *
 * @spec openspec/changes/app-harvest-fetchers-and-flow-node/specs/data-sync-harvesting/spec.md
 */
import { newTypeOptions } from './sourceForm.js'

describe('newTypeOptions', () => {
	it('labels each registered type by its display name, else its type', () => {
		expect(
			newTypeOptions(
				[{ type: 'a.one', displayName: 'One' }, { type: 'a.two' }],
				['internal'],
			),
		).toEqual([
			{ label: 'One', id: 'a.one' },
			{ label: 'a.two', id: 'a.two' },
		])
	})

	it('skips known types, repeats and entries without a type', () => {
		expect(
			newTypeOptions(
				[
					{ type: 'internal', displayName: 'Again' },
					{ type: 'a.one', displayName: 'One' },
					{ type: 'a.one', displayName: 'One again' },
					null,
					{ displayName: 'No type' },
				],
				['internal'],
			),
		).toEqual([{ label: 'One', id: 'a.one' }])
	})

	it('appends nothing for an empty list', () => {
		expect(newTypeOptions([], [])).toEqual([])
	})
})
