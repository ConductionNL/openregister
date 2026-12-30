<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * ObjectFileAccess::readable refuses with 404 when the object cannot be found
 * under RBAC, keeping the lookup failure as the cause, and when the finder
 * returns something that is not an object.
 *
 * @spec openspec/specs/file-actions/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Files\Service\File;

use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Exception\ObjectFileAccessDeniedException;
use OCA\OpenRegister\Files\Service\File\ObjectFileAccess;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectAccessInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectRef;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[CoversClass(\OCA\OpenRegister\Files\Service\File\ObjectFileAccess::class)]
#[UsesClass(\OCA\OpenRegister\Exception\ObjectFileAccessDeniedException::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Kernel\Contracts\ObjectRef::class)]
final class ObjectFileAccessReadableTest extends TestCase {

	/**
	 * A failed lookup is a 404 that keeps the failure as its cause.
	 *
	 * @return void
	 */
	public function testAFailedLookupIsNotReadableAndKeepsItsCause(): void {
		$failure = new RuntimeException(message: 'not found');
		$objects = $this->createMock(originalClassName: ObjectOperationsInterface::class);
		$objects->method('find')->willThrowException($failure);

		try {
			$this->access(objects: $objects)->readable(ref: new ObjectRef(register: 'r', schema: 's', id: 'o-1'));
			$this->fail(message: 'A failed lookup must be refused.');
		} catch (ObjectFileAccessDeniedException $e) {
			$this->assertSame(expected: ObjectFileAccessDeniedException::NOT_READABLE, actual: $e->getHttpStatus());
			$this->assertSame(expected: $failure, actual: $e->getPrevious());
		}
	}//end testAFailedLookupIsNotReadableAndKeepsItsCause()

	/**
	 * A lookup that finds no object is a 404 without a cause.
	 *
	 * @return void
	 */
	public function testALookupThatFindsNoObjectIsNotReadable(): void {
		$objects = $this->createMock(originalClassName: ObjectOperationsInterface::class);
		$objects->method('find')->willReturn(null);

		try {
			$this->access(objects: $objects)->readable(ref: new ObjectRef(register: 'r', schema: 's', id: 'o-1'));
			$this->fail(message: 'A missing object must be refused.');
		} catch (ObjectFileAccessDeniedException $e) {
			$this->assertSame(expected: ObjectFileAccessDeniedException::NOT_READABLE, actual: $e->getHttpStatus());
			$this->assertNull(actual: $e->getPrevious());
		}
	}//end testALookupThatFindsNoObjectIsNotReadable()

	/**
	 * The access check under test, with the given object port.
	 *
	 * @param ObjectOperationsInterface $objects The object port.
	 *
	 * @return ObjectFileAccess
	 */
	private function access(ObjectOperationsInterface $objects): ObjectFileAccess {
		return new ObjectFileAccess(
			objectService: $objects,
			permissionHandler: $this->createMock(originalClassName: ObjectAccessInterface::class),
			schemaMapper: $this->createMock(originalClassName: SchemaMapperInterface::class)
		);
	}//end access()
}//end class
