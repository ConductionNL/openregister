<script setup>
import { translatePlural as n, translate as t } from '@nextcloud/l10n'
import { navigationStore, organisationStore } from '../../store/store.js'
</script>

<template>
	<NcAppContent>
		<CnIndexPage
			:documentationUrl="documentationUrl"
			:title="t('openregister', 'Organisations')"
			:description="
				t(
					'openregister',
					'Manage your organisations and switch between them',
				)
			"
			:showTitle="true"
			:objects="paginatedOrganisations"
			:columns="tableColumns"
			:pagination="paginationData"
			:viewMode="organisationStore.viewMode"
			:selectable="true"
			:selectedIds="selectedOrganisations"
			v-bind="builtinActionsOff"
			showViewToggle
			:addLabel="t('openregister', 'Create organisation')"
			rowKey="uuid"
			:emptyText="emptyContentName"
			:rowClass="getRowClass"
			:refreshing="isRefreshing"
			@add="createOrganisation"
			@refresh="handleRefresh"
			@pageChanged="onPageChanged"
			@pageSizeChanged="onPageSizeChanged"
			@viewModeChange="organisationStore.setViewMode($event)"
			@select="onSelect">
			<!-- Active Organisation Status -->
			<template #below-header>
				<div
					v-if="organisationStore.userStats.active"
					class="activeOrgBanner">
					<div class="activeOrgInfo">
						<span class="activeOrgLabel">{{
							t('openregister', 'Active organisation:')
						}}</span>
						<span class="activeOrgName">{{
							organisationStore.userStats.active.name
						}}</span>
						<span
							v-if="organisationStore.userStats.active.isDefault"
							class="defaultBadge">
							{{ t('openregister', 'Default') }}
						</span>
					</div>
					<NcButton
						v-if="organisationStore.userStats.total > 1"
						variant="secondary"
						@click="showOrganisationSwitcher = true">
						<template #icon>
							<SwapHorizontal :size="20" />
						</template>
						{{ t('openregister', 'Switch organisation') }}
					</NcButton>
				</div>
			</template>

			<!-- Custom action items in actions bar -->
			<template #action-items>
				<NcActionButton
					closeAfterClick
					@click="navigationStore.setModal('joinOrganisation')">
					<template #icon>
						<AccountPlus :size="20" />
					</template>
					{{ t('openregister', 'Add user to organisation') }}
				</NcActionButton>
			</template>

			<!-- Custom card template -->
			<template #card="{ object }">
				<div
					class="card"
					:class="{ 'active-org-card': isActiveOrganisation(object) }">
					<div class="cardHeader">
						<h2>
							<OfficeBuilding :size="20" />
							{{ object.name }}
							<span v-if="object.isDefault" class="defaultBadge">{{
								t('openregister', 'Default')
							}}</span>
							<span
								v-if="isActiveOrganisation(object)"
								class="activeBadge"
								>{{ t('openregister', 'Active') }}</span
							>
						</h2>
						<ActionMenu :actions="organisationActions(object)" primary />
					</div>

					<div class="organisationInfo">
						<p v-if="object.description" class="description">
							{{ object.description }}
						</p>
						<div class="organisationStats">
							<div class="stat">
								<span class="statLabel">{{
									t('openregister', 'Members:')
								}}</span>
								<span class="statValue">{{
									object.users?.length || 0
								}}</span>
							</div>
							<div class="stat">
								<span class="statLabel">{{
									t('openregister', 'Owner:')
								}}</span>
								<span class="statValue">{{
									object.owner || 'System'
								}}</span>
							</div>
							<div v-if="object.created" class="stat">
								<span class="statLabel">{{
									t('openregister', 'Created:')
								}}</span>
								<span class="statValue">{{
									formatDate(object.created)
								}}</span>
							</div>
						</div>
					</div>
				</div>
			</template>

			<!-- Custom column: name with badges -->
			<template #column-name="{ row }">
				<div class="titleContent">
					<div class="titleWithBadges">
						<strong>{{ row.name }}</strong>
						<span v-if="row.isDefault" class="defaultBadge">{{
							t('openregister', 'Default')
						}}</span>
						<span v-if="isActiveOrganisation(row)" class="activeBadge">{{
							t('openregister', 'Active')
						}}</span>
					</div>
					<span
						class="memberCount"
						data-testid="organisation-member-count">
						{{
							n(
								'openregister',
								'{count} member',
								'{count} members',
								row.users?.length || 0,
								{ count: row.users?.length || 0 },
							)
						}}
					</span>
				</div>
			</template>

			<!-- Custom column: active/inactive status -->
			<template #column-status="{ row }">
				<span
					:class="'lifecycle lifecycle--' + lifecycleOf(row)"
					data-testid="organisation-lifecycle"
					>{{ lifecycleLabel(row) }}</span
				>
			</template>

			<!-- Custom column: the highest share of a quota in use -->
			<template #column-quota="{ row }">
				<span
					class="quotaPercent"
					:class="{ 'quotaPercent--high': isQuotaHigh(row) }"
					data-testid="organisation-quota-percent">
					{{ quotaLabel(row) }}
				</span>
			</template>

			<!-- Custom row actions for table view -->
			<template #row-actions="{ row }">
				<ActionMenu :actions="organisationActions(row)" />
			</template>
		</CnIndexPage>

		<!-- Usage against quota of the one selected organisation -->
		<section
			v-if="usageOrganisation"
			class="usagePanel"
			data-testid="organisation-usage-panel">
			<div class="usagePanelHeader">
				<div>
					<span class="usagePanelLabel">{{
						t('openregister', 'Quota')
					}}</span>
					<h3 class="usagePanelName">
						{{ usageOrganisation.name }}
					</h3>
				</div>
				<div class="usagePanelActions">
					<NcButton
						v-for="action in lifecycleActions"
						:key="action"
						variant="secondary"
						:data-testid="'organisation-lifecycle-' + action"
						@click="lifecycleAction = action">
						{{ lifecycleActionLabel(action) }}
					</NcButton>
					<NcButton
						v-if="canEditOrganisation(usageOrganisation)"
						variant="secondary"
						data-testid="organisation-change-quota"
						@click="editOrganisation(usageOrganisation)">
						{{ t('openregister', 'Change quota') }}
					</NcButton>
				</div>
			</div>
			<dl v-if="usageRows.length || lifecycleLine" class="usagePanelLines">
				<div
					v-if="lifecycleLine"
					class="usagePanelLine"
					data-testid="organisation-usage-status">
					<dt>{{ t('openregister', 'Status') }}</dt>
					<dd>{{ lifecycleLine }}</dd>
				</div>
				<div
					v-for="line in usageRows"
					:key="line.kind"
					class="usagePanelLine"
					:data-testid="'organisation-usage-' + line.kind">
					<dt>{{ line.label }}</dt>
					<dd>{{ line.text }}</dd>
				</div>
			</dl>
			<p v-if="!usageRows.length" class="usagePanelEmpty">
				{{ t('openregister', 'No quota set') }}
			</p>
		</section>

		<!-- Confirm a lifecycle action from the usage panel -->
		<OrganisationLifecycleDialog
			v-if="lifecycleAction && usageOrganisation"
			:organisation="usageOrganisation"
			:action="lifecycleAction"
			@done="onLifecycleDone"
			@close="lifecycleAction = null" />

		<!-- Organisation Switcher Modal -->
		<SwitchOrganisationModal
			:show="showOrganisationSwitcher"
			:organisations="organisationStore.userStats.list"
			:activeOrganisationUuid="organisationStore.userStats.active?.uuid"
			@close="showOrganisationSwitcher = false"
			@switch="switchToOrganisation" />

		<!-- Organisation Management Modal -->
	</NcAppContent>
