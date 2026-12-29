<script setup>
import { translatePlural as n, translate as t } from '@nextcloud/l10n'
import { navigationStore, registerStore, schemaStore } from '../../store/store.js'
</script>

<template>
	<!-- Vue 2 needs a single root; both dialogs teleport out of it anyway. -->
	<div class="edit-schema">
		<CnSchemaFormDialog
			ref="schemaFormDialog"
			:item="schemaStore.editorSchemaItem"
			:dialogTitle="
				schemaStore.draftMode
					? t('openregister', 'Edit draft')
					: schemaStore.schemaItem?.id
						? t('openregister', 'Edit schema')
						: t('openregister', 'Add schema')
			"
			:availableSchemas="computedAvailableSchemas"
			:availableRegisters="computedAvailableRegisters"
			:inheritedProperties="computedInheritedProperties"
			:userGroups="userGroups"
			:loadingGroups="loadingGroups"
			:availableTags="availableTags"
			:catalogueVocabulary="catalogueVocabulary"
			:objectCount="
				schemaStore.schemaItem?.stats?.objects?.total || objectCount
			"
			showExtendSchema
			showAnalyzeProperties
			showValidateObjects
			showDeleteObjects
			showDelete
			:cancelLabel="t('openregister', 'Cancel')"
			:closeLabel="t('openregister', 'Close')"
			:confirmLabel="
				schemaStore.draftMode
					? t('openregister', 'Save draft')
					: schemaStore.schemaItem?.id
						? t('openregister', 'Save')
						: t('openregister', 'Create')
			"
			:successText="
				schemaStore.draftMode
					? t(
							'openregister',
							'Draft saved. Records are still checked against the published schema.',
						)
					: schemaStore.schemaItem?.id
						? t('openregister', 'Schema successfully updated')
						: t('openregister', 'Schema successfully created')
			"
			:extendSchemaLabel="t('openregister', 'Extend schema')"
			:analyzePropertiesLabel="t('openregister', 'Analyze properties')"
			:validateObjectsLabel="t('openregister', 'Validate objects')"
			:deleteObjectsLabel="t('openregister', 'Delete objects')"
			:deleteLabel="t('openregister', 'Delete')"
			:deleteObjectsTooltip="
				t('openregister', 'Delete all objects in this schema')
			"
			:cannotDeleteTooltip="
				t('openregister', 'Cannot delete: objects are still attached')
			"
			@confirm="onConfirm"
			@close="closeModal"
			@extendSchema="extendSchema"
			@analyzeProperties="analyzeProperties"
			@validateObjects="validateObjects"
			@deleteObjects="deleteObjects"
			@deleteSchema="deleteSchema" />

		<!--
			The server classified the edit as BREAKING and will not apply it until it is
			acknowledged. Without this the edit was simply impossible from this app: the
			store's fetch threw the response body away and the dialog showed
			"HTTP error! status: 409". The wording comes from nc-vue's shared
			describeSchemaChange, so this app and OpenBuild cannot say different things
			about the same refusal.
		-->
		<CnDialog
			v-if="pendingBreaking"
			:name="t('openregister', 'Breaking change')"
			size="normal"
			class="cn-dialog--nested"
			@closing="cancelBreaking">
			<p class="breaking-lead">
				<strong>{{
					t('openregister', 'This change breaks the existing data model:')
				}}</strong>
			</p>
			<ul class="breaking-changes">
				<li v-for="(change, i) in pendingBreaking.changes" :key="`bc-${i}`">
					{{ describeChange(change) }}
				</li>
			</ul>
			<p>
				{{
					t(
						'openregister',
						'Objects already stored under this schema may no longer match it. Save anyway?',
					)
				}}
			</p>
			<template #actions>
				<NcButton
					variant="tertiary"
					:disabled="savingBreaking"
					@click="cancelBreaking">
					{{ t('openregister', 'Back to editing') }}
				</NcButton>
				<NcButton
					variant="warning"
					:disabled="savingBreaking"
					@click="confirmBreaking">
					{{ t('openregister', 'Save anyway') }}
				</NcButton>
			</template>
		</CnDialog>
	</div>
</template>

