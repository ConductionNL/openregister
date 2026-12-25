<template>
	<CnDialog
		v-if="show"
		:name="t('openregister', 'Mass validate objects')"
		:noClose="massValidating"
		size="large"
		@closing="$emit('close')">
		<div class="dialog-content">
			<p class="validate-description">
				{{
					t(
						'openregister',
						'Re-save objects so their validation and business logic run again under the current rules and schemas.',
					)
				}}
			</p>

			<!-- Loading State -->
			<div v-if="massValidating" class="validate-loading">
				<div class="loading-spinner">
					<NcLoadingIcon :size="40" />
				</div>
				<h4>{{ t('openregister', 'Mass validating objects…') }}</h4>
				<p class="loading-description">
					{{
						t(
							'openregister',
							'This can take several minutes, depending on the number of objects and the settings.',
						)
					}}
				</p>
				<div class="loading-details">
					<p>
						<strong>{{ t('openregister', 'Mode:') }}</strong>
						{{
							config.mode === 'serial'
								? t('openregister', 'Serial')
								: t('openregister', 'Parallel')
						}}
					</p>
					<p>
						<strong>{{ t('openregister', 'Max objects') }}:</strong>
						{{
							config.maxObjects === 0
								? t('openregister', 'All')
								: config.maxObjects
						}}
					</p>
					<p>
						<strong>{{ t('openregister', 'Batch size') }}:</strong>
						{{ config.batchSize }}
					</p>
					<p>
						<strong>{{ t('openregister', 'Error handling') }}:</strong>
						{{
							config.collectErrors
								? t('openregister', 'Collect all errors')
								: t('openregister', 'Stop on first error')
						}}
					</p>
				</div>
			</div>

			<!-- Results State -->
			<div v-else-if="completed && results" class="validate-results">
				<!-- Overall Status -->
				<div class="results-header">
					<div
						class="status-icon"
						:class="results.success ? 'success' : 'error'">
						{{ results.success ? '✅' : '❌' }}
					</div>
					<h4 :class="results.success ? 'success-text' : 'error-text'">
						{{
							results.success
								? t(
										'openregister',
										'Mass validation completed successfully',
									)
								: t('openregister', 'Mass validation failed')
						}}
					</h4>
					<p class="results-message">
						{{ results.message }}
					</p>
				</div>

				<!-- Error Details (prominent display) -->
				<div v-if="!results.success && results.error" class="error-banner">
					<div class="error-header">
						<span class="error-icon">⚠️</span>
						<h5>{{ t('openregister', 'Error details') }}</h5>
					</div>
					<div class="error-content">
						<div class="error-message">
							{{ results.error }}
						</div>
						<details
							v-if="results.error_details || hasDetailedError"
							class="error-details-toggle">
							<summary>
								{{ t('openregister', 'Technical details') }}
							</summary>
							<pre class="error-details-content">{{
								formatErrorDetails()
							}}</pre>
						</details>
					</div>
				</div>

				<!-- Performance Summary -->
				<div
					v-if="results.success || results.stats"
					class="performance-summary">
					<h5>{{ t('openregister', 'Performance summary') }}</h5>
					<div class="summary-grid">
						<div class="summary-item">
							<span class="summary-label"
								>{{ t('openregister', 'Execution time') }}:</span
							>
							<span class="summary-value">{{
								formatExecutionTime(
									results.execution_time_ms
										|| results.stats?.duration_seconds * 1000,
								)
							}}</span>
						</div>
						<div
							v-if="results.stats?.processed_objects !== undefined"
							class="summary-item">
							<span class="summary-label"
								>{{ t('openregister', 'Objects processed') }}:</span
							>
							<span class="summary-value">{{
								results.stats.processed_objects.toLocaleString()
							}}</span>
						</div>
						<div
							v-if="results.stats?.successful_saves !== undefined"
							class="summary-item">
							<span class="summary-label"
								>{{ t('openregister', 'Successful saves') }}:</span
							>
							<span class="summary-value">{{
								results.stats.successful_saves.toLocaleString()
							}}</span>
						</div>
						<div
							v-if="results.stats?.failed_saves !== undefined"
							class="summary-item">
							<span class="summary-label"
								>{{ t('openregister', 'Failed saves') }}:</span
							>
							<span
								class="summary-value"
								:class="{ error: results.stats.failed_saves > 0 }"
								>{{ results.stats.failed_saves }}</span
							>
						</div>
						<div
							v-if="results.batches_processed !== undefined"
							class="summary-item">
							<span class="summary-label"
								>{{ t('openregister', 'Batches processed') }}:</span
							>
							<span class="summary-value">{{
								results.batches_processed
							}}</span>
						</div>
						<div v-if="results.memory_usage" class="summary-item">
							<span class="summary-label"
								>{{ t('openregister', 'Memory used') }}:</span
							>
							<span class="summary-value">{{
								results.memory_usage.formatted.actual_used
							}}</span>
						</div>
						<div
							v-if="
								results.memory_usage
								&& results.memory_usage.formatted.peak_percentage
							"
							class="summary-item">
							<span class="summary-label"
								>{{ t('openregister', 'Peak memory') }}:</span
							>
							<span
								class="summary-value"
								:class="
									getMemoryUsageClass(
										results.memory_usage.peak_percentage,
									)
								">
								{{ results.memory_usage.formatted.peak_usage }} ({{
									results.memory_usage.formatted.peak_percentage
								}})
							</span>
						</div>
					</div>
				</div>

				<!-- Success Rate Display -->
				<div v-if="results.stats" class="success-rate-display">
					<h5>{{ t('openregister', 'Success rate') }}</h5>
					<div class="success-rate-container">
						<div class="success-rate-bar">
							<div
								class="success-rate-fill"
								:style="{ width: getSuccessRate() + '%' }"
								:class="getSuccessRateClass()" />
						</div>
						<div class="success-rate-text">
							{{
								t('openregister', '{pct}% success rate', {
									pct: getSuccessRate().toFixed(1),
								})
							}}
							({{
								t('openregister', '{saved} of {total} saved', {
									saved: results.stats.successful_saves,
									total: results.stats.total_objects,
								})
							}})
						</div>
					</div>
				</div>

				<!-- Error Collection Results -->
				<div
					v-if="results.errors && results.errors.length > 0"
					class="error-collection">
					<h5>
						{{
							t('openregister', 'Collected errors ({count})', {
								count: results.errors.length,
							})
						}}
					</h5>
					<div class="error-list-container">
						<div
							v-for="(error, index) in results.errors.slice(0, 10)"
							:key="index"
							class="error-item">
							<div class="error-item-header">
								<span class="error-index">#{{ index + 1 }}</span>
								<span
									v-if="error.object_id"
									class="error-object-id"
									>{{
										t('openregister', 'Object ID: {id}', {
											id: error.object_id,
										})
									}}</span
								>
							</div>
							<div class="error-item-message">
								{{ error.error || error.message }}
							</div>
						</div>
						<div
							v-if="results.errors.length > 10"
							class="error-overflow">
							{{
								t('openregister', 'Errors not shown: {count}', {
									count: results.errors.length - 10,
								})
							}}
						</div>
					</div>
				</div>

				<!-- Configuration Used -->
				<div class="config-used">
					<h5>{{ t('openregister', 'Configuration used') }}</h5>
					<div class="config-grid">
						<div class="config-item">
							<span class="config-label">{{
								t('openregister', 'Mode:')
							}}</span>
							<span class="config-value">{{
								config.mode === 'serial'
									? t('openregister', 'Serial')
									: t('openregister', 'Parallel')
							}}</span>
						</div>
						<div class="config-item">
							<span class="config-label"
								>{{ t('openregister', 'Max objects') }}:</span
							>
							<span class="config-value">{{
								config.maxObjects === 0
									? t('openregister', 'All')
									: config.maxObjects
							}}</span>
						</div>
						<div class="config-item">
							<span class="config-label"
								>{{ t('openregister', 'Batch size') }}:</span
							>
							<span class="config-value">{{ config.batchSize }}</span>
						</div>
						<div class="config-item">
							<span class="config-label"
								>{{ t('openregister', 'Error handling') }}:</span
							>
							<span class="config-value">{{
								config.collectErrors
									? t('openregister', 'Collect all errors')
									: t('openregister', 'Stop on first error')
							}}</span>
						</div>
					</div>
				</div>
			</div>

			<!-- Configuration Form -->
			<div v-else class="validate-form">
				<div class="form-section">
					<h4>⚠️ {{ t('openregister', 'Important:') }}</h4>
					<div class="warning-box">
						<ul>
							<li>
								{{
									t(
										'openregister',
										'All objects are saved again, which runs their validation and business logic.',
									)
								}}
							</li>
							<li>
								{{
									t(
										'openregister',
										'This can take several minutes, depending on the number of objects and the settings.',
									)
								}}
							</li>
							<li>
								{{
									t(
										'openregister',
										'Objects are updated to the current processing rules.',
									)
								}}
							</li>
							<li>
								{{
									t(
										'openregister',
										'This does not delete any data.',
									)
								}}
							</li>
						</ul>
					</div>
				</div>

				<div class="form-section">
					<h4>{{ t('openregister', 'Execution mode') }}</h4>
					<div class="radio-group">
						<NcCheckboxRadioSwitch
							v-model="localConfig.mode"
							name="validate_mode"
							value="serial"
							type="radio">
							{{ t('openregister', 'Serial mode (safer, slower)') }}
						</NcCheckboxRadioSwitch>
						<NcCheckboxRadioSwitch
							v-model="localConfig.mode"
							name="validate_mode"
							value="parallel"
							type="radio">
							{{
								t(
									'openregister',
									'Parallel mode (faster, more resource intensive)',
								)
							}}
						</NcCheckboxRadioSwitch>
					</div>
					<p class="form-description">
						{{
							t(
								'openregister',
								'Serial mode processes one object at a time. Parallel mode processes several at once and finishes sooner.',
							)
						}}
					</p>
				</div>

				<div class="form-section">
					<h4>{{ t('openregister', 'Processing limits') }}</h4>

					<!-- Object Count Prediction -->
					<div class="object-prediction">
						<div class="prediction-header">
							<h5>
								📊 {{ t('openregister', 'Object count prediction') }}
							</h5>
							<div
								v-if="objectStats.loading"
								class="loading-indicator">
								<NcLoadingIcon :size="16" />
								<span>{{
									t('openregister', 'Loading object count…')
								}}</span>
							</div>
						</div>
						<div
							v-if="
								!objectStats.loading && objectStats.totalObjects > 0
							"
							class="prediction-content">
							<div class="prediction-stats">
								<div class="stat-item">
									<span class="stat-label">{{
										t(
											'openregister',
											'Total objects in database:',
										)
									}}</span>
									<span class="stat-value">{{
										objectStats.totalObjects.toLocaleString()
									}}</span>
								</div>
								<div class="stat-item">
									<span class="stat-label">{{
										t('openregister', 'Objects to process:')
									}}</span>
									<span class="stat-value">
										{{
											localConfig.maxObjects === 0
												? objectStats.totalObjects.toLocaleString()
												: Math.min(
														localConfig.maxObjects,
														objectStats.totalObjects,
													).toLocaleString()
										}}
										<span
											v-if="
												localConfig.maxObjects > 0
												&& localConfig.maxObjects
													< objectStats.totalObjects
											"
											class="limited-indicator">
											{{
												t(
													'openregister',
													'(limited by the max objects setting)',
												)
											}}
										</span>
									</span>
								</div>
								<div class="stat-item">
									<span class="stat-label">{{
										t('openregister', 'Estimated batches:')
									}}</span>
									<span class="stat-value">
										{{
											Math.ceil(
												(localConfig.maxObjects === 0
													? objectStats.totalObjects
													: Math.min(
															localConfig.maxObjects,
															objectStats.totalObjects,
														)) / localConfig.batchSize,
											)
										}}
									</span>
								</div>
								<div class="stat-item">
									<span class="stat-label">{{
										t('openregister', 'Estimated duration:')
									}}</span>
									<span class="stat-value">
										{{ estimateValidationDuration() }}
									</span>
								</div>
								<div class="stat-item">
									<span class="stat-label"
										>{{
											t('openregister', 'Memory prediction')
										}}:</span
									>
									<span
										v-if="memoryPredictionLoading"
										class="stat-value loading">
										<NcLoadingIcon :size="16" />
										{{ t('openregister', 'Loading…') }}
									</span>
									<span
										v-else
										class="stat-value"
										:class="{
											warning:
												!memoryPrediction.prediction_safe,
										}">
										{{ formatMemoryPrediction() }}
									</span>
								</div>
							</div>
						</div>
						<div
							v-else-if="!objectStats.loading"
							class="prediction-error">
							<span>{{
								t(
									'openregister',
									'The object count could not be loaded. Validation will process all available objects.',
								)
							}}</span>
						</div>
					</div>

					<div class="form-row">
						<label class="form-label" for="mass-validate-max-objects">
							<strong>{{
								t('openregister', 'Max objects (0 = all)')
							}}</strong>
							<p class="form-description">
								{{
									t(
										'openregister',
										'Maximum number of objects to process. 0 means all objects.',
									)
								}}
							</p>
						</label>
						<div class="form-input">
							<!-- eslint-disable vue/no-bare-strings-in-template -- a number as the example value, the same in every language -->
							<input
								id="mass-validate-max-objects"
								v-model.number="localConfig.maxObjects"
								type="number"
								:disabled="massValidating"
								placeholder="0"
								min="0"
								class="validate-input-field" />
							<!-- eslint-enable vue/no-bare-strings-in-template -->
						</div>
					</div>

					<div class="form-row">
						<label class="form-label" for="mass-validate-batch-size">
							<strong>{{ t('openregister', 'Batch size') }}</strong>
							<p class="form-description">
								{{
									t(
										'openregister',
										'Number of objects to process in each batch (1-5000).',
									)
								}}
							</p>
						</label>
						<div class="form-input">
							<!-- eslint-disable vue/no-bare-strings-in-template -- a number as the example value, the same in every language -->
							<input
								id="mass-validate-batch-size"
								v-model.number="localConfig.batchSize"
								type="number"
								:disabled="massValidating"
								placeholder="1000"
								min="1"
								max="5000"
								class="validate-input-field" />
							<!-- eslint-enable vue/no-bare-strings-in-template -->
						</div>
					</div>
				</div>

				<div class="form-section">
					<h4>{{ t('openregister', 'Error handling') }}</h4>
					<NcCheckboxRadioSwitch
						v-model="localConfig.collectErrors"
						:disabled="massValidating"
						type="switch">
						{{
							t(
								'openregister',
								'Continue on errors (collect all errors)',
							)
						}}
					</NcCheckboxRadioSwitch>
					<p class="form-description">
						{{
							t(
								'openregister',
								'When enabled, validation keeps going after an error and lists every error at the end.',
							)
						}}<br />
						{{
							t(
								'openregister',
								'When disabled, validation stops at the first error.',
							)
						}}
					</p>
				</div>
			</div>
		</div>

		<template #actions>
			<div class="modal-actions">
				<CloseCancelButton
					:label="
						massValidating || completed
							? t('openregister', 'Close')
							: t('openregister', 'Cancel')
					"
					:disabled="massValidating"
					@click="$emit('close')" />

				<NcButton
					v-if="!massValidating && !completed"
					variant="primary"
					@click="startMassValidate">
					<template #icon>
						<CheckCircle :size="20" />
					</template>
					{{ t('openregister', 'Start mass validation') }}
				</NcButton>

				<NcButton v-if="completed" variant="secondary" @click="resetModal">
					<template #icon>
						<Refresh :size="20" />
					</template>
					{{ t('openregister', 'Run again') }}
				</NcButton>
			</div>
		</template>
	</CnDialog>