</template>

<script>
import { CnIndexPage } from '@conduction/nextcloud-vue'
import { getCurrentUser } from '@nextcloud/auth'
import { showError, showSuccess } from '@nextcloud/dialogs'
import { getCanonicalLocale } from '@nextcloud/l10n'
import { NcActionButton, NcAppContent, NcButton } from '@nextcloud/vue'
import AccountMultiplePlus from 'vue-material-design-icons/AccountMultiplePlus.vue'
import AccountPlus from 'vue-material-design-icons/AccountPlus.vue'
import Check from 'vue-material-design-icons/Check.vue'
import OfficeBuilding from 'vue-material-design-icons/OfficeBuilding.vue'
import OpenInNew from 'vue-material-design-icons/OpenInNew.vue'
import SwapHorizontal from 'vue-material-design-icons/SwapHorizontal.vue'
import ActionMenu from '../../components/shared/ActionMenu.vue'
import OrganisationLifecycleDialog from '../../dialogs/organisation/OrganisationLifecycleDialog.vue'
import SwitchOrganisationModal from '../../modals/organisation/SwitchOrganisationModal.vue'
import {
	loadActiveOrganisation,
	reloadAppData,
} from '../../services/AppInitializationService.js'
import { deleteAction, editAction } from '../../services/menuActions.js'
import { lifecycleActionsFor } from '../../services/organisationLifecycle.js'
import {
	fetchMeasuredUsage,
	formatUsageAmount,
	needsMeasuredUsage,
	quotaPercent,
	usageLines,
} from '../../services/organisationUsage.js'
import { BUILTIN_ACTIONS_OFF } from '../indexPageOptions.js'

