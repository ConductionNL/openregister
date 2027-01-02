<?php

/**
 * A metric with one sample carries its labels and value as the only sample.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\AppHost\Observability;

use OCA\OpenRegister\AppHost\Observability\MetricSample;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\AppHost\Observability\MetricSample::class)]
final class MetricSampleTest extends TestCase {

	public function testASingleSampleCarriesItsLabelsAndValue(): void {
		$metric = MetricSample::single(
			name: 'pipelinq_leads_total',
			type: 'gauge',
			help: 'Open leads.',
			value: 7,
			labels: ['status' => 'open']
		);

		self::assertSame(
			expected: ['pipelinq_leads_total', 'gauge', 'Open leads.', [['labels' => ['status' => 'open'], 'value' => 7]]],
			actual: [$metric->name, $metric->type, $metric->help, $metric->samples]
		);
	}//end testASingleSampleCarriesItsLabelsAndValue()

	public function testASingleSampleWithoutLabelsHasEmptyLabels(): void {
		$metric = MetricSample::single(name: 'up', type: 'gauge', help: 'Up.', value: 1.5);

		self::assertSame(expected: [['labels' => [], 'value' => 1.5]], actual: $metric->samples);
	}//end testASingleSampleWithoutLabelsHasEmptyLabels()
}//end class
