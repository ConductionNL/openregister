/**
 * The register page starts its Changes section's read when it is created, so
 * that read goes out beside the register's dashboard read instead of after it
 * (the section sits in the detail page's footer, which mounts once that read
 * has ended).
 *
 * @spec openspec/specs/built-in-dashboards/spec.md#requirement-the-register-page-reads-its-changes-beside-the-register
 * @license EUPL-1.2
 * @copyright 2026 Conduction B.V.
 */
import RegisterDetail from './RegisterDetail.vue'

jest.mock('@conduction/nextcloud-vue', () => ({ CnDetailPage: {} }))
jest.mock('@nextcloud/vue', () => ({}))
jest.mock('@nextcloud/l10n', () => ({ translate: (app, s) => s, translatePlural: (app, s) => s }))
jest.mock('@nextcloud/auth', () => ({ getCurrentUser: jest.fn(() => null) }))
jest.mock('vue3-apexcharts', () => ({}))
jest.mock('vue-material-design-icons/Database.vue', () => ({}))
jest.mock('vue-material-design-icons/DotsHorizontal.vue', () => ({}))
jest.mock('vue-material-design-icons/FileCodeOutline.vue', () => ({}))
jest.mock('vue-material-design-icons/FolderOutline.vue', () => ({}))
jest.mock('vue-material-design-icons/Pencil.vue', () => ({}))
jest.mock('vue-material-design-icons/TableEye.vue', () => ({}))
jest.mock('../../modals/register/EditRegisterFormDialog.vue', () => ({}))
jest.mock('../../components/audit/EntityChangesList.vue', () => ({}))
jest.mock('../../components/audit/changesRead.js', () => ({ readChangesAhead: jest.fn() }))
jest.mock('./DetailChartGrid.vue', () => ({}))
jest.mock('./RegisterModelDiagram.vue', () => ({}))
jest.mock('@/services/getTheme.js', () => ({ getTheme: () => 'light' }))
jest.mock('../../store/store.js', () => ({
	configurationStore: { configurationList: [] },
	dashboardStore: { chartData: {}, fetchRegisters: jest.fn(), fetchAllChartData: jest.fn() },
	navigationStore: { setModal: jest.fn() },
	registerStore: { getRegisterItem: null, setRegisterItem: jest.fn() },
	schemaStore: { setSchemaItem: jest.fn() },
}))

const { getCurrentUser } = jest.requireMock('@nextcloud/auth')
const { readChangesAhead } = jest.requireMock('../../components/audit/changesRead.js')

/**
 * Run the page's created hook for a route id and a user.
 *
 * @param {string|undefined} id The route's `:id`
 * @param {boolean} admin Whether the user is an administrator
 * @return {void}
 */
function create(id, admin) {
	getCurrentUser.mockReturnValue({ uid: 'u', isAdmin: admin })
	const vm = { $route: { params: id === undefined ? {} : { id } } }
	Object.defineProperty(vm, 'isAdmin', { get: () => RegisterDetail.computed.isAdmin.call(vm) })
	RegisterDetail.created.call(vm)
}

beforeEach(() => {
	jest.clearAllMocks()
})

describe('RegisterDetail reads its changes beside the register', () => {
	it('starts the changes read of a numeric route id for an administrator', () => {
		create('2', true)
		expect(readChangesAhead).toHaveBeenCalledTimes(1)
		expect(readChangesAhead).toHaveBeenCalledWith('registers', '2')
	})

	it('sends nothing for a user who is not an administrator (the section is theirs only)', () => {
		create('2', false)
		expect(readChangesAhead).not.toHaveBeenCalled()
	})

	it('waits for the register when the route names a slug or uuid', () => {
		create('zaken', true)
		create('ed8b6d14-9db4-43a2-9334-fc0b9dbdda7c', true)
		expect(readChangesAhead).not.toHaveBeenCalled()
	})

	it('sends nothing without a route id', () => {
		create(undefined, true)
		expect(readChangesAhead).not.toHaveBeenCalled()
	})
})
