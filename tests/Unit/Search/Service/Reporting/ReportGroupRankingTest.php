<?php

/**
 * Unit tests for ReportGroupRanking.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Search\Service\Reporting
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Reporting;

use InvalidArgumentException;
use OCA\OpenRegister\Search\Service\Reporting\ReportGroupRanking;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * A grouped section ordered by its figure or key, cut after N, with the rest in one row.
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
 */
final class ReportGroupRankingTest extends TestCase {

	/**
	 * Twenty groups `g01` to `g20`, group n counting n.
	 *
	 * @return array<int, array{key: string, value: int}>
	 */
	private static function twentyGroups(): array {
		$groups = [];
		foreach (range(1, 20) as $n) {
			$groups[] = ['key' => sprintf('g%02d', $n), 'value' => $n];
		}

		shuffle($groups);
		return $groups;
	}//end twentyGroups()

	/**
	 * Scenario "Top five": five groups in order and one `other` row with the rest.
	 *
	 * @return void
	 */
	public function testTopFiveKeepsFiveInOrderAndSumsTheRestAsOther(): void {
		$result = (new ReportGroupRanking())->ranked(
			groups: self::twentyGroups(),
			section: ['orderBy' => 'value', 'direction' => 'desc', 'limit' => 5]
		);

		$this->assertSame(expected: ['g20', 'g19', 'g18', 'g17', 'g16', 'other'], actual: array_column($result, 'key'));
		$this->assertSame(expected: [20, 19, 18, 17, 16, 120], actual: array_column($result, 'value'));
		$this->assertTrue(condition: $result[5]['other']);
	}//end testTopFiveKeepsFiveInOrderAndSumsTheRestAsOther()

	/**
	 * Scenario "Ties": equal counts at the cut are ordered by key, whatever order they came in.
	 *
	 * @return void
	 */
	public function testTiesAtTheCutAreOrderedByKey(): void {
		$section = ['orderBy' => 'value', 'direction' => 'desc', 'limit' => 2];
		$groups = [['key' => 'b', 'value' => 3], ['key' => 'c', 'value' => 9], ['key' => 'a', 'value' => 3]];

		$ranking = new ReportGroupRanking();
		$this->assertSame(expected: ['c', 'a', 'other'], actual: array_column($ranking->ranked(groups: $groups, section: $section), 'key'));
		$this->assertSame(expected: ['c', 'a', 'other'], actual: array_column($ranking->ranked(groups: array_reverse($groups), section: $section), 'key'));
	}//end testTiesAtTheCutAreOrderedByKey()

	/**
	 * Without `orderBy` or `limit` the groups are returned untouched.
	 *
	 * @return void
	 */
	public function testWithoutOptionsTheGroupsAreUntouched(): void {
		$groups = [['key' => 'b', 'value' => 1], ['key' => 'a', 'value' => 2]];

		$this->assertSame(expected: $groups, actual: (new ReportGroupRanking())->ranked(groups: $groups, section: ['groupBy' => 'status']));
	}//end testWithoutOptionsTheGroupsAreUntouched()

	/**
	 * Ordering without a limit sorts and keeps every group; by key it defaults to ascending.
	 *
	 * @return void
	 */
	public function testOrderingWithoutLimitKeepsEveryGroup(): void {
		$groups = [['key' => 'b', 'value' => 1], ['key' => 'c', 'value' => 5], ['key' => 'a', 'value' => 2]];
		$ranking = new ReportGroupRanking();

		$this->assertSame(expected: ['a', 'b', 'c'], actual: array_column($ranking->ranked(groups: $groups, section: ['orderBy' => 'key']), 'key'));
		$this->assertSame(expected: ['c', 'b', 'a'], actual: array_column($ranking->ranked(groups: $groups, section: ['orderBy' => 'key', 'direction' => 'desc']), 'key'));
		$this->assertSame(expected: ['b', 'a', 'c'], actual: array_column($ranking->ranked(groups: $groups, section: ['orderBy' => 'value', 'direction' => 'asc']), 'key'));
	}//end testOrderingWithoutLimitKeepsEveryGroup()

