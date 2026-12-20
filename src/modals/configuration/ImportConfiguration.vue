<script setup>
import { translatePlural as n, translate as t } from '@nextcloud/l10n'
import {
	configurationStore,
	navigationStore,
	registerStore,
	schemaStore,
} from '../../store/store.js'
</script>

<template>
	<CnDialog
		v-if="navigationStore.modal === 'importConfiguration'"
		:name="t('openregister', 'Import configuration')"
		size="large"
		:noClose="loading"
		@update:open="closeModal">
		<NcNoteCard v-if="success" type="success">
			<p>{{ successMessage }}</p>
		</NcNoteCard>

		<NcNoteCard v-if="error" type="error">
			<p>{{ error }}</p>
		</NcNoteCard>

		<div class="tabContainer">
			<AppTabs v-model="activeTab" contentClass="mt-3" justified>
				<!-- Discover Tab -->
				<AppTab active>
					<template #title>
						<Magnify :size="16" />
						<span>{{ t('openregister', 'Discover') }}</span>
					</template>
					<div class="tabContent">
						<p class="tabDescription">
							{{
								t(
									'openregister',
									'Search GitHub and GitLab for OpenRegister configurations created by the community.',
								)
							}}
						</p>

						<!-- Token Warning -->
						<NcNoteCard
							v-if="!hasGithubToken || !hasGitlabToken"
							type="warning">
							<p>
								<strong>{{ getTokenWarningTitle() }}</strong><br />
								{{ getTokenWarningMessage() }}
							</p>
							<p style="margin-top: 8px">
								<a
									:href="settingsUrl"
									target="_blank"
									style="
										color: var(--color-primary-element);
										font-weight: 600;
									">
									→
									{{
										t(
											'openregister',
											'Configure API tokens in settings',
										)
									}}
								</a>
							</p>
						</NcNoteCard>

						<div class="searchContainer">
							<NcTextField
								v-model="searchQuery"
								:label="t('openregister', 'Search configurations')"
								:placeholder="
									t(
										'openregister',
										'Enter search terms or leave empty to browse all',
									)
								"
								@keyup.enter="searchConfigurations">
								<Magnify :size="20" />
							</NcTextField>

							<NcButton
								class="github-button"
								:disabled="!hasGithubToken || searchLoading"
								@click="
									() => {
										searchSource = 'github'
										searchConfigurations()
									}
								">
								<template #icon>
									<Github :size="20" />
								</template>
								{{ t('openregister', 'Search GitHub') }}
							</NcButton>

							<NcButton
								class="gitlab-button"
								:disabled="!hasGitlabToken || searchLoading"
								@click="
									() => {
										searchSource = 'gitlab'
										searchConfigurations()
									}
								">
								<template #icon>
									<Gitlab :size="20" />
								</template>
								{{ t('openregister', 'Search GitLab') }}
							</NcButton>
						</div>

						<!-- Individual Token Warnings -->
						<div
							v-if="!hasGithubToken || !hasGitlabToken"
							class="token-warnings">
							<div v-if="!hasGithubToken" class="token-warning-item">
								<Github :size="16" />
								<span v-if="githubTokenRefusal">{{
									t(
										'openregister',
										'GitHub token test failed: {message}',
										{ message: githubTokenRefusal },
									)
								}}</span>
								<span v-else>{{
									t(
										'openregister',
										'GitHub token not configured, search disabled',
									)
								}}</span>
							</div>
							<div v-if="!hasGitlabToken" class="token-warning-item">
								<Gitlab :size="16" />
								<span v-if="gitlabTokenRefusal">{{
									t(
										'openregister',
										'GitLab token test failed: {message}',
										{ message: gitlabTokenRefusal },
									)
								}}</span>
								<span v-else>{{
									t(
										'openregister',
										'GitLab token not configured, search disabled',
									)
								}}</span>
							</div>
						</div>

						<NcLoadingIcon v-if="searchLoading" :size="64" />

						<!-- Search Error -->
						<NcNoteCard v-else-if="searchError" type="error">
							<p>
								<strong>{{
									t('openregister', 'Search failed')
								}}</strong>
							</p>
							<p>{{ searchError }}</p>
						</NcNoteCard>

						<div
							v-else-if="searchResults.length > 0"
							class="resultsGrid">
							<ConfigurationCard
								v-for="(result, index) in searchResults"
								:key="index"
								:configuration="result"
								@import="importDiscoveredConfiguration(result)"
								@checkVersion="handleCheckVersion" />
						</div>

						<NcEmptyContent
							v-else-if="hasSearched"
							:name="t('openregister', 'No configurations found')"
							:description="
								t(
									'openregister',
									'Try other search terms or another source.',
								)
							">
							<template #icon>
								<Magnify :size="64" />
							</template>
						</NcEmptyContent>
					</div>
				</AppTab>

				<!-- GitHub/GitLab Tab -->
				<AppTab>
					<template #title>
						<Github :size="16" />
						<!-- eslint-disable-next-line vue/no-bare-strings-in-template -- two product names -->
						<span>GitHub / GitLab</span>
					</template>
					<div class="tabContent">
						<p class="tabDescription">
							{{
								t(
									'openregister',
									'Import a configuration from a specific GitHub or GitLab repository and branch.',
								)
							}}
						</p>

						<NcSelect
							v-model="repoSource"
							:options="['GitHub', 'GitLab']"
							:inputLabel="t('openregister', 'Source platform')" />

						<NcTextField
							v-if="repoSource === 'GitHub'"
							v-model="repoOwner"
							:label="t('openregister', 'Repository owner')"
							placeholder="e.g., ConductionNL" />

						<NcTextField
							v-if="repoSource === 'GitLab'"
							v-model="repoNamespace"
							:label="t('openregister', 'Namespace')"
							placeholder="e.g., conduction" />

						<NcTextField
							v-model="repoName"
							:label="
								repoSource === 'GitHub'
									? t('openregister', 'Repository name')
									: t('openregister', 'Project name')
							"
							placeholder="e.g., openregister" />

						<NcButton
							:disabled="!canFetchBranches"
							@click="fetchBranches">
							<template #icon>
								<SourceBranch :size="20" />
							</template>
							{{ t('openregister', 'Load branches') }}
						</NcButton>

						<NcSelect
							v-if="branches.length !== 0"
							v-model="selectedBranch"
							:options="branches"
							:inputLabel="t('openregister', 'Branch')"
							@update:modelValue="fetchConfigurationFiles" />

						<div v-if="configFiles.length > 0" class="filesGrid">
							<div
								v-for="file in configFiles"
								:key="file.path"
								class="fileCard"
								:class="{ selected: selectedFile === file }"
								role="button"
								tabindex="0"
								:aria-pressed="selectedFile === file"
								@click="selectedFile = file"
								@keydown.enter="selectedFile = file"
								@keydown.space.prevent="selectedFile = file">
								<h4>{{ file.config.title }}</h4>
								<p class="fileDescription">
									{{ file.config.description || 'No description' }}
								</p>
								<span class="filePath">{{ file.path }}</span>
								<span class="fileVersion">{{
									'v' + file.config.version
								}}</span>
							</div>
						</div>
					</div>
				</AppTab>

				<!-- URL Tab -->
				<AppTab>
					<template #title>
						<LinkVariant :size="16" />
						<span>{{ t('openregister', 'Import from URL') }}</span>
					</template>
					<div class="tabContent">
						<p class="tabDescription">
							{{
								t(
									'openregister',
									'Import a configuration from a direct URL. The URL must point to a valid OpenRegister JSON file.',
								)
							}}
						</p>

						<NcTextField
							v-model="importUrl"
							:label="t('openregister', 'Configuration URL')"
							placeholder="https://example.com/config.json"
							@update:modelValue="urlError = null" />

						<NcNoteCard v-if="urlError" type="warning">
							<p>{{ urlError }}</p>
						</NcNoteCard>
					</div>
				</AppTab>

				<!-- File Upload Tab -->
				<AppTab>
					<template #title>
						<FileUpload :size="16" />
						<span>{{ t('openregister', 'Import from file') }}</span>
					</template>
					<div class="tabContent">
						<p class="tabDescription">
							{{
								t(
									'openregister',
									'Upload a configuration JSON file from your computer.',
								)
							}}
						</p>

						<!-- Only a button while the zone is empty: once a file is picked the
							click handler is inert and the body contains a real "Clear" button,
							which role="button" would hide (children-presentational). The zone is
							then named by its visible text in both states, so no aria-label. -->
						<div
							class="fileUploadZone"
							:class="{ dragover: isDragging }"
							:role="selectedUploadFile ? null : 'button'"
							:tabindex="selectedUploadFile ? null : 0"
							@click="!selectedUploadFile && $refs.fileInput.click()"
							@keydown.enter="
								!selectedUploadFile && $refs.fileInput.click()
							"
							@keydown.space.prevent="
								!selectedUploadFile && $refs.fileInput.click()
							"
							@drop.prevent="handleFileDrop"
							@dragover.prevent="isDragging = true"
							@dragleave.prevent="isDragging = false">
							<input
								id="configFileInput"
								ref="fileInput"
								type="file"
								accept=".json,application/json"
								style="display: none"
								@change="handleFileSelect" />

							<FileUpload :size="48" class="uploadIcon" />

							<p v-if="!selectedUploadFile" class="uploadText">
								<strong>{{
									t(
										'openregister',
										'Drop the configuration file here',
									)
								}}</strong><br />
								{{
									t('openregister', 'or click anywhere to browse')
								}}
							</p>

							<div v-else class="selectedFileInfo">
								<Check :size="32" class="checkIcon" />
								<p>
									<strong>{{ selectedUploadFile.name }}</strong>
								</p>
								<p class="fileSize">
									{{ formatFileSize(selectedUploadFile.size) }}
								</p>
								<NcButton @click.stop="clearFileSelection">
									<template #icon>
										<Cancel :size="20" />
									</template>
									{{ t('openregister', 'Clear') }}
								</NcButton>
							</div>
						</div>

						<NcNoteCard v-if="fileError" type="error">
							<p>{{ fileError }}</p>
						</NcNoteCard>
					</div>
				</AppTab>
			</AppTabs>
		</div>

		<!-- Synchronization Settings - Always Visible -->
		<div v-if="!success" class="syncSettings">
			<h4>{{ t('openregister', 'Synchronization settings') }}</h4>
			<NcCheckboxRadioSwitch
				:modelValue="syncEnabled"
				type="switch"
				@update:modelValue="syncEnabled = $event">
				{{ t('openregister', 'Enable automatic synchronization') }}
			</NcCheckboxRadioSwitch>

			<NcTextField
				v-if="syncEnabled"
				v-model="syncInterval"
				type="number"
				:label="t('openregister', 'Sync interval (hours)')"
				placeholder="24"
				:min="1"
				:max="168">
				<template #helper>
					{{
						t(
							'openregister',
							'How often to check for updates (1-168 hours)',
						)
					}}
				</template>
			</NcTextField>
		</div>

		<template #actions>
			<CloseCancelButton
				:label="t('openregister', 'Cancel')"
				:disabled="loading"
				@click="closeModal" />
			<NcButton
				:disabled="loading || !canImport"
				variant="primary"
				@click="performImport">
				<template #icon>
					<NcLoadingIcon v-if="loading" :size="20" />
					<Import v-else :size="20" />
				</template>
				{{ t('openregister', 'Import') }}
			</NcButton>
		</template>
	</CnDialog>
