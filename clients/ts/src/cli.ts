#!/usr/bin/env node
// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
// SPDX-License-Identifier: EUPL-1.2

// openregister-client generate --url <base> --register <slug> --out <file>
import { writeFile } from 'node:fs/promises'
import { documentUrl, generateTypes } from './generate.ts'

const args = process.argv.slice(2)
const option = (name: string): string | undefined => {
	const at = args.indexOf(`--${name}`)
	return at === -1 ? undefined : args[at + 1]
}

async function main(): Promise<void> {
	const url = option('url')
	const register = option('register')
	const out = option('out')
	if (args[0] !== 'generate' || url === undefined || register === undefined || out === undefined) {
		console.error('Usage: openregister-client generate --url <base URL> --register <slug> --out <file.ts>')
		process.exitCode = 2
		return
	}
	const headers: Record<string, string> = { Accept: 'application/json' }
	const user = process.env.OPENREGISTER_USER
	const password = process.env.OPENREGISTER_PASSWORD
	if (user !== undefined && password !== undefined) {
		headers.Authorization = 'Basic ' + btoa(`${user}:${password}`)
	}
	const response = await fetch(documentUrl(url, register), { headers })
	if (response.ok === false) {
		throw new Error(`OpenRegister answered ${response.status} for the ${register} document`)
	}
	await writeFile(out, await generateTypes(await response.json() as Record<string, unknown>))
	console.log(`Wrote the types of register ${register} to ${out}`)
}

main().catch((error: unknown) => {
	console.error(error instanceof Error ? error.message : String(error))
	process.exitCode = 1
})
