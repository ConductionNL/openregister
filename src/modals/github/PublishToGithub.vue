<template>
	<CnDialog
		v-if="navigationStore.modal === modalName"
		:name="modalName"
		:title="copy.title"
		size="large"
		:noClose="loading"
		@update:open="closeModal">
		<NcNoteCard v-if="success" type="success">
			<p v-for="(line, index) in successMessage.split('\n')" :key="index">
				{{ line }}
			</p>
		</NcNoteCard>

		<NcNoteCard v-if="error" type="error">
			<p>{{ error }}</p>
		</NcNoteCard>

		<div v-if="entity" class="publishForm">
			<div class="formRow">
				<div class="formSection formSection--inline" :class="sectionClass">
					<h3>{{ copy.entityHeading }}</h3>
					<p class="formDescription">
						{{ entity.title }}
					</p>
				</div>

				<div class="formSection formSection--inline">
					<h3>{{ t('openregister', 'Repository') }}</h3>
					<NcLoadingIcon v-if="loadingRepositories" :size="32" />
					<NcSelect
						v-else
						v-model="selectedRepository"
						:options="repositoryOptions"
						label="label"
						trackBy="value"
						:placeholder="t('openregister', 'Select a repository')"
						:disabled="loading"
						:labelOutside="true"
						aria-label-combobox="Repository selection" />
					<p class="formHint">
						{{
							t(
								'openregister',
								'Select a repository you have write access to',
							)
						}}
					</p>
				</div>

				<div
					v-if="selectedRepository"
					class="formSection formSection--inline">
					<h3>{{ t('openregister', 'Branch') }}</h3>
					<NcLoadingIcon v-if="loadingBranches" :size="32" />
					<NcSelect
						v-else
						v-model="selectedBranch"
						:options="branchOptions"
						label="label"
						trackBy="value"
						:placeholder="t('openregister', 'Select a branch')"
						:disabled="loading"
						:labelOutside="true"
						aria-label-combobox="Branch selection" />
					<p class="formHint">
						{{ t('openregister', 'Select the branch to publish to') }}
					</p>
				</div>
			</div>

			<div v-if="selectedBranch" class="formSection">
				<h3>{{ t('openregister', 'File path') }}</h3>
				<NcTextField
					v-model="filePath"
					:placeholder="copy.filePathPlaceholder"
					:disabled="loading"
					:label="t('openregister', 'Path in repository')" />
				<p class="formHint">
					{{ copy.filePathHint }}
				</p>
			</div>

			<div v-if="filePath" class="formSection">
				<h3>{{ t('openregister', 'Commit message') }}</h3>
				<NcTextField
					v-model="commitMessage"
					:placeholder="copy.commitPlaceholder"
					:disabled="loading"
					:label="t('openregister', 'Commit message')" />
			</div>

			<div class="formActions">
				<NcButton
					variant="primary"
					:disabled="!canPublish || loading"
					@click="publish">
					<template #icon>
						<CloudUploadOutline :size="20" />
					</template>
					{{
						loading
							? t('openregister', 'Publishing...')
							: t('openregister', 'Publish')
					}}
				</NcButton>
				<NcButton :disabled="loading" @click="closeModal">
					{{ t('openregister', 'Cancel') }}
				</NcButton>
			</div>
		</div>
	</CnDialog>
</template>

<script>
import { CnDialog } from '@conduction/nextcloud-vue'
import { translate as t } from '@nextcloud/l10n'
import {
	NcButton,
	NcLoadingIcon,
	NcNoteCard,
	NcSelect,
	NcTextField,
} from '@nextcloud/vue'
import CloudUploadOutline from 'vue-material-design-icons/CloudUploadOutline.vue'
import {
	defaultBranch,
	jsonOrThrow,
	publishedText,
	publishTarget,
} from '../../services/githubPublish.js'
import { withRequestToken } from '../../services/requestToken.js'
import { navigationStore } from '../../store/store.js'

/**
 * The fetch options of the GitHub lookups: a JSON GET.
 */
const JSON_GET = {
	method: 'GET',
	headers: {
		'Content-Type': 'application/json',
	},
}

/** The GitHub lookups of the configurations API. */
const GITHUB_API = '/index.php/apps/openregister/api/v1/configurations/github'

/**
 * The repositories the configured GitHub account can publish to.
 *
 * @return {Promise<Array<object>>} The repositories
 */
