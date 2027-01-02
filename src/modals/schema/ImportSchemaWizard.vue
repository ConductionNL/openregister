<template>
	<CnDialog
		v-if="navigationStore.modal === 'importSchemaWizard'"
		:name="t('openregister', 'Import from provider')"
		size="large"
		@closing="closeModal">
		<div class="or-import-wizard">
			<CnStepper
				:steps="stepList"
				:currentIndex="stepIndex"
				:allowJumpBack="stepIndex < 4"
				@jump="jumpTo" />

			<NcNoteCard v-if="error" type="error">
				<p>{{ error }}</p>
			</NcNoteCard>

			<!-- Step 1: provider -->
			<section
				v-if="step === 'provider'"
				class="or-import-wizard__step"
				data-step="provider">
				<NcLoadingIcon v-if="importStore.providersLoading" :size="32" />
				<ul v-else class="or-import-wizard__cards">
					<li v-for="card in importStore.providers" :key="card.id">
						<button
							type="button"
							class="or-import-wizard__card"
							:class="{
								'or-import-wizard__card--selected':
									providerId === card.id,
							}"
							:aria-pressed="providerId === card.id ? 'true' : 'false'"
							:disabled="!card.enabled"
							@click="pickProvider(card.id)">
							<strong>{{ card.title }}</strong>
							<span>{{ kindLabel(card.kind) }}</span>
							<span v-if="card.license && card.license.name">{{
								card.license.name
							}}</span>
							<span v-if="card.config && card.config.beta">{{
								t(
									'openregister',
									'Beta: this source may still change',
								)
							}}</span>
							<span v-if="!card.enabled">{{
								t('openregister', 'Turned off by your administrator')
							}}</span>
						</button>
					</li>
					<li v-if="uploadAvailable">
						<button
							type="button"
							class="or-import-wizard__card"
							:class="{
								'or-import-wizard__card--selected':
									providerId === UPLOAD_SOURCE,
							}"
							:aria-pressed="
								providerId === UPLOAD_SOURCE ? 'true' : 'false'
							"
							@click="pickProvider(UPLOAD_SOURCE)">
							<strong>{{ t('openregister', 'Own file') }}</strong>
							<span>{{
								t(
									'openregister',
									'Paste or upload Turtle, JSON-LD or JSON Schema',
								)
							}}</span>
						</button>
					</li>
				</ul>
			</section>

			<!-- Step 2: find -->
			<section
				v-if="step === 'find'"
				class="or-import-wizard__step"
				data-step="find">
				<template v-if="providerId === UPLOAD_SOURCE">
					<label
						class="or-import-wizard__label"
						for="or-import-upload-file"
						>{{ t('openregister', 'File') }}</label
					>
					<input
						id="or-import-upload-file"
						type="file"
						accept=".ttl,.jsonld,.json"
						@change="readFile" />
					<NcTextArea
						v-model="uploadContent"
						:label="t('openregister', 'Or paste the document')"
						:error="Boolean(uploadError)"
						:helperText="uploadError"
						resize="vertical"
						rows="10" />
				</template>
				<template v-else>
					<NcTextField
						v-model="query"
						:label="t('openregister', 'Search')"
						:showTrailingButton="query !== ''"
						@trailingButtonClick="clearSearch()"
						@keydown.enter.prevent="search()" />
					<NcButton @click="search()">
						{{ t('openregister', 'Search') }}
					</NcButton>
					<NcButton
						v-if="openFolder"
						variant="tertiary"
						class="or-import-wizard__up"
						@click="openParent">
						{{ t('openregister', 'Back') }}
					</NcButton>
					<NcLoadingIcon v-if="importStore.browseLoading" :size="32" />
					<p
						v-else-if="
							searched && importStore.browseResult.items.length === 0
						"
						class="or-import-wizard__empty">
						{{
							t(
								'openregister',
								"Nothing found for '{query}'. Try the Dutch or English name, or browse the folders.",
								{ query },
								undefined,
								{ escape: false },
							)
						}}
					</p>
					<ul v-else class="or-import-wizard__results" role="list">
						<li
							v-for="item in importStore.browseResult.items"
							:key="itemReference(item)">
							<button
								v-if="isFolder(item)"
								type="button"
								class="or-import-wizard__row or-import-wizard__row--folder"
								:aria-expanded="
									openFolder === itemReference(item)
										? 'true'
										: 'false'
								"
								@click="openPath(item)">
								<strong>
									<FolderOutline :size="16" aria-hidden="true" />
									{{ itemTitle(item) }}
								</strong>
								<span>{{ t('openregister', 'Folder') }}</span>
								<span v-if="item.description">{{ item.description }}</span>
							</button>
							<button
								v-else
								type="button"
								class="or-import-wizard__row"
								:class="{
									'or-import-wizard__row--selected':
										reference === itemReference(item),
								}"
								:aria-pressed="
									reference === itemReference(item)
										? 'true'
										: 'false'
								"
								@click="reference = itemReference(item)">
								<strong>{{ itemTitle(item) }}</strong>
								<span v-if="item.path">{{ item.path }}</span>
								<span v-if="item.propertyCount !== undefined">
									{{
										n(
											'openregister',
											'{count} property',
											'{count} properties',
											item.propertyCount,
											{ count: item.propertyCount },
										)
									}}
								</span>
							</button>
						</li>
					</ul>
					<NcButton
						v-if="importStore.browseResult.hasMore"
						@click="search(importStore.browseResult.page + 1)">
						{{ t('openregister', 'Show more') }}
					</NcButton>
				</template>
			</section>

			<!-- Step 3: preview -->
			<section
				v-if="step === 'preview' && preview"
				class="or-import-wizard__step"
				data-step="preview">
				<p class="or-import-wizard__counts">
					{{ countsLine }}
				</p>
				<table class="or-import-wizard__table">
					<thead>
						<tr>
							<th scope="col">
								{{ t('openregister', 'Include') }}
							</th>
							<th scope="col">
								{{ t('openregister', 'Property') }}
							</th>
							<th scope="col">
								{{ t('openregister', 'Type') }}
							</th>
							<th scope="col">
								{{ t('openregister', 'Format') }}
							</th>
							<th scope="col">
								{{ t('openregister', 'Required') }}
							</th>
							<th scope="col">
								{{ t('openregister', 'Warnings') }}
							</th>
						</tr>
					</thead>
					<tbody>
						<tr
							v-for="(property, name) in preview.properties"
							:key="name"
							:data-property="name">
							<td>
								<NcCheckboxRadioSwitch v-model="include[name]">
									<span class="hidden-visually">{{
										t(
											'openregister',
											'Include {property}',
											{ property: name },
											undefined,
											{ escape: false },
										)
									}}</span>
								</NcCheckboxRadioSwitch>
							</td>
							<td>{{ property.title || name }}</td>
							<td>{{ property.type || '' }}</td>
							<td>{{ property.format || '' }}</td>
							<td>
								{{
									isRequired(name)
										? t('openregister', 'Yes')
										: t('openregister', 'No')
								}}
							</td>
							<td>
								{{
									propertyWarnings(preview.warnings, name).join(
										' ',
									)
								}}
							</td>
						</tr>
					</tbody>
				</table>

				<template v-if="references.length > 0">
					<h3>{{ t('openregister', 'References') }}</h3>
					<ul class="or-import-wizard__references">
						<li
							v-for="item in references"
							:key="planKey(item)"
							:data-reference="planKey(item)">
							<p class="or-import-wizard__reference-head">
								<strong>{{ item.title || item.property }}</strong>
								<span v-if="item.resolvedUrl">
									{{ item.resolvedUrl }}</span
								>
							</p>
							<NcSelect
								:modelValue="modeOption(planKey(item))"
								:options="modeOptions"
								:inputLabel="
									t('openregister', 'How to handle this reference')
								"
								:clearable="false"
								@update:modelValue="
									setMode(planKey(item), $event)
								" />
							<NcSelect
								v-if="
									plan[planKey(item)]
									&& plan[planKey(item)].mode === 'bound'
								"
								:modelValue="boundOption(planKey(item))"
								:options="schemaOptions"
								:inputLabel="t('openregister', 'Existing schema')"
								@update:modelValue="
									setBound(planKey(item), $event)
								" />
						</li>
					</ul>
				</template>
				<p
					v-for="(note, index) in previewNotices"
					:key="'note-' + index"
					class="or-import-wizard__note">
					{{ note }}
				</p>
				<ul
					v-if="generalWarnings.length > 0"
					class="or-import-wizard__warnings">
					<li v-for="(warning, index) in generalWarnings" :key="index">
						{{ warning }}
					</li>
				</ul>
			</section>

			<!-- Step 4: target -->
			<section
				v-if="step === 'target'"
				class="or-import-wizard__step"
				data-step="target">
				<NcSelect
					:modelValue="registerOption"
					:options="registerOptions"
					:inputLabel="t('openregister', 'Register')"
					:disabled="registerLocked"
					@update:modelValue="
						targetRegister = $event ? $event.id : null
					" />
				<NcTextField
					v-model="slug"
					:label="t('openregister', 'Slug')"
					:error="slugCollides"
					:helperText="
						slugCollides
							? t(
									'openregister',
									'A schema with this slug already exists. Choose another one.',
								)
							: ''
					" />
				<NcTextField v-model="title" :label="t('openregister', 'Title')" />
				<NcSelect
					v-if="isRdf"
					:modelValue="labelLanguage"
					:options="languageOptions"
					:inputLabel="t('openregister', 'Language for titles')"
					@update:modelValue="labelLanguage = $event" />
				<p v-if="licenceSentence" class="or-import-wizard__licence">
					{{ licenceSentence }}
				</p>
				<NcCheckboxRadioSwitch
					v-if="importedReferenceCount(plan) > 0"
					v-model="importReferences">
					{{
						n(
							'openregister',
							'Also import the referenced schema',
							'Also import the {count} referenced schemas',
							importedReferenceCount(plan),
							{ count: importedReferenceCount(plan) },
						)
					}}
				</NcCheckboxRadioSwitch>
			</section>

			<!-- Step 5: result -->
			<section
				v-if="step === 'result' && importStore.result"
				class="or-import-wizard__step"
				data-step="result">
				<p>{{ resultLine }}</p>
				<table class="or-import-wizard__table">
					<thead>
						<tr>
							<th scope="col">
								{{ t('openregister', 'Schema') }}
							</th>
							<th scope="col">
								{{ t('openregister', 'Outcome') }}
							</th>
							<th scope="col">
								{{ t('openregister', 'Reason') }}
							</th>
						</tr>
					</thead>
					<tbody>
						<tr
							v-for="(row, index) in resultRows(importStore.result)"
							:key="index"
							:data-outcome="row.outcome">
							<td>
								<a
									v-if="
										row.id
										&& (row.outcome === 'created'
											|| row.outcome === 'updated')
									"
									:href="schemaLink(row.id)"
									>{{ row.name }}</a
								>
								<span v-else>{{ row.name }}</span>
							</td>
							<td>{{ outcomeLabel(row.outcome) }}</td>
							<td>{{ row.reason }}</td>
						</tr>
					</tbody>
				</table>
			</section>
		</div>

		<template #actions>
			<NcButton
				v-if="stepIndex > 0 && step !== 'result' && !relinkSchema"
				@click="back()">
				{{ t('openregister', 'Back') }}
			</NcButton>
			<NcButton v-if="step === 'result'" @click="importAnother()">
				{{ t('openregister', 'Import another') }}
			</NcButton>
			<NcButton
				v-if="step !== 'result'"
				variant="primary"
				:disabled="!canGoOn || busy"
				@click="next()">
				<template #icon>
					<NcLoadingIcon v-if="busy" :size="20" />
				</template>
				{{
					step === 'target'
						? t('openregister', 'Import')
						: relinkSchema
							? t('openregister', 'Relink')
							: t('openregister', 'Next')
				}}
			</NcButton>
			<NcButton v-else variant="primary" @click="closeModal()">
				{{ t('openregister', 'Close') }}
			</NcButton>
		</template>
	</CnDialog>
