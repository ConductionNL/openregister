/*!
 * The AVG dialogs' own logic: the denial composer's ground lookup, template
 * reference and submit outcomes, and the processing-activity form's defaults,
 * options and category text fields.
 *
 * @spec exclude Unit coverage of client-side AVG dialog logic.
 * @license EUPL-1.2
 * @copyright 2026 Conduction B.V.
 */

import { emit } from '@nextcloud/event-bus'
import DenialComposerDialog from './DenialComposerDialog.vue'
import EditActivityDialog from './EditActivityDialog.vue'
import RedactionDialog from './RedactionDialog.vue'
import { resolveGroundOptions, resolveTemplateRef } from '../../store/modules/avg.js'
import { avgStore } from '../../store/store.js'

jest.mock('@nextcloud/vue', () => ({}))
jest.mock('./AvgFormFooter.vue', () => ({}))
jest.mock('@nextcloud/l10n', () => ({ translate: (app, text) => text }))
jest.mock('../../store/modules/avg.js', () => ({
	LEGAL_BASIS_VOCABULARY: ['public_task', 'legal_obligation'],
	STATUS_VOCABULARY: ['concept', 'active'],
	resolveGroundOptions: jest.fn(),
	resolveTemplateRef: jest.fn(),
}))
jest.mock('../../store/store.js', () => ({ avgStore: {} }))
jest.mock('@nextcloud/event-bus', () => ({ emit: jest.fn() }))

/**
 * A component context with its data, methods and computed getters bound.
 *
 * @param {object} component The component options
 * @param {object} props The props
 * @return {object} The context
 */
function context(component, props = {}) {
	const emitted = []
	const ctx = { $emit: (...args) => emitted.push(args), emitted, ...props }
	for (const [name, method] of Object.entries(component.methods)) {
		ctx[name] = method.bind(ctx)
	}
	Object.assign(ctx, component.data.call(ctx))
	for (const [name, def] of Object.entries(component.computed)) {
		const get = typeof def === 'function' ? def : def.get
		Object.defineProperty(ctx, name, {
			get: get.bind(ctx),
			set: def.set ? def.set.bind(ctx) : undefined,
			configurable: true,
		})
	}
	return ctx
}

beforeEach(() => {
	jest.clearAllMocks()
	for (const key of Object.keys(avgStore)) delete avgStore[key]
})

describe('DenialComposerDialog', () => {
	const GROUNDS = [
		{ value: 'art15-4', label: 'Rights of others', citation: 'Art. 15(4)' },
		{ value: 'art12-5', label: 'Manifestly unfounded', citation: 'Art. 12(5)' },
	]

	beforeEach(() => {
		resolveGroundOptions.mockReturnValue(GROUNDS)
	})

	it('starts with no ground, not saving and no error', () => {
		const ctx = context(DenialComposerDialog, { caseId: 'c-1', pack: null })
		expect(ctx).toMatchObject({ ground: '', saving: false, error: null })
	})

	it('offers the grounds of its pack', () => {
		const pack = { id: 'nl' }
		const ctx = context(DenialComposerDialog, { caseId: 'c-1', pack })
		expect(ctx.groundOptions).toBe(GROUNDS)
		expect(resolveGroundOptions).toHaveBeenCalledWith(pack)
	})

	it('finds the selected ground, or none', () => {
		const ctx = context(DenialComposerDialog, { caseId: 'c-1', pack: null })
		expect(ctx.selectedGround).toBeNull()
		ctx.ground = 'art12-5'
		expect(ctx.selectedGround).toBe(GROUNDS[1])
		ctx.ground = 'unknown'
		expect(ctx.selectedGround).toBeNull()
	})

	it('resolves the denial template of its pack', () => {
		resolveTemplateRef.mockReturnValue('tpl-denial')
		const pack = { id: 'nl' }
		const ctx = context(DenialComposerDialog, { caseId: 'c-1', pack })
		expect(ctx.templateRef).toBe('tpl-denial')
		expect(resolveTemplateRef).toHaveBeenCalledWith(pack, 'denial')
	})

	it('does not submit without a ground', async () => {
		avgStore.draftDenial = jest.fn()
		const ctx = context(DenialComposerDialog, { caseId: 'c-1' })
		await ctx.onSubmit()
		expect(avgStore.draftDenial).not.toHaveBeenCalled()
		expect(ctx.saving).toBe(false)
		expect(ctx.emitted).toEqual([])
	})

	it('drafts the denial for the case and ground, then emits drafted', async () => {
		let during
		const ctx = context(DenialComposerDialog, { caseId: 'c-1' })
		avgStore.draftDenial = jest.fn(() => {
			during = ctx.saving
			return Promise.resolve()
		})
		ctx.ground = 'art15-4'
		ctx.error = 'old'
		await ctx.onSubmit()
		expect(avgStore.draftDenial).toHaveBeenCalledWith('c-1', 'art15-4')
		expect(during).toBe(true)
		expect(ctx.emitted).toEqual([['drafted']])
		expect(ctx).toMatchObject({ saving: false, error: null })
	})

	it.each([
		[
			'the store error first',
			'Store says no',
			new Error('Forbidden'),
			'Store says no',
		],
		['the exception message', undefined, new Error('Forbidden'), 'Forbidden'],
		['a fallback', undefined, {}, 'Draft failed'],
	])('shows %s on a refused draft', async (name, storeError, thrown, shown) => {
		if (storeError !== undefined) avgStore.getError = storeError
		avgStore.draftDenial = jest.fn(() => Promise.reject(thrown))
		const ctx = context(DenialComposerDialog, { caseId: 'c-1' })
		ctx.ground = 'art15-4'
		await ctx.onSubmit()
		expect(ctx.error).toBe(shown)
		expect(ctx.saving).toBe(false)
		expect(ctx.emitted).toEqual([])
	})
})