</template>

<script>
import { CnDialog } from '@conduction/nextcloud-vue'
import axios from '@nextcloud/axios'
import { generateUrl } from '@nextcloud/router'
import {
	NcButton,
	NcCheckboxRadioSwitch,
	NcEmptyContent,
	NcLoadingIcon,
	NcNoteCard,
	NcSelect,
	NcTextField,
} from '@nextcloud/vue'
import Cancel from 'vue-material-design-icons/Cancel.vue'
import Check from 'vue-material-design-icons/Check.vue'
import FileUpload from 'vue-material-design-icons/FileUpload.vue'
import Github from 'vue-material-design-icons/Github.vue'
import Gitlab from 'vue-material-design-icons/Gitlab.vue'
import Import from 'vue-material-design-icons/Import.vue'
import LinkVariant from 'vue-material-design-icons/LinkVariant.vue'
import Magnify from 'vue-material-design-icons/Magnify.vue'
import SourceBranch from 'vue-material-design-icons/SourceBranch.vue'
import ConfigurationCard from '../../components/cards/ConfigurationCard.vue'
import CloseCancelButton from '../../components/shared/CloseCancelButton.vue'
import AppTab from '../../components/tabs/AppTab.vue'
import AppTabs from '../../components/tabs/AppTabs.vue'
import { checkConfigurationVersion } from '../../services/configurationDisplay.js'
import {
	discoverTabState,
	importDialogState,
	repositoryTabState,
	syncSettings,
	tokenAvailability,
	urlAndUploadTabState,
} from './importConfigurationState.js'

