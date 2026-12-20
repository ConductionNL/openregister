<script setup>
import { translate as t } from '@nextcloud/l10n'
import { navigationStore, registerStore, schemaStore } from '../../store/store.js'
</script>

<template>
	<CnDialog
		:name="
			schemaStore.schemaPropertyKey
				? t('openregister', 'Edit Property \'{key}\' of \'{title}\'', {
						key: schemaStore.schemaPropertyKey,
						title: schemaStore.schemaItem.title,
					})
				: t('openregister', 'Add Property to \'{title}\'', {
						title: schemaStore.schemaItem?.title,
					})
		"
		size="normal"
		noClose>
		<div v-if="success !== null" class="form-group">
			<NcNoteCard v-if="success" type="success">
				<p>
					{{
						schemaStore.schemaPropertyKey
							? t('openregister', 'Property successfully updated')
							: t('openregister', 'Property successfully added')
					}}
				</p>
			</NcNoteCard>
			<NcNoteCard v-if="!success" type="error">
				<p>
					{{
						schemaStore.schemaPropertyKey
							? t('openregister', 'Property could not be updated')
							: t('openregister', 'Property could not be added')
					}}
				</p>
			</NcNoteCard>
			<NcNoteCard v-if="error" type="error">
				<p>{{ error }}</p>
			</NcNoteCard>
		</div>

		<div v-if="success === null" class="form-group">
			<NcTextField
				v-model="propertyTitle"
				:disabled="loading"
				:label="t('openregister', 'Title*')"
				:error="keyExists()"
				:helperText="
					keyExists()
						? t('openregister', 'This key already exists on this schema')
						: ''
				" />

			<NcTextField
				v-model="properties.description"
				:disabled="loading"
				:label="t('openregister', 'Description')" />

			<NcTextField
				v-model="properties.title"
				:disabled="loading"
				:label="t('openregister', 'Title')" />

			<fieldset class="property-titles" data-testid="property-titles">
				<legend>{{ t('openregister', 'Names per language') }}</legend>
				<div
					v-for="(row, index) in titleRows"
					:key="index"
					class="property-titles__row">
					<NcTextField
						v-model="row.language"
						:disabled="loading"
						:label="t('openregister', 'Language code')" />
					<NcTextField
						v-model="row.name"
						:disabled="loading"
						:label="t('openregister', 'Name')" />
					<NcButton
						variant="tertiary"
						:disabled="loading"
						@click="removeTitleRow(index)">
						{{ t('openregister', 'Remove') }}
					</NcButton>
				</div>
				<NcButton
					variant="secondary"
					:disabled="loading"
					@click="addTitleRow()">
					{{ t('openregister', 'Add a name in another language') }}
				</NcButton>
			</fieldset>

			<fieldset class="property-titles" data-testid="property-error-messages">
				<legend>{{ t('openregister', 'Validation messages') }}</legend>
				<div
					v-for="(row, index) in messageRows"
					:key="index"
					class="property-titles__row"
					data-testid="property-error-message-row">
					<NcSelect
						v-model="row.keyword"
						:options="messageKeywords"
						:inputLabel="t('openregister', 'Rule')"
						:clearable="false"
						:disabled="loading" />
					<NcTextField
						v-model="row.language"
						:disabled="loading"
						:label="t('openregister', 'Language code')" />
					<NcTextField
						v-model="row.message"
						:disabled="loading"
						:label="t('openregister', 'Message')" />
					<NcButton
						variant="tertiary"
						:disabled="loading"
						@click="removeMessageRow(index)">
						{{ t('openregister', 'Remove') }}
					</NcButton>
				</div>
				<NcButton
					variant="secondary"
					:disabled="loading"
					data-testid="property-error-message-add"
					@click="addMessageRow()">
					{{ t('openregister', 'Add a validation message') }}
				</NcButton>
			</fieldset>

			<div class="ASP-selectContainer">
				<NcSelect
					v-bind="typeOptions"
					v-model="properties.type"
					:inputLabel="t('openregister', 'Type')" />

				<NcSelect
					v-bind="propertyFormatOptions"
					v-model="properties.format"
					:inputLabel="t('openregister', 'Format')"
					:disabled="formatDisabled" />
			</div>
			<!-- TYPE : OBJECT -->
			<div
				v-if="properties.type === 'object'"
				class="objectConfigurationContainer">
				<div class="objectConfigurationTitle">
					{{ t('openregister', 'Object configuration:') }}
				</div>
				<SchemaRelationFields
					v-bind="relationFieldProps"
					:relation="properties"
					:queryConfig="properties.objectConfiguration"
					:registerDisabled="loading"
					v-on="relationFieldListeners" />
			</div>

			<!-- File configuration -->
			<div v-if="properties.type === 'file'" class="ASP-selectContainer">
				<NcSelect
					v-bind="fileConfiguration.handling"
					v-model="properties.fileConfiguration.handling"
					:inputLabel="t('openregister', 'File handling')"
					:label="t('openregister', 'File handling')" />
				<NcSelect
					v-model="properties.fileConfiguration.allowedMimeTypes"
					:options="mimeTypes"
					:inputLabel="t('openregister', 'Allowed MIME types')"
					:label="t('openregister', 'Allowed MIME types')"
					multiple />
				<NcTextField
					v-model="properties.fileConfiguration.location"
					:disabled="loading"
					:label="t('openregister', 'File location')" />
				<NcInputField
					v-model="properties.fileConfiguration.maxSize"
					:disabled="loading"
					type="number"
					:label="t('openregister', 'Maximum file size (MB)')" />
			</div>

			<template
				v-if="properties.type !== 'object' && properties.type !== 'file'">
				<NcTextField
					v-model="properties.pattern"
					:disabled="loading"
					:label="t('openregister', 'Pattern (regex)')" />

				<NcTextField
					v-model="properties.behavior"
					:disabled="loading"
					:label="t('openregister', 'Behavior')" />
				<template v-if="properties.type !== 'array'">
					<NcInputField
						v-model="properties.minLength"
						:disabled="loading"
						type="number"
						:label="t('openregister', 'Minimum length')" />

					<NcInputField
						v-model="properties.maxLength"
						:disabled="loading"
						type="number"
						:label="t('openregister', 'Maximum length')" />
				</template>
			</template>

			<!-- TYPE : STRING -->
			<div v-if="properties.type === 'string'">
				<NcDateTimePicker
					v-if="properties.format === 'date'"
					v-model="properties.default"
					type="date"
					:label="t('openregister', 'Default value')"
					:disabled="loading"
					:loading="loading" />

				<NcDateTimePicker
					v-else-if="properties.format === 'time'"
					v-model="properties.default"
					type="time"
					:label="t('openregister', 'Default value')"
					:disabled="loading"
					:loading="loading" />

				<NcDateTimePicker
					v-else-if="properties.format === 'date-time'"
					v-model="properties.default"
					type="datetime"
					:label="t('openregister', 'Default value')"
					:disabled="loading"
					:loading="loading" />

				<NcInputField
					v-else-if="properties.format === 'email'"
					v-model="properties.default"
					type="email"
					:label="t('openregister', 'Default value (Email)')"
					:disabled="loading"
					:loading="loading" />

				<NcInputField
					v-else-if="properties.format === 'idn-email'"
					v-model="properties.default"
					type="email"
					:label="t('openregister', 'Default value (Email)')"
					helperText="email"
					:disabled="loading"
					:loading="loading" />

				<NcTextField
					v-else-if="properties.format === 'regex'"
					v-model="properties.default"
					:label="t('openregister', 'Default value (Regex)')"
					:disabled="loading"
					:loading="loading" />

				<NcInputField
					v-else-if="properties.format === 'password'"
					v-model="properties.default"
					type="password"
					:label="t('openregister', 'Default value (Password)')"
					:disabled="loading"
					:loading="loading" />

				<NcInputField
					v-else-if="properties.format === 'telephone'"
					v-model="properties.default"
					type="tel"
					:label="t('openregister', 'Default value (Phone number)')"
					:disabled="loading"
					:loading="loading" />

				<NcTextField
					v-else
					v-model="properties.default"
					:label="t('openregister', 'Default value')"
					:disabled="loading"
					:loading="loading" />
			</div>

			<!-- TYPE : NUMBER -->
			<NcInputField
				v-else-if="properties.type === 'number'"
				v-model="properties.default"
				:disabled="loading"
				type="number"
				step="any"
				:label="t('openregister', 'Default value')"
				:loading="loading" />
			<!-- TYPE : INTEGER -->
			<NcInputField
				v-else-if="properties.type === 'integer'"
				v-model="properties.default"
				:disabled="loading"
				type="number"
				step="1"
				:label="t('openregister', 'Default value')"
				:loading="loading" />
			<!-- TYPE : OBJECT -->
			<div v-else-if="properties.type === 'object'">
				<NcTextArea
					v-model="properties.default"
					:disabled="loading"
					:label="t('openregister', 'Default value')"
					:loading="loading"
					:error="!verifyJsonValidity(properties.default)"
					:helperText="
						!verifyJsonValidity(properties.default)
							? t('openregister', 'This is not valid JSON')
							: ''
					" />

				<NcCheckboxRadioSwitch
					v-model="properties.cascadeDelete"
					:disabled="loading">
					{{ t('openregister', 'Cascade delete') }}
				</NcCheckboxRadioSwitch>
			</div>

			<!-- TYPE : ARRAY -->
			<NcTextArea
				v-else-if="properties.type === 'array'"
				v-model="properties.default"
				:disabled="loading"
				:label="t('openregister', 'Value list (split on ,)')"
				:loading="loading" />
			<!-- TYPE : BOOLEAN -->
			<NcCheckboxRadioSwitch
				v-else-if="properties.type === 'boolean'"
				v-model="properties.default"
				:disabled="loading"
				:loading="loading">
				{{ t('openregister', 'Default value') }}
			</NcCheckboxRadioSwitch>
			<!-- TYPE : dictionary -->
			<NcTextField
				v-else-if="properties.type === 'dictionary'"
				v-model="properties.default"
				:disabled="loading"
				:label="t('openregister', 'Default value')" />

			<NcInputField
				v-model="properties.order"
				:disabled="loading"
				type="number"
				:label="t('openregister', 'Order')" />

			<NcCheckboxRadioSwitch v-model="properties.required" :disabled="loading">
				{{ t('openregister', 'Required') }}
			</NcCheckboxRadioSwitch>

			<NcCheckboxRadioSwitch
				v-model="properties.immutable"
				:disabled="loading">
				{{ t('openregister', 'Immutable') }}
			</NcCheckboxRadioSwitch>

			<NcCheckboxRadioSwitch
				v-if="properties.type === 'string'"
				v-model="properties.translatable"
				:disabled="loading">
				{{ t('openregister', 'Translatable') }}
			</NcCheckboxRadioSwitch>

			<NcCheckboxRadioSwitch
				v-model="properties.deprecated"
				:disabled="loading">
				{{ t('openregister', 'Deprecated') }}
			</NcCheckboxRadioSwitch>

			<NcCheckboxRadioSwitch v-model="properties.visible" :disabled="loading">
				{{ t('openregister', 'Visible to end users') }}
			</NcCheckboxRadioSwitch>

			<NcCheckboxRadioSwitch
				v-model="properties.hideOnCollection"
				:disabled="loading">
				{{ t('openregister', 'Hide in collection view') }}
			</NcCheckboxRadioSwitch>

			<NcCheckboxRadioSwitch
				v-model="properties.indexed"
				:disabled="loading"
				aria-describedby="indexedHint">
				{{ t('openregister', 'Index for filtering and sorting') }}
			</NcCheckboxRadioSwitch>
			<p id="indexedHint" class="indexSwitchHint">
				{{
					t(
						'openregister',
						'Keeps filtering and sorting on this field fast on a large schema, without making it a facet. The index is built when the table is synchronised, which can briefly hold up writes on MariaDB.',
					)
				}}
			</p>

			<NcCheckboxRadioSwitch
				v-model="properties.searchable"
				:disabled="loading || textSearchIndexAvailable !== true"
				aria-describedby="searchableHint">
				{{ t('openregister', 'Index for text search') }}
			</NcCheckboxRadioSwitch>
			<p id="searchableHint" class="indexSwitchHint">
				{{
					t(
						'openregister',
						"Keeps searching inside this field's value fast. Needs PostgreSQL with the pg_trgm extension; the switch is off on an instance without it.",
					)
				}}
			</p>

			<NcCheckboxRadioSwitch v-model="facetableEnabled" :disabled="loading">
				{{ t('openregister', 'Facetable') }}
			</NcCheckboxRadioSwitch>

			<!-- Faceting configuration (shown when facetable is enabled) -->
			<div v-if="facetableEnabled" class="facetConfigContainer">
				<div class="facetConfigTitle">
					{{ t('openregister', 'Faceting configuration:') }}
				</div>
				<NcCheckboxRadioSwitch
					v-model="facetConfig.aggregated"
					:disabled="loading">
					{{ t('openregister', 'Aggregated across schemas') }}
				</NcCheckboxRadioSwitch>
				<div v-if="!facetConfig.aggregated" class="helper-text">
					{{
						t(
							'openregister',
							'When disabled, this facet will only show values from this schema and will include a schema filter when selected.',
						)
					}}
				</div>
				<NcTextField
					v-model="facetConfig.title"
					:disabled="loading"
					:label="t('openregister', 'Facet title')"
					:placeholder="
						t('openregister', 'Custom display title for this facet')
					" />
				<NcTextField
					v-model="facetConfig.description"
					:disabled="loading"
					:label="t('openregister', 'Facet description')"
					:placeholder="
						t('openregister', 'Description shown as tooltip')
					" />
				<NcInputField
					v-model="facetConfig.order"
					:disabled="loading"
					type="number"
					:label="t('openregister', 'Facet order')" />
				<div class="helper-text">
					{{
						t(
							'openregister',
							'Lower numbers appear first in the filter sidebar. Leave empty for automatic ordering.',
						)
					}}
				</div>

				<!-- Date faceting options (shown for date/datetime properties) -->
				<div v-if="isDateProperty" class="facetDateConfig">
					<div class="facetConfigTitle">
						{{ t('openregister', 'Date faceting:') }}
					</div>
					<NcSelect
						:disabled="loading"
						:modelValue="facetTypeOption"
						:options="facetTypeOptions"
						label="label"
						trackBy="value"
						:inputLabel="t('openregister', 'Facet type')"
						:clearable="false"
						@update:modelValue="updateFacetType" />

					<!-- Histogram options -->
					<div
						v-if="facetType === 'date_histogram'"
						class="facetDateOptions">
						<NcSelect
							:disabled="loading"
							:modelValue="facetIntervalOption"
							:options="facetIntervalOptions"
							label="label"
							trackBy="value"
							:inputLabel="t('openregister', 'Interval')"
							:clearable="false"
							@update:modelValue="
								(opt) => (facetInterval = opt.value)
							" />
						<NcTextField
							v-model="facetFormat"
							:disabled="loading"
							:label="t('openregister', 'Display format')"
							:placeholder="
								t(
									'openregister',
									'Auto (e.g. Y for year, F Y for month)',
								)
							" />
					</div>

					<!-- Date range options -->
					<div v-if="facetType === 'date_range'" class="facetDateOptions">
						<NcCheckboxRadioSwitch
							v-model="facetUseDefaultRanges"
							:disabled="loading">
							{{
								t(
									'openregister',
									'Use default ranges (Last 7/30/90 days, Last year, Older)',
								)
							}}
						</NcCheckboxRadioSwitch>

						<!-- Custom range editor -->
						<div v-if="!facetUseDefaultRanges" class="customRangeEditor">
							<div class="facetConfigTitle">
								{{ t('openregister', 'Custom ranges:') }}
							</div>
							<div
								v-for="(range, index) in facetCustomRanges"
								:key="index"
								class="customRangeRow">
								<NcTextField
									v-model="range.label"
									:disabled="loading"
									:label="t('openregister', 'Label')" />
								<NcTextField
									v-model="range.from"
									:disabled="loading"
									:label="
										t(
											'openregister',
											'From (e.g. -7 days or 2025-01-01)',
										)
									" />
								<NcTextField
									v-model="range.to"
									:disabled="loading"
									:label="
										t(
											'openregister',
											'To (e.g. -1 year or 2025-12-31)',
										)
									" />
								<NcButton
									:disabled="loading"
									variant="tertiary-no-background"
									:aria-label="t('openregister', 'Remove')"
									@click="removeCustomRange(index)">
									<template #icon>
										<Cancel :size="20" />
									</template>
								</NcButton>
							</div>
							<NcButton
								:disabled="loading"
								variant="secondary"
								@click="addCustomRange">
								<template #icon>
									<Plus :size="20" />
								</template>
								{{ t('openregister', 'Add range') }}
							</NcButton>
						</div>
					</div>
				</div>
			</div>

			<!-- Field rights per role (modelling-field-access-editor 2.1, board OrProperty):
			the property's authorization block, enforced by PropertyRbacHandler. -->
			<div class="fieldAccessSection">
				<h5 class="fieldAccessTitle">
					{{ t('openregister', 'Field rights per role') }}
				</h5>
				<CnPropertyAccessEditor
					:modelValue="properties.authorization || null"
					:groups="accessGroups"
					:required="properties.required === true"
					:schemaAuthorization="
						schemaStore.schemaItem?.authorization || null
					"
					:disabled="loading"
					@update:modelValue="setPropertyAuthorization" />
			</div>

			<!-- Computed value (computed-values-by-json-ast). The JSON AST is the
			     engine an administrator authors: it diffs cleanly in a schema
			     history and cannot reach a function nobody reviewed. Twig
			     `computed` stays for schemas authored in code. -->
			<NcCheckboxRadioSwitch
				v-model="calculationEnabled"
				:disabled="loading"
				data-testid="property-calculation-toggle">
				{{ t('openregister', 'Computed value') }}
			</NcCheckboxRadioSwitch>

			<div
				v-if="calculationEnabled"
				class="calculationContainer"
				data-testid="property-calculation">
				<div class="helper-text">
					{{
						t(
							'openregister',
							'The value is derived from the other properties of this object and is written on save. It cannot be edited by hand.',
						)
					}}
				</div>

				<NcSelect
					:disabled="loading"
					:modelValue="calculationTypeOption"
					:options="calculationTypeOptions"
					label="label"
					trackBy="value"
					:inputLabel="t('openregister', 'Result type')"
					:clearable="false"
					data-testid="property-calculation-type"
					@update:modelValue="(opt) => (calculationType = opt.value)" />

				<NcSelect
					:disabled="loading || operatorsLoading"
					:modelValue="null"
					:options="operatorOptions"
					label="label"
					trackBy="value"
					:inputLabel="t('openregister', 'Insert an operator')"
					data-testid="property-calculation-operators"
					@update:modelValue="insertOperator" />

				<NcTextArea
					v-model="calculationExpression"
					:disabled="loading"
					:error="!verifyJsonValidity(calculationExpression)"
					:label="t('openregister', 'Expression (JSON)')"
					:helperText="
						!verifyJsonValidity(calculationExpression)
							? t('openregister', 'This is not valid JSON yet.')
							: ''
					"
					data-testid="property-calculation-expression" />

				<NcTextArea
					v-model="calculationSample"
					:disabled="loading"
					:error="!verifyJsonValidity(calculationSample)"
					:label="t('openregister', 'Sample object (JSON)')"
					data-testid="property-calculation-sample" />

				<NcButton
					:disabled="loading || calculationTrying"
					variant="secondary"
					data-testid="property-calculation-try"
					@click="tryCalculation">
					{{ t('openregister', 'Try it') }}
				</NcButton>

				<div
					v-if="calculationTrialValue !== null"
					class="calculationTrialResult"
					data-testid="property-calculation-result">
					{{ calculationTrialValue }}
				</div>
				<NcNoteCard
					v-if="calculationTrialError"
					type="error"
					data-testid="property-calculation-error">
					{{ calculationTrialError }}
				</NcNoteCard>
				<div
					v-if="calculationDependencies.length"
					class="helper-text"
					data-testid="property-calculation-dependencies">
					{{
						t('openregister', 'Reads: {properties}', {
							properties: calculationDependencies.join(', '),
						})
					}}
				</div>
			</div>

			<NcTextField
				v-model="properties.example"
				:disabled="loading"
				:label="t('openregister', 'Example')" />

			<!-- Code list, hierarchy and lifecycle (code-list-lifecycle-and-hierarchy) -->
			<h5 class="weightNormal">
				{{ t('openregister', 'Code list') }}
			</h5>

			<NcTextField
				v-model="codedConfig.scheme"
				:disabled="loading"
				:label="t('openregister', 'Concept scheme URI')"
				placeholder="https://identifier.overheid.nl/tooi/…" />
			<div class="helper-text">
				{{
					t(
						'openregister',
						'Take the values of this property from a concept scheme instead of a fixed list. Values are then shared, can be retired without breaking older records, and can carry fields of their own.',
					)
				}}
			</div>

			<template v-if="codedConfig.scheme">
				<NcSelect
					:disabled="loading"
					:modelValue="codedStoreOption"
					:options="codedStoreOptions"
					:inputLabel="t('openregister', 'Store the value as')"
					label="label"
					trackBy="value"
					@update:modelValue="
						codedConfig.store = $event?.value || 'uri'
					" />

				<NcTextField
					v-model="codedConfig.branch"
					:disabled="loading"
					:label="t('openregister', 'Branch (concept URI)')"
					:placeholder="
						t('openregister', 'Offer only the values under this one')
					" />

				<NcInputField
					v-model="codedConfig.maxDepth"
					:disabled="loading"
					type="number"
					:label="t('openregister', 'Maximum depth')" />

				<NcCheckboxRadioSwitch
					v-model="codedConfig.leafOnly"
					:disabled="loading">
					{{ t('openregister', 'Accept only the most specific value') }}
				</NcCheckboxRadioSwitch>

				<NcCheckboxRadioSwitch
					v-model="codedConfig.allowDeprecated"
					:disabled="loading">
					{{ t('openregister', 'Still accept withdrawn values') }}
				</NcCheckboxRadioSwitch>

				<NcTextField
					v-model="codedConfig.contextProperty"
					:disabled="loading"
					:label="t('openregister', 'Narrow the list by property')"
					:placeholder="t('openregister', 'case type')" />
				<div class="helper-text">
					{{
						t(
							'openregister',
							'One field can serve many case types: the values offered are narrowed by what this other property holds.',
						)
					}}
				</div>

				<NcTextField
					v-model="codedConfig.scoreProperty"
					:disabled="loading"
					:label="t('openregister', 'Add up the weights into property')"
					:placeholder="t('openregister', 'score')" />

				<div class="codeListTree">
					<NcButton
						:disabled="loading || treeLoading"
						@click="loadConceptTree()">
						<template #icon>
							<NcLoadingIcon v-if="treeLoading" :size="20" />
						</template>
						{{ t('openregister', 'Show the hierarchy') }}
					</NcButton>

					<NcNoteCard v-if="treeError" type="error">
						<p>{{ treeError }}</p>
					</NcNoteCard>

					<ul v-if="flatConceptTree.length" class="codeListTreeList">
						<li
							v-for="node in flatConceptTree"
							:key="node.value"
							:style="{ paddingInlineStart: node.depth * 16 + 'px' }"
							:class="{ codeListRetired: !node.offerable }">
							{{ node.label }}
							<span v-if="!node.offerable" class="codeListBadge">
								{{ t('openregister', 'retired') }}
							</span>
						</li>
					</ul>
					<div v-else-if="treeLoaded && !treeError" class="helper-text">
						{{
							t(
								'openregister',
								'This scheme holds no values yet, or none that this branch reaches.',
							)
						}}
					</div>
				</div>
			</template>

			<!-- Meaning and help text (REQ-CLH-003) -->
			<h5 class="weightNormal">
				{{ t('openregister', 'Meaning and help') }}
			</h5>

			<NcSelect
				:disabled="loading"
				:modelValue="semanticRoleOption"
				:options="semanticRoleOptions"
				:inputLabel="t('openregister', 'This property means')"
				label="label"
				trackBy="value"
				@update:modelValue="semanticRole = $event?.value || ''" />
			<div class="helper-text">
				{{
					t(
						'openregister',
						'Naming which property is the title, the status, the assignee or the term lets one list view render this schema without knowing it. A schema may name each of them once.',
					)
				}}
			</div>

			<NcTextArea
				v-model="helpTextNl"
				:disabled="loading"
				:label="t('openregister', 'Help text (Dutch)')"
				:placeholder="
					t(
						'openregister',
						'What someone filling this field needs to know',
					)
				" />

			<NcTextArea
				v-model="helpTextEn"
				:disabled="loading"
				:label="t('openregister', 'Help text (English)')" />

			<!-- type integer and number only -->
			<div
				v-if="properties.type === 'integer' || properties.type === 'number'">
				<!-- eslint-disable-next-line vue/no-bare-strings-in-template -- a JSON Schema keyword, not prose -->
				<h5 class="weightNormal">type: number</h5>

				<NcInputField
					v-model="properties.minimum"
					:disabled="loading"
					type="number"
					:label="t('openregister', 'Minimum value')" />

				<NcInputField
					v-model="properties.maximum"
					:disabled="loading"
					type="number"
					:label="t('openregister', 'Maximum value')" />

				<NcInputField
					v-model="properties.multipleOf"
					:disabled="loading"
					type="number"
					:label="t('openregister', 'Multiple of')" />

				<NcCheckboxRadioSwitch
					v-model="properties.exclusiveMin"
					:disabled="loading">
					{{ t('openregister', 'Exclusive minimum') }}
				</NcCheckboxRadioSwitch>

				<NcCheckboxRadioSwitch
					v-model="properties.exclusiveMax"
					:disabled="loading">
					{{ t('openregister', 'Exclusive maximum') }}
				</NcCheckboxRadioSwitch>
			</div>

			<!-- type array only -->
			<div v-if="properties.type === 'array'">
				<!-- eslint-disable-next-line vue/no-bare-strings-in-template -- a JSON Schema keyword, not prose -->
				<h5 class="weightNormal">type: array</h5>

				<div class="ASP-selectContainer">
					<NcSelect
						v-bind="itemsTypeOptions"
						v-model="properties.items.type"
						:inputLabel="t('openregister', 'Item type')" />
				</div>

				<!-- type array and sub type object only -->
				<div v-if="properties.items.type === 'object'">
					<div class="objectConfigurationTitle">
						{{ t('openregister', 'Array object configuration:') }}
					</div>
					<SchemaRelationFields
						v-bind="relationFieldProps"
						:relation="properties.items"
						:queryConfig="properties.items.objectConfiguration"
						:registerDisabled="loading || !properties.items.register"
						v-on="relationFieldListeners" />
					<NcCheckboxRadioSwitch
						v-model="properties.items.cascadeDelete"
						:disabled="loading">
						{{ t('openregister', 'Cascade delete') }}
					</NcCheckboxRadioSwitch>
				</div>

				<NcInputField
					v-model="properties.minItems"
					:disabled="loading"
					type="number"
					:label="t('openregister', 'Minimum number of items')" />

				<NcInputField
					v-model="properties.maxItems"
					:disabled="loading"
					type="number"
					:label="t('openregister', 'Maximum number of items')" />
			</div>

			<!-- type oneOf only -->
			<div v-if="properties.type === 'oneOf'">
				<!-- eslint-disable-next-line vue/no-bare-strings-in-template -- a JSON Schema keyword, not prose -->
				<h5 class="weightNormal">type: oneOf</h5>

				<div
					v-for="(oneOfItem, index) in properties.oneOf"
					:key="index"
					class="ASP-oneOfItem">
					<h6>
						{{
							t('openregister', 'oneOf entry {number}', {
								number: index + 1,
							})
						}}
					</h6>

					<div class="ASP-selectContainer">
						<NcSelect
							v-bind="itemsTypeOptions"
							v-model="oneOfItem.type"
							:inputLabel="t('openregister', 'Type')" />
					</div>

					<div class="ASP-selectContainer">
						<NcSelect
							v-bind="formatOptions"
							v-model="oneOfItem.format"
							:inputLabel="t('openregister', 'Format')" />
					</div>

					<NcButton variant="danger" @click="removeOneOfEntry(index)">
						{{ t('openregister', 'Remove oneOf entry') }}
					</NcButton>
				</div>

				<NcButton variant="primary" @click="addOneOfEntry">
					{{ t('openregister', 'Add oneOf entry') }}
				</NcButton>
			</div>
		</div>

		<template #actions>
			<CloseCancelButton
				:label="
					success !== null
						? t('openregister', 'Close')
						: t('openregister', 'Cancel')
				"
				@click="closeModal" />

			<NcButton
				v-if="success === null"
				:disabled="
					!propertyTitle || !properties.type || loading || keyExists()
				"
				variant="primary"
				@click="addSchemaProperty()">
				<template #icon>
					<span>
						<NcLoadingIcon v-if="loading" :size="20" />
						<ContentSaveOutline
							v-if="!loading && schemaStore.schemaPropertyKey"
							:size="20" />
						<Plus
							v-if="!loading && !schemaStore.schemaPropertyKey"
							:size="20" />
					</span>
				</template>
				{{
					schemaStore.schemaPropertyKey
						? t('openregister', 'Save')
						: t('openregister', 'Add')
				}}
			</NcButton>
		</template>
	</CnDialog>
