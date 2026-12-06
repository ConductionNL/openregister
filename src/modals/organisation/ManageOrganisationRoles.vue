<script setup>
import { translate as t } from '@nextcloud/l10n'
</script>

<template>
	<CnDialog
		:name="t('openregister', 'Manage Organisation Roles')"
		size="normal"
		@update:open="handleDialogClose">
		<NcNoteCard v-if="success" type="success">
			<p>{{ t('openregister', 'Roles updated successfully') }}</p>
		</NcNoteCard>
		<NcNoteCard v-if="error" type="error">
			<p>{{ error }}</p>
		</NcNoteCard>

		<div v-if="!success" class="roles-manager">
			<!-- Organisation Info -->
			<div class="organisation-info">
				<h3>{{ organisationItem.name }}</h3>
				<p class="info-text">
					{{
						t(
							'openregister',
							'Select which Nextcloud groups are available for this organisation. Users in these groups will have access to organisation resources.',
						)
					}}
				</p>
			</div>

			<!-- Selected Roles -->
			<div v-if="selectedRoles.length > 0" class="selected-roles-section">
				<h4>
					{{ t('openregister', 'Selected Groups') }} ({{
						selectedRoles.length
					}})
				</h4>
				<div class="roles-list">
					<div
						v-for="role in selectedRoles"
						:key="role.id"
						class="role-chip">
						<AccountGroup :size="16" />
						<span class="role-name">{{ role.name }}</span>
						<NcButton
							variant="tertiary"
							:aria-label="t('openregister', 'Remove group')"
							@click="removeRole(role)">
							<template #icon>
								<Close :size="16" />
							</template>
						</NcButton>
					</div>
				</div>
			</div>

			<!-- Add Roles -->
			<div class="add-roles-section">
				<h4>{{ t('openregister', 'Add Groups') }}</h4>
				<NcSelect
					v-model="roleToAdd"
					:options="availableGroupOptions"
					:placeholder="
						t('openregister', 'Select a Nextcloud group to add')
					"
					:loading="loadingGroups"
					:filterable="true"
					labelOutside
					:inputLabel="t('openregister', 'Nextcloud Groups')"
					@update:modelValue="addRole">
					<template #option="{ name, userCount }">
						<div class="group-option">
							<AccountGroup :size="20" />
							<div class="group-info">
								<span class="group-name">{{ name }}</span>
								<span class="group-meta"
									>{{ userCount }}
									{{ t('openregister', 'members') }}</span
								>
							</div>
						</div>
					</template>
				</NcSelect>
			</div>
		</div>

		<template #actions>
			<CloseCancelButton :success="success" @click="closeModal" />
			<NcButton
				v-if="!success"
				:disabled="loading || !hasChanges"
				variant="primary"
				@click="saveRoles()">
				<template #icon>
					<NcLoadingIcon v-if="loading" :size="20" />
					<ContentSaveOutline v-else :size="20" />
				</template>
				{{ t('openregister', 'Save Roles') }}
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
	NcLoadingIcon,
	NcNoteCard,
	NcSelect,
} from '@nextcloud/vue'
import AccountGroup from 'vue-material-design-icons/AccountGroup.vue'
import Close from 'vue-material-design-icons/Close.vue'
import ContentSaveOutline from 'vue-material-design-icons/ContentSaveOutline.vue'
import CloseCancelButton from '../../components/shared/CloseCancelButton.vue'
import { navigationStore, organisationStore } from '../../store/store.js'

/**
 * The organisation the modal starts from: unnamed, without roles.
 *
 * @return {{name: string, roles: Array}} The organisation
 */
function unnamedOrganisation() {
	return {
		name: '',
		roles: [],
	}
}

/**
 * Fetch the Nextcloud groups from the OCS API (v1, for compatibility).
 *
 * @return {Promise<object>} The axios response
 */
function fetchNextcloudGroups() {
	return axios.get(generateUrl('/ocs/v1.php/cloud/groups?format=json'), {
		headers: {
			'OCS-APIRequest': 'true',
			Accept: 'application/json',
		},
	})
}

