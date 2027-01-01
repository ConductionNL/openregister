<template>
	<div
		class="configurationCard"
		:class="{
			'configurationCard--imported': isImported,
			'configurationCard--local': isImported && isLocalConfiguration,
			'configurationCard--external': isImported && !isLocalConfiguration,
		}">
		<div class="cardHeader">
			<h2
				:title="
					configuration.description || configuration.config?.description
				">
				<CogOutline :size="20" />
				{{ configuration.title || configuration.config?.title }}
				<!-- Status Badges -->
				<template v-if="isImported">
					<template v-if="isLocalConfiguration">
						<span class="configBadge configBadge--local">
							<CheckCircle :size="16" />
							{{ t('openregister', 'Local') }}
						</span>
						<span
							v-if="displayConfiguration.app"
							class="configBadge configBadge--app">
							<ApplicationCog :size="16" />
							{{ displayConfiguration.app }}
						</span>
					</template>
					<span v-else class="configBadge configBadge--external">
						<Cloud :size="16" />
						{{ t('openregister', 'External') }}
					</span>
					<span
						v-if="
							!isLocalConfiguration && displayConfiguration.syncEnabled
						"
						class="configBadge"
						:class="
							'configBadge--sync-' + displayConfiguration.syncStatus
						">
						<Sync
							v-if="displayConfiguration.syncStatus === 'success'"
							:size="16" />
						<AlertCircle
							v-else-if="displayConfiguration.syncStatus === 'failed'"
							:size="16" />
						<ClockOutline v-else :size="16" />
						{{ getSyncStatusText(displayConfiguration) }}
					</span>
					<span
						v-if="hasUpdateAvailable"
						class="configBadge configBadge--update">
						<Update :size="16" />
						{{ t('openregister', 'Update available') }}
					</span>
					<span
						v-if="isPublished"
						class="configBadge configBadge--published">
						<CloudUploadOutline :size="16" />
						{{ t('openregister', 'Published') }}
					</span>
				</template>
				<template v-else>
					<!-- For discovered/external configurations -->
					<span
						v-if="configuration.config?.app"
						class="configBadge configBadge--app">
						{{ configuration.config.app }}
					</span>
					<span class="configBadge configBadge--discovered">
						<Magnify :size="16" />
						{{ t('openregister', 'Discovered') }}
					</span>
				</template>
			</h2>
			<ActionMenu primary :actions="cardActions" />
		</div>

		<!-- Configuration Details -->
		<div class="configurationDetails">
			<p v-if="description" class="configurationDescription">
				{{ description }}
			</p>

			<!-- Meta information footer (organization, repo, stars, versions) -->
			<div v-if="hasMetadata" class="cardMeta">
				<!-- Repository link -->
				<a
					v-if="repositoryFullName"
					:href="repositoryUrl"
					target="_blank"
					rel="noopener noreferrer"
					class="metaItem metaLink">
					<SourceBranch :size="16" />
					{{ repositoryFullName }}
				</a>

				<!-- Organization link -->
				<a
					v-if="safeOrgUrl"
					:href="safeOrgUrl"
					target="_blank"
					rel="noopener noreferrer"
					class="metaItem metaLink">
					<OfficeBuilding :size="16" />
					{{ displayConfiguration.organization.name }}
				</a>

				<!-- Stars count -->
				<span v-if="displayConfiguration.stars" class="metaItem">
					<Star :size="16" />
					{{ displayConfiguration.stars }}
				</span>

				<!-- App ID badge (fallback if no repo info) -->
				<span
					v-if="displayConfiguration.app && !repositoryFullName"
					class="metaItem">
					<ApplicationCog :size="16" />
					{{ displayConfiguration.app }}
				</span>

				<!-- Source type (fallback if no repo info) -->
				<span
					v-if="displayConfiguration.sourceType && !repositoryFullName"
					class="metaItem">
					<Cloud :size="16" />
					{{ getSourceTypeLabel(displayConfiguration.sourceType) }}
				</span>

				<!-- Version info -->
				<span
					v-if="
						displayConfiguration.version
						|| displayConfiguration.localVersion
					"
					class="metaItem">
					<Tag :size="16" />
					{{
						'v'
						+ (displayConfiguration.version
							|| displayConfiguration.localVersion)
					}}
				</span>

				<span
					v-if="
						displayConfiguration.remoteVersion
						&& displayConfiguration.remoteVersion
							!== (displayConfiguration.version
								|| displayConfiguration.localVersion)
					"
					class="metaItem">
					<Update :size="16" />
					{{
						t('openregister', '{version} available', {
							version: 'v' + displayConfiguration.remoteVersion,
						})
					}}
				</span>
			</div>
		</div>
	</div>
