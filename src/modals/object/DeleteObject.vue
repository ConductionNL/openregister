<script setup>
import { translate as t } from '@nextcloud/l10n'
import { navigationStore, objectStore } from '../../store/store.js'
</script>

<template>
	<ConfirmDialogFrame
		v-if="navigationStore.dialog === 'deleteObject'"
		:name="dialogName(objectStore.objectItem)"
		:success="success"
		:error="error"
		:loading="loading"
		:showConfirm="success === null"
		:successText="
			n(
				'openregister',
				'Object successfully deleted',
				'Objects successfully deleted',
				1,
			)
		"
		:closeLabel="
			success === null
				? t('openregister', 'Cancel')
				: t('openregister', 'Close')
		"
		:confirmLabel="t('openregister', 'Delete')"
		@cancel="closeDialog"
		@confirm="deleteObject()">
		<p v-if="success === null">
			{{
				t(
					'openregister',
					'Do you want to permanently delete {name}? This action cannot be undone.',
					{ name: objectName(objectStore.objectItem) },
				)
			}}
		</p>
	</ConfirmDialogFrame>
</template>

<script>
import ConfirmDialogFrame from '../shared/ConfirmDialogFrame.vue'
import { confirmDialogState } from '../shared/confirmDialogState.js'
import { objectName as nameOf } from './objectName.js'

/**
 * Where an object lives: its register, schema and id.
 *
 * @param {object|null} item The object
 * @return {{register: *, schema: *, id: *}} Its address
 * @throws {Error} When the object lacks its register, schema or id
 */
function objectAddress(item) {
	const self = item?.['@self']
	const register = self?.register
	const schema = self?.schema
	const id = self?.id

	if (!register || !schema || !id) {
		throw new Error(
			'Object is missing required metadata (register, schema, or id)',
		)
	}
	return { register, schema, id }
}

/**
 * The object type and id of an object, registering the type with the store
 * when it does not know it yet.
 *
 * @param {object|null} item The object to delete
 * @return {{type: string, id: string}} Its type slug and id
 * @throws {Error} When the object lacks its register, schema or id
 */
function registeredObjectType(item) {
	const { register, schema, id } = objectAddress(item)
	const type = objectStore.createObjectTypeSlug(register, schema)
	if (!objectStore.objectTypes.includes(type)) {
		objectStore.registerObjectType(type, schema, register)
	}
	return { type, id }
}

export default {
	name: 'DeleteObject',
	components: {
		ConfirmDialogFrame,
	},

	mixins: [confirmDialogState(null)],

	methods: {
		objectName: nameOf,

		/**
		 * Dialog title: the schema and the object's name, or a plain title when the object has no name.
		 *
		 * @param {object|null} item The object to delete
		 * @return {string}
		 * @spec openspec/specs/entity-management-modals/spec.md
		 */
		dialogName(item) {
			const name = nameOf(item)
			if (!name) {
				return t('openregister', 'Delete object')
			}
			const schema = item?.['@self']?.schema?.title
			return t('openregister', 'Delete {name}', {
				name: schema ? `${schema}: ${name}` : name,
			})
		},

		/**
		 * @spec exclude Modal action plumbing — delegates deletion to objectStore.deleteObject (lifecycle owned elsewhere).
		 */
		async deleteObject() {
			this.loading = true

			try {
				const { type, id } = registeredObjectType(objectStore.objectItem)
				const success = await objectStore.deleteObject(type, id)
				this.showDeleteOutcome(success, type)
				if (success) {
					this.leaveDeletedObject(id)
				}
			} catch (error) {
				this.showDeleteError(error)
			} finally {
				this.loading = false
			}
		},

		/**
		 * Show why the delete failed.
		 *
		 * @param {Error} error The failure.
		 * @return {void}
		 */
		showDeleteError(error) {
			this.success = false
			this.error =
				error.message || 'An error occurred while deleting the object'
		},

		/**
		 * Leave the detail page of the object just deleted: its url now names
		 * nothing, so a reload or a shared link would open a dead page
		 * (openregister#774). Back to the objects list, replacing the history
		 * entry so Back does not return to it.
		 *
		 * @param {string} id The deleted object's id
		 * @return {void}
		 * @spec openspec/specs/entity-management-modals/spec.md
		 */
		leaveDeletedObject(id) {
			const route = this.$route
			if (
				route?.name !== 'objectDetail'
				|| String(route.params?.id) !== String(id)
			) {
				return
			}
			objectStore.setObjectItem(null)
			this.$router.replace({ path: '/objects' })
		},

		/**
		 * Show whether the delete went through; on success refresh the list
		 * and close the dialog after a moment.
		 *
		 * @param {boolean} success Whether the store deleted the object
		 * @param {string} type The object type slug the delete went to
		 * @return {void}
		 */
		showDeleteOutcome(success, type) {
			this.success = success
			this.error = success
				? false
				: objectStore.errors?.[type] || 'Failed to delete object'
			if (success) {
				objectStore.refetchSearchCollection()
				this.closeModalTimeout = setTimeout(this.closeDialog, 2000)
			}
		},
	},
}
</script>