/**
 * The message for a switch of the active organisation that failed.
 *
 * @param {Error} error The failure
 * @return {string} The message
 */
function switchFailure(error) {
	return t('openregister', 'Failed to change active organisation: {error}', {
		error: error.message,
	})
}

/**
 * The question asked before leaving an organisation.
 *
 * @param {object} organisation The organisation
 * @return {string} The question
 */
function leaveQuestion(organisation) {
	return t('openregister', "Are you sure you want to leave '{name}'?", {
		name: organisation.name,
	})
}

/**
 * The message for leaving an organisation that failed.
 *
 * @param {Error} error The failure
 * @return {string} The message
 */
function leaveFailure(error) {
	return t('openregister', 'Failed to leave organisation: {error}', {
		error: error.message,
	})
}

/**
 * The status line of a tenant lifecycle status, by status.
 *
 * @spec exclude Pure text picker for the usage panel.
 * @return {object} Per status: the date member and a text builder
 */
function lifecycleLines() {
	const suspended = (date) =>
		t('openregister', 'Suspended since {date}, API blocked', { date })
	return {
		suspended: ['suspendedAt', suspended],
		deprovisioning: [
			'deprovisionedAt',
			(date) => t('openregister', 'Being removed since {date}', { date }),
		],
		retained: [
			'retainedAt',
			(date) => t('openregister', 'Retained since {date}', { date }),
		],
	}
}

/**
 * The success message of a lifecycle action.
 *
 * @spec exclude Pure text picker for the lifecycle toast.
 * @param {object} args The action and the organisation name
 * @return {string} The message, empty for an unknown action
 */
function lifecycleDoneMessage({ action, name }) {
	const messages = {
		suspend: () =>
			t('openregister', '{organisation} is suspended', { organisation: name }),
		activate: () =>
			t('openregister', '{organisation} is active again', {
				organisation: name,
			}),
		deprovision: () =>
			t('openregister', '{organisation} is being removed', {
				organisation: name,
			}),
	}
	return messages[action]?.() ?? ''
}

