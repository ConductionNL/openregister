<template>
	<div class="view-presentation-switch" data-testid="view-presentation-switch">
		<NcButton
			variant="secondary"
			data-testid="view-presentation-switch-open"
			@click="openDialog">
			{{ t('openregister', 'Presentation') }}
		</NcButton>
		<NcButton
			v-if="sessionOnly"
			variant="primary"
			data-testid="view-presentation-save-as-new"
			@click="openSaveAsNew">
			{{ t('openregister', 'Save as new view') }}
		</NcButton>

		<CnDialog
			v-if="dialog === 'switch'"
			:name="t('openregister', 'Presentation')"
			size="normal"
			@closing="dialog = null">
			<CnViewPresentationPicker
				:schema="schema"
				:value="draft"
				:errors="errors"
				:disabled="busy"
				@input="onDraft" />
			<template #actions>
				<NcButton @click="dialog = null">
					{{ t('openregister', 'Cancel') }}
				</NcButton>
				<NcButton
					variant="primary"
					:disabled="busy"
					data-testid="view-presentation-apply"
					@click="apply">
					{{ t('openregister', 'Show') }}
				</NcButton>
			</template>
		</CnDialog>

		<CnDialog
			v-if="dialog === 'saveAsNew'"
			:name="t('openregister', 'Save as new view')"
			size="small"
			@closing="dialog = null">
			<NcTextField
				:modelValue="newName"
				:label="t('openregister', 'Name')"
				data-testid="view-presentation-new-name"
				@update:modelValue="newName = $event" />
			<template #actions>
				<NcButton @click="dialog = null">
					{{ t('openregister', 'Cancel') }}
				</NcButton>
				<NcButton
					variant="primary"
					:disabled="busy || newName.trim() === ''"
					data-testid="view-presentation-new-save"
					@click="saveAsNew">
					{{ t('openregister', 'Save') }}
				</NcButton>
			</template>
		</CnDialog>
	</div>
</template>

<script>
import { CnDialog, CnViewPresentationPicker } from '@conduction/nextcloud-vue'
import { getCurrentUser } from '@nextcloud/auth'
import { showError } from '@nextcloud/dialogs'
import { translate as t } from '@nextcloud/l10n'
import { NcButton, NcTextField } from '@nextcloud/vue'
import {
	presentationErrorsFrom,
	saveFailureMessage,
} from '../../modals/view/presentationErrors.js'
import { objectStore, viewsStore } from '../../store/store.js'
import { newViewFrom, switchPresentation } from './presentationSwitch.js'

/**
 * The Tables page's control for the open view's presentation (design D-3):
 * an editor's switch is saved on the view, a reader's switch changes this
 * page only and offers "Save as new view".
 *
 * @spec openspec/specs/saved-search-views/spec.md#requirement-the-tables-page-switches-the-open-views-presentation-req-view-pres-07
 */
export default {
	name: 'ViewPresentationSwitch',

	components: { CnViewPresentationPicker, NcButton, CnDialog, NcTextField },

	props: {
		/** The open view. */
		view: { type: Object, required: true },
		/** The presentation the page shows now (the view's, or this session's). */
		presentation: { type: Object, default: () => ({ viewType: 'table' }) },
		/** Whether the shown presentation is a session-only switch. */
		sessionOnly: { type: Boolean, default: false },
	},

	emits: ['session'],

	data() {
		return { dialog: null, draft: null, errors: {}, busy: false, newName: '' }
	},

	computed: {
		schema() {
			return objectStore.searchSchema || null
		},
	},

	methods: {
		t,

		/**
		 * Open the picker on the presentation shown now.
		 *
		 * @spec openspec/changes/archive/2026-12-05-saved-view-presentation-picker/tasks.md#2.3
		 * @return {void}
		 */
		openDialog() {
			this.draft = { ...(this.presentation || { viewType: 'table' }) }
			this.errors = {}
			this.dialog = 'switch'
		},

		/**
		 * Keep the picker's choice and clear an earlier refusal.
		 *
		 * @param {object} presentation The chosen presentation
		 * @spec openspec/changes/archive/2026-12-05-saved-view-presentation-picker/tasks.md#2.3
		 * @return {void}
		 */
		onDraft(presentation) {
			this.draft = presentation
			this.errors = {}
		},

		/**
		 * Save the switch for an editor, or show it for this page only for a
		 * reader. A refusal stays in the dialog under the field it names.
		 *
		 * @spec openspec/changes/archive/2026-12-05-saved-view-presentation-picker/tasks.md#2.3
		 * @return {Promise<void>}
		 */
		async apply() {
			this.busy = true
			try {
				const result = await switchPresentation(this.switchRequest())
				this.$emit('session', result.session)
				this.dialog = null
			} catch (error) {
				this.errors = presentationErrorsFrom(saveFailureMessage(error))
			} finally {
				this.busy = false
			}
		},

		/**
		 * What {@link switchPresentation} needs: the view, the drafted presentation,
		 * the current user and how to save the view.
		 *
		 * @spec openspec/changes/archive/2026-12-05-saved-view-presentation-picker/tasks.md#2.3
		 * @return {object} The request.
		 */
		switchRequest() {
			return {
				view: this.view,
				presentation: this.draft,
				uid: getCurrentUser()?.uid ?? null,
				updateView: (id, data) => viewsStore.updateView(id, data),
			}
		},

		/**
		 * Ask for a name for the new view.
		 *
		 * @spec openspec/changes/archive/2026-12-05-saved-view-presentation-picker/tasks.md#2.3
		 * @return {void}
		 */
		openSaveAsNew() {
			this.newName = this.view.name || ''
			this.dialog = 'saveAsNew'
		},

		/**
		 * Save the open search with the session presentation as a new private
		 * view, and open it.
		 *
		 * @spec openspec/changes/archive/2026-12-05-saved-view-presentation-picker/tasks.md#2.3
		 * @return {Promise<void>}
		 */
		/**
		 * The view to create: the current one with the chosen presentation and name.
		 *
		 * @spec exclude helper of saveAsNew
		 * @return {object} The new view
		 */
		newView() {
			const fields = { presentation: this.presentation, name: this.newName }
			return newViewFrom(this.view, fields)
		},

		async saveAsNew() {
			this.busy = true
			try {
				const created = await viewsStore.createView(this.newView())
				viewsStore.setActiveView(created)
				this.$emit('session', null)
				this.dialog = null
			} catch (error) {
				showError(saveFailureMessage(error))
			} finally {
				this.busy = false
			}
		},
	},
}
</script>

<style scoped>
.view-presentation-switch {
	display: flex;
	gap: 8px;
	align-items: center;
	padding: 8px 16px 0;
	/* Clear Nextcloud's navigation toggle, which sits over the content's top-left corner. */
	padding-inline-start: calc(var(--default-clickable-area, 34px) + 16px);
}
</style>
