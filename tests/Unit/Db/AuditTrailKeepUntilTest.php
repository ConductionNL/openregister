<?php

/**
 * OpenRegister AuditTrailKeepUntilTest
 *
 * The evidence of a cleared reference lasts as long as the recovery window of
 * the delete that cleared it, so a cleared reference can still be restored.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db;

use DateTime;
use DateTimeImmutable;
use OCA\OpenRegister\Db\AuditTrail;
use OCA\OpenRegister\Db\AuditTrailMapper;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Db\AuditTrailMapper::class)]
#[UsesClass(\OCA\OpenRegister\Db\AuditTrail::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
final class AuditTrailKeepUntilTest extends TestCase {

	/**
	 * @spec openspec/specs/deletion-audit-trail/spec.md#requirement-the-cascade-evidence-is-findable-and-lasts-as-long-as-the-recovery-window
	 * @e2e deletion-audit-trail::a-reference-cleared-on-day-one-can-be-restored-on-day-60
	 */
	public function testAClearedReferenceEntryDueToExpireInsideTheWindowIsKeptUntilTheWindowEnds(): void {
		$entry = new AuditTrail();
		$entry->setExpires(new DateTime('2027-01-10 00:00:00'));
		$windowEnd = new DateTimeImmutable('2027-03-01 00:00:00');

		AuditTrailMapper::keepUntil(auditTrail: $entry, until: $windowEnd);

		self::assertSame($windowEnd->getTimestamp(), $entry->getExpires()->getTimestamp());
	}//end testAClearedReferenceEntryDueToExpireInsideTheWindowIsKeptUntilTheWindowEnds()

	/**
	 * The floor only lengthens an expiry.
	 *
	 * @return void
	 */
	public function testAnExpiryAlreadyPastTheWindowIsLeftAlone(): void {
		$entry = new AuditTrail();
		$later = new DateTime('2027-06-01 00:00:00');
		$entry->setExpires($later);

		AuditTrailMapper::keepUntil(auditTrail: $entry, until: new DateTimeImmutable('2027-03-01 00:00:00'));

		self::assertSame($later->getTimestamp(), $entry->getExpires()->getTimestamp());
	}//end testAnExpiryAlreadyPastTheWindowIsLeftAlone()

	/**
	 * A null expiry stays null.
	 *
	 * @return void
	 */
	public function testAnEntryKeptIndefinitelyStaysIndefinite(): void {
		$entry = new AuditTrail();
		$entry->setExpires(null);

		AuditTrailMapper::keepUntil(auditTrail: $entry, until: new DateTimeImmutable('2027-03-01 00:00:00'));

		self::assertNull($entry->getExpires());
	}//end testAnEntryKeptIndefinitelyStaysIndefinite()

	/**
	 * Without a floor nothing changes.
	 *
	 * @return void
	 */
	public function testNoFloorLeavesTheExpiryAsItIs(): void {
		$entry = new AuditTrail();
		$expires = new DateTime('2027-01-10 00:00:00');
		$entry->setExpires($expires);

		AuditTrailMapper::keepUntil(auditTrail: $entry, until: null);

		self::assertSame($expires->getTimestamp(), $entry->getExpires()->getTimestamp());
	}//end testNoFloorLeavesTheExpiryAsItIs()

}//end class
