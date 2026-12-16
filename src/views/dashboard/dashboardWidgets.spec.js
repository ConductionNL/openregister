/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

import { pieChartOptions } from './dashboardWidgets.js'

describe("the dashboard's objects distribution chart", () => {
	it('🔴 draws without animation, so the chart does not redraw on every frame of a load', () => {
		expect(pieChartOptions(['A', 'B']).chart).toEqual({
			type: 'pie',
			animations: { enabled: false },
		})
	})

	it('keeps its labels, bottom legend and small-screen width', () => {
		const options = pieChartOptions(['A', 'B'])

		expect(options.labels).toEqual(['A', 'B'])
		expect(options.legend).toEqual({ position: 'bottom' })
		expect(options.responsive[0]).toEqual({
			breakpoint: 480,
			options: { chart: { width: 200 }, legend: { position: 'bottom' } },
		})
	})
})
