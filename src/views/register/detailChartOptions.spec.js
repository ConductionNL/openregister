/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec exclude Unit test of client-side plumbing.
 */

import {
	auditTrailChartOptions,
	distributionChartOptions,
	sizeChartOptions,
} from './detailChartOptions.js'

describe('detailChartOptions', () => {
	it('draws the audit trail as a zoomable, still line chart on the given dates and theme', () => {
		const options = auditTrailChartOptions(['2026-01-01', '2026-01-02'], 'dark')
		expect(options.chart).toMatchObject({
			type: 'line',
			toolbar: { show: true },
			zoom: { enabled: true },
			animations: { enabled: false },
		})
		expect(options.xaxis).toEqual({
			categories: ['2026-01-01', '2026-01-02'],
			title: { text: 'Date' },
		})
		expect(options.yaxis).toEqual({ title: { text: 'Number of Actions' } })
		expect(options.theme).toEqual({ mode: 'dark' })
		expect(options.colors).toHaveLength(3)
	})

	it('draws the distribution as a still pie that shrinks on a narrow screen', () => {
		const options = distributionChartOptions(['a', 'b'])
		expect(options.chart).toEqual({
			type: 'pie',
			animations: { enabled: false },
		})
		expect(options.labels).toEqual(['a', 'b'])
		expect(options.responsive).toEqual([
			{
				breakpoint: 480,
				options: { chart: { width: 200 }, legend: { position: 'bottom' } },
			},
		])
	})

	it('draws the sizes as still rounded columns over the size ranges', () => {
		const options = sizeChartOptions(['<1KB', '1-10KB'])
		expect(options.chart).toEqual({
			type: 'bar',
			animations: { enabled: false },
		})
		expect(options.plotOptions.bar).toEqual({
			horizontal: false,
			columnWidth: '55%',
			endingShape: 'rounded',
		})
		expect(options.xaxis).toEqual({
			categories: ['<1KB', '1-10KB'],
			title: { text: 'Size Range' },
		})
		expect(options.yaxis.title.text).toBe('Number of Objects')
	})

	it('builds fresh objects so two charts never share options', () => {
		const first = auditTrailChartOptions(['x'], 'light')
		const second = auditTrailChartOptions(['x'], 'light')
		first.chart.animations.enabled = true
		first.colors.push('#000')
		expect(second.chart.animations.enabled).toBe(false)
		expect(second.colors).toHaveLength(3)
		expect(distributionChartOptions([]).responsive[0]).not.toBe(
			distributionChartOptions([]).responsive[0],
		)
	})
})