</template>

<script>
import { CnDialog, CnStepper } from '@conduction/nextcloud-vue'
import { translatePlural as n, translate as t } from '@nextcloud/l10n'
import { generateUrl } from '@nextcloud/router'
import {
	NcButton,
	NcCheckboxRadioSwitch,
	NcLoadingIcon,
	NcNoteCard,
	NcSelect,
	NcTextArea,
	NcTextField,
} from '@nextcloud/vue'
import FolderOutline from 'vue-material-design-icons/FolderOutline.vue'
import {
	parseErrorText,
	planKey,
	useSchemaImportStore,
} from '../../store/modules/schemaImport.js'
import { navigationStore, registerStore, schemaStore } from '../../store/store.js'
import {
	canLeaveStep,
	findFields,
	importedReferenceCount,
	importPayload,
	initialInclude,
	initialPlan,
	isNotice,
	pickFields,
	propertyWarnings,
	resultRows,
	targetFields,
	UPLOAD_AVAILABLE,
	UPLOAD_SOURCE,
	uploadPayload,
	warningText,
	WIZARD_FIELDS,
	WIZARD_STEPS,
	wizardStart,
} from './importWizardState.js'
import { licenceSentence, resultLine } from './importWizardText.js'

/**
 * Import a schema from a provider or an own file, in five steps: provider,
 * find, preview, target and result. Opened from the schemas list, and from a
 * register's schema panel with that register locked
 * (`navigationStore.transferData.lockedRegister`).
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-008
 */
