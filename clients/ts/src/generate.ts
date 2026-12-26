import { mkdir, writeFile } from 'node:fs/promises'
import { dirname } from 'node:path'
import openapiTS, { astToString } from 'openapi-typescript'
import { CONTRACT_VERSION } from './version.js'

export interface GenerateOptions {
  baseUrl: string
  register: string
  out: string
  auth: { username: string; password: string } | { token: string }
  fetch?: typeof fetch
}

/** Write TypeScript types for one register from the instance's OpenAPI document. */
export async function generateTypes(options: GenerateOptions): Promise<string> {
  const root = options.baseUrl.replace(/\/+$/, '')
  const url = `${root}/index.php/apps/openregister/api/versions/${CONTRACT_VERSION}/oas?register=${encodeURIComponent(options.register)}`
  const authorization = 'token' in options.auth
    ? `Bearer ${options.auth.token}`
    : `Basic ${Buffer.from(`${options.auth.username}:${options.auth.password}`).toString('base64')}`
  const response = await (options.fetch ?? fetch)(url, { headers: { Authorization: authorization, Accept: 'application/json' } })
  if (!response.ok) throw new Error(`Fetching the OpenAPI document failed with ${response.status}`)
  const ast = await openapiTS((await response.json()) as never)
  const source = astToString(ast)
  await mkdir(dirname(options.out), { recursive: true })
  await writeFile(options.out, source)
  return source
}
