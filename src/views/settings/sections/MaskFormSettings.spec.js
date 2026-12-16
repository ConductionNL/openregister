import FileConfiguration from './FileConfiguration.vue'
import MaskFormSettings from './MaskFormSettings.vue'
/**
 * The mask form per detected type on the file settings (anonymisation-
 * placeholder-id-scope task 9.5): the stored map becomes one row per offered
 * type, the rows become the map to save, and the section sends it on save
 * only once someone changed it.
 *
 * @spec openspec/changes/archive/2026-12-07-anonymisation-placeholder-id-scope/tasks.md#task-9.5
 * @license EUPL-1.2
 * @copyright 2026 Conduction B.V.
 */
import { DEFAULT_KEEP, maskFormsFromRows, rowsFromMaskForms } from './maskForms.js'

jest.mock('@nextcloud/axios', () => ({ __esModule: true, default: {} }))
jest.mock('vue-material-design-icons/AlertCircle.vue', () => ({}))
jest.mock('vue-material-design-icons/Check.vue', () => ({}))
jest.mock('vue-material-design-icons/DotsVertical.vue', () => ({}))
jest.mock('vue-material-design-icons/FileDocument.vue', () => ({}))
jest.mock('vue-material-design-icons/Information.vue', () => ({}))
jest.mock('vue-material-design-icons/Key.vue', () => ({}))
jest.mock('vue-material-design-icons/Magnify.vue', () => ({}))
jest.mock('vue-material-design-icons/Refresh.vue', () => ({}))
jest.mock('@nextcloud/dialogs', () => ({
	__esModule: true,
	showError: jest.fn(),
	showSuccess: jest.fn(),
}))
jest.mock('../../../components/shared/SettingsCard.vue', () => ({}))
jest.mock('../../../components/shared/SettingsSection.vue', () => ({}))
jest.mock('@nextcloud/vue', () => ({}))
jest.mock('@nextcloud/l10n', () => ({
	__esModule: true,
	translate: (app, text) => `[${text}]`,
}))

describe('mask form rows', () => {
	it('shows every offered type, unset ones on the placeholder', () => {
		const rows = rowsFromMaskForms({ IBAN: { form: 'last', n: 4 } })

		expect(rows.map((row) => row.type)).toEqual([
			'IBAN',
			'SSN',
			'PHONE',
			'EMAIL',
			'DATE',
			'ADDRESS',
		])
		expect(rows[0]).toEqual({ type: 'IBAN', form: 'last', n: 4 })
		expect(rows[1]).toEqual({
			type: 'SSN',
			form: 'placeholder',
			n: DEFAULT_KEEP,
		})
	})

	it('shows a form the type does not offer as the placeholder', () => {
		expect(rowsFromMaskForms({ EMAIL: { form: 'first', n: 2 } })[3].form).toBe(
			'placeholder',
		)
		expect(rowsFromMaskForms(null)[0].form).toBe('placeholder')
	})

	it('saves only the rows off the placeholder, with a count for first and last', () => {
		const rows = rowsFromMaskForms({})
		rows[0].form = 'last'
		rows[0].n = 4
		rows[3].form = 'email-local'
		rows[4].form = 'generalise'

		expect(maskFormsFromRows(rows)).toEqual({
			IBAN: { form: 'last', n: 4 },
			EMAIL: { form: 'email-local' },
			DATE: { form: 'generalise' },
		})
	})

	it('repairs a count below one and keeps a stored type the screen does not offer', () => {
		const rows = rowsFromMaskForms({})
		rows[2].form = 'first'
		rows[2].n = 0

		expect(
			maskFormsFromRows(rows, { LICENSE_PLATE: { form: 'first', n: 2 } }),
		).toEqual({
			LICENSE_PLATE: { form: 'first', n: 2 },
			PHONE: { form: 'first', n: DEFAULT_KEEP },
		})
	})
	it('reads a stored count that is not a positive integer as the default, and ignores a count on an uncounted form', () => {
		const rows = rowsFromMaskForms({
			IBAN: { form: 'first', n: 0 },
			SSN: { form: 'last', n: 2.5 },
			PHONE: { form: 'last', n: '3' },
			DATE: { form: 'generalise', n: 7 },
		})

		expect(rows.slice(0, 3).map((row) => row.n)).toEqual([
			DEFAULT_KEEP,
			DEFAULT_KEEP,
			DEFAULT_KEEP,
		])
		expect(rows[4]).toEqual({
			type: 'DATE',
			form: 'generalise',
			n: DEFAULT_KEEP,
		})
	})

	it('saves a typed count as a number, a non-number as the default, and ignores a stored map that is not an object', () => {
		const rows = rowsFromMaskForms('broken')
		rows[0].form = 'first'
		rows[0].n = '6'
		rows[1].form = 'last'
		rows[1].n = 'abc'

		expect(maskFormsFromRows(rows, 'broken')).toEqual({
			IBAN: { form: 'first', n: 6 },
			SSN: { form: 'last', n: DEFAULT_KEEP },
		})
	})
})

