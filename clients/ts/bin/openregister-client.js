#!/usr/bin/env node
import { generateTypes } from '../dist/generate.js'

const [command, ...rest] = process.argv.slice(2)
const flags = {}
for (let i = 0; i < rest.length; i += 2) flags[rest[i].replace(/^--/, '')] = rest[i + 1]
if (command !== 'generate' || !flags.url || !flags.register || !flags.out) {
  console.error('Usage: openregister-client generate --url <base> --register <slug> --out <file>\nCredentials: OPENREGISTER_USER and OPENREGISTER_PASSWORD, or OPENREGISTER_TOKEN.')
  process.exit(2)
}
const auth = process.env.OPENREGISTER_TOKEN
  ? { token: process.env.OPENREGISTER_TOKEN }
  : { username: process.env.OPENREGISTER_USER ?? '', password: process.env.OPENREGISTER_PASSWORD ?? '' }
await generateTypes({ baseUrl: flags.url, register: flags.register, out: flags.out, auth })
console.log(`Wrote ${flags.out}`)