	/**
	 * A limit alone orders by value, highest first; a limit the groups do not reach adds no rest row.
	 *
	 * @return void
	 */
	public function testALimitAloneOrdersByValueAndNeedsARest(): void {
		$groups = [['key' => 'a', 'value' => 1], ['key' => 'b', 'value' => 5]];
		$ranking = new ReportGroupRanking();

		$this->assertSame(expected: ['b', 'a'], actual: array_column($ranking->ranked(groups: $groups, section: ['limit' => 2]), 'key'));
		$this->assertSame(expected: ['b', 'other'], actual: array_column($ranking->ranked(groups: $groups, section: ['limit' => 1]), 'key'));
	}//end testALimitAloneOrdersByValueAndNeedsARest()

	/**
	 * The rest row takes the section's label, or is left out when `other` is false.
	 *
	 * @return void
	 */
	public function testTheRestRowIsLabelledOrLeftOut(): void {
		$groups = [['key' => 'a', 'value' => 1], ['key' => 'b', 'value' => 5], ['key' => 'c', 'value' => 2]];
		$ranking = new ReportGroupRanking();

		$labelled = $ranking->ranked(groups: $groups, section: ['limit' => 1, 'other' => 'Overig']);
		$this->assertSame(expected: [['key' => 'b', 'value' => 5], ['key' => 'Overig', 'value' => 3, 'other' => true]], actual: $labelled);

		$cut = $ranking->ranked(groups: $groups, section: ['limit' => 1, 'other' => false]);
		$this->assertSame(expected: [['key' => 'b', 'value' => 5]], actual: $cut);
	}//end testTheRestRowIsLabelledOrLeftOut()

	/**
	 * The rest row combines by the metric: smallest minimum, largest maximum, none for an average.
	 *
	 * @return void
	 */
	public function testTheRestCombinesByMetric(): void {
		$groups = [['key' => 'a', 'value' => 7.5], ['key' => 'b', 'value' => 9.0], ['key' => 'c', 'value' => 2.0], ['key' => 'd', 'value' => 4.0]];
		$ranking = new ReportGroupRanking();

		$this->assertSame(expected: 2.0, actual: $ranking->ranked(groups: $groups, section: ['limit' => 1, 'metric' => 'min'])[1]['value']);
		$this->assertSame(expected: 7.5, actual: $ranking->ranked(groups: $groups, section: ['limit' => 1, 'metric' => 'max'])[1]['value']);
		$this->assertSame(expected: 13.5, actual: $ranking->ranked(groups: $groups, section: ['limit' => 1, 'metric' => 'sum'])[1]['value']);
		$this->assertSame(expected: ['b'], actual: array_column($ranking->ranked(groups: $groups, section: ['limit' => 1, 'metric' => 'avg']), 'key'));
	}//end testTheRestCombinesByMetric()

	/**
	 * A group without a number sorts last in both directions; a rest of only such groups is null.
	 *
	 * @return void
	 */
	public function testGroupsWithoutANumberSortLast(): void {
		$groups = [['key' => 'a', 'value' => null], ['key' => 'b', 'value' => 3], ['key' => 'c', 'value' => 1]];
		$ranking = new ReportGroupRanking();

		$this->assertSame(expected: ['b', 'c', 'a'], actual: array_column($ranking->ranked(groups: $groups, section: ['orderBy' => 'value']), 'key'));
		$this->assertSame(expected: ['c', 'b', 'a'], actual: array_column($ranking->ranked(groups: $groups, section: ['orderBy' => 'value', 'direction' => 'asc']), 'key'));

		$rest = $ranking->ranked(groups: $groups, section: ['limit' => 2]);
		$this->assertSame(expected: ['key' => 'other', 'value' => null, 'other' => true], actual: $rest[2]);
	}//end testGroupsWithoutANumberSortLast()

