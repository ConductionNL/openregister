<?php

/**
 * MagicMapper update routing without a given register and schema
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db\MagicMapper
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

use Exception;
use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\MagicMapper\MagicMapperIdentity;
use OCA\OpenRegister\Db\MagicMapper\MagicMapperLookups;
use OCA\OpenRegister\Db\MagicMapper\MagicMapperRuntime;
use OCA\OpenRegister\Db\MagicMapper\MagicObjectChange;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IAppConfig;
use OCP\IConfig;
use OCP\IDBConnection;
use OCP\IGroupManager;
use OCP\IUserManager;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * An update without a given register and schema resolves them from the object, reads the
 * stored row first, and is refused when they cannot be resolved.
 */
class MagicMapperUpdateRouteTest extends TestCase {

	public function testWithoutATableTheObjectsOwnRegisterAndSchemaAreUsed(): void {
		$register = new Register();
		$register->setId(1);
		$schema = new Schema();
		$schema->setId(2);
		$registers = $this->createMock(RegisterMapper::class);
		$registers->expects($this->once())->method('find')->with(1)->willReturn($register);
		$schemas = $this->createMock(SchemaMapper::class);
		$schemas->expects($this->once())->method('find')->with(2)->willReturn($schema);

		$entity = $this->object();
		$entity->setRegister('1');
		$entity->setSchema('2');
		$stored  = $this->object();
		$updated = $this->object();

		$mapper = $this->mapper($registers, $schemas);
		$mapper->expects($this->once())->method('find')->willReturn($stored);
		$mapper->expects($this->once())->method('updateObjectEntity')
			->with($entity, $register, $schema, $stored)
			->willReturn($updated);

		$this->assertSame($updated, $mapper->updateChange(new MagicObjectChange(entity: $entity, oldEntity: null)));
	}//end testWithoutATableTheObjectsOwnRegisterAndSchemaAreUsed()

	public function testAnObjectWithoutRegisterAndSchemaIsRefusedAfterTheStoredRowIsRead(): void {
		$mapper = $this->mapper($this->createMock(RegisterMapper::class), $this->createMock(SchemaMapper::class));
		$mapper->expects($this->once())->method('find')->willReturn($this->object());
		$mapper->expects($this->never())->method('updateObjectEntity');

		$this->expectException(Exception::class);
		$this->expectExceptionMessage('Cannot update object without register and schema context');
		$mapper->updateChange(new MagicObjectChange(entity: $this->object(), oldEntity: null));
	}//end testAnObjectWithoutRegisterAndSchemaIsRefusedAfterTheStoredRowIsRead()

	public function testAGivenStoredObjectIsNotReadAgain(): void {
		$mapper = $this->mapper($this->createMock(RegisterMapper::class), $this->createMock(SchemaMapper::class));
		$mapper->expects($this->never())->method('find');
		$mapper->expects($this->never())->method('updateObjectEntity');

		$this->expectExceptionMessage('Cannot update object without register and schema context');
		$mapper->updateChange(new MagicObjectChange(entity: $this->object(), oldEntity: $this->object()));
	}//end testAGivenStoredObjectIsNotReadAgain()

	private function object(): ObjectEntity {
		$object = new ObjectEntity();
		$object->setUuid('5b1f1a1e-0000-4000-8000-000000000001');
		return $object;
	}//end object()

	/**
	 * A mapper whose stored-row read and row write are doubles.
	 *
	 * @param RegisterMapper $registers The register mapper the lookups use.
	 * @param SchemaMapper   $schemas   The schema mapper the lookups use.
	 *
	 * @return MagicMapper&MockObject The mapper.
	 */
	private function mapper(RegisterMapper $registers, SchemaMapper $schemas): MagicMapper {
		return $this->getMockBuilder(MagicMapper::class)
			->setConstructorArgs(
				[
					$this->createMock(IDBConnection::class),
					new MagicMapperLookups($schemas, $registers, $this->container()),
					new MagicMapperIdentity($this->createMock(IUserSession::class), $this->createMock(IGroupManager::class), $this->createMock(IUserManager::class)),
					new MagicMapperRuntime(
						$this->createMock(IConfig::class),
						$this->createMock(IAppConfig::class),
						$this->createMock(IEventDispatcher::class),
						$this->createMock(LoggerInterface::class)
					),
				]
			)
			->onlyMethods(['find', 'updateObjectEntity'])
			->getMock();
	}//end mapper()

	private function container(): ContainerInterface {
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			fn (string $id): ?object => match ($id) {
				\OCA\OpenRegister\Service\DateTimeNormalizerInterface::class => $this->createMock(\OCA\OpenRegister\Service\DateTimeNormalizer::class),
				\OCA\OpenRegister\Service\ConditionMatcher::class => $this->createMock(\OCA\OpenRegister\Service\ConditionMatcher::class),
				\OCA\OpenRegister\Service\Object\SchemaTypeConverterInterface::class
					=> $this->createMock(\OCA\OpenRegister\Service\Object\SchemaTypeConverter::class),
				default => null,
			}
		);
		return $container;
	}//end container()
}//end class
