<?php

/**
 * Unit tests for ReportSectionMemory.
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

use OCA\OpenRegister\Search\Service\Reporting\ReportSectionMemory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ReportSectionMemory::class)]
final class ReportSectionMemoryTest extends TestCase {

	/**
	 * A resolved grouped section with the given group keys.
	 *
	 * @param list<string> $keys The group keys.
	 *
	 * @return array<string, mixed>
	 */
	private static function grouped(array $keys): array {
		return ['data' => ['groups' => array_map(static fn (string $key): array => ['key' => $key, 'count' => 1], $keys)]];
	}//end grouped()

	public function testNothingIsRememberedBeforeAKeyedSection(): void {
		$this->assertSame([], (new ReportSectionMemory())->sets());
	}//end testNothingIsRememberedBeforeAKeyedSection()

	public function testAKeyedSectionLeavesItsGroupCountsForLaterSections(): void {
		$memory = new ReportSectionMemory();
		$memory->record(section: ['key' => 'recentUsers'], current: self::grouped(['ann', 'bob', 'ann']));

		$this->assertSame(['recentUsers' => ['within' => 2, 'groups' => 3]], $memory->sets());
	}//end testAKeyedSectionLeavesItsGroupCountsForLaterSections()

	public function testASectionWithoutAKeyIsNotRemembered(): void {
		$memory = new ReportSectionMemory();
		$memory->record(section: ['groupBy' => 'status'], current: self::grouped(['open']));

		$this->assertSame([], $memory->sets());
	}//end testASectionWithoutAKeyIsNotRemembered()

	public function testASectionWithinAnotherKeepsOnlyThatSectionsGroups(): void {
		$memory = new ReportSectionMemory();
		$memory->record(section: ['key' => 'recentUsers'], current: self::grouped(['ann', 'bob']));

		$limited = $memory->limit(section: ['within' => 'recentUsers'], current: self::grouped(['ann', 'cas', 'bob']));

		$this->assertSame(['ann', 'bob'], array_column($limited['data']['groups'], 'key'));
		$this->assertSame(2, $limited['data']['withinCount']);
	}//end testASectionWithinAnotherKeepsOnlyThatSectionsGroups()

	public function testASectionWithinAnUnrecordedKeyKeepsNoGroups(): void {
		$limited = (new ReportSectionMemory())->limit(section: ['within' => 'missing'], current: self::grouped(['ann']));

		$this->assertSame([], $limited['data']['groups']);
		$this->assertSame(0, $limited['data']['withinCount']);
	}//end testASectionWithinAnUnrecordedKeyKeepsNoGroups()

	public function testASectionWithoutWithinComesBackUnchanged(): void {
		$current = self::grouped(['ann', 'cas']);

		$this->assertSame($current, (new ReportSectionMemory())->limit(section: ['key' => 'all'], current: $current));
	}//end testASectionWithoutWithinComesBackUnchanged()
}//end class
