<template>
	<div class="or-tab-actions">
		<div v-if="loading" class="or-tab-loading">
			{{ t('openregister', 'Loading…') }}
		</div>
		<div v-else-if="schemas.length === 0" class="or-tab-empty">
			{{
				t(
					'openregister',
					'There is nothing set up to connect this email to yet.',
				)
			}}
		</div>
		<ConnectRow
			v-else
			ref="row"
			:term="term"
			:groups="resultGroups"
			:loading="searchingAll"
			:searched="searchedTerm"
			:createables="createables"
			:busy="busyText"
			@update:term="term = $event"
			@search="searchAll"
			@link="linkObject($event.schema, $event.object)"
			@create="openCreate" />

		<CreateConnectedObjectDialog
			:show="createDialog.show"
			:schema="createDialog.schema"
			:initialData="createDialog.data"
			:register="
				createDialog.schema ? registerCache[createDialog.schema.id] : null
			"
			:saving="createSaving"
			@cancel="closeCreate"
			@confirm="submitCreate" />
	</div>
</template>

<script>
import axios from '@nextcloud/axios'
import { showError, showSuccess } from '@nextcloud/dialogs'
/**
 * @spec openspec/specs/mail-sidebar/spec.md#requirement-link-and-unlink-actions-from-the-sidebar
 */
import { translate as t } from '@nextcloud/l10n'
import { generateUrl } from '@nextcloud/router'
import CreateConnectedObjectDialog from '../../dialogs/mail/CreateConnectedObjectDialog.vue'
import ConnectRow from './ConnectRow.vue'
import { createDialogFor } from '../createDialogs.js'
import { displayNameOf } from '../displayNames.js'
import { objectHandler, objectIdentifier, objectStatus } from '../objectRow.js'
import { offeredFirst, schemaTitle } from '../schemaTitles.js'
import { itemName } from '../sentenceName.js'

/**
 * Fetch the registers that hold the given schemas, to find the register of each schema.
 *
 * The server answers only the registers holding one of the schemas (`schema[]`), so the
 * panel does not read every register on every Mail page.
 *
 * @param {Array<object>} schemas The schemas the panel offers.
 * @return {Promise<object>} The axios response.
 * @spec openspec/specs/mail-sidebar/spec.md#requirement-the-mail-panel-reads-only-the-schemas-linked-to-mail
 */
function fetchRegisters(schemas) {
	return axios.get(generateUrl('/apps/openregister/api/v1/registers'), {
		params: { _limit: 500, schema: schemas.map((schema) => schema.id) },
	})
}

/**
 * Whether a schema lists mail among its linked types. Kept on the client too, so a
 * server that ignores `linkedType` still yields only the mail-linked schemas.
 *
 * @param {object} schema The schema.
 * @return {boolean}
 * @spec openspec/specs/mail-sidebar/spec.md#requirement-the-mail-panel-reads-only-the-schemas-linked-to-mail
 */
function isMailLinked(schema) {
	return (schema.configuration?.linkedTypes || []).includes('mail')
}

/** The most matches shown per kind of item. */
export const PER_KIND = 5

/**
 * The search state of the tab: the typed words, the matches per schema id,
 * and the words of the last finished search (for "nothing matches").
 *
 * @return {object} Fresh search state
 */
function searchState() {
	return {
		term: '',
		searchResults: {},
		searchingAll: false,
		searchedTerm: '',
		searchRun: 0,
	}
}

/**
 * The connect and create state of the tab: lookups, the object being
 * connected (shown as the row's busy line), handler display names by user id
 * ('' while being read), and the create-object dialog.
 *
 * @return {object} Fresh connect state
 */
function connectState() {
	return {
		registerCache: {},
		creating: {},
		linking: null,
		names: {},
		envelopeCache: {},
		createDialog: { show: false, schema: null, data: {} },
		createSaving: false,
	}
}

// The keys an object may carry its display name under, most specific first.
const NAME_KEYS = ['_name', 'title', 'name', 'naam']

/**
 * The name to show for an object.
 *
 * @param {object} obj The object.
 * @return {string} Its name, or its id.
 */
function nameOf(obj) {
	return (
		obj['@self']?.name
		|| NAME_KEYS.map((key) => obj[key]).find(Boolean)
		|| obj.id
	)
}

/**
 * Load the mail-linked schemas, then only the registers that hold them: with
 * no mail schema there is no register read at all.
 *
 * @param {object} vm The component.
 * @return {Promise<Array<object>>} The mail-linked schemas.
 */