/**
 * Import a discovered configuration from GitHub (a result with a repository) or GitLab.
 *
 * @param {object} result The discovered configuration
 * @return {Promise<void>}
 */
async function importDiscovered(result) {
	if (result.repository) {
		await configurationStore.importFromGitHub(gitHubImportOf(result))
		return
	}
	await configurationStore.importFromGitLab(gitLabImportOf(result))
}

/**
 * The GitHub import of a discovered configuration: its repository, path and ref (main by default), synced daily.
 *
 * @param {object} result The discovered configuration, with `owner/repo` in its repository
 * @return {object} The parameters of configurationStore.importFromGitHub
 */
function gitHubImportOf(result) {
	const [owner, repo] = result.repository.split('/')
	return {
		owner,
		repo,
		path: result.path,
		branch: result.ref || 'main',
		syncEnabled: true,
		syncInterval: 24,
	}
}

/**
 * The GitLab import of a discovered configuration: its project, path and ref (main by default), synced daily.
 *
 * @param {object} result The discovered configuration, with a namespace and project
 * @return {object} The parameters of configurationStore.importFromGitLab
 */
function gitLabImportOf(result) {
	return {
		namespace: result.namespace,
		project: result.project,
		path: result.path,
		ref: result.ref || 'main',
		syncEnabled: true,
		syncInterval: 24,
	}
}

/**
 * Reload the configuration, register and schema lists after an import.
 *
 * @return {Promise<Array>}
 */
function refreshImportedLists() {
	return Promise.all([
		configurationStore.refreshConfigurationList(),
		registerStore.refreshRegisterList(),
		schemaStore.refreshSchemaList(),
	])
}