</template>

<script>
import { CnDialog, CnPropertyAccessEditor } from '@conduction/nextcloud-vue'
import axios from '@nextcloud/axios'
import { generateUrl } from '@nextcloud/router'
import {
	NcButton,
	NcCheckboxRadioSwitch,
	NcDateTimePicker,
	NcInputField,
	NcLoadingIcon,
	NcNoteCard,
	NcSelect,
	NcTextArea,
	NcTextField,
} from '@nextcloud/vue'
// icons
import Cancel from 'vue-material-design-icons/Cancel.vue'
import ContentSaveOutline from 'vue-material-design-icons/ContentSaveOutline.vue'
import Plus from 'vue-material-design-icons/Plus.vue'
import CloseCancelButton from '../../components/shared/CloseCancelButton.vue'
import SchemaRelationFields from './SchemaRelationFields.vue'
import { ensureRegisterAndSchemaLists } from '../../composables/registerSchemaLists.js'
import { fetchGroupIds, groupOptions } from '../../services/nextcloudGroups.js'
import { fetchSchemaIndexes } from '../../services/schemaIndexes.js'
import {
	codedStoreOptions as codedStoreChoices,
	emptyCodedConfig,
	emptyFacetConfig,
	emptyPropertyDefinition,
	formatSelect,
	hasFormatChoice,
	itemsTypeSelect,
	propertyTypeSelect,
	semanticRoleOptions as semanticRoleChoices,
} from './schemaPropertyForm.js'

