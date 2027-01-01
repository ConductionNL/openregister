<script setup>
import { translatePlural as n, translate as t } from '@nextcloud/l10n'
import SchemaStatsBlock from '../../components/SchemaStatsBlock.vue'
import { navigationStore, schemaStore } from '../../store/store.js'
</script>

<template>
	<CnDialog
		:name="t('openregister', 'Analyze schema properties')"
		size="large"
		@update:open="handleDialogClose">
		<NcNoteCard v-if="success" type="success">
			<p>
				{{ t('openregister', 'Schema successfully updated') }}.
				{{ t('openregister', 'Properties') }}:
				{{ selectedProperties.length }}
			</p>
		</NcNoteCard>

		<NcNoteCard v-if="error" type="error">
			<p>{{ error }}</p>
		</NcNoteCard>

		<!-- Info Card - Visible only before/during analysis -->
		<div v-if="!explorationData && !success" class="info-section">
			<NcNoteCard type="info">
				<h4>{{ t('openregister', 'This analysis may take some time') }}</h4>
				<p>
					{{
						t(
							'openregister',
							"We'll scan all objects belonging to this schema to discover new properties and analyze existing properties for potential enhancements. The process involves examining each object's data structure, identifying properties not defined in the current schema, and finding opportunities to improve existing property definitions with better constraints, formats, and validation rules.",
						)
					}}
				</p>
			</NcNoteCard>
		</div>

		<div v-if="!success">
			<!-- Gray Well Container -->
			<div class="well-container">
				<NcProgressBar v-if="loading" :indeterminate="true" />
				<div v-if="loading" class="loading-analysis">
					<div class="object-count-section">
						<h4>{{ t('openregister', 'Objects being analyzed') }}</h4>
						<div class="object-count-centered">
							<span class="count-value">{{ objectCount }}</span>
							<span class="count-label">{{
								t('openregister', 'objects')
							}}</span>
						</div>
					</div>
				</div>
				<div v-else-if="!explorationData" class="no-analysis">
					<div class="analysis-info">
						<SchemaStatsBlock
							:objectCount="objectCount"
							:objectStats="objectStats"
							:loading="false"
							:title="t('openregister', 'Objects to be analyzed')" />

						<div class="steps-section">
							<h4>{{ t('openregister', 'Analysis steps:') }}</h4>
							<ol class="steps-list">
								<li v-for="step in analysisSteps" :key="step">
									{{ step }}
								</li>
							</ol>
						</div>
					</div>
				</div>

				<!-- Analysis Results (inside the well) -->
				<div v-else-if="explorationData" class="analysis-summary">
					<div class="summary-cards">
						<div
							v-for="card in summaryCards"
							:key="card.label"
							class="summary-card">
							<div class="summary-card-value">
								{{ card.value }}
							</div>
							<div class="summary-card-label">
								{{ card.label }}
							</div>
						</div>
					</div>
					<div
						style="
							text-align: center;
							padding: 12px;
							background: var(--color-background-dark);
							border-radius: 6px;
							border: 1px solid var(--color-border);
							color: var(--color-main-text);
							font-size: 0.9rem;
						">
						<strong>{{
							t('openregister', 'Analysis completed:')
						}}</strong>
						{{
							new Date(explorationData.analysis_date).toLocaleString()
						}}
					</div>
				</div>
			</div>

			<!-- Analysis Controls -->
			<div class="analysis-controls">
				<NcButton
					v-if="!explorationData && !loading"
					variant="primary"
					:disabled="!schemaStore.schemaItem"
					@click="startAnalysis">
					<template #icon>
						<DatabaseSearch :size="20" />
					</template>
					{{ t('openregister', 'Analyze objects') }}
				</NcButton>

				<NcButton
					v-else-if="!loading"
					variant="secondary"
					@click="startAnalysis">
					<template #icon>
						<Refresh :size="20" />
					</template>
					{{ t('openregister', 'Re-analyze') }}
				</NcButton>
			</div>

			<!-- Discovered Properties -->
			<div v-if="explorationData && !loading" class="discovered-properties">
				<h3>{{ t('openregister', 'Discovered properties') }}</h3>

				<!-- Filter Controls -->
				<div class="property-filters">
					<div class="filter-section">
						<label class="filter-label">{{
							t('openregister', 'Filter properties')
						}}</label>
						<NcTextField
							v-model="propertyFilter"
							:aria-label="
								t('openregister', 'Search property names...')
							"
							:placeholder="
								t('openregister', 'Search property names...')
							" />
					</div>

					<div class="filter-section">
						<label class="filter-label">{{
							t('openregister', 'Confidence level')
						}}</label>
						<NcSelect
							v-model="confidenceFilter"
							:inputLabel="t('openregister', 'Confidence level')"
							:options="confidenceFilterOptions" />
					</div>

					<div class="filter-section">
						<label class="filter-label">{{
							t('openregister', 'Property type')
						}}</label>
						<NcSelect
							v-model="typeFilter"
							:inputLabel="t('openregister', 'Property type')"
							:options="typeFilterOptions" />
					</div>
				</div>

				<!-- Properties List -->
				<div class="properties-list">
					<div v-if="filteredSuggestions.length === 0" class="no-results">
						<p>
							{{
								t(
									'openregister',
									'No properties match your filters.',
								)
							}}
						</p>
					</div>

					<div
						v-for="(suggestion, index) in paginatedSuggestions"
						:key="`suggestion-${index}-${suggestion.property_name}`"
						class="property-card"
						:class="{
							selected: isPropertySelected(suggestion.property_name),
						}">
						<!-- Property Header -->
						<div class="property-header">
							<div class="property-info">
								<h4 :id="`explore-property-${index}`">
									{{ suggestion.property_name }}
								</h4>
								<div class="property-meta">
									<span
										class="confidence-badge"
										:class="
											'confidence-' + suggestion.confidence
										">
										{{ suggestion.confidence.toUpperCase() }}
									</span>
									<span class="usage-percentage">
										{{
											t(
												'openregister',
												'{percentage}% of objects',
												{
													percentage:
														suggestion.usage_percentage,
												},
											)
										}}
									</span>
									<!-- New Property Status -->
									<span
										v-if="
											!suggestion.improvement_status
											|| suggestion.improvement_status
												!== 'existing'
										"
										class="new-property-status">
										{{ t('openregister', 'New property') }}
									</span>
									<!-- Existing Property Improvement Status -->
									<span
										v-if="
											suggestion.improvement_status
											=== 'existing'
										"
										class="improvement-status">
										{{ t('openregister', 'Improved property') }}
									</span>
									<!-- Issues Badge -->
									<span
										v-if="
											suggestion.issues
											&& suggestion.issues.length > 0
										"
										class="issues-badge">
										{{
											n(
												'openregister',
												'{count} issue',
												'{count} issues',
												suggestion.issues.length,
												{
													count: suggestion.issues.length,
												},
											)
										}}
									</span>
								</div>
							</div>

							<div class="property-actions">
								<NcCheckboxRadioSwitch
									:modelValue="
										isPropertySelected(suggestion.property_name)
									"
									:aria-labelledby="`explore-property-${index}`"
									@update:modelValue="
										togglePropertySelection(
											suggestion.property_name,
										)
									" />
							</div>
						</div>

						<!-- Property Details -->
						<div class="property-details">
							<div class="detail-item">
								<span class="detail-label">{{
									t('openregister', 'Recommended type:')
								}}</span>
								<span class="detail-value">{{
									suggestion.recommended_type
								}}</span>
							</div>

							<div
								v-if="suggestion.detected_format"
								class="detail-item">
								<span class="detail-label">{{
									t('openregister', 'Detected format:')
								}}</span>
								<span class="detail-value format-badge">{{
									suggestion.detected_format
								}}</span>
							</div>

							<div
								v-if="
									suggestion.type_variations
									&& suggestion.type_variations.length > 1
								"
								class="detail-item">
								<span class="detail-label">{{
									t('openregister', 'Type variations:')
								}}</span>
								<span class="detail-value">{{
									suggestion.type_variations.join(', ')
								}}</span>
							</div>

							<div v-if="suggestion.numeric_range" class="detail-item">
								<span class="detail-label">{{
									t('openregister', 'Numeric range:')
								}}</span>
								<span class="detail-value"
									>{{ suggestion.numeric_range.min }} -
									{{ suggestion.numeric_range.max }} ({{
										suggestion.numeric_range.type
									}})</span
								>
							</div>

							<div
								v-if="
									suggestion.min_length !== null
									&& suggestion.max_length !== null
								"
								class="detail-item">
								<span class="detail-label">{{
									t('openregister', 'Length range:')
								}}</span>
								<span class="detail-value"
									>{{ suggestion.min_length }} -
									{{ suggestion.max_length }}</span
								>
							</div>
							<div
								v-else-if="suggestion.max_length > 0"
								class="detail-item">
								<span class="detail-label">{{
									t('openregister', 'Max length:')
								}}</span>
								<span class="detail-value">{{
									suggestion.max_length
								}}</span>
							</div>

							<div
								v-if="
									suggestion.string_patterns
									&& suggestion.string_patterns.length > 0
								"
								class="detail-item">
								<span class="detail-label">{{
									t('openregister', 'Patterns:')
								}}</span>
								<span class="detail-value">
									<span
										v-for="(
											pattern, patternIndex
										) in suggestion.string_patterns"
										:key="`pattern-${patternIndex}`"
										class="pattern-tag">
										{{ pattern }}
									</span>
								</span>
							</div>

							<div class="detail-item">
								<span class="detail-label">{{
									t('openregister', 'Description:')
								}}</span>
								<span class="detail-value">{{
									suggestion.description
								}}</span>
							</div>
							<!-- Current vs Recommended Type for existing properties -->
							<div
								v-if="
									suggestion.improvement_status === 'existing'
									&& suggestion.current_type
									&& suggestion.current_type
										!== suggestion.recommended_type
								"
								class="detail-item">
								<span class="detail-label">{{
									t('openregister', 'Current type:')
								}}</span>
								<span class="detail-value type-warning">{{
									suggestion.current_type
								}}</span>
							</div>
						</div>

						<!-- Improvement Details (for existing properties) -->
						<div
							v-if="
								suggestion.improvement_status === 'existing'
								&& suggestion.issues
								&& suggestion.issues.length > 0
							"
							class="improvement-details">
							<h5>{{ t('openregister', 'Detected issues:') }}</h5>
							<div class="issues-list">
								<div
									v-for="(issue, issueIndex) in getIssueDetails(
										suggestion.issues,
									)"
									:key="`issue-${issueIndex}`"
									class="issue-item">
									<div
										class="issue-badge"
										:class="'issue-' + issue.type">
										{{ getIssueLabel(issue.type) }}
									</div>
									<div class="issue-description">
										{{ issue.description }}
									</div>
								</div>
							</div>

							<h5>{{ t('openregister', 'Recommendations:') }}</h5>
							<div class="suggestions-list">
								<div
									v-for="(
										suggestion_item, suggestionIndex
									) in suggestion.suggestions"
									:key="`suggestion-${suggestionIndex}`"
									class="suggestion-item">
									<div class="suggestion-field">
										<strong>{{ suggestion_item.field }}:</strong>
									</div>
									<div class="suggestion-change">
										<span class="current">{{
											suggestion_item.current
										}}</span>
										→
										<span class="recommended">{{
											suggestion_item.recommended
										}}</span>
									</div>
									<div class="suggestion-desc">
										{{ suggestion_item.description }}
									</div>
								</div>
							</div>
						</div>

						<!-- Examples -->
						<div
							v-if="
								suggestion.examples && suggestion.examples.length > 0
							"
							class="property-examples">
							<div class="examples-header">
								<h5>{{ t('openregister', 'Sample values:') }}</h5>
							</div>
							<div class="example-values">
								<span
									v-for="(
										example, exampleIndex
									) in suggestion.examples"
									:key="`example-${exampleIndex}`"
									class="example-tag">
									{{ formatExample(example) }}
								</span>
							</div>
						</div>

						<!-- Type-specific Configuration -->
						<div
							v-if="isPropertySelected(suggestion.property_name)"
							class="property-config">
							<h5>
								{{ t('openregister', 'Property configuration:') }}
							</h5>

							<div class="config-fields">
								<NcTextField
									v-model="propertyConfig(suggestion).title"
									:label="t('openregister', 'Property title')"
									:placeholder="suggestion.property_name" />

								<NcTextField
									v-model="
										propertyConfig(suggestion)
											.technicalDescription
									"
									:label="
										t('openregister', 'Technical description')
									"
									:placeholder="
										t(
											'openregister',
											'Technical description for developers and administrators',
										)
									" />

								<NcSelect
									v-if="
										suggestion.recommended_type
										!== suggestion.type
									"
									v-model="propertyConfig(suggestion).type"
									:options="typeOptions"
									:inputLabel="t('openregister', 'Property type')"
									:labelOutside="true" />

								<NcSelect
									v-if="suggestion.detected_format"
									v-model="propertyConfig(suggestion).format"
									:options="formatOptions(suggestion)"
									:inputLabel="t('openregister', 'Format')"
									:labelOutside="true" />

								<!-- String constraints -->
								<div
									v-if="
										propertyConfig(suggestion).type === 'string'
									"
									class="constraints-section">
									<h5>
										{{ t('openregister', 'String constraints') }}
									</h5>
									<NcTextField
										v-model="
											propertyConfig(suggestion).maxLength
										"
										:label="t('openregister', 'Max length')"
										type="number"
										:placeholder="
											suggestion.max_length
												? suggestion.max_length.toString()
												: ''
										" />

									<NcTextField
										v-model="
											propertyConfig(suggestion).minLength
										"
										:label="t('openregister', 'Min length')"
										type="number"
										:placeholder="
											suggestion.min_length
												? suggestion.min_length.toString()
												: ''
										" />

									<NcTextField
										v-model="propertyConfig(suggestion).pattern"
										:label="t('openregister', 'Pattern (regex)')"
										placeholder="^[A-Za-z]+$" />
								</div>

								<!-- Number constraints -->
								<div
									v-if="
										['number', 'integer'].includes(
											propertyConfig(suggestion).type,
										)
									"
									class="constraints-section">
									<h5>
										{{ t('openregister', 'Number constraints') }}
									</h5>
									<NcTextField
										v-model="propertyConfig(suggestion).minimum"
										:label="t('openregister', 'Minimum')"
										type="number" />

									<NcTextField
										v-model="propertyConfig(suggestion).maximum"
										:label="t('openregister', 'Maximum')"
										type="number" />

									<NcTextField
										v-model="
											propertyConfig(suggestion).multipleOf
										"
										:label="t('openregister', 'Multiple of')"
										type="number" />

									<NcCheckboxRadioSwitch
										v-model="
											propertyConfig(suggestion).exclusiveMin
										">
										{{ t('openregister', 'Exclusive minimum') }}
									</NcCheckboxRadioSwitch>

									<NcCheckboxRadioSwitch
										v-model="
											propertyConfig(suggestion).exclusiveMax
										">
										{{ t('openregister', 'Exclusive maximum') }}
									</NcCheckboxRadioSwitch>
								</div>

								<!-- Property Behaviors - Compact Two Column Layout -->
								<div class="behaviors-section">
									<h5>
										{{ t('openregister', 'Property behaviors') }}
									</h5>
									<div class="behaviors-grid">
										<div
											v-for="(
												column, columnIndex
											) in behaviorColumns"
											:key="columnIndex"
											class="behavior-column">
											<div
												v-for="behavior in column"
												:key="behavior.field"
												class="behavior-item">
												<NcCheckboxRadioSwitch
													v-model="
														propertyConfig(suggestion)[
															behavior.field
														]
													">
													{{ behavior.label }}
												</NcCheckboxRadioSwitch>
											</div>
										</div>
									</div>
								</div>

								<!-- Additional property configuration fields -->
								<NcTextField
									v-model="propertyConfig(suggestion).displayTitle"
									:label="t('openregister', 'Title')"
									:placeholder="suggestion.property_name" />

								<NcTextArea
									v-model="
										propertyConfig(suggestion).userDescription
									"
									:label="t('openregister', 'User description')"
									:placeholder="
										t(
											'openregister',
											'User-friendly description shown in forms and help text',
										)
									" />

								<NcTextField
									v-model="propertyConfig(suggestion).example"
									:label="t('openregister', 'Example value')"
									:placeholder="
										t(
											'openregister',
											'Example value for this property',
										)
									" />

								<NcTextField
									v-model="propertyConfig(suggestion).order"
									:label="t('openregister', 'Order')"
									type="number"
									placeholder="0" />

								<div
									v-if="
										suggestion.type_variations
										&& suggestion.type_variations.length > 1
									"
									class="config-warning">
									<NcNoteCard type="warning">
										<p>
											{{
												t(
													'openregister',
													'Warning: This property has inconsistent types: {types}. Consider if all objects should have the same type.',
													{
														types: suggestion.type_variations.join(
															', ',
														),
													},
												)
											}}
										</p>
									</NcNoteCard>
								</div>
							</div>
						</div>
					</div>
				</div>

				<!-- Pagination -->
				<div
					v-if="filteredSuggestions.length > itemsPerPage"
					class="pagination-controls">
					<PaginationComponent
						:currentPage="currentPage"
						:totalPages="totalPages"
						:totalItems="filteredSuggestions.length"
						:currentPageSize="itemsPerPage"
						:minItemsToShow="5"
						@pageChanged="onPageChanged"
						@pageSizeChanged="onPageSizeChanged" />
				</div>

				<!-- Selection Summary and Actions -->
				<div v-if="selectedProperties.length > 0" class="selection-summary">
					<NcNoteCard type="info">
						<p>
							{{
								t(
									'openregister',
									'You have selected {count} properties to add to the schema.',
									{ count: selectedProperties.length },
								)
							}}
						</p>
					</NcNoteCard>

					<div class="summary-actions">
						<NcButton variant="secondary" @click="clearSelection">
							{{ t('openregister', 'Clear selection') }}
						</NcButton>
						<NcButton variant="secondary" @click="selectAll">
							{{ t('openregister', 'Select all') }}
						</NcButton>
						<NcButton
							variant="primary"
							:disabled="loading || selectedProperties.length === 0"
							@click="updateSchema">
							<template #icon>
								<Check :size="20" />
							</template>
							{{ t('openregister', 'Apply changes') }}
						</NcButton>
					</div>
				</div>

				<!-- Analyze Objects Button (show when no analysis has been done) -->
				<div v-if="!explorationData && !loading" class="modal-footer">
					<NcButton
						:disabled="analysisStarted"
						variant="primary"
						@click="startAnalysis">
						<template #icon>
							<NcLoadingIcon v-if="analysisStarted" :size="16" />
							<DatabaseSearch v-else :size="16" />
						</template>
						{{
							analysisStarted
								? t('openregister', 'Analyzing...')
								: t('openregister', 'Analyze objects')
						}}
					</NcButton>
				</div>

				<!-- Close Button (show when results are available) -->
				<div
					v-else-if="explorationData && explorationData.suggestions"
					class="modal-footer">
					<NcButton variant="secondary" @click="closeDialog">
						{{ t('openregister', 'Close') }}
					</NcButton>
				</div>
			</div>
		</div>
	</CnDialog>
