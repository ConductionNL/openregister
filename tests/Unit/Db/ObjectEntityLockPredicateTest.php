<?php

/**
 * ObjectEntity: the lock predicate for blank run uuids and padded holders.
 *
 * @category  Test
 * @package   OCA\OpenRegister\Tests\Unit\Db
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Db;

use DateTime;
use OCA\OpenRegister\Db\ObjectEntity;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
class ObjectEntityLockPredicateTest extends TestCase {

	/**
	 * An object holding a live lock with these fields.
	 *
	 * @param array<string, mixed> $fields The lock fields beside the expiration.
	 *
	 * @return ObjectEntity
	 */
	private static function locked(array $fields): ObjectEntity {
		$object = new ObjectEntity();
		$object->setLocked(array_merge(['expiration' => (new DateTime('+1 hour'))->format('c')], $fields));

		return $object;
	}//end locked()

	/**
	 * A user lock treats a blank run uuid as no run: the holder is admitted, anyone else refused.
	 *
	 * @return void
	 */
	public function testAUserLockReadsABlankRunUuidAsNoRun(): void {
		$object = self::locked(['user' => 'alice']);

		$this->assertFalse($object->isLockedBySomeoneElse('alice', '   '));
		$this->assertFalse($object->isLockedBySomeoneElse('alice', ''));
		$this->assertTrue($object->isLockedBySomeoneElse('bob', null));
		$this->assertTrue($object->isLockedBySomeoneElse('alice', 'run-1'));
	}//end testAUserLockReadsABlankRunUuidAsNoRun()

	/**
	 * A run lock compares run uuids trimmed, and refuses a caller with no run uuid.
	 *
	 * @return void
	 */
	public function testARunLockComparesTrimmedRunUuids(): void {
		$object = self::locked(['kind' => ObjectEntity::LOCK_KIND_RUN, 'runUuid' => ' run-1 ', 'user' => 'alice']);

		$this->assertFalse($object->isLockedBySomeoneElse(null, 'run-1'));
		$this->assertTrue($object->isLockedBySomeoneElse('alice', null));
		$this->assertTrue($object->isLockedBySomeoneElse(null, 'run-2'));
		$this->assertSame('flow run run-1, running as alice', $object->describeLockHolder());
	}//end testARunLockComparesTrimmedRunUuids()

	/**
	 * A user lock without a user is described as another user; an absent lock is held against nobody.
	 *
	 * @return void
	 */
	public function testAUserLockWithoutUserAndAnAbsentLock(): void {
		$this->assertSame('another user', self::locked([])->describeLockHolder());
		$this->assertFalse((new ObjectEntity())->isLockedBySomeoneElse('bob', 'run-1'));
		$this->assertNull((new ObjectEntity())->describeLockHolder());
	}//end testAUserLockWithoutUserAndAnAbsentLock()
}//end class
