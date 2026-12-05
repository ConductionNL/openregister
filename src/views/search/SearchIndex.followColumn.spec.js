/**
 * The tables page turns on the follow column beside its personal lenses and
 * unread rows (record-star-follow-and-unread-on-screen task 3.1). Each row's
 * follow call is built from the page's register id and the schema's slug.
 *
 * @spec openspec/changes/record-star-follow-and-unread-on-screen/tasks.md#task-3.1
 */
import fs from 'fs'
import path from 'path'

const source = fs.readFileSync(path.join(__dirname, 'SearchIndex.vue'), 'utf8')
const indexPage = source.slice(source.indexOf('<CnIndexPage'), source.indexOf('>', source.indexOf('@quickFilterChange')))

describe('SearchIndex follow column', () => {
	it('asks CnIndexPage for the follow column, the lenses and the unread rows', () => {
		expect(indexPage).toContain('showFollowColumn')
		expect(indexPage).toContain(':personalLenses="personalLenses"')
		expect(indexPage).toContain('showUnreadRows')
	})

	it('passes the register as its id string, which the follow call needs', () => {
		expect(indexPage).toContain(':register="searchRegisterId"')
	})
})
