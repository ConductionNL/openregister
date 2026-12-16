<!-- SPDX-License-Identifier: EUPL-1.2 -->
<!-- Copyright (C) 2026 Conduction B.V. -->

<!--
 Per-user opt-in browser-notifications toggle (openregister-web-push-engine).

 Drives the browser Push API subscription through the always-loaded client
 (window.OCA.OpenRegister.WebPush). It is OPT-IN ONLY: it NEVER auto-prompts —
 the notification-permission request fires solely on an explicit toggle gesture,
 per Chrome's permission-abuse rules. Shows the current permission state and an
 unsupported-browser notice when the Push API is unavailable.

 Mounted in the user settings dialog (src/views/settings/UserSettings.vue,
 opened from the app navigation and at #user-settings), as a section after the
 library's notification preferences; OpenRegister registers no Nextcloud
 personal settings page.
 See openspec/changes/openregister-web-push-engine.

 @spec openspec/changes/archive/2026-10-05-openregister-web-push-engine/tasks.md#task-5.2
-->
<template>
	<NcAppSettingsSection
		id="browser-notifications"
		:name="t('openregister', 'Browser notifications')"
		data-testid="browser-notifications-section">
		<p class="browser-notifications-section__description">
			{{
				t(
					'openregister',
					'Receive OpenRegister notifications as native browser notifications, even when the tab is closed.',
				)
			}}
		</p>
		<NcNoteCard
			v-if="!supported"
			type="warning"
			data-testid="browser-notifications-unsupported">
			{{
				t(
					'openregister',
					'This browser does not support web push notifications.',
				)
			}}
		</NcNoteCard>

		<template v-else>
			<NcCheckboxRadioSwitch
				type="switch"
				:modelValue="enabled"
				:disabled="busy"
				data-testid="browser-notifications-toggle"
				@update:modelValue="onToggle">
				{{ t('openregister', 'Enable browser notifications') }}
			</NcCheckboxRadioSwitch>

			<p
				class="user-settings-section__hint"
				data-testid="browser-notifications-permission">
				{{ permissionLabel }}
			</p>

			<NcNoteCard
				v-if="error"
				type="error"
				data-testid="browser-notifications-error">
				{{ error }}
			</NcNoteCard>
		</template>
	</NcAppSettingsSection>
</template>

<script>
import {
	NcAppSettingsSection,
	NcCheckboxRadioSwitch,
	NcNoteCard,
} from '@nextcloud/vue'

/**
 * Subscribe or unsubscribe through the push client. A failure reverts the
 * optimistic state and is handed back instead of thrown.
 *
 * @param {object} client The WebPush client
 * @param {boolean} checked The requested toggle state
 * @return {Promise<{enabled: boolean, failure: Error|null}>} The new state and any failure
 */
async function switchPush(client, checked) {
	try {
		if (checked === true) {
			await client.enablePush()
			return { enabled: true, failure: null }
		}
		await client.disablePush()
		return { enabled: false, failure: null }
	} catch (e) {
		return { enabled: !checked, failure: e }
	}
}

/**
 * The message shown while the push client script has not run yet.
 *
 * @param {object} vm The section, for its translator
 * @return {string} The message
 */
function clientLoadingMessage(vm) {
	return vm.t(
		'openregister',
		'Browser notification client is still loading. Please try again in a moment.',
	)
}

/**
 * The error to show for a toggle: none when it succeeded, else the failure's
 * own message or a generic one.
 *
 * @param {object} vm The section, for its translator
 * @param {Error|null} failure What went wrong, if anything
 * @return {string|null} The message
 */
function failureMessage(vm, failure) {
	if (failure === null) {
		return null
	}
	return (
		failure.message
		|| vm.t('openregister', 'Could not change browser notification settings.')
	)
}

/**
 * The label of each notification permission state; `default` also covers a
 * state not listed here.
 *
 * @type {{[state: string]: function(object): string}}
 */
const PERMISSION_LABELS = {
	granted: (vm) => vm.t('openregister', 'Notification permission: granted'),
	denied: (vm) =>
		vm.t(
			'openregister',
			'Notification permission: denied. Re-enable notifications for this site in your browser settings.',
		),
	default: (vm) =>
		vm.t(
			'openregister',
			'Notification permission: not yet requested. Enabling the toggle will ask for permission.',
		),
}

/**
 * Whether this browser offers web push: a service worker, the Push API and
 * notifications.
 *
 * @return {boolean} True when web push is available
 */
function pushSupported() {
	return (
		typeof navigator !== 'undefined'
		&& 'serviceWorker' in navigator
		&& typeof window !== 'undefined'
		&& 'PushManager' in window
		&& 'Notification' in window
	)
}

/**
 * The browser's notification permission, or `unsupported` without the
 * Notification API.
 *
 * @return {string} The permission state
 */
function currentPermission() {
	return 'Notification' in window ? Notification.permission : 'unsupported'
}

export default {
	name: 'BrowserNotificationsSection',
	components: {
		NcCheckboxRadioSwitch,
		NcNoteCard,
		NcAppSettingsSection,
	},

	data() {
		return {
			/** Whether the browser supports web push. */
			supported: false,
			/** Whether browser notifications are currently enabled. */
			enabled: false,
			/** Whether a subscribe/unsubscribe call is in flight. */
			busy: false,
			/** Current notification permission state. */
			permission: 'default',
			/** Last error message, if any. */
			error: null,
		}
	},

	computed: {
		/**
		 * Human-readable label for the current permission state.
		 *
		 * @return {string} The localised permission label.
		 * @spec openspec/changes/archive/2026-10-05-openregister-web-push-engine/tasks.md#task-5.2
		 */
		permissionLabel() {
			const label =
				PERMISSION_LABELS[this.permission] || PERMISSION_LABELS.default
			return label(this)
		},
	},

	mounted() {
		this.refreshState()
	},

	methods: {
		/**
		 * Resolve the WebPush client exposed by the always-loaded script.
		 *
		 * @return {object|null} The WebPush client, or null when absent.
		 * @spec openspec/changes/archive/2026-10-05-openregister-web-push-engine/tasks.md#task-5.2
		 */
		client() {
			return (
				(window.OCA
					&& window.OCA.OpenRegister
					&& window.OCA.OpenRegister.WebPush)
				|| null
			)
		},

		/**
		 * Read support + permission state from the WebPush client. Never prompts.
		 *
		 * @spec openspec/changes/archive/2026-10-05-openregister-web-push-engine/tasks.md#task-5.2
		 * @return {void}
		 */
		refreshState() {
			// Feature-detect directly rather than via the (deferred) push-client
			// script: the client may not have executed yet when this component
			// mounts, and depending on it would wrongly report "not supported".
			// The client global is only needed for the enable/disable actions,
			// by which point the deferred script has long since run.
			this.supported = pushSupported()
			this.permission = currentPermission()
			// A granted permission does not guarantee an active subscription, but
			// it is the only non-async signal we have without a network call; the
			// authoritative enable/disable result comes from the toggle handlers.
			this.enabled = this.permission === 'granted'
		},

		/**
		 * Handle a toggle gesture: subscribe on enable, unsubscribe on disable.
		 *
		 * The permission prompt only ever fires from this user gesture.
		 *
		 * @param {boolean} checked The requested toggle state.
		 * @spec openspec/changes/archive/2026-10-05-openregister-web-push-engine/tasks.md#task-5.2
		 * @return {Promise<void>}
		 */
		async onToggle(checked) {
			const client = this.client()
			if (client === null) {
				this.error = clientLoadingMessage(this)
				return
			}
			this.busy = true
			this.error = null
			const outcome = await switchPush(client, checked)
			this.error = failureMessage(this, outcome.failure)
			this.enabled = outcome.enabled
			this.permission = client.permission()
			this.busy = false
		},
	},
}
</script>

<style scoped>
.browser-notifications-section__description {
	margin-bottom: calc(var(--default-grid-baseline) * 3);
	color: var(--color-text-maxcontrast);
}

.user-settings-section {
	margin-bottom: 24px;
}

.user-settings-section__hint {
	color: var(--color-text-maxcontrast);
	margin-bottom: 8px;
}
</style>
