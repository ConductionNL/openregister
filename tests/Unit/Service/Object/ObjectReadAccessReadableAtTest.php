<?php

/**
 * Direct tests for ObjectReadAccess::readableAt() and the readers built on it.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectRef;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Service\Object\ObjectReadAccess;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Db\MultipleObjectsReturnedException;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Object\ObjectReadAccess::class)]
#[UsesClass(\OCA\OpenRegister\Service\CauseFrame::class)]
#[UsesClass(\OCA\OpenRegister\Service\WriteCause::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\ObjectRef::class)]
#[UsesClass(\OCA\OpenRegister\Contract\ObjectFindOptions::class)]
final class ObjectReadAccessReadableAtTest extends TestCase {

	/**
	 * Without a logged-in user nothing is readable and nothing is looked up.
	 *
	 * @return void
	 */
	public function testAnonymousReadsNothing(): void {
		$objects = $this->createMock(ObjectOperationsInterface::class);
		$objects->expects($this->never())->method('find');

		$this->assertNull($this->access($objects, false)->readableAt(new ObjectRef('6', '9173', 'obj-1')));
	}

	/**
	 * A signed-in read sets register and schema and finds with RBAC and multitenancy on.
	 *
	 * @return void
	 */
	public function testReadFindsWithRbacAndMultitenancy(): void {
		$entity  = new ObjectEntity();
		$objects = $this->createMock(ObjectOperationsInterface::class);
		$objects->expects($this->once())->method('setRegister')->with('6');
		$objects->expects($this->once())->method('setSchema')->with('9173');
		$objects->expects($this->once())->method('find')
			->with(
				'obj-1',
				$this->callback(static fn (ObjectFindOptions $options): bool => $options->register === '6' && $options->schema === '9173'),
				true,
				true
			)
			->willReturn($entity);

		$access = $this->access($objects, true);

		$this->assertSame($entity, $access->readableAt(new ObjectRef('6', '9173', 'obj-1')));
	}

	/**
	 * A lookup that fails reads as not readable.
	 *
	 * @return void
	 */
	public function testFailedLookupIsNotReadable(): void {
		$objects = $this->createMock(ObjectOperationsInterface::class);
		$objects->method('find')->willThrowException(new DoesNotExistException('weg'));
		$access = $this->access($objects, true);

		$this->assertNull($access->readableAt(new ObjectRef('6', '9173', 'obj-1')));
		$this->assertFalse($access->isReadable(new ObjectRef('6', '9173', 'obj-1')));
	}

	/**
	 * An ambiguous id surfaces from readableAt and readableOrAmbiguous, and reads as not readable through readable().
	 *
	 * @return void
	 */
	public function testAmbiguousIdSurfacesOnlyWhereAsked(): void {
		$objects = $this->createMock(ObjectOperationsInterface::class);
		$objects->method('find')->willThrowException(new MultipleObjectsReturnedException('twee'));
		$access = $this->access($objects, true);

		$this->assertNull($access->readable('6', '9173', 'dubbel'));
		$this->assertFalse($access->isReadable(new ObjectRef('6', '9173', 'dubbel')));
		$this->expectException(MultipleObjectsReturnedException::class);
		$access->readableOrAmbiguous('6', '9173', 'dubbel');
	}

	/**
	 * A found object is readable through every reader.
	 *
	 * @return void
	 */
	public function testFoundObjectIsReadable(): void {
		$entity  = new ObjectEntity();
		$objects = $this->createMock(ObjectOperationsInterface::class);
		$objects->method('find')->willReturn($entity);
		$access = $this->access($objects, true);

		$this->assertTrue($access->isReadable(new ObjectRef(6, 9173, 'obj-1')));
		$this->assertSame($entity, $access->readable('6', '9173', 'obj-1'));
		$this->assertSame($entity, $access->readableOrAmbiguous('6', '9173', 'obj-1'));
	}

	/**
	 * Every reader keeps the object GET's `read` audit entry except readableUnlogged(), which switches it off.
	 *
	 * @return void
	 */
	public function testOnlyTheUnloggedReaderSwitchesTheReadEntryOff(): void {
		$entity  = new ObjectEntity();
		$audited = [];
		$objects = $this->createMock(ObjectOperationsInterface::class);
		$objects->method('find')->willReturnCallback(
			static function (string $id, ObjectFindOptions $options, bool $rbac, bool $multitenancy) use ($entity, &$audited): ObjectEntity {
				$audited[] = [$id, $options->audit, $rbac, $multitenancy];
				return $entity;
			}
		);
		$access = $this->access($objects, true);

		$this->assertSame($entity, $access->readable('6', '9173', 'a'));
		$this->assertSame($entity, $access->readableOrAmbiguous('6', '9173', 'b'));
		$this->assertSame($entity, $access->readableAt(new ObjectRef('6', '9173', 'c')));
		$this->assertSame($entity, $access->readableUnlogged('6', '9173', 'd'));

		$this->assertSame(
			[['a', true, true, true], ['b', true, true, true], ['c', true, true, true], ['d', false, true, true]],
			$audited
		);
	}

	/**
	 * The unlogged reader answers like readable(): null anonymous, null on a failed or ambiguous lookup.
	 *
	 * @return void
	 */
	public function testTheUnloggedReaderRefusesLikeReadable(): void {
		$objects = $this->createMock(ObjectOperationsInterface::class);
		$objects->expects($this->never())->method('find');
		$this->assertNull($this->access($objects, false)->readableUnlogged('6', '9173', 'obj-1'));

		$missing = $this->createMock(ObjectOperationsInterface::class);
		$missing->method('find')->willThrowException(new DoesNotExistException('weg'));
		$this->assertNull($this->access($missing, true)->readableUnlogged('6', '9173', 'obj-1'));

		$ambiguous = $this->createMock(ObjectOperationsInterface::class);
		$ambiguous->method('find')->willThrowException(new MultipleObjectsReturnedException('twee'));
		$this->assertNull($this->access($ambiguous, true)->readableUnlogged('6', '9173', 'dubbel'));
	}

	/**
	 * The access over the given object service, with or without a signed-in user.
	 *
	 * @param ObjectOperationsInterface $objects  The object service.
	 * @param bool                      $signedIn Whether a user is signed in.
	 *
	 * @return ObjectReadAccess
	 */
	private function access(ObjectOperationsInterface $objects, bool $signedIn): ObjectReadAccess {
		$session = $this->createMock(IUserSession::class);
		$user    = null;
		if ($signedIn === true) {
			$user = $this->createMock(IUser::class);
		}

		$session->method('getUser')->willReturn($user);

		return new ObjectReadAccess($objects, $session, $this->createMock(SchemaMapperInterface::class));
	}
}
