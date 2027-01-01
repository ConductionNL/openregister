<?php

/**
 * Direct test of storing one imported item and reporting it.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\UserMigration
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\UserMigration;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\UserMigration\ImportReport;
use OCA\OpenRegister\Service\UserMigration\ImportTarget;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Pins ImportTarget::store: stored, refused with a reason, or not stored when the store throws.
 */
#[CoversClass(\OCA\OpenRegister\Service\UserMigration\ImportTarget::class)]
#[UsesClass(\OCA\OpenRegister\Service\UserMigration\ImportReport::class)]
final class ImportTargetTest extends TestCase {

	/**
	 * A store that returns null is reported restored.
	 *
	 * @return void
	 */
	public function testAStoredItemIsRestored(): void {
		$target = new ImportTarget(userId: 'alice', report: new ImportReport());
		$target->store(what: 'view "a"', store: static fn (): ?string => null);

		$this->assertSame([], $target->report->notRestored());
		$this->assertSame(['OpenRegister: restored 1, not restored 0.'], $target->report->lines());
	}//end testAStoredItemIsRestored()

	/**
	 * A store that returns a reason is reported skipped with that reason.
	 *
	 * @return void
	 */
	public function testARefusalIsReportedWithItsReason(): void {
		$target = new ImportTarget(userId: 'alice', report: new ImportReport());
		$target->store(what: 'view "a"', store: static fn (): ?string => 'it is kept');

		$this->assertSame(['view "a": it is kept'], $target->report->notRestored());
	}//end testARefusalIsReportedWithItsReason()

	/**
	 * A store that throws is reported as not stored, with the message.
	 *
	 * @return void
	 */
	public function testAThrowingStoreIsReportedNotStored(): void {
		$target = new ImportTarget(userId: 'alice', report: new ImportReport());
		$target->store(
			what: 'view "a"',
			store: static function (): ?string {
				throw new RuntimeException('disk full');
			}
		);

		$this->assertSame(['view "a": it could not be stored: disk full'], $target->report->notRestored());
	}//end testAThrowingStoreIsReportedNotStored()
}//end class