export default {
	name: 'OrganisationsIndex',
	components: {
		ActionMenu,
		NcActionButton,
		NcAppContent,
		CnIndexPage,
		NcButton,
		OfficeBuilding,
		AccountPlus,
		SwapHorizontal,
		SwitchOrganisationModal,
		OrganisationLifecycleDialog,
	},

	props: {
		/**
		 * Documentation link for the Actions menu, from the manifest page's
		 * `config.documentationUrl` (CnPageRenderer forwards config as props).
		 */
		documentationUrl: {
			type: String,
			default: '',
		},
	},

	data() {
		return {
			builtinActionsOff: BUILTIN_ACTIONS_OFF,
			selectedOrganisations: [],
			showOrganisationSwitcher: false,
			isRefreshing: false,
			// Measured usage per organisation uuid (GET /api/organisations/{uuid}).
			measuredUsage: {},
			// The lifecycle action waiting for confirmation, or null.
			lifecycleAction: null,
		}
	},

	computed: {
		/**
		 * Column definitions for the organisations table.
		 *
		 * @spec exclude UI plumbing — static table column list for display.
		 * @return {Array<object>}
		 */
		tableColumns() {
			return [
				{ key: 'name', label: t('openregister', 'Name'), sortable: true },
				{ key: 'status', label: t('openregister', 'Status') },
				{ key: 'quota', label: t('openregister', 'Quota') },
			]
		},

		/**
		 * The organisation list as the store holds it.
		 *
		 * @spec exclude UI plumbing — store passthrough for a watcher.
		 * @return {Array<object>}
		 */
		organisationList() {
			return organisationStore.userStats.list
		},

		/**
		 * The organisation whose usage panel shows: the one selected row.
		 *
		 * @spec openspec/specs/organisation-quota/spec.md
		 * @return {object|null}
		 */
		usageOrganisation() {
			if (this.selectedOrganisations.length !== 1) {
				return null
			}
			const uuid = this.selectedOrganisations[0]
			const organisation = organisationStore.userStats.list.find(
				(item) => item.uuid === uuid,
			)
			return organisation ? this.withMeasuredUsage(organisation) : null
		},

		/**
		 * The lifecycle actions the usage panel offers: administrators only
		 * (the endpoints are admin-only), per the selected organisation's status.
		 *
		 * @spec openspec/specs/tenant-lifecycle/spec.md
		 * @return {string[]}
		 */
		lifecycleActions() {
			const isAdmin = getCurrentUser()?.isAdmin === true
			return isAdmin ? lifecycleActionsFor(this.usageOrganisation) : []
		},

		/**
		 * The usage panel's status line for an organisation that is not
		 * simply active (board OrOrganisations: "opgeschort sinds 2 okt, API
		 * geblokkeerd"); empty for an active one.
		 *
		 * @spec openspec/specs/tenant-lifecycle/spec.md
		 * @return {string}
		 */
		lifecycleLine() {
			const organisation = this.usageOrganisation
			const lines = lifecycleLines()
			const line = lines[this.lifecycleOf(organisation)]
			if (!organisation || !line || !organisation[line[0]]) {
				return ''
			}
			const date = new Date(organisation[line[0]]).toLocaleDateString(
				getCanonicalLocale(),
				{ day: 'numeric', month: 'short' },
			)
			return line[1](date)
		},

		/**
		 * The usage panel's lines: each quota with a limit, as used of limit.
		 *
		 * @spec openspec/specs/organisation-quota/spec.md
		 * @return {Array<{kind: string, label: string, text: string}>}
		 */
		usageRows() {
			const labels = {
				objects: t('openregister', 'Records'),
				storage: t('openregister', 'Storage'),
				users: t('openregister', 'Members'),
			}
			return usageLines(this.usageOrganisation).map((line) => ({
				kind: line.kind,
				label: labels[line.kind],
				text:
					line.used === null
						? t('openregister', 'Not measured')
						: t('openregister', '{used} of {limit}', {
								used: formatUsageAmount(line.kind, line.used),
								limit: formatUsageAmount(line.kind, line.limit),
							}),
			}))
		},

		/**
		 * Pagination state derived from the organisation store, for display.
		 *
		 * @spec exclude UI plumbing — derived pagination view state; admin list contract owned by admin-list-views.
		 * @return {object}
		 */
		paginationData() {
			const page = organisationStore.pagination.page || 1
			const limit = organisationStore.pagination.limit || 20
			const total = organisationStore.userStats.total || 0
			const pages = Math.ceil(total / limit)
			return { page, pages, total, limit }
		},

		/**
		 * Current page slice of the organisation list. The full list is loaded
		 * client-side, so CnIndexPage (prop mode) does not slice — we slice here
		 * so paging works.
		 *
		 * @spec exclude UI plumbing — client-side pagination computed; admin list contract owned by admin-list-views.
		 * @return {Array}
		 */
		paginatedOrganisations() {
			const { page, limit } = this.paginationData
			const start = (page - 1) * limit
			return organisationStore.userStats.list.slice(start, start + limit)
		},

		/**
		 * Empty-state title shown when the organisation list is empty.
		 *
		 * @spec exclude UI plumbing — derived empty-state copy, no observable contract.
		 * @return {string}
		 */
		emptyContentName() {
			if (!organisationStore.userStats.total) {
				return t('openregister', 'No organisations found')
			}
			return t('openregister', 'Loading organisations...')
		},
	},

	/**
	 * Load Nextcloud groups, organisations, and active org on mount.
	 *
	 * @spec exclude UI plumbing — lifecycle hook delegating to the store; tenant contract owned by tenant-lifecycle.
	 * @return {Promise<void>}
	 */
	watch: {
		/**
		 * A reloaded list may carry changed quotas: measure again.
		 *
		 * @spec openspec/specs/organisation-quota/spec.md
		 */
		organisationList() {
			this.measuredUsage = {}
			this.loadMeasuredUsage(this.paginatedOrganisations)
		},

		/**
		 * Measure the rows of the page that is shown.
		 *
		 * @spec openspec/specs/organisation-quota/spec.md
		 * @param {Array<object>} rows - the rows on the page
		 */
		paginatedOrganisations: {
			immediate: true,
			handler(rows) {
				this.loadMeasuredUsage(rows)
			},
		},
	},

	async mounted() {
		try {
			// The Nextcloud groups (for the edit modal) and the organisations
			// together; the list shares the app's boot read when that still
			// runs, and its answer names the active organisation.
			const [, listed] = await Promise.all([
				organisationStore.loadNextcloudGroups(),
				organisationStore.refreshOrganisationList({ shareInFlight: true }),
			])
			await loadActiveOrganisation(listed?.data)
		} catch (error) {
			console.error('Error loading organisation data:', error)
		}
	},

	methods: {
		/**
		 * The menu of one organisation.
		 *
		 * @spec exclude UI plumbing — menu entries; each delegates to the stores.
		 * @param {object} organisation - list row
		 * @return {Array<object>}
		 */
		organisationActions(organisation) {
			return [
				this.activateAction(organisation),
				editAction(() => this.editOrganisation(organisation), {
					hidden: !this.canEditOrganisation(organisation),
				}),
				...this.memberActions(organisation),
				deleteAction(() => this.openDeleteModal(organisation), {
					hidden: !this.canDeleteOrganisation(organisation),
				}),
			]
		},

		/**
		 * The entry that makes an organisation the active one.
		 *
		 * @spec exclude UI plumbing — menu entry state.
		 * @param {object} organisation - organisation row
		 * @return {object}
		 */
		activateAction(organisation) {
			return {
				label: t('openregister', 'Set as active'),
				icon: Check,
				hidden: this.isActiveOrganisation(organisation),
				run: () => this.setActiveOrganisation(organisation.uuid),
			}
		},

		/**
		 * The website and add-user entries.
		 *
		 * @spec exclude UI plumbing — menu entries.
		 * @param {object} organisation - organisation row
		 * @return {Array<object>}
		 */
		memberActions(organisation) {
			return [
				{
					label: t('openregister', 'Go to organisation'),
					icon: OpenInNew,
					hidden: !organisation.website,
					run: () => this.goToOrganisation(organisation),
				},
				{
					label: t('openregister', 'Add user'),
					icon: AccountMultiplePlus,
					run: () => this.openJoinModal(organisation),
				},
			]
		},

		/**
		 * Open the delete modal of an organisation.
		 *
		 * @spec exclude UI plumbing — store delegation.
		 * @param {object} organisation - organisation row
		 * @return {void}
		 */
		openDeleteModal(organisation) {
			organisationStore.setOrganisationItem(organisation)
			navigationStore.setModal('deleteOrganisation')
		},

		/**
		 * Reload the organisation list from the store.
		 *
		 * @spec exclude UI plumbing — refresh button delegates to the store.
		 * @return {Promise<void>}
		 */
		async handleRefresh() {
			this.isRefreshing = true
			try {
				await organisationStore.refreshOrganisationList()
			} finally {
				this.isRefreshing = false
			}
		},

		/**
		 * Compute the CSS row class marking the active organisation.
		 *
		 * @spec exclude UI plumbing — derived row-styling helper.
		 * @param {object} organisation - organisation row
		 * @return {string}
		 */
		getRowClass(organisation) {
			return this.isActiveOrganisation(organisation)
				? 'viewTableRow--active'
				: ''
		},

		/**
		 * Whether an organisation is the active one.
		 *
		 * @spec exclude UI plumbing — display predicate; tenant contract owned by tenant-lifecycle.
		 * @param {object} organisation - organisation row
		 * @return {boolean}
		 */
		isActiveOrganisation(organisation) {
			return (
				organisationStore.userStats.active
				&& organisationStore.userStats.active.uuid === organisation.uuid
			)
		},

		/**
		 * Resolve the current Nextcloud user id.
		 *
		 * @spec exclude UI plumbing — global OC accessor for permission display.
		 * @return {string} user id or 'unknown'
		 */
		getCurrentUser() {
			// Get current user from global OC object (Nextcloud's way)
			return window.OC?.getCurrentUser?.()?.uid || 'unknown'
		},

		/**
		 * Whether the current user may edit an organisation: a Nextcloud
		 * administrator or the organisation's owner, the same rule the server's
		 * update applies (OrganisationService::isOrganisationAdmin).
		 *
		 * @spec exclude UI plumbing — display permission predicate; tenant contract owned by tenant-lifecycle.
		 * @param {object} organisation - organisation row
		 * @return {boolean}
		 */
		canEditOrganisation(organisation) {
			if (getCurrentUser()?.isAdmin === true) {
				return true
			}
			return organisation.owner === this.getCurrentUser()
		},

		/**
		 * Whether the current user may leave an organisation.
		 *
		 * @spec exclude UI plumbing — display permission predicate; tenant contract owned by tenant-lifecycle.
		 * @param {object} organisation - organisation row
		 * @return {boolean}
		 */
		canLeaveOrganisation(organisation) {
			// Can't leave if it's your only organisation or if you're the owner
			return (
				organisationStore.userStats.total > 1
				&& !organisation.isDefault
				&& organisation.owner !== this.getCurrentUser()
			)
		},

		/**
		 * Whether the current user may delete an organisation.
		 *
		 * @spec exclude UI plumbing — display permission predicate; tenant contract owned by tenant-lifecycle.
		 * @param {object} organisation - organisation row
		 * @return {boolean}
		 */
		canDeleteOrganisation(organisation) {
			// Only owners can delete, and can't delete default organisation
			return (
				!organisation.isDefault
				&& organisation.owner === this.getCurrentUser()
			)
		},

		/**
		 * Set the active organisation and reload app data.
		 *
		 * @spec exclude UI plumbing — store delegation + app reload; tenant switch contract owned by tenant-lifecycle.
		 * @param {string} uuid - organisation uuid
		 * @return {Promise<void>}
		 */
		async setActiveOrganisation(uuid) {
			try {
				await organisationStore.setActiveOrganisationById(uuid)
				showSuccess(
					t('openregister', 'Active organisation changed successfully'),
				)

				// Reload all hot-loaded data for the new organisation context
				await reloadAppData()
			} catch (error) {
				showError(switchFailure(error))
			}
		},

		/**
		 * Switch to an organisation from the switcher modal.
		 *
		 * @spec exclude UI plumbing — delegates to setActiveOrganisation + closes modal; tenant switch owned by tenant-lifecycle.
		 * @param {object} organisation - organisation row
		 * @return {Promise<void>}
		 */
		async switchToOrganisation(organisation) {
			try {
				await this.setActiveOrganisation(organisation.uuid)
				this.showOrganisationSwitcher = false
			} catch (error) {
				showError(
					t('openregister', 'Failed to switch organisation: {error}', {
						error: error.message,
					}),
				)
			}
		},

		/**
		 * Leave an organisation after confirmation.
		 *
		 * @spec exclude UI plumbing — confirm + store delegation + toast; membership contract owned by tenant-lifecycle.
		 * @param {object} organisation - organisation row
		 * @return {Promise<void>}
		 */
		async leaveOrganisation(organisation) {
			if (!confirm(leaveQuestion(organisation))) {
				return
			}

			try {
				await organisationStore.leaveOrganisation(organisation.uuid)
				showSuccess(t('openregister', 'Left organisation successfully'))
			} catch (error) {
				showError(leaveFailure(error))
			}
		},

		/**
		 * Track the selected organisation uuids for bulk actions.
		 *
		 * @spec exclude UI plumbing — row-selection state mutation; admin list contract owned by admin-list-views.
		 * @param {Array} ids - selected organisation uuids
		 * @return {void}
		 */
		onSelect(ids) {
			this.selectedOrganisations = ids
			if (ids.length === 1) {
				this.loadMeasuredUsage(
					organisationStore.userStats.list.filter(
						(item) => item.uuid === ids[0],
					),
				)
			}
		},

		/**
		 * The organisation with its measured usage once it has been read.
		 *
		 * @spec openspec/specs/organisation-quota/spec.md
		 * @param {object} organisation - organisation row
		 * @return {object}
		 */
		withMeasuredUsage(organisation) {
			const measured = this.measuredUsage[organisation.uuid]
			return measured
				? { ...organisation, usage: { ...organisation.usage, ...measured } }
				: organisation
		},

		/**
		 * A lifecycle action's button label in the usage panel.
		 *
		 * @spec openspec/specs/tenant-lifecycle/spec.md
		 * @param {string} action 'suspend', 'activate' or 'deprovision'
		 * @return {string}
		 */
		lifecycleActionLabel(action) {
			return (
				{
					suspend: t('openregister', 'Suspend'),
					activate: t('openregister', 'Reactivate'),
					deprovision: t('openregister', 'Remove organisation'),
				}[action] ?? action
			)
		},

		/**
		 * After a lifecycle action ran: close the dialog, say so and reread
		 * the list so the Status column and the panel show the new status.
		 *
		 * @spec openspec/specs/tenant-lifecycle/spec.md
		 * @param {object} result The organisation as the server answered it
		 * @return {Promise<void>}
		 */
		async onLifecycleDone(result) {
			const action = this.lifecycleAction
			this.lifecycleAction = null
			const name = result?.name ?? this.usageOrganisation?.name ?? ''
			showSuccess(lifecycleDoneMessage({ action, name }))
			await organisationStore.refreshOrganisationList()
		},

		/**
		 * The tenant lifecycle status of an organisation (active when unset).
		 *
		 * @spec openspec/specs/tenant-lifecycle/spec.md
		 * @param {object} organisation - organisation row
		 * @return {string}
		 */
		lifecycleOf(organisation) {
			return organisation?.status || 'active'
		},

		/**
		 * The Status column's text: the organisation's lifecycle status
		 * (board OrOrganisations), not whether it is the active one, which the
		 * name column's badge already shows.
		 *
		 * @spec openspec/specs/tenant-lifecycle/spec.md
		 * @param {object} organisation - organisation row
		 * @return {string}
		 */
		lifecycleLabel(organisation) {
			const labels = {
				provisioning: t('openregister', 'Provisioning'),
				active: t('openregister', 'Active'),
				suspended: t('openregister', 'Suspended'),
				deprovisioning: t('openregister', 'Being removed'),
				archived: t('openregister', 'Archived'),
				retained: t('openregister', 'Retained'),
			}
			const status = this.lifecycleOf(organisation)
			return labels[status] ?? status
		},

		/**
		 * The quota column's text: the highest share in use, or a dash.
		 *
		 * @spec openspec/specs/organisation-quota/spec.md
		 * @param {object} organisation - organisation row
		 * @return {string}
		 */
		quotaLabel(organisation) {
			const percent = quotaPercent(this.withMeasuredUsage(organisation))
			return percent === null ? '-' : `${percent}%`
		},

		/**
		 * Whether nine tenths or more of a quota is in use.
		 *
		 * @spec openspec/specs/organisation-quota/spec.md
		 * @param {object} organisation - organisation row
		 * @return {boolean}
		 */
		isQuotaHigh(organisation) {
			const percent = quotaPercent(this.withMeasuredUsage(organisation))
			return percent !== null && percent >= 90
		},

		/**
		 * Read the measured usage of the organisations that have a record or
		 * storage quota and were not read yet. Organisations without such a
		 * quota cost no request.
		 *
		 * @spec openspec/specs/organisation-quota/spec.md
		 * @param {Array<object>} organisations - organisation rows
		 * @return {Promise<void>}
		 */
		async loadMeasuredUsage(organisations) {
			const pending = (organisations || []).filter(
				(organisation) =>
					organisation?.uuid
					&& needsMeasuredUsage(organisation)
					&& !(organisation.uuid in this.measuredUsage),
			)
			await Promise.all(
				pending.map(async (organisation) => {
					const usage = await fetchMeasuredUsage(organisation.uuid)
					if (usage) {
						this.measuredUsage = {
							...this.measuredUsage,
							[organisation.uuid]: usage,
						}
					}
				}),
			)
		},

		/**
		 * Handle a page change from the paginator.
		 *
		 * @spec exclude UI plumbing — pagination state delegation; admin list contract owned by admin-list-views.
		 * @param {number} page - new page number
		 * @return {void}
		 */
		onPageChanged(page) {
			organisationStore.setPagination(page, organisationStore.pagination.limit)
		},

		/**
		 * Handle a page-size change from the paginator.
		 *
		 * @spec exclude UI plumbing — pagination state delegation; admin list contract owned by admin-list-views.
		 * @param {number} pageSize - new page size
		 * @return {void}
		 */
		onPageSizeChanged(pageSize) {
			organisationStore.setPagination(1, pageSize)
		},

		/**
		 * Format a date for display.
		 *
		 * @spec exclude UI plumbing — pure display formatter, no observable contract.
		 * @param {string} dateString - ISO date string
		 * @return {string} localized date/time
		 */
		formatDate(dateString) {
			return (
				new Date(dateString).toLocaleDateString({
					day: '2-digit',
					month: '2-digit',
					year: 'numeric',
				})
				+ ', '
				+ new Date(dateString).toLocaleTimeString({
					hour: '2-digit',
					minute: '2-digit',
				})
			)
		},

		// Organisation Modal Methods
		/**
		 * Open the create-organisation modal.
		 *
		 * @spec exclude UI plumbing — store-set + modal dispatch; tenant CRUD owned by tenant-lifecycle.
		 * @return {void}
		 */
		createOrganisation() {
			organisationStore.setOrganisationItem(null)
			navigationStore.setModal('editOrganisation')
		},

		/**
		 * Open the edit-organisation modal for a row.
		 *
		 * @spec exclude UI plumbing — store-set + modal dispatch; tenant CRUD owned by tenant-lifecycle.
		 * @param {object} organisation - organisation row
		 * @return {void}
		 */
		editOrganisation(organisation) {
			organisationStore.setOrganisationItem(organisation)
			navigationStore.setModal('editOrganisation')
		},

		/**
		 * Open the join-organisation modal with transfer data.
		 *
		 * @spec exclude UI plumbing — transfer-data set + modal dispatch; membership contract owned by tenant-lifecycle.
		 * @param {object} organisation - organisation row
		 * @return {void}
		 */
		openJoinModal(organisation) {
			// Set the transfer data with the organisation UUID
			navigationStore.setTransferData({
				organisationUuid: organisation.uuid,
			})
			// Open the join organisation modal
			navigationStore.setModal('joinOrganisation')
		},

		/**
		 * Open the manage-roles modal for a row.
		 *
		 * @spec exclude UI plumbing — store-set + modal dispatch; role contract owned by tenant-lifecycle.
		 * @param {object} organisation - organisation row
		 * @return {void}
		 */
		openManageRolesModal(organisation) {
			// Set the organisation item in store
			organisationStore.setOrganisationItem(organisation)
			// Open the manage organisation roles modal
			navigationStore.setModal('manageOrganisationRoles')
		},

		// Organisation Action Methods
		/**
		 * Open the organisation's website in a new tab.
		 *
		 * @spec exclude UI plumbing — external window.open navigation, no observable contract.
		 * @param {object} organisation - organisation row
		 * @return {void}
		 */
		goToOrganisation(organisation) {
			if (organisation.website) {
				let websiteUrl = organisation.website
				// Add https:// if no protocol is specified
				if (
					!websiteUrl.startsWith('http://')
					&& !websiteUrl.startsWith('https://')
				) {
					websiteUrl = 'https://' + websiteUrl
				}
				window.open(websiteUrl, '_blank')
			}
		},
		// Notification methods removed - use showSuccess/showError directly from @nextcloud/dialogs
	},
}
</script>

