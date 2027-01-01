/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * DependenciesSection's pressure line, per state the backend reports:
 * switched off wins over under pressure, and only under pressure wants attention.
 *
 * @spec openspec/specs/load-shedding/spec.md
 */

import DependenciesSection from './DependenciesSection.vue'

jest.mock('@conduction/nextcloud-vue', () => ({
	__esModule: true,
	CnDataTable: { name: 'CnDataTable', render: () => null },
}))
jest.mock('@nextcloud/axios', () => ({
	__esModule: true,
	default: { get: jest.fn(), post: jest.fn() },
}))
jest.mock('@nextcloud/router', () => ({
	__esModule: true,
	generateUrl: (url) => '/index.php' + url,
}))
jest.mock('@nextcloud/l10n', () => ({
	__esModule: true,
	t: (_app, text) => text,
	translate: (_app, text) => text,
}))
jest.mock(
	'@nextcloud/vue',
	() =>
		new Proxy(
			{ __esModule: true },
			{
				get: (target, prop) =>
					prop in target
						? target[prop]
						: { name: String(prop), render: () => null },
			},
		),
)

/**
 * The pressure line for a reported pressure.
 *
 * @param {object} pressure The pressure.
 * @return {{text: string, attention: boolean}} The line.
 */
function lineFor(pressure) {
	return DependenciesSection.computed.pressureLine.call({ pressure })
}

describe('DependenciesSection pressure line', () => {
	it('says shedding is off, even under pressure', () => {
		expect(lineFor({ enabled: false, underPressure: true })).toEqual({
			text: 'Shedding under database pressure is switched off.',
			attention: false,
		})
	})

	it('wants attention under pressure', () => {
		expect(lineFor({ enabled: true, underPressure: true })).toEqual({
			text: 'The database is under pressure: heavy requests such as exports are refused for now.',
			attention: true,
		})
	})

	it('is calm otherwise', () => {
		expect(lineFor({ enabled: true, underPressure: false })).toEqual({
			text: 'The database is not under pressure.',
			attention: false,
		})
		expect(lineFor({})).toEqual({
			text: 'The database is not under pressure.',
			attention: false,
		})
	})
})