describe('EditActivityDialog form', () => {
	it('seeds a new activity with the Art-30 defaults', () => {
		const ctx = context(EditActivityDialog, { activity: null })
		expect(ctx.form).toEqual({
			name: '',
			code: '',
			description: '',
			purpose: '',
			legalBasis: 'public_task',
			retentionPeriod: '',
			status: 'concept',
			dataSubjectCategories: [],
			personalDataCategories: [],
			technicalMeasures: '',
			organisationalMeasures: '',
		})
		expect(ctx).toMatchObject({ saving: false, error: null })
	})

	it('seeds the form from an existing activity', () => {
		const activity = {
			uuid: 'u-1',
			name: 'Payroll',
			code: 'HR-1',
			legalBasis: 'legal_obligation',
			status: 'active',
			dataSubjectCategories: ['employees'],
		}
		const ctx = context(EditActivityDialog, { activity })
		expect(ctx.form).toMatchObject({
			name: 'Payroll',
			code: 'HR-1',
			description: '',
			legalBasis: 'legal_obligation',
			status: 'active',
			dataSubjectCategories: ['employees'],
			personalDataCategories: [],
		})
	})

	it('falls back to the default for null fields and keeps falsy values that are set', () => {
		const ctx = context(EditActivityDialog, {
			activity: {
				uuid: 'u-2',
				name: null,
				legalBasis: undefined,
				code: '',
				status: 0,
			},
		})
		expect(ctx.form).toMatchObject({
			name: '',
			legalBasis: 'public_task',
			code: '',
			status: 0,
		})
		expect(Object.keys(ctx.form)).not.toContain('uuid')
	})

	it('gives every new form its own category arrays', () => {
		const first = context(EditActivityDialog, { activity: null })
		const second = context(EditActivityDialog, { activity: null })
		first.form.dataSubjectCategories.push('x')
		expect(second.form.dataSubjectCategories).toEqual([])
	})

	it('titles the dialog by whether it edits or creates', () => {
		expect(context(EditActivityDialog, { activity: null }).dialogTitle).toBe(
			'New processing activity',
		)
		expect(
			context(EditActivityDialog, { activity: { uuid: 'u' } }).dialogTitle,
		).toBe('Edit processing activity')
	})

	it('edits the row a record-list action passes when no activity is given', async () => {
		avgStore.updateActivity = jest.fn().mockResolvedValue({})
		avgStore.createActivity = jest.fn()
		const ctx = context(EditActivityDialog, {
			activity: null,
			row: { uuid: 'r-1', name: 'Payroll' },
		})

		expect(ctx.form.name).toBe('Payroll')
		expect(ctx.dialogTitle).toBe('Edit processing activity')
		await ctx.storeActivity()
		expect(avgStore.updateActivity).toHaveBeenCalledWith('r-1', expect.objectContaining({ name: 'Payroll' }))
		expect(avgStore.createActivity).not.toHaveBeenCalled()
	})

	it('prefers the activity prop over the row', () => {
		const ctx = context(EditActivityDialog, {
			activity: { uuid: 'a-1', name: 'From prop' },
			row: { uuid: 'r-1', name: 'From row' },
		})
		expect(ctx.editedActivity().uuid).toBe('a-1')
		expect(ctx.form.name).toBe('From prop')
	})

	it('after a save, asks the page to refresh its lists and closes', async () => {
		avgStore.createActivity = jest.fn().mockResolvedValue({})
		const ctx = context(EditActivityDialog, { activity: null })
		ctx.form.name = 'New'

		await ctx.onSave()

		expect(emit).toHaveBeenCalledWith('cn:page:refresh', {})
		expect(ctx.emitted.map(([name]) => name)).toEqual(['saved', 'close'])
	})

	it('neither refreshes nor closes when the save fails', async () => {
		avgStore.createActivity = jest.fn().mockRejectedValue(new Error('down'))
		const ctx = context(EditActivityDialog, { activity: null })

		await ctx.onSave()

		expect(emit).not.toHaveBeenCalled()
		expect(ctx.emitted).toEqual([])
		expect(ctx.error).toBe('down')
	})

	it('labels the legal bases without underscores and the statuses as they are', () => {
		const ctx = context(EditActivityDialog, { activity: null })
		expect(ctx.legalBasisOptions).toEqual([
			{ value: 'public_task', label: 'public task' },
			{ value: 'legal_obligation', label: 'legal obligation' },
		])
		expect(ctx.statusOptions).toEqual([
			{ value: 'concept', label: 'concept' },
			{ value: 'active', label: 'active' },
		])
	})

	it.each([
		['dataSubjectCategoriesText', 'dataSubjectCategories'],
		['personalDataCategoriesText', 'personalDataCategories'],
	])('%s joins the list into lines and splits lines back', (text, field) => {
		const ctx = context(EditActivityDialog, { activity: null })
		ctx.form[field] = ['a', 'b']
		expect(ctx[text]).toBe('a\nb')
		ctx[text] = ' one \n\n two\n  \n'
		expect(ctx.form[field]).toEqual(['one', 'two'])
		ctx[text] = null
		expect(ctx.form[field]).toEqual([])
		ctx.form[field] = 'not a list'
		expect(ctx[text]).toBe('')
	})
})

