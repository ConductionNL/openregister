/**
 * OpenRegister Reference Widget Registration
 *
 * Registers the ObjectReferenceWidget for rendering rich previews of
 * OpenRegister objects in the Nextcloud Smart Picker / vue-richtext.
 *
 * @category Reference
 * @package
 * @license  EUPL-1.2
 */

import { registerWidget } from '@nextcloud/vue-richtext'

registerWidget('openregister-object', async () => {
	const { default: ObjectReferenceWidget } =
		await import('./ObjectReferenceWidget.vue')
	return ObjectReferenceWidget
})

registerWidget('conduction-no-access', async () => {
	const { default: NoAccessReferenceWidget } =
		await import('./NoAccessReferenceWidget.vue')
	return NoAccessReferenceWidget
})
