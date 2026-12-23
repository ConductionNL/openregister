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
					<li>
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
								v-if="item.folder"
								type="button"
								class="or-import-wizard__row"
								:aria-expanded="
									openFolder === itemReference(item)
										? 'true'
										: 'false'
								"
								@click="openPath(item)">
								<strong>{{ itemTitle(item) }}</strong>
								<span>{{ item.path || '' }}</span>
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
								<NcCheckboxRadioSwitch
									v-model="include[name]"
									:ariaLabel="
										t(
											'openregister',
											'Include {property}',
											{ property: name },
											undefined,
											{ escape: false },
										)
									" />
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
import {
	parseErrorText,
	planKey,
	useSchemaImportStore,
} from '../../store/modules/schemaImport.js'
import { navigationStore, registerStore, schemaStore } from '../../store/store.js'
import {
	canLeaveStep,
	importedReferenceCount,
	importPayload,
	initialInclude,
	initialPlan,
	propertyWarnings,
	resultRows,
	UPLOAD_SOURCE,
	uploadPayload,
	warningText,
	WIZARD_STEPS,
} from './importWizardState.js'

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
		NcButton,
		NcCheckboxRadioSwitch,
		NcLoadingIcon,
		NcNoteCard,
		NcSelect,
		NcTextArea,
		NcTextField,
	},

	data() {
		const locked = navigationStore.transferData?.lockedRegister ?? null
		const relinkSchema = navigationStore.transferData?.relinkSchema ?? null
		return {
			relinkSchema,
			UPLOAD_SOURCE,
			navigationStore,
			importStore: useSchemaImportStore(),
			stepIndex: relinkSchema ? 1 : 0,
			providerId: relinkSchema ? relinkSchema.provider : null,
			query: '',
			searched: false,
			openFolder: null,
			reference: null,
			uploadContent: '',
			uploadFileName: '',
			uploadError: '',
			include: {},
			plan: {},
			targetRegister: locked,
			registerLocked: locked !== null,
			slug: '',
			title: '',
			labelLanguage: 'nl',
			importReferences: true,
			error: '',
			busy: false,
			opener: null,
		}
	},

	computed: {
		step() {
			return WIZARD_STEPS[this.stepIndex]
		},

		stepList() {
			return [
				{ id: 'provider', label: t('openregister', 'Provider') },
				{ id: 'find', label: t('openregister', 'Find') },
				{ id: 'preview', label: t('openregister', 'Preview') },
				{ id: 'target', label: t('openregister', 'Target') },
				{ id: 'result', label: t('openregister', 'Result') },
			]
		},

		preview() {
			return this.importStore.preview
		},

		references() {
			return this.preview?.references || []
		},

		provider() {
			return (
				this.importStore.providers.find(
					(provider) => provider.id === this.providerId,
				) || null
			)
		},

		isRdf() {
			return (
				this.providerId === UPLOAD_SOURCE || this.provider?.dialect === 'rdf'
			)
		},

		slugCollides() {
			return (schemaStore.schemaList || []).some(
				(schema) => schema.slug === this.slug,
			)
		},

		wizardState() {
			return {
				providerId: this.providerId,
				reference: this.reference,
				uploadContent: this.uploadContent,
				uploadFileName: this.uploadFileName,
				preview: this.preview,
				include: this.include,
				plan: this.plan,
				slug: this.slug,
				slugCollides: this.slugCollides,
				title: this.title,
				targetRegister: this.targetRegister,
				labelLanguage: this.isRdf ? this.labelLanguage : undefined,
				importReferences: this.importReferences,
			}
		},

		canGoOn() {
			return canLeaveStep(this.step, this.wizardState)
		},

		countsLine() {
			const total = Object.keys(this.preview?.properties || {}).length
			const included = Object.values(this.include).filter(Boolean).length
			const warnings = (this.preview?.warnings || []).length
			return t(
				'openregister',
				'{properties}, {included} included, {warnings}, {references}',
				{
					properties: n(
						'openregister',
						'{count} property',
						'{count} properties',
						total,
						{ count: total },
					),
					included,
					warnings: n(
						'openregister',
						'{count} warning',
						'{count} warnings',
						warnings,
						{ count: warnings },
					),
					references: n(
						'openregister',
						'{count} reference',
						'{count} references',
						this.references.length,
						{ count: this.references.length },
					),
				},
			)
		},

		generalWarnings() {
			const names = Object.keys(this.preview?.properties || {})
			return (this.preview?.warnings || [])
				.filter(
					(warning) =>
						!names.some(
							(name) => propertyWarnings([warning], name).length > 0,
						),
				)
				.map(warningText)
		},

		modeOptions() {
			return [
				{ id: 'imported', label: t('openregister', 'Import too') },
				{ id: 'bound', label: t('openregister', 'Use existing schema') },
				{ id: 'inline', label: t('openregister', 'Inline') },
			]
		},

		schemaOptions() {
			return (schemaStore.schemaList || []).map((schema) => ({
				id: String(schema.slug || schema.id),
				label: schema.title || schema.slug,
			}))
		},

		registerOptions() {
			return (registerStore.registerList || []).map((register) => ({
				id: register.id,
				label: register.title || register.slug,
			}))
		},

		registerOption() {
			return (
				this.registerOptions.find(
					(option) => String(option.id) === String(this.targetRegister),
				) || null
			)
		},

		languageOptions() {
			return ['nl', 'en', 'de', 'fr']
		},

		licenceSentence() {
			const license = this.preview?.license || this.provider?.license
			if (!license || !(license.spdx || license.name)) {
				return ''
			}
			return t(
				'openregister',
				'Licensed {licence} by {holder}. The licence and attribution are stored with the schema.',
				{
					licence: license.spdx || license.name,
					holder:
						license.attribution
						|| license.holder
						|| this.provider?.title
						|| t('openregister', 'the source'),
				},
			)
		},

		resultLine() {
			const result = this.importStore.result || {}
			return t(
				'openregister',
				'{requested} requested, {created} created, {skipped} skipped, {dropped} dropped',
				{
					requested: result.requested ?? 0,
					created: (result.created || []).length,
					skipped: (result.skipped || []).length,
					dropped: (result.dropped || []).length,
				},
			)
		},
	},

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

		itemReference(item) {
			return String(item.reference ?? item.id ?? item.path ?? '')
		},

		itemTitle(item) {
			return item.title || item.label || item.name || this.itemReference(item)
		},

		isRequired(name) {
			return (this.preview?.required || []).includes(name)
		},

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

		schemaLink(id) {
			return generateUrl(`/apps/openregister/schemas/${id}`)
		},

		pickProvider(id) {
			if (this.providerId !== id) {
				this.reference = null
				this.importStore.reset()
				this.searched = false
			}
			this.providerId = id
		},

		modeOption(key) {
			return (
				this.modeOptions.find((option) => option.id === this.plan[key]?.mode)
				|| null
			)
		},

		boundOption(key) {
			return (
				this.schemaOptions.find(
					(option) => option.id === this.plan[key]?.schema,
				) || null
			)
		},

		setMode(key, option) {
			this.plan = {
				...this.plan,
				[key]: option ? { mode: option.id } : { mode: null },
			}
		},

		setBound(key, option) {
			this.plan = {
				...this.plan,
				[key]: { mode: 'bound', schema: option ? option.id : '' },
			}
		},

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

		clearSearch() {
			this.query = ''
			this.search()
		},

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

		async loadPreview() {
			this.uploadError = ''
			if (this.providerId === UPLOAD_SOURCE) {
				await this.importStore.loadUploadPreview(
					uploadPayload(this.wizardState),
				)
			} else {
				await this.importStore.loadPreview(this.providerId, {
					reference: this.reference,
					targetRegister: this.targetRegister || undefined,
				})
			}
			this.include = initialInclude(this.preview)
			this.plan = initialPlan(this.references)
			this.slug = this.preview?.slug || ''
			this.title = this.preview?.title || ''
		},

		async runImport() {
			const payload = importPayload(this.wizardState)
			if (this.providerId === UPLOAD_SOURCE) {
				await this.importStore.importUpload(payload)
			} else {
				await this.importStore.importSchema(this.providerId, payload)
			}
			schemaStore.refreshSchemaList?.()
		},

		async next() {
			if (!this.canGoOn) {
				return
			}
			if (this.relinkSchema && this.step === 'find') {
				this.relink()
				return
			}
			this.error = ''
			this.busy = true
			try {
				if (
					this.step === 'provider'
					&& this.providerId !== UPLOAD_SOURCE
					&& !this.searched
				) {
					await this.search()
				}
				if (this.step === 'find') {
					await this.loadPreview()
				}
				if (this.step === 'target') {
					await this.runImport()
				}
				this.stepIndex += 1
			} catch (error) {
				if (this.step === 'find' && this.providerId === UPLOAD_SOURCE) {
					this.uploadError = parseErrorText(error)
				} else {
					this.error = parseErrorText(error)
				}
			} finally {
				this.busy = false
			}
		},

		back() {
			this.error = ''
			this.stepIndex = Math.max(0, this.stepIndex - 1)
		},

		jumpTo(id) {
			const index = WIZARD_STEPS.indexOf(id)
			if (index >= 0 && index < this.stepIndex) {
				this.stepIndex = index
			}
		},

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

		relink() {
			navigationStore.setTransferData({ relink: this.reference })
			navigationStore.setModal('updateSchemaFromSource')
		},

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

.or-import-wizard__cards {
	grid-template-columns: repeat(auto-fill, minmax(280px, 1fr));
}

.or-import-wizard__card,
.or-import-wizard__row {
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
	box-shadow: inset 3px 0 0 0 var(--color-primary-element);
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
	margin: 0;
	padding: calc(var(--default-grid-baseline) * 2)
		calc(var(--default-grid-baseline) * 3);
	border-radius: var(--border-radius-large);
	background: var(--color-primary-element-light);
	box-shadow: inset 3px 0 0 0 var(--color-primary-element);
	color: var(--color-main-text);
}
</style>