/**
 * Whether a text is a URL.
 *
 * @param {string} value The text
 * @return {boolean} True for a valid URL
 */
function isValidUrl(value) {
	try {
		return Boolean(new URL(value).href)
	} catch {
		return false
	}
}

/**
 * A branch as a select option.
 *
 * @param {object} branch The branch
 * @return {{id: string, label: string}} The option
 */
function branchOption(branch) {
	return { id: branch.name, label: branch.name }
}

export default {
	name: 'ImportConfiguration',
	components: {
		CnDialog,
		NcButton,
		NcLoadingIcon,
		NcNoteCard,
		NcCheckboxRadioSwitch,
		AppTabs,
		AppTab,
		NcTextField,
		NcSelect,
		NcEmptyContent,
		ConfigurationCard,
		// Icons
		Cancel,
		CloseCancelButton,
		Import,
		Magnify,
		Github,
		Gitlab,
		SourceBranch,
		LinkVariant,
		FileUpload,
		Check,
	},

	data() {
		return {
			...importDialogState(),
			...tokenAvailability(),
			...discoverTabState(),
			...repositoryTabState(),
			...urlAndUploadTabState(),
			// Sync settings (shared)
			...syncSettings(),
		}
	},

	computed: {
		/**
		 * @spec exclude Computed deep-link to the admin api-tokens settings page; UI presentation helper.
		 */
		settingsUrl() {
			return (
				window.location.origin
				+ '/index.php/settings/admin/openregister#api-tokens'
			)
		},

		/**
		 * @spec exclude Computed form-enablement guard for the fetch-branches button; UI validation helper.
		 */
		canFetchBranches() {
			if (this.repoSource === 'GitHub') {
				return this.repoOwner && this.repoName
			}
			return this.repoNamespace && this.repoName
		},

		/**
		 * @spec exclude Computed per-tab form-enablement guard for the import button; UI validation helper.
		 */
		canImport() {
			// Tab 0: Discover (imports are handled per-card, not via main button)
			// Tab 1: GitHub/GitLab
			if (this.activeTab === 1) {
				return this.selectedFile !== null
			}
			// Tab 2: URL
			if (this.activeTab === 2) {
				return this.importUrl !== ''
			}
			// Tab 3: File Upload
			if (this.activeTab === 3) {
				return this.selectedUploadFile !== null
			}
			return false
		},
	},

	async mounted() {
		await this.checkTokenAvailability()
	},

	methods: {
		handleCheckVersion: checkConfigurationVersion,

		/**
		 * Check if API tokens are configured
		 *
		 * @spec exclude On-mount fetch of masked api-token presence to toggle UI warnings; modal init plumbing.
		 */
		async checkTokenAvailability() {
			if (!(await readTokenPresence(this))) {
				return
			}

			// A saved token can be expired or revoked: ask the forge before offering search
			await Promise.all([
				this.hasGithubToken ? this.verifySavedToken('github') : null,
				this.hasGitlabToken ? this.verifySavedToken('gitlab') : null,
			])
		},

		/**
		 * Test the saved token of one forge; a refused token disables that forge's search.
		 * Only a refusal (HTTP 400) counts: a test the user may not run or that
		 * cannot be reached leaves the token as configured.
		 *
		 * @param {string} service 'github' or 'gitlab'
		 * @spec exclude On-mount probe of the saved forge token to toggle UI warnings; modal init plumbing.
		 */
		async verifySavedToken(service) {
			const has = service === 'github' ? 'hasGithubToken' : 'hasGitlabToken'
			const refusal = service + 'TokenRefusal'
			const answer = await tokenTestAnswer(service)
			if (answer?.success === false) {
				this[has] = false
				this[refusal] = refusalReason(answer.message)
			}
		},

		/**
		 * Get token warning title based on which tokens are missing
		 *
		 * @return {string}
		 * @spec exclude Computes a warning-banner title string from token-presence flags; UI presentation helper.
		 */
		getTokenWarningTitle() {
			if (!this.hasGithubToken && !this.hasGitlabToken) {
				return 'API Tokens Not Configured'
			} else if (!this.hasGithubToken) {
				return 'GitHub Token Not Configured'
			} else {
				return 'GitLab Token Not Configured'
			}
		},

		/**
		 * Get token warning message based on which tokens are missing
		 *
		 * @return {string}
		 * @spec exclude Computes a warning-banner message string from token-presence flags; UI presentation helper.
		 */
		getTokenWarningMessage() {
			if (!this.hasGithubToken && !this.hasGitlabToken) {
				return 'Discovery requires API tokens for GitHub and/or GitLab. Configure your tokens in the settings to enable search.'
			} else if (!this.hasGithubToken) {
				return 'GitHub token is not configured. Configure your GitHub token in the settings to enable GitHub search.'
			} else {
				return 'GitLab token is not configured. Configure your GitLab token in the settings to enable GitLab search.'
			}
		},

		/**
		 * @spec exclude Modal close handler resetting navigationStore.modal and form state; UI plumbing.
		 */
		closeModal() {
			navigationStore.setModal(false)
			this.resetForm()
		},

		/**
		 * @spec exclude Resets all local form/search/upload state to defaults; UI plumbing.
		 */
		resetForm() {
			clearOutcome(this)
			clearSearch(this)
			clearRepository(this)
			clearUrlAndUpload(this)
			this.syncEnabled = true
			this.syncInterval = 24
		},

		/**
		 * @spec exclude Discover-tab search handler delegating to configurationStore.discoverConfigurations; UI search plumbing.
		 */
		async searchConfigurations() {
			beginSearch(this)
			try {
				this.searchResults = await configurationStore.discoverConfigurations(
					this.searchSource,
					this.searchQuery,
				)
			} catch (error) {
				showSearchFailure(this, error)
			} finally {
				this.searchLoading = false
			}
		},

		/**
		 * @param {object} result
		 * @spec exclude Per-card import handler dispatching to configurationStore.importFromGitHub/GitLab and refreshing lists; UI orchestration plumbing.
		 */
		async importDiscoveredConfiguration(result) {
			this.beginImport()

			try {
				await importDiscovered(result)
				await completeImport(
					this,
					t('openregister', 'Configuration imported successfully'),
				)
			} catch (error) {
				showDiscoveredImportFailure(this, error)
				// Always refresh all lists to update UI
				await refreshImportedLists()
			} finally {
				this.loading = false
			}
		},

		/**
		 * @spec exclude Fetches repo branches via configurationStore.getBranches to populate the branch select; UI form-loading plumbing.
		 */
		async fetchBranches() {
			this.loading = true
			this.error = null
			this.clearRepositoryChoice()

			try {
				const branches = await this.requestBranches()
				this.branches = branches.map(branchOption)
				await this.selectDefaultBranch(branches)
			} catch (error) {
				this.error =
					error.message || t('openregister', 'Failed to load branches')
			} finally {
				this.loading = false
			}
		},

		/**
		 * Ask the chosen source for the repository's branches.
		 *
		 * @return {Promise<Array<object>>} The branches
		 */
		requestBranches() {
			return configurationStore.getBranches(
				this.repoSource.toLowerCase(),
				this.repositoryParams(),
			)
		},

		/**
		 * Forget the branches and files of the previous repository.
		 *
		 * @return {void}
		 */
		clearRepositoryChoice() {
			this.branches = []
			this.selectedBranch = null
			clearFileChoice(this)
		},

		/**
		 * Pre-select the default (or main/master) branch when there is one,
		 * and list its configuration files.
		 *
		 * @param {Array<object>} branches The repository's branches
		 * @return {Promise<void>}
		 */
		async selectDefaultBranch(branches) {
			const defaultBranch = branches.find(
				(b) => b.default || b.name === 'main' || b.name === 'master',
			)
			if (defaultBranch) {
				this.selectedBranch = branchOption(defaultBranch)
				await this.fetchConfigurationFiles()
			}
		},

		/**
		 * The repository as the chosen source names it.
		 *
		 * @return {object} GitHub owner and repo, or GitLab namespace and project
		 */
		repositoryParams() {
			return this.repoSource === 'GitHub'
				? { owner: this.repoOwner, repo: this.repoName }
				: { namespace: this.repoNamespace, project: this.repoName }
		},

		/**
		 * The repository and the selected branch, as the chosen source names them.
		 *
		 * @return {object} The repository with its GitHub branch or GitLab ref
		 */
		branchParams() {
			const branch = this.selectedBranch.id
			return this.repoSource === 'GitHub'
				? { ...this.repositoryParams(), branch }
				: { ...this.repositoryParams(), ref: branch }
		},

		/**
		 * @spec exclude Fetches config files for the selected branch via configurationStore.getConfigurationFiles; UI form-loading plumbing.
		 */
		async fetchConfigurationFiles() {
			if (!this.selectedBranch) return

			this.loading = true
			this.error = null
			clearFileChoice(this)

			try {
				this.configFiles = await this.requestConfigurationFiles()
			} catch (error) {
				this.error =
					error.message
					|| t('openregister', 'Failed to fetch configuration files')
			} finally {
				this.loading = false
			}
		},

		/**
		 * Ask the chosen source for the configuration files on the selected branch.
		 *
		 * @return {Promise<Array<object>>} The configuration files
		 */
		requestConfigurationFiles() {
			return configurationStore.getConfigurationFiles(
				this.repoSource.toLowerCase(),
				this.branchParams(),
			)
		},

		/**
		 * Show the busy state and clear the last error before an import.
		 *
		 * @spec exclude Import state reset; UI plumbing.
		 * @return {void}
		 */
		beginImport() {
			this.loading = true
			this.error = null
		},

		/**
		 * @spec exclude Main import-button handler dispatching per-tab to configurationStore import actions and refreshing lists; UI orchestration plumbing.
		 */
		async performImport() {
			this.beginImport()

			try {
				const message = await this.importFromTab()
				if (message !== false) {
					await completeImport(this, message)
				}
			} catch (error) {
				this.error =
					error.message
					|| t('openregister', 'Failed to import configuration')
			} finally {
				this.loading = false
			}
		},

		/**
		 * Import from the active tab: 1 a repository, 2 a URL, 3 a file.
		 *
		 * @spec exclude Per-tab import dispatch for the import button; UI orchestration plumbing.
		 * @return {Promise<string|false|undefined>} The success message, false when the URL is not valid, undefined for another tab
		 */
		async importFromTab() {
			if (this.activeTab === 1) {
				await this.importFromRepository()
				return `Configuration imported from ${this.repoSource}!`
			}
			if (this.activeTab === 2) {
				return this.importFromUrlTab()
			}
			if (this.activeTab === 3) {
				await this.importFromFile()
				return 'Configuration imported from file!'
			}
			return undefined
		},

		/**
		 * Import the selected file from the chosen GitHub or GitLab repository.
		 *
		 * @spec exclude Repository-tab import delegating to configurationStore.importFromGitHub/GitLab; UI orchestration plumbing.
		 * @return {Promise<void>}
		 */
		async importFromRepository() {
			const params = {
				...this.branchParams(),
				path: this.selectedFile.path,
				syncEnabled: this.syncEnabled,
				syncInterval: parseInt(this.syncInterval),
			}

			if (this.repoSource === 'GitHub') {
				await configurationStore.importFromGitHub(params)
			} else {
				await configurationStore.importFromGitLab(params)
			}
		},

		/**
		 * Import from the entered URL, or mark the URL as not valid.
		 *
		 * @spec exclude URL-tab import delegating to configurationStore.importFromUrl; UI orchestration plumbing.
		 * @return {Promise<string|false>} The success message, or false when the URL is not valid
		 */
		async importFromUrlTab() {
			if (!isValidUrl(this.importUrl)) {
				this.urlError = t('openregister', 'Please enter a valid URL')
				this.loading = false
				return false
			}

			await configurationStore.importFromUrl({
				url: this.importUrl,
				syncEnabled: this.syncEnabled,
				syncInterval: parseInt(this.syncInterval),
			})

			return 'Configuration imported from URL!'
		},

		/**
		 * @param {Event} event
		 * @spec exclude File-input change handler passing the picked file to validateAndSetFile; UI file-picker plumbing.
		 */
		handleFileSelect(event) {
			const file = event.target.files[0]
			if (file) {
				this.validateAndSetFile(file)
			}
		},

		/**
		 * @param {DragEvent} event
		 * @spec exclude Drag-drop handler passing the dropped file to validateAndSetFile; UI file-picker plumbing.
		 */
		handleFileDrop(event) {
			this.isDragging = false
			const file = event.dataTransfer.files[0]
			if (file) {
				this.validateAndSetFile(file)
			}
		},

		/**
		 * @param {File} file
		 * @spec exclude Client-side JSON-type/size validation before accepting an upload file; UI validation helper.
		 */
		validateAndSetFile(file) {
			this.fileError = null

			// Validate file type
			if (!file.name.endsWith('.json')) {
				this.fileError = t('openregister', 'Please upload a JSON file')
				return
			}

			// Validate file size (max 10MB)
			if (file.size > 10 * 1024 * 1024) {
				this.fileError = t('openregister', 'File is too large (max 10MB)')
				return
			}

			this.selectedUploadFile = file
		},

		/**
		 * @spec exclude Clears the selected upload file and resets the file input; UI file-picker plumbing.
		 */
		clearFileSelection() {
			this.selectedUploadFile = null
			this.fileError = null
			if (this.$refs.fileInput) {
				this.$refs.fileInput.value = ''
			}
		},

		/**
		 * @param {number} bytes
		 * @spec exclude Human-readable byte-size formatter for the file display; UI presentation helper.
		 */
		formatFileSize(bytes) {
			if (bytes < 1024) return bytes + ' B'
			if (bytes < 1024 * 1024) return (bytes / 1024).toFixed(1) + ' KB'
			return (bytes / (1024 * 1024)).toFixed(1) + ' MB'
		},

		/**
		 * @spec exclude Uploads the selected JSON file to the configurations/import endpoint; modal-local import call, list refresh handled by performImport.
		 */
		async importFromFile() {
			const response = await postUploadedConfiguration(
				uploadFormData(this.selectedUploadFile),
			)

			if (response.data.error) {
				throw new Error(response.data.error)
			}

			return response.data
		},
	},
}