</template>

<script>
import { translate as t } from '@nextcloud/l10n'
import AlertCircle from 'vue-material-design-icons/AlertCircle.vue'
import ApplicationCog from 'vue-material-design-icons/ApplicationCog.vue'
import CheckCircle from 'vue-material-design-icons/CheckCircle.vue'
import ClockOutline from 'vue-material-design-icons/ClockOutline.vue'
import Cloud from 'vue-material-design-icons/Cloud.vue'
import CloudUpload from 'vue-material-design-icons/CloudUpload.vue'
import CloudUploadOutline from 'vue-material-design-icons/CloudUploadOutline.vue'
import CogOutline from 'vue-material-design-icons/CogOutline.vue'
import Download from 'vue-material-design-icons/Download.vue'
import EyeOutline from 'vue-material-design-icons/EyeOutline.vue'
import Magnify from 'vue-material-design-icons/Magnify.vue'
import OfficeBuilding from 'vue-material-design-icons/OfficeBuilding.vue'
import OpenInNew from 'vue-material-design-icons/OpenInNew.vue'
import SourceBranch from 'vue-material-design-icons/SourceBranch.vue'
import Star from 'vue-material-design-icons/Star.vue'
import Sync from 'vue-material-design-icons/Sync.vue'
import Tag from 'vue-material-design-icons/Tag.vue'
import Update from 'vue-material-design-icons/Update.vue'
import ActionMenu from '../shared/ActionMenu.vue'
import {
	sourceTypeLabel,
	syncStatusText,
} from '../../services/configurationDisplay.js'
import { deleteAction, editAction, viewAction } from '../../services/menuActions.js'
import { configurationStore, navigationStore } from '../../store/store.js'

/**
 * Universal Configuration Card Component
 *
 * Works for ALL configuration types:
 * - Local/imported configurations (from ConfigurationsIndex)
 * - Discovered configurations (from ImportConfiguration modal)
 * - Automatically detects if a discovered config is already imported
 *
 * Events emitted by this component:
 * - view: View configuration details
 * - edit: Edit configuration
 * - export: Export configuration
 * - delete: Delete configuration
 * - import: Import discovered configuration
 * - check-version: Check for updates
 * - preview-update: Preview available updates
 */
/**
 * Source types that mark a configuration as made on this instance.
 */
const LOCAL_SOURCE_TYPES = ['local', 'manual']

/**
 * Configuration fields that, when set, give the card footer something to show.
 */
const FOOTER_METADATA_KEYS = [
	'organization',
	'stars',
	'app',
	'sourceType',
	'localVersion',
	'remoteVersion',
]

/**
 * Whether an `isLocal` value says local: boolean true or the string 'true'.
 *
 * @param {boolean|string|undefined} isLocal The stored flag
 * @return {boolean} True when local
 */
function isLocalFlag(isLocal) {
	return isLocal === true || isLocal === 'true'
}

/**
 * Ask for the configurations imported for an app.
 *
 * @param {string} appId The app id
 * @return {Promise<Response>} The response
 */
function fetchConfigurationsOfApp(appId) {
	return fetch(
		`/index.php/apps/openregister/api/v1/configurations?app=${encodeURIComponent(appId)}`,
		{
			method: 'GET',
			headers: {
				'Content-Type': 'application/json',
				Accept: 'application/json',
			},
		},
	)
}