/**
 * Group ids as role options.
 *
 * @param {Array<string>} groupIds The group ids
 * @return {Array<{id: string, name: string, userCount: number}>} The options
 */
function groupOptions(groupIds) {
	return groupIds.map((groupId) => ({
		id: groupId,
		name: groupId,
		userCount: 0, // v1 API doesn't provide user count in list
	}))
}

/**
 * ManageOrganisationRoles
 * Modal component for managing organisation roles using Nextcloud groups
 *
 * @module Components
 * @package
 * @author   Conduction Development Team <info@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license EUPL-1.2
 * @version  1.0.0
 * @see      https://www.openregister.nl
 */
export default {
	name: 'ManageOrganisationRoles',
	components: {
		CnDialog,
		NcButton,
		NcLoadingIcon,
		NcNoteCard,
		NcSelect,
		// Icons
		ContentSaveOutline,
		CloseCancelButton,
		Close,
		AccountGroup,
	},

	data() {
		return {
			organisationItem: unnamedOrganisation(),

			selectedRoles: [],
			originalRoles: [],
			availableGroups: [],
			roleToAdd: null,
			loadingGroups: false,
			loading: false,
			success: false,
			error: null,
			closeModalTimeout: null,
		}
	},

	computed: {
		/**
		 * Get available groups that haven't been selected yet
		 *
		 * @return {Array} Available groups
		 * @spec exclude computed display helper filtering available groups
		 */
		availableGroupOptions() {
			const selectedIds = this.selectedRoles.map((r) => r.id)
			return this.availableGroups
				.filter((group) => !selectedIds.includes(group.id))
				.map((group) => ({
					...group,
					label: group.name,
				}))
		},

		/**
		 * Check if there are unsaved changes
		 *
		 * @return {boolean} True if there are changes
		 * @spec exclude computed dirty-state flag for unsaved changes
		 */
		hasChanges() {
			const originalIds = this.originalRoles.map((r) => r.id).sort()
			const currentIds = this.selectedRoles.map((r) => r.id).sort()
			return JSON.stringify(originalIds) !== JSON.stringify(currentIds)
		},
	},

	/**
	 * @spec exclude Vue lifecycle hook loading initial modal data
	 */
	mounted() {
		this.initializeOrganisationItem()
		this.loadNextcloudGroups()
	},

	methods: {
		/**
		 * Initialize organisation data
		 *
		 * @return {void}
		 * @spec exclude form-state initializer from organisationStore
		 */
		initializeOrganisationItem() {
			if (organisationStore.organisationItem?.uuid) {
				this.organisationItem = {
					...this.organisationItem,
					...organisationStore.organisationItem,
				}

				// Initialize selected roles from organisation
				this.selectedRoles = Array.isArray(this.organisationItem.roles)
					? [...this.organisationItem.roles]
					: []
				this.originalRoles = [...this.selectedRoles]
			}
		},

		/**
		 * Load available Nextcloud groups
		 *
		 * @return {Promise<void>}
		 * @spec exclude form-state loader for Nextcloud groups via OCS API
		 */
		async loadNextcloudGroups() {
			this.loadingGroups = true
			try {
				const response = await fetchNextcloudGroups()

				// v1 API returns groups as a simple array of group IDs
				if (response.data?.ocs?.data?.groups) {
					this.availableGroups = groupOptions(response.data.ocs.data.groups)
				}
			} catch (error) {
				this.showGroupsFailure(error)
			} finally {
				this.loadingGroups = false
			}
		},

		/**
		 * Log a failed group load and say so.
		 *
		 * @param {Error} error What went wrong
		 * @return {void}
		 */
		showGroupsFailure(error) {
			console.error('Error loading Nextcloud groups:', error)
			this.error = this.t(
				'openregister',
				'Failed to load Nextcloud groups',
			)
		},

		/**
		 * Add a role/group to the organisation
		 *
		 * @param {object} group - The group to add
		 * @return {void}
		 * @spec exclude form-state helper adding a role to selection
		 */
		addRole(group) {
			if (group && !this.selectedRoles.find((r) => r.id === group.id)) {
				this.selectedRoles.push({
					id: group.id,
					name: group.name,
					userCount: group.userCount,
				})
			}
			this.roleToAdd = null
		},

		/**
		 * Remove a role/group from the organisation
		 *
		 * @param {object} role - The role to remove
		 * @return {void}
		 * @spec exclude form-state helper removing a role from selection
		 */
		removeRole(role) {
			this.selectedRoles = this.selectedRoles.filter((r) => r.id !== role.id)
		},

		/**
		 * Save the roles to the organisation
		 *
		 * @return {Promise<void>}
		 * @spec exclude modal submit handler delegating to organisationStore.saveOrganisation
		 */
		async saveRoles() {
			this.loading = true
			this.error = null

			try {
				await this.storeRoles()
			} catch (error) {
				this.showSaveFailure(error)
			} finally {
				this.loading = false
			}
		},

		/**
		 * Store the chosen roles on the organisation, remember them as saved
		 * and close after two seconds.
		 *
		 * @return {Promise<void>}
		 */
		async storeRoles() {
			await organisationStore.saveOrganisation({
				...this.organisationItem,
				roles: this.selectedRoles,
			})

			this.success = true
			this.originalRoles = [...this.selectedRoles]

			// Auto-close after 2 seconds
			this.closeModalTimeout = setTimeout(this.closeModal, 2000)
		},

		/**
		 * Log a failed save and say why it failed.
		 *
		 * @param {Error} error What went wrong
		 * @return {void}
		 */
		showSaveFailure(error) {
			console.error('Error saving roles:', error)
			this.error =
				error.message || this.t('openregister', 'Failed to save roles')
		},

		/**
		 * Close the modal
		 *
		 * @return {void}
		 * @spec exclude modal close + form-state reset handler
		 */
		closeModal() {
			this.success = false
			this.error = null
			navigationStore.setModal(false)
			navigationStore.setDialog(false)
			clearTimeout(this.closeModalTimeout)
		},

		/**
		 * Handle dialog close
		 *
		 * @return {void}
		 * @spec exclude modal open/close UI handler
		 */
		handleDialogClose() {
			this.closeModal()
		},
	},
}
</script>

