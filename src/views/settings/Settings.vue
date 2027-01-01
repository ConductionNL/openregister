<template>
	<div class="openregister-admin-settings">
		<!-- One admin page, one tab strip (hydra admin-settings-tabs, ADR-004 Settings):
		     the open tab is the address fragment, only the open tab mounts. -->
		<CnAdminSettingsShell
			appId="openregister"
			appName="Open Register"
			look="board"
			docUrl="https://docs.openregister.nl"
			:appVersion="settingsStore.versionInfo.appVersion || 'Unknown'"
			:isUpToDate="true"
			:showReimport="false"
			:tabs="tabs"
			tabsVariant="underline"
			tabInFragment
			lazyTabs>
			<!-- Clear App Store Cache action in the version card header -->
			<template #actions>
				<NcButton
					variant="secondary"
					:disabled="settingsStore.clearingAppStoreCache"
					@click="settingsStore.clearAppStoreCache('all')">
					<template #icon>
						<NcLoadingIcon
							v-if="settingsStore.clearingAppStoreCache"
							:size="20" />
						<Refresh v-else :size="20" />
					</template>
					{{
						settingsStore.clearingAppStoreCache
							? t('openregister', 'Clearing…')
							: t('openregister', 'Clear app store cache')
					}}
				</NcButton>
			</template>

			<!-- General: the version card (drawn by the shell), then the instance overview -->
			<StatisticsOverview />
			<RegisterDescriptors />

			<template #tab-access>
				<RbacConfiguration />
				<PermissionMatrix />
				<MultitenancyConfiguration />
				<OrganisationConfiguration />
				<ApiTokenConfiguration />
				<!-- Machine credentials: service accounts another system calls the API with -->
				<MachineCredentials />
				<!-- Action rights: who may author flows and put powerful steps in them -->
				<ActionRights />
				<!-- Who sees who read a record: read entries on the audit trail -->
				<ReadEventVisibilityConfiguration />
				<!-- How long an audit entry about a record is kept at least -->
				<DomainRetentionFloorConfiguration />
			</template>

			<template #tab-flows>
				<FlowConfiguration />
				<!-- Working calendars: the one clock every deadline is counted against -->
				<WorkingCalendars />
			</template>

			<template #tab-retention>
				<RetentionConfiguration />
				<!-- Audit hash-chain health: seal coverage + on-demand verification -->
				<LogIntegrity />
				<EdepotHostKeyConfiguration />
			</template>

			<template #tab-search>
				<!-- Search: accent-insensitive object search -->
				<SearchConfiguration />
				<FileConfiguration />
				<LlmConfiguration />
				<!-- AI translation through Nextcloud's Task Processing -->
				<TranslationConfiguration />
			</template>

			<template #tab-notifications>
				<PushNotificationsConfiguration :pushStatus="pushStatus" />
				<!-- Notification rules that reached nobody -->
				<NotificationRuleReach />
			</template>

			<template #tab-cache>
				<CacheManagement />
				<!-- Load shedding: dependency breakers and database pressure -->
				<LoadSheddingConfiguration />
			</template>

			<template #tab-integrations>
				<!-- Credential providers other apps declare: review, approve, reject, revoke -->
				<DeclaredCredentialProviders />
				<!-- Schema providers users import schemas from, with the nightly update check -->
				<SchemaProviders />
				<!-- Federated configuration sharing: sources, trusted keys, publish/install groups -->
				<FederatedTrustConfiguration />
				<!-- Export keys of the encrypted instance set: create, rotate, delete -->
				<ExportKeysConfiguration />
				<!-- Every registered integration provider with its status (was a second PHP admin form) -->
				<IntegrationRegistry />
			</template>

			<template #tab-monitoring>
				<!-- Health, the last request window with the alert thresholds, totals, metrics access -->
				<MonitoringOverview />
			</template>
		</CnAdminSettingsShell>

		<!-- Dialogs stay mounted whichever tab is open -->
		<Dialogs />
	</div>
</template>

