<?php

declare(strict_types=1);

/**
 * SaveObject locked-object refusal Unit Tests.
 *
 * An update of an object someone else holds the lock on is refused with a LockedException that
 * names the holder, and the stored lock is left exactly as it was. The holder's own update passes.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Object
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/changes/unit-test-coverage/specs/unit-test-coverage/spec.md
 */

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Exception\LockedException;
use OCA\OpenRegister\Service\Object\CacheHandlerInterface;
use OCA\OpenRegister\Service\Object\SaveObject;
use OCA\OpenRegister\Service\Object\SaveObject\SaveObjectRuntime;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;

/**
 * Tests for the lock check SaveObject runs before it updates a stored object.
 */
class SaveObjectLockedRefusalTest extends TestCase {

	/**
	 * A SaveObject whose session user is the given uid, built without its many write collaborators:
	 * the lock check reads only the session and the run context.
	 *
	 * @param string $uid The session user.
	 *
	 * @return SaveObject
	 */
	private function saveObjectFor(string $uid): SaveObject {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn($uid);
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);

		$reflection = new ReflectionClass(SaveObject::class);
		$saveObject = $reflection->newInstanceWithoutConstructor();
		$reflection->getProperty('userSession')->setValue($saveObject, $session);
		$reflection->getProperty('runtime')->setValue(
			$saveObject,
			new SaveObjectRuntime(cacheHandler: $this->createMock(CacheHandlerInterface::class))
		);

		return $saveObject;
	}//end saveObjectFor()

	/**
	 * A stored object locked by alice.
	 *
	 * @return ObjectEntity
	 */
	private function lockedByAlice(): ObjectEntity {
		$object = new ObjectEntity();
		$object->setUuid('aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee');
		$this->assertTrue($object->acquireLockAs('alice'));
		return $object;
	}//end lockedByAlice()

	/**
	 * Run the lock check of an update.
	 *
	 * @param SaveObject   $saveObject The handler.
	 * @param ObjectEntity $object     The stored object.
	 *
	 * @return void
	 */
	private function refuse(SaveObject $saveObject, ObjectEntity $object): void {
		(new ReflectionMethod(SaveObject::class, 'refuseLockedByAnother'))->invoke($saveObject, $object);
	}//end refuse()

	/**
	 * Another user's update is refused with a LockedException naming alice, and the lock stays as it was.
	 *
	 * @return void
	 */
	public function testAnotherUsersUpdateIsRefusedAndTheLockKept(): void {
		$object = $this->lockedByAlice();
		$before = $object->getLocked();

		try {
			$this->refuse($this->saveObjectFor('bob'), $object);
			$this->fail('An update of an object locked by someone else was let through');
		} catch (LockedException $e) {
			$this->assertSame('alice', $e->getLockedBy());
			$this->assertStringContainsString('Object is locked by', $e->getMessage());
		}

		$this->assertTrue($object->isLocked());
		$this->assertSame('alice', $object->getLockedBy());
		$this->assertSame($before, $object->getLocked());
	}//end testAnotherUsersUpdateIsRefusedAndTheLockKept()

	/**
	 * The lock holder's own update passes the check, and an unlocked object refuses nobody.
	 *
	 * @return void
	 */
	public function testTheHolderAndAnUnlockedObjectPass(): void {
		$this->refuse($this->saveObjectFor('alice'), $this->lockedByAlice());

		$unlocked = new ObjectEntity();
		$unlocked->setUuid('aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee');
		$this->refuse($this->saveObjectFor('bob'), $unlocked);

		$this->addToAssertionCount(1);
	}//end testTheHolderAndAnUnlockedObjectPass()
}//end class
