/*!
 * @spec openspec/specs/saved-search-views/spec.md#requirement-the-search-page-renders-a-gallery-view-as-cards
 * @license EUPL-1.2
 * @copyright 2026 Conduction B.V.
 */

import {
	cardSize,
	COVER_KEY,
	coverUrl,
	galleryCardFields,
	galleryCards,
	gallerySchema,
	previewUrl,
	recordCover,
	recordOfCard,
} from './galleryCards.js'

jest.mock('@nextcloud/router', () => ({
	generateUrl: (path, params = {}) =>
		'/index.php' + path.replace(/{(\w+)}/g, (_, key) => params[key]),
}))

const schema = {
	properties: {
		adres: { type: 'string' },
		foto: { type: 'file' },
		plaatje: { type: 'string', format: 'image' },
	},
	configuration: { objectImageField: 'plaatje', objectNameField: 'naam' },
}

describe('gallery cards', () => {
	it('takes the thumbnail from the preview service, sized by the card size', () => {
		expect(previewUrl(42, { size: 'small' })).toBe(
			'/index.php/core/preview?fileId=42&x=128&y=128&a=1',
		)
		expect(previewUrl('7', { size: 'large' })).toBe(
			'/index.php/core/preview?fileId=7&x=512&y=512&a=1',
		)
		expect(previewUrl(7, { size: 'huge' })).toBe(
			'/index.php/core/preview?fileId=7&x=256&y=256&a=1',
		)
	})

	it('reads the card size, medium when unset or unknown', () => {
		expect(cardSize({ cardSize: 'large' })).toBe('large')
		expect(cardSize({ cardSize: 'huge' })).toBe('medium')
		expect(cardSize(undefined)).toBe('medium')
	})

	it('makes a cover of a file, the first usable file of a list, a file URL or an image URL', () => {
		expect(coverUrl({ id: 11, downloadUrl: '/full' }, { size: 'medium' })).toBe(
			'/index.php/core/preview?fileId=11&x=256&y=256&a=1',
		)
		expect(
			coverUrl([null, { title: 'x' }, { id: 12 }], { size: 'medium' }),
		).toBe('/index.php/core/preview?fileId=12&x=256&y=256&a=1')
		expect(coverUrl({ downloadUrl: '/dl/1' }, { size: 'medium' })).toBe('/dl/1')
		expect(coverUrl({ accessUrl: '/share/1' }, { size: 'medium' })).toBe(
			'/share/1',
		)
		expect(coverUrl('https://example.org/pand.jpg', { size: 'medium' })).toBe(
			'https://example.org/pand.jpg',
		)
		expect(coverUrl(13, { size: 'small' })).toBe(
			'/index.php/core/preview?fileId=13&x=128&y=128&a=1',
		)
		expect(coverUrl('', { size: 'medium' })).toBeNull()
		expect(coverUrl({}, { size: 'medium' })).toBeNull()
		expect(coverUrl([], { size: 'medium' })).toBeNull()
		expect(coverUrl(true, { size: 'medium' })).toBeNull()
	})

	it('uses the rendered @self.image when the view names no cover or the schema image field', () => {
		const record = { foto: null, '@self': { image: '/img/1.png' } }
		expect(recordCover(record, { gallery: {}, schema })).toBe('/img/1.png')
		expect(
			recordCover(
				{ '@self': { image: '/img/2.png' } },
				{ gallery: { coverField: 'plaatje' }, schema },
			),
		).toBe('/img/2.png')
		expect(
			recordCover(record, { gallery: { coverField: 'foto' }, schema }),
		).toBeNull()
		expect(
			recordCover(
				{ foto: { id: 5 }, '@self': { image: '/img/3.png' } },
				{ gallery: { coverField: 'foto' }, schema },
			),
		).toBe('/index.php/core/preview?fileId=5&x=256&y=256&a=1')
	})

	it('puts each cover under the cover key and leaves a card without one bare', () => {
		const cards = galleryCards(
			[
				{ id: 'a', foto: { id: 5 } },
				{ id: 'b', foto: null, [COVER_KEY]: 'stale' },
			],
			{ gallery: { coverField: 'foto', cardSize: 'small' }, schema },
		)
		expect(cards[0][COVER_KEY]).toBe(
			'/index.php/core/preview?fileId=5&x=128&y=128&a=1',
		)
		expect(cards[1]).toEqual({ id: 'b', foto: null })
		expect(galleryCards(null, { gallery: {}, schema })).toEqual([])
	})

	it('draws the cards with the view title field and the cover as image, the schema otherwise kept', () => {
		const drawn = gallerySchema(schema, { titleField: 'adres' })
		expect(drawn.configuration).toEqual({
			objectImageField: COVER_KEY,
			objectNameField: 'adres',
		})
		expect(drawn.properties).toBe(schema.properties)
		expect(schema.configuration.objectImageField).toBe('plaatje')
		expect(gallerySchema(null, {}).configuration).toEqual({
			objectImageField: COVER_KEY,
		})
		expect(gallerySchema(schema, {}).configuration.objectNameField).toBe('naam')
	})

	it('lists at most four card fields, strings only', () => {
		expect(
			galleryCardFields({ cardFields: ['a', '', 3, 'b', 'c', 'd', 'e'] }),
		).toEqual(['a', 'b', 'c', 'd'])
		expect(galleryCardFields({})).toEqual([])
	})

	it("takes a record's file thumbnail from the record's own preview route, which the reader can reach", () => {
		const record = {
			titel: 'Rood',
			foto: { id: 297 },
			'@self': { id: 'uuid-1', register: 51, schema: 68 },
		}

		expect(
			recordCover(record, {
				gallery: { coverField: 'foto', cardSize: 'medium' },
				schema: {},
			}),
		).toBe(
			'/index.php/apps/openregister/api/v1/objects/51/68/uuid-1/files/297/preview?width=256&height=256',
		)
		expect(previewUrl(297, { size: 'medium', record })).toBe(
			'/index.php/apps/openregister/api/v1/objects/51/68/uuid-1/files/297/preview?width=256&height=256',
		)
	})

	it("falls back to Nextcloud's preview service when the record is not known", () => {
		expect(previewUrl(297, { size: 'medium' })).toBe(
			'/index.php/core/preview?fileId=297&x=256&y=256&a=1',
		)
		expect(
			previewUrl(297, {
				size: 'medium',
				record: { '@self': { id: 'uuid-1' } },
			}),
		).toBe('/index.php/core/preview?fileId=297&x=256&y=256&a=1')
	})

	it('gives a card back as its record, without the cover it was given for display', () => {
		const [card] = galleryCards(
			[
				{
					id: 'r1',
					titel: 'Rood',
					foto: { id: 5 },
					'@self': { id: 'r1', register: 1, schema: 2 },
				},
			],
			{ gallery: { coverField: 'foto' }, schema: {} },
		)

		expect(card[COVER_KEY]).toBeTruthy()
		expect(recordOfCard(card)).toEqual({
			id: 'r1',
			titel: 'Rood',
			foto: { id: 5 },
			'@self': { id: 'r1', register: 1, schema: 2 },
		})
		// The card itself is left as it was.
		expect(card[COVER_KEY]).toBeTruthy()
		expect(recordOfCard(null)).toBeNull()
	})
	it('reads a file id from a number, a digit string or a file object, and a file URL otherwise', () => {
		expect(coverUrl('12', { size: 'small' })).toBe(
			'/index.php/core/preview?fileId=12&x=128&y=128&a=1',
		)
		expect(coverUrl({ id: '5' }, { size: 'small' })).toBe(
			'/index.php/core/preview?fileId=5&x=128&y=128&a=1',
		)
		expect(coverUrl({ id: 'abc', url: '/u' }, { size: 'small' })).toBe('/u')
		expect(
			coverUrl(
				{ id: null, downloadUrl: '', accessUrl: '', url: '/x' },
				{ size: 'small' },
			),
		).toBe('/x')
		expect(coverUrl('   ', { size: 'small' })).toBeNull()
		expect(coverUrl(null, { size: 'small' })).toBeNull()
		expect(coverUrl(undefined, { size: 'small' })).toBeNull()
	})

	it("takes the record id when the record's @self carries none", () => {
		expect(
			previewUrl(1, {
				size: 'small',
				record: { id: 'r9', '@self': { register: 1, schema: 2 } },
			}),
		).toBe(
			'/index.php/apps/openregister/api/v1/objects/1/2/r9/files/1/preview?width=128&height=128',
		)
	})

	it('falls back to the schema image when the cover field is that image field and holds no cover', () => {
		const schema = { configuration: { objectImageField: 'foto' } }
		expect(
			recordCover(
				{ foto: '', '@self': { image: '/img/4.png' } },
				{ gallery: { coverField: 'foto' }, schema },
			),
		).toBe('/img/4.png')
		expect(
			recordCover(null, { gallery: { coverField: 'foto' }, schema: {} }),
		).toBeNull()
		expect(recordCover(null, { gallery: {}, schema: {} })).toBeNull()
		expect(
			recordCover(
				{ '@self': { image: '/img/5.png' } },
				{ gallery: null, schema: null },
			),
		).toBe('/img/5.png')
	})
})