export default {
	name: 'ConfigurationCard',
	components: {
		ActionMenu,
		CogOutline,
		CloudUploadOutline,
		Update,
		Sync,
		CheckCircle,
		Cloud,
		AlertCircle,
		ClockOutline,
		ApplicationCog,
		SourceBranch,
		Star,
		OfficeBuilding,
		Magnify,
		Tag,
	},

	props: {
		/**
		 * Configuration object
		 * Can be either an imported configuration or a discovered configuration
		 */
		configuration: {
			type: Object,
			required: true,
		},
	},

	emits: [
		'view',
		'edit',
		'export',
		'delete',
		'import',
		'check-version',
		'preview-update',
	],

	data() {
		return {
			// Track if this discovered config is already imported (fetched from backend)
			importedConfigId: null,
			checkingImportStatus: false,
		}
	},

	computed: {
		/**
		 * The menu of the card: a discovered configuration can only be imported.
		 *
		 * @spec exclude Client-side menu composition.
		 * @return {Array<object>} The ActionMenu entries
		 */
		cardActions() {
			return this.isImported ? this.importedActions : this.discoveredActions
		},

		importedActions() {
			return [
				viewAction(() => this.handleView()),
				previewUpdateAction(this),
				checkVersionAction(this),
				editAction(() => this.handleEdit()),
				exportAction(this),
				publishAction(this),
				gitlabPublishAction(this),
				deleteAction(() => this.handleDelete()),
			]
		},

		discoveredActions() {
			return [
				{
					label: t('openregister', 'Import'),
					icon: CloudUpload,
					run: () => this.$emit('import', this.configuration),
				},
				{
					label: t('openregister', 'View source'),
					icon: OpenInNew,
					run: () => this.openInNewTab(this.viewSourceUrl),
					hidden: !this.viewSourceUrl,
				},
			]
		},

		/**
		 * Check if this is a discovered configuration (has config.app structure)
		 *
		 * @return {boolean}
		 */
		isDiscovered() {
			return !!this.configuration.config?.app
		},

		/**
		 * Get the app ID from configuration
		 *
		 * @return {string|null}
		 * @spec exclude computed read of app id from configuration prop, UI plumbing
		 */
		appId() {
			return this.configuration.app || this.configuration.config?.app || null
		},

		/**
		 * Check if this discovered configuration is already imported
		 * Uses backend-fetched data, not frontend store (which may be paginated)
		 *
		 * @return {boolean}
		 * @spec exclude computed read of import-status flag set by checkIfImported (REQ-002), UI plumbing
		 */
		isAlreadyImported() {
			if (!this.isDiscovered) return false
			// Check if we've fetched and found an imported config ID
			return this.importedConfigId !== null
		},

		/**
		 * Get the existing local configuration if it's already imported
		 *
		 * @return {object|null}
		 * @spec exclude computed lookup/synthesis of local config for display, UI plumbing
		 */
		existingConfiguration() {
			if (!this.importedConfigId) return null

			// Try to find in store first (fast)
			const found = configurationStore.configurationList.find(
				(config) => config.id === this.importedConfigId,
			)

			if (found) return found

			// Not in store, create a minimal config object for display
			// with properties needed for version checking
			return importedStandIn(this)
		},

		/**
		 * Get the configuration to display
		 * If discovered and already imported, merge with local config
		 *
		 * @return {object}
		 * @spec exclude computed merge of discovered + local config for display, UI plumbing
		 */
		displayConfiguration() {
			if (this.isDiscovered && this.existingConfiguration) {
				// Merge discovered metadata with local configuration
				return withDiscoveredMetadata(
					this.existingConfiguration,
					this.configuration,
				)
			}
			// For imported configurations, ensure we have the properties
			const config = this.configuration || {}
			return {
				...config,
				// Ensure isLocal and sourceType are explicitly included
				isLocal: config.isLocal,
				sourceType: config.sourceType,
			}
		},

		/**
		 * Check if this is an imported configuration
		 *
		 * @return {boolean}
		 * @spec exclude computed import-state read for display, UI plumbing
		 */
		isImported() {
			// If it's a discovered config, check if it exists locally
			if (this.isDiscovered) {
				return this.isAlreadyImported
			}
			// Otherwise, it's imported if it has an ID (local database entity)
			return !!this.configuration.id
		},

		/**
		 * Get description from either format
		 *
		 * @return {string}
		 * @spec exclude computed description display helper, UI plumbing
		 */
		description() {
			const config = this.displayConfiguration
			return config.description || config.config?.description || ''
		},

		/**
		 * Check if configuration is local
		 *
		 * @return {boolean}
		 * @spec exclude computed local-vs-external display flag, UI plumbing
		 */
		isLocalConfiguration() {
			// Check both displayConfiguration and original configuration prop
			const displayConfig = this.displayConfiguration
			const originalConfig = this.configuration
			if (isLocalFlag(displayConfig.isLocal ?? originalConfig.isLocal)) {
				return true
			}
			// Fallback: check sourceType from either source
			return LOCAL_SOURCE_TYPES.includes(
				displayConfig.sourceType ?? originalConfig.sourceType,
			)
		},

		/**
		 * Check if configuration is external (not local)
		 *
		 * @return {boolean}
		 */
		isExternal() {
			return !this.isImported || !this.isLocalConfiguration
		},

		/**
		 * Check if configuration is remote
		 *
		 * @return {boolean}
		 * @spec exclude computed remote-source display flag, UI plumbing
		 */
		isRemoteConfiguration() {
			const result =
				this.isImported
				&& this.displayConfiguration.sourceType
				&& this.displayConfiguration.sourceType !== 'local'

			return result
		},

		/**
		 * Check if update is available
		 *
		 * @return {boolean}
		 * @spec exclude computed version-comparison display flag, UI plumbing
		 */
		hasUpdateAvailable() {
			const config = this.displayConfiguration
			const currentVersion = config.version || config.localVersion
			if (!this.isImported || !currentVersion || !config.remoteVersion) {
				return false
			}
			return config.remoteVersion !== currentVersion
		},

		/**
		 * Check if configuration is published (local and has GitHub repo info)
		 *
		 * @return {boolean}
		 * @spec exclude computed published-state display flag, UI plumbing
		 */
		isPublished() {
			const config = this.displayConfiguration
			// Published if: isLocal=true AND has githubRepo (or sourceType is github/gitlab with repo info)
			return (
				this.isLocalConfiguration
				&& (config.githubRepo
					|| (config.sourceType === 'github' && config.githubRepo))
			)
		},

		/**
		 * Get view source URL
		 *
		 * @return {string|null}
		 * @spec exclude computed source-URL display helper, UI plumbing
		 */
		viewSourceUrl() {
			const config = this.displayConfiguration
			return config.url || config.sourceUrl || null
		},

		/**
		 * Check if configuration has any metadata to display in footer
		 *
		 * @return {boolean}
		 * @spec exclude computed footer-metadata presence flag, UI plumbing
		 */
		hasMetadata() {
			const config = this.displayConfiguration
			return (
				!!this.repositoryFullName
				|| FOOTER_METADATA_KEYS.some((key) => !!config[key])
			)
		},

		/**
		 * Get repository full name (owner/repo)
		 *
		 * @return {string|null}
		 * @spec exclude computed repo-name display helper, UI plumbing
		 */
		repositoryFullName() {
			const config = this.displayConfiguration

			// From discovered configs
			if (config.repository) {
				return config.repository
			}

			// From imported configs with github info
			if (config.githubRepo) {
				return config.githubRepo
			}

			// Try to extract from sourceUrl
			if (config.sourceUrl) {
				return githubRepoIn(config.sourceUrl)
			}

			return null
		},

		/**
		 * Get repository URL
		 *
		 * @return {string|null}
		 * @spec exclude computed repo-URL display helper, UI plumbing
		 */
		repositoryUrl() {
			if (!this.repositoryFullName) return null

			const config = this.displayConfiguration

			// Check if it's a GitLab repo
			if (
				config.sourceType === 'gitlab'
				|| config.sourceUrl?.includes('gitlab')
			) {
				return `https://gitlab.com/${this.repositoryFullName}`
			}

			// Default to GitHub
			return `https://github.com/${this.repositoryFullName}`
		},

		/**
		 * Organization URL, validated to be a safe http(s) link to prevent
		 * javascript:/data: URL injection via imported configuration data.
		 *
		 * @return {string|null}
		 * @spec exclude computed org-URL display helper, UI plumbing
		 */
		safeOrgUrl() {
			const url = this.displayConfiguration.organization?.url
			if (typeof url === 'string' && /^https?:\/\//i.test(url)) {
				return url
			}
			return null
		},
	},

	watch: {
		'configuration.config.app': function () {
			// Re-check if app ID changes
			if (this.isDiscovered && this.appId) {
				this.checkIfImported()
			}
		},
	},

	/**
	 * @spec exclude lifecycle hook delegating to checkIfImported (REQ-002), UI plumbing
	 */
	mounted() {
		// For discovered configs, check backend to see if already imported
		if (this.isDiscovered && this.appId) {
			this.checkIfImported()
		}
	},

	methods: {
		t,
		getSourceTypeLabel: sourceTypeLabel,
		getSyncStatusText: syncStatusText,

		/**
		 * Check if this discovered configuration is already imported in the backend
		 * Makes an API call to check by appId and stores the full config
		 *
		 * @spec openspec/specs/shared-ui-components/spec.md
		 */
		async checkIfImported() {
			if (!this.appId || this.checkingImportStatus) return

			this.checkingImportStatus = true

			try {
				const response = await fetchConfigurationsOfApp(this.appId)
				if (response.ok) {
					const data = await response.json()
					this.rememberImported(data.results)
				}
			} catch {
				// On error, assume not imported
				this.importedConfigId = null
			} finally {
				this.checkingImportStatus = false
			}
		},

		/**
		 * Remember the configuration the app was imported as, adding it to the
		 * store when it is not there yet (for pagination support), or that the
		 * app was not imported.
		 *
		 * @param {Array<object>|undefined} results The configurations of the app
		 * @return {void}
		 */
		rememberImported(results) {
			if (!(results && results.length > 0)) {
				// Not imported
				this.importedConfigId = null
				return
			}
			const importedConfig = results[0]
			this.importedConfigId = importedConfig.id
			const existsInStore = configurationStore.configurationList.find(
				(c) => c.id === importedConfig.id,
			)
			if (!existsInStore) {
				configurationStore.configurationList.push(importedConfig)
			}
		},

		/**
		 * Open URL in new tab
		 *
		 * @param {string} url URL to open
		 * @spec exclude window.open UI plumbing
		 */
		openInNewTab(url) {
			window.open(url, '_blank')
		},

		/**
		 * Handle view action
		 *
		 * @spec exclude emit/store-dispatch UI handler opening view modal
		 */
		handleView() {
			const config = this.existingConfiguration || this.displayConfiguration
			if (this.isDiscovered && this.existingConfiguration) {
				// For discovered configs that are imported, open the local one
				configurationStore.setConfigurationItem(this.existingConfiguration)
				navigationStore.setModal('viewConfiguration')
			} else {
				this.$emit('view', config)
			}
		},

		/**
		 * Handle edit action
		 *
		 * @spec exclude emit/store-dispatch UI handler opening edit modal
		 */
		handleEdit() {
			const config = this.existingConfiguration || this.displayConfiguration
			if (this.isDiscovered && this.existingConfiguration) {
				configurationStore.setConfigurationItem(this.existingConfiguration)
				navigationStore.setModal('editConfiguration')
			} else {
				this.$emit('edit', config)
			}
		},

		/**
		 * Handle export action
		 *
		 * @spec exclude emit/store-dispatch UI handler opening export modal
		 */
		handleExport() {
			const config = this.existingConfiguration || this.displayConfiguration
			if (this.isDiscovered && this.existingConfiguration) {
				configurationStore.setConfigurationItem(this.existingConfiguration)
				navigationStore.setModal('exportConfiguration')
			} else {
				this.$emit('export', config)
			}
		},

		/**
		 * Handle publish action
		 *
		 * @spec exclude store-dispatch UI handler opening publish modal
		 */
		handlePublish() {
			const config = this.existingConfiguration || this.displayConfiguration
			configurationStore.setConfigurationItem(config)
			navigationStore.setModal('publishConfiguration')
		},

		/**
		 * Open the GitLab publish dialog for this configuration.
		 *
		 * @spec openspec/changes/archive/2026-11-30-capability-rows-verified-b/tasks.md#task-2.1
		 */
		handlePublishGitLab() {
			configurationStore.setConfigurationItem(
				this.existingConfiguration || this.displayConfiguration,
			)
			navigationStore.setModal('publishConfigurationGitLab')
		},

		/**
		 * Handle delete action
		 *
		 * @spec exclude emit/store-dispatch UI handler opening delete dialog
		 */
		handleDelete() {
			const config = this.existingConfiguration || this.displayConfiguration
			if (this.isDiscovered && this.existingConfiguration) {
				configurationStore.setConfigurationItem(this.existingConfiguration)
				navigationStore.setDialog('deleteConfiguration')
			} else {
				this.$emit('delete', config)
			}
		},

		/**
		 * Handle check version action
		 *
		 * @spec exclude emit UI handler dispatching check-version event
		 */
		handleCheckVersion() {
			const config = this.existingConfiguration || this.displayConfiguration
			this.$emit('check-version', config)
		},

		/**
		 * Handle preview update action
		 *
		 * @spec exclude emit/store-dispatch UI handler opening preview modal
		 */
		handlePreviewUpdate() {
			const config = this.existingConfiguration || this.displayConfiguration
			if (this.isDiscovered && this.existingConfiguration) {
				configurationStore.setConfigurationItem(this.existingConfiguration)
				navigationStore.setModal('previewConfiguration')
			} else {
				this.$emit('preview-update', config)
			}
		},
	},
}