export default {
	name: 'ImportSchemaWizard',
	components: {
		CnDialog,
		CnStepper,
		FolderOutline,
		NcButton,
		NcCheckboxRadioSwitch,
		NcLoadingIcon,
		NcNoteCard,
		NcSelect,
		NcTextArea,
		NcTextField,
	},

	data() {
		const transfer = navigationStore.transferData || {}
		return {
			UPLOAD_SOURCE,
			uploadAvailable: UPLOAD_AVAILABLE,
			navigationStore,
			importStore: useSchemaImportStore(),
			...wizardStart(transfer),
			...findFields(),
			...targetFields(transfer.lockedRegister ?? null),
			error: '',
			busy: false,
			opener: null,
		}
	},

	computed: {
		/**
		 * The id of the current step.
		 *
		 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-008
		 */
		step() {
			return WIZARD_STEPS[this.stepIndex]
		},

		/**
		 * The steps the stepper shows.
		 *
		 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-008
		 */
		stepList() {
			return [
				{ id: 'provider', label: t('openregister', 'Provider') },
				{ id: 'find', label: t('openregister', 'Find') },
				{ id: 'preview', label: t('openregister', 'Preview') },
				{ id: 'target', label: t('openregister', 'Target') },
				{ id: 'result', label: t('openregister', 'Result') },
			]
		},

		/**
		 * The preview the store holds.
		 *
		 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-008
		 */
		preview() {
			return this.importStore.preview
		},

		/**
		 * The references of the preview.
		 *
		 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-008
		 */
		references() {
			return this.preview?.references || []
		},

		/**
		 * The picked provider.
		 *
		 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-008
		 */
		provider() {
			return (
				this.importStore.providers.find(
					(provider) => provider.id === this.providerId,
				) || null
			)
		},

		/**
		 * Whether the source is RDF, which offers a language for titles.
		 *
		 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-008
		 */
		isRdf() {
			return (
				this.providerId === UPLOAD_SOURCE || this.provider?.dialect === 'rdf'
			)
		},

		/**
		 * Whether the slug is taken by an existing schema.
		 *
		 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-008
		 */
		slugCollides() {
			return (schemaStore.schemaList || []).some(
				(schema) => schema.slug === this.slug,
			)
		},

		/**
		 * The fields the step checks and the payloads read.
		 *
		 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-008
		 */
		wizardState() {
			return {
				...pickFields(this, WIZARD_FIELDS),
				labelLanguage: this.isRdf ? this.labelLanguage : undefined,
			}
		},

		/**
		 * Whether the current step may be left.
		 *
		 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-008
		 */
		canGoOn() {
			return canLeaveStep(this.step, this.wizardState)
		},

		/**
		 * The number of mapped properties, as text.
		 *
		 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-008
		 */
		propertyCount() {
			const total = Object.keys(this.preview?.properties || {}).length
			return n(
				'openregister',
				'{count} property',
				'{count} properties',
				total,
				{
					count: total,
				},
			)
		},

		/**
		 * The number of warnings, as text.
		 *
		 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-008
		 */
		warningCount() {
			const total = (this.preview?.warnings || []).filter(
				(warning) => !isNotice(warning),
			).length
			return n('openregister', '{count} warning', '{count} warnings', total, {
				count: total,
			})
		},

		/**
		 * The number of references, as text.
		 *
		 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-008
		 */
		referenceCount() {
			const total = this.references.length
			return n(
				'openregister',
				'{count} reference',
				'{count} references',
				total,
				{
					count: total,
				},
			)
		},

		/**
		 * The counts line above the preview table.
		 *
		 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-008
		 */
		countsLine() {
			return t(
				'openregister',
				'{properties}, {included} included, {warnings}, {references}',
				{
					properties: this.propertyCount,
					included: Object.values(this.include).filter(Boolean).length,
					warnings: this.warningCount,
					references: this.referenceCount,
				},
			)
		},

		/**
		 * The warnings that belong to no single property.
		 *
		 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-008
		 */
		generalWarnings() {
			const names = Object.keys(this.preview?.properties || {})
			return (this.preview?.warnings || [])
				.filter(
					(warning) =>
						!isNotice(warning)
						&& !names.some(
							(name) => propertyWarnings([warning], name).length > 0,
						),
				)
				.map(warningText)
		},

		/**
		 * The notes of the preview, translated: what the import did that is no problem.
		 *
		 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-008
		 */
		previewNotices() {
			const notes = (this.preview?.warnings || []).filter(isNotice)
			return notes.length === 0
				? []
				: [t('openregister', 'Read from the repository, not yet published on the static site')]
		},

		/**
		 * The three ways to handle a reference.
		 *
		 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-008
		 */
		modeOptions() {
			return [
				{ id: 'imported', label: t('openregister', 'Import too') },
				{ id: 'bound', label: t('openregister', 'Use existing schema') },
				{ id: 'inline', label: t('openregister', 'Inline') },
			]
		},

		/**
		 * The local schemas a reference can be bound to.
		 *
		 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-008
		 */
		schemaOptions() {
			return (schemaStore.schemaList || []).map((schema) => ({
				id: String(schema.slug || schema.id),
				label: schema.title || schema.slug,
			}))
		},

		/**
		 * The registers the schema can be added to.
		 *
		 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-008
		 */
		registerOptions() {
			return (registerStore.registerList || []).map((register) => ({
				id: register.id,
				label: register.title || register.slug,
			}))
		},

		/**
		 * The select option of the target register.
		 *
		 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-008
		 */
		registerOption() {
			return (
				this.registerOptions.find(
					(option) => String(option.id) === String(this.targetRegister),
				) || null
			)
		},

		/**
		 * The languages titles can be taken from.
		 *
		 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-008
		 */
		languageOptions() {
			return ['nl', 'en', 'de', 'fr']
		},

		/**
		 * The licence sentence on the target step.
		 *
		 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-008
		 */
		licenceSentence() {
			return licenceSentence(this.preview, this.provider)
		},

		/**
		 * The count-in, count-out line of the result step.
		 *
		 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-008
		 */
		resultLine() {
			return resultLine(this.importStore.result)
		},
	},

	watch: {
		/**
		 * A new pick starts clean: the error of the previous one no longer applies.
		 *
		 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-008
		 */
		reference() {
			this.error = ''
		},
	},

	/**
	 * Remember the opener for focus return and load the providers.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-008
	 */
	mounted() {
		this.opener = document.activeElement
		this.importStore.reset()
		this.importStore.loadProviders().catch((error) => {
			this.error = error.message
		})
		if (this.relinkSchema) {
			this.search()
		}
	},

	/**
	 * Return focus to the opener.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-008
	 */
	unmounted() {
		// The dialog's focus trap moves focus while it is torn down, so the
		// opener is focused after that, not before.
		const opener = this.opener
		if (opener && typeof opener.focus === 'function') {
			setTimeout(() => opener.focus(), 0)
		}
	},

	methods: {
		t,
		n,
		planKey,
		propertyWarnings,
		resultRows,
		importedReferenceCount,
		/**
		 * The readable label of a provider kind.
		 *
		 * @param {string} kind The provider kind.
		 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-008
		 */
		kindLabel(kind) {
			const labels = {
				'json-schema-url': t('openregister', 'JSON Schema'),
				'json-schema-tree': t('openregister', 'JSON Schema folder'),
				'openapi-document': t('openregister', 'OpenAPI document'),
				'objecttypen-api': t('openregister', 'Objecttypen API'),
				'rdf-vocabulary': t('openregister', 'RDF vocabulary'),
				'ggm-release': t('openregister', 'GGM release'),
			}
			return labels[kind] || kind || ''
		},

		/**
		 * The reference a browse item is imported by.
		 *
		 * @param {object} item A browse item.
		 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-008
		 */
		itemReference(item) {
			return String(item.reference ?? item.id ?? item.path ?? '')
		},

		/**
		 * The title a browse item is shown under.
		 *
		 * @param {object} item A browse item.
		 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-008
		 */
		itemTitle(item) {
			return item.title || item.label || item.name || this.itemReference(item)
		},

		isRequired(name) {
			return (this.preview?.required || []).includes(name)
		},

		/**
		 * The readable label of an import outcome.
		 *
		 * @param {string} outcome created, updated, skipped or dropped.
		 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-008
		 */
		outcomeLabel(outcome) {
			return (
				{
					created: t('openregister', 'Created'),
					updated: t('openregister', 'Updated'),
					skipped: t('openregister', 'Skipped'),
					dropped: t('openregister', 'Not imported'),
				}[outcome] || outcome
			)
		},

		/**
		 * The URL of a created schema.
		 *
		 * @param {number|string} id The id.
		 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-008
		 */
		schemaLink(id) {
			return generateUrl(`/apps/openregister/schemas/${id}`)
		},

		/**
		 * Pick a provider card, forgetting the previous pick.
		 *
		 * @param {number|string} id The id.
		 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-008
		 */
		pickProvider(id) {
			if (this.providerId !== id) {
				this.reference = null
				this.importStore.reset()
				this.searched = false
			}
			this.providerId = id
		},

		/**
		 * The select option of the plan decision for a reference.
		 *
		 * @param {string} key The plan key of the reference.
		 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-008
		 */
		modeOption(key) {
			return (
				this.modeOptions.find((option) => option.id === this.plan[key]?.mode)
				|| null
			)
		},

		/**
		 * The select option of the schema a reference is bound to.
		 *
		 * @param {string} key The plan key of the reference.
		 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-008
		 */
		boundOption(key) {
			return (
				this.schemaOptions.find(
					(option) => option.id === this.plan[key]?.schema,
				) || null
			)
		},

		/**
		 * Set how a reference is handled.
		 *
		 * @param {string} key The plan key of the reference.
		 * @param {object|null} option The picked select option, or null.
		 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-008
		 */
		setMode(key, option) {
			this.plan = {
				...this.plan,
				[key]: option ? { mode: option.id } : { mode: null },
			}
		},

		/**
		 * Bind a reference to an existing schema.
		 *
		 * @param {string} key The plan key of the reference.
		 * @param {object|null} option The picked select option, or null.
		 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-008
		 */
		setBound(key, option) {
			this.plan = {
				...this.plan,
				[key]: { mode: 'bound', schema: option ? option.id : '' },
			}
		},

		/**
		 * Search the picked provider.
		 *
		 * @param {number} page The page to load.
		 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-008
		 */
		async search(page = 1) {
			this.error = ''
			try {
				await this.importStore.browse(this.providerId, {
					q: this.query,
					page,
				})
				this.searched = true
			} catch (error) {
				this.error = error.message
			}
		},

		/**
		 * Empty the search field and search again.
		 *
		 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-008
		 */
		clearSearch() {
			this.query = ''
			this.search()
		},

		/**
		 * Whether a browse item is a folder to open rather than a schema to choose: a tree provider marks it
		 * `kind: 'folder'`, another provider may set `folder: true`.
		 *
		 * @param {object} item A browse item.
		 * @return {boolean}
		 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-008
		 */
		isFolder(item) {
			return item.kind === 'folder' || item.folder === true
		},

		/**
		 * Go back from an open folder to its parent, or to the provider's top level.
		 *
		 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-008
		 */
		async openParent() {
			const slash = String(this.openFolder ?? '').lastIndexOf('/')
			if (slash < 0) {
				this.openFolder = null
				await this.search()
				return
			}

			await this.openPath({ path: this.openFolder.slice(0, slash) })
		},

		/**
		 * Open a folder of a tree provider.
		 *
		 * @param {object} item A browse item.
		 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-008
		 */
		async openPath(item) {
			this.openFolder = this.itemReference(item)
			this.error = ''
			try {
				await this.importStore.browse(this.providerId, {
					path: item.path || this.openFolder,
				})
			} catch (error) {
				this.error = error.message
			}
		},

		/**
		 * Read an uploaded file into the paste field.
		 *
		 * @param {Event} event The file input change event.
		 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-008
		 */
		readFile(event) {
			const file = event.target.files && event.target.files[0]
			if (!file) {
				return
			}
			this.uploadFileName = file.name
			const reader = new FileReader()
			reader.onload = () => {
				this.uploadContent = String(reader.result || '')
			}
			reader.readAsText(file)
		},

		/**
		 * Load the preview of the picked reference or the own file.
		 *
		 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-008
		 */
		async loadPreview() {
			this.uploadError = ''
			await this.fetchPreview()
			this.startFromPreview()
		},

		/**
		 * Ask the store for the preview of the own file or the picked reference.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-008
		 */
		fetchPreview() {
			if (this.providerId === UPLOAD_SOURCE) {
				return this.importStore.loadUploadPreview(uploadPayload(this.wizardState))
			}
			return this.importStore.loadPreview(this.providerId, {
				reference: this.reference,
				targetRegister: this.targetRegister || undefined,
			})
		},

		/**
		 * Seed the include list, the reference plan, the slug and the title from the preview.
		 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-008
		 */
		startFromPreview() {
			this.include = initialInclude(this.preview)
			this.plan = initialPlan(this.references)
			this.slug = this.preview?.slug || ''
			this.title = this.preview?.title || ''
		},

		/**
		 * Send the import and refresh the schema list.
		 *
		 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-008
		 */
		async runImport() {
			const payload = importPayload(this.wizardState)
			if (this.providerId === UPLOAD_SOURCE) {
				await this.importStore.importUpload(payload)
			} else {
				await this.importStore.importSchema(this.providerId, payload)
			}
			schemaStore.refreshSchemaList?.()
		},

		/**
		 * Leave the current step: search, preview or import as the step needs.
		 *
		 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-008
		 */
		async next() {
			if (!this.canGoOn || this.relinkInstead()) {
				return
			}
			this.busy = true
			try {
				await this.leaveStep()
				this.stepIndex += 1
			} catch (error) {
				this.showStepError(error)
			} finally {
				this.busy = false
			}
		},

		/**
		 * Clear the error and, on the find step of a relink, relink instead of moving on.
		 *
		 * @return {boolean} Whether the step relinked.
		 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-008
		 */
		relinkInstead() {
			this.error = ''
			if (this.relinkSchema && this.step === 'find') {
				this.relink()
				return true
			}
			return false
		},

		/**
		 * The work of leaving the current step: search, preview or import.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-008
		 */
		async leaveStep() {
			const work = {
				provider: () => this.searchOnce(),
				find: () => this.loadPreview(),
				target: () => this.runImport(),
			}[this.step]
			if (work) {
				await work()
			}
		},

		/**
		 * Search a provider the first time its step is left; the own file needs no search.
		 *
		 * @return {Promise<void>|undefined}
		 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-008
		 */
		searchOnce() {
			if (this.providerId !== UPLOAD_SOURCE && !this.searched) {
				return this.search()
			}
			return undefined
		},

		/**
		 * Show a failed step: under the own-file picker on its find step, else as the wizard's error.
		 *
		 * @param {Error} error The error.
		 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-008
		 */
		showStepError(error) {
			if (this.step === 'find' && this.providerId === UPLOAD_SOURCE) {
				this.uploadError = parseErrorText(error)
				return
			}
			this.error = parseErrorText(error)
		},

		/**
		 * Go one step back and clear the error.
		 *
		 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-008
		 */
		back() {
			this.error = ''
			this.stepIndex = Math.max(0, this.stepIndex - 1)
		},

		/**
		 * Jump back to an earlier step from the stepper.
		 *
		 * @param {number|string} id The id.
		 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-008
		 */
		jumpTo(id) {
			const index = WIZARD_STEPS.indexOf(id)
			if (index >= 0 && index < this.stepIndex) {
				this.stepIndex = index
			}
		},

		/**
		 * Reset the wizard for another import.
		 *
		 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-008
		 */
		importAnother() {
			this.importStore.reset()
			this.stepIndex = 0
			this.reference = null
			this.searched = false
			this.uploadContent = ''
			this.uploadFileName = ''
			this.include = {}
			this.plan = {}
			this.slug = ''
			this.title = ''
		},

		/**
		 * Whether the wizard relinks an existing schema.
		 *
		 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-008
		 */
		relink() {
			navigationStore.setTransferData({ relink: this.reference })
			navigationStore.setModal('updateSchemaFromSource')
		},

		/**
		 * Close the wizard and forget the transfer data.
		 *
		 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-008
		 */
		closeModal() {
			navigationStore.setModal(false)
			navigationStore.setTransferData?.(null)
		},
	},
}
</script>

