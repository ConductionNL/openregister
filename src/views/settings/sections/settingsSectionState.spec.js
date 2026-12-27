import { mount } from '@vue/test-utils'
/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec exclude Unit test of client-side plumbing.
 */
import { createPinia, setActivePinia } from 'pinia'
import { useSettingsStore } from '../../../store/settings.js'
import { settingsSectionState } from './settingsSectionState.js'

jest.mock('../../../store/settings.js', () => {
	const { defineStore } = require('pinia')
	return {
		useSettingsStore: defineStore('settings', {
			state: () => ({
				loading: false,
				saving: false,
				rebasing: false,
				rebaseAsked: 0,
			}),
			actions: {
				showRebaseDialog() {
					this.rebaseAsked = (this.rebaseAsked || 0) + 1
				},
			},
		}),
	}
})

let pinia

function mountSection(saveSettings = jest.fn()) {
	return mount(
		{
			mixins: [settingsSectionState],
			methods: { saveSettings },
			template: '<div />',
		},
		{ global: { plugins: [pinia] } },
	)
}

describe('settingsSectionState', () => {
	beforeEach(() => {
		pinia = createPinia()
		setActivePinia(pinia)
	})

	it('reads loading, saving and rebasing from the settings store', async () => {
		const wrapper = mountSection()
		const store = useSettingsStore()
		expect([wrapper.vm.loading, wrapper.vm.saving, wrapper.vm.rebasing]).toEqual(
			[false, false, false],
		)
		store.loading = true
		store.saving = true
		store.rebasing = true
		await wrapper.vm.$nextTick()
		expect([wrapper.vm.loading, wrapper.vm.saving, wrapper.vm.rebasing]).toEqual(
			[true, true, true],
		)
	})

	it('hands the save actions the state and the section own save and rebase handlers', () => {
		const saveSettings = jest.fn()
		const wrapper = mountSection(saveSettings)
		const actions = wrapper.vm.saveActions
		expect(actions).toMatchObject({
			loading: false,
			saving: false,
			rebasing: false,
		})
		actions.onSave()
		expect(saveSettings).toHaveBeenCalledTimes(1)
		actions.onRebase()
		expect(useSettingsStore().rebaseAsked).toBe(1)
	})
})
