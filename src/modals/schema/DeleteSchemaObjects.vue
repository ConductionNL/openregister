<script setup>
import { translatePlural as n, translate as t } from '@nextcloud/l10n'
import SchemaStatsBlock from '../../components/SchemaStatsBlock.vue'
import { navigationStore, registerStore, schemaStore } from '../../store/store.js'
</script>

<template>
	<ConfirmDialogFrame
		v-if="navigationStore.dialog === 'deleteSchemaObjects'"
		:name="t('openregister', 'Delete objects')"
		:loading="loading"
		:closeLabel="
			success ? t('openregister', 'Close') : t('openregister', 'Cancel')
		"
		:confirmLabel="t('openregister', 'Delete objects')"
		:showConfirm="!success && !loading && !error && objectCount > 0"
		@cancel="closeDialog"
		@confirm="confirmDeletion()">
		<!-- Confirmation State -->
		<div v-if="!success && !loading">
			<p>
				{{
					t(
						'openregister',
						'Are you sure you want to delete all objects in the schema {schema}?',
						{ schema: schemaStore.schemaItem?.title },
					)
				}}
			</p>

			<!-- Dynamic Warning/Danger Messages -->
			<div v-if="objectCount > 0" class="deletion-warning-section">
				<!-- Soft Delete Warning (when checkbox is unchecked) -->
				<NcNoteCard
					v-if="!hardDelete.includes('hardDelete')"
					type="warning"
					class="deletion-warning">
					<template #icon>
						<AlertCircle :size="20" />
					</template>
					<template #title>
						{{ t('openregister', 'Soft delete mode') }}
					</template>
					{{
						t(
							'openregister',
							'Objects will be soft-deleted (marked as deleted but kept in database). They can be recovered later if needed.',
						)
					}}
				</NcNoteCard>

				<!-- Hard Delete Danger (when checkbox is checked) -->
				<NcNoteCard v-else type="error" class="deletion-danger">
					<template #icon>
						<AlertCircle :size="20" />
					</template>
					<template #title>
						{{ t('openregister', 'Permanent delete mode') }}
					</template>
					{{
						t(
							'openregister',
							'⚠️ DANGER: All {total} objects will be PERMANENTLY DELETED from the database. This action is UNRECOVERABLE and cannot be undone!',
							{ total: objectCount },
						)
					}}
				</NcNoteCard>
			</div>

			<div v-if="objectCount > 0" class="object-count-info">
				<SchemaStatsBlock
					:objectCount="objectCount"
					:objectStats="objectStats"
					:loading="false"
					:title="t('openregister', 'Objects to be deleted')" />

				<!-- Hard Delete Option -->
				<div
					v-if="objectStats && objectStats.deleted > 0"
					class="hard-delete-option">
					<NcCheckboxRadioSwitch
						v-model="hardDelete"
						name="hardDelete"
						:label="
							t(
								'openregister',
								'Permanently delete already soft-deleted objects',
							)
						"
						type="checkbox"
						value="hardDelete" />
					<p class="hard-delete-description">
						{{
							t(
								'openregister',
								'This will permanently remove {count} already soft-deleted objects from the database. This action cannot be undone.',
								{ count: objectStats.deleted },
							)
						}}
					</p>
				</div>
			</div>

			<div v-else class="no-objects-info">
				<SchemaStatsBlock
					:objectCount="0"
					:objectStats="null"
					:loading="countLoading"
					:failed="countFailed"
					:title="t('openregister', 'Objects in schema')" />
			</div>
		</div>

		<!-- Loading State -->
		<div v-if="loading" class="loading-container">
			<NcLoadingIcon :size="40" />
			<p>
				{{
					t('openregister', 'Deleting objects from schema {schema}…', {
						schema: schemaStore.schemaItem?.title,
					})
				}}
			</p>
			<p class="loading-subtitle">
				{{ t('openregister', 'This may take a moment for large datasets.') }}
			</p>
		</div>

		<!-- Success State -->
		<div v-if="success" class="success-container">
			<NcNoteCard type="success">
				<h3>{{ t('openregister', 'Deletion completed successfully') }}</h3>
				<p>
					{{
						t('openregister', 'Objects deleted: {count}', {
							count: deletionResult?.deleted_count || 0,
						})
					}}
				</p>
				<p>
					<strong>{{ t('openregister', 'Schema') }}:</strong>
					{{ schemaStore.schemaItem?.title }}
				</p>
			</NcNoteCard>
		</div>

		<!-- Error State -->
		<NcNoteCard v-if="error" type="error">
			<h3>{{ t('openregister', 'Deletion failed') }}</h3>
			<p>{{ error }}</p>
		</NcNoteCard>

		<template #confirmIcon>
			<DeleteSweep :size="20" />
		</template>
	</ConfirmDialogFrame>
</template>

<script>
import { NcCheckboxRadioSwitch, NcLoadingIcon, NcNoteCard } from '@nextcloud/vue'
import AlertCircle from 'vue-material-design-icons/AlertCircle.vue'
import DeleteSweep from 'vue-material-design-icons/DeleteSweep.vue'
import ConfirmDialogFrame from '../shared/ConfirmDialogFrame.vue'
import { bulkResultOf, postJson } from './schemaBulkRequest.js'
import { schemaObjectCount } from './schemaObjectCount.js'