</template>

<script>
import { CnDialog } from '@conduction/nextcloud-vue'
import {
	NcButton,
	NcCheckboxRadioSwitch,
	NcLoadingIcon,
	NcNoteCard,
	NcProgressBar,
	NcSelect,
	NcTextArea,
	NcTextField,
} from '@nextcloud/vue'
import Check from 'vue-material-design-icons/Check.vue'
import DatabaseSearch from 'vue-material-design-icons/DatabaseSearch.vue'
import Refresh from 'vue-material-design-icons/Refresh.vue'
import PaginationComponent from '../../components/PaginationComponent.vue'
import { withRequestToken } from '../../services/requestToken.js'
import {
	selectedPropertyConfig,
	suggestedPropertyConfig,
} from '../../services/schemaExploration.js'

/**
 * The JSON body of an explore/update response, or the error it reports: a
 * failed HTTP status, or an `error` in the body.
 *
 * @param {Response} response The fetch response
 * @return {Promise<object>} The body
 */
async function jsonOrThrow(response) {
	if (!response.ok) {
		throw new Error(`HTTP error! status: ${response.status}`)
	}
	const data = await response.json()
	if (data.error) {
		throw new Error(data.error)
	}
	return data
}

// The UI category of each issue type the analysis reports.
const ISSUE_CATEGORIES = {
	type_mismatch: 'type',
	missing_max_length: 'constraint',
	max_length_too_small: 'constraint',
	missing_format: 'format',
	missing_pattern: 'pattern',
	missing_minimum: 'constraint',
	minimum_too_high: 'constraint',
	missing_maximum: 'constraint',
	maximum_too_low: 'constraint',
	inconsistent_required: 'behavior',
	missing_enum: 'enum',
}

