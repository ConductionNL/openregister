<script setup>
import { translatePlural as n, translate as t } from '@nextcloud/l10n'
import SchemaStatsBlock from '../../components/SchemaStatsBlock.vue'
import { navigationStore, schemaStore } from '../../store/store.js'
</script>

<template>
	<CnDialog
		v-if="navigationStore.dialog === 'validateSchema'"
		:name="t('openregister', 'Validate objects')"
		size="large"
		noClose>
		<!-- Loading State -->
		<div v-if="loading" class="loading-container">
			<NcLoadingIcon :size="40" />
			<p>
				{{
					t(
						'openregister',
						'Validating objects against schema {schema}…',
						{ schema: schemaStore.schemaItem?.title },
					)
				}}
			</p>
			<p class="loading-subtitle">
				{{ t('openregister', 'This may take a moment for large datasets.') }}
			</p>
		</div>

		<!-- Confirmation State -->
		<div v-else-if="!validationResults && !error" class="confirmation-container">
			<NcNoteCard type="info">
				<h4>{{ t('openregister', 'Validate objects') }}</h4>
				<p>
					{{
						t(
							'openregister',
							"This validation checks every object of this schema against the schema definition. It examines each object's data structure and lists the validation errors it finds.",
						)
					}}
				</p>
			</NcNoteCard>

			<div class="object-count-section">
				<SchemaStatsBlock
					:objectCount="objectCount"
					:objectStats="objectStats"
					:loading="countLoading"
					:failed="countFailed"
					:title="t('openregister', 'Objects to be validated')" />
			</div>

			<div class="steps-section">
				<h4>{{ t('openregister', 'Validation steps:') }}</h4>
				<ol class="steps-list">
					<li>
						{{
							t('openregister', 'Retrieve all objects for this schema')
						}}
					</li>
					<li>
						{{
							t(
								'openregister',
								'Validate each object against the schema definition',
							)
						}}
					</li>
					<li>
						{{
							t('openregister', 'Check required fields and data types')
						}}
					</li>
					<li>
						{{
							t(
								'openregister',
								'Verify format constraints and patterns',
							)
						}}
					</li>
					<li>
						{{
							t('openregister', 'Generate detailed validation results')
						}}
					</li>
				</ol>
			</div>
		</div>

		<!-- Results State -->
		<div v-else-if="validationResults" class="results-container">
			<!-- Summary -->
			<div class="summary-section">
				<NcNoteCard
					:type="
						validationResults.invalid_count > 0 ? 'warning' : 'success'
					">
					<h3>{{ t('openregister', 'Validation summary') }}</h3>
					<p>
						<strong>{{ t('openregister', 'Total objects:') }}</strong>
						{{
							validationResults.valid_count
							+ validationResults.invalid_count
						}}
					</p>
					<p>
						<strong>{{ t('openregister', 'Valid objects:') }}</strong>
						{{ validationResults.valid_count }}
					</p>
					<p>
						<strong>{{ t('openregister', 'Invalid objects:') }}</strong>
						{{ validationResults.invalid_count }}
					</p>
					<p
						v-if="validationResults.invalid_count > 0"
						class="warning-text">
						⚠️
						{{
							t(
								'openregister',
								'Some objects have validation errors that need attention.',
							)
						}}
					</p>
					<p v-else class="success-text">
						✅
						{{
							t(
								'openregister',
								'All objects are valid according to the schema definition.',
							)
						}}
					</p>
				</NcNoteCard>
			</div>

			<!-- Filter Controls -->
			<div v-if="validationResults.invalid_count > 0" class="filter-section">
				<NcCheckboxRadioSwitch
					v-model="showOnlyInvalid"
					name="showOnlyInvalid"
					:label="t('openregister', 'Show only invalid objects')"
					type="switch" />
			</div>

			<!-- Results Table -->
			<div v-if="filteredResults.length > 0" class="results-table-section">
				<h3>
					{{
						showOnlyInvalid
							? t('openregister', 'Invalid objects')
							: t('openregister', 'All objects')
					}}
				</h3>
				<div class="table-container">
					<table class="validation-table">
						<thead>
							<tr>
								<th scope="col">
									{{ t('openregister', 'Status') }}
								</th>
								<th scope="col">{{ t('openregister', 'ID') }}</th>
								<th scope="col">
									{{ t('openregister', 'Name') }}
								</th>
								<th scope="col">
									{{ t('openregister', 'Object UUID') }}
								</th>
								<th scope="col">
									{{ t('openregister', 'Errors') }}
								</th>
								<th scope="col">
									{{ t('openregister', 'Actions') }}
								</th>
							</tr>
						</thead>
						<tbody>
							<tr
								v-for="object in filteredResults"
								:key="object.uuid"
								:class="{
									'invalid-row':
										object.errors && object.errors.length > 0,
								}">
								<td class="status-cell">
									<CheckCircle
										v-if="
											!object.errors
											|| object.errors.length === 0
										"
										:size="20"
										class="valid-icon" />
									<AlertCircle
										v-else
										:size="20"
										class="invalid-icon" />
								</td>
								<td>{{ object.id }}</td>
								<td>
									{{ object.name || t('openregister', 'Unnamed') }}
								</td>
								<td class="uuid-cell">
									{{ object.uuid }}
								</td>
								<td class="errors-cell">
									<div
										v-if="
											object.errors && object.errors.length > 0
										"
										class="errors-list">
										<div
											v-for="validationError in object.errors"
											:key="validationError.path"
											class="error-item">
											<strong
												>{{ validationError.path }}:</strong
											>
											{{ validationError.message }}
											<span class="error-keyword"
												>({{
													validationError.keyword
												}})</span
											>
										</div>
									</div>
									<span v-else class="no-errors">{{
										t('openregister', 'No errors')
									}}</span>
								</td>
								<td class="actions-cell">
									<NcButton
										v-if="
											object.errors && object.errors.length > 0
										"
										size="small"
										@click="viewObjectDetails(object)">
										<template #icon>
											<Eye :size="16" />
										</template>
										{{ t('openregister', 'View details') }}
									</NcButton>
								</td>
							</tr>
						</tbody>
					</table>
				</div>
			</div>

			<!-- No Results -->
			<div v-else class="no-results">
				<NcEmptyContent
					:title="
						showOnlyInvalid
							? t('openregister', 'No invalid objects found')
							: t('openregister', 'No objects found')
					"
					:description="
						showOnlyInvalid
							? t('openregister', 'All objects are valid.')
							: t(
									'openregister',
									'This schema has no objects to validate.',
								)
					">
					<template #icon>
						<CheckCircle v-if="showOnlyInvalid" :size="40" />
						<DatabaseOutline v-else :size="40" />
					</template>
				</NcEmptyContent>
			</div>
		</div>

		<!-- Error State -->
		<NcNoteCard v-if="error" type="error">
			<h3>{{ t('openregister', 'Validation failed') }}</h3>
			<p>{{ error }}</p>
		</NcNoteCard>

		<template #actions>
			<CloseCancelButton
				:label="
					validationResults
						? t('openregister', 'Close')
						: t('openregister', 'Cancel')
				"
				@click="closeDialog" />
			<NcButton
				v-if="!validationResults && !loading && !error"
				:disabled="loading"
				variant="primary"
				@click="startValidation()">
				<template #icon>
					<NcLoadingIcon v-if="loading" :size="20" />
					<CheckCircle v-if="!loading" :size="20" />
				</template>
				{{ t('openregister', 'Validate') }}
			</NcButton>
		</template>
	</CnDialog>