/**
 * Read which forge tokens the settings hold; when they cannot be read, assume none.
 *
 * @param {object} modal The import modal
 * @return {Promise<boolean>} True when the settings were read
 */
async function readTokenPresence(modal) {
	try {
		const response = await axios.get(
			generateUrl('/apps/openregister/api/v1/settings/api-tokens'),
		)
		modal.hasGithubToken = isSetToken(response.data.github_token)
		modal.hasGitlabToken = isSetToken(response.data.gitlab_token)
		return true
	} catch {
		modal.hasGithubToken = false
		modal.hasGitlabToken = false
		return false
	}
}

/**
 * What the test of a saved forge token answered: the answer of a passed test or
 * of a refusal (HTTP 400), nothing when the test could not be run.
 *
 * @param {string} service 'github' or 'gitlab'
 * @return {Promise<object|undefined>} The answer
 */
async function tokenTestAnswer(service) {
	try {
		const response = await axios.post(
			generateUrl(
				'/apps/openregister/api/v1/settings/api-tokens/test/' + service,
			),
			{},
		)
		return response.data
	} catch (error) {
		return error?.response?.status === 400 ? error.response.data : undefined
	}
}

/**
 * Show a running search with no results and no error yet.
 *
 * @param {object} modal The import modal
 * @return {void}
 */
