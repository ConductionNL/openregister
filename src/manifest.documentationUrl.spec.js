/**
 * #1922: every OpenRegister page that renders a CnIndexPage, CnDashboardPage or
 * CnDetailPage carries a Documentation link in its Actions menu. The link lives
 * in the manifest page's `config.documentationUrl`; CnPageRenderer forwards
 * config keys as props, so each custom view declares the prop and binds it.
 */
const fs = require('fs')
const path = require('path')
const manifest = require('./manifest.json')

const DOCS = 'https://openregister.conduction.nl/docs/'

const PAGES = {
	dashboard: 'views/dashboard/DashboardIndex.vue',
	registers: 'views/register/RegistersIndex.vue',
	registerDetail: 'views/register/RegisterDetail.vue',
	schemas: 'views/schema/SchemasIndex.vue',
	sources: 'views/source/SourcesIndex.vue',
	organisation: 'views/organisation/OrganisationsIndex.vue',
	applications: 'views/application/ApplicationsIndex.vue',
	tables: 'views/search/SearchIndex.vue',
	'audit-trails': 'views/logs/AuditTrailIndex.vue',
}

describe('page documentation links (#1922)', () => {
	it.each(Object.keys(PAGES))('manifest page %s names a docs page', (id) => {
		const page = manifest.pages.find((p) => p.id === id)
		expect(page).toBeDefined()
		expect(page.config?.documentationUrl).toMatch(new RegExp('^' + DOCS))
	})

	it.each(Object.entries(PAGES))(
		'%s view declares the prop and hands it to its Cn page',
		(id, file) => {
			const source = fs.readFileSync(path.join(__dirname, file), 'utf8')
			expect(source).toMatch(
				/props: \{[\s\S]*?documentationUrl: \{\s*type: String,/,
			)
			expect(source).toMatch(
				/<Cn(IndexPage|DashboardPage|DetailPage)\b[^>]*:documentationUrl="documentationUrl"/,
			)
		},
	)

	it.each(['flows', 'flow-task-inbox', 'connections'])(
		'index page %s names a docs page',
		(id) => {
			const page = manifest.pages.find((p) => p.id === id)
			expect(page.config.documentationUrl).toMatch(new RegExp('^' + DOCS))
		},
	)
})
