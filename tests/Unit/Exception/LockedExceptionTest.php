<?php

/**
 * Unit test for LockedException.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Exception
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.

namespace OCA\OpenRegister\Tests\Unit\Exception;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Exception\LockedException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 */
#[CoversClass(\OCA\OpenRegister\Exception\LockedException::class)]
class LockedExceptionTest extends TestCase {

	private function lockedObject(string $holder, ?string $user, ?string $run): ObjectEntity&MockObject {
		$object = $this->createMock(originalClassName: ObjectEntity::class);
		$object->method('describeLockHolder')->willReturn(value: $holder);
		$object->method('getLockedBy')->willReturn(value: $user);
		$object->method('getLockedByRun')->willReturn(value: $run);

		return $object;
	}

	public function testTheDefaultsSayLockedWith423(): void {
		$error = new LockedException();

		$this->assertSame(expected: 'Object is locked and cannot be modified', actual: $error->getMessage());
		$this->assertSame(expected: 423, actual: $error->getCode());
		$this->assertSame(expected: LockedException::HTTP_STATUS, actual: $error->getCode());
		$this->assertNull(actual: $error->getLockedBy());
		$this->assertNull(actual: $error->getLockedByRun());
		$this->assertNull(actual: $error->getHolder());
	}

	public function testForObjectNamesTheActionAndTheHolder(): void {
		$error = LockedException::forObject(object: $this->lockedObject(holder: 'alice', user: 'alice', run: null), action: 'delete');

		$this->assertSame(
			expected: 'Cannot delete object: Object is locked by alice. Please unlock the object before attempting to delete it.',
			actual: $error->getMessage()
		);
		$this->assertSame(expected: 'alice', actual: $error->getLockedBy());
		$this->assertNull(actual: $error->getLockedByRun());
		$this->assertSame(expected: 'alice', actual: $error->getHolder());
		$this->assertSame(expected: 423, actual: $error->getCode());
	}

	public function testForObjectDefaultsToUpdate(): void {
		$error = LockedException::forObject(object: $this->lockedObject(holder: 'bob', user: 'bob', run: null));

		$this->assertStringStartsWith(prefix: 'Cannot update object: Object is locked by bob.', string: $error->getMessage());
	}

	public function testLockHeldByARunCarriesTheRun(): void {
		$error = LockedException::lockHeldBy(object: $this->lockedObject(holder: 'flow run r-9', user: 'system', run: 'r-9'));

		$this->assertSame(expected: 'Object is locked by flow run r-9', actual: $error->getMessage());
		$this->assertSame(expected: 'system', actual: $error->getLockedBy());
		$this->assertSame(expected: 'r-9', actual: $error->getLockedByRun());
		$this->assertSame(expected: 'flow run r-9', actual: $error->getHolder());
	}

	public function testHeldOnKeepsTheMessageAndReturnsTheSameException(): void {
		$previous = new RuntimeException(message: 'lock check');
		$error    = new LockedException(message: 'Locked for editing', code: 409, previous: $previous);

		$this->assertSame(expected: $error, actual: $error->heldOn(object: $this->lockedObject(holder: 'carol', user: 'carol', run: null)));
		$this->assertSame(expected: 'Locked for editing', actual: $error->getMessage());
		$this->assertSame(expected: 409, actual: $error->getCode());
		$this->assertSame(expected: $previous, actual: $error->getPrevious());
		$this->assertSame(expected: 'carol', actual: $error->getHolder());
	}
}//end class
