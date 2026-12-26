#!/usr/bin/env node
// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
// SPDX-License-Identifier: EUPL-1.2

// openregister-client generate --url <base> --register <slug> --out <file>
// openregister-client contract-test --base-url <base> --user <user> --password <app password>
import { writeFile } from 'node:fs/promises'
import { runContractSuite } from './contract.ts'
import { documentUrl, generateTypes } from './generate.ts'

const args = process.argv.slice(2)
const option = (name: string): string | undefined => {
	const at = args.indexOf(`--${name}`)
	return at === -1 ? undefined : args[at + 1]
}

const USAGE = 'Usage:\n'
	+ '  openregister-client generate --url <base URL> --register <slug> --out <file.ts>\n'
	+ '  openregister-client contract-test --base-url <base URL> --user <user> --password <app password>\n'
	+ 'The password may also come from OPENREGISTER_PASSWORD.'

async function generate(): Promise<void> {
	const url = option('url')
	const register = option('register')
	const out = option('out')
	if (url === undefined || register === undefined || out === undefined) {
		console.error(USAGE)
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

async function contractTest(): Promise<void> {
	const baseUrl = option('base-url')
	const user = option('user') ?? process.env.OPENREGISTER_USER
	const password = option('password') ?? process.env.OPENREGISTER_PASSWORD
	if (baseUrl === undefined || user === undefined || password === undefined) {
		console.error(USAGE)
		process.exitCode = 2
		return
	}
	const checks = await runContractSuite({ baseUrl, user, password })
	for (const entry of checks) {
		console.log(`${entry.ok ? 'pass' : 'FAIL'}  ${entry.name}: ${entry.detail}`)
	}
	const failed = checks.filter((entry) => entry.ok === false).length
	console.log(failed === 0 ? `Contract suite passed (${checks.length} checks).` : `Contract suite failed: ${failed} of ${checks.length} checks.`)
	process.exitCode = failed === 0 ? 0 : 1
}

const commands: Record<string, () => Promise<void>> = { generate, 'contract-test': contractTest }
const command = commands[args[0] ?? '']
if (command === undefined) {
	console.error(USAGE)
	process.exitCode = 2
} else {
	command().catch((error: unknown) => {
		console.error(error instanceof Error ? error.message : String(error))
		process.exitCode = 1
	})
}
