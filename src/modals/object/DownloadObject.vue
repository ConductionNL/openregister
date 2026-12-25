<script setup>
import { translate as t } from '@nextcloud/l10n'
import { navigationStore, objectStore } from '../../store/store.js'
</script>

<template>
	<CnDialog
		v-if="navigationStore.modal === 'downloadObject'"
		:name="
			objectName(objectStore.objectItem)
				? t('openregister', 'Download {name}', {
						name: objectName(objectStore.objectItem),
					})
				: t('openregister', 'Download object')
		"
		size="normal"
		noClose>
		<NcNoteCard v-if="success" type="success">
			<p>{{ t('openregister', 'Object successfully downloaded') }}</p>
		</NcNoteCard>
		<NcNoteCard v-if="error" type="error">
			<p>{{ error }}</p>
		</NcNoteCard>

		<template #actions>
			<CloseCancelButton :success="success" @click="closeDialog" />
		</template>

		<div v-if="!success" class="formContainer">
			<div class="json-editor">
				<label>{{ t('openregister', 'Object (JSON)') }}</label>
				<div :class="`codeMirrorContainer ${getTheme()}`">
					<CodeMirror
						v-model="objectItem.object"
						:basic="true"
						placeholder='{ "key": "value" }'
						:dark="getTheme() === 'dark'"
						:linter="jsonParseLinter()"
						:lang="json()"
						:tabSize="2" />
				</div>
			</div>
		</div>
	</CnDialog>
</template>

<script>
import { json, jsonParseLinter } from '@codemirror/lang-json'
import { CnDialog } from '@conduction/nextcloud-vue'
import { NcNoteCard } from '@nextcloud/vue'
import CodeMirror from 'vue-codemirror6'
import CloseCancelButton from '../../components/shared/CloseCancelButton.vue'
import { getTheme } from '../../services/getTheme.js'
import { settleConfirmRequest } from '../shared/confirmDialogState.js'
import { objectName as nameOf } from './objectName.js'

export default {
	name: 'DownloadObject',
	components: {
		// components
		CnDialog,
		NcNoteCard,
		CodeMirror,
		// icons
		CloseCancelButton,
	},

	data() {
		return {
			// store
			objectStore,
			navigationStore,
			// state
			success: null,
			loading: false,
			error: false,
			closeModalTimeout: null,
		}
	},

	/**
	 * @spec exclude Vue mounted() hook auto-starting the download when an object is set; modal init plumbing.
	 */
	mounted() {
		if (objectStore.objectItem?.id) {
			this.downloadObject()
		}
	},

	methods: {
		json,
		jsonParseLinter,
		getTheme,
		objectName: nameOf,
		/**
		 * @spec openspec/specs/entity-management-modals/spec.md
		 */
		closeDialog() {
			navigationStore.setModal(false)
			clearTimeout(this.closeModalTimeout)
			this.success = null
			this.loading = false
			this.error = false
		},

		/**
		 * @spec exclude Download handler delegating to objectStore.downloadObject; entity export lives in the store, this is modal orchestration plumbing.
		 */
		downloadObject() {
			this.loading = true
			return settleConfirmRequest(this, {
				// Started inside the chain, so a store call that throws is shown
				// like any other failure.
				request: Promise.resolve()
					.then(() => objectStore.downloadObject(objectStore.objectItem))
					.then((response) => ({ response })),
				failure: 'An error occurred while downloading the object',
			})
		},
	},
}
</script>

<style scoped lang="scss">
@use '../../styles/modals.scss' as *;

.json-editor {
	position: relative;
	margin-bottom: 2.5rem;
}

.json-editor label {
	display: block;
	margin-bottom: 0.5rem;
	font-weight: bold;
}

/* CodeMirror */
.codeMirrorContainer {
	margin-block-start: 6px;
}

@include code-mirror-container-deep-cm-content;

@include code-mirror-editor;

@include code-mirror-theme;
</style>
