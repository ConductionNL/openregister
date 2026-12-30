<?php

/**
 * ObjectLocking: reading a stored lock payload.
 *
 * @category  Test
 * @package   OCA\OpenRegister\Tests\Unit\Db\ObjectEntity
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Db\ObjectEntity;

use Exception;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\ObjectEntity\ObjectLocking;
use OCA\OpenRegister\Exception\LockedException;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Db\ObjectEntity\ObjectLocking::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
class ObjectLockingTest extends TestCase {

	/**
	 * A run lock that recorded nothing is named as such.
	 *
	 * @return void
	 */
	public function testRunHolderNamesWhatWasRecorded(): void {
		$locking = new ObjectLocking();
		$this->assertSame('a flow run that did not record its identity', $locking->runHolder(lock: []));
		$this->assertSame('flow run r1', $locking->runHolder(lock: ['runUuid' => 'r1']));
		$this->assertSame('flow run r1, running as bob', $locking->runHolder(lock: ['runUuid' => 'r1', 'user' => 'bob']));
	}//end testRunHolderNamesWhatWasRecorded()

	/**
	 * An extension keeps the creation time and, when none is given, the process.
	 *
	 * @return void
	 */
	public function testExtensionKeepsCreationAndProcess(): void {
		$locking = new ObjectLocking();
		$lock = ['process' => 'import', 'created' => '2026-01-01T00:00:00+00:00'];

		$extended = $locking->extension(payload: ['process' => null, 'created' => 'now'], lock: $lock);
		$this->assertSame('import', $extended['process']);
		$this->assertSame('2026-01-01T00:00:00+00:00', $extended['created']);

		$named = $locking->extension(payload: ['process' => 'edit', 'created' => 'now'], lock: $lock);
		$this->assertSame('edit', $named['process']);
	}//end testExtensionKeepsCreationAndProcess()

	/**
	 * An extension of a lock that has no data is refused.
	 *
	 * @return void
	 */
	public function testExtensionWithoutLockDataIsRefused(): void {
		$this->expectException(Exception::class);
		$this->expectExceptionMessage('Lock data is missing');
		(new ObjectLocking())->extension(payload: [], lock: null);
	}//end testExtensionWithoutLockDataIsRefused()

	/**
	 * The logged-in id is returned, and an anonymous session is refused.
	 *
	 * @return void
	 */
	public function testLoggedInUid(): void {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('alice');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);
		$this->assertSame('alice', (new ObjectLocking())->loggedInUid(userSession: $session));

		$anonymous = $this->createMock(IUserSession::class);
		$anonymous->method('getUser')->willReturn(null);
		$this->expectExceptionMessage('No user logged in');
		(new ObjectLocking())->loggedInUid(userSession: $anonymous);
	}//end testLoggedInUid()

	/**
	 * The expiry is read from the current and the legacy format, or is null.
	 *
	 * @return void
	 */
	public function testExpirationOf(): void {
		$locking = new ObjectLocking();
		$this->assertSame('2026-02-01', $locking->expirationOf(locked: ['expiration' => '2026-02-01T00:00:00+00:00'])->format('Y-m-d'));
		$legacy = ['lockedAt' => '2026-01-01T00:00:00+00:00', 'duration' => 3600];
		$this->assertSame('2026-01-01 01:00', $locking->expirationOf(locked: $legacy)->format('Y-m-d H:i'));
		$this->assertNull($locking->expirationOf(locked: ['user' => 'bob']));
	}//end testExpirationOf()

	/**
	 * A payload without a duration gets no expiration key; one with a duration gets it.
	 *
	 * @return void
	 */
	public function testWithExpiration(): void {
		$locking = new ObjectLocking();
		$now = new \DateTime('2026-01-01T00:00:00+00:00');
		$this->assertArrayNotHasKey('expiration', $locking->withExpiration(payload: ['duration' => null], now: $now));
		$this->assertSame('2026-01-01T01:00:00+00:00', $locking->withExpiration(payload: ['duration' => 3600], now: $now)['expiration']);
	}//end testWithExpiration()

	/**
	 * A run lock admits only its recorded run, and a malformed one admits nobody.
	 *
	 * @return void
	 */
	public function testRunLockHeldAgainst(): void {
		$locking = new ObjectLocking();
		$lock    = ['kind' => ObjectLocking::KIND_RUN, 'runUuid' => 'run-1', 'user' => 'alice'];

		$this->assertFalse($locking->heldAgainst(lock: $lock, userId: null, runUuid: ' run-1 '));
		$this->assertTrue($locking->heldAgainst(lock: $lock, userId: null, runUuid: 'run-2'));
		$this->assertTrue($locking->heldAgainst(lock: $lock, userId: 'alice', runUuid: null));
		$this->assertTrue($locking->heldAgainst(lock: ['kind' => ObjectLocking::KIND_RUN, 'runUuid' => ' '], userId: null, runUuid: ' '));
	}//end testRunLockHeldAgainst()

	/**
	 * A user lock, or a payload without a kind, admits only its user and never a run.
	 *
	 * @return void
	 */
	public function testUserLockHeldAgainst(): void {
		$locking = new ObjectLocking();

		$this->assertFalse($locking->heldAgainst(lock: ['user' => 'alice'], userId: 'alice', runUuid: null));
		$this->assertFalse($locking->heldAgainst(lock: ['kind' => ObjectLocking::KIND_USER, 'user' => 'alice'], userId: 'alice', runUuid: '  '));
		$this->assertTrue($locking->heldAgainst(lock: ['user' => 'alice'], userId: 'bob', runUuid: null));
		$this->assertTrue($locking->heldAgainst(lock: ['user' => 'alice'], userId: 'alice', runUuid: 'run-1'));
	}//end testUserLockHeldAgainst()

	/**
	 * Only a payload whose kind is `run` is a run lock.
	 *
	 * @return void
	 */
	public function testOnlyARunKindPayloadIsARunLock(): void {
		$locking = new ObjectLocking();

		$this->assertTrue($locking->isRunLock(lock: ['kind' => 'run']));
		$this->assertFalse($locking->isRunLock(lock: ['kind' => 'user']));
		$this->assertFalse($locking->isRunLock(lock: []));
	}//end testOnlyARunKindPayloadIsARunLock()
	/**
	 * The refusal for a held lock is a 423 LockedException that names the holder.
	 *
	 * @return void
	 */
	public function testHeldElsewhereNamesTheHolder(): void {
		$object = new ObjectEntity();
		$object->setLocked(['user' => 'alice', 'kind' => ObjectLocking::KIND_USER, 'expiration' => (new \DateTime('+1 hour'))->format('c')]);

		$refusal = (new ObjectLocking())->heldElsewhere(object: $object);

		$this->assertInstanceOf(LockedException::class, $refusal);
		$this->assertSame(423, $refusal->getCode());
		$this->assertSame('alice', $refusal->getLockedBy());
		$this->assertSame('Object is locked by ' . $object->describeLockHolder(), $refusal->getMessage());
		$this->assertSame((string)$object->describeLockHolder(), $refusal->getHolder());
	}//end testHeldElsewhereNamesTheHolder()

	/**
	 * Taking a lock another user holds throws that refusal from the entity.
	 *
	 * @return void
	 */
	public function testTheEntityRefusesALockHeldByAnotherUser(): void {
		$object = new ObjectEntity();
		$object->acquireLockAs(ownerId: 'alice');

		try {
			$object->acquireLockAs(ownerId: 'bob');
			$this->fail('bob must not take alice\'s lock');
		} catch (LockedException $refusal) {
			$this->assertSame('alice', $refusal->getLockedBy());
			$this->assertStringStartsWith('Object is locked by ', $refusal->getMessage());
		}
	}//end testTheEntityRefusesALockHeldByAnotherUser()
}//end class
