<!--
SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
SPDX-License-Identifier: EUPL-1.2
-->
<template>
	<NcDialog
		v-if="kind"
		:name="heading"
		size="small"
		class="or-add-to-item-dialog"
		@closing="!saving && $emit('cancel')">
		<NcTextArea
			v-if="kind === 'note'"
			v-model="form.text"
			:label="t('openregister', 'Note')"
			resize="vertical"
			rows="4"
			data-testid="or-add-to-item-text" />
		<template v-else>
			<NcTextField
				v-model="form.title"
				:label="t('openregister', 'Title')"
				data-testid="or-add-to-item-title" />
			<template v-if="kind === 'card'">
				<NcSelect
					v-model="board"
					:options="boards"
					:inputLabel="t('openregister', 'Deck')"
					:clearable="false"
					:loading="loadingBoards"
					label="title"
					data-testid="or-add-to-item-board" />
				<NcSelect
					v-model="stack"
					:options="stacks"
					:inputLabel="t('openregister', 'List')"
					:clearable="false"
					:disabled="!board"
					label="title"
					data-testid="or-add-to-item-stack" />
			</template>
			<NcTextField
				v-model="form.due"
				type="date"
				:label="t('openregister', 'Due')"
				data-testid="or-add-to-item-due" />
		</template>
		<p v-if="mail.subject" class="or-add-to-item-dialog__mail">
			<EmailOutline :size="16" />
			<span>{{ mail.subject }}</span>
		</p>

		<template #actions>
			<NcButton :disabled="saving" @click="$emit('cancel')">
				{{ t('openregister', 'Cancel') }}
			</NcButton>
			<NcButton
				variant="primary"
				:disabled="saving || !request"
				data-testid="or-add-to-item-save"
				@click="save">
				<template #icon>
					<NcLoadingIcon v-if="saving" :size="20" />
				</template>
				{{ t('openregister', 'Add') }}
			</NcButton>
		</template>
	</NcDialog>
</template>

<script>
/**
 * Adds a note, a task with a due date or a Deck card to an item the open mail
 * is connected to, with the mail's subject and address in it. Lives in its own
 * file (ADR-004 modal-isolation); the parent opens it by setting `kind` and
 * hears `added` or `cancel`.
 *
 * @spec openspec/specs/mail-sidebar/spec.md
 */
import axios from '@nextcloud/axios'
import { showError, showSuccess } from '@nextcloud/dialogs'
import { translate as t } from '@nextcloud/l10n'
import { generateUrl } from '@nextcloud/router'
import { NcButton, NcDialog, NcLoadingIcon, NcSelect, NcTextArea, NcTextField } from '@nextcloud/vue'
import EmailOutline from 'vue-material-design-icons/EmailOutline.vue'
import { addRequest } from '../../mail-sidebar/connectedItemActions.js'

export default {
	name: 'AddToConnectedItemDialog',
	components: { EmailOutline, NcButton, NcDialog, NcLoadingIcon, NcSelect, NcTextArea, NcTextField },

	props: {
		/** 'note', 'task' or 'card'; null keeps the dialog closed. */
		kind: { type: String, default: null },
		/** The connected item. */
		item: { type: Object, default: null },
		/** Its display name. */
		name: { type: String, default: '' },
		/** The open mail: subject and url. */
		mail: { type: Object, default: () => ({}) },
	},

	emits: ['added', 'cancel'],

	data() {
		return {
			form: { text: '', title: '', due: '' },
			boards: [],
			stacks: [],
			board: null,
			stack: null,
			loadingBoards: false,
			saving: false,
		}
	},

	computed: {
		heading() {
			if (this.kind === 'note') return t('openregister', 'Add note')
			if (this.kind === 'task') return t('openregister', 'Add task')
			return t('openregister', 'Add card')
		},

		request() {
			return addRequest(this.kind, this.item, {
				...this.form,
				boardId: this.board?.id,
				stackId: this.stack?.id,
			}, this.mail)
		},
	},

	watch: {
		kind: {
			immediate: true,
			handler(kind) {
				this.form = { text: '', title: kind && kind !== 'note' ? (this.mail.subject || '') : '', due: '' }
				if (kind === 'card') this.loadBoards()
			},
		},

		board(board) {
			this.stack = null
			this.stacks = []
			if (board) this.loadStacks(board.id)
		},
	},

	methods: {
		t,

		/**
		 * The Deck boards the person can use, with the board and list last used
		 * for this kind of item picked.
		 */
		async loadBoards() {
			this.loadingBoards = true
			try {
				const response = await axios.get(generateUrl('/apps/openregister/api/integrations/deck/boards'))
				this.boards = listOf(response.data, 'boards')
				const placement = await this.defaultPlacement()
				this.board = this.boards.find((b) => b.id === placement?.boardId) || this.boards[0] || null
				this.pendingStackId = placement?.stackId || null
			} catch {
				this.boards = []
			} finally {
				this.loadingBoards = false
			}
		},

		/**
		 * The board and list a card for this kind of item went to last time.
		 *
		 * @return {Promise<object|null>}
		 */
		async defaultPlacement() {
			const schema = this.item?.schemaSlug || this.item?.schema
			if (!schema) return null
			try {
				const response = await axios.get(generateUrl('/apps/openregister/api/integrations/deck/default/{schema}', { schema }))
				return response.data?.boardId ? response.data : null
			} catch {
				return null
			}
		},

		/**
		 * The lists of a board, the first or the remembered one picked.
		 *
		 * @param {number} boardId The board.
		 */
		async loadStacks(boardId) {
			try {
				const response = await axios.get(generateUrl('/apps/openregister/api/integrations/deck/boards/{boardId}/stacks', { boardId }))
				this.stacks = listOf(response.data, 'stacks')
				this.stack = this.stacks.find((s) => s.id === this.pendingStackId) || this.stacks[0] || null
			} catch {
				this.stacks = []
			}
		},

		async save() {
			const request = this.request
			if (!request) return
			this.saving = true
			try {
				await axios.post(request.url, request.body)
				showSuccess(t('openregister', 'Added to {title}', { title: this.name }))
				this.$emit('added', this.kind)
			} catch {
				showError(t('openregister', 'Could not add to {title}', { title: this.name }))
			} finally {
				this.saving = false
			}
		},
	},
}

/**
 * A list from an integration response, bare or wrapped.
 *
 * @param {*} data The response body.
 * @param {string} key The wrapping key.
 * @return {Array<object>}
 */
function listOf(data, key) {
	if (Array.isArray(data)) return data
	if (Array.isArray(data?.[key])) return data[key]
	if (Array.isArray(data?.results)) return data.results
	return []
}
</script>

<style scoped>
.or-add-to-item-dialog :deep(.input-field),
.or-add-to-item-dialog :deep(.v-select) {
	margin-block-end: calc(var(--default-grid-baseline) * 2);
}

.or-add-to-item-dialog__mail {
	display: flex;
	align-items: center;
	gap: var(--default-grid-baseline);
	color: var(--color-text-maxcontrast);
}
</style>