<script>
import { CnAdminSettingsShell } from '@conduction/nextcloud-vue'
import { translate as t } from '@nextcloud/l10n'
import { NcButton, NcLoadingIcon } from '@nextcloud/vue'
import { mapStores } from 'pinia'
import Refresh from 'vue-material-design-icons/Refresh.vue'
import Dialogs from '../../dialogs/Dialogs.vue'
import ActionRights from './sections/ActionRights.vue'
import ApiTokenConfiguration from './sections/ApiTokenConfiguration.vue'
import CacheManagement from './sections/CacheManagement.vue'
import DeclaredCredentialProviders from './sections/DeclaredCredentialProviders.vue'
import DomainRetentionFloorConfiguration from './sections/DomainRetentionFloorConfiguration.vue'
import EdepotHostKeyConfiguration from './sections/EdepotHostKeyConfiguration.vue'
import ExportKeysConfiguration from './sections/ExportKeysConfiguration.vue'
import FederatedTrustConfiguration from './sections/FederatedTrustConfiguration.vue'
import FileConfiguration from './sections/FileConfiguration.vue'
import FlowConfiguration from './sections/FlowConfiguration.vue'
import IntegrationRegistry from './sections/IntegrationRegistry.vue'
import LlmConfiguration from './sections/LlmConfiguration.vue'
import LoadSheddingConfiguration from './sections/LoadSheddingConfiguration.vue'
import LogIntegrity from './sections/LogIntegrity.vue'
import MachineCredentials from './sections/MachineCredentials.vue'
import MonitoringOverview from './sections/MonitoringOverview.vue'
import MultitenancyConfiguration from './sections/MultitenancyConfiguration.vue'
import NotificationRuleReach from './sections/NotificationRuleReach.vue'
import OrganisationConfiguration from './sections/OrganisationConfiguration.vue'
import PermissionMatrix from './sections/PermissionMatrix.vue'
import PushNotificationsConfiguration from './sections/PushNotificationsConfiguration.vue'
import RbacConfiguration from './sections/RbacConfiguration.vue'
import ReadEventVisibilityConfiguration from './sections/ReadEventVisibilityConfiguration.vue'
import RegisterDescriptors from './sections/RegisterDescriptors.vue'
import RetentionConfiguration from './sections/RetentionConfiguration.vue'
import SchemaProviders from './sections/SchemaProviders.vue'
import SearchConfiguration from './sections/SearchConfiguration.vue'
import StatisticsOverview from './sections/StatisticsOverview.vue'
import TranslationConfiguration from './sections/TranslationConfiguration.vue'
import WorkingCalendars from './sections/WorkingCalendars.vue'
import { useSettingsStore } from '../../store/settings.js'
import { ADMIN_TAB_IDS } from './adminTabFragment.js'

/**
 * The OpenRegister admin page: one CnAdminSettingsShell with a tab strip
 * (General, Access, Flows and calendars, Retention and logs, Search and text,
 * Notifications, Cache and load, Integrations). Each section manages its own
 * data through the settings store; only the open tab is mounted.
 */
export default {
	name: 'Settings',

	components: {
		CnAdminSettingsShell,
		NcButton,
		NcLoadingIcon,
		Refresh,
		StatisticsOverview,
		CacheManagement,
		RbacConfiguration,
		SearchConfiguration,
		PermissionMatrix,
		OrganisationConfiguration,
		MultitenancyConfiguration,
		FlowConfiguration,
		WorkingCalendars,
		RegisterDescriptors,
		RetentionConfiguration,
		ReadEventVisibilityConfiguration,
		DomainRetentionFloorConfiguration,
		ActionRights,
		LogIntegrity,
		PushNotificationsConfiguration,
		NotificationRuleReach,
		LlmConfiguration,
		TranslationConfiguration,
		LoadSheddingConfiguration,
		FileConfiguration,
		ApiTokenConfiguration,
		MachineCredentials,
		MonitoringOverview,
		EdepotHostKeyConfiguration,
		ExportKeysConfiguration,
		FederatedTrustConfiguration,
		DeclaredCredentialProviders,
		SchemaProviders,
		IntegrationRegistry,
		Dialogs,
	},

	props: {
		/**
		 * Push notification status from PHP initial state.
		 * One of: 'not_installed' | 'unreachable' | 'active'
		 */
		pushStatus: {
			type: String,
			default: 'not_installed',
		},
	},

	computed: {
		...mapStores(useSettingsStore),

		/**
		 * The tab strip of the admin page. The ids are the address fragment
		 * (`/settings/admin/openregister#access`), so they never change once
		 * shipped; the first tab carries the version card.
		 *
		 * @spec openspec/specs/admin-settings/spec.md#requirement-the-admin-page-is-one-tabbed-shell
		 * @return {Array<{id: string, label: string}>} The tabs, in strip order.
		 */
		tabs() {
			const labels = {
				general: t('openregister', 'General'),
				access: t('openregister', 'Access'),
				flows: t('openregister', 'Flows and calendars'),
				retention: t('openregister', 'Retention and logs'),
				search: t('openregister', 'Search and text'),
				notifications: t('openregister', 'Notifications'),
				cache: t('openregister', 'Cache and load'),
				integrations: t('openregister', 'Integrations'),
				monitoring: t('openregister', 'Monitoring'),
			}
			return ADMIN_TAB_IDS.map((id) => ({ id, label: labels[id] }))
		},
	},

	/**
	 * Component created lifecycle hook
	 * Initializes the settings store and loads all data
	 *
	 * @spec exclude UI plumbing — view-creation data fetch for display only
	 * @return {Promise<void>}
	 */
	async created() {
		try {
			// Load all settings data through the store
			await this.settingsStore.loadSettings()

			// Load additional data that might be needed
			await Promise.allSettled([
				this.settingsStore.loadStats(),
				this.settingsStore.loadCacheStats(),
			])
		} catch (error) {
			console.error('❌ Failed to load settings data:', error)
		}
	},

	methods: {
		t,
	},
}
</script>

<style scoped>
/* Minimal styling - let Nextcloud handle the layout */
</style>
