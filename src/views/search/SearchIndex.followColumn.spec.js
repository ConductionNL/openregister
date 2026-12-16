/**
 * The tables page shows its personal lenses, unread rows and a follow column
 * (record-star-follow-and-unread-on-screen task 3.1). nextcloud-vue keeps the
 * schema's columns beside the follow column (nextcloud-vue#2847). Each row's
 * follow call needs the page's register id, which the page passes.
 *
 * @spec openspec/changes/archive/2026-12-05-record-star-follow-and-unread-on-screen/tasks.md#task-3.1
 */
import fs from 'fs'
import path from 'path'

const source = fs.readFileSync(path.join(__dirname, 'SearchIndex.vue'), 'utf8')
const indexPage = source.slice(
	source.indexOf('<CnIndexPage'),
	source.indexOf('>', source.indexOf('@quickFilterChange')),
)

describe('SearchIndex follow column', () => {
	it('asks CnIndexPage for the lenses and the unread rows', () => {
		expect(indexPage).toContain(':personalLenses="personalLenses"')
		expect(indexPage).toContain('showUnreadRows')
	})

	it('turns on the follow column', () => {
		expect(indexPage).toContain('showFollowColumn')
	})

	it('passes the register as its id string, which the follow call needs', () => {
		expect(indexPage).toContain(':register="searchRegisterId"')
	})
})