<script>
import {
	CnDialog,
	CnSchemaFormDialog,
	describeSchemaChange,
	SchemaBreakingChangeError,
} from '@conduction/nextcloud-vue'
import { NcButton } from '@nextcloud/vue'
import { fetchGroupIds, groupOptions } from '../../services/nextcloudGroups.js'
// Imported under another name: the template compiler binds an import before a computed of the same name.
import { catalogueVocabulary as vocabularyOfTheCatalogue } from '../../services/schemaCatalogue.js'
import { schemaObjectCount } from './schemaObjectCount.js'

/**
 * The schema an `allOf` entry names, by id, uuid or slug.
 *
 * @param {object|string} ref The entry: a reference object or the identifier
 * @return {object|undefined} The schema, when the list holds it
 */
function findParentSchema(ref) {
	const schemaId = typeof ref === 'object' ? ref.id : ref
	return schemaStore.schemaList.find(
		(s) => s.id === schemaId || s.uuid === schemaId || s.slug === schemaId,
	)
}

/**
 * The groups offered when the Nextcloud groups cannot be read.
 *
 * @return {Array<object>} The options
 */
function fallbackGroups() {
	return [
		{ id: 'users', displayname: 'All users' },
		{ id: 'editors', displayname: 'Editors' },
		{ id: 'managers', displayname: 'Managers' },
		{ id: 'viewers', displayname: 'Viewers' },
	]
}

/**
 * Why a draft save failed: the API's error, the request's message, or the
 * default.
 *
 * @param {object} error The failure
 * @return {string} The message
 */
function draftSaveError(error) {
	return (
		error?.response?.data?.error
		|| error.message
		|| t('openregister', 'An error occurred while saving the draft')
	)
}

/**
 * The name a schema is offered under: its title, else its name, else its id.
 *
 * @param {object} schema The schema
 * @return {string} The name
 */
function schemaName(schema) {
	return schema.title || schema.name || `Schema ${schema.id}`
}

/**
 * The id a schema option carries: its id, else its uuid, else its slug.
 *
 * @param {object} schema The schema
 * @return {string|number} The id
 */
function schemaOptionId(schema) {
	return schema.id || schema.uuid || schema.slug
}

/**
 * The component reference of a schema: by slug, else title, else id.
 *
 * @param {object} schema The schema
 * @return {string} The reference
 */
function schemaReference(schema) {
	return `#/components/schemas/${schema.slug || schema.title || schema.id}`
}

/**
 * A schema as an option to extend.
 *
 * @param {object} schema The schema
 * @return {object} The option
 */
function extensionOption(schema) {
	const name = schemaName(schema)
	return {
		id: schemaOptionId(schema),
		title: name,
		label: name,
		description: schema.description || schema.summary || '',
		slug: schema.slug,
		properties: schema.properties || {},
		reference: schemaReference(schema),
	}
}

