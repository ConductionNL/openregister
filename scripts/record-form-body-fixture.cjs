/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Record what nextcloud-vue's validateV2.cjs says about a form config, for
 * FormBodyValidatorTest. The config is placed as the one `type: form` page of
 * a minimal manifest, exactly as FormBodyValidator::manifestFor() does, and the
 * errors validateManifestV2() returns are written into the fixture unchanged.
 *
 *   NODE_PATH=<node_modules with ajv and ajv-formats> \
 *     node scripts/record-form-body-fixture.cjs <nextcloud-vue checkout> <fixture.json>
 *
 * The fixture's `config` is read and its `validateV2` block rewritten.
 */

'use strict'

const { execFileSync } = require('child_process')
const fs = require('fs')
const path = require('path')

const [vueDir, fixturePath] = process.argv.slice(2)
if (!vueDir || !fixturePath) {
	console.error('usage: node scripts/record-form-body-fixture.cjs <nextcloud-vue checkout> <fixture.json>')
	process.exit(2)
}

const { validateManifestV2 } = require(path.resolve(vueDir, 'src/cli/validateV2.cjs'))
const schema = require(path.resolve(vueDir, 'src/schemas/app-manifest-v2.schema.json'))
const fixture = JSON.parse(fs.readFileSync(fixturePath, 'utf8'))

const manifest = {
	$schema: schema.$id,
	version: '2.0.0',
	menu: [],
	pages: [{ id: 'form', route: '/form', type: 'form', title: 'Form', config: fixture.config }],
}

let commit = 'unknown'
try {
	commit = execFileSync('git', ['-C', vueDir, 'rev-parse', 'HEAD'], { encoding: 'utf8' }).trim()
} catch {
	// Not a git checkout: the commit stays unknown.
}

const result = validateManifestV2(manifest)
fixture.validateV2 = {
	recordedFrom: `nextcloud-vue ${commit} src/cli/validateV2.cjs`,
	valid: result.valid,
	errors: result.errors,
}
fs.writeFileSync(fixturePath, JSON.stringify(fixture, null, '\t') + '\n')
console.log(`recorded ${result.errors.length} errors into ${fixturePath}`)
