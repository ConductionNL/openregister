import axios from '@nextcloud/axios'
import { flushPromises, mount } from '@vue/test-utils'
/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The admin-settings scenarios of the "Push notifications" section: what each
 * notify_push status shows, and that its status colours come from Nextcloud's
 * CSS variables.
 *
 * @spec openspec/specs/admin-settings/spec.md#requirement-the-admin-settings-page-must-include-a-push-notifications-section
 * @spec openspec/specs/admin-settings/spec.md#requirement-status-indicators-must-use-nl-design-system-tokens
 */
import fs from 'fs'
import path from 'path'
import PushNotificationsConfiguration from './PushNotificationsConfiguration.vue'

jest.mock('@nextcloud/axios', () => ({ get: jest.fn() }))
jest.mock('@nextcloud/router', () => ({ generateUrl: (url) => url }))
jest.mock('../../../components/shared/SettingsSection.vue', () => ({
	name: 'SettingsSection',
	props: ['name', 'description'],
	render() {
		return require('vue').h('section', { 'data-name': this.name }, this.$slots.default?.())
	},
}))

/**
 * Mounts the section with this notify_push status; VAPID answers "configured".
 *
 * @param {string} pushStatus The notify_push status
 * @return {Promise<object>} The wrapper
 */
async function section(pushStatus) {
	axios.get.mockResolvedValue({ data: { configured: true } })
	const wrapper = mount(PushNotificationsConfiguration, {
		props: { pushStatus },
		global: {
			config: { warnHandler: () => {} },
			mocks: { t: (app, text) => text },
		},
	})
	await flushPromises()
	return wrapper
}

/**
 * The notify_push callout: the first status block of the section.
 *
 * @param {object} wrapper The mounted section
 * @return {object} The callout's wrapper
 */
function notifyPushCallout(wrapper) {
	return wrapper.find('.push-status-section > .push-status')
}

describe('admin settings: Push notifications section', () => {
	it('is titled "Push notifications"', async () => {
		const wrapper = await section('not_installed')

		expect(wrapper.find('section').attributes('data-name')).toBe('Push notifications')
	})

	it('without notify_push, says push is not available and links to the App Store, in an information tone', async () => {
		const callout = notifyPushCallout(await section('not_installed'))

		expect(callout.find('.push-status__badge').text()).toBe(
			'Realtime push not available: the notify_push app is not installed',
		)
		expect(callout.find('a').attributes('href')).toBe('https://apps.nextcloud.com/apps/notify_push')
		expect(callout.classes()).toContain('push-status--info')
		expect(callout.classes()).not.toContain('push-status--error')
	})

	it('with notify_push installed but no push yet, says it is not yet active and links to the configuration guide', async () => {
		const callout = notifyPushCallout(await section('unreachable'))

		expect(callout.find('.push-status__badge').text()).toBe('notify_push is installed but not yet active')
		expect(callout.find('a').attributes('href')).toBe('https://github.com/nextcloud/notify_push#configuration')
	})

	it('with a push delivered, says push is active with a green status and no action link', async () => {
		const callout = notifyPushCallout(await section('active'))

		expect(callout.find('.push-status__badge').text()).toBe('Realtime push active')
		expect(callout.classes()).toContain('push-status--success')
		expect(callout.find('a').exists()).toBe(false)
	})

	it('colours the status callouts with Nextcloud CSS variables, never a hex value', () => {
		const styles = fs.readFileSync(path.join(__dirname, '_sectionStyles.scss'), 'utf8')
		const mixin = styles.slice(styles.indexOf('@mixin status-callout'))
		const callout = mixin.slice(0, mixin.indexOf('\n}\n') + 2)

		expect(callout).toMatch(/@each \$tone in \([^)]*\bsuccess\b[^)]*\)/)
		expect(callout).toContain('color: var(--color-#{$tone});')
		expect(callout).not.toMatch(/#[0-9a-fA-F]{3,8}\b/)
	})
})