export default {
	name: 'EditSchema',
	components: {
		CnSchemaFormDialog,
		CnDialog,
		NcButton,
	},

	// The schema page opens this editor on a schema read without its stats, so
	// the count the Delete objects and Delete buttons depend on is read here.
	mixins: [schemaObjectCount],

	data() {
		return {
			userGroups: [],
			loadingGroups: false,
			availableTags: [],
			// Set when the server refused the save as a breaking change:
			// `{ schema, changes }`. Drives the acknowledgement dialog.
			pendingBreaking: null,
			savingBreaking: false,
		}
	},

	computed: {
		/**
		 * The closed vocabularies of the dialog's Catalogue tab (classification and update frequency).
		 *
		 * @spec openspec/changes/archive/2026-12-05-modelling-type-catalogue-metadata/tasks.md#4.1
		 * @return {object}
		 */
		catalogueVocabulary() {
			return vocabularyOfTheCatalogue()
		},

		/**
		 * @spec exclude computed display helper listing other schemas for extension
		 */
		computedAvailableSchemas() {
			const currentId = schemaStore.schemaItem?.id
			const currentUuid = schemaStore.schemaItem?.uuid
			const currentSlug = schemaStore.schemaItem?.slug

			return schemaStore.schemaList
				.filter(
					(schema) =>
						schema.id !== currentId
						&& schema.uuid !== currentUuid
						&& schema.slug !== currentSlug,
				)
				.map(extensionOption)
		},

		/**
		 * @spec exclude computed display helper listing registers for select
		 */
		computedAvailableRegisters() {
			return registerStore.registerList.map((register) => ({
				id: register.id,
				label: register.title || register.name || register.id,
			}))
		},

		/**
		 * @spec exclude computed display helper merging inherited schema properties
		 */
		computedInheritedProperties() {
			const allOf = schemaStore.schemaItem?.allOf || []
			if (!allOf.length) return {}

			const merged = {}
			for (const ref of allOf) {
				const parentSchema = findParentSchema(ref)
				if (parentSchema?.properties) {
					Object.assign(merged, parentSchema.properties)
				}
			}
			return merged
		},
	},

	/**
	 * @spec exclude Vue lifecycle hook loading initial modal data
	 */
	mounted() {
		if (schemaStore.schemaItem?.id) {
			this.loadObjectCount()
		}
		this.loadRegistersAndSchemas()
		this.loadUserGroups()
		this.fetchAvailableTags()
	},

	methods: {
		/**
		 * A failed object count needs nothing more here: the mixin marks it in
		 * countFailed, and the server still refuses to delete a populated schema.
		 *
		 * @spec exclude Modal data-load plumbing — the mixin's failure hook.
		 */
		logCountFailure() {},

		/**
		 * @spec exclude form-state loader for registers and schemas
		 */
		async loadRegistersAndSchemas() {
			try {
				if (!registerStore.registerList.length) {
					await registerStore.refreshRegisterList()
				}
				if (!schemaStore.schemaList.length) {
					await schemaStore.refreshSchemaList()
				}
			} catch (error) {
				console.error('Error loading registers and schemas:', error)
			}
		},

		/**
		 * @spec exclude form-state loader for user groups via OCS API
		 */
		async loadUserGroups() {
			this.loadingGroups = true
			try {
				const groups = await fetchGroupIds()
				this.userGroups = groups ? groupOptions(groups) : fallbackGroups()
			} catch (error) {
				console.error('Error loading user groups:', error)
				this.setFallbackGroups()
			} finally {
				this.loadingGroups = false
			}
		},

		/**
		 * @spec exclude form-state fallback group defaults
		 */
		setFallbackGroups() {
			this.userGroups = fallbackGroups()
		},

		/**
		 * @spec exclude form-state loader for available tags
		 */
		async fetchAvailableTags() {
			try {
				this.availableTags = await this.readAvailableTags()
			} catch (error) {
				console.error('Error fetching available tags:', error)
				this.availableTags = []
			}
		},

		/**
		 * @spec exclude form-state loader for available tags
		 * @return {Promise<Array>} The tags, none when the read is refused
		 */
		async readAvailableTags() {
			const response = await fetch('/index.php/apps/openregister/api/v1/tags')
			if (!response.ok) {
				return []
			}
			const tags = await response.json()
			return Array.isArray(tags) ? tags : []
		},

		/**
		 * Save the schema. A breaking change comes back as a question rather than a
		 * failure — see the catch below.
		 *
		 * @param {object} schemaData - The schema payload from the editor.
		 * @param {boolean} [acknowledgeBreaking] - Re-save accepting the breaking change.
		 * @return {Promise<void>}
		 * @spec exclude modal submit handler delegating to schemaStore.saveSchema
		 */
		async onConfirm(schemaData, acknowledgeBreaking = false) {
			// Draft mode holds the edit beside the published schema: no version
			// bump and no breaking-change question until it is published.
			if (schemaStore.draftMode) {
				await this.saveDraft(schemaData)
				return
			}
			try {
				const { response } = await schemaStore.saveSchema(schemaData, {
					acknowledgeBreaking,
				})
				this.showSaveResult(response)
			} catch (error) {
				this.showSaveRefusal(schemaData, error)
			}
		},

		/**
		 * Close any breaking-change question and tell the dialog whether the
		 * server accepted the save.
		 *
		 * @param {Response} response - The save's response.
		 * @return {void}
		 * @spec exclude modal submit handler delegating to schemaStore.saveSchema
		 */
		showSaveResult(response) {
			this.pendingBreaking = null
			this.$refs.schemaFormDialog.setResult({
				success: response.ok,
				error: response.ok ? undefined : 'Failed to save schema',
			})
		},

		/**
		 * Show why a save did not go through: a breaking change becomes a
		 * question, anything else the dialog's error.
		 *
		 * @param {object} schemaData - The schema payload that was saved.
		 * @param {Error} error - Why the save failed.
		 * @return {void}
		 * @spec exclude modal submit handler delegating to schemaStore.saveSchema
		 */
		showSaveRefusal(schemaData, error) {
			// A breaking change is a QUESTION, not a failure: show what the server
			// objected to and let the user decide. Never acknowledge on their behalf —
			// the first save always goes without the flag.
			//
			// The shared contract only raises this when the attempt was NOT already
			// acknowledged, so an acknowledged save that is still refused falls through
			// to the error branch instead of re-opening this prompt forever.
			if (error instanceof SchemaBreakingChangeError) {
				this.pendingBreaking = {
					schema: schemaData,
					changes: error.changes,
				}
				return
			}
			this.pendingBreaking = null
			this.showSaveError(error)
		},

		/**
		 * Show a failed save's message in the schema dialog.
		 *
		 * @param {Error} error - Why the save failed.
		 * @return {void}
		 * @spec exclude modal submit handler delegating to schemaStore.saveSchema
		 */
		showSaveError(error) {
			this.$refs.schemaFormDialog.setResult({
				error:
					error.message
					|| t(
						'openregister',
						'An error occurred while saving the schema',
					),
			})
		},

		/**
		 * Save the edit as the schema's draft.
		 *
		 * @param {object} schemaData - The schema payload from the editor.
		 * @return {Promise<void>}
		 * @spec openspec/specs/runtime-schema-api/spec.md#requirement-req-sdraft-001-a-schema-edit-can-be-held-as-a-draft-until-it-is-published
		 */
		async saveDraft(schemaData) {
			try {
				await schemaStore.saveSchemaDraft({
					...schemaData,
					id: schemaStore.schemaItem?.id,
				})
				this.$refs.schemaFormDialog.setResult({ success: true })
			} catch (error) {
				this.$refs.schemaFormDialog.setResult({
					error: draftSaveError(error),
				})
			}
		},

		/**
		 * Re-save, this time accepting the breaking change.
		 *
		 * @spec exclude modal submit handler delegating to schemaStore.saveSchema
		 */
		async confirmBreaking() {
			const pending = this.pendingBreaking
			if (!pending) return
			this.savingBreaking = true
			try {
				await this.onConfirm(pending.schema, true)
			} finally {
				this.savingBreaking = false
			}
		},

		/**
		 * Abandon the acknowledgement; the editor stays open with the edits intact.
		 *
		 * @spec exclude modal close UI handler
		 */
		cancelBreaking() {
			this.pendingBreaking = null
		},

		/**
		 * Render one flagged change. Shared with OpenBuild's editor so the two apps
		 * describe the same refusal identically.
		 *
		 * @param {object} change - One change descriptor from the server.
		 * @return {string} The description.
		 * @spec exclude pure presentation helper
		 */
		describeChange(change) {
			return describeSchemaChange(change, t)
		},

		/**
		 * @spec exclude modal close UI handler
		 */
		closeModal() {
			schemaStore.setDraftMode(false)
			navigationStore.setModal(false)
			navigationStore.setDialog(false)
		},

		/**
		 * @spec exclude form-state helper seeding an extending schema
		 */
		extendSchema() {
			const currentItem = schemaStore.schemaItem
			const newSchema = {
				title: `Extended ${currentItem.title}`,
				description: `Schema extending ${currentItem.title}`,
				allOf: [currentItem.id],
				properties: {},
				required: [],
			}
			schemaStore.setSchemaItem(newSchema)
		},

		/**
		 * @spec exclude dialog-open UI handler for schema analysis
		 */
		analyzeProperties() {
			navigationStore.setDialog('exploreSchema')
		},

		/**
		 * @spec exclude dialog-open UI handler for object validation
		 */
		validateObjects() {
			navigationStore.setDialog('validateSchema')
		},

		/**
		 * @spec exclude dialog-open UI handler for object deletion
		 */
		deleteObjects() {
			navigationStore.setDialog('deleteSchemaObjects')
		},

		/**
		 * @spec exclude dialog-open UI handler for schema deletion
		 */
		deleteSchema() {
			navigationStore.setDialog('deleteSchema')
		},
	},
}
</script>