function beginSearch(modal) {
	modal.searchLoading = true
	modal.hasSearched = true
	modal.error = null
	modal.searchError = null
	modal.searchResults = []
}

/**
 * Show an import as done: its message when there is one, the refreshed lists,
 * and close the modal after a moment.
 *
 * @param {object} modal The import modal
 * @param {string|undefined} message The success message, or nothing to keep the current one
 * @return {Promise<void>}
 */
async function completeImport(modal, message) {
	if (message) {
		modal.successMessage = message
	}
	modal.success = true
	// Refresh all lists to show newly imported entities
	await refreshImportedLists()
	setTimeout(() => modal.closeModal(), 1500)
}

/**
 * Show why a discovered configuration did not import, except that it already
 * exists: the result card shows that.
 *
 * @param {object} modal The import modal
 * @param {Error} error What the import threw
 * @return {void}
 */
function showDiscoveredImportFailure(modal, error) {
	const errorMessage =
		error.message || t('openregister', 'Failed to import configuration')
	if (!errorMessage.includes('already exists')) {
		modal.error = errorMessage
	}
}

/**
 * Forget the configuration files of the previous branch.
 *
 * @param {object} modal The import modal
 * @return {void}
 */
function clearFileChoice(modal) {
	modal.configFiles = []
	modal.selectedFile = null
}