/**
 * The descriptions of the type, format and pattern issues.
 *
 * @return {object} The descriptions by issue type
 */
function shapeIssueDescriptions() {
	return {
		type_mismatch: t('openregister', 'Data type does not match observed values'),

		missing_format: t('openregister', 'Format constraint is missing'),

		missing_pattern: t('openregister', 'Pattern constraint is missing'),
	}
}

/**
 * The descriptions of the maximum length issues.
 *
 * @return {object} The descriptions by issue type
 */
function lengthIssueDescriptions() {
	return {
		missing_max_length: t(
			'openregister',
			'Maximum length constraint is missing',
		),

		max_length_too_small: t('openregister', 'Maximum length is too restrictive'),
	}
}

/**
 * The descriptions of the minimum and maximum value issues.
 *
 * @return {object} The descriptions by issue type
 */
function rangeIssueDescriptions() {
	return {
		missing_minimum: t('openregister', 'Minimum value constraint is missing'),

		minimum_too_high: t('openregister', 'Minimum value is too restrictive'),

		missing_maximum: t('openregister', 'Maximum value constraint is missing'),

		maximum_too_low: t('openregister', 'Maximum value is too restrictive'),
	}
}

/**
 * The description of each issue type the analysis reports.
 *
 * @return {object} The descriptions by issue type
 */