/**
 * The numeric JSON Schema keywords the form edits as text.
 *
 * @type {Array<string>}
 */
const NUMBER_KEYWORDS = [
	'order',
	'minLength',
	'maxLength',
	'minimum',
	'maximum',
	'multipleOf',
	'minItems',
	'maxItems',
]

/**
 * The form's title, coded-value and semantic-role fields, with their options.
 *
 * @return {object} Fresh state
 */
function codedAndRoleState() {
	return {
		propertyTitle: '',
		codedConfig: emptyCodedConfig(),
		codedStoreOptions: codedStoreChoices(),
		semanticRole: '',
		semanticRoleOptions: semanticRoleChoices(),
	}
}

/**
 * The help texts and the concept tree a coded value picks from.
 *
 * @return {object} Fresh state
 */
function helpAndTreeState() {
	return {
		helpTextNl: '',
		helpTextEn: '',
		conceptTree: [],
		treeLoading: false,
		treeLoaded: false,
		treeError: '',
	}
}

/**
 * Whether this instance can build a text-search index: null until known.
 *
 * @return {object} Fresh state
 */
function indexState() {
	return {
		textSearchIndexAvailable: null,
	}
}

/**
 * Whether and how the property is offered as a search facet.
 *
 * @return {object} Fresh state
 */
