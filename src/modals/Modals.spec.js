import { flushPromises, mount } from '@vue/test-utils'
import Modals from './Modals.vue'
import { navigationStore } from '../store/store.js'

jest.mock('../store/store.js', () => {
	const { reactive } = require('vue')
	return {
		__esModule: true,
		navigationStore: reactive({ modal: false, dialog: false }),
	}
})
// Every child modal is replaced by a marker element carrying its own name, so
// the spec sees exactly which modals the host mounts for each navigation key.
jest.mock('./application/EditApplication.vue', () => ({
	__esModule: true,
	default: { name: 'EditApplication', template: '<i class="EditApplication" />' },
}))
jest.mock('./configuration/DeleteConfiguration.vue', () => ({
	__esModule: true,
	default: {
		name: 'DeleteConfiguration',
		template: '<i class="DeleteConfiguration" />',
	},
}))
jest.mock('./configuration/EditConfiguration.vue', () => ({
	__esModule: true,
	default: {
		name: 'EditConfiguration',
		template: '<i class="EditConfiguration" />',
	},
}))
jest.mock('./configuration/ExportConfiguration.vue', () => ({
	__esModule: true,
	default: {
		name: 'ExportConfiguration',
		template: '<i class="ExportConfiguration" />',
	},
}))
jest.mock('./configuration/ImportConfiguration.vue', () => ({
	__esModule: true,
	default: {
		name: 'ImportConfiguration',
		template: '<i class="ImportConfiguration" />',
	},
}))
jest.mock('./gitlab/PublishToGitlab.vue', () => ({
	__esModule: true,
	default: { name: 'PublishToGitlab', template: '<i class="PublishToGitlab" />' },
}))
jest.mock('./configuration/PublishConfiguration.vue', () => ({
	__esModule: true,
	default: {
		name: 'PublishConfiguration',
		template: '<i class="PublishConfiguration" />',
	},
}))
jest.mock('./configuration/ViewConfiguration.vue', () => ({
	__esModule: true,
	default: {
		name: 'ViewConfiguration',
		template: '<i class="ViewConfiguration" />',
	},
}))
jest.mock('./deleted/PurgeMultiple.vue', () => ({
	__esModule: true,
	default: { name: 'PurgeMultiple', template: '<i class="PurgeMultiple" />' },
}))
jest.mock('./deleted/RestoreMultiple.vue', () => ({
	__esModule: true,
	default: { name: 'RestoreMultiple', template: '<i class="RestoreMultiple" />' },
}))
jest.mock('../dialogs/deleted/RestoreWithRelatedDialog.vue', () => ({
	__esModule: true,
	default: { name: 'RestoreWithRelatedDialog', template: '<i class="RestoreWithRelatedDialog" />' },
}))
jest.mock('./endpoint/DeleteEndpoint.vue', () => ({
	__esModule: true,
	default: { name: 'DeleteEndpoint', template: '<i class="DeleteEndpoint" />' },
}))
jest.mock('./endpoint/EditEndpoint.vue', () => ({
	__esModule: true,
	default: { name: 'EditEndpoint', template: '<i class="EditEndpoint" />' },
}))
jest.mock('./file/UploadFiles.vue', () => ({
	__esModule: true,
	default: { name: 'UploadFiles', template: '<i class="UploadFiles" />' },
}))
jest.mock('./object/CopyObject.vue', () => ({
	__esModule: true,
	default: { name: 'CopyObject', template: '<i class="CopyObject" />' },
}))
jest.mock('./object/DeleteObject.vue', () => ({
	__esModule: true,
	default: { name: 'DeleteObject', template: '<i class="DeleteObject" />' },
}))
jest.mock('./object/DownloadObject.vue', () => ({
	__esModule: true,
	default: { name: 'DownloadObject', template: '<i class="DownloadObject" />' },
}))
jest.mock('./object/LockObject.vue', () => ({
	__esModule: true,
	default: { name: 'LockObject', template: '<i class="LockObject" />' },
}))
jest.mock('./object/MassDeleteObject.vue', () => ({
	__esModule: true,
	default: {
		name: 'MassDeleteObject',
		template: '<i class="MassDeleteObject" />',
	},
}))
jest.mock('./object/MassValidateObjects.vue', () => ({
	__esModule: true,
	default: {
		name: 'MassValidateObjects',
		template: '<i class="MassValidateObjects" />',
	},
}))
jest.mock('./object/MergeObject.vue', () => ({
	__esModule: true,
	default: { name: 'MergeObject', template: '<i class="MergeObject" />' },
}))
jest.mock('./object/MigrationObject.vue', () => ({
	__esModule: true,
	default: { name: 'MigrationObject', template: '<i class="MigrationObject" />' },
}))
jest.mock('./object/SaveRecordTemplate.vue', () => ({
	__esModule: true,
	default: {
		name: 'SaveRecordTemplate',
		template: '<i class="SaveRecordTemplate" />',
	},
}))
jest.mock('./object/UploadObject.vue', () => ({
	__esModule: true,
	default: { name: 'UploadObject', template: '<i class="UploadObject" />' },
}))
jest.mock('../dialogs/recordImport/RecordImportDialog.vue', () => ({
	__esModule: true,
	default: {
		name: 'RecordImportDialog',
		template: '<i class="RecordImportDialog" />',
	},
}))
jest.mock('./object/ViewObject.vue', () => ({
	__esModule: true,
	default: { name: 'ViewObject', template: '<i class="ViewObject" />' },
}))
jest.mock('./objectAuditTrail/ViewObjectAuditTrail.vue', () => ({
	__esModule: true,
	default: {
		name: 'ViewObjectAuditTrail',
		template: '<i class="ViewObjectAuditTrail" />',
	},
}))
jest.mock('./organisation/DeleteOrganisation.vue', () => ({
	__esModule: true,
	default: {
		name: 'DeleteOrganisation',
		template: '<i class="DeleteOrganisation" />',
	},
}))
jest.mock('./organisation/EditOrganisation.vue', () => ({
	__esModule: true,
	default: {
		name: 'EditOrganisation',
		template: '<i class="EditOrganisation" />',
	},
}))
jest.mock('./organisation/JoinOrganisation.vue', () => ({
	__esModule: true,
	default: {
		name: 'JoinOrganisation',
		template: '<i class="JoinOrganisation" />',
	},
}))
jest.mock('./organisation/ManageOrganisationRoles.vue', () => ({
	__esModule: true,
	default: {
		name: 'ManageOrganisationRoles',
		template: '<i class="ManageOrganisationRoles" />',
	},
}))
jest.mock('./register/DeleteRegister.vue', () => ({
	__esModule: true,
	default: { name: 'DeleteRegister', template: '<i class="DeleteRegister" />' },
}))
jest.mock('./register/ExportRegister.vue', () => ({
	__esModule: true,
	default: { name: 'ExportRegister', template: '<i class="ExportRegister" />' },
}))
jest.mock('./register/ImportRegister.vue', () => ({
	__esModule: true,
	default: { name: 'ImportRegister', template: '<i class="ImportRegister" />' },
}))
jest.mock('./register/PublishRegister.vue', () => ({
	__esModule: true,
	default: { name: 'PublishRegister', template: '<i class="PublishRegister" />' },
}))
jest.mock('./schema/DeleteSchema.vue', () => ({
	__esModule: true,
	default: { name: 'DeleteSchema', template: '<i class="DeleteSchema" />' },
}))
jest.mock('./schema/DeleteSchemaObjects.vue', () => ({
	__esModule: true,
	default: {
		name: 'DeleteSchemaObjects',
		template: '<i class="DeleteSchemaObjects" />',
	},
}))
jest.mock('./schema/DeleteSchemaProperty.vue', () => ({
	__esModule: true,
	default: {
		name: 'DeleteSchemaProperty',
		template: '<i class="DeleteSchemaProperty" />',
	},
}))
jest.mock('./schema/EditSchema.vue', () => ({
	__esModule: true,
	default: { name: 'EditSchema', template: '<i class="EditSchema" />' },
}))
jest.mock('./schema/EditSchemaProperty.vue', () => ({
	__esModule: true,
	default: {
		name: 'EditSchemaProperty',
		template: '<i class="EditSchemaProperty" />',
	},
}))
jest.mock('./schema/ExploreSchema.vue', () => ({
	__esModule: true,
	default: { name: 'ExploreSchema', template: '<i class="ExploreSchema" />' },
}))
jest.mock('./schema/UploadSchema.vue', () => ({
	__esModule: true,
	default: { name: 'UploadSchema', template: '<i class="UploadSchema" />' },
}))
jest.mock('./schema/ValidateSchema.vue', () => ({
	__esModule: true,
	default: { name: 'ValidateSchema', template: '<i class="ValidateSchema" />' },
}))
jest.mock('./source/DeleteSource.vue', () => ({
	__esModule: true,
	default: { name: 'DeleteSource', template: '<i class="DeleteSource" />' },
}))
jest.mock('./source/EditSource.vue', () => ({
	__esModule: true,
	default: { name: 'EditSource', template: '<i class="EditSource" />' },
}))
jest.mock('./source/ViewSource.vue', () => ({
	__esModule: true,
	default: { name: 'ViewSource', template: '<i class="ViewSource" />' },
}))
jest.mock('./webhook/EditWebhook.vue', () => ({
	__esModule: true,
	default: { name: 'EditWebhook', template: '<i class="EditWebhook" />' },
}))
jest.mock('./webhook/ViewWebhookLog.vue', () => ({
	__esModule: true,
	default: { name: 'ViewWebhookLog', template: '<i class="ViewWebhookLog" />' },
}))