function issueDescriptions() {
	return {
		...shapeIssueDescriptions(),
		...lengthIssueDescriptions(),
		...rangeIssueDescriptions(),
		inconsistent_required: t('openregister', 'Required status is inconsistent'),
		missing_enum: t('openregister', 'Enum constraint is missing'),
	}
}

/**
 * The date and time formats, as fresh select options.
 *
 * @return {Array<object>} The options
 */
function dateTimeFormatOptions() {
	return [
		{
			label: t('openregister', 'Date (YYYY-MM-DD)'),
			value: 'date',
			key: 'date',
		},
		{
			label: t('openregister', 'Date and time (ISO 8601)'),
			value: 'date-time',
			key: 'date-time',
		},
		{ label: t('openregister', 'Time (HH:MM:SS)'), value: 'time', key: 'time' },
	]
}

/**
 * The formats every property can pick, as fresh select options.
 *
 * @return {Array<object>} The options
 */
function commonFormatOptions() {
	return [
		{ label: t('openregister', 'None'), value: '', key: 'none' },
		...dateTimeFormatOptions(),
		{ label: t('openregister', 'Email'), value: 'email', key: 'email' },
		{ label: t('openregister', 'URL'), value: 'url', key: 'url' },
		{ label: 'UUID', value: 'uuid', key: 'uuid' },
		{ label: t('openregister', 'Hostname'), value: 'hostname', key: 'hostname' },
		{ label: t('openregister', 'Colour (hex)'), value: 'color', key: 'color' },
	]
}

/**
 * The select option for a format the analysis detected.
 *
 * @param {string} detectedFormat The detected format
 * @return {object} The option, its label capitalised
 */
function detectedFormatOption(detectedFormat) {
	return {
		label: detectedFormat.charAt(0).toUpperCase() + detectedFormat.slice(1),
		value: detectedFormat,
		key: detectedFormat,
	}
}

/**
 * The fields of a property's configuration the schema update sends.
 *
 * @param {object} config The property's configuration
 * @return {object} The update
 */
function propertyUpdateOf(config) {
	return {
		type: config.type,
		title: config.title,
		description: config.description,
		required: config.required,
		facetable: config.facetable,
	}
}

/**
 * Send property updates to the current schema's update endpoint.
 *
 * @param {object} propertyUpdates The updates by property name
 * @return {Promise<object>} The endpoint's answer
 */
async function postPropertyUpdates(propertyUpdates) {
	const endpoint = `/index.php/apps/openregister/api/v1/schemas/${schemaStore.schemaItem.id}/update-from-exploration`

	const init = withRequestToken({
		method: 'POST',
		headers: { 'Content-Type': 'application/json' },
		body: JSON.stringify({ properties: propertyUpdates }),
	})

	return jsonOrThrow(await fetch(endpoint, init))
}

/**
 * The first column of property behaviour switches.
 *
 * @param {Function} tr The translate function
 * @return {Array<object>} A field and label each
 */
function behaviorColumnOne(tr) {
	return [
		{ field: 'required', label: tr('openregister', 'Required field') },
		{ field: 'immutable', label: tr('openregister', 'Immutable') },
		{ field: 'deprecated', label: tr('openregister', 'Deprecated') },
		{ field: 'visible', label: tr('openregister', 'Visible to users') },
	]
}

/**
 * The second column of property behaviour switches.
 *
 * @param {Function} tr The translate function
 * @return {Array<object>} A field and label each
 */
function behaviorColumnTwo(tr) {
	return [
		{
			field: 'hideOnCollection',
			label: tr('openregister', 'Hide in list view'),
		},
		{ field: 'hideOnForm', label: tr('openregister', 'Hide in forms') },
		{ field: 'facetable', label: tr('openregister', 'Enable faceting') },
	]
}

/**
 * The counts shown above the analysis results.
 *
 * @param {Function} tr The translate function
 * @param {object} source The exploration `data` and the `selected` properties
 * @return {Array<object>} One label and value per card
 */
function summaryCardList(tr, source) {
	const { data, selected } = source
	const summary = data.analysis_summary
	const discovered = Object.keys(data.discovered_properties || {}).length
	const added = summary?.new_properties_count || discovered
	const improved = summary?.existing_properties_improvements || 0
	return [
		[tr('openregister', 'Objects analyzed'), data.total_objects],
		[tr('openregister', 'New properties'), added],
		[tr('openregister', 'Existing improvements'), improved],
		[tr('openregister', 'Selected'), selected.length],
	].map(([label, value]) => ({ label, value }))
}

/**
 * Static property-type select options.
 *
 * @return {Array<object>} The options
 */
function typeOptionList() {
	return [
		{ label: 'String', value: 'string', key: 'string' },
		{ label: 'Integer', value: 'integer', key: 'integer' },
		{ label: t('openregister', 'Number'), value: 'number', key: 'number' },
		{ label: 'Boolean', value: 'boolean', key: 'boolean' },
		{ label: 'Array', value: 'array', key: 'array' },
		{ label: t('openregister', 'Object'), value: 'object', key: 'object' },
	]
}

/**
 * The analysis steps that gather the data: read the objects and what they hold.
 *
 * @return {Array<string>} The translated steps
 */
function dataGatheringSteps() {
	return [
		t('openregister', 'Retrieve all objects for this schema'),
		t('openregister', 'Extract properties from each object'),
		t('openregister', 'Detect data types and patterns'),
	]
}

/**
 * The analysis steps that review the properties: those missing from the schema
 * and those it already has.
 *
 * @return {Array<string>} The translated steps
 */
function propertyReviewSteps() {
	return [
		t('openregister', 'Identify properties not in the schema'),
		t(
			'openregister',
			'Analyze existing properties for improvement opportunities',
		),
	]
}

/**
 * The analysis steps that turn the review into recommendations.
 *
 * @return {Array<string>} The translated steps
 */
function recommendationSteps() {
	return [
		t('openregister', 'Compare current schema with real object data'),
		t('openregister', 'Generate recommendations and confidence scores'),
	]
}

/**
 * The state of an analysis: its run, its results and the chosen properties.
 *
 * @return {object} The initial analysis state
 */
function initialAnalysisState() {
	return {
		loading: false,
		error: null,
		success: false,
		explorationData: null,
		selectedProperties: [],
		selectedPropertiesConfig: {},
		analysisStarted: false,
		objectCount: 0,
		objectStats: null,
	}
}

/**
 * The state of the filters over the suggestions, and the page shown.
 *
 * @return {object} The initial filter state
 */
function initialFilterState() {
	return {
		propertyFilter: '',
		confidenceFilter: 'all',
		typeFilter: 'all',
		showOnlySelected: false,
		currentPage: 1,
	}
}

/**
 * A select option whose key is its value.
 *
 * @param {string} label The label shown
 * @param {string} value The value chosen
 * @return {{label: string, value: string, key: string}} The option
 */
function selectOption(label, value) {
	return { label, value, key: value }
}