<style scoped>
.or-import-wizard {
	display: flex;
	flex-direction: column;
	gap: calc(var(--default-grid-baseline) * 3);
	padding: calc(var(--default-grid-baseline) * 4);
}

.or-import-wizard__cards,
.or-import-wizard__results,
.or-import-wizard__references,
.or-import-wizard__warnings {
	list-style: none;
	margin: 0;
	padding: 0;
	display: grid;
	gap: calc(var(--default-grid-baseline) * 2);
}

.or-import-wizard__note {
	margin: 0;
	color: var(--color-text-maxcontrast);
}

.or-import-wizard__cards {
	grid-template-columns: repeat(auto-fill, minmax(280px, 1fr));
}

/* The list item stretches to its grid cell; the card fills it, so every card in a row has the same height. */
.or-import-wizard__card {
	height: 100%;
}

.or-import-wizard__row--folder strong {
	display: inline-flex;
	align-items: center;
	gap: var(--default-grid-baseline);
}

.or-import-wizard__card,
.or-import-wizard__row {
	position: relative;
	display: flex;
	flex-direction: column;
	align-items: flex-start;
	gap: var(--default-grid-baseline);
	width: 100%;
	padding: calc(var(--default-grid-baseline) * 3);
	border: 1px solid var(--color-border);
	border-radius: var(--border-radius-large);
	background: var(--color-main-background);
	color: var(--color-main-text);
	text-align: start;
	cursor: pointer;
}

