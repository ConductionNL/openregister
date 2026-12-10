<template>
	<NcAppSidebarTab
		id="stats-tab"
		:name="t('openregister', 'Statistics')"
		:order="2">
		<template #icon>
			<ChartLine :size="20" />
		</template>
		<slot v-if="shown" />
	</NcAppSidebarTab>
</template>

<script>
import { translate as t } from '@nextcloud/l10n'
import { NcAppSidebarTab } from '@nextcloud/vue'
import ChartLine from 'vue-material-design-icons/ChartLine.vue'

/**
 * The second tab of a filter sidebar: "Statistics", with the chart icon.
 * The sidebar puts its statistics in the default slot.
 *
 * @spec exclude Presentational sidebar tab; the sidebars own the statistics.
 */
export default {
	name: 'StatisticsSidebarTab',
	components: {
		NcAppSidebarTab,
		ChartLine,
	},

	inject: {
		// NcAppSidebar provides it to its tabs: the id of the tab on show.
		getActiveTab: { default: null },
	},

	data() {
		return {
			/** Whether this tab has been on show; its content is built from then on. */
			seen: false,
		}
	},

	computed: {
		/**
		 * Whether the statistics are built: from the first time this tab is
		 * the sidebar's shown tab. An inactive tab is only hidden by
		 * NcAppSidebarTab, so its cards and lists were built on every page
		 * load for a tab most readers never open. Outside an NcAppSidebar
		 * (no provider) the content is always built.
		 *
		 * @spec exclude Build timing of a presentational tab wrapper; what the tab shows is unchanged.
		 * @return {boolean}
		 */
		shown() {
			if (typeof this.getActiveTab !== 'function') {
				return true
			}
			return this.seen || this.getActiveTab() === 'stats-tab'
		},
	},

	watch: {
		shown: {
			immediate: true,
			handler(value) {
				if (value) {
					this.seen = true
				}
			},
		},
	},

	methods: {
		t,
	},
}
</script>