function facetState() {
	return {
		facetableEnabled: true,
		facetConfig: emptyFacetConfig(),
		facetType: '',
		facetInterval: 'month',
		facetFormat: '',
		facetUseDefaultRanges: true,
		facetCustomRanges: [],
	}
}

/**
 * The computed value, authored in the JSON AST (computed-values-by-json-ast),
 * its trial run and the operator catalogue it is written with.
 *
 * @return {object} Fresh state
 */
function calculationState() {
	return {
		calculationEnabled: false,
		calculationType: 'string',
		calculationExpression: '',
		calculationSample: '{}',
		calculationTrying: false,
		calculationTrialValue: null,
		calculationTrialError: '',
		calculationDependencies: [],
		operatorCatalogue: [],
		operatorsLoading: false,
	}
}

/**
 * The property definition being edited and the type, item-type and format
 * choices.
 *
 * @return {object} Fresh state
 */
function propertyTypeState() {
	return {
		properties: emptyPropertyDefinition(),
		typeOptions: propertyTypeSelect(),
		itemsTypeOptions: itemsTypeSelect(),
		formatOptions: formatSelect(),
	}
}

/**
 * The property's names per language, one editable row each.
 *
 * @return {object} The rows
 */
function titlesState() {
	return {
		titleRows: [],
	}
}

/**
 * The validation keywords a declared message may answer; the server's
 * `ErrorMessagesDeclaration::KEYWORDS`.
 */
const MESSAGE_KEYWORDS = [
	'required',
	'type',
	'enum',
	'const',
	'pattern',
	'format',
	'minimum',
	'maximum',
	'exclusiveMinimum',
	'exclusiveMaximum',
	'multipleOf',
	'minLength',
	'maxLength',
	'minItems',
	'maxItems',
	'uniqueItems',
]

/**
 * The property's own validation messages, one editable row per keyword and language.
 *
 * @return {object} The rows
 */
function messagesState() {
	return {
		messageRows: [],
	}
}

/**
 * The save request's progress and outcome, and the register and schema
 * picked for a relation.
 *
 * @return {object} Fresh state
 */
function requestState() {
	return {
		loading: false,
		success: null,
		error: false,
		closeModalTimeout: null,
		registerLoading: false,
		schemaLoading: false,
		selectedRegister: null,
		selectedSchema: null,
		accessGroups: [],
	}
}