/**
 * Whether the settings hold a token: the backend returns masked tokens, so
 * only their presence is checked.
 *
 * @param {string|undefined} token The masked token
 * @return {boolean} True when set
 */
function isSetToken(token) {
	return !!(token && token.length > 0)
}

/**
 * The forge's reason for refusing a token, without the server's own
 * 'GitHub token test failed: ' prefix (the template adds a translated one).
 *
 * @param {string|undefined} message The server message
 * @return {string} The reason, never empty
 */
function refusalReason(message) {
	const reason = String(message || '')
		.replace(/^Git(Hub|Lab) token test failed:\s*/, '')
		.trim()
	return reason || '?'
}

/**
 * Clear the modal's outcome: not loading, no success or error.
 *
 * @param {object} modal The modal
 * @return {void}
 */
function clearOutcome(modal) {
	modal.loading = false
	modal.success = false
	modal.successMessage = ''
	modal.error = null
}

/**
 * Clear the discovery search.
 *
 * @param {object} modal The modal
 * @return {void}
 */
function clearSearch(modal) {
	modal.searchQuery = ''
	modal.searchResults = []
	modal.searchError = null
	modal.hasSearched = false
}

/**
 * Clear the chosen repository, branch and file.
 *
 * @param {object} modal The modal
 * @return {void}
 */
function clearRepository(modal) {
	modal.repoOwner = ''
	modal.repoNamespace = ''
	modal.repoName = ''
	modal.branches = []
	modal.selectedBranch = null
	modal.configFiles = []
	modal.selectedFile = null
}

/**
 * Clear the import URL and the uploaded file.
 *
 * @param {object} modal The modal
 * @return {void}
 */
function clearUrlAndUpload(modal) {
	modal.importUrl = ''
	modal.urlError = null
	modal.selectedUploadFile = null
	modal.isDragging = false
	modal.fileError = null
}

/**
 * Show why the discovery search failed, in the Discover tab and at the top.
 *
 * @param {object} modal The modal
 * @param {Error} error What went wrong
 * @return {void}
 */
function showSearchFailure(modal, error) {
	// Set search-specific error for contextual display in the Discover tab
	modal.searchError =
		error.message || t('openregister', 'Failed to search configurations')
	// Also set general error for top-level display
	modal.error =
		error.message || t('openregister', 'Failed to search configurations')
	console.error('Search error:', error)
}

/**
 * The form an uploaded configuration file is imported with: forced, under
 * the uploaded-config app id.
 *
 * @param {File} file The file
 * @return {FormData} The form
 */
function uploadFormData(file) {
	const formData = new FormData()
	formData.append('file', file)
	formData.append('force', 'true')
	formData.append('appId', 'uploaded-config')
	return formData
}