async function fetchRepositories() {
	const response = await fetch(`${GITHUB_API}/repositories`, JSON_GET)
	const data = await jsonOrThrow(response, 'Failed to load repositories')
	return data.repositories || []
}

/**
 * The branches of one repository.
 *
 * @param {string} owner The repository owner
 * @param {string} repo The repository name
 * @return {Promise<Array<object>>} The branches
 */
async function fetchBranches(owner, repo) {
	const response = await fetch(
		`${GITHUB_API}/branches?owner=${encodeURIComponent(owner)}&repo=${encodeURIComponent(repo)}`,
		JSON_GET,
	)
	const data = await jsonOrThrow(response, 'Failed to load branches')
	return data.branches || []
}

export default {
	name: 'PublishToGithub',
	components: {
		CnDialog,
		NcButton,
		NcTextField,
		NcSelect,
		NcNoteCard,
		NcLoadingIcon,
		CloudUploadOutline,
	},

	props: {
		/**
		 * The navigationStore modal key that opens this form.
		 */
		modalName: {
			type: String,
			required: true,
		},

		/**
		 * The entity to publish: it needs an `id` and a `title`.
		 */
		entity: {
			type: Object,
			default: null,
		},

		/**
		 * The API collection the entity is published from, as in `/api/{entityPath}/{id}/publish/github`.
		 */
		entityPath: {
			type: String,
			required: true,
		},

		/**
		 * The translated texts: title, entityHeading, filePathPlaceholder, filePathHint, commitPlaceholder,
		 * and the untranslated commitPrefix, publishedMessage and failureMessage.
		 */
		copy: {
			type: Object,
			required: true,
		},

		/**
		 * The modifier class of the entity section.
		 */
		sectionClass: {
			type: String,
			default: '',
		},

		/**
		 * The file path filled in when the form opens with none.
		 */
		defaultFilePath: {
			type: String,
			default: '',
		},

		/**
		 * Select the repository, branch and path the entity was last published to.
		 */
		preselectPublished: {
			type: Boolean,
			default: false,
		},

		/**
		 * Refreshes the entity's list after a publish.
		 */
		refresh: {
			type: Function,
			required: true,
		},
	},

	/**
	 * @spec exclude Vue setup hook — exposes navigationStore to the template.
	 */
	setup() {
		return { navigationStore }
	},

	data() {
		return {
			loading: false,
			error: null,
			success: false,
			successMessage: '',

			...blankPublishForm(),
			...githubLookups(),
		}
	},

	computed: {
		/**
		 * Whether this dialog is the open modal.
		 *
		 * @return {boolean}
		 * @spec openspec/specs/entity-management-modals/spec.md
		 */
		isOpen() {
			return navigationStore.modal === this.modalName
		},

		/**
		 * @spec exclude UI state helper — enables the publish button when repo/branch/path are set.
		 */
		canPublish() {
			return (
				this.selectedRepository
				&& this.selectedBranch
				&& this.filePath.trim() !== ''
			)
		},

		/**
		 * @spec exclude UI display helper — maps repositories to NcSelect option objects.
		 */
		repositoryOptions() {
			return this.repositories.map((repo) => ({
				value: repo.full_name,
				label: `${repo.full_name}${repo.private ? ' (Private)' : ''}`,
				...repo,
			}))
		},

		/**
		 * @spec exclude UI display helper — maps branches to NcSelect option objects.
		 */
		branchOptions() {
			return this.branches.map((branch) => ({
				value: branch.name,
				label: branch.name,
				...branch,
			}))
		},
	},

	watch: {
		/**
		 * Load what the dialog shows when it opens.
		 *
		 * @param {boolean} open Whether the dialog is open
		 * @spec openspec/specs/entity-management-modals/spec.md
		 */
		isOpen: {
			immediate: true,
			handler(open) {
				if (open) {
					this.onOpen()
				}
			},
		},

		/**
		 * @param {string|object|null} newValue The selected repository
		 * @spec exclude UI watcher — reloads branches when the selected repository changes.
		 */
		selectedRepository(newValue) {
			if (newValue) {
				// Extract value if it's an object, otherwise use the value directly
				const repoValue =
					typeof newValue === 'object'
						? newValue.value || newValue.full_name
						: newValue
				this.onRepositoryChange(repoValue)
			} else {
				// Clear branches when repository is cleared
				this.branches = []
				this.selectedBranch = null
			}
		},
	},

	methods: {
		t,

		/**
		 * Load the repositories and set the default commit message and path.
		 *
		 * Runs when the dialog opens, not when the component mounts: the
		 * component mounts with the page (its `v-if` sits inside it), and two
		 * of them (register and configuration publishing) sit on every page,
		 * so loading on mount asked the GitHub proxy twice on every page load.
		 *
		 * @spec openspec/specs/entity-management-modals/spec.md
		 */
		async onOpen() {
			await this.loadRepositories()

			if (this.entity) {
				this.commitMessage = `${this.copy.commitPrefix}${this.entity.title}`
				if (!this.filePath && this.defaultFilePath) {
					this.filePath = this.defaultFilePath
				}
			}
		},

		/**
		 * @spec openspec/specs/entity-management-modals/spec.md
		 */
		closeModal() {
			if (!this.loading) {
				navigationStore.setModal(null)
				// Note: Component will be destroyed when modal closes (due to v-if),
				// so we don't need to clear data here - it will be reset on next mount
			}
		},

		/**
		 * @spec exclude Modal data-load plumbing — fetches GitHub repositories for the picker.
		 */
		async loadRepositories() {
			this.loadingRepositories = true
			this.error = null

			try {
				this.repositories = await fetchRepositories()
				await this.restorePublishedTarget()
			} catch (e) {
				this.error =
					e.message || t('openregister', 'Failed to load repositories')
				console.error('Failed to load repositories:', e)
			} finally {
				this.loadingRepositories = false
			}
		},

		/**
		 * Select the repository, branch and path the entity was already
		 * published to, when the form preselects the published target and the
		 * repository is among the loaded ones.
		 *
		 * @spec exclude Modal data-load plumbing — restores the GitHub target the entity was published to.
		 * @return {Promise<void>}
		 */
		async restorePublishedTarget() {
			const publishedRepo = this.publishedRepository()
			if (!publishedRepo) {
				return
			}
			this.selectedRepository = publishedRepo.full_name
			await this.loadBranches(publishedRepo.owner, publishedRepo.name)
			this.restorePublishedPlace()
		},

		/**
		 * The loaded repository the entity was already published to, when the
		 * form preselects the published target. Synchronous, so loading the
		 * repositories awaits nothing but the branch request.
		 *
		 * @spec exclude Modal data-load plumbing — finds the GitHub target the entity was published to.
		 * @return {object|null}
		 */
		publishedRepository() {
			if (!this.preselectPublished || !this.entity?.githubRepo) {
				return null
			}
			return (
				this.repositories.find((r) => r.full_name === this.entity.githubRepo)
				|| null
			)
		},

		/**
		 * Restore the branch and path the entity was published to, when known.
		 *
		 * @spec exclude Modal data-load plumbing — restores the GitHub target the entity was published to.
		 * @return {void}
		 */
		restorePublishedPlace() {
			if (this.entity?.githubBranch) {
				this.selectedBranch = this.entity.githubBranch
			}
			if (this.entity?.githubPath) {
				this.filePath = this.entity.githubPath
			}
		},

		/**
		 * Select the repository's default branch when none is selected yet.
		 *
		 * @spec exclude UI state helper — picks main, master or the first branch.
		 */
		selectDefaultBranch() {
			if (this.branches.length > 0 && !this.selectedBranch) {
				const branch = defaultBranch(this.branches)
				if (branch) {
					this.selectedBranch = branch.name
				}
			}
		},

		/**
		 * @param {string} owner The repository owner
		 * @param {string} repo The repository name
		 * @spec exclude Modal data-load plumbing — fetches branches for the selected repository.
		 */
		async loadBranches(owner, repo) {
			if (!owner || !repo) return

			this.loadingBranches = true
			this.error = null

			try {
				this.branches = await fetchBranches(owner, repo)
				this.selectDefaultBranch()
			} catch (e) {
				this.error =
					e.message || t('openregister', 'Failed to load branches')
				console.error('Failed to load branches:', e)
			} finally {
				this.loadingBranches = false
			}
		},

		/**
		 * @param {string|object|null} value The selected repository
		 * @spec exclude UI event handler — reloads branches when repository selection changes.
		 */
		onRepositoryChange(value) {
			// Clear branches and selected branch when repository changes
			this.branches = []
			this.selectedBranch = null

			const repo = value ? this.repositoryOf(value) : undefined
			if (repo) {
				this.loadBranches(repo.owner, repo.name)
			}
		},

		/**
		 * The loaded repository a selection names.
		 *
		 * @param {string|object} value The selection: a full name or an option object
		 * @return {object|undefined} The repository, when it is loaded
		 * @spec exclude UI event helper — finds the repository an NcSelect value names.
		 */
		repositoryOf(value) {
			// Handle both string (full_name) and object cases
			const repoFullName =
				typeof value === 'string' ? value : value.value || value.full_name

			return this.repositories.find((r) => r.full_name === repoFullName)
		},

		/**
		 * @spec exclude Modal action plumbing — pushes the entity to the selected GitHub repo/branch.
		 */
		async publish() {
			if (!this.canPublish || !this.entity) return

			this.loading = true
			this.error = null
			this.success = false

			try {
				await this.showPublished(await this.requestPublish())
			} catch (e) {
				this.failPublish(e)
			} finally {
				this.loading = false
			}
		},

		/**
		 * Publish the entity and return the server's answer.
		 *
		 * @return {Promise<object>} The publish answer
		 * @throws {Error} The server's message when the publish was refused
		 */
		async requestPublish() {
			const response = await this.postPublish()
			return jsonOrThrow(response, this.copy.failureMessage)
		},

		/**
		 * Show and log why the publish failed.
		 *
		 * @param {Error} e The failure
		 * @return {void}
		 */
		failPublish(e) {
			this.error = e.message || this.copy.failureMessage
			console.error(`${this.copy.failureMessage}:`, e)
		},

		/**
		 * Ask the server to publish the entity to the chosen repository file.
		 *
		 * @return {Promise<Response>} The response
		 */
		postPublish() {
			return fetch(
				`/index.php/apps/openregister/api/v1/${this.entityPath}/${this.entity.id}/publish/github`,
				withRequestToken({
					method: 'POST',
					headers: {
						'Content-Type': 'application/json',
					},
					body: JSON.stringify(this.publishBody()),
				}),
			)
		},

		/**
		 * What to publish where: the repository, file, branch and commit message.
		 *
		 * @return {object} The publish request body
		 */
		publishBody() {
			const target = publishTarget(this)
			return {
				owner: target.owner,
				repo: target.repo,
				path: this.filePath.trim(),
				branch: target.branch,
				commitMessage:
					this.commitMessage
					|| `${this.copy.commitPrefix}${this.entity.title}`,
			}
		},

		/**
		 * Say the entity was published, refresh, and close after a moment.
		 *
		 * @param {object} data The publish answer
		 * @return {Promise<void>}
		 */
		async showPublished(data) {
			this.success = true
			this.successMessage = publishedText(this.copy.publishedMessage, data)

			await this.refresh()

			// Close modal after 4 seconds (longer to read the indexing note)
			setTimeout(() => {
				this.closeModal()
			}, 4000)
		},
	},
}

