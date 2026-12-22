<template>
	<section class="or-tab-objects" :aria-label="t('openregister', 'Connected to')">
		<h4 class="or-mail-panel__section-title">
			{{ t('openregister', 'Connected to')
			}}<span v-if="objects.length > 0" class="or-mail-panel__count">
				· {{ objects.length }}</span
			>
		</h4>
		<div v-if="loading" class="or-tab-loading">
			<NcLoadingIcon :size="20" />
			<span>{{ t('openregister', 'Loading connections…') }}</span>
		</div>
		<p v-else-if="objects.length === 0" class="or-mail-object-empty">
			{{ t('openregister', 'Not connected to anything yet.') }}
		</p>
		<div v-else class="or-mail-object-list">
			<ConnectedCard
				v-for="obj in objects"
				:key="obj.uuid"
				:kind="kindOf(obj)"
				:identifier="String(objectIdentifier(detail(obj)) || '')"
				:name="String(displayName(obj))"
				:status="objectStatus(detail(obj))"
				:handler="nameOf(objectHandler(detail(obj)))"
				:href="objectUrl(obj)"
				:dropTarget="dropTarget === obj.uuid"
				:testId="obj.uuid"
				@add="openAdd($event, obj)"
				@unlink="promptUnlink(obj)"
				@dragover.prevent="onAttachmentDragOver($event, obj)"
				@dragleave="onAttachmentDragLeave(obj)"
				@drop.prevent="onAttachmentDrop($event, obj)" />
		</div>

		<AddToConnectedItemDialog
			:kind="addKind"
			:item="addTarget"
			:name="addTarget ? displayName(addTarget) : ''"
			:mail="addMail"
			@added="closeAdd"
			@cancel="closeAdd" />

		<RemoveConnectionDialog
			:show="removeTarget !== null"
			:name="removeTarget ? displayName(removeTarget) : ''"
			:removing="removing"
			@cancel="cancelUnlink"
			@confirm="confirmUnlink" />
	</section>
</template>

<script>
import axios from '@nextcloud/axios'
import { showError, showSuccess } from '@nextcloud/dialogs'
/**
 * The items the open mail is connected to, at the top of the mail panel;
 * each card is also the drop target for Mail attachments (drops upload the file to the
 * linked OR object via /api/objects/{r}/{s}/{id}/files-multipart).
 *
 * @spec openspec/specs/mail-sidebar/spec.md
 * @spec openspec/specs/mail-sidebar/spec.md
 */
import { translate as t } from '@nextcloud/l10n'
import { generateUrl } from '@nextcloud/router'
import { NcLoadingIcon } from '@nextcloud/vue'
import AddToConnectedItemDialog from '../../dialogs/mail/AddToConnectedItemDialog.vue'
import RemoveConnectionDialog from '../../dialogs/mail/RemoveConnectionDialog.vue'
import ConnectedCard from './ConnectedCard.vue'
import { mailMessageTab } from '../composables/mailMessageTab.js'
import { ATTACHMENT_MIME } from '../composables/useAttachmentDrag.js'
import { openMailUrl } from '../connectedItemActions.js'
import { displayNameOf } from '../displayNames.js'
import { objectHandler, objectIdentifier, objectStatus } from '../objectRow.js'

/**
 * The toast for an attachment added to an object.
 *
 * @param {string} name The object's display name
 * @return {string} The message
 */
function addedToText(name) {
	return t('openregister', 'Attachment added to {name}', { name })
}

/**
 * Where an attachment dropped on an object is uploaded to.
 *
 * @param {object} obj The linked object
 * @return {{register: *, schema: *, objectId: *}|null} The target, or null when the object lacks its register, schema or id
 */
function uploadTargetOf(obj) {
	const target = {
		register: obj.register,
		schema: obj.schemaId || obj.schema,
		objectId: obj.id || obj.uuid,
	}
	return Object.values(target).every(Boolean) ? target : null
}

