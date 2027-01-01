/*!
 * MigrationObject::nextStep: the wizard leaves step 1 only with a selection,
 * step 2 only with a target register and schema, and never moves on from the
 * mapping step or the report.
 *
 * @spec exclude Unit spec of client-side wizard navigation.
 * @license EUPL-1.2
 * @copyright 2026 Conduction B.V.
 */

import MigrationObject from './MigrationObject.vue'

jest.mock('../../store/store.js', () => ({
	navigationStore: {},
	objectStore: {},
	registerStore: {},
	schemaStore: {},
}))
jest.mock('./selectedObjectsDialog.js', () => ({
	__esModule: true,
	default: {},
	refreshObjectLists: jest.fn(),
}))
jest.mock('@nextcloud/l10n', () => ({ translate: (app, s) => s, t: (app, s) => s }))
jest.mock('@nextcloud/vue', () => ({}))
jest.mock('../../components/shared/SelectedObjectsList.vue', () => ({}))

/**
 * Run nextStep on a bare context and return the step it leaves.
 *
 * @param {object} state The wizard state
 * @return {number} The step after "next"
 */
function next(state) {
	const ctx = {
		selectedObjects: [],
		targetRegister: null,
		targetSchema: null,
		...state,
	}
	MigrationObject.methods.nextStep.call(ctx)
	return ctx.step
}

describe('MigrationObject::nextStep', () => {
	it.each([
		['step 1 without a selection stays', { step: 1 }, 1],
		[
			'step 1 with a selection moves on',
			{ step: 1, selectedObjects: [{ id: 'a' }] },
			2,
		],
		[
			'step 2 without a target stays',
			{ step: 2, selectedObjects: [{ id: 'a' }] },
			2,
		],
		[
			'step 2 with only a register stays',
			{ step: 2, targetRegister: { id: 3 } },
			2,
		],
		['step 2 with only a schema stays', { step: 2, targetSchema: { id: 4 } }, 2],
		[
			'step 2 with register and schema moves on',
			{ step: 2, targetRegister: { id: 3 }, targetSchema: { id: 4 } },
			3,
		],
		[
			'step 3 stays',
			{
				step: 3,
				selectedObjects: [{ id: 'a' }],
				targetRegister: { id: 3 },
				targetSchema: { id: 4 },
			},
			3,
		],
		[
			'step 4 stays',
			{
				step: 4,
				selectedObjects: [{ id: 'a' }],
				targetRegister: { id: 3 },
				targetSchema: { id: 4 },
			},
			4,
		],
	])('%s', (_name, state, expected) => {
		expect(next(state)).toBe(expected)
	})
})
