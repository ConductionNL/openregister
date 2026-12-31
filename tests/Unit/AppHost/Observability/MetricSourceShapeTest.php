<?php

/**
 * MetricSourceShape: a metric source with a well-formed groupBy, filter, label maps and
 * zeroLabels passes, and each malformed part is refused with a message naming the metric.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\AppHost\Observability;

use OCA\OpenRegister\AppHost\Observability\MetricSourceShape;
use OCA\OpenRegister\AppHost\Observability\ObservabilityValidationException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[UsesClass(\OCA\OpenRegister\AppHost\Observability\DescriptorValue::class)]
#[UsesClass(\OCA\OpenRegister\AppHost\Observability\MetricDescriptor::class)]
#[CoversClass(\OCA\OpenRegister\AppHost\Observability\MetricSourceShape::class)]
final class MetricSourceShapeTest extends TestCase {

	/**
	 * A source using every optional part correctly, and an empty source, pass.
	 *
	 * @return void
	 */
	public function testWellFormedSourcesPass(): void {
		MetricSourceShape::validate(name: 'empty', source: []);
		MetricSourceShape::validate(
			name: 'cases_total',
			source: [
				'groupBy' => ['status', 'zaak.type'],
				'filter' => ['status' => ['neq' => 'closed', 'like' => 'open%']],
				'labelMap' => ['status' => 'state'],
				'labelDefaults' => ['state' => 'unknown'],
				'zeroLabels' => [['state' => 'open'], ['state' => 'closed']],
			]
		);

		$this->addToAssertionCount(1);
	}//end testWellFormedSourcesPass()

	/**
	 * Malformed sources and the message each is refused with.
	 *
	 * @return array<string, array{0: array, 1: string}>
	 */
	public static function malformedSources(): array {
		return [
			'groupBy not an array'       => [['groupBy' => 'status'], 'Metric "m" groupBy must be an array.'],
			'groupBy field invalid'      => [['groupBy' => ['st atus']], 'Metric "m" groupBy field "st atus" is invalid.'],
			'groupBy field not a string' => [['groupBy' => [['a']]], 'Metric "m" groupBy field "array" is invalid.'],
			'filter not an object'       => [['filter' => 'x'], 'Metric "m" filter must be an object.'],
			'filter field invalid'       => [['filter' => ['a-b' => ['eq' => 1]]], 'Metric "m" filter field "a-b" is invalid.'],
			'filter without operators'   => [['filter' => ['a' => 1]], 'Metric "m" filter "a" must map operators to values.'],
			'filter operator unknown'    => [
				['filter' => ['a' => ['in' => [1]]]],
				'Metric "m" filter operator "in" is not allowed (allowed: eq, neq, lt, lte, gt, gte, like).',
			],
			'labelMap not an object'     => [['labelMap' => 'x'], 'Metric "m" labelMap must be an object.'],
			'labelMap column invalid'    => [['labelMap' => ['a.b' => 'c']], 'Metric "m" labelMap column "a.b" is invalid.'],
			'labelDefaults not scalar'   => [['labelDefaults' => ['a' => ['b']]], 'Metric "m" labelDefaults value for "a" must be scalar.'],
			'zeroLabels not a list'      => [
				['groupBy' => ['a'], 'zeroLabels' => ['x' => ['a' => 1]]],
				'Metric "m" zeroLabels must be a list of label objects.',
			],
			'zeroLabels not an array'    => [['zeroLabels' => 'x'], 'Metric "m" zeroLabels must be a list of label objects.'],
			'zeroLabels without groupBy' => [['zeroLabels' => [['a' => 1]]], 'Metric "m" zeroLabels needs a groupBy.'],
			'zeroLabels, empty groupBy'  => [['groupBy' => [], 'zeroLabels' => [['a' => 1]]], 'Metric "m" zeroLabels needs a groupBy.'],
			'zeroLabels empty set'       => [
				['groupBy' => ['a'], 'zeroLabels' => [[]]],
				'Metric "m" zeroLabels must be a list of label objects.',
			],
			'zeroLabels bad column'      => [
				['groupBy' => ['a'], 'zeroLabels' => [['a b' => 1]]],
				'Metric "m" zeroLabels column "a b" is invalid.',
			],
		];
	}//end malformedSources()

	/**
	 * Each malformed part is refused with its own message.
	 *
	 * @param array  $source  The metric source.
	 * @param string $message The message expected.
	 *
	 * @return void
	 */
	#[DataProvider('malformedSources')]
	public function testMalformedSourceIsRefused(array $source, string $message): void {
		$this->expectException(ObservabilityValidationException::class);
		$this->expectExceptionMessage($message);

		MetricSourceShape::validate(name: 'm', source: $source);
	}//end testMalformedSourceIsRefused()
}//end class