async function loadMailSchemas(vm) {
	const mailSchemas = (await vm.fetchAllSchemas()).filter(isMailLinked)
	if (mailSchemas.length > 0) {
		const regResponse = await fetchRegisters(mailSchemas)
		vm.cacheRegisters(regResponse.data?.results || regResponse.data || [])
	}
	return mailSchemas
}

/**
 * Fetch one page of mail-linked schemas.
 *
 * @param {number} page The page number.
 * @param {number} limit The page size.
 * @return {Promise<Array<object>>} The schemas on that page.
 */
async function fetchSchemaPage(page, limit) {
	const response = await axios.get(
		generateUrl('/apps/openregister/api/v1/schemas'),
		{
			params: { linkedType: 'mail', _limit: limit, _page: page },
			timeout: 15000,
		},
	)
	return response.data?.results || response.data || []
}

/**
 * A search of one schema for the typed words; a failing search shows nothing.
 *
 * @param {object} vm The component.
 * @param {string} words The typed words.
 * @return {(schema: object) => Promise<Array<object>>} Searches one schema.
 */
function schemaSearch(vm, words) {
	return (schema) =>
		vm.fetchResults(vm.registerCache[schema.id], schema, words).catch((err) => {
			console.error('[ActionsTab] Search failed for', schema.title, err)
			return []
		})
}

/**
 * Search every searchable schema in parallel.
 *
 * @param {object} vm The component.
 * @param {string} words The typed words.
 * @return {Promise<{searchable: Array<object>, answers: Array<Array<object>>}>} What was searched and what came back.
 */
async function searchSchemas(vm, words) {
	const searchable = vm.schemas.filter((schema) => vm.registerCache[schema.id])
	const answers = await Promise.all(searchable.map(schemaSearch(vm, words)))
	return { searchable, answers }
}

/**
 * Group the first matches of each schema under the schema's id.
 *
 * @param {Array<object>} searchable The searched schemas.
 * @param {Array<Array<object>>} answers The matches, in the same order.
 * @return {object} The matches by schema id.
 */
function groupResults(searchable, answers) {
	const results = {}
	searchable.forEach((schema, i) => {
		results[schema.id] = answers[i].slice(0, PER_KIND)
	})
	return results
}

/**
 * A plain-text preview of an email body.
 *
 * @param {object} envelope The email.
 * @return {string} The first 600 characters of the text.
 */
function previewOf(envelope) {
	const body = envelope.body || ''
	const text = envelope.hasHtmlBody
		? new DOMParser().parseFromString(body, 'text/html').body.textContent || ''
		: body
	return text.trim().slice(0, 600)
}

/**
 * The placeholders that describe the sender of an email.
 *
 * @param {object} envelope The email.
 * @return {object} sender and senderName.
 */
function senderPlaceholders(envelope) {
	const from = (envelope.from || [])[0] || {}
	const email = from.email || ''
	return { sender: email, senderName: from.label || email }
}

/**
 * The placeholders that describe the sender and the content of an email.
 *
 * @param {object} envelope The email.
 * @return {object} subject, sender, senderName and preview.
 */
function contentPlaceholders(envelope) {
	return {
		subject: envelope.subject || '',
		...senderPlaceholders(envelope),
		preview: previewOf(envelope),
	}
}

/**
 * The placeholders that describe when an email was sent and when it falls due.
 *
 * @param {object} envelope The email.
 * @return {object} date, date30 and datetime.
 */
function datePlaceholders(envelope) {
	const sentAt = envelope.dateInt ? new Date(envelope.dateInt * 1000) : new Date()
	const due = new Date(sentAt.getTime() + 30 * 24 * 60 * 60 * 1000)
	const isoDate = (d) => d.toISOString().slice(0, 10)
	return {
		date: isoDate(sentAt),
		date30: isoDate(due),
		datetime: sentAt.toISOString(),
	}
}

/**
 * The uuid an object is known by.
 *
 * @param {object} obj The object.
 * @return {string|undefined} Its id, uuid or _uuid.
 */
function uuidOf(obj) {
	return obj.id || obj.uuid || obj._uuid
}

/**
 * Whether a create from the open email may start for a schema.
 *
 * @param {object} vm The component.
 * @param {object} schema The schema.
 * @return {boolean} False when there is no mail open, a create is running or the schema has no register yet.
 */
