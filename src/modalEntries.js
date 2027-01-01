/*!
 * Dialogs a manifest page opens by name (a row action's `dialog`), as
 * `kind: "modal"` registry entries. CnAppRoot mounts the entry that
 * `cnOpenModal(key, props)` names and closes it on the component's `close`.
 *
 * @spec openspec/specs/public-access-links/spec.md
 * @license EUPL-1.2
 * @copyright 2026 Conduction B.V.
 */

import { defineAsyncComponent } from 'vue'

export default {
	FileAccessLinksModal: {
		kind: 'modal',
		component: defineAsyncComponent(() => import('./modals/file/FileAccessLinksModal.vue')),
	},
	TablesBulkJobModal: {
		kind: 'modal',
		component: defineAsyncComponent(() => import('./modals/object/TablesBulkJobModal.vue')),
	},
}