export default {
	name: 'EditSchemaProperty',
	components: {
		CnDialog,
		NcTextField,
		NcSelect,
		NcCheckboxRadioSwitch,
		NcInputField,
		NcButton,
		NcNoteCard,
		NcLoadingIcon,
		NcDateTimePicker,
		NcTextArea,
		SchemaRelationFields,
		CnPropertyAccessEditor,
	},

	data() {
		return {
			...codedAndRoleState(),
			...helpAndTreeState(),
			...facetState(),
			...indexState(),
			...calculationState(),
			...propertyTypeState(),
			...requestState(),
			...titlesState(),
			...messagesState(),
		}
	},

	computed: {
		/**
		 * The validation keywords a message row may pick.
		 *
		 * @spec openspec/specs/schema-validation-messages/spec.md#requirement-a-property-may-declare-its-own-validation-messages
		 * @return {Array<string>}
		 */
		messageKeywords() {
			return MESSAGE_KEYWORDS
		},

		/**
		 * The format choices of the edited property: geometry formats for an
		 * object, string formats otherwise.
		 *
		 * @spec openspec/specs/geo-metadata-kaart/spec.md#requirement-req-geomap-001-a-geometry-is-validated-on-save
		 * @return {object}
		 */
		propertyFormatOptions() {
			return formatSelect(this.properties.type)
		},

		/**
		 * Whether the edited property's type has no format to choose.
		 *
		 * @spec openspec/specs/geo-metadata-kaart/spec.md#requirement-req-geomap-001-a-geometry-is-validated-on-save
		 * @return {boolean}
		 */
		formatDisabled() {
			return !hasFormatChoice(this.properties.type)
		},

		/**
		 * The selected storage form of a coded value.
		 *
		 * @spec exclude UI display helper — resolves the selected storage-form option.
		 */
		codedStoreOption() {
			return (
				this.codedStoreOptions.find(
					(opt) => opt.value === this.codedConfig.store,
				) || this.codedStoreOptions[0]
			)
		},

		/**
		 * The result types a calculation may declare.
		 *
		 * @return {Array<object>} The select options.
		 * @spec exclude UI display helper — static list of calculation result types.
		 */
		calculationTypeOptions() {
			return [
				{ value: 'string', label: t('openregister', 'Text') },
				{ value: 'integer', label: t('openregister', 'Whole number') },
				{ value: 'number', label: t('openregister', 'Number') },
				{ value: 'boolean', label: t('openregister', 'Yes or no') },
				{ value: 'date', label: t('openregister', 'Date') },
			]
		},

		/**
		 * The currently selected result type, as a select option.
		 *
		 * @return {object|null} The matching option.
		 * @spec exclude UI display helper — maps the stored value onto its select option.
		 */
		calculationTypeOption() {
			return (
				this.calculationTypeOptions.find(
					(option) => option.value === this.calculationType,
				) || null
			)
		},

		/**
		 * The selected semantic role.
		 *
		 * @spec exclude UI display helper — resolves the selected semantic-role option.
		 */
		semanticRoleOption() {
			return (
				this.semanticRoleOptions.find(
					(opt) => opt.value === this.semanticRole,
				) || this.semanticRoleOptions[0]
			)
		},

		/**
		 * The concept tree flattened to indented rows for rendering.
		 *
		 * A retired value is kept in the list and marked, not dropped. Someone
		 * choosing a branch needs to see that a value exists and is retired;
		 * hiding it makes the tree look like it never held that term.
		 *
		 * @spec openspec/specs/skos-concept-registers/spec.md
		 */
		flatConceptTree() {
			const rows = []
			const walk = (nodes, depth) => {
				;(nodes || []).forEach((node) => {
					rows.push({
						value: node.value,
						label: node.label,
						offerable: node.offerable !== false,
						depth,
					})
					walk(node.children, depth + 1)
				})
			}
			walk(this.conceptTree, 0)
			return rows
		},

		/**
		 * The operator picker, generated from the published catalogue.
		 *
		 * Never a hand-written list: the catalogue is read from the engine, so
		 * an operator the evaluator gains appears here without an edit.
		 *
		 * @return {Array<object>} The select options.
		 * @spec openspec/specs/computed-fields/spec.md
		 */
		operatorOptions() {
			return this.operatorCatalogue.map((operator) => ({
				value: operator.op,
				label: `${operator.op} (${operator.category}): ${operator.description}`,
			}))
		},

		/**
		 * @spec exclude UI state helper — reports whether the property is a date/date-time type.
		 */
		isDateProperty() {
			return (
				this.properties.type === 'string'
				&& (this.properties.format === 'date'
					|| this.properties.format === 'date-time')
			)
		},

		/**
		 * @spec exclude UI display helper — static facet-type select options.
		 */
		facetTypeOptions() {
			return [
				{
					value: 'date_histogram',
					label: t('openregister', 'Date histogram (group by interval)'),
				},
				{
					value: 'date_range',
					label: t('openregister', 'Date range (predefined ranges)'),
				},
				{ value: 'terms', label: t('openregister', 'Terms (exact values)') },
			]
		},

		/**
		 * @spec exclude UI display helper — resolves the selected facet-type option.
		 */
		facetTypeOption() {
			return (
				this.facetTypeOptions.find((opt) => opt.value === this.facetType)
				|| this.facetTypeOptions[0]
			)
		},

		/**
		 * @spec exclude UI display helper — static facet-interval select options.
		 */
		facetIntervalOptions() {
			return [
				{ value: 'day', label: t('openregister', 'Day') },
				{ value: 'week', label: t('openregister', 'Week') },
				{ value: 'month', label: t('openregister', 'Month') },
				{ value: 'quarter', label: t('openregister', 'Quarter') },
				{ value: 'year', label: t('openregister', 'Year') },
			]
		},

		/**
		 * @spec exclude UI display helper — resolves the selected facet-interval option.
		 */
		facetIntervalOption() {
			return (
				this.facetIntervalOptions.find(
					(opt) => opt.value === this.facetInterval,
				) || this.facetIntervalOptions[2]
			)
		},

		/**
		 * @spec exclude UI display helper — static object-handling select configuration.
		 */
		objectConfiguration() {
			return {
				handling: {
					inputLabel: 'Object Handling',
					multiple: false,
					options: [
						{
							value: 'nested-object',
							label: t('openregister', 'Nested object'),
							description: t(
								'openregister',
								'Store the data inside the parent object',
							),
						},
						{
							value: 'nested-schema',
							label: t('openregister', 'Nested schema'),
							description: t(
								'openregister',
								'Store as a separate object, shown inside the parent in responses',
							),
						},
						{
							value: 'related-schema',
							label: t('openregister', 'Related schema'),
							description: t(
								'openregister',
								'Store as a separate object, linked by its ID',
							),
						},
						{
							value: 'uri',
							label: t('openregister', 'URI reference'),
							description: t(
								'openregister',
								'Link to an external object by its URI',
							),
						},
					],

					reduce: (option) => option.value,
					label: 'label',
					getOptionLabel: (option) => option.label || option.value || '',
				},
			}
		},

		/**
		 * @spec exclude UI display helper — maps available schemas to select options.
		 */
		availableSchemas() {
			return schemaStore.schemaList.map((schema) => ({
				id: schema.id,
				label: schema.title || schema.name || schema.id,
			}))
		},

		/**
		 * @spec exclude UI display helper — maps available registers to select options.
		 */
		/**
		 * The props both SchemaRelationFields blocks share.
		 *
		 * @return {object} The props.
		 */
		relationFieldProps() {
			return {
				handlingConfig: this.properties.objectConfiguration,
				handlingOptions: this.objectConfiguration.handling,
				loading: this.loading,
				registers: this.availableRegisters,
				schemas: this.availableSchemas,
				inversedByOptions: this.inversedByOptions,
			}
		},

		/**
		 * The listeners both SchemaRelationFields blocks share.
		 *
		 * @return {object} The listeners.
		 */
		relationFieldListeners() {
			return {
				set: this.setField,
				registerChange: this.handleRegisterChange,
				schemaChange: this.handleSchemaChange,
				inversedByChange: this.handleInversedByChange,
			}
		},

		availableRegisters() {
			return registerStore.registerList.map((register) => ({
				id: register.id,
				label: register.title || register.name || register.id,
			}))
		},

		/**
		 * @spec exclude UI display helper — static list of selectable MIME types.
		 */
		mimeTypes() {
			// The upload check enforces this list (fileConfiguration.allowedMimeTypes).
			return [
				'application/pdf',
				'image/jpeg',
				'image/png',
				'image/gif',
				'image/webp',
				'text/plain',
				'text/csv',
				'application/msword',
				'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
				'application/vnd.ms-excel',
				'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
				'application/vnd.oasis.opendocument.text',
				'application/vnd.oasis.opendocument.spreadsheet',
				'application/zip',
				'application/json',
				'application/xml',
			]
		},

		/**
		 * @spec exclude UI display helper — static file-handling select configuration.
		 */
		fileConfiguration() {
			return {
				handling: {
					inputLabel: 'File Configuration',
					multiple: false,
					options: ['ignore', 'transform'],
				},
			}
		},

		/**
		 * @spec exclude UI display helper — builds inversedBy property options from the selected schema.
		 */
		// Dynamic inversedBy options based on selected schema
		inversedByOptions() {
			const schema =
				this.selectedSchema
				|| this.getSchemaFromRef(this.properties.$ref)
				|| this.getSchemaFromRef(this.properties.items.$ref)
			if (!schema || !schema.properties) {
				return {
					inputLabel: 'Select Property',
					multiple: false,
					options: [],
					disabled: true,
				}
			}

			const properties = Object.keys(schema.properties).map((key) => ({
				value: key,
				label: schema.properties[key].title || key,
				title:
					schema.properties[key].description
					|| schema.properties[key].title
					|| key,
			}))

			return {
				inputLabel: 'Select Property',
				multiple: false,
				options: properties,
				reduce: (option) => option.value,
				label: 'label',
				getOptionLabel: (option) => option.label || option.value || '',
				disabled: !schema,
			}
		},
	},

	watch: {
		schemaProperty: {
			deep: true,
			/**
			 * @param {object} newVal
			 * @param {object} oldVal
			 * @spec exclude UI watcher — resets type-specific form fields when the property type changes.
			 */
			handler(newVal, oldVal) {
				if (newVal.type !== oldVal.type) {
					// switch types between boolean and non boolean, as boolean type expects a boolean, but others expect a string
					if (newVal.type === 'boolean') this.properties.default = false
					if (newVal.type !== 'boolean' && oldVal.type === 'boolean')
						this.properties.default = ''

					// when number and integer are not selected anymore, set number and integer specific properties to 0
					if (newVal.type !== 'number' && newVal.type === 'integer')
						this.properties.minimum = 0
					if (newVal.type !== 'number' && newVal.type === 'integer')
						this.properties.maximum = 0
					if (newVal.type !== 'number' && newVal.type === 'integer')
						this.properties.multipleOf = 0
					if (newVal.type !== 'number' && newVal.type === 'integer')
						this.properties.exclusiveMin = 0
					if (newVal.type !== 'number' && newVal.type === 'integer')
						this.properties.exclusiveMax = 0

					// when array is not selected anymore, set array specific properties to 0
					if (newVal.type !== 'array') this.properties.minItems = 0
					if (newVal.type !== 'array') this.properties.maxItems = 0
				}
			},
		},
	},

	/**
	 * @spec exclude Vue lifecycle hook — hydrates the property form and loads registers/schemas.
	 */
	mounted() {
		this.initializeSchemaItem()
		this.loadRegistersAndSchemas()
		this.loadOperatorCatalogue()
		this.loadTextSearchIndexAvailability()
		this.loadAccessGroups()
	},

	methods: {
		/**
		 * Load the Nextcloud groups the field access editor offers. Without
		 * them the editor still shows Everyone and Signed-in users.
		 *
		 * @spec openspec/changes/archive/2026-12-05-modelling-field-access-editor/tasks.md#task-2.1
		 * @return {Promise<void>}
		 */
		async loadAccessGroups() {
			try {
				const ids = await fetchGroupIds()
				this.accessGroups = ids ? groupOptions(ids) : []
			} catch {
				this.accessGroups = []
			}
		},

		/**
		 * Keep the editor's authorization block on the property, or drop the
		 * key when the editor names nothing.
		 *
		 * @spec openspec/changes/archive/2026-12-05-modelling-field-access-editor/tasks.md#task-2.1
		 * @param {object|null} block The property's new authorization block
		 * @return {void}
		 */
		setPropertyAuthorization(block) {
			if (block) {
				this.properties.authorization = block
				return
			}
			delete this.properties.authorization
		},

		/**
		 * Ask the schema's index list whether this instance can build a
		 * text-search index. A schema that is not saved yet has no list, and a
		 * failed read leaves the switch off rather than offering an index that
		 * may never be built.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-the-property-editor-offers-both-index-kinds
		 */
		async loadTextSearchIndexAvailability() {
			const schemaId = schemaStore.schemaItem?.id
			if (!schemaId) {
				this.textSearchIndexAvailable = null
				return
			}
			try {
				const { textSearchIndex } = await fetchSchemaIndexes(schemaId)
				this.textSearchIndexAvailable = textSearchIndex
			} catch {
				this.textSearchIndexAvailable = false
			}
		},

		/**
		 * Read the published operator catalogue and build the picker from it.
		 *
		 * @return {Promise<void>} Resolves once the catalogue is loaded or the read failed.
		 * @spec openspec/specs/computed-fields/spec.md
		 */
		async loadOperatorCatalogue() {
			this.operatorsLoading = true
			try {
				const response = await axios.get(
					generateUrl(
						'/apps/openregister/api/v1/schemas/calculation-operators',
					),
				)
				this.operatorCatalogue = response.data?.operators || []
			} catch {
				// A picker nobody can fill is a worse answer than an empty one:
				// the expression box still takes a hand-written AST.
				this.operatorCatalogue = []
			} finally {
				this.operatorsLoading = false
			}
		},

		/**
		 * Append an operator skeleton to the expression being written.
		 *
		 * @param {object|null} option The chosen operator option.
		 * @return {void}
		 * @spec openspec/specs/computed-fields/spec.md
		 */
		insertOperator(option) {
			if (!option || !option.value) return
			const skeleton = JSON.stringify({ [option.value]: [] })
			this.calculationExpression = this.calculationExpression
				? `${this.calculationExpression}\n${skeleton}`
				: skeleton
		},

		/**
		 * Evaluate the expression against the sample payload, without saving.
		 *
		 * @return {Promise<void>} Resolves once the trial answered.
		 * @spec openspec/specs/computed-fields/spec.md
		 */
		async tryCalculation() {
			this.calculationTrying = true
			this.calculationTrialValue = null
			this.calculationTrialError = ''

			let expression
			let sample
			try {
				expression = JSON.parse(this.calculationExpression || 'null')
				sample = JSON.parse(this.calculationSample || '{}')
			} catch {
				this.calculationTrialError = t(
					'openregister',
					'The expression or the sample is not valid JSON.',
				)
				this.calculationTrying = false
				return
			}

			try {
				const response = await axios.post(
					generateUrl(
						'/apps/openregister/api/v1/schemas/calculation-evaluate',
					),
					{
						calculation: { type: this.calculationType, expression },
						object: sample,
					},
				)
				this.calculationTrialValue = String(response.data?.value ?? '')
				this.calculationDependencies = response.data?.dependencies || []
			} catch (error) {
				const body = error?.response?.data
				this.calculationTrialError =
					body?.error?.message
					|| body?.error
					|| t('openregister', 'The expression could not be evaluated.')
				this.calculationDependencies = body?.dependencies || []
			} finally {
				this.calculationTrying = false
			}
		},

		/**
		 * The declaration to store on the property, or null when there is none.
		 *
		 * @return {object|null} The `calculation` key's value.
		 * @spec openspec/specs/computed-fields/spec.md
		 */
		buildCalculationValue() {
			if (!this.calculationEnabled || !this.calculationExpression) return null
			try {
				return {
					type: this.calculationType,
					expression: JSON.parse(this.calculationExpression),
				}
			} catch {
				return null
			}
		},

		/**
		 * @spec exclude Form-field binding — appends a blank oneOf entry.
		 */
		addOneOfEntry() {
			// Push a new default object into the oneOf array
			this.properties.oneOf.push({ type: '', format: '' })
		},

		/**
		 * @param {number} index
		 * @spec exclude Form-field binding — removes a oneOf entry by index.
		 */
		removeOneOfEntry(index) {
			// Remove the entry at the specified index
			this.properties.oneOf.splice(index, 1)
		},

		/**
		 * @param {object} option
		 * @spec exclude Form-field binding — sets the active facet type.
		 */
		updateFacetType(option) {
			this.facetType = option.value
		},

		/**
		 * @spec exclude Form-field binding — appends a blank custom facet range.
		 */
		addCustomRange() {
			this.facetCustomRanges.push({ label: '', from: '', to: '' })
		},

		/**
		 * @param {number} index
		 * @spec exclude Form-field binding — removes a custom facet range by index.
		 */
		removeCustomRange(index) {
			this.facetCustomRanges.splice(index, 1)
		},

		/**
		 * Load an existing property's values into the property form when it opens.
		 *
		 * @spec openspec/specs/entity-management-modals/spec.md#requirement-a-schemas-fields-are-built-in-a-form-req-msr-004
		 */
		initializeSchemaItem() {
			if (!schemaStore.schemaPropertyKey) return
			const schemaProperty =
				schemaStore.schemaItem.properties[schemaStore.schemaPropertyKey]

			this.hydrateCalculationState(schemaProperty.calculation)
			this.hydrateFacetState(schemaProperty.facetable)

			this.propertyTitle = schemaStore.schemaPropertyKey
			this.hydrateCodeListState(schemaProperty)
			this.properties = this.mergedPropertyDefinition(schemaProperty)
			this.hydrateTitleRows(schemaProperty.titles)
			this.hydrateMessageRows(schemaProperty['x-error-messages'])
		},

		/**
		 * Load the stored validation messages into editable rows: one row per
		 * keyword and language, and one row without a language for a message
		 * that is a single string.
		 *
		 * @param {object|undefined} messages The stored `x-error-messages`
		 * @spec openspec/specs/schema-validation-messages/spec.md#requirement-a-property-may-declare-its-own-validation-messages
		 */
		hydrateMessageRows(messages) {
			this.messageRows = []
			if (
				!messages
				|| typeof messages !== 'object'
				|| Array.isArray(messages)
			) {
				return
			}
			for (const [keyword, message] of Object.entries(messages)) {
				if (typeof message === 'string') {
					this.messageRows.push({ keyword, language: '', message })
					continue
				}
				if (
					message
					&& typeof message === 'object'
					&& !Array.isArray(message)
				) {
					for (const [language, text] of Object.entries(message)) {
						this.messageRows.push({
							keyword,
							language,
							message: typeof text === 'string' ? text : '',
						})
					}
				}
			}
		},

		/**
		 * Add an empty validation message row.
		 *
		 * @spec openspec/specs/schema-validation-messages/spec.md#requirement-a-property-may-declare-its-own-validation-messages
		 */
		addMessageRow() {
			this.messageRows.push({
				keyword: 'pattern',
				language: 'nl',
				message: '',
			})
		},

		/**
		 * Remove one validation message row.
		 *
		 * @param {number} index The row
		 * @spec openspec/specs/schema-validation-messages/spec.md#requirement-a-property-may-declare-its-own-validation-messages
		 */
		removeMessageRow(index) {
			this.messageRows.splice(index, 1)
		},

		/**
		 * The rows as the property's `x-error-messages`: a keyword whose rows
		 * name languages gets a map from language to message, a keyword with
		 * only a row without a language gets that message as a single string.
		 * Rows without a keyword or a message are left out, and the key is
		 * removed when no message is left.
		 *
		 * @spec openspec/specs/schema-validation-messages/spec.md#requirement-a-property-may-declare-its-own-validation-messages
		 */
		applyMessageRows() {
			const byKeyword = {}
			for (const row of this.messageRows) {
				const keyword = typeof row.keyword === 'string' ? row.keyword : ''
				const message = (row.message || '').trim()
				if (keyword === '' || message === '') {
					continue
				}
				byKeyword[keyword] ??= { languages: {}, plain: null }
				const language = (row.language || '').trim()
				if (language === '') {
					byKeyword[keyword].plain = message
				} else {
					byKeyword[keyword].languages[language] = message
				}
			}
			const messages = {}
			for (const [keyword, { languages, plain }] of Object.entries(
				byKeyword,
			)) {
				messages[keyword] =
					Object.keys(languages).length > 0 ? languages : plain
			}
			if (Object.keys(messages).length === 0) {
				delete this.properties['x-error-messages']
				return
			}
			this.properties['x-error-messages'] = messages
		},

		/**
		 * Load the stored names per language into editable rows.
		 *
		 * @param {object|undefined} titles The stored `titles`, language code to name
		 * @spec openspec/specs/schema-property-exploration/spec.md#requirement-a-property-can-carry-its-name-in-several-languages
		 */
		hydrateTitleRows(titles) {
			if (!titles || typeof titles !== 'object' || Array.isArray(titles)) {
				this.titleRows = []
				return
			}
			this.titleRows = Object.entries(titles).map(([language, name]) => ({
				language,
				name: typeof name === 'string' ? name : '',
			}))
		},

		/**
		 * Add an empty row for a name in another language.
		 *
		 * @spec openspec/specs/schema-property-exploration/spec.md#requirement-a-property-can-carry-its-name-in-several-languages
		 */
		addTitleRow() {
			this.titleRows.push({ language: '', name: '' })
		},

		/**
		 * Remove one name-per-language row.
		 *
		 * @param {number} index The row
		 * @spec openspec/specs/schema-property-exploration/spec.md#requirement-a-property-can-carry-its-name-in-several-languages
		 */
		removeTitleRow(index) {
			this.titleRows.splice(index, 1)
		},

		/**
		 * The rows as the property's `titles`: trimmed, without rows that miss a
		 * language or a name, and without the key at all when none is left, so
		 * clearing every name removes `titles` from the property.
		 *
		 * @spec openspec/specs/schema-property-exploration/spec.md#requirement-a-property-can-carry-its-name-in-several-languages
		 */
		applyTitleRows() {
			const titles = {}
			for (const row of this.titleRows) {
				const language = (row.language || '').trim()
				const name = (row.name || '').trim()
				if (language !== '' && name !== '') {
					titles[language] = name
				}
			}
			if (Object.keys(titles).length === 0) {
				delete this.properties.titles
				return
			}
			this.properties.titles = titles
		},

		/**
		 * Hydrate the computed-value form from the stored declaration.
		 *
		 * @param {object|undefined} calculation The stored calculation
		 * @spec exclude Modal hydration plumbing — loads the stored calculation into the form.
		 */
		hydrateCalculationState(calculation) {
			if (!calculation || typeof calculation !== 'object') return
			this.calculationEnabled = true
			this.calculationType = calculation.type || 'string'
			this.calculationExpression = JSON.stringify(
				calculation.expression ?? null,
				null,
				2,
			)
		},

		/**
		 * Initialize the facet form from the stored facetable value.
		 *
		 * @param {boolean|object|undefined} facetableValue The stored facetable value
		 * @spec exclude Modal hydration plumbing — loads the stored facet settings into the form.
		 */
		hydrateFacetState(facetableValue) {
			if (facetableValue === true) {
				this.facetableEnabled = true
				this.facetConfig = emptyFacetConfig()
			} else if (facetableValue && typeof facetableValue === 'object') {
				this.facetableEnabled = true
				this.facetConfig = {
					aggregated: facetableValue.aggregated !== false,
					title: facetableValue.title || '',
					description: facetableValue.description || '',
					order:
						facetableValue.order !== null
						&& facetableValue.order !== undefined
							? String(facetableValue.order)
							: '',
				}
				// Initialize date faceting options from config
				if (facetableValue.type) {
					this.facetType = facetableValue.type
				}
				if (facetableValue.options) {
					this.hydrateFacetOptions(facetableValue.options)
				}
			} else {
				this.facetableEnabled = false
				this.facetConfig = emptyFacetConfig()
			}
		},

		/**
		 * @param {object} options The stored date faceting options
		 * @spec exclude Modal hydration plumbing — loads the stored date facet options into the form.
		 */
		hydrateFacetOptions(options) {
			this.facetInterval = options.interval || 'month'
			this.facetFormat = options.format || ''
			this.facetUseDefaultRanges = options.useDefaultRanges !== false
			if (Array.isArray(options.ranges)) {
				this.facetCustomRanges = options.ranges.map((r) => ({
					label: r.label || '',
					from: r.from || '',
					to: r.to || '',
				}))
			}
		},

		/**
		 * The form's property definition with the stored property laid over it.
		 *
		 * @param {object} schemaProperty The stored property
		 * @return {object}
		 * @spec exclude Modal hydration plumbing — merges the stored property over the form defaults.
		 */
		mergedPropertyDefinition(schemaProperty) {
			const objectConfiguration = schemaProperty.objectConfiguration
			const items = schemaProperty.items
			const itemsObjectConfiguration = items && items.objectConfiguration
			return {
				...this.properties, // Preserve default structure
				...schemaProperty, // Override with existing values
				order: schemaProperty.order ?? 0,
				minLength: schemaProperty.minLength ?? 0,
				maxLength: schemaProperty.maxLength ?? 0,
				minimum: schemaProperty.minimum ?? 0,
				maximum: schemaProperty.maximum ?? 0,
				multipleOf: schemaProperty.multipleOf ?? 0,
				minItems: schemaProperty.minItems ?? 0,
				maxItems: schemaProperty.maxItems ?? 0,
				oneOf: schemaProperty.oneOf ?? [],
				// Preserve nested configurations with existing values or defaults
				objectConfiguration: {
					...this.properties.objectConfiguration,
					...(objectConfiguration || {}),
					queryParams:
						objectConfiguration && objectConfiguration.queryParams
							? objectConfiguration.queryParams
							: '',
				},

				fileConfiguration: {
					...this.properties.fileConfiguration,
					...(schemaProperty.fileConfiguration || {}),
				},

				// Ensure items configuration is properly loaded
				items: {
					...this.properties.items,
					...(items || {}),
					objectConfiguration: {
						...this.properties.items.objectConfiguration,
						...(itemsObjectConfiguration || {}),

						queryParams:
							itemsObjectConfiguration
							&& itemsObjectConfiguration.queryParams
								? itemsObjectConfiguration.queryParams
								: '',
					},
				},
			}
		},

		/**
		 * check if the title already exists on properties as a key.
		 * returns true if it exists, false if it doesn't.
		 *
		 * When dealing with a key which is the same key as you are editing return false
		 *
		 * @spec exclude UI validation helper — checks for a duplicate property key.
		 */
		keyExists() {
			if (this.propertyTitle === schemaStore.schemaPropertyKey) return false
			return Object.keys(schemaStore.schemaItem.properties).includes(
				this.propertyTitle,
			)
		},

		/**
		 * @spec exclude Modal close plumbing — clears modal and property-key state.
		 */
		closeModal() {
			navigationStore.setModal(null)
			schemaStore.setSchemaPropertyKey(null)
			clearTimeout(this.closeModalTimeout)
		},

		/**
		 * Read the code-list, role and help-text annotations off a stored property.
		 *
		 * @param {object} schemaProperty The stored property definition.
		 *
		 * @return {void}
		 *
		 * @spec openspec/specs/skos-concept-registers/spec.md
		 */
		hydrateCodeListState(schemaProperty) {
			const coded = schemaProperty['x-openregister-concepts'] || {}
			this.codedConfig = {
				scheme: coded.scheme || '',
				store: coded.store === 'notation' ? 'notation' : 'uri',
				branch: coded.branch || '',
				maxDepth:
					coded.maxDepth !== null && coded.maxDepth !== undefined
						? String(coded.maxDepth)
						: '',

				leafOnly: coded.leafOnly === true,
				allowDeprecated: coded.allowDeprecated === true,
				contextProperty: coded.contextProperty || '',
				scoreProperty: (coded.score && coded.score.property) || '',
			}

			this.semanticRole = schemaProperty['x-openregister-role'] || ''

			const help = schemaProperty['x-openregister-help']
			if (typeof help === 'string') {
				this.helpTextNl = help
				this.helpTextEn = ''
			} else {
				this.helpTextNl = (help && help.nl) || ''
				this.helpTextEn = (help && help.en) || ''
			}

			this.conceptTree = []
			this.treeLoaded = false
			this.treeError = ''
		},

		/**
		 * The annotations this property writes back into the schema.
		 *
		 * An annotation is written only when it carries something. Writing an
		 * empty block on every property would make every field look like a
		 * code list bound to nothing, which is exactly the state the backend
		 * reads as a typo.
		 *
		 * @return {object} The annotations to merge into the property.
		 *
		 * @spec openspec/specs/skos-concept-registers/spec.md
		 */
		codeListAnnotations() {
			const annotations = {}

			const scheme = (this.codedConfig.scheme || '').trim()
			if (scheme) {
				const coded = { scheme, store: this.codedConfig.store }
				if (this.codedConfig.branch) {
					coded.branch = this.codedConfig.branch.trim()
				}
				if (
					this.codedConfig.maxDepth !== ''
					&& this.codedConfig.maxDepth !== null
					&& this.codedConfig.maxDepth !== undefined
				) {
					const depth = parseInt(this.codedConfig.maxDepth, 10)
					if (!Number.isNaN(depth)) coded.maxDepth = depth
				}
				if (this.codedConfig.leafOnly) coded.leafOnly = true
				if (this.codedConfig.allowDeprecated) coded.allowDeprecated = true
				if (this.codedConfig.contextProperty) {
					coded.contextProperty = this.codedConfig.contextProperty.trim()
				}
				if (this.codedConfig.scoreProperty) {
					coded.score = { property: this.codedConfig.scoreProperty.trim() }
				}
				annotations['x-openregister-concepts'] = coded
			} else {
				annotations['x-openregister-concepts'] = undefined
			}

			annotations['x-openregister-role'] = this.semanticRole || undefined

			const help = {}
			if ((this.helpTextNl || '').trim()) help.nl = this.helpTextNl.trim()
			if ((this.helpTextEn || '').trim()) help.en = this.helpTextEn.trim()
			annotations['x-openregister-help'] = Object.keys(help).length
				? help
				: undefined

			return annotations
		},

		/**
		 * Fetch the scheme's hierarchy so the branch can be chosen from it.
		 *
		 * The read goes through the options endpoint with the declaration as
		 * written in this form, not as stored, so the tree shown is the tree
		 * the property would actually offer once saved.
		 *
		 * @return {Promise<void>}
		 *
		 * @spec openspec/specs/skos-concept-registers/spec.md
		 */
		async loadConceptTree() {
			const scheme = (this.codedConfig.scheme || '').trim()
			if (!scheme) return

			this.treeLoading = true
			this.treeError = ''

			const params = new URLSearchParams({ scheme, tree: '1' })
			if (this.codedConfig.branch)
				params.set('branch', this.codedConfig.branch.trim())
			if (this.codedConfig.store) params.set('store', this.codedConfig.store)
			if (
				this.codedConfig.maxDepth !== ''
				&& this.codedConfig.maxDepth !== null
				&& this.codedConfig.maxDepth !== undefined
			) {
				params.set('maxDepth', String(this.codedConfig.maxDepth))
			}
			if (this.codedConfig.leafOnly) params.set('leafOnly', 'true')
			if (this.codedConfig.allowDeprecated)
				params.set('allowDeprecated', 'true')

			try {
				const response = await fetch(
					`/index.php/apps/openregister/api/v1/vocabulary/options?${params.toString()}`,
					{ headers: { Accept: 'application/json' } },
				)
				if (!response.ok) {
					this.conceptTree = []
					this.treeError = t(
						'openregister',
						'That concept scheme could not be read. Check the URI.',
					)
					return
				}
				const body = await response.json()
				this.conceptTree = body.tree || []
			} catch (err) {
				this.conceptTree = []
				this.treeError = String(err)
			} finally {
				this.treeLoading = false
				this.treeLoaded = true
			}
		},

		/**
		 * Save the property form: assemble the property and save the schema through the schema store.
		 *
		 * @spec openspec/specs/entity-management-modals/spec.md#requirement-a-schemas-fields-are-built-in-a-form-req-msr-004
		 */
		addSchemaProperty() {
			this.applyTitleRows()
			this.applyMessageRows()
			this.loading = true
			this.removeEditedKey()
			const newSchemaItem = this.schemaItemWithProperty()
			if (!newSchemaItem?.id) {
				this.refuseWithoutSchemaId()
				return
			}
			this.saveSchemaItem(newSchemaItem)
		},

		/**
		 * The schema with the form's property under its title, and its required list updated.
		 *
		 * @return {object} The schema to save
		 */
		schemaItemWithProperty() {
			const newSchemaItem = {
				...schemaStore.schemaItem,
				properties: {
					...schemaStore.schemaItem.properties,
					// create the new property with title as key
					[this.propertyTitle]: this.buildSavedProperty(),
				},
			}
			if (this.properties.required === false) {
				this.dropFromRequired(newSchemaItem)
			}
			return newSchemaItem
		},

		/**
		 * Delete the edited property's old key from the schema.
		 *
		 * The item is re-created under its (possibly changed) title, which acts as the key.
		 *
		 * @return {void}
		 */
		removeEditedKey() {
			if (schemaStore.schemaPropertyKey) {
				delete schemaStore.schemaItem.properties[
					schemaStore.schemaPropertyKey
				]
			}
		},

		/**
		 * Report that a schema without an id cannot take a property.
		 *
		 * @return {void}
		 */
		refuseWithoutSchemaId() {
			this.success = false
			this.error = t(
				'openregister',
				'The property could not be created because the schema has no id',
			)
			this.loading = false
		},

		/**
		 * The property as it is saved: the form values with numbers parsed and unset keywords left out.
		 *
		 * @return {object} The property definition
		 */
		buildSavedProperty() {
			const property = {
				...this.properties,
				...this.codeListAnnotations(),
				facetable: this.facetableValue(),
				calculation: this.buildCalculationValue(),
				...this.parsedNumberFields(),
			}
			this.dropUnusedKeywords(property)
			return property
		},

		/**
		 * Leave out the keywords a saved property does not use: empty items, unset numbers,
		 * and the translatable flag outside a switched-on string property.
		 *
		 * @param {object} property The property about to be saved; changed in place
		 * @return {void}
		 */
		dropUnusedKeywords(property) {
			if (!property.items.$ref && !property.items.type) {
				delete property.items
			}
			this.dropUnsetNumbers(property)
			// Only a string property is translatable, and only when switched on:
			// an untouched property keeps its stored shape.
			// @spec openspec/specs/register-i18n/spec.md#scenario-translatable-flag-in-schema-ui-editor
			if (
				this.properties.type !== 'string'
				|| this.properties.translatable !== true
			) {
				delete property.translatable
			}
		},

		/**
		 * The numeric fields parsed from their text inputs, null when empty or zero.
		 *
		 * Due to bad (no) support for number fields inside nextcloud/vue, the form holds text.
		 *
		 * @return {object} The numeric keywords
		 */
		parsedNumberFields() {
			return Object.fromEntries(
				NUMBER_KEYWORDS.map((key) => [
					key,
					parseFloat(this.properties[key]) || null,
				]),
			)
		},

		/**
		 * Save the schema through the schema store and close the modal shortly after success.
		 *
		 * @param {object} newSchemaItem The schema to save
		 * @return {void}
		 */
		saveSchemaItem(newSchemaItem) {
			schemaStore
				.saveSchema(newSchemaItem)
				.then(({ response }) => {
					this.success = response.ok

					this.closeModalTimeout = setTimeout(this.closeModal, 2000)
				})
				.catch((err) => {
					this.success = false
					this.error = err
				})
				.finally(() => {
					this.loading = false
				})
		},

		/**
		 * Leave out the numeric keywords the form leaves unset.
		 *
		 * The form reads an empty or zero field as "not set" and used to save it
		 * as `null`. JSON Schema wants a number for `minimum`, `maxLength` and the
		 * rest, so the object validator refused every object of the schema with
		 * "minimum must contain a valid number": a property added in the form
		 * made the schema unusable for the next create. An unset keyword is now
		 * absent, which is what JSON Schema means by "no constraint".
		 *
		 * @param {object} property The property about to be saved; changed in place
		 * @spec openspec/specs/entity-management-modals/spec.md#requirement-a-schemas-fields-are-built-in-a-form-req-msr-004
		 * @return {void}
		 */
		dropUnsetNumbers(property) {
			for (const keyword of NUMBER_KEYWORDS) {
				if (property[keyword] === null || property[keyword] === undefined) {
					delete property[keyword]
				}
			}
		},

		/**
		 * Remove this property, under its new and its old key, from the schema's required list.
		 *
		 * @param {object} newSchemaItem The schema about to be saved
		 * @spec exclude Modal save plumbing — keeps the required list in step with the property.
		 */
		dropFromRequired(newSchemaItem) {
			if (!newSchemaItem.required || !Array.isArray(newSchemaItem.required))
				return
			newSchemaItem.required = newSchemaItem.required.filter(
				(requiredProp) =>
					requiredProp !== this.propertyTitle
					&& (schemaStore.schemaPropertyKey
						? requiredProp !== schemaStore.schemaPropertyKey
						: true),
			)
		},

		/**
		 * The facetable value to save: false when off, true for the defaults, a config object otherwise.
		 *
		 * @return {boolean|object}
		 * @spec exclude Modal save plumbing — turns the facet form into the stored facetable value.
		 */
		facetableValue() {
			if (!this.facetableEnabled) return false
			const hasDateConfig = this.isDateProperty && this.facetType
			if (!this.hasCustomFacetConfig() && !hasDateConfig) return true

			const facetableValue = {
				aggregated: this.facetConfig.aggregated,
				title: this.facetConfig.title?.trim() || null,
				description: this.facetConfig.description?.trim() || null,
				order: this.hasFacetOrder()
					? parseFloat(this.facetConfig.order) || null
					: null,
			}
			// Add date faceting type and options
			if (hasDateConfig) {
				facetableValue.type = this.facetType
				const options = this.facetDateOptions()
				if (Object.keys(options).length > 0) {
					facetableValue.options = options
				}
			}
			return facetableValue
		},

		/**
		 * @return {boolean} Whether the facet form differs from the defaults, date settings aside
		 * @spec exclude Modal save plumbing — decides whether the facet needs a config object.
		 */
		hasCustomFacetConfig() {
			return Boolean(
				!this.facetConfig.aggregated
				|| (this.facetConfig.title && this.facetConfig.title.trim())
				|| (this.facetConfig.description
					&& this.facetConfig.description.trim())
				|| this.hasFacetOrder(),
			)
		},

		/**
		 * @return {boolean} Whether a facet order is filled in
		 * @spec exclude Modal save plumbing — reads the facet order field.
		 */
		hasFacetOrder() {
			return (
				this.facetConfig.order !== ''
				&& this.facetConfig.order !== null
				&& this.facetConfig.order !== undefined
			)
		},

		/**
		 * @return {object} The date faceting options for the chosen facet type
		 * @spec exclude Modal save plumbing — turns the date facet form into stored options.
		 */
		facetDateOptions() {
			const options = {}
			if (this.facetType === 'date_histogram') {
				options.interval = this.facetInterval
				if (this.facetFormat) {
					options.format = this.facetFormat
				}
			} else if (this.facetType === 'date_range') {
				options.useDefaultRanges = this.facetUseDefaultRanges
				if (
					!this.facetUseDefaultRanges
					&& this.facetCustomRanges.length > 0
				) {
					options.ranges = this.facetCustomRanges
						.filter((r) => r.label)
						.map((r) => {
							const range = { label: r.label }
							if (r.from) range.from = r.from
							if (r.to) range.to = r.to
							return range
						})
				}
			}
			return options
		},

		/**
		 * @param {string} jsonInput
		 * @spec exclude UI validation helper — reports whether a string parses as JSON.
		 */
		verifyJsonValidity(jsonInput) {
			if (jsonInput === '') return true
			try {
				JSON.parse(jsonInput)
				return true
			} catch {
				return false
			}
		},

		/**
		 * @spec exclude Modal data-load plumbing — refreshes register/schema lists for the pickers.
		 */
		async loadRegistersAndSchemas() {
			this.registerLoading = true
			this.schemaLoading = true

			try {
				// Load registers and schemas if not already loaded
				await ensureRegisterAndSchemaLists()
			} catch (error) {
				console.error('Error loading registers and schemas:', error)
			} finally {
				this.registerLoading = false
				this.schemaLoading = false
			}
		},

		/**
		 * @param {string|undefined} ref
		 * @spec exclude UI lookup helper — resolves a schema object from a $ref string.
		 */
		getSchemaFromRef(ref) {
			if (!ref) return null

			// Extract schema ID from $ref (handle both simple IDs and paths)
			const schemaId = ref.includes('/') ? ref.split('/').pop() : ref

			// Find schema in store
			return schemaStore.schemaList.find(
				(schema) =>
					schema.id === schemaId
					|| schema.title === schemaId
					|| schema.slug === schemaId,
			)
		},

		/**
		 * @param {object|string|number} register
		 * @spec exclude Form-field binding — sets register ref and clears dependent fields.
		 */
		handleRegisterChange(register) {
			// Store the register ID, not the whole object
			const registerId = typeof register === 'object' ? register.id : register
			this.selectedRegister = register
			this.properties.register = registerId
			this.properties.items.register = registerId
			// Clear schema, inversedBy and query parameters when register changes
			this.properties.$ref = ''
			this.properties.inversedBy = ''
			this.properties.items.$ref = ''
			this.properties.items.inversedBy = ''
			this.clearQueryParams()
		},

		/**
		 * @param {object|string|number} schema
		 * @spec exclude Form-field binding — sets schema ref and clears dependent fields.
		 */
		handleSchemaChange(schema) {
			// Store the schema ID, not the whole object
			const schemaId = typeof schema === 'object' ? schema.id : schema
			this.selectedSchema = schema
			this.properties.$ref = schemaId
			this.properties.items.$ref = schemaId
			// Clear inversedBy and query parameters when schema changes
			this.properties.inversedBy = ''
			this.properties.items.inversedBy = ''
			this.clearQueryParams()
		},

		/**
		 * @param {object|string} property
		 * @spec exclude Form-field binding — sets inversedBy and clears query params.
		 */
		/**
		 * Clear the query parameters of the property and of its items.
		 *
		 * @spec exclude Form-field binding — clears query params after a relation change.
		 */
		clearQueryParams() {
			if (this.properties.objectConfiguration) {
				this.properties.objectConfiguration.queryParams = ''
			}
			if (this.properties.items.objectConfiguration) {
				this.properties.items.objectConfiguration.queryParams = ''
			}
		},

		/**
		 * Write one field a SchemaRelationFields block changed.
		 *
		 * @param {object} target The object that holds the field.
		 * @param {string} key The field.
		 * @param {*} value Its new value.
		 * @spec exclude Form-field binding — writes a relation field into the property form.
		 */
		setField(target, key, value) {
			target[key] = value
		},

		handleInversedByChange(property) {
			const propertyName =
				typeof property === 'object'
					? property.value || property.id
					: property
			this.properties.inversedBy = propertyName
			this.properties.items.inversedBy = propertyName
			// Clear query parameters when inversedBy changes
			this.clearQueryParams()
		},
	},
}
</script>