function canOpenCreate(vm, schema) {
	return Boolean(
		vm.accountId
		&& vm.messageId
		&& !vm.creating[schema.id]
		&& vm.registerCache[schema.id],
	)
}

/**
 * The create data: the schema's mail template filled from the open email.
 *
 * @param {object} vm The component.
 * @param {object} schema The schema.
 * @return {Promise<object>} The prefilled data.
 */
async function prefilledData(vm, schema) {
	const envelope = await vm.fetchEnvelope()
	return vm.applyTemplate(
		schema.configuration.mailObjectTemplate,
		vm.buildPlaceholders(envelope),
	)
}

/**
 * Create through the schema's own app when it offers a dialog, else show ours.
 *
 * @param {object} vm The component.
 * @param {{schema: object, data: object}} request The schema and the prefilled data.
 * @return {Promise<void>}
 */
async function launchCreate(vm, { schema, data }) {
	const offered = createDialogFor(vm.registerCache[schema.id], schema)
	if (offered) {
		vm.creating[schema.id] = false
		await vm.createWithOfferedDialog(offered, schema, data)
		return
	}
	vm.createDialog = { show: true, schema, data }
}

/**
 * Say that an email could not be read and log why.
 *
 * @param {Error} err What went wrong.
 * @return {void}
 */
function reportOpenCreateFailure(err) {
	showError(t('openregister', 'Could not read this email'))
	console.error('[ActionsTab] Open create failed:', err)
}

/**
 * The message for a create from an email that failed.
 *
 * @param {object} vm The component.
 * @param {object} schema The schema.
 * @return {string} The translated message.
 */
function createFailedMessage(vm, schema) {
	return t('openregister', 'Failed to create {name} from email', {
		name: itemName(schema, vm.offeredDialog(schema)),
	})
}

/**
 * Create through the dialog the schema's own app offers.
 *
 * @param {object} vm The component.
 * @param {{offered: object, schema: object, data: object}} request The app's entry (with `open`), the schema to create and the mail template filled from the open mail.
 * @return {Promise<object>} What the dialog created, if anything.
 */
function openOfferedDialog(vm, { offered, schema, data }) {
	return offered.open({
		initialData: data,
		register: vm.registerCache[schema.id],
		schema,
		mail: { accountId: vm.accountId, messageId: vm.messageId },
	})
}

/**
 * Post the new object to its register.
 *
 * @param {object} vm The component.
 * @param {{register: object, schema: object, data: object}} target The register, the schema and the object data.
 * @return {Promise<object>} The created object.
 */
async function postCreated(vm, { register, schema, data }) {
	const response = await axios.post(vm.objectsUrl(register, schema), data, {
		timeout: 15000,
	})
	return response.data
}

/**
 * Say that a create from an email failed and log why.
 *
 * @param {string} message The translated failure message.
 * @param {Error} err What went wrong.
 * @return {void}
 */
function reportCreateFailure(message, err) {
	const detail = err.response?.data?.error || err.response?.data || ''
	showError(message)
	console.error('[ActionsTab] Create from email failed:', detail, err)
}

/**
 * Connect an email to an object in the link store.
 *
 * @param {object} vm The component.
 * @param {string} objectUuid The object's uuid.
 * @return {Promise<void>}
 */
async function postMailLink(vm, objectUuid) {
	const url = generateUrl(
		'/apps/openregister/api/v1/objects/{uuid}/_linked/mail',
		{ uuid: objectUuid },
	)
	await axios.post(url, { id: `${vm.accountId}/${vm.messageId}` })
}

/**
 * Say an email is connected, clear the search and tell the panel.
 *
 * @param {object} vm The component.
 * @param {{schema: object, object: object}} link The schema and the connected object.
 * @return {void}
 */
function announceLinked(vm, { schema, object }) {
	showSuccess(
		t('openregister', 'Connected to {name}', { name: vm.objectName(object) }),
	)
	vm.term = ''
	vm.searchResults = {}
	vm.searchedTerm = ''
	vm.$emit('linked', {
		schema,
		object,
		name: itemName(schema, vm.offeredDialog(schema)),
	})
}

