<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Reporting;

use OCA\OpenRegister\Search\Service\Aggregation\AggregationQuery;
use OCA\OpenRegister\Search\Service\Reporting\ReportGroupRankingOptions;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The checks on a section's ordering options: each option's first problem is
 * named, in the order orderBy/direction, limit, other; a valid section has none.
 */
final class ReportGroupRankingOptionsTest extends TestCase {

	/**
	 * Sections with nothing wrong.
	 *
	 * @return array<string, array{array<string, mixed>}>
	 */
	public static function validSections(): array {
		return [
			'no options'             => [[]],
			'order by value, desc'   => [['orderBy' => 'value', 'direction' => 'desc']],
			'order by key, asc'      => [['orderBy' => 'key', 'direction' => 'asc']],
			'an orderBy list'        => [['orderBy' => [['field' => 'x']]]],
			'a limit of one'         => [['limit' => 1]],
			'a named rest row'       => [['limit' => 3, 'other' => 'rest']],
			'no rest row on average' => [['metric' => AggregationQuery::METRIC_AVG, 'other' => false]],
		];
	}

	/**
	 * Sections with one thing wrong, and the message that names it.
	 *
	 * @return array<string, array{array<string, mixed>, string}>
	 */
	public static function invalidSections(): array {
		return [
			'unknown orderBy'        => [['orderBy' => 'size'], '`orderBy` MUST be one of: value, key'],
			'unknown direction'      => [['direction' => 'up'], '`direction` MUST be one of: asc, desc'],
			'a limit of zero'        => [['limit' => 0], '`limit` MUST be a whole number of 1 or more'],
			'a limit as text'        => [['limit' => '5'], '`limit` MUST be a whole number of 1 or more'],
			'a blank rest label'     => [['other' => '  '], '`other` MUST be a label or false'],
			'other set to true'      => [['other' => true], '`other` MUST be a label or false'],
			'a rest row on average'  => [['metric' => AggregationQuery::METRIC_AVG, 'other' => 'rest'], '`other` cannot combine averages; set it to false'],
			'orderBy before limit'   => [['orderBy' => 'size', 'limit' => 0], '`orderBy` MUST be one of: value, key'],
			'limit before other'     => [['limit' => 0, 'other' => true], '`limit` MUST be a whole number of 1 or more'],
		];
	}

	/**
	 * @param array<string, mixed> $section The section.
	 */
	#[DataProvider('validSections')]
	public function testAValidSectionHasNoProblem(array $section): void {
		$this->assertNull(ReportGroupRankingOptions::problem(section: $section));
	}

	/**
	 * @param array<string, mixed> $section  The section.
	 * @param string               $expected The message.
	 */
	#[DataProvider('invalidSections')]
	public function testTheFirstProblemIsNamed(array $section, string $expected): void {
		$this->assertSame($expected, ReportGroupRankingOptions::problem(section: $section));
	}
}