/**
 * Whether a suggestion's property name contains the search term (any case).
 *
 * @param {object} suggestion The suggestion
 * @param {string} search The search term; empty matches all
 * @return {boolean} True when it matches
 */
function matchesSearch(suggestion, search) {
	return (
		!search
		|| suggestion.property_name.toLowerCase().includes(search.toLowerCase())
	)
}

/**
 * Whether a suggestion has the chosen confidence level.
 *
 * @param {object} suggestion The suggestion
 * @param {string} confidence The level, or `all`
 * @return {boolean} True when it matches
 */
function matchesConfidence(suggestion, confidence) {
	return confidence === 'all' || suggestion.confidence === confidence
}

// The test of each type filter: new properties, or improvements of existing ones.
const TYPE_FILTERS = new Map([
	['new', (suggestion) => suggestion.improvement_status !== 'existing'],
	['existing', (suggestion) => suggestion.improvement_status === 'existing'],
])

/**
 * Whether a suggestion is of the chosen kind; any other filter value matches all.
 *
 * @param {object} suggestion The suggestion
 * @param {string} type The type filter: `new`, `existing` or `all`
 * @return {boolean} True when it matches
 */
function matchesType(suggestion, type) {
	const test = TYPE_FILTERS.get(type)
	return !test || test(suggestion)
}

/**
 * Whether a suggestion passes the search, confidence, type and selection filters.
 *
 * @param {object} suggestion The suggestion
 * @param {object} filters The filter state: propertyFilter, confidenceFilter, typeFilter, showOnlySelected and selectedProperties
 * @return {boolean} True when it is listed
 */
function passesFilters(suggestion, filters) {
	return (
		matchesSearch(suggestion, filters.propertyFilter)
		&& matchesConfidence(suggestion, filters.confidenceFilter)
		&& matchesType(suggestion, filters.typeFilter)
		&& (!filters.showOnlySelected
			|| filters.selectedProperties.includes(suggestion.property_name))
	)
}

/**
 * A string example cut to its first 20 characters.
 *
 * @param {string} value The example
 * @return {string} The example, with `...` when it was cut
 */
function truncatedExample(value) {
	return value.length > 20 ? value.substring(0, 20) + '...' : value
}

