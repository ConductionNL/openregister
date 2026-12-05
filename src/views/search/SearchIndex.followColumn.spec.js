/**
 * The tables page shows its personal lenses and unread rows
 * (record-star-follow-and-unread-on-screen task 3.1). The follow column stays
 * off until nextcloud-vue keeps the schema's columns beside it: today a page
 * that declares no columns of its own loses all of them once the follow
 * column is the only declared one. Each row's follow call needs the page's
 * register id, which the page passes.
 *
 * @spec openspec/changes/record-star-follow-and-unread-on-screen/tasks.md#task-3.1
 */
import fs from 'fs'
import path from 'path'

const source = fs.readFileSync(path.join(__dirname, 'SearchIndex.vue'), 'utf8')
const indexPage = source.slice(source.indexOf('<CnIndexPage'), source.indexOf('>', source.indexOf('@quickFilterChange')))

describe('SearchIndex follow column', () => {
	it('asks CnIndexPage for the lenses and the unread rows', () => {
		expect(indexPage).toContain(':personalLenses="personalLenses"')
		expect(indexPage).toContain('showUnreadRows')
	})

	it('keeps the follow column off for now', () => {
		expect(indexPage).not.toContain('showFollowColumn')
	})

	it('passes the register as its id string, which the follow call needs', () => {
		expect(indexPage).toContain(':register="searchRegisterId"')
	})
})
