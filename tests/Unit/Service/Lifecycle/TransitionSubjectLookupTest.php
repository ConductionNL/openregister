<?php

/**
 * Tests for TransitionSubjectLookup: a missing object and one the caller may not read
 * both answer "not found", and the system path reads without filters.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Lifecycle;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Exception\LifecycleSubjectNotFoundException;
use OCA\OpenRegister\Exception\NotAuthorizedException;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\Lifecycle\TransitionSubjectLookup;
use OCP\AppFramework\Db\DoesNotExistException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Throwable;
use PHPUnit\Framework\Attributes\UsesClass;

#[CoversClass(\OCA\OpenRegister\Service\Lifecycle\TransitionSubjectLookup::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Exception\NotAuthorizedException::class)]
final class TransitionSubjectLookupTest extends TestCase {
	public function testAVisibleObjectIsFoundUnderTheCallersFilters(): void {
		$object = new ObjectEntity();
		$objects = $this->createMock(type: ObjectOperationsInterface::class);
		$objects->expects($this->once())->method('find')->with('u-1', null, true, true)->willReturn($object);

		self::assertSame(expected: $object, actual: (new TransitionSubjectLookup(objectService: $objects))->find(objectId: 'u-1'));
	}

	public function testTheSystemPathReadsWithoutFilters(): void {
		$object = new ObjectEntity();
		$objects = $this->createMock(type: ObjectOperationsInterface::class);
		$objects->expects($this->once())->method('find')->with('u-1', null, false, false)->willReturn($object);

		self::assertSame(expected: $object, actual: (new TransitionSubjectLookup(objectService: $objects))->find(objectId: 'u-1', asSystem: true));
	}

	/**
	 * @return array<string, array{Throwable|null}>
	 */
	public static function invisible(): array {
		return [
			'not there'        => [null],
			'dropped by RBAC'  => [new DoesNotExistException('gone')],
			'read not allowed' => [new NotAuthorizedException(message: 'no')],
		];
	}

	#[\PHPUnit\Framework\Attributes\DataProvider('invisible')]
	public function testAMissingOrUnreadableObjectIsNotFound(?Throwable $failure): void {
		$objects = $this->createMock(type: ObjectOperationsInterface::class);
		if ($failure === null) {
			$objects->method('find')->willReturn(null);
		} else {
			$objects->method('find')->willThrowException($failure);
		}

		$this->expectException(exception: LifecycleSubjectNotFoundException::class);
		$this->expectExceptionMessage(message: 'Object "u-1" not found.');
		(new TransitionSubjectLookup(objectService: $objects))->find(objectId: 'u-1');
	}
}