</template>

<script>
import { CnDialog } from '@conduction/nextcloud-vue'
import {
	NcButton,
	NcCheckboxRadioSwitch,
	NcEmptyContent,
	NcLoadingIcon,
	NcNoteCard,
} from '@nextcloud/vue'
import AlertCircle from 'vue-material-design-icons/AlertCircle.vue'
import CheckCircle from 'vue-material-design-icons/CheckCircle.vue'
import DatabaseOutline from 'vue-material-design-icons/DatabaseOutline.vue'
import Eye from 'vue-material-design-icons/Eye.vue'
import CloseCancelButton from '../../components/shared/CloseCancelButton.vue'
import { bulkResultOf, postJson } from './schemaBulkRequest.js'
import { schemaObjectCount } from './schemaObjectCount.js'

export default {
	name: 'ValidateSchema',
	components: {
		CnDialog,
		NcButton,
		NcLoadingIcon,
		NcNoteCard,
		NcEmptyContent,
		NcCheckboxRadioSwitch,
		CheckCircle,
		AlertCircle,
		CloseCancelButton,
		Eye,
		DatabaseOutline,
		SchemaStatsBlock,
	},

	mixins: [schemaObjectCount],

	data() {
		return {
			loading: false,
			error: false,
			validationResults: null,
			showOnlyInvalid: false,
		}
	},

	computed: {
		/**
		 * @spec exclude UI display helper — flattens/filters validation results for the table.
		 */
		filteredResults() {
			if (!this.validationResults) return []

			const allResults = [
				...this.validationResults.valid_objects.map((obj) => ({
					...obj,
					errors: [],
				})),
				...this.validationResults.invalid_objects,
			]

			if (this.showOnlyInvalid) {
				return allResults.filter(
					(obj) => obj.errors && obj.errors.length > 0,
				)
			}

			return allResults
		},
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
			console.error('Error in loadObjectCount:', err)
		},

		/**
		 * @spec exclude Modal action plumbing — posts to the bulk schema-validate endpoint.
		 */
		async startValidation() {
			Object.assign(this, { loading: true, error: false })
			try {
				// Call the new direct validation API
				const url = `/index.php/apps/openregister/api/v1/bulk/schema/${schemaStore.schemaItem.id}/validate`
				const response = await postJson(url)
				this.validationResults = await bulkResultOf(response, 'Validation')
			} catch (err) {
				this.error =
					err.message
					|| t('openregister', 'An error occurred during validation')
				console.error('Validation error:', err)
			} finally {
				this.loading = false
			}
		},

		/**
		 * @param {object} object
		 * @param {object} _object
		 * @spec exclude UI navigation stub — placeholder for viewing an object's details.
		 */
		viewObjectDetails(_object) {
			// Navigate to object details view
			// This would need to be implemented based on your navigation structure
		},

		/**
		 * @spec exclude Modal close plumbing — closes the dialog and resets validation state.
		 */
		closeDialog() {
			navigationStore.setDialog(false)
			this.loading = false
			this.error = false
			this.validationResults = null
			this.showOnlyInvalid = false
			this.objectCount = 0
			this.objectStats = null
		},
	},
}
</script>