/**
 * The publish form's fields before anything is chosen.
 *
 * @return {object} The fields
 */
function blankPublishForm() {
	return {
		selectedRepository: null,
		selectedBranch: null,
		filePath: '',
		commitMessage: '',
	}
}

/**
 * The repositories and branches the form looks up, before they are loaded.
 *
 * @return {object} The lookup state
 */
function githubLookups() {
	return {
		repositories: [],
		branches: [],
		loadingRepositories: true, // Start as true to show loading until repos are loaded
		loadingBranches: false,
	}
}
</script>

<style scoped>
.publishForm {
	padding: 20px;
}

.formRow {
	display: flex;
	gap: 24px;
	margin-bottom: 24px;
	align-items: flex-start;
}

.formSection {
	margin-bottom: 24px;
}

.formSection--inline {
	flex: 1;
	margin-bottom: 0;
	min-width: 0; /* Allow flex items to shrink below content size */
}

.formSection--register,
.formSection--config {
	flex: 0 0 auto; /* The entity name doesn't need to grow */
	min-width: 150px; /* But give it a minimum width */
	max-width: 250px; /* Limit maximum width */
}

.formSection h3 {
	margin-bottom: 8px;
	font-weight: 600;
	font-size: 1rem;
}

.formDescription {
	color: var(--color-text-lighter);
	margin-bottom: 16px;
}

.formHint {
	margin-top: 8px;
	font-size: 0.875rem;
	color: var(--color-text-maxcontrast);
}

.formActions {
	display: flex;
	gap: 12px;
	justify-content: flex-end;
	margin-top: 32px;
	padding-top: 24px;
	border-top: 1px solid var(--color-border);
}
</style>
