import { registerWidget } from '@nextcloud/vue-richtext'

// Not installed in this repo's node_modules; the widget API is the edge.
jest.mock(
	'@nextcloud/vue-richtext',
	() => ({ __esModule: true, registerWidget: jest.fn() }),
	{ virtual: true },
)
jest.mock('./ObjectReferenceWidget.vue', () => ({
	__esModule: true,
	default: { name: 'ObjectReferenceWidget' },
}))
jest.mock('./NoAccessReferenceWidget.vue', () => ({
	__esModule: true,
	default: { name: 'NoAccessReferenceWidget' },
}))

describe('reference widget registration', () => {
	beforeAll(async () => {
		await import('./init.ts')
	})

	it('registers the object widget and the No access widget, and nothing else', () => {
		expect(registerWidget).toHaveBeenCalledTimes(2)
		expect(registerWidget.mock.calls.map((call) => call[0])).toEqual([
			'openregister-object',
			'conduction-no-access',
		])
	})

	it('lazily resolves the No access widget component', async () => {
		const loader = registerWidget.mock.calls[1][1]
		await expect(loader()).resolves.toEqual({ name: 'NoAccessReferenceWidget' })
	})

	it('lazily resolves the ObjectReferenceWidget component', async () => {
		const loader = registerWidget.mock.calls[0][1]
		await expect(loader()).resolves.toEqual({ name: 'ObjectReferenceWidget' })
	})
})
