<!--
  SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
  SPDX-License-Identifier: EUPL-1.2
-->

<!--
  The "Add to object" and "Save chat to object" picker: search the objects the
  caller may save a file into, by title, and attach the file (or save the Talk
  conversation as a text file) to the one they pick.

  The offer is the server's (`/api/files/attach-targets`): only schemas the
  caller may change and that hold files are searched. `targets` narrows it to a
  consuming app's `fileActions.attachTargets`; it never widens it. Given `app`
  instead, the picker reads that declaration from the app's manifest.

  @spec openspec/specs/file-actions/spec.md
-->
<template>
	<CnDialog
		:name="dialogName"
		size="normal"
		class="or-attach-dialog"
		@closing="$emit('close', attached)">
		<NcTextField
			v-model="search"
			:label="t('openregister', 'Search objects')"
			:disabled="saving"
			@update:modelValue="onSearch" />

		<p v-if="error" class="or-attach-dialog__error" role="alert">
			{{ error }}
		</p>

		<NcLoadingIcon v-if="loading" />

		<ul v-else-if="results.length > 0" class="or-attach-dialog__results">
			<li v-for="result in results" :key="result.objectUuid">
				<NcButton
					variant="tertiary"
					alignment="start"
					wide
					:disabled="saving"
					@click="attach(result)">
					<span class="or-attach-dialog__title">{{ result.title }}</span>
					<span class="or-attach-dialog__where">{{
						labelOf(result)
					}}</span>
				</NcButton>
			</li>
		</ul>

		<p v-else-if="searched" class="or-attach-dialog__empty">
			{{ t('openregister', 'No objects found') }}
		</p>
	</CnDialog>
</template>

<script>
import { CnDialog } from '@conduction/nextcloud-vue'
import axios from '@nextcloud/axios'
import { translate as t } from '@nextcloud/l10n'
import { generateUrl } from '@nextcloud/router'
import { NcButton, NcLoadingIcon, NcTextField } from '@nextcloud/vue'
import { loadDeclaredAttachTargets } from '../../services/attachTargets.js'

/** How long typing must pause before the picker searches, in ms. */
export const SEARCH_DELAY = 300

/**
 * The route that attaches a file to (or saves a chat on) a picked object.
 *
 * @param {{objectUuid: string, schema: string, register: string}} result The picked object
 * @param {string} route `attach` or `chat`
 * @return {string}
 */
function objectFilesUrl(result, route) {
	return generateUrl(
		'/apps/openregister/api/v1/objects/{register}/{schema}/{id}/files/' + route,
		{
			register: result.register,
			schema: result.schema,
			id: result.objectUuid,
		},
	)
}