/**
 * The register that holds a schema, from a freshly loaded register list.
 *
 * @param {number|string} schemaId The schema
 * @return {Promise<object>} The register
 */
async function registerHoldingSchema(schemaId) {
	await registerStore.refreshRegisterList()
	const register = registerStore.registerList.find((reg) =>
		reg.schemas.some((regSchema) => regSchema.id === schemaId),
	)

	if (!register) {
		throw new Error('Could not find register containing this schema')
	}
	return register
}

export default {
	name: 'DeleteSchemaObjects',
	components: {
		ConfirmDialogFrame,
		NcLoadingIcon,
		NcNoteCard,
		NcCheckboxRadioSwitch,
		DeleteSweep,
		AlertCircle,
		SchemaStatsBlock,
	},

	mixins: [schemaObjectCount],

	data() {
		return {
			loading: false,
			error: false,
			success: false,
			deletionResult: null,
			hardDelete: [],
		}
	},

	/**
	 * @spec exclude Vue lifecycle hook — loads the object count on mount.
	 */
	async mounted() {
		await this.loadObjectCount()
	},

	methods: {
		/**
		 * Report a failed object count.
		 *
		 * @param {Error} err The failure
		 * @spec exclude Modal data-load plumbing — logs a failed object count.
		 */
		logCountFailure(err) {
			console.error('DeleteSchemaObjects error in loadObjectCount:', err)
		},

		/**
		 * Show and log a failed deletion.
		 *
		 * @param {Error} err The failure
		 * @spec exclude modal submit plumbing — failure display.
		 * @return {void}
		 */
		reportFailure(err) {
			this.error =
				err.message || t('openregister', 'An error occurred during deletion')
			console.error('Deletion error:', err)
		},

		/**
		 * @spec exclude modal submit handler for bulk schema-object deletion
		 */
		async confirmDeletion() {
			this.loading = true
			this.error = false

			try {
				const schemaId = schemaStore.schemaItem.id
				const register = await registerHoldingSchema(schemaId)
				this.deletionResult = await this.deleteObjectsIn(register)
				this.success = true
				await schemaStore.getSchemaStats(schemaId)
			} catch (err) {
				this.reportFailure(err)
			} finally {
				this.loading = false
			}
		},

		/**
		 * Delete the current schema's objects in a register, soft unless hard
		 * delete is ticked.
		 *
		 * @spec exclude modal submit plumbing — the bulk delete request.
		 * @param {object} register The register holding the schema
		 * @return {Promise<object>} The deletion result
		 */
		async deleteObjectsIn(register) {
			const response = await postJson(
				`/index.php/apps/openregister/api/v1/bulk/${register.id}/${schemaStore.schemaItem.id}/delete-schema`,
				{ hardDelete: this.hardDelete.includes('hardDelete') },
			)
			return bulkResultOf(response, 'Deletion')
		},

		/**
		 * @spec exclude modal close + form-state reset handler
		 */
		closeDialog() {
			navigationStore.setDialog(false)
			this.loading = false
			this.error = false
			this.success = false
			this.deletionResult = null
			this.objectCount = 0
			this.objectStats = null
			this.hardDelete = []
		},
	},
}
</script>

<style scoped lang="scss">
@use '../../styles/modals.scss' as *;

@include loading-container-2-rules;

.success-container {
	padding: 1rem 0;
}

.warning-text {
	color: var(--color-warning);
	font-weight: 600;
	margin: 1rem 0;
	padding: 1rem;
	background: var(--color-warning-light);
	border-radius: var(--border-radius);
	position: relative;
}

/* The edge stops where the corner curve starts: a straight bar, never one that bends into the radius. */
.warning-text::before {
	content: '';
	position: absolute;
	inset-inline-start: 0;
	inset-block: var(--border-radius);
	border-inline-start: 4px solid var(--color-warning);
	pointer-events: none;
}

.object-count-info {
	margin: 1rem 0;
	padding: 1rem;
	background: var(--color-background-hover);
	border-radius: var(--border-radius);
}

@include object-breakdown;

.hard-delete-option {
	margin-top: 1rem;
	padding: 0;
	background: transparent;
	border-radius: 0;
	border: none;
}

.hard-delete-description {
	margin-top: 0.5rem;
	margin-bottom: 0;
	font-size: 0.9rem;
	color: var(--color-text-lighter);
	line-height: 1.4;
}

.deletion-warning-section {
	margin-top: 1rem;
}

.deletion-warning,
.deletion-danger {
	position: relative;
}

/* The edge stops where the corner curve starts: a straight bar, never one that bends into the radius. */
.deletion-warning::before {
	content: '';
	position: absolute;
	inset-inline-start: 0;
	inset-block: var(--border-radius-large);
	border-inline-start: 4px solid var(--color-warning);
	pointer-events: none;
}

/* The edge stops where the corner curve starts: a straight bar, never one that bends into the radius. */
.deletion-danger::before {
	content: '';
	position: absolute;
	inset-inline-start: 0;
	inset-block: var(--border-radius-large);
	border-inline-start: 4px solid var(--color-error);
	pointer-events: none;
}

@include breakdown-item;

.breakdown-item:last-child {
	margin-bottom: 0;
}

@include breakdown-label-rules;

.no-objects-info {
	margin: 1rem 0;
	padding: 1rem;
	background: var(--color-background-hover);
	border-radius: var(--border-radius);
	color: var(--color-text-lighter);
}
</style>
