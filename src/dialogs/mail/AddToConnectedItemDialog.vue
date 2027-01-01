<!--
SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
SPDX-License-Identifier: EUPL-1.2
-->
<template>
	<CnDialog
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
			<template v-if="kind === 'task'">
				<NcSelectUsers
					v-model="assignee"
					:options="people"
					:inputLabel="t('openregister', 'Assignee')"
					:loading="searchingPeople"
					data-testid="or-add-to-item-assignee"
					@search="searchPeople" />
				<NcSelect
					v-model="list"
					:options="lists"
					:inputLabel="t('openregister', 'Task list')"
					:clearable="false"
					:disabled="!assignee"
					:loading="loadingLists"
					label="displayName"
					data-testid="or-add-to-item-list" />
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
	</CnDialog>
</template>

<script>
import { CnDialog } from '@conduction/nextcloud-vue'
/**
 * Adds a note, a task (for a person, in one of their task lists the signed-in
 * person may write to, with a due date) or a Deck card to an item the open mail
 * is connected to, with the mail's subject and address in it. Lives in its own
 * file (ADR-004 modal-isolation); the parent opens it by setting `kind` and
 * hears `added` or `cancel`.
 *
 * @spec openspec/specs/mail-sidebar/spec.md
 */
import { getCurrentUser } from '@nextcloud/auth'
import axios from '@nextcloud/axios'
import { showError, showSuccess } from '@nextcloud/dialogs'
import { translate as t } from '@nextcloud/l10n'
import { generateOcsUrl, generateUrl } from '@nextcloud/router'
import {
	NcButton,
	NcLoadingIcon,
	NcSelect,
	NcSelectUsers,
	NcTextArea,
	NcTextField,
} from '@nextcloud/vue'
import EmailOutline from 'vue-material-design-icons/EmailOutline.vue'
import { addRequest } from '../../mail-sidebar/connectedItemActions.js'

/**
 * What a kind of item starts with when the dialog opens for it.
 */
const STARTERS = { card: 'loadBoards', task: 'startTask' }

/**
 * The endpoint that lists the Deck boards.
 *
 * @return {string} The URL
 */
function deckBoardsUrl() {
	return generateUrl('/apps/openregister/api/integrations/deck/boards')
}

export default {
	name: 'AddToConnectedItemDialog',
	components: {
		EmailOutline,
		NcButton,
		CnDialog,
		NcLoadingIcon,
		NcSelect,
		NcSelectUsers,
		NcTextArea,
		NcTextField,
	},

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
			form: formFor(null, {}),
			...deckState(),
			...taskState(),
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
			return addRequest(this.kind, {
				obj: this.item,
				form: {
					...this.form,
					boardId: this.board?.id,
					stackId: this.stack?.id,
					assignee: this.assignee?.id,
					calendarId: this.list?.id,
				},
				mail: this.mail,
			})
		},
	},

	watch: {
		kind: {
			immediate: true,
			handler(kind) {
				this.form = formFor(kind, this.mail)
				const start = STARTERS[kind]
				if (start) this[start]()
			},
		},

		assignee(person) {
			this.list = null
			this.lists = []
			if (person) this.loadLists(person.id)
		},

		board(board) {
			this.stack = null
			this.stacks = []
			if (board) this.loadStacks(board.id)
		},
	},

	beforeUnmount() {
		clearTimeout(this.peopleTimer)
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
				const response = await axios.get(deckBoardsUrl())
				this.boards = listOf(response.data, 'boards')
				const placement = await this.defaultPlacement()
				this.board = pickById(this.boards, placement?.boardId)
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
				const response = await axios.get(
					generateUrl(
						'/apps/openregister/api/integrations/deck/default/{schema}',
						{ schema },
					),
				)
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
				const url = generateUrl(
					'/apps/openregister/api/integrations/deck/boards/{boardId}/stacks',
					{ boardId },
				)
				const response = await axios.get(url)
				this.stacks = listOf(response.data, 'stacks')
				this.stack = pickById(this.stacks, this.pendingStackId)
			} catch {
				this.stacks = []
			}
		},

		/**
		 * A task is for the signed-in person by default.
		 */
		startTask() {
			const me = meOption()
			this.people = me ? [me] : []
			this.assignee = me
		},

		/**
		 * The people whose name or id matches, from the autocomplete any
		 * signed-in user may ask; the signed-in person stays first.
		 *
		 * @param {string} term What was typed.
		 */
		searchPeople(term) {
			clearTimeout(this.peopleTimer)
			this.peopleTimer = setTimeout(() => this.findPeople(term), 250)
		},

		/**
		 * Run the people search now.
		 *
		 * @param {string} term What was typed.
		 */
		async findPeople(term) {
			const me = meOption()
			const query = (term || '').trim()
			const mine = mineFor(me, query)
			if (query.length < 2) {
				this.people = mine
				return
			}
			this.searchingPeople = true
			try {
				this.people = await peopleFor(query, me)
			} finally {
				this.searchingPeople = false
			}
		},

		/**
		 * The task lists of a person that the signed-in person may write to; the
		 * first one picked. For someone who shared no list, the signed-in
		 * person's own lists: the task goes there with the assignee set.
		 *
		 * @param {string} uid The assignee.
		 */
		async loadLists(uid) {
			this.loadingLists = true
			try {
				const lists = await writableLists(uid)
				if (this.assignee?.id !== uid) return
				this.lists = lists
				this.list = lists[0] || null
			} catch {
				this.lists = []
			} finally {
				this.loadingLists = false
			}
		},

		async save() {
			const request = this.request
			if (!request) return
			this.saving = true
			const title = this.name
			try {
				await axios.post(request.url, request.body)
				showSuccess(t('openregister', 'Added to {title}', { title }))
				this.$emit('added', this.kind)
			} catch {
				showError(t('openregister', 'Could not add to {title}', { title }))
			} finally {
				this.saving = false
			}
		},
	},
}

