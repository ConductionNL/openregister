import { mkdtemp, readFile } from 'node:fs/promises'
import { tmpdir } from 'node:os'
import { join } from 'node:path'
import { execFileSync } from 'node:child_process'
import { expect, it } from 'vitest'
import { generateTypes } from '../src/index.js'

const OAS = {
  openapi: '3.1.0',
  info: { title: 'zaken', version: '1' },
  paths: {},
  components: { schemas: { zaak: { type: 'object', required: ['omschrijving'], properties: { omschrijving: { type: 'string' } } } } },
}

it('writes types a typed call compiles against and rejects a wrong field', async () => {
  const dir = await mkdtemp(join(tmpdir(), 'orc-'))
  const out = join(dir, 'or-types.ts')
  let requested = ''
  await generateTypes({
    baseUrl: 'https://x/', register: 'zaken', out, auth: { token: 't' },
    fetch: (async (u: string) => { requested = u; return new Response(JSON.stringify(OAS)) }) as unknown as typeof fetch,
  })
  expect(requested).toBe('https://x/index.php/apps/openregister/api/versions/1/oas?register=zaken')
  expect(await readFile(out, 'utf8')).toContain('omschrijving')
  const ok = join(dir, 'ok.ts')
  const bad = join(dir, 'bad.ts')
  const head = "import type { components } from './or-types.js'\ntype Zaak = components['schemas']['zaak']\ndeclare const zaak: Zaak\n"
  await import('node:fs/promises').then((fs) => Promise.all([fs.writeFile(ok, head + 'export const a: string = zaak.omschrijving\n'), fs.writeFile(bad, head + 'export const a = zaak.omschrijvingg\n')]))
  const tsc = join(process.cwd(), 'node_modules/.bin/tsc')
  const args = (f: string) => ['--noEmit', '--strict', '--module', 'ES2022', '--moduleResolution', 'Bundler', '--skipLibCheck', f]
  execFileSync(tsc, args(ok))
  expect(() => execFileSync(tsc, args(bad), { stdio: 'pipe' })).toThrow()
}, 60000)
