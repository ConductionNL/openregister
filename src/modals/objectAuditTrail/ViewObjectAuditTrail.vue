<script setup>
import { translate as t } from '@nextcloud/l10n'
import {
	navigationStore,
	objectStore,
	registerStore,
	schemaStore,
} from '../../store/store.js'
</script>

<template>
	<CnDialog
		:name="t('openregister', 'Audit trail ID: {id}', { id: auditTrail.id })"
		size="normal"
		@closing="closeDialog">
		<div class="modal__content">
			<div class="audit-item">
				<div class="audit-item-details">
					<p>
						<strong>{{ t('openregister', 'Action:') }}</strong>
						{{ auditTrail.action }}
					</p>
					<p>
						<strong>{{ t('openregister', 'User') }}:</strong>
						{{ auditTrail.userName }} ({{ auditTrail.user }})
					</p>
					<p>
						<strong>{{ t('openregister', 'Session') }}:</strong>
						{{ auditTrail.session }}
					</p>
					<p>
						<strong>{{ t('openregister', 'IP address') }}:</strong>
						{{ auditTrail.ipAddress }}
					</p>
					<p>
						<strong>{{ t('openregister', 'Created:') }}</strong>
						{{ new Date(auditTrail.created).toLocaleString() }}
					</p>
					<p v-if="changeReason">
						<strong>{{ t('openregister', 'Reason') }}:</strong>
						{{ changeReason }}
					</p>
				</div>

				<div v-if="auditTrail.changed" class="audit-trail-changes">
					<h4>{{ t('openregister', 'Changes') }}:</h4>
					<div class="audit-trail-table-container">
						<table class="audit-trail-table">
							<thead>
								<tr>
									<th scope="col">
										{{ t('openregister', 'Field') }}
									</th>
									<th scope="col">
										{{ t('openregister', 'Old value') }}
									</th>
									<th scope="col">
										{{ t('openregister', 'New value') }}
									</th>
								</tr>
							</thead>
							<tbody>
								<tr
									v-for="(change, key) in fieldChanges"
									:key="key">
									<td>
										<strong>{{ key }}</strong>
									</td>
									<td>{{ formatValue(change.old) }}</td>
									<td>{{ formatValue(change.new) }}</td>
								</tr>
							</tbody>
						</table>
					</div>
				</div>

				<div class="audit-trail-linked-items">
					<h4>{{ t('openregister', 'Linked items') }}:</h4>
					<div class="audit-trail-linked-items-container">
						<div>
							<p>
								<b>{{ t('openregister', 'Schema:') }}</b>
								{{
									schemaLoading
										? t('openregister', 'Loading...')
										: schemaItem?.title
								}}
							</p>
							<NcButton
								variant="tertiary"
								:aria-label="
									t('openregister', 'Go to linked schema')
								"
								@click="goToSchema">
								<template #icon>
									<NcLoadingIcon v-if="schemaLoading" />
									<OpenInApp v-else :size="20" />
								</template>
							</NcButton>
						</div>

						<div>
							<p>
								<b>{{ t('openregister', 'Register:') }}</b>
								{{
									registerLoading
										? t('openregister', 'Loading...')
										: registerItem?.title
								}}
							</p>
							<NcButton
								variant="tertiary"
								:aria-label="
									t('openregister', 'Go to linked register')
								"
								@click="goToRegister">
								<template #icon>
									<NcLoadingIcon v-if="registerLoading" />
									<OpenInApp v-else :size="20" />
								</template>
							</NcButton>
						</div>
					</div>
				</div>
			</div>

			<CloseCancelButton
				:label="t('openregister', 'Close')"
				@click="closeDialog" />
		</div>
	</CnDialog>
</template>

<script>
/**
 * @spec openspec/specs/audit-trail-immutable/spec.md#requirement-the-audit-trail-must-use-cryptographic-hash-chaining
 */
import { CnDialog } from '@conduction/nextcloud-vue'
import { NcButton, NcLoadingIcon } from '@nextcloud/vue'
import OpenInApp from 'vue-material-design-icons/OpenInApp.vue'
import CloseCancelButton from '../../components/shared/CloseCancelButton.vue'
import { changeReasonOf, fieldChangesOf } from './auditChangeReason.js'

/**
 * A change value that is set, for display: an object as indented JSON, a
 * boolean as True or False, anything else as it is.
 *
 * @param {unknown} value The value
 * @return {unknown} The displayed value
 */
function formatPresentValue(value) {
	if (typeof value === 'object') {
		return JSON.stringify(value, null, 2)
	}
	if (typeof value === 'boolean') {
		return value ? 'True' : 'False'
	}
	return value
}