export default {
	name: 'ExploreSchema',
	components: {
		CnDialog,
		NcNoteCard,
		NcButton,
		NcProgressBar,
		NcTextField,
		NcTextArea,
		NcSelect,
		NcCheckboxRadioSwitch,
		NcLoadingIcon,
		DatabaseSearch,
		Refresh,
		Check,
		PaginationComponent,
		SchemaStatsBlock,
	},

	data() {
		return {
			...initialAnalysisState(),
			...initialFilterState(),
			itemsPerPage: 10,
		}
	},

	computed: {
		/**
		 * The steps of an analysis, listed before it runs.
		 *
		 * @spec exclude UI display helper — static, translated step list.
		 * @return {Array<string>}
		 */
		analysisSteps() {
			return [
				...dataGatheringSteps(),
				...propertyReviewSteps(),
				...recommendationSteps(),
			]
		},

		/**
		 * @spec exclude UI display helper — the counts shown above the analysis results.
		 * @return {Array<object>} One label and value per card.
		 */
		summaryCards() {
			return summaryCardList(this.t, {
				data: this.explorationData,
				selected: this.selectedProperties,
			})
		},

		/**
		 * @spec exclude UI display helper — the behaviour switches of a property, per column.
		 * @return {Array<Array<object>>} Two columns of a field and label each.
		 */
		behaviorColumns() {
			return [behaviorColumnOne(this.t), behaviorColumnTwo(this.t)]
		},

		/**
		 * @spec exclude UI display helper — static property-type select options.
		 */
		typeOptions() {
			return typeOptionList()
		},

		/**
		 * @spec exclude UI display helper — builds format select options including any detected format.
		 */
		formatOptions() {
			return (suggestion) => {
				const commonFormats = commonFormatOptions()
				const detectedFormat = suggestion.detected_format
				const hasDetectedFormat =
					detectedFormat
					&& !commonFormats.find((f) => f.value === detectedFormat)

				// Add detected format if not already in common formats
				if (hasDetectedFormat) {
					commonFormats.push(detectedFormatOption(detectedFormat))
				}

				return commonFormats
			}
		},

		/**
		 * @spec exclude UI display helper — static confidence-filter select options.
		 */
		confidenceFilterOptions() {
			return [
				selectOption(this.t('openregister', 'All confidence levels'), 'all'),
				selectOption(this.t('openregister', 'High confidence'), 'high'),
				selectOption(this.t('openregister', 'Medium confidence'), 'medium'),
				selectOption(this.t('openregister', 'Low confidence'), 'low'),
			]
		},

		/**
		 * @spec exclude UI display helper — static type-filter select options.
		 */
		typeFilterOptions() {
			return [
				selectOption(this.t('openregister', 'All'), 'all'),
				selectOption(this.t('openregister', 'New properties'), 'new'),
				selectOption(
					this.t('openregister', 'Existing improvements'),
					'existing',
				),
			]
		},

		/**
		 * @spec exclude UI display helper — applies search/confidence/type/selection filters to suggestions.
		 */
		filteredSuggestions() {
			const suggestions = this.explorationData?.suggestions
			if (!suggestions) {
				return []
			}
			return suggestions.filter((suggestion) =>
				passesFilters(suggestion, this),
			)
		},

		/**
		 * @spec exclude UI pagination helper — slices filtered suggestions for the current page.
		 */
		paginatedSuggestions() {
			const start = (this.currentPage - 1) * this.itemsPerPage
			const end = start + this.itemsPerPage
			return this.filteredSuggestions.slice(start, end)
		},

		/**
		 * @spec exclude UI pagination helper — computes the total page count.
		 */
		totalPages() {
			return Math.ceil(this.filteredSuggestions.length / this.itemsPerPage)
		},
	},

	/**
	 * @spec exclude Vue lifecycle hook — counts objects for the schema on mount.
	 */
	mounted() {
		// Initialize if we don't have schema item
		if (!schemaStore.schemaItem) {
			this.error = this.t('openregister', 'No schema selected for exploration')
		} else {
			// Count objects for this schema
			this.countObjects()
		}
	},

	methods: {
		/**
		 * The editable configuration of one suggested property.
		 *
		 * @param {object} suggestion The suggestion
		 * @return {object} Its entry in selectedPropertiesConfig
		 * @spec exclude template accessor for the property configuration form
		 */
		propertyConfig(suggestion) {
			return this.selectedPropertiesConfig[suggestion.property_name]
		},

		t,
		/**
		 * @spec exclude UI event handler — closes the dialog and resets its state.
		 */
		async handleDialogClose() {
			navigationStore.setDialog(false)
			this.resetDialog()
		},

		/**
		 * @spec exclude Modal state plumbing — resets all local exploration state.
		 */
		resetDialog() {
			Object.assign(this, initialAnalysisState(), initialFilterState())
		},

		/**
		 * @spec exclude Modal data-load plumbing — fetches object-count stats for the schema.
		 */
		async countObjects() {
			try {
				if (schemaStore.schemaItem?.id) {
					// Use the upgraded stats endpoint to get detailed object counts
					const stats = await schemaStore.getSchemaStats(
						schemaStore.schemaItem.id,
					)
					this.objectStats = stats.objects
					this.objectCount = stats.objects?.total || 0
				}
			} catch {
				this.objectCount = 0
				this.objectStats = null
			}
		},

		/**
		 * Run the schema-explore endpoint and return its analysis.
		 *
		 * @param {number|string} schemaId The schema to explore.
		 * @return {Promise<object>} The exploration data.
		 * @spec exclude Modal action plumbing — calls the schema-explore endpoint.
		 */
		async fetchExploration(schemaId) {
			const response = await fetch(
				`/index.php/apps/openregister/api/v1/schemas/${schemaId}/explore`,
				{
					method: 'GET',
					headers: {
						'Content-Type': 'application/json',
					},
				},
			)
			return jsonOrThrow(response)
		},

		/**
		 * @spec exclude Modal action plumbing — runs the schema-explore endpoint and seeds suggestion config.
		 */
		async startAnalysis() {
			this.analysisStarted = true
			this.loading = true
			this.error = null

			try {
				const data = await this.fetchExploration(schemaStore.schemaItem.id)
				this.explorationData = data
				this.seedSuggestionConfig(data.suggestions)
			} catch (error) {
				this.analysisFailed(error)
			} finally {
				this.loading = false
				this.analysisStarted = false
			}
		},

		/**
		 * Log a failed analysis and show its message.
		 *
		 * @param {Error} error What the exploration threw
		 * @spec exclude Modal error plumbing — reports a failed exploration.
		 */
		analysisFailed(error) {
			console.error('Schema exploration failed:', error)
			this.error =
				error.message
				|| this.t('openregister', 'Failed to analyze schema properties')
		},

		/**
		 * Give every suggestion without a configuration its suggested one.
		 *
		 * @param {Array<object>|undefined} suggestions The suggestions of the analysis
		 * @spec exclude Modal state plumbing — seeds the configuration of each suggestion.
		 */
		seedSuggestionConfig(suggestions) {
			suggestions?.forEach((suggestion) => {
				if (!this.selectedPropertiesConfig[suggestion.property_name]) {
					this.selectedPropertiesConfig[suggestion.property_name] =
						suggestedPropertyConfig(suggestion)
				}
			})
		},

		/**
		 * @param {string} propertyName
		 * @spec exclude UI selection plumbing — toggles a suggested property in the selection.
		 */
		togglePropertySelection(propertyName) {
			if (this.selectedProperties.includes(propertyName)) {
				this.selectedProperties = this.selectedProperties.filter(
					(name) => name !== propertyName,
				)
				delete this.selectedPropertiesConfig[propertyName]
			} else {
				this.selectedProperties.push(propertyName)
				this.configureSelected(propertyName)
			}
		},

		/**
		 * Give a newly selected property its configuration from the
		 * exploration's suggestion, unless it already has one.
		 *
		 * @param {string} propertyName The property.
		 * @return {void}
		 */
		configureSelected(propertyName) {
			if (this.selectedPropertiesConfig[propertyName]) return
			const suggestion = this.explorationData.suggestions.find(
				(s) => s.property_name === propertyName,
			)
			this.selectedPropertiesConfig[propertyName] = selectedPropertyConfig(
				propertyName,
				suggestion,
			)
		},

		isPropertySelected(propertyName) {
			return this.selectedProperties.includes(propertyName)
		},

		/**
		 * @spec exclude UI selection plumbing — clears the property selection.
		 */
		clearSelection() {
			this.selectedProperties = []
			this.selectedPropertiesConfig = {}
		},

		/**
		 * @spec exclude UI selection plumbing — selects all suggested properties.
		 */
		selectAll() {
			this.explorationData?.suggestions?.forEach((suggestion) => {
				if (!this.selectedProperties.includes(suggestion.property_name)) {
					this.selectedProperties.push(suggestion.property_name)
					if (!this.selectedPropertiesConfig[suggestion.property_name]) {
						this.selectedPropertiesConfig[suggestion.property_name] = {
							type: suggestion.recommended_type || 'string',
							title: suggestion.property_name,
							description: suggestion.description || '',
							required: false,
							facetable: false,
						}
					}
				}
			})
		},

		/**
		 * @spec exclude Modal action plumbing — posts selected property updates to the schema-update endpoint.
		 */
		async updateSchema() {
			this.loading = true
			this.error = null
			try {
				this.applyUpdatedSchema(
					await postPropertyUpdates(this.selectedPropertyUpdates()),
				)
			} catch (error) {
				console.error('Schema update failed:', error)
				this.error = this.updateFailure(error)
			} finally {
				this.loading = false
			}
		},

		/**
		 * Why the schema update failed, as the modal shows it.
		 *
		 * @param {Error} error The failure.
		 * @return {string} The message.
		 */
		updateFailure(error) {
			return (
				error.message
				|| this.t('openregister', 'Failed to update schema properties')
			)
		},

		/**
		 * The update the endpoint receives for each selected property.
		 *
		 * @spec exclude Modal action plumbing — request body of the schema update.
		 * @return {object} The property updates by property name
		 */
		selectedPropertyUpdates() {
			const propertyUpdates = {}
			this.selectedProperties.forEach((propertyName) => {
				propertyUpdates[propertyName] = propertyUpdateOf(
					this.selectedPropertiesConfig[propertyName],
				)
			})
			return propertyUpdates
		},

		/**
		 * Show the saved schema, refresh the list and close the modal shortly after.
		 *
		 * @spec exclude Modal action plumbing — success handling of the schema update.
		 * @param {object} data The endpoint's answer
		 * @return {void}
		 */
		applyUpdatedSchema(data) {
			this.success = true

			// Update schema in store
			if (data.schema) {
				schemaStore.setSchemaItem(data.schema)
			}

			// Refresh schema list to reflect changes
			schemaStore.refreshSchemaList()

			// Auto-close modal after success
			setTimeout(() => {
				this.handleDialogClose()
			}, 2000)
		},

		/**
		 * @param {unknown} value
		 * @spec exclude UI display helper — truncates/normalizes an example value for display.
		 */
		formatExample(value) {
			if (value === null || value === undefined) {
				return 'null'
			}

			if (typeof value === 'object') {
				return '{object}'
			}

			return typeof value === 'string'
				? truncatedExample(value)
				: String(value)
		},

		/**
		 * @param {number} page
		 * @spec exclude UI pagination handler — sets the current page and scrolls to top.
		 */
		onPageChanged(page) {
			this.currentPage = page

			// Scroll to top when page changes
			const container = this.$el?.querySelector('.properties-list')
			if (container) {
				container.scrollTop = 0
			}
		},

		/**
		 * @param {number} pageSize
		 * @spec exclude UI pagination handler — sets page size and resets to page one.
		 */
		onPageSizeChanged(pageSize) {
			this.itemsPerPage = pageSize
			this.currentPage = 1
		},

		/**
		 * @spec exclude Modal close plumbing — closes the dialog and resets state.
		 */
		closeDialog() {
			navigationStore.setDialog(false)
			this.resetDialog()
		},

		/**
		 * @param {Array<string>} issues
		 * @spec exclude UI display helper — maps issue-type strings to display objects.
		 */
		getIssueDetails(issues) {
			// Convert issue type strings to more detailed objects
			return issues.map((issueType) => {
				return {
					type: this.getIssueType(issueType),
					description: this.getIssueDescription(issueType),
				}
			})
		},

		/**
		 * @param {string} issueType
		 * @spec exclude UI display helper — maps an issue type to a UI category.
		 */
		getIssueType(issueType) {
			return ISSUE_CATEGORIES[issueType] || 'general'
		},

		/**
		 * @param {string} issueType
		 * @spec exclude UI display helper — maps an issue category to a translated label.
		 */
		getIssueLabel(issueType) {
			// Get UI-friendly labels for issue types
			const labelMap = {
				type: this.t('openregister', 'Type issue'),
				constraint: this.t('openregister', 'Constraint issue'),
				format: this.t('openregister', 'Format issue'),
				pattern: this.t('openregister', 'Pattern issue'),
				behavior: this.t('openregister', 'Behavior issue'),
				enum: this.t('openregister', 'Enum issue'),
				general: this.t('openregister', 'General issue'),
			}
			return labelMap[issueType] || this.t('openregister', 'Issue')
		},

		/**
		 * @param {string} issueType
		 * @spec exclude UI display helper — maps an issue type to a translated description.
		 */
		getIssueDescription(issueType) {
			return (
				issueDescriptions()[issueType]
				|| this.t('openregister', 'Property can be improved')
			)
		},
	},
}
</script>