/**
 * Import an uploaded configuration file.
 *
 * @param {FormData} formData The upload form
 * @return {Promise<object>} The axios response
 */
function postUploadedConfiguration(formData) {
	return axios.post(
		generateUrl('/apps/openregister/api/v1/configurations/import'),
		formData,
		{
			headers: {
				'Content-Type': 'multipart/form-data',
			},
		},
	)
}
</script>

<style scoped>
.tabContainer {
	width: 100%;
}

.tabContent {
	padding: 20px;
	display: flex;
	flex-direction: column;
	gap: 16px;
}

.tabDescription {
	color: var(--color-text-lighter);
	margin-bottom: 8px;
}

.searchContainer {
	display: flex;
	gap: 12px;
	align-items: flex-end;
}

.resultsGrid {
	display: grid;
	grid-template-columns: repeat(auto-fill, minmax(300px, 1fr));
	gap: 16px;
	margin-top: 16px;
}

.filesGrid {
	display: grid;
	grid-template-columns: repeat(auto-fill, minmax(250px, 1fr));
	gap: 12px;
	margin-top: 16px;
}

.fileCard {
	border: 2px solid var(--color-border);
	border-radius: 8px;
	padding: 16px;
	cursor: pointer;
	transition: all 0.2s;
}

.fileCard:hover {
	border-color: var(--color-primary);
	background-color: var(--color-background-hover);
}

.fileCard.selected {
	border-color: var(--color-primary);
	background-color: var(--color-primary-light);
}

.fileCard h4 {
	margin: 0 0 8px 0;
	font-size: 1.1em;
}

.fileDescription {
	color: var(--color-text-lighter);
	font-size: 0.9em;
	margin: 8px 0;
}

.filePath {
	font-family: monospace;
	font-size: 0.8em;
	color: var(--color-text-maxcontrast);
	display: block;
	margin-top: 8px;
}

.fileVersion {
	display: inline-block;
	margin-top: 8px;
	padding: 2px 8px;
	background-color: var(--color-primary);
	color: white;
	border-radius: 10px;
	font-size: 0.8em;
}

.syncSettings {
	margin: 24px 0;
	padding: 20px;
	border: 1px solid var(--color-border);
	border-radius: 8px;
	background-color: var(--color-background-hover);
	display: flex;
	flex-direction: column;
	gap: 12px;
}

.syncSettings h4 {
	margin: 0 0 8px 0;
	font-weight: 600;
	color: var(--color-main-text);
}

/* GitHub button styling */
.github-button {
	background-color: #24292e !important;
	color: white !important;
	border-color: #24292e !important;
}

.github-button:hover {
	background-color: #1b1f23 !important;
	border-color: #1b1f23 !important;
}

/* GitLab button styling */
.gitlab-button {
	background-color: #fc6d26 !important;
	color: white !important;
	border-color: #fc6d26 !important;
}

.gitlab-button:hover {
	background-color: #e24329 !important;
	border-color: #e24329 !important;
}

/* Disabled button state */
.github-button:disabled,
.gitlab-button:disabled {
	opacity: 0.5;
	cursor: not-allowed;
}

.github-button:disabled:hover,
.gitlab-button:disabled:hover {
	background-color: inherit !important;
	border-color: inherit !important;
}

/* Token warning styles */
.token-warnings {
	display: flex;
	flex-direction: column;
	gap: 8px;
	margin-top: 12px;
	padding: 12px;
	background-color: var(--color-background-hover);
	border: 1px solid var(--color-border);
	border-radius: var(--border-radius);
}

.token-warning-item {
	display: flex;
	align-items: center;
	gap: 8px;
	color: var(--color-text-maxcontrast);
	font-size: 0.9em;
}

.token-warning-item span {
	font-style: italic;
}

/* File upload zone */
.fileUploadZone {
	border: 2px dashed var(--color-border);
	border-radius: var(--border-radius-large);
	padding: 40px;
	text-align: center;
	transition: all 0.3s;
	cursor: pointer;
	background-color: var(--color-background-hover);
}

.fileUploadZone:hover {
	border-color: var(--color-primary);
	background-color: var(--color-primary-light);
}

.fileUploadZone.dragover {
	border-color: var(--color-primary);
	background-color: var(--color-primary-light);
	transform: scale(1.02);
}

.uploadIcon {
	color: var(--color-text-maxcontrast);
	margin-bottom: 16px;
}

.uploadText {
	color: var(--color-text-lighter);
	margin: 16px 0;
}

.selectedFileInfo {
	display: flex;
	flex-direction: column;
	align-items: center;
	gap: 12px;
}

.checkIcon {
	color: var(--color-success);
}

.fileSize {
	color: var(--color-text-maxcontrast);
	font-size: 0.9em;
}

@media (prefers-reduced-motion: reduce) {
	.fileCard,
	.fileUploadZone {
		transition: none;
	}
}
</style>