/**
 * An empty form for a kind of item; a card or task is titled after the mail.
 *
 * @param {string|null} kind The kind of item.
 * @param {object} mail The open mail.
 * @return {{text: string, title: string, due: string}}
 */
function formFor(kind, mail) {
	const titled = kind && kind !== 'note'
	return { text: '', title: titled ? mail.subject || '' : '', due: '' }
}

/**
 * The Deck pickers before anything is loaded.
 *
 * @return {object}
 */
function deckState() {
	return { boards: [], stacks: [], board: null, stack: null, loadingBoards: false }
}

/**
 * The task pickers before anything is loaded.
 *
 * @return {object}
 */
function taskState() {
	return {
		assignee: null,
		people: [],
		searchingPeople: false,
		lists: [],
		list: null,
		loadingLists: false,
	}
}

/**
 * The autocomplete query for people, up to ten, without the search text.
 *
 * @type {object}
 */
const PEOPLE_SEARCH = {
	itemType: ' ',
	itemId: ' ',
	'shareTypes[]': 0,
	limit: 10,
}

/**
 * The people the autocomplete finds for what was typed, without the signed-in person.
 *
 * @param {string} query What was typed, trimmed.
 * @param {string|undefined} myId The signed-in person's id.
 * @return {Promise<Array<object>>}
 */
async function autocompletePeople(query, myId) {
	const response = await axios.get(generateOcsUrl('core/autocomplete/get'), {
		params: { search: query, ...PEOPLE_SEARCH },
		headers: { 'OCS-APIRequest': 'true' },
	})
	return (response.data?.ocs?.data || [])
		.filter((entry) => entry.id && entry.id !== myId)
		.map((entry) =>
			personOption({ uid: entry.id, displayName: entry.label || entry.id }),
		)
}

/**
 * The options for what was typed: the signed-in person when they match, then
 * the people found; only the former when the search fails.
 *
 * @param {string} query What was typed, trimmed.
 * @param {object|null} me The signed-in person's option.
 * @return {Promise<Array<object>>}
 */
async function peopleFor(query, me) {
	const mine = mineFor(me, query)
	try {
		return [...mine, ...(await autocompletePeople(query, me?.id))]
	} catch {
		return mine
	}
}

/**
 * The task lists a task for a person can go to: theirs, or for someone who
 * shared none, the signed-in person's own.
 *
 * @param {string} uid The assignee.
 * @return {Promise<Array<object>>}
 */
async function writableLists(uid) {
	const lists = await fetchLists(uid)
	const me = getCurrentUser()?.uid
	if (lists.length === 0 && uid !== me) {
		return fetchLists(me)
	}
	return lists
}

/**
 * The task lists of a person the signed-in person may write to.
 *
 * @param {string} uid The person.
 * @return {Promise<Array<object>>}
 */
async function fetchLists(uid) {
	const response = await axios.get(
		generateUrl('/apps/openregister/api/integrations/tasks/lists'),
		{ params: { user: uid } },
	)
	return Array.isArray(response.data) ? response.data : []
}

/**
 * A person as the user picker shows one: avatar, name and a second line.
 *
 * @param {object} person The person.
 * @param {string} person.uid The user id.
 * @param {string} person.displayName The name.
 * @param {string} [person.subname] The second line.
 * @return {object}
 */
function personOption({ uid, displayName, subname = '' }) {
	return { id: uid, user: uid, displayName, subname, label: displayName }
}

/**
 * The signed-in person as an option, marked as "You".
 *
 * @return {object|null}
 */
function meOption() {
	const me = getCurrentUser()
	if (!me?.uid) return null
	return personOption({
		uid: me.uid,
		displayName: me.displayName || me.uid,
		subname: t('openregister', 'You'),
	})
}

/**
 * The signed-in person's option, as long as what was typed is empty or matches them.
 *
 * @param {object|null} me The signed-in person's option.
 * @param {string} query What was typed, trimmed.
 * @return {Array<object>}
 */
function mineFor(me, query) {
	return me && (!query || matches(me, query)) ? [me] : []
}

/**
 * Whether a person's name or id contains what was typed.
 *
 * @param {object} person The option.
 * @param {string} query What was typed.
 * @return {boolean}
 */
function matches(person, query) {
	const needle = query.toLowerCase()
	return (
		person.displayName.toLowerCase().includes(needle)
		|| person.id.toLowerCase().includes(needle)
	)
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

/**
 * The entry with the given id, else the first one, else null.
 *
 * @spec exclude Selection helper for the Deck pickers.
 * @param {Array<object>} list The entries.
 * @param {number|undefined} id The wanted id.
 * @return {object|null}
 */
function pickById(list, id) {
	return list.find((entry) => entry.id === id) || list[0] || null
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