<style>
.modal__content {
	margin: var(--OR-margin-50);
	text-align: center;
}

.form-group .group {
	margin-block-end: 2rem;
}

.zaakDetailsContainer {
	margin-block-start: var(--OR-margin-20);
	margin-inline-start: var(--OR-margin-20);
	margin-inline-end: var(--OR-margin-20);
}

.success {
	color: green;
}

.weightNormal {
	font-weight: normal;
}

.ASP-selectContainer {
	display: grid;
	grid-template-columns: 1fr 1fr;
	gap: 1rem;
}

.objectConfigurationContainer,
.fieldAccessSection {
	margin-block: calc(var(--default-grid-baseline) * 4);
	text-align: start;
}

.fieldAccessTitle {
	margin-block-end: calc(var(--default-grid-baseline) * 2);
	font-weight: bold;
}

.indexSwitchHint {
	margin-block: 0 calc(var(--default-grid-baseline) * 2);
	margin-inline-start: calc(var(--default-grid-baseline) * 9);
	color: var(--color-text-maxcontrast);
}

.facetConfigContainer {
	margin-block-end: 15px;
}

.calculationContainer {
	margin-block-end: 15px;
	padding-left: 8px;
	border-left: 2px solid var(--color-border);
}

.calculationTrialResult {
	margin-block: 8px;
	padding: 8px;
	border-radius: var(--border-radius);
	background-color: var(--color-background-dark);
	font-family: monospace;
}

