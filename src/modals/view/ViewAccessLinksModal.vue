<template>
	<CnDialog
		:name="t('openregister', 'Access links')"
		size="normal"
		@closing="$emit('close')">
		<div class="view-access-links-modal">
			<p v-if="view.name" class="view-access-links-modal__name">
				{{ view.name }}
			</p>
			<SubjectAccessLinks subjectType="view" :subjectId="viewId" />
		</div>
	</CnDialog>
</template>

<script>
import { CnDialog } from '@conduction/nextcloud-vue'
import { translate as t } from '@nextcloud/l10n'
import SubjectAccessLinks from '../../components/access-links/SubjectAccessLinks.vue'

/**
 * Share a saved view by link: the access links over one view, so someone
 * without an account can read the rows that view selects.
 *
 * @spec openspec/specs/public-access-links/spec.md
 */
export default {
	name: 'ViewAccessLinksModal',
	components: { CnDialog, SubjectAccessLinks },

	props: {
		/** The saved view the links open. */
		view: {
			type: Object,
			required: true,
		},
	},

	emits: ['close'],

	computed: {
		/**
		 * @spec openspec/specs/public-access-links/spec.md
		 * @return {string} The id the link names the view by.
		 */
		viewId() {
			return String(this.view.id ?? this.view.uuid ?? '')
		},
	},

	methods: { t },
}
</script>

<style scoped>
.view-access-links-modal {
	padding: 24px;
}

.view-access-links-modal__name {
	color: var(--color-text-maxcontrast);
	margin-bottom: 12px;
}
</style>