.or-import-wizard__step {
	display: flex;
	flex-direction: column;
	gap: calc(var(--default-grid-baseline) * 4);
}

.or-import-wizard__card span,
.or-import-wizard__row span {
	color: var(--color-text-maxcontrast);
	font-size: var(--font-size-small, 13px);
	font-weight: normal;
}

.or-import-wizard__card:disabled span,
.or-import-wizard__card--selected span,
.or-import-wizard__row--selected span {
	color: inherit;
}

.or-import-wizard__reference-head {
	display: flex;
	flex-direction: column;
	gap: calc(var(--default-grid-baseline) / 2);
	margin: 0 0 calc(var(--default-grid-baseline) * 3);
}

.or-import-wizard__reference-head span {
	color: var(--color-text-maxcontrast);
	font-size: var(--font-size-small, 13px);
	overflow-wrap: anywhere;
}

.or-import-wizard__card:focus-visible,
.or-import-wizard__row:focus-visible {
	outline: 2px solid var(--color-primary-element);
	outline-offset: 2px;
}

.or-import-wizard__card--selected,
.or-import-wizard__row--selected {
	border-color: var(--color-primary-element);
}

/* The edge stops where the corner curve starts: a straight bar, never one that bends into the radius. */
.or-import-wizard__card--selected::before,
.or-import-wizard__row--selected::before {
	content: '';
	position: absolute;
	inset-inline-start: 0;
	inset-block: var(--border-radius-large);
	border-inline-start: 3px solid var(--color-primary-element);
	pointer-events: none;
}

.or-import-wizard__card:disabled {
	cursor: not-allowed;
	color: var(--color-text-maxcontrast);
}

.or-import-wizard__table {
	width: 100%;
	border-collapse: collapse;
}

.or-import-wizard__table th,
.or-import-wizard__table td {
	padding: var(--default-grid-baseline) calc(var(--default-grid-baseline) * 2);
	border-bottom: 1px solid var(--color-border);
	text-align: start;
}

.or-import-wizard__empty {
	color: var(--color-text-maxcontrast);
}

.or-import-wizard__licence {
	position: relative;
	margin: 0;
	padding: calc(var(--default-grid-baseline) * 2)
		calc(var(--default-grid-baseline) * 3);
	border-radius: var(--border-radius-large);
	background: var(--color-primary-element-light);
	color: var(--color-main-text);
}

/* The edge stops where the corner curve starts: a straight bar, never one that bends into the radius. */
.or-import-wizard__licence::before {
	content: '';
	position: absolute;
	inset-inline-start: 0;
	inset-block: var(--border-radius-large);
	border-inline-start: 3px solid var(--color-primary-element);
	pointer-events: none;
}
</style>
