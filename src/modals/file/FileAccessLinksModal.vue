<template>
	<CnDialog
		:name="t('openregister', 'Access links')"
		size="normal"
		@closing="$emit('close')">
		<div class="file-access-links-modal">
			<p v-if="file.fileName" class="file-access-links-modal__name">
				{{ file.fileName }}
			</p>
			<SubjectAccessLinks subjectType="file" :subjectId="fileSubject" />
		</div>
	</CnDialog>
</template>

<script>
import { CnDialog } from '@conduction/nextcloud-vue'
import { translate as t } from '@nextcloud/l10n'
import SubjectAccessLinks from '../../components/access-links/SubjectAccessLinks.vue'

/**
 * Share a file by link: the access links over one file an object carries,
 * so someone without an account can download it.
 *
 * @spec openspec/specs/public-access-links/spec.md
 */
export default {
	name: 'FileAccessLinksModal',
	components: { CnDialog, SubjectAccessLinks },

	props: {
		/** The file row: its id, its object's uuid and its name. */
		file: {
			type: Object,
			required: true,
		},
	},

	emits: ['close'],

	computed: {
		/**
		 * @spec openspec/specs/public-access-links/spec.md
		 * @return {string} The subject a file link names: `<object uuid>/<file id>`.
		 */
		fileSubject() {
			return `${this.file.objectUuid}/${this.file.id}`
		},
	},

	methods: { t },
}
</script>

<style scoped>
.file-access-links-modal {
	padding: 24px;
}

.file-access-links-modal__name {
	color: var(--color-text-maxcontrast);
	margin-bottom: 12px;
}
</style>
