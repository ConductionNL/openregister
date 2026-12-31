<?php

/**
 * The slow-query timer of an insert names the table resolved from the object.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Tests
 * @package   OCA\OpenRegister\Tests\Unit\Db\MagicMapper
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Tests\Unit\Db\MagicMapper\Support\MagicMapperFields;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\QueryTimerInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\NullLogger;
use ReflectionProperty;

/**
 * An insert called without a register and schema still tells the timer its table.
 *
 * @spec openspec/specs/magic-table-reads/spec.md
 */
#[CoversClass(\OCA\OpenRegister\Db\MagicMapper::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicObjectInsert::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register::class)]
#[UsesClass(\OCA\OpenRegister\Db\RegisterSchema::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
final class MagicMapperTimedInsertTableTest extends TestCase {

	/**
	 * What the timer saw: [operation, table name].
	 *
	 * @var array<int, array{0: string, 1: string|null}>
	 */
	private array $measured = [];

	/**
	 * A mapper whose timer records the table and answers without running the insert.
	 *
	 * @param ObjectEntity  $answer   What the timed insert answers.
	 * @param Register|null $register What the register lookup finds, null when it fails.
	 *
	 * @return MagicMapper
	 */
	private function mapper(ObjectEntity $answer, ?Register $register): MagicMapper {
		$schema = new Schema();
		$schema->setId(7);

		$mapper = $this->getMockBuilder(MagicMapper::class)
			->disableOriginalConstructor()
			->onlyMethods(['getTableNameForRegisterSchema'])
			->getMock();
		$mapper->method('getTableNameForRegisterSchema')->willReturnCallback(
			static fn (Register $r, Schema $s): string => 'openregister_table_'.$r->getId().'_'.$s->getId()
		);

		$registers = $this->createMock(RegisterMapperInterface::class);
		if ($register === null) {
			$registers->method('find')->willThrowException(new \OCP\AppFramework\Db\DoesNotExistException('gone'));
		} else {
			$registers->method('find')->willReturn($register);
		}

		$schemas = $this->createMock(SchemaMapperInterface::class);
		$schemas->method('find')->willReturn($schema);

		$timer = new class($this->measured, $answer) implements QueryTimerInterface {
			/**
			 * @param array        $measured Receives [operation, table].
			 * @param ObjectEntity $answer   The answer instead of running the query.
			 */
			public function __construct(private array &$measured, private ObjectEntity $answer) {
			}

			public function measure(string $operation, callable $run, ?callable $table=null): mixed {
				$this->measured[] = [$operation, ($table === null ? null : $table())];
				return $this->answer;
			}
		};
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturn($timer);

		foreach (['registerMapper' => $registers, 'schemaMapper' => $schemas, 'container' => $container, 'logger' => new NullLogger()] as $name => $value) {
			MagicMapperFields::set($name, $mapper, $value);
		}

		return $mapper;
	}//end mapper()

	/**
	 * An object of register 1 / schema 7.
	 *
	 * @return ObjectEntity
	 */
	private static function object(): ObjectEntity {
		$object = new ObjectEntity();
		$object->setUuid('u-new');
		$object->setRegister('1');
		$object->setSchema('7');

		return $object;
	}//end object()

	public function testTheTableIsResolvedFromTheObjectsRegisterAndSchema(): void {
		$register = new Register();
		$register->setId(1);
		$answer = self::object();

		$this->assertSame($answer, $this->mapper($answer, $register)->insert(self::object()));
		$this->assertSame([['insert', 'openregister_table_1_7']], $this->measured);
	}//end testTheTableIsResolvedFromTheObjectsRegisterAndSchema()

	public function testAnUnresolvableRegisterLeavesTheTableUnnamed(): void {
		$answer = self::object();

		$this->assertSame($answer, $this->mapper($answer, null)->insert(self::object()));
		$this->assertSame([['insert', '']], $this->measured);
	}//end testAnUnresolvableRegisterLeavesTheTableUnnamed()
}//end class