<style scoped lang="scss">
@use '../../styles/views.scss' as *;

/* Table row accent for the active organisation. Drawn with an inset box-shadow,
   never border-left: a border adds layout width and shifts the row's cell
   content sideways, while box-shadow paints inside the box. Matches
   .cn-table-row--selected.

   Skipped on a selected row so the library's .cn-table-row--selected accent
   wins — scoping adds a [data-v-*] attribute, which would otherwise outweigh
   the library's single-class rule. */
:deep(.viewTableRow--active:not(.cn-table-row--selected)) {
	box-shadow: inset 3px 0 0 0 var(--color-success);
}

/* Active organisation banner */
.activeOrgBanner {
	background: var(--color-primary-light);
	border: 1px solid var(--color-primary-element-light);
	border-radius: 8px;
	padding: 16px;
	margin-bottom: 20px;
	display: flex;
	align-items: center;
	justify-content: space-between;
}

.activeOrgInfo {
	display: flex;
	align-items: center;
	gap: 8px;
}

.activeOrgLabel {
	font-weight: 600;
	color: var(--color-text-dark);
}

.activeOrgName {
	font-weight: 700;
	color: var(--color-primary-text);
}

.defaultBadge,
.activeBadge {
	display: inline-block;
	padding: 2px 8px;
	border-radius: 12px;
	font-size: 11px;
	font-weight: 600;
	text-transform: uppercase;
	white-space: nowrap;
}

