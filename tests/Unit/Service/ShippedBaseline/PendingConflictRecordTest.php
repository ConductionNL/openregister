<?php

/**
 * PendingConflictRecord: the record kept after a conflict is accepted carries the same app and app version.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\ShippedBaseline;

use OCA\OpenRegister\Service\ShippedBaseline\PendingConflictRecord;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\ShippedBaseline\PendingConflictRecord::class)]
#[UsesClass(\OCA\OpenRegister\Service\ShippedBaseline\ShippedDefinition::class)]
final class PendingConflictRecordTest extends TestCase {

	/**
	 * The kept record holds only the remaining conflicts, from the app and version that reported them.
	 *
	 * @return void
	 */
	public function testKeepingCarriesTheAppAndVersionWithTheRemainingConflicts(): void {
		$record = [
			'app' => 'dossiq',
			'appVersion' => '2.4.0',
			'definition' => ['conflicts' => [['path' => 'properties.level'], ['path' => 'required']]],
		];
		$pending = new PendingConflictRecord(slug: 'case', record: $record);

		$kept = $pending->keeping(remaining: [['path' => 'required']]);

		self::assertSame(expected: 'case', actual: $pending->slug);
		self::assertSame(expected: ['conflicts' => [['path' => 'required']]], actual: $kept->definition);
		self::assertSame(expected: 'dossiq', actual: $kept->app);
		self::assertSame(expected: '2.4.0', actual: $kept->appVersion);
	}//end testKeepingCarriesTheAppAndVersionWithTheRemainingConflicts()

	/**
	 * An empty record keeps no conflicts and names no app or version.
	 *
	 * @return void
	 */
	public function testAnEmptyRecordKeepsBlankAppAndVersion(): void {
		$kept = (new PendingConflictRecord(slug: 'case', record: []))->keeping(remaining: []);

		self::assertSame(expected: ['conflicts' => []], actual: $kept->definition);
		self::assertSame(expected: '', actual: $kept->app);
		self::assertSame(expected: '', actual: $kept->appVersion);
	}//end testAnEmptyRecordKeepsBlankAppAndVersion()

	/**
	 * A numeric app version is read as a string.
	 *
	 * @return void
	 */
	public function testANumericVersionIsReadAsAString(): void {
		$kept = (new PendingConflictRecord(slug: 'case', record: ['app' => 'x', 'appVersion' => 3]))->keeping(remaining: []);

		self::assertSame(expected: '3', actual: $kept->appVersion);
	}//end testANumericVersionIsReadAsAString()
}//end class