/**
 * A name as the card shows it: OR sometimes derives it as a JSON-encoded
 * locale map (e.g. `{"nl":"…"}`), whose first text is the readable name.
 *
 * @param {unknown} raw The name
 * @return {unknown} The first string value of the map, else the name itself
 */
function unwrapLocaleMap(raw) {
	if (typeof raw !== 'string' || !raw.startsWith('{')) {
		return raw
	}
	try {
		const values = Object.values(JSON.parse(raw)).filter(
			(v) => typeof v === 'string',
		)
		return values.length > 0 ? values[0] : raw
	} catch {
		return raw // not JSON
	}
}

/**
 * The URL that reads one connected item as an object.
 *
 * @spec openspec/specs/mail-sidebar/spec.md
 * @param {{register: string|number, schema: string|number, objectId: string}} target The item's address
 * @return {string} The URL
 */
function detailUrl(target) {
	return generateUrl(
		'/apps/openregister/api/v1/objects/{register}/{schema}/{uuid}',
		{
			register: target.register,
			schema: target.schema,
			uuid: target.objectId,
		},
	)
}

export default {
	name: 'ObjectsTab',
	components: {
		AddToConnectedItemDialog,
		ConnectedCard,
		NcLoadingIcon,
		RemoveConnectionDialog,
	},

	mixins: [mailMessageTab('loadObjects')],

	props: {
		/**
		 * What the reader calls each kind of item, by schema id, as the
		 * create sections name them ("Zaak" where the stored title is "Case").
		 */
		kindNames: { type: Object, default: () => ({}) },
	},

	data() {
		return {
			objects: [],
			loading: false,
			uploadingObjectUuid: null,
			// Connection pending removal (null = dialog closed) + in-flight flag.
			removeTarget: null,
			removing: false,
			// The card an attachment is being dragged over, which says it takes the drop.
			dropTarget: null,
			// Display names of handlers by user id, '' while being read.
			names: {},
			// Each connected item as the object API renders it, by uuid.
			details: {},
			// What is being added to which connected item (null = dialog closed), with the mail it comes from.
			addKind: null,
			addTarget: null,
			addMail: {},
		}
	},

	watch: {
		kindNames() {
			this.$emit('objects', this.namedObjects())
		},
	},

	methods: {
		/**
		 * The kind of a connected item in the reader's words: its section's
		 * name, else the schema's stored title.
		 *
		 * @param {object} obj The linked object
		 * @return {string}
		 */
		kindOf(obj) {
			const name = this.kindNames?.[obj?.schemaId]
			return typeof name === 'string' && name.trim() !== ''
				? name.trim()
				: String(obj?.schema ?? '')
		},

		/**
		 * The connected items with their kind in the reader's words (`kind`),
		 * for the lines that name them outside the cards.
		 *
		 * @return {Array<object>}
		 */
		namedObjects() {
			return this.objects.map((obj) => {
				const kind = this.kindOf(obj)
				return kind === '' ? obj : { ...obj, kind }
			})
		},

		t,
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
		 * Add a Mail attachment to a connected item, as a drop on its card does.
		 * Without a uuid the first connected item takes it.
		 *
		 * @param {object} attachment The attachment, as the drag payload carries it.
		 * @param {string} [uuid] The connected item.
		 * @spec openspec/specs/mail-sidebar/spec.md
		 */
		async addAttachment(attachment, uuid) {
			const obj = this.objects.find(
				(candidate) => !uuid || candidate.uuid === uuid,
			)
			if (!obj) return
			await this.uploadDroppedAttachment(JSON.stringify(attachment), obj)
		},

		/**
		 * Open the dialog that adds a note, a task or a Deck card to a connected
		 * item, carrying the open mail's subject and address.
		 *
		 * @param {string} kind 'note', 'task' or 'card'.
		 * @param {object} obj The connected item.
		 * @spec openspec/specs/mail-sidebar/spec.md
		 */
		async openAdd(kind, obj) {
			this.addMail = { subject: await this.mailSubject(), url: openMailUrl() }
			this.addTarget = obj
			this.addKind = kind
		},

		/**
		 * Close the add dialog.
		 */
		closeAdd() {
			this.addKind = null
			this.addTarget = null
		},

		/**
		 * The open mail's subject, as Mail's message API gives it; '' when it cannot be read.
		 *
		 * @return {Promise<string>}
		 */
		async mailSubject() {
			try {
				const response = await axios.get(
					generateUrl('/apps/mail/api/messages/{id}/body', {
						id: this.messageId,
					}),
					{ timeout: 10000 },
				)
				const envelope = response.data?.data || response.data
				return envelope?.subject || ''
			} catch {
				return ''
			}
		},

		/**
		 * Remove a connection at once, for Undo right after it was made.
		 *
		 * @param {string} uuid The connected item.
		 * @return {Promise<boolean>} Whether it was removed.
		 * @spec openspec/specs/mail-sidebar/spec.md
		 */
		async unlinkNow(uuid) {
			try {
				const base = generateUrl(
					'/apps/openregister/api/v1/objects/{uuid}/_linked/mail',
					{ uuid },
				)
				await axios.delete(`${base}/${this.accountId}/${this.messageId}`)
				this.loadObjects()
				return true
			} catch {
				showError(t('openregister', 'Failed to remove connection'))
				return false
			}
		},

		/**
		 * OR sometimes derives object names as a JSON-encoded locale map
		 * (e.g. `{"nl":"…"}`); unwrap it so the card shows the readable name.
		 *
		 * @param {object} obj
		 * @spec openspec/specs/mail-sidebar/spec.md
		 */
		displayName(obj) {
			return unwrapLocaleMap(obj.name || obj.uuid || '')
		},

		/**
		 * Link to the owning app's detail page when the backend resolved a
		 * deep link for this object's schema (registered by leaf apps via the
		 * deep-link registry); otherwise fall back to OpenRegister's own
		 * object page.
		 *
		 * @param {object} obj
		 * @spec openspec/specs/mail-sidebar/spec.md
		 */
		objectUrl(obj) {
			if (obj.url) {
				return obj.url
			}
			return generateUrl(
				'/apps/openregister/registers/{register}/{schemaId}/{uuid}',
				{
					register: obj.register,
					schemaId: obj.schemaId,
					uuid: obj.uuid,
				},
			)
		},

		/**
		 * The endpoint listing the objects linked to the open message.
		 *
		 * @return {string} The URL
		 */
		linkedObjectsUrl() {
			const base = generateUrl('/apps/openregister/api/v1/linked/mail')
			return `${base}/${this.accountId}/${this.messageId}`
		},

		/**
		 * Fetch the objects linked to the open message.
		 *
		 * @return {Promise<Array<object>>} The objects
		 */
		async fetchLinkedObjects() {
			const response = await axios.get(this.linkedObjectsUrl(), {
				timeout: 10000,
			})
			return response.data?.results || []
		},

		/**
		 * The endpoint that unlinks an object from the open message.
		 *
		 * @param {object} obj The linked object
		 * @return {string} The URL
		 */
		unlinkUrl(obj) {
			const base = generateUrl(
				'/apps/openregister/api/v1/objects/{uuid}/_linked/mail',
				{
					uuid: obj.uuid,
				},
			)
			return `${base}/${this.accountId}/${this.messageId}`
		},

		/**
		 * Log a failed load and show no objects.
		 *
		 * @param {Error} err What went wrong
		 * @return {void}
		 */
		showLoadFailure(err) {
			console.error('[ObjectsTab] Load failed:', err)
			this.objects = []
		},

		/**
		 * Say removing the connection failed, and log why.
		 *
		 * @param {Error} err What went wrong
		 * @return {void}
		 */
		showUnlinkFailure(err) {
			showError(t('openregister', 'Failed to remove connection'))
			console.error('[ObjectsTab] Unlink failed:', err)
		},

		/**
		 * Say the connection was removed, close the dialog and reload.
		 *
		 * @return {void}
		 */
		showUnlinked() {
			showSuccess(t('openregister', 'Connection removed'))
			this.removeTarget = null
			this.loadObjects()
		},

		/**
		 * @spec openspec/specs/mail-sidebar/spec.md
		 */
		async loadObjects() {
			if (!this.accountId || !this.messageId) {
				this.showNoMessage()
				return
			}

			this.loading = true
			try {
				this.objects = await this.fetchLinkedObjects()
			} catch (err) {
				this.showLoadFailure(err)
			} finally {
				this.loading = false
				this.showLoaded()
			}
		},

		/**
		 * No message is open: show and announce no objects.
		 *
		 * @return {void}
		 */
		showNoMessage() {
			this.objects = []
			this.$emit('count', 0)
			this.$emit('objects', [])
		},

		/**
		 * Announce the loaded objects, then read their handlers' names and details.
		 *
		 * @return {void}
		 */
		showLoaded() {
			this.$emit('count', this.objects.length)
			this.$emit('objects', this.namedObjects())
			this.resolveNames()
			this.loadDetails()
		},

		/**
		 * A connected item with what the object itself says (its status named
		 * by the status object), over the lookup's raw row.
		 *
		 * @param {object} obj The connected item.
		 * @return {object}
		 * @spec openspec/specs/mail-sidebar/spec.md
		 */
		detail(obj) {
			const rendered = this.details[obj.uuid]
			return rendered ? { ...obj, ...rendered, name: obj.name } : obj
		},

		/**
		 * Read each connected item as an object with its status extended, for
		 * the status's name and the handler. A failed read keeps the lookup's row.
		 *
		 * @spec openspec/specs/mail-sidebar/spec.md
		 */
		async loadDetails() {
			await Promise.all(this.objects.map((obj) => this.loadDetail(obj)))
		},

		/**
		 * Read one connected item as an object with its status extended. An item
		 * without register, schema or id, or a failed read, keeps the lookup's row.
		 *
		 * @param {object} obj The connected item.
		 * @return {Promise<void>}
		 */
		async loadDetail(obj) {
			const target = uploadTargetOf(obj)
			if (!target) return
			try {
				const response = await axios.get(detailUrl(target), {
					params: { _extend: 'status' },
				})
				this.keepDetail(obj, response.data)
			} catch {
				// The lookup's row stays what the card shows.
			}
		},

		/**
		 * Keep what an item's read answered, when it is an object.
		 *
		 * @param {object} obj The connected item.
		 * @param {unknown} data The answer.
		 * @return {void}
		 */
		keepDetail(obj, data) {
			if (data && typeof data === 'object') {
				this.details = { ...this.details, [obj.uuid]: data }
				this.resolveNames([data])
			}
		},

		/**
		 * Read the display names of the handlers of these items.
		 *
		 * @param {Array<object>} [objects] The items; the connected ones by default.
		 * @spec openspec/specs/mail-sidebar/spec.md
		 */
		resolveNames(objects = this.objects) {
			for (const uid of new Set(objects.map(objectHandler).filter(Boolean))) {
				if (this.names[uid] !== undefined) continue
				this.names[uid] = ''
				displayNameOf(uid).then((name) => {
					this.names[uid] = name
				})
			}
		},

		/**
		 * Open the confirmation dialog for removing a connection.
		 *
		 * @param {object} obj
		 * @spec openspec/specs/mail-sidebar/spec.md
		 */
		promptUnlink(obj) {
			this.removeTarget = obj
		},

		/**
		 * Dismiss the confirmation dialog without removing.
		 */
		cancelUnlink() {
			if (this.removing) {
				return
			}
			this.removeTarget = null
		},

		/**
		 * Confirmed removal of the pending connection.
		 *
		 * @spec openspec/specs/mail-sidebar/spec.md
		 */
		async confirmUnlink() {
			const obj = this.removeTarget
			if (!obj) {
				return
			}
			this.removing = true
			try {
				await axios.delete(this.unlinkUrl(obj))
				this.showUnlinked()
			} catch (err) {
				this.showUnlinkFailure(err)
			} finally {
				this.removing = false
			}
		},

		/**
		 * A drag over a card: it takes a copy, and the card says it is the drop target.
		 *
		 * @param {DragEvent} event The drag event.
		 * @param {object} [obj] The card's object.
		 * @spec openspec/specs/mail-sidebar/spec.md
		 */
		onAttachmentDragOver(event, obj) {
			if (event.dataTransfer) {
				event.dataTransfer.dropEffect = 'copy'
			}
			if (obj) {
				this.dropTarget = obj.uuid
			}
		},

		/**
		 * The pointer left a card while dragging: it is no longer the drop target.
		 *
		 * @param {object} obj The card's object.
		 * @spec openspec/specs/mail-sidebar/spec.md
		 */
		onAttachmentDragLeave(obj) {
			if (this.dropTarget === obj.uuid) {
				this.dropTarget = null
			}
		},

		/**
		 * @param {DragEvent} event
		 * @param {object} obj
		 * @spec openspec/specs/mail-sidebar/spec.md
		 */
		async onAttachmentDrop(event, obj) {
			this.dropTarget = null
			const raw = event.dataTransfer?.getData(ATTACHMENT_MIME)
			if (!raw) {
				return
			}
			const target = uploadTargetOf(obj)
			if (!target) {
				showError(
					t('openregister', 'Object metadata incomplete for file upload'),
				)
				return
			}
			await this.uploadDroppedAttachment(raw, obj)
		},

		/**
		 * Upload a dropped attachment to an object, marking the object as
		 * uploading meanwhile, and say how it went.
		 *
		 * @param {string} raw The dropped attachment, as JSON
		 * @param {object} obj The object it was dropped on
		 * @return {Promise<void>}
		 */
		async uploadDroppedAttachment(raw, obj) {
			try {
				const attachment = JSON.parse(raw)
				this.uploadingObjectUuid = obj.uuid
				await this.uploadAttachmentToObject(attachment, uploadTargetOf(obj))
				showSuccess(addedToText(this.displayName(obj)))
			} catch (err) {
				showError(t('openregister', 'Failed to add attachment'))
				console.error('[ObjectsTab] Attachment drop upload failed:', err)
			} finally {
				this.uploadingObjectUuid = null
			}
		},

		/**
		 * @param {object} attachment
		 * @param {object} target
		 * @spec openspec/specs/mail-sidebar/spec.md
		 */
		async uploadAttachmentToObject(attachment, target) {
			const file = await downloadAttachment(attachment)
			const formData = new FormData()
			formData.append('files[]', file)
			await axios.post(objectFilesUrl(target), formData, {
				headers: { 'Content-Type': 'multipart/form-data' },
				timeout: 20000,
			})
		},
	},
}