@include default-badge-rules;

/* Cards styling */
.active-org-card {
	border: 2px solid var(--color-success) !important;
	background: var(--color-success-light) !important;
}

.organisationInfo {
	padding: 16px 0;
}

.description {
	color: var(--color-text-lighter);
	margin-bottom: 12px;
	font-style: italic;
}

.organisationStats {
	display: flex;
	flex-direction: column;
	gap: 4px;
}

.stat {
	display: flex;
	justify-content: space-between;
}

.statLabel {
	color: var(--color-text-lighter);
	font-size: 12px;
}

.statValue {
	font-weight: 600;
	font-size: 12px;
}

/* Title with badges layout */
@include title-with-badges;

.lifecycle {
	font-weight: 600;
}

.lifecycle--active {
	color: var(--color-success-text, var(--color-success));
}

.lifecycle--suspended,
.lifecycle--provisioning {
	color: var(--color-warning-text, var(--color-warning));
}

.lifecycle--deprovisioning {
	color: var(--color-error-text, var(--color-error));
}

.lifecycle--archived,
.lifecycle--retained {
	color: var(--color-text-maxcontrast);
}

.quotaPercent {
	font-variant-numeric: tabular-nums;
}

.quotaPercent--high {
	color: var(--color-error-text, var(--color-error));
	font-weight: 600;
}

