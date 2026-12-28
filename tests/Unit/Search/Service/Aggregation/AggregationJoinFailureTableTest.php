<?php

/**
 * The failure table AggregationJoinAnnotationValidator reads from aggregation-join-failures.json.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Search\Service\Aggregation
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Aggregation;

use OCA\OpenRegister\Search\Service\Aggregation\AggregationJoinAnnotationValidator;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * @spec exclude refactor: the table moved out of AggregationJoinAnnotationValidator unchanged, no capability of its own
 */
class AggregationJoinFailureTableTest extends TestCase {

	/**
	 * Read the failure table through the validator's own reader.
	 *
	 * @return array<string, array{0: string, 1: string}> The table.
	 */
	private static function failures(): array {
		$reader = new ReflectionMethod(AggregationJoinAnnotationValidator::class, 'failureTable');

		return $reader->invoke(null, 'failures');
	}

	public function testTheTableNamesEveryJoinFailure(): void {
		$this->assertSame(
			[
				'malformed',
				'through-empty',
				'on-field-unknown',
				'on-malformed',
				'select-empty',
				'select-malformed',
				'filter-malformed',
				'requires-groupby',
			],
			array_keys(self::failures())
		);
	}

	public function testEveryFailureIsAJoinCodeAndAFormatNamingTheAggregation(): void {
		foreach (self::failures() as $key => $entry) {
			$this->assertTrue(array_is_list($entry), $key);
			$this->assertCount(2, $entry, $key);
			$this->assertStringStartsWith('aggregation-join-', $entry[0], $key);
			$this->assertStringStartsWith('Aggregation "%s"', $entry[1], $key);
		}
	}
}