export default {
	name: 'ActionsTab',
	components: {
		ConnectRow,
		CreateConnectedObjectDialog,
	},

	props: {
		accountId: { type: Number, default: null },
		messageId: { type: Number, default: null },
	},

	data() {
		return {
			schemas: [],
			loading: true,
			...searchState(),
			...connectState(),
		}
	},

	computed: {
		/**
		 * The matches per kind, in the order the panel offers the kinds
		 * (the app's own first), kinds without a match left out.
		 *
		 * @return {Array<object>}
		 * @spec openspec/specs/mail-sidebar/spec.md
		 */
		resultGroups() {
			return this.schemas
				.filter((schema) => (this.searchResults[schema.id] || []).length > 0)
				.map((schema) => ({
					schema,
					title: this.sectionTitle(schema),
					items: this.searchResults[schema.id].map((obj) => ({
						id: `${schema.id}:${obj.id || obj.uuid}`,
						object: obj,
						identifier: objectIdentifier(obj),
						name: String(this.objectName(obj)),
						status: objectStatus(obj),
						handler: this.nameOf(objectHandler(obj)),
					})),
				}))
		},

		/**
		 * What the plus can create from the mail: each kind with a mail
		 * template, named in the reader's language.
		 *
		 * @return {Array<{schema: object, label: string}>}
		 * @spec openspec/specs/mail-sidebar/spec.md
		 */
		createables() {
			return this.schemas
				.filter((schema) => this.hasCreateTemplate(schema))
				.map((schema) => ({
					schema,
					label: t('openregister', 'New {name}', {
						name: itemName(schema, this.offeredDialog(schema)),
					}),
				}))
		},

		/**
		 * What the row says instead of searching while it connects or creates.
		 *
		 * @return {string}
		 * @spec openspec/specs/mail-sidebar/spec.md
		 */
		busyText() {
			if (this.linking) {
				return t('openregister', 'Connecting to {name}…', {
					name: String(this.objectName(this.linking)),
				})
			}
			const schema = this.schemas.find((s) => this.creating[s.id])
			return schema
				? t('openregister', 'Creating {name}…', {
						name: itemName(schema, this.offeredDialog(schema)),
					})
				: ''
		},
	},

	async created() {
		await this.loadSchemas()
	},

	methods: {
		t,
		itemName,
		objectIdentifier,
		objectStatus,
		objectHandler,

		/**
		 * A handler's display name once read, else nothing yet.
		 *
		 * @param {string} uid The handler's user id.
		 * @return {string}
		 * @spec openspec/specs/mail-sidebar/spec.md
		 */
		nameOf(uid) {
			return uid ? this.names[uid] || '' : ''
		},

		/**
		 * Read the display names of the handlers of these objects.
		 *
		 * @param {Array<object>} objects The objects shown.
		 * @spec openspec/specs/mail-sidebar/spec.md
		 */
		resolveNames(objects) {
			for (const uid of new Set(
				(objects || []).map(objectHandler).filter(Boolean),
			)) {
				if (this.names[uid] !== undefined) continue
				this.names[uid] = ''
				displayNameOf(uid).then((name) => {
					this.names[uid] = name
				})
			}
		},

		/**
		 * Search every kind of item for a value found in the mail.
		 *
		 * @param {string} term The value to search for.
		 * @spec openspec/specs/mail-sidebar/spec.md
		 */
		searchFor(term) {
			if (this.schemas.length === 0) return
			this.term = term
			this.searchAll(term)
			this.$nextTick(() => this.$refs.row?.focus())
		},

		/**
		 * @param {object} obj
		 * @spec openspec/specs/mail-sidebar/spec.md
		 */
		objectName(obj) {
			return nameOf(obj)
		},

		/**
		 * @spec openspec/specs/mail-sidebar/spec.md
		 */
		async loadSchemas() {
			this.loading = true
			try {
				this.showMailSchemas(await loadMailSchemas(this))
			} catch (err) {
				console.error('[ActionsTab] Failed to load schemas:', err)
			} finally {
				this.loading = false
			}
		},

		/**
		 * Remember which register holds each schema.
		 *
		 * @param {Array<object>} registers The registers.
		 * @return {void}
		 */
		cacheRegisters(registers) {
			for (const reg of registers) {
				for (const schemaId of reg.schemas || []) {
					this.registerCache[schemaId] = reg
				}
			}
		},

		/**
		 * Offer the schemas that list mail among their linked types, and load
		 * the first results of each.
		 *
		 * @param {Array<object>} allSchemas Every schema.
		 * @return {void}
		 */
		showMailSchemas(allSchemas) {
			this.schemas = offeredFirst(allSchemas.filter(isMailLinked), (s) =>
				this.offeredDialog(s),
			)
			this.emitSectionTitles()
		},

		/**
		 * Tell the panel what each section is called, by schema id, so a
		 * connected item's card names its kind the same way.
		 *
		 * @return {void}
		 */
		emitSectionTitles() {
			const titles = {}
			for (const schema of this.schemas) {
				titles[schema.id] = this.sectionTitle(schema)
			}
			this.$emit('titles', titles)
		},

		/**
		 * The create dialog an app offers for this schema, or null.
		 *
		 * @param {object} schema The schema.
		 * @return {object|null}
		 */
		offeredDialog(schema) {
			return createDialogFor(this.registerCache[schema.id], schema)
		},

		/**
		 * A section's title: the schema's name in the reader's language.
		 *
		 * @param {object} schema The schema.
		 * @return {string}
		 * @spec openspec/specs/mail-sidebar/spec.md
		 */
		sectionTitle(schema) {
			return schemaTitle(schema, this.offeredDialog(schema))
		},

		/**
		 * The objects endpoint of a schema in a register.
		 *
		 * @param {object} register The register
		 * @param {object} schema The schema
		 * @return {string} The URL
		 * @spec openspec/specs/mail-sidebar/spec.md
		 */
		objectsUrl(register, schema) {
			return generateUrl(
				'/apps/openregister/api/v1/objects/{register}/{schema}',
				{
					register: register.id,
					schema: schema.id,
				},
			)
		},

		/**
		 * Fetch the first matches of one schema for the typed words.
		 *
		 * @param {object} register The register
		 * @param {object} schema The schema
		 * @param {string} term The typed words
		 * @return {Promise<Array<object>>} The matches.
		 * @spec openspec/specs/mail-sidebar/spec.md
		 */
		async fetchResults(register, schema, term) {
			const response = await axios.get(this.objectsUrl(register, schema), {
				params: { _search: term, _limit: PER_KIND, _extend: 'status' },
				timeout: 10000,
			})
			return response.data?.results || response.data || []
		},

		/**
		 * Search every kind of item at once, one request per schema in
		 * parallel. A schema whose search fails shows nothing; an answer for
		 * words that are no longer typed is dropped.
		 *
		 * @param {string} term The typed words.
		 * @return {Promise<void>}
		 * @spec openspec/specs/mail-sidebar/spec.md
		 */
		async searchAll(term) {
			const words = String(term || '').trim()
			if (words === '') return
			const run = ++this.searchRun
			this.searchingAll = true
			const { searchable, answers } = await searchSchemas(this, words)
			if (run !== this.searchRun) return
			this.searchResults = groupResults(searchable, answers)
			this.resolveNames(answers.flat())
			this.searchedTerm = words
			this.searchingAll = false
		},

		/**
		 * Fetch every mail-linked schema page by page (capped at 10 pages of
		 * 500); the server narrows the list with `linkedType=mail`.
		 *
		 * @spec openspec/specs/integration-email/spec.md
		 */
		async fetchAllSchemas() {
			const limit = 500
			const all = []
			for (let page = 1; page <= 10; page++) {
				const results = await fetchSchemaPage(page, limit)
				all.push(...results)
				if (results.length < limit) break
			}
			return all
		},

		/**
		 * Schemas opt into create-from-email by declaring a field template in
		 * `configuration.mailObjectTemplate` (e.g. pipelinq lead, shillinq invoice).
		 *
		 * @param {object} schema
		 * @spec openspec/specs/integration-email/spec.md
		 */
		hasCreateTemplate(schema) {
			const tpl = schema.configuration?.mailObjectTemplate
			return tpl && typeof tpl === 'object' && Object.keys(tpl).length > 0
		},

		/**
		 * @spec openspec/specs/integration-email/spec.md
		 */
		async fetchEnvelope() {
			if (this.envelopeCache[this.messageId]) {
				return this.envelopeCache[this.messageId]
			}
			const url = generateUrl('/apps/mail/api/messages/{id}/body', {
				id: this.messageId,
			})
			const response = await axios.get(url, { timeout: 10000 })
			const envelope = response.data?.data || response.data
			this.envelopeCache[this.messageId] = envelope
			return envelope
		},

		/**
		 * Build the placeholder map available to mailObjectTemplate values.
		 *
		 * @param {object} envelope
		 * @spec openspec/specs/integration-email/spec.md
		 */
		buildPlaceholders(envelope) {
			return {
				...contentPlaceholders(envelope),
				...datePlaceholders(envelope),
				messageId: String(this.messageId),
				mailRef: `${this.accountId}/${this.messageId}`,
			}
		},

		/**
		 * Substitute {{placeholder}} tokens in string template values; pass
		 * non-string values (numbers, booleans) through untouched.
		 *
		 * @param {object} template
		 * @param {object} placeholders
		 * @spec openspec/specs/integration-email/spec.md
		 */
		applyTemplate(template, placeholders) {
			const data = {}
			for (const [field, value] of Object.entries(template)) {
				if (typeof value === 'string') {
					data[field] = value.replace(/\{\{(\w+)\}\}/g, (match, key) =>
						key in placeholders ? placeholders[key] : match,
					)
				} else {
					data[field] = value
				}
			}
			return data
		},

		/**
		 * Open the create-object dialog, prefilled from the schema's
		 * mailObjectTemplate applied to the current email.
		 *
		 * @param {object} schema
		 * @spec openspec/specs/integration-email/spec.md
		 */
		async openCreate(schema) {
			if (!canOpenCreate(this, schema)) return

			this.creating[schema.id] = true
			try {
				const data = await prefilledData(this, schema)
				await launchCreate(this, { schema, data })
			} catch (err) {
				reportOpenCreateFailure(err)
			} finally {
				this.creating[schema.id] = false
			}
		},

		/**
		 * Create through the dialog the schema's own app offers, then connect
		 * the mail to what it created. A cancel connects nothing.
		 *
		 * @param {object} offered The app's entry, with `open`.
		 * @param {object} schema The schema to create.
		 * @param {object} data The mail template filled from the open mail.
		 * @spec openspec/specs/mail-sidebar/spec.md
		 */
		async createWithOfferedDialog(offered, schema, data) {
			let created
			try {
				created = await openOfferedDialog(this, { offered, schema, data })
			} catch {
				showError(createFailedMessage(this, schema))
				return
			}
			if (created && (created.id || created.uuid)) {
				await this.linkObject(schema, created)
			}
		},

		/**
		 * Dismiss the create-object dialog.
		 *
		 * @spec openspec/specs/integration-email/spec.md
		 */
		closeCreate() {
			if (this.createSaving) return
			this.createDialog = { show: false, schema: null, data: {} }
		},

		/**
		 * Create the object from the (possibly edited) dialog data, then
		 * connect the email to it.
		 *
		 * @param {object} data
		 * @spec openspec/specs/integration-email/spec.md
		 */
		async submitCreate(data) {
			const schema = this.createDialog.schema
			const register = schema && this.registerCache[schema.id]
			if (!register) return

			this.createSaving = true
			try {
				const created = await postCreated(this, { register, schema, data })
				await this.linkObject(schema, created)
				this.createDialog = { show: false, schema: null, data: {} }
			} catch (err) {
				reportCreateFailure(createFailedMessage(this, schema), err)
			} finally {
				this.createSaving = false
			}
		},

		/**
		 * Record the connection in the email link table as well, which the
		 * object's own Email tab (the `email` integration) lists.
		 *
		 * @param {object} schema The schema of the object
		 * @param {string} objectUuid The object's uuid
		 * @return {Promise<void>}
		 * @spec openspec/specs/mail-sidebar/spec.md#requirement-link-and-unlink-actions-from-the-sidebar
		 */
		async recordEmailLink(schema, objectUuid) {
			const register = this.registerCache[schema.id]
			if (!register) return

			await axios.post(
				generateUrl(
					'/apps/openregister/api/v1/objects/{register}/{schema}/{uuid}/emails',
					{ register: register.id, schema: schema.id, uuid: objectUuid },
				),
				{ mailAccountId: this.accountId, messageId: String(this.messageId) },
			)
		},

		/**
		 * @param {object} schema
		 * @param {object} obj
		 * @spec openspec/specs/mail-sidebar/spec.md#requirement-link-and-unlink-actions-from-the-sidebar
		 */
		async linkObject(schema, obj) {
			const objectUuid = uuidOf(obj)
			if (!objectUuid || !this.accountId || !this.messageId) return

			// The picked object itself, so the row shows it while connecting.
			this.linking = obj
			try {
				await postMailLink(this, objectUuid)
				await this.recordEmailLink(schema, objectUuid)
				announceLinked(this, { schema, object: obj })
			} catch (err) {
				showError(t('openregister', 'Failed to connect'))
				console.error('[ActionsTab] Link failed:', err)
			} finally {
				this.linking = null
			}
		},
	},
}
</script>
