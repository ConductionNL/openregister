<template>
	<RadioFilterSidebar
		rootClass="webhooks-sidebar"
		:title="t('openregister', 'Search webhooks')"
		:searchLabel="t('openregister', 'Search by name or URL')"
		:search="search"
		:groups="groups"
		:values="{ enabled }"
		@update:search="$emit('update:search', $event)"
		@update:filter="(key, value) => $emit(`update:${key}`, value)" />
</template>

<script>
import { t } from '@nextcloud/l10n'
import RadioFilterSidebar from './shared/RadioFilterSidebar.vue'
import { radioFilterSidebarHost } from './shared/radioFilterSidebarHost.js'

/** The option id of each enabled-status filter value. */
const ENABLED_OPTION_IDS = new Map([
	[null, 'all'],
	[true, 'enabled'],
	[false, 'disabled'],
])

/**
 * One option of the enabled-status filter.
 *
 * @param {boolean|null} value The filter value, null for all webhooks
 * @param {string} label The translated label
 * @return {{id: string, value: boolean|null, label: string}} The option
 */
function enabledOption(value, label) {
	return { id: ENABLED_OPTION_IDS.get(value), value, label }
}

/**
 * The options of the enabled-status filter: all, enabled or disabled webhooks.
 *
 * @return {Array<{id: string, value: boolean|null, label: string}>} The options
 */
function enabledOptions() {
	return [
		enabledOption(null, t('openregister', 'All webhooks')),
		enabledOption(true, t('openregister', 'Enabled')),
		enabledOption(false, t('openregister', 'Disabled')),
	]
}

export default {
	name: 'WebhooksSidebar',

	components: {
		RadioFilterSidebar,
	},

	mixins: [radioFilterSidebarHost],

	props: {
		/**
		 * @spec exclude two-way-bound enabled-status filter prop, UI plumbing
		 */
		enabled: {
			type: Boolean,
			default: null,
		},
	},

	emits: ['update:search', 'update:enabled'],

	computed: {
		/**
		 * The enabled-status radio group.
		 *
		 * @return {Array<object>} The groups
		 */
		groups() {
			return [
				{
					key: 'enabled',
					heading: t('openregister', 'Status'),
					options: enabledOptions(),
				},
			]
		},
	},
}
</script>
