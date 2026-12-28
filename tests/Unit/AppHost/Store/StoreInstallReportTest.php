<?php

/**
 * Tests of StoreInstallReport: the refused, failed and installed reports of a store install.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\AppHost\Store;

use OCA\OpenRegister\AppHost\Store\StoreInstallReport;
use PHPUnit\Framework\TestCase;

/**
 * @covers \OCA\OpenRegister\AppHost\Store\StoreInstallReport
 */
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
final class StoreInstallReportTest extends TestCase {

	/**
	 * A refused bundle names its type and the untrusted source.
	 *
	 * @return void
	 */
	public function testARefusedBundleNamesTheSource(): void {
		$report = (new StoreInstallReport())->refused(typeId: 'zaaktype', source: 'https://example.org');

		$this->assertSame(
			expected: [
				'success' => false,
				'components' => [[
					'schema' => 'zaaktype',
					'status' => 'refused',
					'message' => 'This organisation does not trust https://example.org as a store source.',
				]],
			],
			actual: $report
		);
	}//end testARefusedBundleNamesTheSource()

	/**
	 * A failed install says so without the failure's detail.
	 *
	 * @return void
	 */
	public function testAFailedInstallHidesTheDetail(): void {
		$this->assertSame(
			expected: [
				'success' => false,
				'components' => [['schema' => 'flow', 'status' => 'error', 'message' => 'The configuration could not be installed.']],
			],
			actual: (new StoreInstallReport())->failed(typeId: 'flow')
		);
	}//end testAFailedInstallHidesTheDetail()

	/**
	 * Plain names and descriptors are both read; a descriptor without a type falls back to the type id.
	 *
	 * @return void
	 */
	public function testInstalledEntriesAreNamed(): void {
		$report = (new StoreInstallReport())->installed(result: ['installed' => ['a', ['type' => 'b'], ['x' => 1], 7]], typeId: 'cfg');

		$this->assertTrue(condition: $report['success']);
		$this->assertSame(expected: ['a', 'b', 'cfg', 'cfg'], actual: array_column($report['components'], 'schema'));
		$this->assertSame(expected: ['installed'], actual: array_values(array_unique(array_column($report['components'], 'status'))));
	}//end testInstalledEntriesAreNamed()

	/**
	 * An empty list means nothing was written; an unreadable list still names the type as installed.
	 *
	 * @return void
	 */
	public function testEmptyAndUnreadableResults(): void {
		$empty = (new StoreInstallReport())->installed(result: ['installed' => []], typeId: 'cfg');
		$this->assertSame(expected: StoreInstallReport::STATUS_NOTHING_INSTALLED, actual: $empty['components'][0]['status']);

		$unreadable = (new StoreInstallReport())->installed(result: ['installed' => 'yes'], typeId: 'cfg');
		$this->assertSame(expected: [['schema' => 'cfg', 'status' => 'installed', 'message' => '']], actual: $unreadable['components']);
	}//end testEmptyAndUnreadableResults()
}//end class