.objectConfigurationTitle,
.facetConfigTitle {
	margin-block-end: 5px;
	font-weight: bold;
}

.helper-text {
	font-size: 0.9em;
	color: var(--color-text-maxcontrast);
	margin-top: -8px;
	margin-bottom: 8px;
	margin-left: 8px;
	font-style: italic;
}

.facetDateConfig {
	margin-top: 8px;
	padding-left: 8px;
	border-left: 2px solid var(--color-border);
}

.facetDateOptions {
	margin-top: 4px;
}

.customRangeEditor {
	margin-top: 8px;
}

.customRangeRow {
	display: grid;
	grid-template-columns: 1fr 1fr 1fr auto;
	gap: 4px;
	align-items: end;
	margin-bottom: 4px;
}

.codeListTree {
	margin-block-start: 0.75rem;
}

.codeListTreeList {
	margin-block-start: 0.5rem;
	max-height: 240px;
	overflow-y: auto;
	border: 1px solid var(--color-border);
	border-radius: var(--border-radius);
	padding: 0.5rem;
}

.codeListTreeList li {
	padding-block: 2px;
}

.codeListRetired {
	color: var(--color-text-maxcontrast);
	text-decoration: line-through;
}

.codeListBadge {
	margin-inline-start: 0.5rem;
	padding: 0 6px;
	border-radius: var(--border-radius);
	background-color: var(--color-background-dark);
	text-decoration: none;
	font-size: 0.8em;
}
</style>