<style scoped lang="scss">
@use '../../styles/modals.scss' as *;
@use './schemaCountSummary.scss' as *;

@include loading-container-2-rules;

.confirmation-container {
	padding: 1rem 0;
}

@include object-count-section-rules;

@include schema-count-summary-rules;

.results-container {
	padding: 1rem 0;
}

.summary-section {
	margin-bottom: 1.5rem;
}

.filter-section {
	margin-bottom: 1rem;
	padding: 1rem;
	background: var(--color-background-hover);
	border-radius: var(--border-radius);
}

.results-table-section h3 {
	margin-bottom: 1rem;
}

.table-container {
	max-height: 400px;
	overflow-y: auto;
	border: 1px solid var(--color-border);
	border-radius: var(--border-radius);
}

.validation-table {
	width: 100%;
	border-collapse: collapse;
}

.validation-table th,
.validation-table td {
	padding: 0.75rem;
	text-align: left;
	border-bottom: 1px solid var(--color-border);
}

.validation-table th {
	background: var(--color-background-hover);
	font-weight: 600;
	position: sticky;
	top: 0;
	z-index: 1;
}

.invalid-row {
	background: var(--color-warning-light);
}

.status-cell {
	text-align: center;
}

.valid-icon {
	color: var(--color-success);
}

.invalid-icon {
	color: var(--color-warning);
}

.uuid-cell {
	font-family: monospace;
	font-size: 0.85rem;
}

.errors-cell {
	max-width: 300px;
}

.errors-list {
	max-height: 100px;
	overflow-y: auto;
}

.error-item {
	margin-bottom: 0.5rem;
	font-size: 0.9rem;
}

.error-keyword {
	color: var(--color-text-lighter);
	font-style: italic;
}

.no-errors {
	color: var(--color-success);
	font-style: italic;
}

.actions-cell {
	text-align: center;
}

.no-results {
	padding: 2rem;
	text-align: center;
}

.warning-text {
	color: var(--color-warning);
	font-weight: 600;
}

.success-text {
	color: var(--color-success);
	font-weight: 600;
}
</style>