</template>

<script>
import { CnDialog } from '@conduction/nextcloud-vue'
import { getCanonicalLocale, translate as t } from '@nextcloud/l10n'
import { NcButton, NcCheckboxRadioSwitch, NcLoadingIcon } from '@nextcloud/vue'
import CheckCircle from 'vue-material-design-icons/CheckCircle.vue'
import Refresh from 'vue-material-design-icons/Refresh.vue'
import CloseCancelButton from '../../components/shared/CloseCancelButton.vue'

/**
 * How many objects a run validates: all of them, or the configured maximum
 * when that is lower; a maximum of 0 means no maximum.
 *
 * @param {number} maxObjects The configured maximum
 * @param {number} totalObjects The objects there are
 * @return {number} The objects to validate
 */
function objectsToValidate(maxObjects, totalObjects) {
	return maxObjects === 0 ? totalObjects : Math.min(maxObjects, totalObjects)
}

/**
 * A number with its unit, worded and pluralised by the reader's locale.
 *
 * @param {number} value The amount
 * @param {object} format How to word it
 * @param {string} format.unit An `Intl` unit: millisecond, second, minute or hour
 * @param {string} format.display `long` (4 minutes) or `narrow` (4m)
 * @param {number|undefined} [format.digits] Fixed fraction digits, if any
 * @return {string} The wording
 */