/**
 * The Preview Update action, shown when an update is available.
 *
 * @param {object} card The configuration card
 * @return {object} The action
 */
function previewUpdateAction(card) {
	return {
		label: t('openregister', 'Preview update'),
		icon: EyeOutline,
		run: () => card.handlePreviewUpdate(),
		hidden: !card.hasUpdateAvailable,
	}
}

/**
 * The Check Version action, shown for a remote configuration.
 *
 * @param {object} card The configuration card
 * @return {object} The action
 */
function checkVersionAction(card) {
	return {
		label: t('openregister', 'Check version'),
		icon: Sync,
		run: () => card.handleCheckVersion(),
		hidden: !card.isRemoteConfiguration,
	}
}

/**
 * The Export action.
 *
 * @param {object} card The configuration card
 * @return {object} The action
 */
function exportAction(card) {
	return {
		label: t('openregister', 'Export'),
		icon: Download,
		run: () => card.handleExport(),
	}
}

/**
 * The Publish (or Update Published) action, shown for a published or a local
 * configuration.
 *
 * @param {object} card The configuration card
 * @return {object} The action
 */
function publishAction(card) {
	return {
		label: card.isPublished ? 'Update Published' : 'Publish',
		icon: CloudUploadOutline,
		run: () => card.handlePublish(),
		hidden: !card.isPublished && !card.isLocalConfiguration,
	}
}