<style scoped lang="scss">
@use '../../styles/modals.scss' as *;
@use './schemaCountSummary.scss' as *;

.summary-cards {
	display: grid;
	grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
	gap: 16px;
	margin-bottom: 20px;
}

.summary-card {
	background: var(--color-main-background);
	border: 2px solid var(--color-border);
	border-radius: 8px;
	padding: 20px;
	text-align: center;
	box-shadow: 0 2px 4px rgba(0, 0, 0, 0.1);
}

.summary-card-value {
	font-size: 2rem;
	font-weight: bold;
	color: var(--color-primary-element);
	margin-bottom: 8px;
}

.summary-card-label {
	font-size: 0.9rem;
	color: var(--color-text-maxcontrast);
	text-transform: uppercase;
	font-weight: 600;
}

.exploitation-header {
	margin-bottom: 2rem;

	h2 {
		display: flex;
		align-items: center;
		gap: 0.5rem;
		margin: 0 0 0.5rem 0;
		color: var(--color-main-text);
		font-size: 1.5rem;
		font-weight: 600;
	}

	p {
		margin: 0;
		color: var(--color-text-lighter);
		font-size: 0.95rem;
		line-height: 1.5;
	}
}

.analysis-status {
	margin-bottom: 1.5rem;

	.no-analysis {
		text-align: center;
		padding: 2rem;
		background: var(--color-background-hover);
		border-radius: var(--border-radius);
		color: var(--color-text-lighter);
	}

	.analysis-summary {
		background: var(--color-background-hover);
		border-radius: var(--border-radius);
		padding: 1.5rem;

		.stats-container {
			display: grid;
			grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
			gap: 1rem;
			margin-bottom: 1.5rem;
		}

		.stat-box {
			background: var(--color-main-background);
			border: 2px solid var(--color-border);
			border-radius: 8px;
			padding: 1rem;
			text-align: center;
			box-shadow: 0 2px 4px rgba(0, 0, 0, 0.1);
			transition: all 0.3s ease;
		}

		.stat-box:hover {
			border-color: var(--color-primary-element);
			box-shadow: 0 4px 8px rgba(0, 102, 204, 0.2);
			transform: translateY(-2px);
		}

		.stat-number {
			font-size: 2rem;
			font-weight: bold;
			color: var(--color-primary-element);
			margin-bottom: 0.5rem;
			display: block;
		}

		.stat-title {
			font-size: 0.9rem;
			color: var(--color-text-maxcontrast);
			text-transform: uppercase;
			letter-spacing: 0.5px;
			font-weight: 600;
		}

		.analysis-timestamp {
			text-align: center;
			padding: 0.75rem;
			background: var(--color-background-hover);
			border-radius: 6px;
			border: 1px solid var(--color-border);
			color: var(--color-main-text);
			font-size: 0.9rem;
		}
	}
}

.analysis-controls {
	margin-bottom: 2rem;
	text-align: center;
}

.discovered-properties {
	h3 {
		margin: 0 0 1rem 0;
		color: var(--color-main-text);
		font-size: 1.25rem;
		font-weight: 600;
	}
}

.property-filters {
	display: flex;
	gap: 1rem;
	align-items: end;
	margin-bottom: 1.5rem;
	padding-bottom: 1rem;
	border-bottom: 1px solid var(--color-border);
}

.filter-section {
	display: flex;
	flex-direction: column;
	flex: 1;
	min-width: 200px;
	gap: 0.5rem;
}

.filter-label {
	color: var(--color-main-text);
	font-weight: 600;
	font-size: 0.9rem;
	margin-bottom: 0.25rem;
}

.property-filters .nc-text-field,
.property-filters .nc-select {
	flex: 1;
}

/* Improve readability of filter components */
.property-filters ::placeholder {
	color: var(--color-text-maxcontrast) !important;
	opacity: 0.8;
}

.property-filters .nc-select .nc-select__input-wrapper {
	color: var(--color-main-text) !important;
}

.property-filters .nc-select .nc-select__label {
	color: var(--color-main-text) !important;
	font-weight: 500;
}

.properties-list {
	margin-bottom: 2rem;
}

.property-card {
	background: var(--color-main-background);
	border: 2px solid var(--color-border);
	border-radius: var(--border-radius);
	padding: 1.5rem;
	margin-bottom: 1rem;
	transition: all 0.2s ease;

	&:hover {
		border-color: var(--color-primary-element);
		box-shadow: 0 2px 8px rgba(0, 0, 0, 0.1);
	}

	&.selected {
		border-color: var(--color-primary-element);
		background: var(--color-primary-light);
	}
}

.property-header {
	display: flex;
	justify-content: space-between;
	align-items: flex-start;
	margin-bottom: 1rem;

	.property-info {
		h4 {
			margin: 0 0 0.5rem 0;
			color: var(--color-main-text);
			font-size: 1.1rem;
			font-weight: 600;
		}
	}

	.property-meta {
		display: flex;
		gap: 0.5rem;
		align-items: center;

		.confidence-badge {
			font-size: 0.7rem;
			font-weight: 600;
			text-transform: uppercase;
			letter-spacing: 0.5px;
			padding: 0.25rem 0.5rem;
			border-radius: var(--border-radius-pill);

			&.confidence-high {
				background: var(--color-success);
				color: white;
			}

			&.confidence-medium {
				background: var(--color-warning);
				color: white;
			}

			&.confidence-low {
				background: var(--color-error);
				color: white;
			}
		}

		.usage-percentage {
			font-size: 0.8rem;
			color: var(--color-text-lighter);
		}
	}
}

.property-details {
	display: grid;
	grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
	gap: 1rem;
	margin-bottom: 1rem;

	.detail-item {
		.detail-label {
			font-size: 0.8rem;
			color: var(--color-text-lighter);
			text-transform: uppercase;
			letter-spacing: 0.5px;
			display: block;
			margin-bottom: 0.25rem;
		}

		.detail-value {
			color: var(--color-main-text);
			font-weight: 500;
		}
	}
}

.property-examples {
	margin-bottom: 1rem;

	.examples-header h5 {
		margin: 0 0 0.5rem 0;
		font-size: 0.9rem;
		color: var(--color-text-lighter);
	}

	.example-values {
		display: flex;
		flex-wrap: wrap;
		gap: 0.5rem;
	}

	.example-tag {
		background: var(--color-background-hover);
		color: var(--color-main-text);
		padding: 0.25rem 0.5rem;
		border-radius: var(--border-radius-pill);
		font-size: 0.8rem;
		font-family: var(--font-family-monospace);
	}
}