export default {
	name: 'ViewObjectAuditTrail',
	components: {
		CnDialog,
		NcButton,
		CloseCancelButton,
	},

	data() {
		return {
			schemaItem: null,
			schemaLoading: false,
			registerItem: null,
			registerLoading: false,
			auditTrail: {}, // Initialize with an empty object
		}
	},

	computed: {
		/**
		 * The reason the person gave for this change, when they gave one.
		 *
		 * @return {string|null} The reason
		 * @spec openspec/specs/content-versioning/spec.md#requirement-version-metadata-must-capture-comprehensive-context
		 */
		changeReason() {
			return changeReasonOf(this.auditTrail)
		},

		/**
		 * The changed fields, without the reason, which is shown on its own.
		 *
		 * @return {object} The field changes by field name
		 * @spec openspec/specs/content-versioning/spec.md#requirement-version-metadata-must-capture-comprehensive-context
		 */
		fieldChanges() {
			return fieldChangesOf(this.auditTrail)
		},
	},

	/**
	 * @spec exclude Vue lifecycle hook — hydrates the audit-trail view modal on mount.
	 */
	mounted() {
		// Assuming objectStore.auditTrailItem is a single audit trail object
		this.auditTrail = objectStore.auditTrailItem || {}
		this.fetchSchema()
		this.fetchRegister()
	},

	methods: {
		/**
		 * @spec openspec/specs/audit-trail-immutable/spec.md#requirement-the-audit-trail-must-use-cryptographic-hash-chaining
		 */
		closeDialog() {
			navigationStore.setModal(null)
			objectStore.setAuditTrailItem(null)
		},

		/**
		 * A change value for display: N/A when unset.
		 *
		 * @param {unknown} value The value
		 * @return {unknown} The displayed value
		 * @spec openspec/specs/audit-trail-immutable/spec.md#requirement-the-audit-trail-must-use-cryptographic-hash-chaining
		 */
		formatValue(value) {
			if (value === null || value === undefined) {
				return 'N/A'
			}
			return formatPresentValue(value)
		},

		/**
		 * @spec openspec/specs/audit-trail-immutable/spec.md#requirement-the-audit-trail-must-use-cryptographic-hash-chaining
		 */
		fetchSchema() {
			this.schemaLoading = true
			schemaStore.getSchema(this.auditTrail.schema).then((schema) => {
				this.schemaItem = schema
				this.schemaLoading = false
			})
		},

		/**
		 * @spec openspec/specs/audit-trail-immutable/spec.md#requirement-the-audit-trail-must-use-cryptographic-hash-chaining
		 */
		fetchRegister() {
			this.registerLoading = true
			registerStore.getRegister(this.auditTrail.register).then((register) => {
				this.registerItem = register
				this.registerLoading = false
			})
		},

		/**
		 * @spec openspec/specs/audit-trail-immutable/spec.md#requirement-the-audit-trail-must-use-cryptographic-hash-chaining
		 */
		goToSchema() {
			navigationStore.setModal(null)
			objectStore.setAuditTrailItem(null)
			this.$router.push('/schemas')
			schemaStore.setSchemaItem(this.schemaItem)
		},

		/**
		 * @spec openspec/specs/audit-trail-immutable/spec.md#requirement-the-audit-trail-must-use-cryptographic-hash-chaining
		 */
		goToRegister() {
			navigationStore.setModal(null)
			objectStore.setAuditTrailItem(null)
			this.$router.push('/registers')
			registerStore.setRegisterItem(this.registerItem)
		},
	},
}
</script>

<style scoped>
.modal__content {
	margin: 0.8rem;
}

.audit-item {
	border-bottom: 1px solid #ccc;
	padding: 0 0 10px 0;
	margin: 0 0 10px 0;
}

.audit-item > *:not(:last-child) {
	margin-bottom: 1rem;
}

.navigation-buttons {
	margin-top: 10px;
	display: flex;
	gap: 10px;
	justify-content: center;
}

/* Changes Table */
.audit-trail-table-container {
	max-height: 350px;
	overflow-y: auto;
}

.audit-trail-table thead {
	position: sticky;
	top: 0;
	background-color: var(--color-main-background);
}

.audit-trail-table th {
	font-weight: bold;
	font-size: 1rem;
}

.audit-trail-table th,
.audit-trail-table td {
	padding: 0.5rem;
}

/* Linked Items */
.audit-trail-linked-items-container > div {
	display: flex;
	justify-content: center;
	gap: 1rem;
}

.audit-trail-linked-items-container p {
	line-height: 2;
	text-align: right;
}
</style>