/**
 * The Publish to GitLab action, shown for a local configuration only: the
 * server publishes local configurations and refuses any other.
 *
 * @param {object} card The configuration card
 * @return {object} The action
 * @spec openspec/changes/archive/2026-11-30-capability-rows-verified-b/tasks.md#task-2.1
 */
function gitlabPublishAction(card) {
	return {
		label: t('openregister', 'Publish configuration to GitLab'),
		icon: CloudUploadOutline,
		run: () => card.handlePublishGitLab(),
		hidden: !card.isLocalConfiguration,
	}
}

/**
 * A minimal stand-in for an imported configuration the store does not hold,
 * with what the card needs for display and version checks.
 *
 * @param {object} card The configuration card
 * @return {object} The configuration
 */
function importedStandIn(card) {
	const discovered = card.configuration
	return {
		id: card.importedConfigId,
		app: card.appId,
		title: discovered.config?.title || card.appId,
		description: discovered.config?.description || '',
		sourceType: 'github', // Assume github for discovered configs
		isLocal: false,
		...discoveredSyncInfo(discovered),
	}
}

/**
 * The version and GitHub sync details of a discovered configuration.
 *
 * @param {object} discovered The discovered configuration
 * @return {object} The details
 */
function discoveredSyncInfo(discovered) {
	return {
		// Version info from discovered config
		localVersion: discovered.config?.version || null,
		remoteVersion: null, // Will be fetched on check
		// GitHub sync info
		githubRepo: discovered.repository,
		githubBranch: discovered.branch || 'main',
		githubPath: discovered.path,
		syncEnabled: true,
	}
}

