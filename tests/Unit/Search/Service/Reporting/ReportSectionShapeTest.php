<?php

/**
 * ReportSectionShape refuses a malformed metric or histogram section and passes the rest.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Search\Service\Reporting
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/histogram-labels-and-early-check/specs/rapportage-bi-export/spec.md
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Reporting;

use InvalidArgumentException;
use OCA\OpenRegister\Search\Service\Reporting\ReportSectionShape;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Tests for ReportSectionShape.
 */
#[CoversClass(ReportSectionShape::class)]
final class ReportSectionShapeTest extends TestCase {

	/**
	 * Malformed sections and the text their refusal contains.
	 *
	 * @return array<string, array{0: array<string, mixed>, 1: string}>
	 */
	public static function malformed(): array {
		return [
			'metric with an unknown function' => [['type' => 'metric', 'expression' => 'STDDEV(a)'], 'STDDEV'],
			'histogram with descending buckets' => [['type' => 'histogram', 'field' => 'a', 'buckets' => [30, 7]], 'ascending numbers'],
			'histogram without a field or dates' => [['type' => 'histogram', 'buckets' => [7]], 'Name a `field`'],
			'histogram with an empty field' => [['type' => 'histogram', 'field' => '', 'buckets' => [7]], 'Name a `field`'],
			'histogram with dates that are not a map' => [['type' => 'histogram', 'dates' => 'TODAY', 'buckets' => [7]], 'Name a `field`'],
		];
	}//end malformed()

	/**
	 * A malformed section is refused with a message naming what is wrong.
	 *
	 * @param array<string, mixed> $section The section.
	 * @param string               $message Text the refusal contains.
	 *
	 * @return void
	 */
	#[DataProvider('malformed')]
	public function testAMalformedSectionIsRefused(array $section, string $message): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage($message);

		(new ReportSectionShape())->assert($section);
	}//end testAMalformedSectionIsRefused()

	/**
	 * Well-formed metric and histogram sections, and sections of other types, pass.
	 *
	 * @return void
	 */
	public function testWellFormedSectionsPass(): void {
		$this->expectNotToPerformAssertions();

		$shape = new ReportSectionShape();
		$shape->assert(['type' => 'metric', 'expression' => 'MEDIAN(a)']);
		$shape->assert(['type' => 'histogram', 'field' => 'a', 'buckets' => [7, 30]]);
		$shape->assert(['type' => 'histogram', 'dates' => ['later' => 'TODAY', 'earlier' => 'startedAt'], 'buckets' => [7]]);
		$shape->assert(['type' => 'grouped', 'groupBy' => 'status']);
		$shape->assert(['groupBy' => 'status']);
	}//end testWellFormedSectionsPass()
}//end class
