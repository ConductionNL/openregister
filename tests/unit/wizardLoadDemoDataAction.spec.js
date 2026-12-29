/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The example data cards load through the library's card step: CnAppRoot posts
 * `{ dataset: <card value> }` to the step's `loadAction`. The manifest names
 * that action and SetupController answers it, reading the posted `dataset`,
 * so the card the operator presses is the dataset the server loads.
 *
 * @spec openspec/specs/first-time-setup/spec.md
 */

import * as fs from 'fs'
import * as path from 'path'

const ROOT = path.resolve(__dirname, '../..')
const read = (rel) => fs.readFileSync(path.join(ROOT, rel), 'utf8')

describe('example data cards load through load-demo-data', () => {
	const manifest = JSON.parse(read('src/manifest.json'))
	const step = manifest.setup.steps.find((candidate) => candidate.id === 'demo-data')
	const controller = read('lib/Controller/SetupController.php')

	it('shows the datasets as cards, each with its own load', () => {
		expect(step).toBeDefined()
		expect(step.display).toBe('cards')
		expect(step.optionsSource).toBe('datasets')
		expect(step.loadAction).toBe('load-demo-data')
	})

	it('is an action SetupController answers', () => {
		expect(controller).toMatch(new RegExp(`'${step.loadAction}'\\s*=>`))
	})

	it('reads the dataset the card posted', () => {
		expect(controller).toMatch(/getParam\('dataset'\)/)
	})
})