function withUnit(value, { unit, display, digits = undefined }) {
	const options = { style: 'unit', unit, unitDisplay: display }
	if (digits !== undefined) {
		options.minimumFractionDigits = digits
		options.maximumFractionDigits = digits
	}
	return new Intl.NumberFormat(getCanonicalLocale(), options).format(value)
}

/**
 * A rough duration in seconds, minutes, or hours and minutes.
 *
 * @param {number} totalSeconds The duration
 * @return {string} The wording
 */
function roughDuration(totalSeconds) {
	if (totalSeconds < 60) {
		return `~${withUnit(Math.ceil(totalSeconds), { unit: 'second', display: 'long' })}`
	} else if (totalSeconds < 3600) {
		return `~${withUnit(Math.ceil(totalSeconds / 60), { unit: 'minute', display: 'long' })}`
	} else {
		const hours = Math.floor(totalSeconds / 3600)
		const minutes = Math.ceil((totalSeconds % 3600) / 60)
		return `~${withUnit(hours, { unit: 'hour', display: 'narrow' })} ${withUnit(minutes, { unit: 'minute', display: 'narrow' })}`
	}
}

export default {
	name: 'MassValidateModal',

	components: {
		CnDialog,
		NcButton,
		NcLoadingIcon,
		NcCheckboxRadioSwitch,
		CheckCircle,
		Refresh,
		CloseCancelButton,
	},

	props: {
		show: {
			type: Boolean,
			default: false,
		},

		objectStats: {
			type: Object,
			default: () => ({
				loading: false,
				totalObjects: 0,
			}),
		},

		massValidating: {
			type: Boolean,
			default: false,
		},

		completed: {
			type: Boolean,
			default: false,
		},

		results: {
			type: Object,
			default: null,
		},

		config: {
			type: Object,
			default: () => ({
				mode: 'serial',
				maxObjects: 0,
				batchSize: 1000,
				collectErrors: false,
			}),
		},

		memoryPrediction: {
			type: Object,
			default: () => ({
				prediction_safe: true,
				formatted: {
					total_predicted: t('openregister', 'Unknown'),
					available: t('openregister', 'Unknown'),
				},
			}),
		},

		memoryPredictionLoading: {
			type: Boolean,
			default: false,
		},
	},

	emits: ['close', 'start-validate', 'retry', 'reset'],

	data() {
		return {
			localConfig: { ...this.config },
		}
	},

	watch: {
		config: {
			/**
			 * @param {object} newConfig
			 * @spec exclude Watcher syncing the incoming config prop into local state; UI reactivity plumbing.
			 */
			handler(newConfig) {
				this.localConfig = { ...newConfig }
			},

			deep: true,
		},

		localConfig: {
			/**
			 * @param {object} newConfig
			 * @spec exclude Watcher emitting config changes to the parent; UI reactivity plumbing.
			 */
			handler(newConfig) {
				this.$emit('config-changed', newConfig)
			},

			deep: true,
		},
	},

	methods: {
		/**
		 * @spec openspec/specs/platform-administration-modals/spec.md
		 */
		startMassValidate() {
			this.$emit('start-validate', this.localConfig)
		},

		/**
		 * @spec exclude Emits a retry event to the parent; UI plumbing.
		 */
		retryValidation() {
			this.$emit('retry')
		},

		/**
		 * @spec exclude Emits a reset event to the parent; UI plumbing.
		 */
		resetModal() {
			this.$emit('reset')
		},

		/**
		 * Estimate validation duration based on configuration
		 *
		 * @return {string} Estimated duration in human-readable format
		 * @spec exclude Heuristic duration estimate for display; UI presentation helper.
		 */
		estimateValidationDuration() {
			if (this.objectStats.totalObjects === 0) {
				return t('openregister', 'Unknown')
			}

			const totalObjects = objectsToValidate(
				this.localConfig.maxObjects,
				this.objectStats.totalObjects,
			)

			const batches = Math.ceil(totalObjects / this.localConfig.batchSize)

			// Rough estimates based on mode and batch size
			// Serial: ~3-6 seconds per batch, Parallel: ~1.5-3 seconds per batch
			const secondsPerBatch = this.localConfig.mode === 'serial' ? 4 : 2
			return roughDuration(batches * secondsPerBatch)
		},

		/**
		 * Format execution time from milliseconds to human readable format
		 *
		 * @param {number} milliseconds Execution time in milliseconds
		 * @return {string} Formatted execution time
		 * @spec exclude Human-readable duration formatter; UI presentation helper.
		 */
		formatExecutionTime(milliseconds) {
			if (!milliseconds) return t('openregister', 'Unknown')

			const display = 'narrow'
			if (milliseconds < 1000) {
				const unit = 'millisecond'
				return withUnit(milliseconds, { unit, display, digits: 0 })
			}
			if (milliseconds < 60000) {
				const seconds = milliseconds / 1000
				return withUnit(seconds, { unit: 'second', display, digits: 2 })
			}
			return this.minutesAndSeconds(milliseconds)
		},

		/**
		 * Format a duration of a minute or more as minutes and seconds.
		 *
		 * @param {number} milliseconds Execution time in milliseconds
		 * @return {string} Formatted execution time
		 * @spec exclude Human-readable duration formatter; UI presentation helper.
		 */
		minutesAndSeconds(milliseconds) {
			const minutes = Math.floor(milliseconds / 60000)
			const seconds = (milliseconds % 60000) / 1000
			return `${withUnit(minutes, { unit: 'minute', display: 'narrow' })} ${withUnit(seconds, { unit: 'second', display: 'narrow', digits: 1 })}`
		},

		/**
		 * Format memory prediction for display
		 *
		 * @return {string} Formatted memory prediction
		 * @spec exclude Formats the memory-prediction readout for display; UI presentation helper.
		 */
		formatMemoryPrediction() {
			if (!this.memoryPrediction || this.memoryPrediction.error) {
				return t('openregister', 'Unable to predict')
			}

			const prediction = this.memoryPrediction.formatted
			if (!prediction) {
				return t('openregister', 'Unknown')
			}

			return t('openregister', '{used} / {available} available', {
				used: prediction.total_predicted,
				available: prediction.available,
			})
		},

		/**
		 * Get CSS class for memory usage display
		 *
		 * @param {number} percentage Memory usage percentage
		 * @return {string} CSS class
		 * @spec exclude Maps memory-usage percentage to a CSS severity class; UI presentation helper.
		 */
		getMemoryUsageClass(percentage) {
			const numPercentage = parseFloat(percentage)
			if (numPercentage >= 90) return 'error'
			if (numPercentage >= 75) return 'warning'
			return ''
		},

		/**
		 * Check if there are detailed error information available
		 *
		 * @return {boolean} True if detailed error info is available
		 * @spec exclude Predicate for whether a detailed-error block should render; UI state helper.
		 */
		hasDetailedError() {
			return !!(
				this.results?.error_details
				|| (this.results?.error && this.results.error.length > 100)
			)
		},

		/**
		 * Format error details for display
		 *
		 * @return {string} Formatted error details
		 * @spec exclude Stringifies error details for display; UI presentation helper.
		 */
		formatErrorDetails() {
			if (this.results?.error_details) {
				return typeof this.results.error_details === 'string'
					? this.results.error_details
					: JSON.stringify(this.results.error_details, null, 2)
			}

			return (
				this.results?.error
				|| t('openregister', 'No detailed error information available')
			)
		},

		/**
		 * @spec exclude Computes the success-rate percentage from results stats; UI presentation helper.
		 */
		getSuccessRate() {
			if (!this.results || !this.results.stats) return 0
			const { successfulSaves, totalObjects } = this.results.stats
			if (totalObjects === 0) return 100
			return (successfulSaves / totalObjects) * 100
		},

		/**
		 * @spec exclude Maps the success rate to a CSS severity class; UI presentation helper.
		 */
		getSuccessRateClass() {
			const rate = this.getSuccessRate()
			if (rate >= 95) return 'success'
			if (rate >= 80) return 'warning'
			return 'error'
		},
	},
}
</script>