	/**
	 * Options that are understood pass validation.
	 *
	 * @return void
	 */
	public function testValidOptionsPass(): void {
		$ranking = new ReportGroupRanking();
		$ranking->assertSection(section: ['orderBy' => 'value', 'direction' => 'desc', 'limit' => 5, 'other' => 'Overig'], index: 0);
		$ranking->assertSection(section: ['orderBy' => 'key', 'direction' => 'asc', 'limit' => 1, 'other' => false], index: 0);
		$ranking->assertSection(section: ['metric' => 'avg', 'limit' => 3], index: 0);
		$ranking->assertSection(section: [], index: 0);
		$this->addToAssertionCount(count: 1);
	}//end testValidOptionsPass()

	/**
	 * Every option with a value it cannot take is refused, naming the option.
	 *
	 * @param array<string, mixed> $section The section.
	 * @param string               $option  The option the message names.
	 *
	 * @return void
	 */
	#[DataProvider('invalidSections')]
	public function testInvalidOptionsAreRefused(array $section, string $option): void {
		$this->expectException(exception: InvalidArgumentException::class);
		$this->expectExceptionMessage(message: sprintf('Section 3: `%s`', $option));

		(new ReportGroupRanking())->assertSection(section: $section, index: 3);
	}//end testInvalidOptionsAreRefused()

	/**
	 * Sections with an option it cannot take.
	 *
	 * @return array<string, array{0: array<string, mixed>, 1: string}>
	 */
	public static function invalidSections(): array {
		return [
			'orderBy unknown' => [['orderBy' => 'count'], 'orderBy'],
			'direction unknown' => [['direction' => 'down'], 'direction'],
			'limit zero' => [['limit' => 0], 'limit'],
			'limit text' => [['limit' => '5'], 'limit'],
			'other empty' => [['other' => ' '], 'other'],
			'other true' => [['other' => true], 'other'],
			'other on an average' => [['metric' => 'avg', 'other' => 'Overig'], 'other'],
		];
	}//end invalidSections()

	/**
	 * A pivot or metric-list section has no single figure per group, so an ordering option on it is refused, naming the option.
	 */
	#[DataProvider('unrankedSections')]
	public function testAPivotOrMetricListSectionRefusesAnOrderingOption(array $section, string $option, string $kind): void {
		try {
			(new ReportGroupRanking())->assertSection(section: $section, index: 2);
			$this->fail(message: 'An ordering option on a '.$kind.' was accepted');
		} catch (InvalidArgumentException $exception) {
			$this->assertStringContainsString(needle: 'Section 2: `'.$option.'`', haystack: $exception->getMessage());
			$this->assertStringContainsString(needle: $kind, haystack: $exception->getMessage());
		}
	}//end testAPivotOrMetricListSectionRefusesAnOrderingOption()

	/**
	 * @return array<string, array{0: array<string, mixed>, 1: string, 2: string}>
	 */
	public static function unrankedSections(): array {
		return [
			'pivot limit' => [['groupBy' => 'a', 'columnBy' => 'b', 'limit' => 2], 'limit', '`columnBy`'],
			'pivot orderBy' => [['groupBy' => 'a', 'columnBy' => 'b', 'orderBy' => 'key'], 'orderBy', '`columnBy`'],
			'pivot other' => [['groupBy' => 'a', 'columnBy' => 'b', 'other' => 'Rest'], 'other', '`columnBy`'],
			'metric list direction' => [['groupBy' => 'a', 'metrics' => [['metric' => 'count']], 'direction' => 'asc'], 'direction', '`metrics`'],
			'metric list limit' => [['groupBy' => 'a', 'metrics' => [['metric' => 'count']], 'limit' => 3], 'limit', '`metrics`'],
		];
	}//end unrankedSections()

	public function testAPivotWithoutOrderingOptionsOrWithOtherFalsePasses(): void {
		$ranking = new ReportGroupRanking();
		$ranking->assertSection(section: ['groupBy' => 'a', 'columnBy' => 'b'], index: 0);
		$ranking->assertSection(section: ['groupBy' => 'a', 'columnBy' => 'b', 'other' => false], index: 0);
		$ranking->assertSection(section: ['groupBy' => 'a', 'metrics' => [['metric' => 'count']]], index: 0);
		$this->addToAssertionCount(count: 3);
	}//end testAPivotWithoutOrderingOptionsOrWithOtherFalsePasses()
}//end class