.format-badge {
	background: var(--color-primary-element-light);
	color: var(--color-primary-element);
	padding: 0.25rem 0.5rem;
	border-radius: var(--border-radius-pill);
	font-size: 0.8rem;
	font-weight: 600;
	text-transform: uppercase;
	letter-spacing: 0.5px;
}

.pattern-tag {
	display: inline-block;
	background: var(--color-background-hover);
	color: var(--color-text-lighter);
	padding: 0.125rem 0.375rem;
	border-radius: var(--border-radius-pill);
	font-size: 0.75rem;
	margin-right: 0.25rem;
	margin-bottom: 0.125rem;
	font-family: var(--font-family-monospace);
}

.config-warning {
	margin-top: 1rem;
}

.title-icon {
	margin-right: 0.5rem;
	vertical-align: middle;
}

.analysis-info {
	max-width: 800px;
	margin: 0 auto;
	padding: 1rem;
}

.info-section {
	margin-bottom: 2rem;
}

@include object-count-section-rules;

.object-count {
	display: flex;
	align-items: baseline;
	gap: 0.5rem;
	font-size: 1.2rem;
}

@include schema-count-summary-rules;

.start-analysis {
	text-align: center;
	margin-top: 2rem;
	margin-bottom: 2rem;
}

.modal-footer {
	padding: 1.5rem 2rem;
	border-top: 1px solid var(--color-border);
	text-align: center;
	background: var(--color-background-alt);
}

.constraints-section {
	margin-top: 1rem;
	padding-top: 1rem;
	border-top: 1px solid var(--color-border);
}

.constraints-section h5 {
	margin: 0 0 0.5rem 0;
	color: var(--color-text);
	font-weight: 600;
	font-size: 0.9rem;
}

.well-container {
	background: var(--color-background-hover);
	border-radius: var(--border-radius);
	padding: 1.5rem;
	margin-bottom: 1.5rem;
}

.behaviors-section {
	margin-top: 1.5rem;
	margin-bottom: 1rem;
}

.behaviors-grid {
	background: var(--color-background);
	border-radius: var(--border-radius);
	padding: 1rem;
	border: 1px solid var(--color-border);
	display: grid;
	grid-template-columns: 1fr 1fr;
	gap: 1rem;
}

.behavior-column {
	display: flex;
	flex-direction: column;
	gap: 0.75rem;
}

.behavior-item {
	display: flex;
	align-items: center;
}

.behavior-item .nc-checkbox-radio-switch {
	font-size: 0.9rem;
}

.property-config {
	background: var(--color-background-hover);
	border-radius: var(--border-radius);
	padding: 1rem;
	margin-top: 1rem;

	h5 {
		margin: 0 0 1rem 0;
		color: var(--color-main-text);
		font-size: 1rem;
		font-weight: 600;
	}

	.config-fields {
		display: grid;
		gap: 1rem;
	}
}

.no-results {
	text-align: center;
	padding: 3rem;
	color: var(--color-text-lighter);

	p {
		margin: 0;
		font-size: 1.1rem;
	}
}

.selection-summary {
	margin-top: 2rem;
	padding-top: 2rem;
	border-top: 2px solid var(--color-border);

	.summary-actions {
		display: flex;
		gap: 1rem;
		justify-content: center;
		margin-top: 1rem;
	}
}

.pagination-controls {
	margin-top: 2rem;
	padding-top: 1rem;
	border-top: 1px solid var(--color-border);
}

/* Responsive design */
@media (max-width: 768px) {
	.property-filters {
		flex-direction: column;
		align-items: stretch;

		.nc-text-field,
		.nc-select {
			min-width: auto;
		}
	}

	.summary-stats .stat-item {
		margin-bottom: 0.5rem;
	}

	.selection-summary .summary-actions {
		flex-direction: column;
		align-items: stretch;
	}
}

/* Improvement and Issue Styles */
@mixin caps-badge {
	padding: 0.25rem 0.5rem;
	border-radius: var(--border-radius-small);
	font-size: 0.7rem;
	font-weight: 600;
	text-transform: uppercase;
	letter-spacing: 0.5px;
}

.improvement-status {
	background: var(--color-primary-element);
	color: var(--color-primary-element-text);
	@include caps-badge;
}

.new-property-status {
	background: var(--color-success);
	color: white !important;
	@include caps-badge;
}

.issues-badge {
	background: var(--color-warning);
	color: white !important;
	@include caps-badge;
}

.type-warning {
	color: var(--color-warning);
	font-weight: 600;
}

.improvement-details {
	margin-top: 1rem;
	padding-top: 1rem;
	border-top: 1px solid var(--color-border);

	h5 {
		margin: 0 0 0.75rem 0;
		color: var(--color-text);
		font-size: 0.9rem;
		font-weight: 600;
	}
}

.issues-list {
	margin-bottom: 1.5rem;
}

.issue-item {
	display: flex;
	align-items: flex-start;
	gap: 0.75rem;
	margin-bottom: 0.5rem;

	&:last-child {
		margin-bottom: 0;
	}
}

.issue-badge {
	padding: 0.25rem 0.5rem;
	border-radius: var(--border-radius-small);
	font-size: 0.75rem;
	font-weight: 600;
	text-transform: uppercase;
	letter-spacing: 0.5px;
	flex-shrink: 0;

	&.issue-type {
		background: var(--color-error);
		color: var(--color-error-text);
	}

	&.issue-constraint {
		background: var(--color-warning);
		color: var(--color-warning-text);
	}

	&.issue-format {
		background: var(--color-info);
		color: var(--color-info-text);
	}

	&.issue-pattern {
		background: var(--color-success);
		color: var(--color-success-text);
	}

	&.issue-behavior {
		background: var(--color-text-lighter);
		color: var(--color-main-text);
	}

	&.issue-enum {
		background: var(--color-primary-element);
		color: var(--color-primary-element-text);
	}
}

.issue-description {
	color: var(--color-text);
	font-size: 0.85rem;
	line-height: 1.3;
}

.suggestions-list {
	display: flex;
	flex-direction: column;
	gap: 1rem;
}

.suggestion-item {
	position: relative;
	padding: 0.75rem;
	background: var(--color-background-hover);
	border-radius: var(--border-radius);
}

/* The edge stops where the corner curve starts: a straight bar, never one that bends into the radius. */
.suggestion-item::before {
	content: '';
	position: absolute;
	inset-inline-start: 0;
	inset-block: var(--border-radius);
	border-inline-start: 3px solid var(--color-primary-element);
	pointer-events: none;
}

.suggestion-field {
	font-size: 0.85rem;
	color: var(--color-text);
	margin-bottom: 0.25rem;
}

.suggestion-change {
	font-size: 0.85rem;
	margin-bottom: 0.5rem;

	.current {
		color: var(--color-error);
		font-weight: 600;
	}

	.recommended {
		color: var(--color-success);
		font-weight: 600;
	}
}

.suggestion-desc {
	font-size: 0.8rem;
	color: var(--color-text-lighter);
	line-height: 1.3;
}

@media (prefers-reduced-motion: reduce) {
	.analysis-status .analysis-summary .stat-box,
	.property-card {
		transition: none;
	}
}
</style>