describe('RedactionDialog', () => {
	it('opens with an empty form, idle and without an error, and refuses to submit it', async () => {
		avgStore.applyRedaction = jest.fn()
		const ctx = context(RedactionDialog, { caseId: 'case-1' })

		expect(ctx.form).toEqual({ field: '', after: '', ground: '' })
		expect(ctx.saving).toBe(false)
		expect(ctx.error).toBeNull()

		await ctx.onSubmit()
		expect(avgStore.applyRedaction).not.toHaveBeenCalled()
		expect(ctx.emitted).toEqual([])
	})

	it('submits exactly the field, the replacement and the ground', async () => {
		avgStore.applyRedaction = jest.fn().mockResolvedValue()
		const ctx = context(RedactionDialog, { caseId: 'case-1' })
		ctx.form.field = 'email'
		ctx.form.after = '[weggelakt]'
		ctx.form.ground = 'art-10-2e'

		await ctx.onSubmit()
		expect(avgStore.applyRedaction).toHaveBeenCalledWith('case-1', {
			field: 'email',
			after: '[weggelakt]',
			ground: 'art-10-2e',
		})
		expect(ctx.emitted).toEqual([['redacted']])
	})

	it('reports the store error first, then the thrown message, then a fixed text', () => {
		const ctx = context(RedactionDialog, { caseId: 'case-1' })

		avgStore.getError = 'Store says no'
		expect(ctx.failureMessage(new Error('thrown'))).toBe('Store says no')
		delete avgStore.getError
		expect(ctx.failureMessage(new Error('thrown'))).toBe('thrown')
		expect(ctx.failureMessage({})).toBe('Redaction failed')
	})

	it('keeps the form open with the failure message when applying fails', async () => {
		avgStore.applyRedaction = jest.fn().mockRejectedValue(new Error('HTTP 500'))
		const ctx = context(RedactionDialog, { caseId: 'case-1' })
		ctx.form.field = 'email'
		ctx.form.ground = 'art-10-2e'

		await ctx.onSubmit()
		expect(ctx.error).toBe('HTTP 500')
		expect(ctx.saving).toBe(false)
		expect(ctx.emitted).toEqual([])
	})
})
