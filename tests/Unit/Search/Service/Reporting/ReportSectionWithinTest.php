<?php

/**
 * A report section limited to the members of another section.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/changes/report-section-within/specs/rapportage-bi-export/spec.md#requirement-a-report-section-may-be-limited-to-the-members-of-another-section
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Reporting;

use InvalidArgumentException;
use OCA\OpenRegister\Search\Service\Reporting\ReportSectionWithin;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(ReportSectionWithin::class)]
final class ReportSectionWithinTest extends TestCase {

	public function testANamedSectionIsComputedFirstAndTheRestKeepTheirOrder(): void {
		$sections = [
			['key' => 'total', 'type' => 'total'],
			['key' => 'complete', 'groupBy' => 'userId', 'within' => 'recentUsers'],
			['key' => 'recentUsers', 'groupBy' => 'userId'],
		];

		$this->assertSame([0, 2, 1], (new ReportSectionWithin())->computingOrder($sections));
		$this->assertSame([0, 1], (new ReportSectionWithin())->computingOrder([['type' => 'total'], ['groupBy' => 'status']]), 'without within the order is the template order');
	}//end testANamedSectionIsComputedFirstAndTheRestKeepTheirOrder()

	public function testAMetricSectionComesAfterTheSectionsItsExpressionNames(): void {
		$sections = [
			['key' => 'status', 'type' => 'metric', 'expression' => 'GROUPS(complete) / within(recentUsers) * 100'],
			['key' => 'complete', 'groupBy' => 'userId', 'within' => 'recentUsers'],
			['key' => 'recentUsers', 'groupBy' => 'userId'],
		];

		$this->assertSame([2, 1, 0], (new ReportSectionWithin())->computingOrder($sections));

		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('names section "nobody" in its expression');
		(new ReportSectionWithin())->computingOrder([['type' => 'metric', 'expression' => 'WITHIN(nobody)']]);
	}//end testAMetricSectionComesAfterTheSectionsItsExpressionNames()

	public function testOnlyTheMembersOfTheNamedSectionAppearWithTheSizeOfTheSet(): void {
		$recent   = ['groups' => [['key' => 'anna', 'value' => 3], ['key' => 'bram', 'value' => 1]]];
		$complete = ['groups' => [['key' => 'anna', 'value' => 5], ['key' => 'cees', 'value' => 5]], 'metric' => 'count'];

		$limited = (new ReportSectionWithin())->limited($complete, (new ReportSectionWithin())->keysOf($recent));

		$this->assertSame([['key' => 'anna', 'value' => 5]], $limited['groups']);
		$this->assertSame(2, $limited['withinCount']);
		$this->assertSame('count', $limited['metric']);
		$this->assertSame(['groups' => [], 'withinCount' => 0], (new ReportSectionWithin())->limited(['groups' => [['key' => 'anna', 'value' => 1]]], []));
	}//end testOnlyTheMembersOfTheNamedSectionAppearWithTheSizeOfTheSet()

	/**
	 * @return array<string, array{0: list<array<string, mixed>>, 1: string}>
	 */
	public static function unmet(): array {
		return [
			'no such section'    => [[['key' => 'a', 'groupBy' => 'x', 'within' => 'b']], 'MUST be the key of another grouped section'],
			'named is a total'   => [[['key' => 'a', 'groupBy' => 'x', 'within' => 'b'], ['key' => 'b', 'type' => 'total']], 'MUST be the key of another grouped section'],
			'limited is a total' => [[['key' => 'a', 'type' => 'total', 'within' => 'b'], ['key' => 'b', 'groupBy' => 'x']], 'MUST be grouped itself'],
			'not a name'         => [[['key' => 'a', 'groupBy' => 'x', 'within' => ['b']]], 'MUST be the key of another grouped section'],
			'a cycle'            => [[['key' => 'a', 'groupBy' => 'x', 'within' => 'b'], ['key' => 'b', 'groupBy' => 'x', 'within' => 'a']], 'remove the cycle'],
			'itself'             => [[['key' => 'a', 'groupBy' => 'x', 'within' => 'a']], 'remove the cycle'],
			'previous year'      => [[['key' => 'a', 'groupBy' => 'x', 'within' => 'b', 'compareWithPreviousYear' => true], ['key' => 'b', 'groupBy' => 'x']], 'compareWithPreviousYear'],
			'previous period'    => [[['key' => 'a', 'groupBy' => 'x', 'within' => 'b', 'compareWithPreviousPeriod' => true], ['key' => 'b', 'groupBy' => 'x']], 'compareWithPreviousPeriod'],
			'several years'      => [[['key' => 'a', 'groupBy' => 'x', 'within' => 'b', 'years' => 3], ['key' => 'b', 'groupBy' => 'x']], '`years`'],
		];
	}//end unmet()

	/**
	 * @param list<array<string, mixed>> $sections The template's sections.
	 * @param string                     $message  Part of the refusal.
	 */
	#[DataProvider('unmet')]
	public function testAWithinThatCannotBeMetIsRefused(array $sections, string $message): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage($message);
		(new ReportSectionWithin())->computingOrder($sections);
	}//end testAWithinThatCannotBeMetIsRefused()
}//end class
