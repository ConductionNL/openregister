<?php

/**
 * ContactMatchingMappersTest
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Service\ContactMatchingMappers;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * The register and schema pairs whose objects can be linked to contacts.
 */
#[CoversClass(ContactMatchingMappers::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
class ContactMatchingMappersTest extends TestCase {

	/**
	 * @var SchemaMapperInterface&MockObject
	 */
	private SchemaMapperInterface $schemaMapper;

	/**
	 * @var RegisterMapperInterface&MockObject
	 */
	private RegisterMapperInterface $registerMapper;

	protected function setUp(): void {
		$this->schemaMapper   = $this->createMock(SchemaMapperInterface::class);
		$this->registerMapper = $this->createMock(RegisterMapperInterface::class);
	}//end setUp()

	private function mappers(): ContactMatchingMappers {
		return new ContactMatchingMappers(schemaMapper: $this->schemaMapper, registerMapper: $this->registerMapper);
	}//end mappers()

	private static function schema(?int $id, array $linkedTypes): Schema {
		$schema = new Schema();
		if ($id !== null) {
			$schema->setId($id);
		}

		$schema->setConfiguration(['linkedTypes' => $linkedTypes]);
		return $schema;
	}//end schema()

	public function testEveryRegisterOfASchemaLinkedToContactsMakesAPair(): void {
		$this->schemaMapper->method('findAll')->willReturn(
			[self::schema(id: 3, linkedTypes: ['contacts']), self::schema(id: 5, linkedTypes: ['deck', 'contacts'])]
		);
		$this->registerMapper->method('getAllRegisterIdsWithSchema')->willReturnMap([[3, [1, 2]], [5, ['9']]]);

		$this->assertSame(
			[
				['register' => 1, 'schema' => 3],
				['register' => 2, 'schema' => 3],
				['register' => 9, 'schema' => 5],
			],
			$this->mappers()->contactPairs()
		);
	}//end testEveryRegisterOfASchemaLinkedToContactsMakesAPair()

	public function testASchemaNotLinkedToContactsOrWithoutAnIdIsSkipped(): void {
		$this->schemaMapper->method('findAll')->willReturn(
			[self::schema(id: 4, linkedTypes: ['deck']), self::schema(id: null, linkedTypes: ['contacts'])]
		);
		$this->registerMapper->expects($this->never())->method('getAllRegisterIdsWithSchema');

		$this->assertSame([], $this->mappers()->contactPairs());
	}//end testASchemaNotLinkedToContactsOrWithoutAnIdIsSkipped()

	public function testSchemasAndRegistersAreReadOnlyOnce(): void {
		$this->schemaMapper->expects($this->once())->method('findAll')->willReturn(
			[self::schema(id: 3, linkedTypes: ['contacts'])]
		);
		$this->registerMapper->expects($this->once())->method('getAllRegisterIdsWithSchema')->with(3)->willReturn([7]);

		$mappers = $this->mappers();
		$first   = $mappers->contactPairs();

		$this->assertSame([['register' => 7, 'schema' => 3]], $first);
		$this->assertSame($first, $mappers->contactPairs());
	}//end testSchemasAndRegistersAreReadOnlyOnce()

	public function testAFailingReadGivesNoPairsAndIsNotRetried(): void {
		$this->schemaMapper->expects($this->once())->method('findAll')->willThrowException(new RuntimeException('database gone'));

		$mappers = $this->mappers();

		$this->assertSame([], $mappers->contactPairs());
		$this->assertSame([], $mappers->contactPairs());
	}//end testAFailingReadGivesNoPairsAndIsNotRetried()

	public function testTheMappersAreExposedAsGiven(): void {
		$mappers = $this->mappers();

		$this->assertSame($this->schemaMapper, $mappers->schemaMapper);
		$this->assertSame($this->registerMapper, $mappers->registerMapper);
	}//end testTheMappersAreExposedAsGiven()
}//end class
