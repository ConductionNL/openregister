<?php

/**
 * ReferencingSchemaLoader: only the schemas that declare references are loaded, and reads that throw degrade to the slower path.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Calculation
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Calculation;

use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Db\SchemaCatalogInterface;
use OCA\OpenRegister\Service\Calculation\ReferencingSchemaLoader;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;
use RuntimeException;

#[CoversClass(\OCA\OpenRegister\Service\Calculation\ReferencingSchemaLoader::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register::class)]
class ReferencingSchemaLoaderTest extends TestCase {

	/**
	 * A bulk read that throws falls back to reading each schema; ones that are not found are left out.
	 *
	 * @return void
	 */
	public function testAFailingBulkReadFallsBackToOneByOne(): void {
		$seven = new Schema();
		$seven->setId(7);
		$schemas = $this->createMock(SchemaMapperInterface::class);
		$schemas->expects($this->once())->method('findMultipleOptimized')->willThrowException(new RuntimeException('too many ids'));
		$schemas->expects($this->exactly(2))->method('find')->willReturnCallback(
			static function (int|string $id) use ($seven): Schema {
				if ((string) $id === '7') {
					return $seven;
				}

				throw new RuntimeException('gone');
			}
		);
		$catalog = $this->createMock(SchemaCatalogInterface::class);
		$catalog->method('schemas')->willReturn($schemas);

		$loader = new ReferencingSchemaLoader(catalog: $catalog);

		$this->assertSame([$seven], (new ReflectionMethod(ReferencingSchemaLoader::class, 'everyRegisterSchema'))->invoke($loader, [7, 'missing']));
	}//end testAFailingBulkReadFallsBackToOneByOne()

	/**
	 * A schema row with this id, slug and, optionally, a composition.
	 *
	 * @param int        $id    The id.
	 * @param array<int> $allOf The schemas it composes.
	 *
	 * @return Schema
	 */
	private static function row(int $id, array $allOf=[]): Schema {
		$schema = new Schema();
		$schema->setId($id);
		$schema->setSlug('schema-'.$id);
		$schema->setAllOf($allOf);
		return $schema;
	}//end row()

	/**
	 * A register holding these schema identifiers.
	 *
	 * @param array<int, int|string> $ids The identifiers, in register order.
	 *
	 * @return Register
	 */
	private static function register(array $ids): Register {
		$register = new Register();
		$register->setId(3);
		$register->setSchemas($ids);
		return $register;
	}//end register()

	/**
	 * Only the declaring schemas are kept, in register order; a plain row is used as is, a composed one goes through find().
	 *
	 * @return void
	 */
	public function testOnlyDeclaringSchemasAreLoadedInRegisterOrder(): void {
		$plain    = self::row(id: 5);
		$composed = self::row(id: 9, allOf: [5]);
		$resolved = self::row(id: 9);

		$schemas = $this->createMock(SchemaMapperInterface::class);
		$schemas->expects($this->once())->method('findAllWithConfigurationKey')->willReturn([$composed, $plain]);
		$schemas->expects($this->never())->method('findMultipleOptimized');
		$schemas->expects($this->once())->method('find')->with(9)->willReturn($resolved);
		$catalog = $this->createMock(SchemaCatalogInterface::class);
		$catalog->method('schemas')->willReturn($schemas);

		$loaded = (new ReferencingSchemaLoader(catalog: $catalog))->schemasOf(register: self::register(ids: [4, 9, 5]));

		$this->assertSame([$resolved, $plain], $loaded);
	}//end testOnlyDeclaringSchemasAreLoadedInRegisterOrder()

	/**
	 * When the narrowed read throws, every schema of the register is loaded from one bulk read.
	 *
	 * @return void
	 */
	public function testAFailingNarrowedReadLoadsEverySchemaOfTheRegister(): void {
		$four = self::row(id: 4);
		$five = self::row(id: 5);

		$schemas = $this->createMock(SchemaMapperInterface::class);
		$schemas->method('findAllWithConfigurationKey')->willThrowException(new RuntimeException('cast unsupported'));
		$schemas->expects($this->once())->method('findMultipleOptimized')->with([4, 5])->willReturn([$five, $four]);
		$schemas->expects($this->never())->method('find');
		$catalog = $this->createMock(SchemaCatalogInterface::class);
		$catalog->method('schemas')->willReturn($schemas);

		$loaded = (new ReferencingSchemaLoader(catalog: $catalog))->schemasOf(register: self::register(ids: [4, 5]));

		$this->assertSame([$four, $five], $loaded);
	}//end testAFailingNarrowedReadLoadsEverySchemaOfTheRegister()
}//end class
