<!--
SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
SPDX-License-Identifier: EUPL-1.2
-->
<template>
	<div
		class="or-mail-object-card"
		:class="{
			'or-mail-object-card--drop-target': dropTarget,
			'or-mail-object-card--just-linked': justLinked,
		}">
		<div class="or-mail-object-card__body">
			<span class="or-mail-object-card__kind">
				<span class="or-mail-object-card__schema">{{ kind }}</span>
				<span v-if="identifier" class="or-mail-object-card__id"
					>#{{ identifier }}</span
				>
			</span>
			<a
				class="or-mail-object-card__title"
				:href="href"
				:title="t('openregister', 'Open connected item')">
				{{ name }}
			</a>
			<ObjectStatus
				class="or-mail-object-card__status"
				:status="status"
				:handler="handler" />
		</div>
		<NcActions
			class="or-mail-object-card__menu"
			:ariaLabel="t('openregister', 'Actions for {name}', { name: label })"
			:data-testid="`or-mail-card-actions-${testId}`">
			<NcActionButton :closeAfterClick="true" @click="$emit('add', 'note')">
				<template #icon>
					<NoteEditOutline :size="20" />
				</template>
				{{ t('openregister', 'Add note') }}
			</NcActionButton>
			<NcActionButton :closeAfterClick="true" @click="$emit('add', 'task')">
				<template #icon>
					<CheckboxMarkedCirclePlusOutline :size="20" />
				</template>
				{{ t('openregister', 'Add task') }}
			</NcActionButton>
			<NcActionButton :closeAfterClick="true" @click="$emit('add', 'card')">
				<template #icon>
					<TableLargePlus :size="20" />
				</template>
				{{ t('openregister', 'Add card') }}
			</NcActionButton>
			<NcActionSeparator />
			<NcActionButton
				class="danger"
				:closeAfterClick="true"
				@click="$emit('unlink')">
				<template #icon>
					<LinkOff :size="20" />
				</template>
				{{ t('openregister', 'Disconnect') }}
			</NcActionButton>
		</NcActions>
		<p v-if="dropTarget" class="or-mail-object-card__drop">
			<Paperclip :size="16" />
			{{ t('openregister', 'Drop an attachment here to add it') }}
		</p>
	</div>
</template>

<script>
/**
 * One item the open mail is connected to: its kind and record number, its
 * title as the link that opens it, its status and handler, and one actions
 * menu (add a note, a task or a Deck card; disconnect). The parent handles
 * an attachment dragged onto the card; the card only shows that it takes it.
 *
 * @spec openspec/specs/mail-sidebar/spec.md
 */
import { translate as t } from '@nextcloud/l10n'
import { NcActionButton, NcActions, NcActionSeparator } from '@nextcloud/vue'
import CheckboxMarkedCirclePlusOutline from 'vue-material-design-icons/CheckboxMarkedCirclePlusOutline.vue'
import LinkOff from 'vue-material-design-icons/LinkOff.vue'
import NoteEditOutline from 'vue-material-design-icons/NoteEditOutline.vue'
import Paperclip from 'vue-material-design-icons/Paperclip.vue'
import TableLargePlus from 'vue-material-design-icons/TableLargePlus.vue'
import ObjectStatus from './ObjectStatus.vue'

export default {
	name: 'ConnectedCard',
	components: {
		CheckboxMarkedCirclePlusOutline,
		LinkOff,
		NcActionButton,
		NcActions,
		NcActionSeparator,
		NoteEditOutline,
		ObjectStatus,
		Paperclip,
		TableLargePlus,
	},

	props: {
		/** The kind in the reader's words ("Zaak"). */
		kind: { type: String, default: '' },
		/** The record number, shown as #number. */
		identifier: { type: String, default: '' },
		name: { type: String, default: '' },
		status: { type: String, default: '' },
		/** The handler's display name. */
		handler: { type: String, default: '' },
		/** Where the title link opens the item. */
		href: { type: String, default: '' },
		/** An attachment is dragged over this card. */
		dropTarget: { type: Boolean, default: false },
		/** The item was just connected (tinted once). */
		justLinked: { type: Boolean, default: false },
		/** Part of the menu's test id. */
		testId: { type: String, default: '' },
	},

	emits: ['add', 'unlink'],

	computed: {
		/**
		 * The card as the menu's label names it: kind, number or title.
		 *
		 * @return {string}
		 */
		label() {
			return [this.kind.toLocaleLowerCase(), this.identifier || this.name]
				.filter(Boolean)
				.join(' ')
		},
	},

	methods: {
		t,
	},
}
</script>