/* Usage panel of the selected organisation (board OrOrganisations). No side
   accent: the panel is rounded. */
.usagePanel {
	margin: 0 16px 16px;
	padding: 16px;
	border: 1px solid var(--color-border);
	border-radius: var(--border-radius-large);
	background: var(--color-main-background);
}

.usagePanelHeader {
	display: flex;
	align-items: flex-start;
	justify-content: space-between;
	gap: 12px;
}

.memberCount {
	color: var(--color-text-maxcontrast);
	font-size: 14px;
}

.usagePanelActions {
	display: flex;
	flex-wrap: wrap;
	gap: 8px;
	align-items: flex-start;
}

.usagePanelLabel {
	color: var(--color-text-maxcontrast);
	font-size: 12px;
}

.usagePanelName {
	margin: 2px 0 0;
	font-size: 16px;
}

.usagePanelLines {
	display: grid;
	grid-template-columns: repeat(auto-fit, minmax(160px, 1fr));
	gap: 12px;
	margin: 12px 0 0;
}

.usagePanelLine {
	display: flex;
	flex-direction: column;
	align-items: flex-start;
}

.usagePanelLine dt,
.usagePanelLine dd {
	margin: 0;
	padding: 0;
	text-align: start;
}

.usagePanelLine dt {
	color: var(--color-text-maxcontrast);
	font-size: 12px;
}

.usagePanelLine dd {
	margin-top: 2px;
	font-weight: 600;
	font-variant-numeric: tabular-nums;
}

.usagePanelEmpty {
	margin: 12px 0 0;
	color: var(--color-text-maxcontrast);
}
</style>
