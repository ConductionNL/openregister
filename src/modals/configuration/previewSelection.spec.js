import {
	changeText,
	defaultSelection,
	isSelectable,
	previewGroups,
	rowKey,
	selectionCount,
} from './previewSelection.js'

const preview = {
	registers: [
		{
			type: 'register',
			action: 'create',
			slug: 'zaken',
			title: 'Zaken',
			changes: [],
		},
	],
	schemas: [
		{
			type: 'schema',
			action: 'skip',
			slug: 'zaaktype',
			reason: 'Remote version (1.0.0) is not newer than current version (1.0.0)',
		},
	],
	objects: [
		{
			type: 'object',
			action: 'create',
			register: 'zaken',
			schema: 'zaaktype',
			slug: 'omgevingsvergunning',
			title: 'Omgevingsvergunning',
		},
		{
			type: 'object',
			action: 'update',
			register: 'zaken',
			schema: 'zaaktype',
			slug: 'bouw',
			title: 'Bouwen',
			changes: [{ field: 'title', current: 'Bouw', proposed: 'Bouwen' }],
		},
		{
			type: 'object',
			action: 'update',
			register: '',
			schema: 'zaaktype',
			slug: 'nokey',
		},
	],
	metadata: { localVersion: '1.0.0', remoteVersion: '1.1.0' },
}

describe('previewSelection', () => {
	it('keys an object row as register:schema:slug, so it selects exactly that object', () => {
		expect(rowKey('objects', preview.objects[0])).toBe(
			'zaken:zaaktype:omgevingsvergunning',
		)
		expect(rowKey('registers', preview.registers[0])).toBe('zaken')
		expect(rowKey('objects', preview.objects[2])).toBeNull()
		expect(rowKey('objects', null)).toBeNull()
	})

	it('offers create and update rows with a key, never skip rows', () => {
		expect(isSelectable('schemas', preview.schemas[0])).toBe(false)
		expect(isSelectable('objects', preview.objects[1])).toBe(true)
		expect(isSelectable('objects', preview.objects[2])).toBe(false)
	})

	it('groups the rows per kind and picks every create and update row by default', () => {
		const groups = previewGroups(preview)
		expect(groups.map((g) => g.kind)).toEqual([
			'registers',
			'schemas',
			'objects',
		])
		expect(groups[2].rows[1].changes).toEqual([
			{ field: 'title', current: 'Bouw', proposed: 'Bouwen' },
		])
		expect(groups[1].rows[0].changes).toEqual([])
		const selection = defaultSelection(groups)
		expect(selection).toEqual({
			registers: ['zaken'],
			schemas: [],
			objects: ['zaken:zaaktype:omgevingsvergunning', 'zaken:zaaktype:bouw'],
		})
		expect(selectionCount(selection)).toBe(3)
	})

	it('reads an empty or missing preview as nothing to offer', () => {
		expect(previewGroups(null)).toEqual([])
		expect(previewGroups({ registers: [], schemas: [], objects: [] })).toEqual(
			[],
		)
		expect(selectionCount(undefined)).toBe(0)
	})

	it('writes change values as text', () => {
		expect(changeText(null)).toBe('')
		expect(changeText({ a: 1 })).toBe('{"a":1}')
		expect(changeText(3)).toBe('3')
	})
})

describe('rowKey edges', () => {
	it('needs a non-empty slug, and a register and schema for an object', () => {
		expect(rowKey('schemas', null)).toBeNull()
		expect(rowKey('schemas', { slug: '' })).toBeNull()
		expect(rowKey('schemas', { slug: 7 })).toBeNull()
		expect(rowKey('schemas', { slug: 'zaaktype' })).toBe('zaaktype')
		expect(rowKey('objects', { slug: 'x', register: 'r' })).toBeNull()
		expect(rowKey('objects', { slug: 'x', schema: 's' })).toBeNull()
		expect(rowKey('objects', { slug: 'x', register: 'r', schema: 's' })).toBe(
			'r:s:x',
		)
	})
})
