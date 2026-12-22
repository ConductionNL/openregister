<?php

/**
 * The staleness check of a pack revision
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\MigrationPack
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\MigrationPack;

use DateTime;
use OCA\OpenRegister\Db\MigrationPack;
use OCA\OpenRegister\Exception\PackChangedException;
use OCA\OpenRegister\Service\MigrationPack\PackRevision;
use PHPUnit\Framework\TestCase;

/**
 * A revision without an expected time passes; one with it passes only for the stored time.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */
final class PackRevisionTest extends TestCase {

	/**
	 * A pack saved at the given Unix time.
	 *
	 * @param int $savedAt The Unix time of the last save.
	 *
	 * @return MigrationPack
	 */
	private function packSavedAt(int $savedAt): MigrationPack {
		$pack = new MigrationPack();
		$pack->setUpdatedAt((new DateTime())->setTimestamp($savedAt));

		return $pack;
	}//end packSavedAt()

	/**
	 * Without an expected time nothing is compared.
	 *
	 * @return void
	 */
	public function testNoExpectedTimeNeverRefuses(): void {
		(new PackRevision(definition: []))->assertUnchangedSince(pack: $this->packSavedAt(1000));
		$this->addToAssertionCount(1);
	}//end testNoExpectedTimeNeverRefuses()

	/**
	 * The stored time equal to the expected one passes.
	 *
	 * @return void
	 */
	public function testMatchingTimePasses(): void {
		(new PackRevision(definition: [], expectedUpdatedAt: 1000))->assertUnchangedSince(pack: $this->packSavedAt(1000));
		$this->addToAssertionCount(1);
	}//end testMatchingTimePasses()

	/**
	 * Another stored time is refused.
	 *
	 * @return void
	 */
	public function testOtherTimeIsRefused(): void {
		$this->expectException(PackChangedException::class);
		(new PackRevision(definition: [], expectedUpdatedAt: 1000))->assertUnchangedSince(pack: $this->packSavedAt(2000));
	}//end testOtherTimeIsRefused()
}//end class