<style scoped>
/* Dialog content styles */
.dialog-content {
	padding: 0 20px;
}

.validate-description {
	color: var(--color-text-light);
	line-height: 1.5;
	margin: 0 0 1.5rem 0;
}

.validate-form {
	margin-bottom: 1.5rem;
}

.form-section {
	margin-bottom: 1.5rem;
	padding-bottom: 1rem;
	border-bottom: 1px solid var(--color-border);
}

.form-section:last-child {
	border-bottom: none;
	margin-bottom: 0;
}

.form-section h4 {
	margin: 0 0 1rem 0;
	color: var(--color-text);
	font-size: 1rem;
}

.form-row {
	display: flex;
	flex-direction: column;
	gap: 0.5rem;
	margin-bottom: 1rem;
}

.radio-group {
	display: flex;
	gap: 1rem;
	margin-bottom: 0.5rem;
}

.radio-group > * {
	flex: 1;
}

.form-label {
	display: flex;
	flex-direction: column;
	gap: 0.25rem;
}

.form-label strong {
	color: var(--color-text);
	font-weight: 500;
}

.form-description {
	color: var(--color-text-maxcontrast);
	font-size: 0.9rem;
	line-height: 1.4;
	margin: 0;
}

.form-input {
	display: flex;
	align-items: center;
}

