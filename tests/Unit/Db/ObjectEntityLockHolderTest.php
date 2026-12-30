<?php

/**
 * ObjectEntity: the lock holder named for a run lock that recorded too little,
 * and the identity key the render layer sets.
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
class ObjectEntityLockHolderTest extends TestCase {

	/**
	 * An object holding a live run lock with the given extra fields.
	 *
	 * @param array<string, mixed> $fields The lock fields beside kind and expiration.
	 *
	 * @return ObjectEntity
	 */
	private static function runLocked(array $fields): ObjectEntity {
		$object = new ObjectEntity();
		$object->setLocked(
			array_merge(
				['kind' => ObjectEntity::LOCK_KIND_RUN, 'expiration' => (new DateTime('+1 hour'))->format('c')],
				$fields
			)
		);

		return $object;
	}//end runLocked()

	/**
	 * A run lock without a run uuid says so.
	 *
	 * @return void
	 */
	public function testARunLockWithoutRunUuidSaysItDidNotRecordItsIdentity(): void {
		$object = self::runLocked(['runUuid' => '  ', 'user' => 'alice']);

		$this->assertSame('a flow run that did not record its identity', $object->describeLockHolder());
	}//end testARunLockWithoutRunUuidSaysItDidNotRecordItsIdentity()

	/**
	 * A run lock without the user it runs as names the run only.
	 *
	 * @return void
	 */
	public function testARunLockWithoutUserNamesTheRunOnly(): void {
		$object = self::runLocked(['runUuid' => 'run-42']);

		$this->assertSame('flow run run-42', $object->describeLockHolder());
	}//end testARunLockWithoutUserNamesTheRunOnly()

	/**
	 * An expired run lock has no holder.
	 *
	 * @return void
	 */
	public function testAnExpiredRunLockHasNoHolder(): void {
		$object = new ObjectEntity();
		$object->setLocked(['kind' => ObjectEntity::LOCK_KIND_RUN, 'runUuid' => 'run-1', 'expiration' => (new DateTime('-1 hour'))->format('c')]);

		$this->assertNull($object->describeLockHolder());
	}//end testAnExpiredRunLockHasNoHolder()

	/**
	 * The identity key reads back what the render layer set.
	 *
	 * @return void
	 */
	public function testTheIdentityKeyReadsBackWhatWasSet(): void {
		$object = new ObjectEntity();
		$this->assertNull($object->getIdentityKey());

		$object->setIdentityKey('NL|12345');
		$this->assertSame('NL|12345', $object->getIdentityKey());
	}//end testTheIdentityKeyReadsBackWhatWasSet()
}//end class
