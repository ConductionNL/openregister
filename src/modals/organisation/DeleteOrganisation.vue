<script setup>
import { translate as t } from '@nextcloud/l10n'
import { navigationStore, organisationStore } from '../../store/store.js'
</script>

<template>
	<ConfirmDialogFrame
		:name="t('openregister', 'Delete organisation')"
		:success="success"
		:error="error"
		:loading="loading"
		:showConfirm="!success"
		:confirmDisabled="!canDelete"
		:successText="t('openregister', 'Organisation successfully deleted')"
		:closeLabel="
			success ? t('openregister', 'Close') : t('openregister', 'Cancel')
		"
		:confirmLabel="t('openregister', 'Delete organisation')"
		@cancel="closeDialog"
		@confirm="deleteOrganisation()">
		<p v-if="!success && canDelete">
			{{ t('openregister', 'Are you sure you want to permanently delete') }}
			<b>{{ organisationStore.organisationItem?.name }}</b>?
			{{ t('openregister', 'This action cannot be undone.') }}
		</p>
		<p
			v-if="
				!success
				&& !canDelete
				&& organisationStore.organisationItem?.isDefault
			">
			{{
				t(
					'openregister',
					'The default organisation cannot be deleted, because the system needs it to work.',
				)
			}}
		</p>
		<p v-if="!success && !canDelete && !isOwner">
			{{
				t(
					'openregister',
					'You can only delete organisations you own. You are not the owner of {name}.',
					{ name: organisationStore.organisationItem?.name },
				)
			}}
		</p>
		<p v-if="!success && !canDelete && hasMembers">
			{{
				t(
					'openregister',
					'This organisation still has members. Remove all members before deleting it.',
				)
			}}
			{{ t('openregister', 'Members ({count})', { count: memberCount }) }}
		</p>
		<p v-if="!success && !canDelete && isActiveOrganisation">
			{{
				t(
					'openregister',
					'Your active organisation cannot be deleted. Switch to another organisation first.',
				)
			}}
		</p>

		<NcNoteCard v-if="!success && canDelete" type="warning">
			<p>
				<strong>{{ t('openregister', 'Warning:') }}</strong>
				{{ t('openregister', 'This will permanently delete:') }}
			</p>
			<ul>
				<li>
					{{ t('openregister', 'The organisation and all its metadata') }}
				</li>
				<li>
					{{
						t(
							'openregister',
							'All registers, schemas and objects of this organisation',
						)
					}}
				</li>
				<li>
					{{
						t(
							'openregister',
							'All audit trails and search history of this organisation',
						)
					}}
				</li>
			</ul>
		</NcNoteCard>
	</ConfirmDialogFrame>
</template>

<script>
import { NcNoteCard } from '@nextcloud/vue'
import ConfirmDialogFrame from '../shared/ConfirmDialogFrame.vue'
import { confirmDialogState } from '../shared/confirmDialogState.js'

export default {
	name: 'DeleteOrganisation',
	components: {
		ConfirmDialogFrame,
		NcNoteCard,
	},

	mixins: [confirmDialogState(false)],

	computed: {
		/**
		 * @spec exclude Computed ownership check gating the delete UI; UI state helper.
		 */
		isOwner() {
			// Check if current user is the owner of the organisation
			const currentUser = this.getCurrentUser()
			return organisationStore.organisationItem?.owner === currentUser
		},

		/**
		 * @spec exclude Computed member-presence check for the delete warning; UI state helper.
		 */
		hasMembers() {
			// Check if organisation has members (excluding the owner)
			return (organisationStore.organisationItem?.users?.length || 0) > 1
		},

		/**
		 * @spec exclude Computed member count for display; UI presentation helper.
		 */
		memberCount() {
			return organisationStore.organisationItem?.users?.length || 0
		},

		/**
		 * @spec exclude Computed check whether this org is the active one; UI state helper.
		 */
		isActiveOrganisation() {
			// Check if this is the currently active organisation
			return (
				organisationStore.userStats.active
				&& organisationStore.userStats.active.uuid
					=== organisationStore.organisationItem?.uuid
			)
		},

		/**
		 * @spec exclude Computed delete-enablement guard combining ownership/membership/active checks; UI validation helper.
		 */
		canDelete() {
			// Can only delete if:
			// 1. Not the default organisation
			// 2. User is the owner
			// 3. No other members (or only the owner)
			// 4. Not the currently active organisation
			return (
				!organisationStore.organisationItem?.isDefault
				&& this.isOwner
				&& !this.hasMembers
				&& !this.isActiveOrganisation
			)
		},
	},

	methods: {
		/**
		 * @spec openspec/specs/entity-management-modals/spec.md
		 */
		getCurrentUser() {
			// Implementation would depend on how you get current user
			return 'current-user' // Placeholder
		},

		/**
		 * @spec exclude Modal close handler resetting navigationStore.modal and local state; UI plumbing.
		 */
		closeDialog() {
			navigationStore.setModal(false)
			clearTimeout(this.closeModalTimeout)
			this.success = false
			this.loading = false
			this.error = false
		},

		/**
		 * @spec exclude Delete-confirm handler delegating to organisationStore.deleteOrganisation; entity mutation lives in the store, this is modal orchestration plumbing.
		 */
		async deleteOrganisation() {
			this.loading = true
			this.error = null

			try {
				const { response } = await organisationStore.deleteOrganisation({
					...organisationStore.organisationItem,
				})
				this.showDeleteResult(response)
			} catch (error) {
				this.showDeleteFailure(error)
			} finally {
				this.loading = false
			}
		},

		/**
		 * Record the outcome of the delete; on success go back to the
		 * organisations list and close the dialog after a moment.
		 *
		 * @param {Response} response The delete answer
		 * @return {void}
		 */
		showDeleteResult(response) {
			this.success = response.ok
			if (!response.ok) {
				return
			}
			this.$router.push('/organisation')
			this.closeModalTimeout = setTimeout(this.closeDialog, 2000)
		},

		/**
		 * Log a failed delete and show why.
		 *
		 * @param {Error} error What went wrong
		 * @return {void}
		 */
		showDeleteFailure(error) {
			console.error('Error deleting organisation:', error)
			this.success = false
			this.error =
				error.message
				|| t(
					'openregister',
					'An error occurred while deleting the organisation',
				)
		},
	},
}
</script>