.validate-input-field {
	width: 100%;
	padding: 8px 12px;
	border: 1px solid var(--color-border);
	border-radius: var(--border-radius);
	background-color: var(--color-main-background);
	color: var(--color-text);
	font-size: 14px;
}

.validate-input-field:focus {
	outline: none;
	border-color: var(--color-primary);
	box-shadow: 0 0 0 2px rgba(var(--color-primary-rgb), 0.2);
}

.warning-box {
	background: rgba(var(--color-warning), 0.1);
	border: 1px solid var(--color-warning);
	border-radius: 8px;
	padding: 16px;
}

.warning-box ul {
	margin: 0;
	padding-left: 20px;
	color: var(--color-text-light);
}

.warning-box li {
	margin: 8px 0;
	line-height: 1.4;
}

/* Object prediction styles */
.object-prediction {
	background-color: var(--color-background-hover);
	border: 1px solid var(--color-border);
	border-radius: var(--border-radius);
	padding: 1rem;
	margin-bottom: 1rem;
}

.prediction-header {
	display: flex;
	align-items: center;
	justify-content: space-between;
	margin-bottom: 0.5rem;
}

.prediction-header h5 {
	margin: 0;
	color: var(--color-text);
	font-size: 0.95rem;
}

.loading-indicator {
	display: flex;
	align-items: center;
	gap: 0.5rem;
	color: var(--color-text-maxcontrast);
	font-size: 0.9rem;
}