describe('MaskFormSettings', () => {
	/**
	 * A component instance with its methods bound and its emits recorded.
	 *
	 * @param {object|null} value The stored map
	 * @return {object} The instance
	 */
	function instance(value) {
		const vm = { value, $emit: jest.fn() }
		Object.assign(vm, MaskFormSettings.data.call(vm))
		for (const [name, fn] of Object.entries(MaskFormSettings.methods))
			vm[name] = fn.bind(vm)
		return vm
	}

	it('emits the whole map when a form is chosen', () => {
		const vm = instance({ DATE: { form: 'generalise' } })

		vm.setForm(vm.rows[0], { id: 'last' })

		expect(vm.$emit).toHaveBeenCalledWith('change', {
			IBAN: { form: 'last', n: DEFAULT_KEEP },
			DATE: { form: 'generalise' },
		})
	})

	it('ignores a count that is not a whole number of at least one', () => {
		const vm = instance({ IBAN: { form: 'last', n: 4 } })

		vm.setKeep(vm.rows[0], '0')
		vm.setKeep(vm.rows[0], 'x')
		expect(vm.$emit).not.toHaveBeenCalled()

		vm.setKeep(vm.rows[0], '2')
		expect(vm.$emit).toHaveBeenCalledWith('change', {
			IBAN: { form: 'last', n: 2 },
		})
	})

	it('offers each type only its forms', () => {
		const vm = instance({})

		expect(vm.optionsFor('EMAIL').map((option) => option.id)).toEqual([
			'placeholder',
			'email-local',
		])
		expect(vm.optionsFor('IBAN').map((option) => option.id)).toEqual([
			'placeholder',
			'first',
			'last',
		])
		expect(vm.typeLabel('SSN')).toBe('BSN')
		expect(vm.typeLabel('IBAN')).toBe('[IBANs]')
	})
})

describe('FileConfiguration mask forms', () => {
	/**
	 * A section instance whose store loads the given settings.
	 *
	 * @param {object} settings The stored file settings
	 * @return {object} The instance and its store
	 */
	function section(settings) {
		const store = {
			getFileSettings: jest.fn().mockResolvedValue(settings),
			getObjectSettings: jest.fn().mockResolvedValue({}),
			saveFileSettings: jest.fn().mockResolvedValue({}),
			getAnonymisationBackendState: jest.fn().mockResolvedValue(null),
		}
		const vm = { ...FileConfiguration.data(), settingsStore: store }
		for (const [name, fn] of Object.entries(FileConfiguration.methods))
			vm[name] = fn.bind(vm)
		return { vm, store }
	}

	beforeEach(() => jest.spyOn(console, 'error').mockImplementation(() => {}))
	afterEach(() => console.error.mockRestore())

	it('takes over the stored mask forms', async () => {
		const { vm } = section({
			anonymisation: { maskForms: { IBAN: { form: 'last', n: 4 } } },
		})

		await vm.loadSettings()

		expect(vm.fileSettings.maskForms).toEqual({ IBAN: { form: 'last', n: 4 } })
	})

	it('leaves the mask forms out of a save nobody changed them for', async () => {
		const { vm, store } = section({
			anonymisation: {
				requireReview: false,
				maskForms: { IBAN: { form: 'last', n: 4 } },
			},
		})
		await vm.loadSettings()

		await vm.saveSettings()

		expect(store.saveFileSettings.mock.calls[0][0].anonymisation).toEqual({
			requireReview: false,
		})
	})

	it('sends the changed mask forms on save', async () => {
		const { vm, store } = section({ anonymisation: { requireReview: false } })
		await vm.loadSettings()

		await vm.setMaskForms({ IBAN: { form: 'last', n: 4 } })

		expect(store.saveFileSettings).toHaveBeenCalledWith(
			expect.objectContaining({
				anonymisation: {
					requireReview: false,
					maskForms: { IBAN: { form: 'last', n: 4 } },
				},
			}),
		)
	})
})
