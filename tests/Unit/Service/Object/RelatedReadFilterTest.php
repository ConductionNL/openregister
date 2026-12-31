<?php

/**
 * Unit tests for the related-object read filter.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Object
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use Exception;
use OCA\OpenRegister\Db\MagicMapper\RelatedRowRbacInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Service\Object\RelatedReadFilter;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * RelatedReadFilterTest.
 */
class RelatedReadFilterTest extends TestCase {

	/**
	 * The RBAC handler.
	 *
	 * @var RelatedRowRbacInterface&MockObject
	 */
	private RelatedRowRbacInterface $rbac;

	/**
	 * The schema mapper.
	 *
	 * @var SchemaMapperInterface&MockObject
	 */
	private SchemaMapperInterface $schemas;

	/**
	 * The filter under test.
	 *
	 * @var RelatedReadFilter
	 */
	private RelatedReadFilter $filter;


	/**
	 * Build the filter over mocks.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->rbac    = $this->createMock(RelatedRowRbacInterface::class);
		$this->schemas = $this->createMock(SchemaMapperInterface::class);
		$this->filter  = new RelatedReadFilter(rbac: $this->rbac, schemas: $this->schemas);
	}//end setUp()


	/**
	 * Build an object in a schema.
	 *
	 * @param int|null $schemaId The schema id, or null for none.
	 *
	 * @return ObjectEntity The object.
	 */
	private function object(?int $schemaId): ObjectEntity {
		$object = new ObjectEntity();
		$object->setSchema($schemaId === null ? null : (string)$schemaId);

		return $object;
	}//end object()


	/**
	 * An administrator keeps every object and no schema is loaded.
	 *
	 * @return void
	 */
	public function testAdministratorKeepsEveryObject(): void {
		$this->rbac->method('isAdmin')->willReturn(true);
		$this->schemas->expects(self::never())->method('find');
		$objects = [$this->object(1), $this->object(null), 'not-an-object'];

		self::assertSame($objects, $this->filter->admitted($objects));
	}//end testAdministratorKeepsEveryObject()


	/**
	 * Values that are not objects pass for a non-administrator.
	 *
	 * @return void
	 */
	public function testNonObjectValuesPass(): void {
		$this->rbac->method('isAdmin')->willReturn(false);

		self::assertSame(['a', 3], $this->filter->admitted(['a', 3]));
	}//end testNonObjectValuesPass()


	/**
	 * An object without a schema is dropped.
	 *
	 * @return void
	 */
	public function testObjectWithoutSchemaIsDropped(): void {
		$this->rbac->method('isAdmin')->willReturn(false);

		self::assertSame([], $this->filter->admitted([$this->object(null)]));
	}//end testObjectWithoutSchemaIsDropped()


	/**
	 * An object whose schema cannot be loaded is dropped.
	 *
	 * @return void
	 */
	public function testObjectWithUnloadableSchemaIsDropped(): void {
		$this->rbac->method('isAdmin')->willReturn(false);
		$this->schemas->method('find')->willThrowException(new Exception('gone'));

		self::assertSame([], $this->filter->admitted([$this->object(5)]));
	}//end testObjectWithUnloadableSchemaIsDropped()


	/**
	 * Only objects the user may read under their schema are kept, in order, re-indexed.
	 *
	 * @return void
	 */
	public function testKeepsOnlyReadableObjects(): void {
		$this->rbac->method('isAdmin')->willReturn(false);
		$this->rbac->method('getCurrentUserId')->willReturn('alice');
		$this->schemas->method('find')->willReturn($this->createMock(Schema::class));
		$readable = $this->object(1);
		$hidden   = $this->object(2);
		$other    = $this->object(3);
		$this->rbac->method('hasRowPermission')->willReturnCallback(
			static fn ($ask, $row): bool => $row !== $hidden
		);

		$result = $this->filter->admitted([$hidden, $readable, $other]);

		self::assertSame([$readable, $other], $result);
	}//end testKeepsOnlyReadableObjects()


	/**
	 * A schema is loaded once for several objects, without RBAC or multitenancy.
	 *
	 * @return void
	 */
	public function testSchemaIsLoadedOncePerId(): void {
		$this->rbac->method('isAdmin')->willReturn(false);
		$this->rbac->method('getCurrentUserId')->willReturn('alice');
		$this->rbac->method('hasRowPermission')->willReturn(true);
		$this->schemas->expects(self::once())->method('find')
			->with(7, [], false, false)
			->willReturn($this->createMock(Schema::class));

		$result = $this->filter->admitted([$this->object(7), $this->object(7)]);

		self::assertCount(2, $result);
	}//end testSchemaIsLoadedOncePerId()
}//end class