.prediction-content {
	margin-top: 1rem;
}

.prediction-stats {
	display: grid;
	grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
	gap: 0.75rem;
}

.stat-item {
	display: flex;
	justify-content: space-between;
	align-items: center;
	padding: 0.5rem;
	background-color: var(--color-main-background);
	border-radius: var(--border-radius-small);
}

.stat-label {
	color: var(--color-text-maxcontrast);
	font-size: 0.9rem;
}

.stat-value {
	color: var(--color-text);
	font-weight: 500;
}

.stat-value.loading {
	display: flex;
	align-items: center;
	gap: 0.5rem;
	color: var(--color-text-maxcontrast);
	font-style: italic;
}

.limited-indicator {
	color: var(--color-text-maxcontrast);
	font-size: 0.8rem;
	font-style: italic;
}

.prediction-error {
	display: flex;
	align-items: center;
	gap: 0.5rem;
	padding: 0.75rem;
	background-color: var(--color-warning);
	color: var(--color-text-dark);
	border-radius: var(--border-radius);
	margin-top: 1rem;
}

/* Loading state styles */
.validate-loading {
	display: flex;
	flex-direction: column;
	align-items: center;
	text-align: center;
	padding: 2rem;
}

.loading-spinner {
	margin-bottom: 1rem;
}