<style scoped>
.roles-manager {
	display: flex;
	flex-direction: column;
	gap: 24px;
	padding: 8px 0;
}

.organisation-info h3 {
	margin: 0 0 8px 0;
	font-size: 18px;
	font-weight: 600;
	color: var(--color-main-text);
}

.info-text {
	margin: 0;
	font-size: 14px;
	color: var(--color-text-maxcontrast);
	line-height: 1.4;
}

.selected-roles-section,
.add-roles-section {
	display: flex;
	flex-direction: column;
	gap: 12px;
}

.selected-roles-section h4,
.add-roles-section h4 {
	margin: 0;
	font-size: 14px;
	font-weight: 600;
	color: var(--color-main-text);
}

.roles-list {
	display: flex;
	flex-wrap: wrap;
	gap: 8px;
}

.role-chip {
	display: flex;
	align-items: center;
	gap: 8px;
	padding: 6px 8px 6px 12px;
	background: var(--color-primary-element-light);
	border: 1px solid var(--color-primary-element);
	border-radius: 16px;
	font-size: 14px;
	color: var(--color-primary-element-text);
}

.role-chip .material-design-icon {
	color: var(--color-primary-element);
}

.role-name {
	font-weight: 500;
}

.role-chip button {
	min-width: auto !important;
	min-height: auto !important;
	padding: 2px !important;
}

.group-option {
	display: flex;
	align-items: center;
	gap: 12px;
	width: 100%;
}

.group-info {
	display: flex;
	flex-direction: column;
	gap: 2px;
	flex: 1;
}

.group-name {
	font-weight: 500;
	color: var(--color-main-text);
}

.group-meta {
	font-size: 12px;
	color: var(--color-text-maxcontrast);
}
</style>