/**
 * A local configuration with the repository metadata of its discovery, keeping
 * its own isLocal and sourceType where it has them.
 *
 * @param {object} existing The local configuration
 * @param {object} discovered The discovered configuration
 * @return {object} The configuration to display
 */
function withDiscoveredMetadata(existing, discovered) {
	return {
		...existing,
		repository: discovered.repository, // Full repo name (owner/repo)
		organization: discovered.organization,
		stars: discovered.stars,
		url: discovered.url,
		owner: discovered.owner, // Repository owner
		repo: discovered.repo, // Repository name
		// Ensure isLocal and sourceType are preserved
		isLocal: existing.isLocal ?? discovered.isLocal,
		sourceType: existing.sourceType ?? discovered.sourceType,
	}
}

/**
 * The owner/repo a GitHub source URL points at, if it is one.
 *
 * @param {string} sourceUrl The source URL
 * @return {string|null} The repository, or null for another URL
 */
function githubRepoIn(sourceUrl) {
	const githubMatch = sourceUrl.match(/github\.com\/([^/]+\/[^/]+)/)
	if (githubMatch) {
		return githubMatch[1].replace(/\/blob\/.*$/, '')
	}
	return null
}
</script>

<style scoped lang="scss">
@use '../../styles/common.scss' as *;