/**
 * Download a mail attachment as a file, named and typed as the attachment
 * says, or as the download does.
 *
 * @param {object} attachment The dropped attachment
 * @return {Promise<File>} The file
 */
async function downloadAttachment(attachment) {
	const response = await fetch(attachment.downloadUrl, {
		credentials: 'same-origin',
	})
	if (!response.ok) {
		throw new Error(`Attachment download failed with status ${response.status}`)
	}
	const blob = await response.blob()
	return attachmentFile(attachment, blob)
}

/**
 * A downloaded attachment as a file, named and typed as the attachment says,
 * or as the download does.
 *
 * @param {object} attachment The dropped attachment
 * @param {Blob} blob The downloaded content
 * @return {File} The file
 */
function attachmentFile(attachment, blob) {
	const fileName = attachment.fileName || `attachment-${attachment.attachmentId}`
	return new File([blob], fileName, {
		type: attachment.mime || blob.type || 'application/octet-stream',
	})
}

/**
 * The endpoint that takes multipart file uploads for an object.
 *
 * @param {{register: string, schema: string, objectId: string}} target The object
 * @return {string} The URL
 */
function objectFilesUrl(target) {
	return generateUrl(
		'/apps/openregister/api/v1/objects/{register}/{schema}/{id}/files-multipart',
		{
			register: target.register,
			schema: target.schema,
			id: target.objectId,
		},
	)
}
</script>