.validate-loading h4 {
	color: var(--color-primary);
	margin: 0 0 1rem 0;
}

.loading-description {
	color: var(--color-text-light);
	margin: 0 0 1.5rem 0;
	line-height: 1.5;
}

.loading-details {
	display: flex;
	flex-direction: column;
	gap: 0.5rem;
	align-items: center;
}

.loading-details p {
	margin: 0;
	color: var(--color-text-maxcontrast);
	font-size: 0.9rem;
}

/* Results state styles */
.validate-results {
	padding: 1rem 0;
}

/* Error Banner Styles */
.error-banner {
	background-color: rgba(var(--color-error-rgb), 0.1);
	border: 1px solid var(--color-error);
	border-radius: var(--border-radius);
	padding: 1rem;
	margin-bottom: 1.5rem;
}

.error-header {
	display: flex;
	align-items: center;
	gap: 0.5rem;
	margin-bottom: 1rem;
}

.error-icon {
	font-size: 1.2rem;
}

.error-header h5 {
	margin: 0;
	color: var(--color-error);
	font-size: 1.1rem;
}

.error-content {
	display: flex;
	flex-direction: column;
	gap: 1rem;
}

.error-message {
	background-color: var(--color-main-background);
	border: 1px solid var(--color-border);
	border-radius: var(--border-radius);
	padding: 1rem;
	color: var(--color-text);
	font-family: monospace;
	font-size: 0.9rem;
	line-height: 1.4;
	white-space: pre-wrap;
	overflow-wrap: break-word;
	max-height: 200px;
	overflow-y: auto;
}

.error-details-toggle {
	border: 1px solid var(--color-border);
	border-radius: var(--border-radius);
	background-color: var(--color-background-hover);
}

.error-details-toggle summary {
	padding: 0.75rem;
	cursor: pointer;
	font-weight: 500;
	color: var(--color-text);
	user-select: none;
}

.error-details-toggle summary:hover {
	background-color: var(--color-background-darker);
}

.error-details-content {
	margin: 0;
	padding: 1rem;
	background-color: var(--color-main-background);
	border-top: 1px solid var(--color-border);
	color: var(--color-text-light);
	font-family: monospace;
	font-size: 0.85rem;
	line-height: 1.4;
	white-space: pre-wrap;
	overflow-wrap: break-word;
	max-height: 300px;
	overflow-y: auto;
}

.results-header {
	text-align: center;
	margin-bottom: 2rem;
}

.status-icon {
	font-size: 3rem;
	margin-bottom: 1rem;
}

.results-header h4 {
	margin: 0 0 1rem 0;
	font-size: 1.2rem;
}

.success-text {
	color: var(--color-success);
}

.error-text {
	color: var(--color-error);
}

