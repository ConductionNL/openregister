<?php

/**
 * CalculationsControllerServices: a trial's stored object is read as the caller may see it.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use OCA\OpenRegister\Controller\Support\CalculationsControllerServices;
use OCA\OpenRegister\Db\MagicMapper\MagicIdentifierFind;
use OCA\OpenRegister\Db\MagicMapper\MagicTableRowReaderInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\RegisterSchema;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\RegisterSchemaCatalogInterface;
use OCA\OpenRegister\Service\Calculation\CalculationTrialServiceInterface;
use OCA\OpenRegister\Service\Calculation\OperatorCatalogueInterface;
use OCP\AppFramework\Db\DoesNotExistException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Controller\Support\CalculationsControllerServices::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
final class CalculationsControllerServicesTest extends TestCase {

	/**
	 * The services over the given lookups.
	 *
	 * @param RegisterSchemaCatalogInterface $catalog The register and schema lookups.
	 * @param MagicTableRowReaderInterface   $objects The object lookup.
	 *
	 * @return CalculationsControllerServices
	 */
	private function services(RegisterSchemaCatalogInterface $catalog, MagicTableRowReaderInterface $objects): CalculationsControllerServices {
		return new CalculationsControllerServices(
			catalogue: $this->createMock(OperatorCatalogueInterface::class),
			trials: $this->createMock(CalculationTrialServiceInterface::class),
			schemaCatalog: $catalog,
			objectMapper: $objects,
		);
	}//end services()

	/**
	 * Register, schema and object are each read with RBAC and tenancy on, and come back as one trial object.
	 *
	 * @return void
	 */
	public function testReadsTheObjectWithRbacAndTenancyOn(): void {
		$register = new Register();
		$schema   = new Schema();
		$object   = new ObjectEntity();

		$registers = $this->createMock(RegisterMapperInterface::class);
		$registers->expects($this->once())->method('find')
			->with('reg', true, true)->willReturn($register);
		$schemas = $this->createMock(SchemaMapperInterface::class);
		$schemas->expects($this->once())->method('find')
			->with('sch', [], true, true)->willReturn($schema);
		$catalog = $this->createMock(RegisterSchemaCatalogInterface::class);
		$catalog->method('registers')->willReturn($registers);
		$catalog->method('schemas')->willReturn($schemas);

		$objects = $this->createMock(MagicTableRowReaderInterface::class);
		$objects->expects($this->once())->method('findInTable')
			->willReturnCallback(
				function (RegisterSchema $table, MagicIdentifierFind $find, bool $rbac, bool $tenancy) use ($register, $schema, $object): ObjectEntity {
					$this->assertSame($register, $table->register);
					$this->assertSame($schema, $table->schema);
					$this->assertSame('obj-1', $find->identifier);
					$this->assertTrue($rbac);
					$this->assertTrue($tenancy);
					return $object;
				}
			);

		$trial = $this->services(catalog: $catalog, objects: $objects)
			->readableTrialObject(target: ['register' => 'reg', 'schema' => 'sch', 'objectId' => 'obj-1']);

		$this->assertSame($object, $trial->object);
		$this->assertSame($schema, $trial->schema);
	}//end testReadsTheObjectWithRbacAndTenancyOn()

	/**
	 * An object the caller may not read is not found, and that is passed on.
	 *
	 * @return void
	 */
	public function testAnUnreadableObjectIsPassedOnAsNotFound(): void {
		$registers = $this->createMock(RegisterMapperInterface::class);
		$registers->method('find')->willReturn(new Register());
		$schemas = $this->createMock(SchemaMapperInterface::class);
		$schemas->method('find')->willReturn(new Schema());
		$catalog = $this->createMock(RegisterSchemaCatalogInterface::class);
		$catalog->method('registers')->willReturn($registers);
		$catalog->method('schemas')->willReturn($schemas);
		$objects = $this->createMock(MagicTableRowReaderInterface::class);
		$objects->method('findInTable')->willThrowException(new DoesNotExistException('no row'));

		$this->expectException(DoesNotExistException::class);
		$this->services(catalog: $catalog, objects: $objects)
			->readableTrialObject(target: ['register' => 'r', 'schema' => 's', 'objectId' => 'o']);
	}//end testAnUnreadableObjectIsPassedOnAsNotFound()
}//end class