.configurationCard {
	border: 2px solid var(--color-border);
	border-radius: 8px;
	padding: 16px;
	display: flex;
	flex-direction: column;
	gap: 12px;
	transition: all 0.2s;
	background-color: var(--color-main-background);
}

.configurationCard:hover {
	border-color: var(--color-primary);
	box-shadow: 0 2px 8px rgba(0, 0, 0, 0.1);
}

.configurationCard--imported {
	/* Base imported style - will be overridden by local/external */
}

/* Local configuration card (orange border) */
.configurationCard--local {
	border-color: var(--color-warning);
	background-color: rgba(var(--color-warning-rgb), 0.05);
}

.configurationCard--local:hover {
	border-color: var(--color-warning);
	box-shadow: 0 2px 8px rgba(var(--color-warning-rgb), 0.2);
}

/* External configuration card (green border) */
.configurationCard--external {
	border-color: var(--color-success);
	background-color: rgba(var(--color-success-rgb), 0.05);
}

.configurationCard--external:hover {
	border-color: var(--color-success);
	box-shadow: 0 2px 8px rgba(var(--color-success-rgb), 0.2);
}

.cardHeader {
	display: flex;
	align-items: center;
	gap: 12px;
	justify-content: space-between;
}

.cardHeader h2 {
	margin: 0;
	font-size: 1.1em;
	flex: 1;
	display: flex;
	align-items: center;
	gap: 8px;
	flex-wrap: wrap;
}

.configurationDetails {
	margin-top: 0.5rem;
}

.configurationDescription {
	color: var(--color-text-lighter);
	font-size: 0.9em;
	margin: 0 0 1rem 0;
	line-height: 1.5;
}

.cardMeta {
	display: flex;
	flex-wrap: wrap;
	gap: 12px;
	padding-top: 8px;
	border-top: 1px solid var(--color-border);
}

.metaItem {
	display: flex;
	align-items: center;
	gap: 4px;
	font-size: 0.85em;
	color: var(--color-text-maxcontrast);
}

.metaLink {
	color: var(--color-primary);
	text-decoration: none;
	transition: all 0.2s;
}

.metaLink:hover {
	color: var(--color-primary-element);
	text-decoration: underline;
}

.configurationInfo {
	display: flex;
	flex-direction: column;
	gap: 0.5rem;
}

.configurationInfoItem {
	display: flex;
	gap: 0.5rem;
}

.configurationInfoItem strong {
	min-width: 120px;
}

.urlText {
	font-family: monospace;
	font-size: 0.9em;
	color: var(--color-primary);
	word-break: break-all;
}

.badge-success {
	display: inline-block;
	padding: 2px 8px;
	border-radius: 10px;
	background-color: var(--color-success);
	color: white;
	font-size: 0.85em;
	font-weight: 500;
}

/* Configuration Badges */
.configBadge {
	display: inline-flex;
	align-items: center;
	gap: 4px;
	padding: 2px 8px;
	border-radius: 12px;
	font-size: 0.75em;
	font-weight: 600;
	vertical-align: middle;
}

/* Local configuration badge (orange/warning) */
.configBadge--local {
	background-color: var(--color-warning);
	color: var(--color-main-background);
}

/* External configuration badge (green/success) */
.configBadge--external {
	background-color: var(--color-success);
	color: white;
}

/* App source badge (gray/secondary) */
.configBadge--app {
	background-color: var(--color-background-dark);
	color: var(--color-text-lighter);
	text-transform: uppercase;
}

/* Discovered badge */
.configBadge--discovered {
	background-color: var(--color-primary-element-light);
	color: var(--color-primary-element-text);
}

/* Sync status badges */
@include config-badge-sync-success-rules;
@include config-badge-sync-idle;

/* Update available badge */
@include config-badge-update;

/* Published badge (red/error) */
.configBadge--published {
	background-color: var(--color-error);
	color: white;
}

@media (prefers-reduced-motion: reduce) {
	.configurationCard,
	.metaLink {
		transition: none;
	}
}
</style>