.results-message {
	color: var(--color-text-light);
	line-height: 1.5;
	margin: 0;
}

/* Performance Summary */
.performance-summary {
	margin-bottom: 2rem;
}

.performance-summary h5 {
	margin: 0 0 1rem 0;
	color: var(--color-text);
	font-size: 1.1rem;
}

.summary-grid,
.config-grid {
	display: grid;
	grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
	gap: 0.75rem;
}

.summary-item,
.config-item {
	display: flex;
	justify-content: space-between;
	align-items: center;
	padding: 0.75rem;
	background-color: var(--color-background-hover);
	border: 1px solid var(--color-border);
	border-radius: var(--border-radius);
	font-size: 0.9rem;
}

.summary-label,
.config-label {
	color: var(--color-text-maxcontrast);
	font-weight: 500;
}

.summary-value {
	color: var(--color-text);
	font-weight: 500;
}

.summary-value.error {
	color: var(--color-error);
}

.summary-value.warning,
.stat-value.warning {
	color: var(--color-warning);
}

/* Success Rate Display */
.success-rate-display {
	margin-bottom: 2rem;
}

.success-rate-display h5 {
	margin: 0 0 1rem 0;
	color: var(--color-text);
	font-size: 1.1rem;
}

.success-rate-container {
	display: flex;
	flex-direction: column;
	gap: 0.5rem;
}

.success-rate-bar {
	width: 100%;
	height: 12px;
	background: var(--color-background-dark);
	border-radius: 6px;
	overflow: hidden;
}

.success-rate-fill {
	height: 100%;
	transition: width 0.3s ease;
	border-radius: 6px;
}

.success-rate-fill.success {
	background: linear-gradient(
		90deg,
		var(--color-success-light) 0%,
		var(--color-success) 100%
	);
}

.success-rate-fill.warning {
	background: linear-gradient(
		90deg,
		var(--color-warning-light) 0%,
		var(--color-warning) 100%
	);
}

.success-rate-fill.error {
	background: linear-gradient(
		90deg,
		var(--color-error-light) 0%,
		var(--color-error) 100%
	);
}

.success-rate-text {
	font-size: 14px;
	color: var(--color-text-maxcontrast);
	text-align: center;
}

/* Error Collection Results */
.error-collection {
	margin-bottom: 2rem;
}

.error-collection h5 {
	margin: 0 0 1rem 0;
	color: var(--color-error);
	font-size: 1.1rem;
}

.error-list-container {
	background-color: var(--color-background-hover);
	border: 1px solid var(--color-border);
	border-radius: var(--border-radius);
	padding: 1rem;
	max-height: 300px;
	overflow-y: auto;
}

.error-item {
	padding: 0.75rem;
	background-color: var(--color-main-background);
	border: 1px solid var(--color-border);
	border-radius: var(--border-radius);
	margin-bottom: 0.5rem;
}

.error-item:last-child {
	margin-bottom: 0;
}

.error-item-header {
	display: flex;
	align-items: center;
	gap: 0.75rem;
	margin-bottom: 0.5rem;
}

.error-index {
	background: var(--color-error);
	color: white;
	padding: 2px 6px;
	border-radius: 3px;
	font-size: 0.8rem;
	font-weight: 500;
}

.error-object-id {
	color: var(--color-text-maxcontrast);
	font-size: 0.9rem;
	font-family: monospace;
}

.error-item-message {
	color: var(--color-text);
	font-size: 0.9rem;
	line-height: 1.4;
	overflow-wrap: break-word;
}

.error-overflow {
	text-align: center;
	color: var(--color-text-maxcontrast);
	font-style: italic;
	margin-top: 0.5rem;
}

/* Configuration Used */
.config-used {
	margin-bottom: 2rem;
}

.config-used h5 {
	margin: 0 0 1rem 0;
	color: var(--color-text);
	font-size: 1.1rem;
}

.config-value {
	color: var(--color-text);
	font-family: monospace;
}

/* Responsive Design */
@media (max-width: 768px) {
	.summary-grid,
	.config-grid {
		grid-template-columns: 1fr;
	}

	.summary-item,
	.config-item {
		flex-direction: column;
		align-items: flex-start;
		gap: 0.25rem;
	}

	.summary-value,
	.config-value {
		text-align: left;
	}

	.radio-group {
		flex-direction: column;
		gap: 0.5rem;
	}

	.radio-group > * {
		flex: none;
	}
}

.modal-actions {
	display: flex;
	gap: 0.5rem;
	justify-content: flex-end;
}

@media (prefers-reduced-motion: reduce) {
	.success-rate-fill {
		transition: none;
	}
}
</style>
