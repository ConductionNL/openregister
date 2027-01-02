<script setup>
import { translate as t } from '@nextcloud/l10n'
import { navigationStore, objectStore } from '../../store/store.js'
import { objectName } from './objectName.js'
</script>

<template>
	<CnDialog
		v-if="navigationStore.modal === 'lockObject'"
		:name="
			t('openregister', 'Lock {name}', {
				name:
					objectName(objectStore.objectItem)
					|| t('openregister', 'Object'),
			})
		"
		size="normal"
		noClose>
		<p v-if="success === null">
			{{
				t(
					'openregister',
					'Do you want to lock {name}? Locking an object prevents other users from changing it until it is unlocked. You can give an optional process name to say why it is locked, and a duration after which it unlocks by itself. Only the user who locked the object or an administrator can unlock it earlier.',
					{ name: objectName(objectStore.objectItem) },
				)
			}}
		</p>
		<NcNoteCard v-if="success" type="success">
			<p>{{ t('openregister', 'Object successfully locked') }}</p>
		</NcNoteCard>
		<NcNoteCard v-if="error" type="error">
			<p>{{ error }}</p>
		</NcNoteCard>

		<template #actions>
			<CloseCancelButton :success="success" @click="closeModal" />
			<NcButton
				:disabled="loading || success"
				variant="primary"
				@click="lockObject()">
				<template #icon>
					<NcLoadingIcon v-if="loading" :size="20" />
					<LockOutline v-else :size="20" />
				</template>
				{{ t('openregister', 'Lock') }}
			</NcButton>
		</template>

		<div v-if="!success" class="formContainer">
			<NcTextField
				v-model="process"
				:label="t('openregister', 'Process name (optional)')"
				:disabled="loading" />
			<NcTextField
				v-model="duration"
				type="number"
				:label="t('openregister', 'Duration in seconds (optional)')"
				:disabled="loading" />
		</div>
	</CnDialog>
</template>

<script>
import { CnDialog } from '@conduction/nextcloud-vue'
import { NcButton, NcLoadingIcon, NcNoteCard, NcTextField } from '@nextcloud/vue'
import LockOutline from 'vue-material-design-icons/LockOutline.vue'
import CloseCancelButton from '../../components/shared/CloseCancelButton.vue'

/**
 * Where an object lives: its register, schema and id.
 *
 * @param {object|null} item The object
 * @return {{register: string, schema: string, id: string}} Its address
 * @throws {Error} When the object lacks its register, schema or id
 * @spec exclude Address lookup for the lock modal; plumbing.
 */
function objectAddress(item) {
	const self = item?.['@self']
	const address = {
		register: self?.register,
		schema: self?.schema,
		id: item?.id || self?.id,
	}
	if (!Object.values(address).every(Boolean)) {
		throw new Error(t('openregister', 'Failed to lock object'))
	}
	return address
}

export default {
	name: 'LockObject',
	components: {
		CnDialog,
		NcTextField,
		NcButton,
		NcLoadingIcon,
		NcNoteCard,
		LockOutline,
		CloseCancelButton,
	},

	data() {
		return {
			process: '',
			duration: 3600,
			success: null,
			loading: false,
			error: null,
			closeModalTimeout: null,
		}
	},

	methods: {
		/**
		 * @spec openspec/specs/entity-management-modals/spec.md
		 */
		closeModal() {
			navigationStore.setModal(false)
			clearTimeout(this.closeModalTimeout)
			this.success = null
			this.loading = false
			this.error = null
			this.process = ''
			this.duration = 3600
		},

		/**
		 * @spec exclude Lock-confirm handler delegating to objectStore.lockObject; entity lock lives in the store, this is modal orchestration plumbing.
		 */
		async lockObject() {
			this.loading = true

			try {
				await this.requestLock()
				this.success = true
				this.error = null
				this.closeModalTimeout = setTimeout(this.closeModal, 2000)
			} catch (error) {
				this.error =
					error.message || t('openregister', 'Failed to lock object')
			} finally {
				this.loading = false
			}
		},

		/**
		 * Lock the object, for the process and duration given, if any. The
		 * object's register-schema type is registered with the store first, as
		 * the store's `lockObject(type, objectId, options)` expects.
		 *
		 * @return {Promise<object>} The store's answer
		 * @throws {Error} When the object lacks its register, schema or id
		 * @spec exclude Lock-confirm helper delegating to objectStore.lockObject; modal orchestration plumbing.
		 */
		requestLock() {
			const { register, schema, id } = objectAddress(objectStore.objectItem)
			const type = `${register}-${schema}`
			if (!objectStore.objectTypes?.includes(type)) {
				objectStore.registerObjectType(type, schema, register)
			}

			return objectStore.lockObject(type, id, {
				process: this.process || undefined,
				duration: this.duration || undefined,
			})
		},
	},
}
</script>