export default {
	name: 'AttachToObjectDialog',
	components: { NcButton, CnDialog, NcLoadingIcon, NcTextField },
	props: {
		/** The Files node id to attach (a file, or a folder of files); null when saving a chat. */
		nodeId: {
			type: Number,
			default: null,
		},

		/** A Talk conversation to save as a text file: `{ conversation, messages }`; null when attaching a node. */
		chat: {
			type: Object,
			default: null,
		},

		/** A consuming app's `fileActions.attachTargets` (schema slugs), or null. */
		targets: {
			type: Array,
			default: null,
		},

		/** A consuming app whose manifest's `fileActions.attachTargets` narrows the picker, when `targets` is not given. */
		app: {
			type: String,
			default: null,
		},
	},

	emits: ['close'],
	data() {
		return {
			search: '',
			results: [],
			offered: [],
			loading: false,
			searched: false,
			saving: false,
			error: '',
			attached: null,
			timer: null,
			declared: undefined,
		}
	},

	computed: {
		/**
		 * The dialog's title: what the pick will do.
		 *
		 * @return {string}
		 */
		dialogName() {
			return this.chat
				? t('openregister', 'Save chat to object')
				: t('openregister', 'Add to object')
		},
	},

	beforeUnmount() {
		clearTimeout(this.timer)
	},

	methods: {
		t,
		/**
		 * Search after typing pauses.
		 *
		 * @return {void}
		 */
		onSearch() {
			clearTimeout(this.timer)
			this.timer = setTimeout(() => this.find(), SEARCH_DELAY)
		},

		/**
		 * Ask the server which objects match the typed title.
		 *
		 * @return {Promise<void>}
		 */
		async find() {
			const search = this.search.trim()
			if (search === '') {
				this.results = []
				this.searched = false
				return
			}
			await this.lookUp(search)
		},

		/**
		 * Ask the server for the objects matching a non-empty search, and show them.
		 *
		 * @param {string} search The trimmed search
		 * @return {Promise<void>}
		 */
		async lookUp(search) {
			this.loading = true
			this.error = ''
			try {
				this.showMatches(await this.fetchMatches(search))
			} catch {
				this.results = []
				this.error = this.failureText()
			} finally {
				this.loading = false
				this.searched = true
			}
		},

		/**
		 * Show the server's answer to a search.
		 *
		 * @spec exclude UI plumbing
		 * @param {{targets?: Array<object>, results?: Array<object>}|null} data The answer
		 * @return {void}
		 */
		showMatches(data) {
			this.offered = data?.targets ?? []
			this.results = data?.results ?? []
		},

		/**
		 * The text shown when the file could not be added.
		 *
		 * @spec exclude UI plumbing
		 * @return {string} The text
		 */
		failureText() {
			return t('openregister', 'The file could not be added to the object.')
		},

		/**
		 * The server's answer to a search: the offered targets and the matching
		 * objects, within the narrowing when there is one.
		 *
		 * @param {string} search The trimmed search
		 * @return {Promise<{targets?: Array<object>, results?: Array<object>}|null>}
		 */
		async fetchMatches(search) {
			const targets = await this.narrowing()
			const params =
				targets === null
					? { search }
					: { search, targets: targets.join(',') }
			const { data } = await axios.get(
				generateUrl('/apps/openregister/api/v1/files/attach-targets'),
				{ params },
			)
			return data
		},

		/**
		 * The schema slugs the offer is narrowed to, or null for the whole offer.
		 *
		 * `targets` wins; otherwise the `app`'s manifest declaration, read once.
		 *
		 * @return {Promise<string[]|null>}
		 */
		async narrowing() {
			if (Array.isArray(this.targets) && this.targets.length > 0) {
				return this.targets
			}
			if (!this.app) {
				return null
			}
			if (this.declared === undefined) {
				this.declared = await loadDeclaredAttachTargets(this.app)
			}
			return this.declared
		},

		/**
		 * The schema label a result is shown with.
		 *
		 * @param {{schema: string}} result The result
		 * @return {string}
		 */
		labelOf(result) {
			return (
				this.offered.find((target) => target.schema === result.schema)?.label
				?? result.schema
			)
		},

		/**
		 * Attach the node (or save the chat) to the picked object, then close.
		 *
		 * @param {{objectUuid: string, schema: string, register: string, title: string}} result The picked object
		 * @return {Promise<void>}
		 */
		async attach(result) {
			this.saving = true
			this.error = ''
			try {
				this.attached = this.chat
					? await this.saveChat(result)
					: await this.attachNode(result)
				this.$emit('close', this.attached)
			} catch (e) {
				this.error = e?.response?.data?.error ?? this.failureText()
			} finally {
				this.saving = false
			}
		},

		/**
		 * Save the chat as a text file on the picked object.
		 *
		 * @param {{objectUuid: string, schema: string, register: string}} result The picked object
		 * @return {Promise<{object: object, attached: Array<object>, skipped: number}>}
		 */
		async saveChat(result) {
			// The chat route answers the one transcript file it wrote.
			const { data } = await axios.post(objectFilesUrl(result, 'chat'), {
				conversation: this.chat.conversation ?? '',
				messages: this.chat.messages ?? [],
			})
			return { object: result, attached: data ? [data] : [], skipped: 0 }
		},

		/**
		 * Attach the node to the picked object.
		 *
		 * @param {{objectUuid: string, schema: string, register: string}} result The picked object
		 * @return {Promise<object>} The picked object with the server's answer
		 */
		async attachNode(result) {
			const { data } = await axios.post(objectFilesUrl(result, 'attach'), {
				nodeId: this.nodeId,
			})
			return { object: result, ...data }
		},
	},
}
</script>

<style scoped>
.or-attach-dialog__results {
	list-style: none;
	margin: 8px 0 0;
	padding: 0;
	max-height: 50vh;
	overflow-y: auto;
}

.or-attach-dialog__title {
	font-weight: bold;
}

.or-attach-dialog__where {
	margin-inline-start: 8px;
	color: var(--color-text-maxcontrast);
}

.or-attach-dialog__error {
	color: var(--color-error-text);
}

.or-attach-dialog__empty {
	color: var(--color-text-maxcontrast);
}
</style>
