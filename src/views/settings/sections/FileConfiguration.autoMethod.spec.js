/*!
 * The Detection method a never-chosen install shows: the stored `auto` marker
 * survives the settings load so the backend state can resolve it, to the
 * detected OpenAnonymiser ExApp when there is one, and is saved back as `auto`
 * while nothing resolved it.
 *
 * @spec openspec/specs/anonymiser-backend-selection/spec.md#scenario-unconfigured-install-pre-selects-a-detected-exapp
 * @license EUPL-1.2
 * @copyright 2026 Conduction B.V.
 */

import { flushPromises, mount } from '@vue/test-utils'
import FileConfiguration from './FileConfiguration.vue'

jest.mock('@nextcloud/axios', () => ({
	__esModule: true,
	default: {
		get: jest.fn(() => Promise.reject(new Error('offline'))),
		put: jest.fn(() => Promise.reject(new Error('offline'))),
		post: jest.fn(() => Promise.reject(new Error('offline'))),
	},
}))
jest.mock('@nextcloud/router', () => ({
	__esModule: true,
	generateUrl: (path) => path,
}))
jest.mock('@nextcloud/dialogs', () => ({
	__esModule: true,
	showError: jest.fn(),
	showSuccess: jest.fn(),
}))
jest.mock('@nextcloud/l10n', () => ({
	__esModule: true,
	translate: (app, text) => `[${text}]`,
	t: (app, text) => `[${text}]`,
	n: (app, one, many) => many,
}))
jest.mock('@nextcloud/vue', () => require('../../__mocks__/goldenDom.js').library())
jest.mock('vue-material-design-icons/AlertCircle.vue', () =>
	require('../../__mocks__/goldenDom.js').stubModule('AlertCircle'),
)
jest.mock('vue-material-design-icons/Check.vue', () =>
	require('../../__mocks__/goldenDom.js').stubModule('Check'),
)
jest.mock('vue-material-design-icons/DotsVertical.vue', () =>
	require('../../__mocks__/goldenDom.js').stubModule('DotsVertical'),
)
jest.mock('vue-material-design-icons/FileDocument.vue', () =>
	require('../../__mocks__/goldenDom.js').stubModule('FileDocument'),
)
jest.mock('vue-material-design-icons/Information.vue', () =>
	require('../../__mocks__/goldenDom.js').stubModule('Information'),
)
jest.mock('vue-material-design-icons/Key.vue', () =>
	require('../../__mocks__/goldenDom.js').stubModule('Key'),
)
jest.mock('vue-material-design-icons/Magnify.vue', () =>
	require('../../__mocks__/goldenDom.js').stubModule('Magnify'),
)
jest.mock('vue-material-design-icons/Refresh.vue', () =>
	require('../../__mocks__/goldenDom.js').stubModule('Refresh'),
)
jest.mock('../../../components/shared/SettingsCard.vue', () =>
	require('../../__mocks__/goldenDom.js').stubModule('SettingsCard'),
)
jest.mock('../../../components/shared/SettingsSection.vue', () =>
	require('../../__mocks__/goldenDom.js').stubModule('SettingsSection'),
)
const mockStore = {
	getFileSettings: jest.fn(),
	getAnonymisationBackendState: jest.fn(),
	testAnonymisationBackend: jest.fn(() => Promise.resolve({ error: null })),
}
jest.mock('../../../store/settings.js', () => ({
	useSettingsStore: Object.assign(() => mockStore, { $id: 'settings' }),
}))

/**
 * Mount the section on the given stored settings and backend state.
 *
 * @param {object} settings The stored file settings.
 * @param {Promise<object>} state The backend state read.
 * @return {Promise<object>} The mounted wrapper.
 */
async function mountWith(settings, state) {
	mockStore.getFileSettings.mockResolvedValue(settings)
	mockStore.getAnonymisationBackendState.mockReturnValue(state)
	const wrapper = mount(FileConfiguration, {
		global: {
			config: {
				globalProperties: {
					t: (app, text) => `[${text}]`,
					n: (app, one, many) => many,
				},
			},
		},
	})
	await flushPromises()
	return wrapper
}

describe('the detection method of a never-chosen install', () => {
	beforeEach(() => {
		jest.spyOn(console, 'error').mockImplementation(() => {})
	})

	it('shows the detected OpenAnonymiser ExApp, not Regex', async () => {
		const wrapper = await mountWith(
			{ entityRecognitionEnabled: true, entityRecognitionMethod: 'auto' },
			Promise.resolve({
				activeMethod: 'openanonymiser',
				effectiveMethod: 'openanonymiser',
				backends: { openanonymiser: { available: true } },
			}),
		)
		expect(wrapper.vm.fileSettings.entityRecognitionMethod.id).toBe(
			'openanonymiser',
		)
	})

	it('shows Regex when the state resolves to it', async () => {
		const wrapper = await mountWith(
			{ entityRecognitionEnabled: true, entityRecognitionMethod: 'auto' },
			Promise.resolve({
				activeMethod: 'regex',
				effectiveMethod: 'regex',
				backends: { openanonymiser: { available: true } },
			}),
		)
		expect(wrapper.vm.fileSettings.entityRecognitionMethod.id).toBe('regex')
	})

	it('keeps an explicit choice whatever the state detects', async () => {
		const wrapper = await mountWith(
			{ entityRecognitionEnabled: true, entityRecognitionMethod: 'presidio' },
			Promise.resolve({
				activeMethod: 'openanonymiser',
				effectiveMethod: 'openanonymiser',
				backends: { openanonymiser: { available: true } },
			}),
		)
		expect(wrapper.vm.fileSettings.entityRecognitionMethod.id).toBe('presidio')
	})

	it('keeps the auto marker, drawn as the first method, when the state cannot be read', async () => {
		const wrapper = await mountWith(
			{ entityRecognitionEnabled: true, entityRecognitionMethod: 'auto' },
			Promise.reject(new Error('offline')),
		)
		const shown = wrapper.vm.fileSettings.entityRecognitionMethod
		expect(shown.id).toBe('auto')
		expect(shown.label).toBe(wrapper.vm.entityRecognitionMethods[0].label)
	})
})