// Mounted only while navigationStore[key] === value.
const GATED = [
	['ExportRegister', 'modal', 'exportRegister'],
	['PublishRegister', 'modal', 'publishRegister'],
	['DeleteRegister', 'dialog', 'deleteRegister'],
	['DeleteConfiguration', 'dialog', 'deleteConfiguration'],
	['ExportConfiguration', 'modal', 'exportConfiguration'],
	['PublishConfiguration', 'modal', 'publishConfiguration'],
	['PublishToGitlab', 'modal', 'publishConfigurationGitLab'],
	['DeleteSchema', 'dialog', 'deleteSchema'],
	['DeleteSchemaProperty', 'modal', 'deleteSchemaProperty'],
	['EditSource', 'modal', 'editSource'],
	['DeleteSource', 'dialog', 'deleteSource'],
	['DeleteObject', 'dialog', 'deleteObject'],
	['LockObject', 'modal', 'lockObject'],
	['UploadFiles', 'modal', 'uploadFiles'],
	['ViewConfiguration', 'modal', 'viewConfiguration'],
	['ImportRegister', 'modal', 'importRegister'],
	['ViewObject', 'modal', 'viewObject'],
	['ViewSource', 'modal', 'viewSource'],
	['EditConfiguration', 'modal', 'editConfiguration'],
	['ImportConfiguration', 'modal', 'importConfiguration'],
	['ExploreSchema', 'dialog', 'exploreSchema'],
	['EditSchema', 'modal', 'editSchema'],
	['ValidateSchema', 'dialog', 'validateSchema'],
	['UploadSchema', 'modal', 'uploadSchema'],
	['DeleteSchemaObjects', 'dialog', 'deleteSchemaObjects'],
	['EditSchemaProperty', 'modal', 'editSchemaProperty'],
	['MergeObject', 'modal', 'mergeObject'],
	['MigrationObject', 'modal', 'migrationObject'],
	['CopyObject', 'dialog', 'copyObject'],
	['SaveRecordTemplate', 'dialog', 'saveRecordTemplate'],
	['DownloadObject', 'modal', 'downloadObject'],
	['UploadObject', 'modal', 'uploadObject'],
	['RecordImportDialog', 'dialog', 'recordImport'],
	['ViewObjectAuditTrail', 'modal', 'viewObjectAuditTrail'],
	['MassDeleteObject', 'dialog', 'massDeleteObject'],
	['MassValidateObjects', 'dialog', 'massValidateObjects'],
	['RestoreMultiple', 'dialog', 'restoreMultiple'],
	['PurgeMultiple', 'dialog', 'permanentlyDeleteMultiple'],
	['RestoreWithRelatedDialog', 'dialog', 'restoreWithRelated'],
	['JoinOrganisation', 'modal', 'joinOrganisation'],
	['EditOrganisation', 'modal', 'editOrganisation'],
	['DeleteOrganisation', 'modal', 'deleteOrganisation'],
	['ManageOrganisationRoles', 'modal', 'manageOrganisationRoles'],
	['EditApplication', 'modal', 'editApplication'],
	['EditWebhook', 'modal', 'editWebhook'],
	['ViewWebhookLog', 'modal', 'viewWebhookLog'],
	['EditEndpoint', 'modal', 'editEndpoint'],
	['DeleteEndpoint', 'dialog', 'deleteEndpoint'],
]

