// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
// SPDX-License-Identifier: EUPL-1.2

import { test } from 'node:test'
import assert from 'node:assert/strict'
import { generateTypes, typeName, documentUrl } from '../src/generate.ts'

const FIXTURE = {
	openapi: '3.1.0',
	info: { title: 'zaken', version: '1' },
	paths: {},
	components: { schemas: { zaak: { type: 'object', properties: { omschrijving: { type: 'string' } }, required: ['omschrijving'] }, 'zaak-type': { type: 'object' } } },
}

test('a register document becomes types with one alias per schema', async () => {
	const source = await generateTypes(FIXTURE)
	assert.match(source, /omschrijving: string;/)
	assert.match(source, /export type Zaak = components\['schemas'\]\["zaak"\]/)
	assert.match(source, /export type ZaakType = components\['schemas'\]\["zaak-type"\]/)
})

test('schema names become identifiers', () => {
	assert.equal(typeName('zaak-type'), 'ZaakType')
	assert.equal(typeName('1x'), 'Schema1x')
})

test('the document URL asks for one register on this contract', () => {
	assert.equal(documentUrl('https://x/', 'zaken'), 'https://x/index.php/apps/openregister/api/versions/1/oas?register=zaken')
})

test('a wrong field on a generated type is a compile error', async () => {
	const { mkdtemp, writeFile } = await import('node:fs/promises')
	const { tmpdir } = await import('node:os')
	const { join, resolve } = await import('node:path')
	const ts = (await import('typescript')).default
	const dir = await mkdtemp(join(tmpdir(), 'or-types-'))
	await writeFile(join(dir, 'or-types.ts'), await generateTypes(FIXTURE))
	const client = resolve('src/index.ts')
	const use = (field: string) => `import { OpenRegisterClient } from ${JSON.stringify(client)}\n`
		+ `import type { Zaak } from './or-types.ts'\n`
		+ `export async function read(c: OpenRegisterClient): Promise<string> {\n`
		+ `\tconst zaak = await c.objects.get<Zaak>('zaken', 'zaak', 'id')\n\treturn zaak.${field}\n}\n`
	const diagnose = async (field: string): Promise<string[]> => {
		const file = join(dir, `use-${field}.ts`)
		await writeFile(file, use(field))
		const program = ts.createProgram([file], {
			strict: true, noEmit: true, target: ts.ScriptTarget.ES2022, module: ts.ModuleKind.NodeNext,
			moduleResolution: ts.ModuleResolutionKind.NodeNext, allowImportingTsExtensions: true,
			lib: ['lib.es2022.d.ts', 'lib.dom.d.ts'], types: [], skipLibCheck: true,
		})
		return ts.getPreEmitDiagnostics(program).map((d) => ts.flattenDiagnosticMessageText(d.messageText, '\n'))
	}
	assert.deepEqual(await diagnose('omschrijving'), [])
	const errors = await diagnose('omschrijvingg')
	assert.equal(errors.length, 1)
	assert.match(errors[0], /Property 'omschrijvingg' does not exist on type/)
})
