<?php

/**
 * MagicMapper narrows the register+schema pairs of its magic tables to a register and a schema.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db\MagicMapper
 * @author   Conduction <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://github.com/ConductionNL/openregister
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * Locks which pairs `pairsInScope` keeps for every combination of register and schema filter.
 */
#[CoversClass(MagicMapper::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\Register::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\Schema::class)]
final class MagicMapperPairsInScopeTest extends TestCase
{

	private const PAIRS = [
		['registerId' => 1, 'schemaId' => 10],
		['registerId' => '1', 'schemaId' => '20'],
		['registerId' => 2, 'schemaId' => 10],
	];

	public function testWithoutFiltersEveryPairIsKept(): void {
		$this->assertSame(self::PAIRS, $this->pairsInScope(register: null, schema: null));
	}//end testWithoutFiltersEveryPairIsKept()

	public function testARegisterKeepsOnlyItsPairsAndReadsStringIds(): void {
		$this->assertSame(
			[self::PAIRS[0], self::PAIRS[1]],
			$this->pairsInScope(register: $this->register(id: 1), schema: null)
		);
	}//end testARegisterKeepsOnlyItsPairsAndReadsStringIds()

	public function testASchemaKeepsOnlyItsPairsInEveryRegister(): void {
		$this->assertSame(
			[self::PAIRS[0], self::PAIRS[2]],
			$this->pairsInScope(register: null, schema: $this->schema(id: 10))
		);
	}//end testASchemaKeepsOnlyItsPairsInEveryRegister()

	public function testRegisterAndSchemaTogetherKeepTheirOnePairReindexed(): void {
		$this->assertSame(
			[self::PAIRS[2]],
			$this->pairsInScope(register: $this->register(id: 2), schema: $this->schema(id: 10))
		);
	}//end testRegisterAndSchemaTogetherKeepTheirOnePairReindexed()

	public function testAnUnknownRegisterKeepsNothing(): void {
		$this->assertSame([], $this->pairsInScope(register: $this->register(id: 99), schema: null));
	}//end testAnUnknownRegisterKeepsNothing()

	/**
	 * Call the private `pairsInScope` on a mapper whose magic tables hold PAIRS.
	 *
	 * @param Register|null $register Register filter.
	 * @param Schema|null   $schema   Schema filter.
	 *
	 * @return array The pairs kept.
	 */
	private function pairsInScope(?Register $register, ?Schema $schema): array {
		$mapper = $this->getMockBuilder(MagicMapper::class)
			->disableOriginalConstructor()
			->onlyMethods(['getAllRegisterSchemaPairs'])
			->getMock();
		$mapper->method('getAllRegisterSchemaPairs')->willReturn(self::PAIRS);

		return (new ReflectionMethod(MagicMapper::class, 'pairsInScope'))->invoke($mapper, $register, $schema);
	}//end pairsInScope()

	private function register(int $id): Register {
		$register = new Register();
		$register->setId($id);
		return $register;
	}//end register()

	private function schema(int $id): Schema {
		$schema = new Schema();
		$schema->setId($id);
		return $schema;
	}//end schema()
}//end class