/**
 * The names of the child modals currently rendered.
 *
 * @param {object} wrapper The wrapper.
 * @return {Array<string>}
 */
function rendered(wrapper) {
	return wrapper.findAll('i').map((el) => el.classes()[0])
}

describe('Modals host', () => {
	beforeEach(() => {
		navigationStore.modal = false
		navigationStore.dialog = false
	})

	it('mounts no modal when nothing is open', async () => {
		const wrapper = mount(Modals)
		await flushPromises()
		expect(rendered(wrapper)).toEqual([])
	})

	it.each(GATED)(
		'mounts %s only while navigation %s is %s',
		async (name, key, value) => {
			navigationStore[key] = value
			const wrapper = mount(Modals)
			await flushPromises()
			expect(rendered(wrapper)).toEqual([name])
		},
	)

	it('does not mount a gated modal for the other navigation key', async () => {
		navigationStore.dialog = 'editSchema'
		const wrapper = mount(Modals)
		await flushPromises()
		expect(rendered(wrapper)).not.toContain('EditSchema')
	})

	it('loads a gated modal only once it is opened', async () => {
		const wrapper = mount(Modals)
		await flushPromises()
		expect(rendered(wrapper)).not.toContain('ViewObject')

		navigationStore.modal = 'viewObject'
		await flushPromises()
		expect(rendered(wrapper)).toContain('ViewObject')
	})

	it('unmounts a modal again when it closes', async () => {
		navigationStore.modal = 'uploadFiles'
		const wrapper = mount(Modals)
		await flushPromises()
		expect(rendered(wrapper)).toEqual(['UploadFiles'])

		navigationStore.modal = false
		await flushPromises()
		expect(rendered(wrapper)).toEqual([])
	})
})
