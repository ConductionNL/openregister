/**
 * The check:manifest gate: it passes the shipped manifest, fails a broken one
 * with the path of the error, and refuses an absent or empty version, in the
 * Ajv path and in the structural fallback.
 *
 * @spec openspec/specs/openregister-app-manifest/spec.md#scenario-valid-manifest-passes-the-gate
 * @spec openspec/specs/openregister-app-manifest/spec.md#scenario-invalid-manifest-fails-the-gate
 * @spec openspec/specs/openregister-app-manifest/spec.md#scenario-validator-enforces-the-field
 * @spec openspec/specs/credential-broker/spec.md#scenario-manifest-with-credentials-validates
 * @spec openspec/specs/credential-broker/spec.md#scenario-manifest-without-credentials-still-validates
 */
const { spawnSync } = require('child_process')
const fs = require('fs')
const os = require('os')
const path = require('path')
const { structuralLint } = require('./validate-manifest.js')

const SCRIPT = path.join(__dirname, 'validate-manifest.js')
const SHIPPED = JSON.parse(
	fs.readFileSync(path.join(__dirname, '..', 'src', 'manifest.json'), 'utf8'),
)

let dir

/**
 * Run the gate against a manifest written to a temporary file.
 *
 * @param {object} manifest The manifest to check.
 * @return {{status: number, output: string}} Exit code and printed text.
 */
function runGate(manifest) {
	const file = path.join(dir, 'manifest.json')
	fs.writeFileSync(file, JSON.stringify(manifest))
	const run = spawnSync(process.execPath, [SCRIPT], {
		env: { ...process.env, APP_MANIFEST_PATH: file },
		encoding: 'utf8',
	})
	return { status: run.status, output: `${run.stdout}${run.stderr}` }
}

/**
 * A deep copy of the shipped manifest.
 *
 * @return {object} The copy.
 */
function shipped() {
	return JSON.parse(JSON.stringify(SHIPPED))
}

beforeAll(() => {
	dir = fs.mkdtempSync(path.join(os.tmpdir(), 'or-manifest-'))
})

afterAll(() => {
	fs.rmSync(dir, { recursive: true, force: true })
})

describe('check:manifest gate', () => {
	it('passes the shipped manifest with exit 0', () => {
		const run = runGate(shipped())

		expect(run.status).toBe(0)
		expect(run.output).toMatch(/PASS/)
	})

	it('fails an unknown page type with exit 1 and the path of the error', () => {
		const manifest = shipped()
		manifest.pages[0].type = 'no-such-type'

		const run = runGate(manifest)

		expect(run.status).toBe(1)
		expect(run.output).toMatch(/FAIL/)
		expect(run.output).toContain('/pages/0')
	})

	it('fails a page without its required id with exit 1', () => {
		const manifest = shipped()
		delete manifest.pages[0].id

		const run = runGate(manifest)

		expect(run.status).toBe(1)
		expect(run.output).toContain('/pages/0')
	})

	it.each([
		['absent', undefined],
		['empty', ''],
	])('fails an %s version with exit 1', (label, version) => {
		const manifest = shipped()
		if (version === undefined) {
			delete manifest.version
		} else {
			manifest.version = version
		}

		const run = runGate(manifest)

		expect(run.status).toBe(1)
		expect(run.output).toMatch(/version/)
	})
})

describe('check:manifest gate, the credentials field', () => {
	/**
	 * @e2e credential-broker::manifest-with-credentials-validates
	 */
	it('passes a manifest that declares a credential', () => {
		const manifest = shipped()
		manifest.credentials = [
			{ provider: 'github', reason: 'publish skills', scopes: ['repo'] },
		]

		const run = runGate(manifest)

		expect(run.status).toBe(0)
		expect(run.output).toMatch(/PASS/)
	})

	/**
	 * @e2e credential-broker::manifest-without-credentials-still-validates
	 */
	it('passes a manifest without a credentials field', () => {
		const manifest = shipped()
		delete manifest.credentials

		const run = runGate(manifest)

		expect(run.status).toBe(0)
		expect(run.output).toMatch(/PASS/)
	})

	it('fails a credential that names no provider, with the path of the error', () => {
		const manifest = shipped()
		manifest.credentials = [{ reason: 'publish skills', scopes: ['repo'] }]

		const run = runGate(manifest)

		expect(run.status).toBe(1)
		expect(run.output).toContain('/credentials/0')
	})

	it('fails a credential with a field the schema does not know', () => {
		const manifest = shipped()
		manifest.credentials = [{ provider: 'github', secret: 'not here' }]

		const run = runGate(manifest)

		expect(run.status).toBe(1)
		expect(run.output).toContain('/credentials/0')
	})
})

describe('structuralLint, the no-Ajv fallback', () => {
	it('finds no issue in the shipped manifest version, menu and pages', () => {
		const issues = structuralLint(shipped())

		expect(issues.filter((issue) => issue.startsWith('top-level'))).toEqual([])
	})

	it.each([
		['absent', undefined],
		['empty', ''],
	])('refuses an %s version', (label, version) => {
		const manifest = { menu: [], pages: [] }
		if (version !== undefined) {
			manifest.version = version
		}

		expect(structuralLint(manifest)).toContain(
			'top-level: version (string) is required',
		)
	})

	it('refuses a duplicate page id', () => {
		const page = { id: 'a', route: '/a', type: 'index', title: 'A' }

		expect(
			structuralLint({
				version: '1.0.0',
				menu: [],
				pages: [page, { ...page }],
			}),
		).toContain('pages[1].id: duplicate "a"')
	})
})
