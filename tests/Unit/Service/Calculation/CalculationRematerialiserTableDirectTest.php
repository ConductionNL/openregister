<?php

/**
 * Direct tests for CalculationRematerialiser::table.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Calculation
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/computed-fields/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Calculation;

use OCA\OpenRegister\Command\Support\RematerialiseEvaluation;
use OCA\OpenRegister\Command\Support\RematerialisePreResolvers;
use OCA\OpenRegister\Command\Support\RematerialiseStorage;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectReaderInterface;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Kernel\Contracts\StringTypedValuesRestorerInterface;
use OCA\OpenRegister\Service\Calculation\AggregateReferenceResolver;
use OCA\OpenRegister\Service\Calculation\CalculationEvaluator;
use OCA\OpenRegister\Service\Calculation\CalculationRematerialiser;
use OCA\OpenRegister\Service\Calculation\ReferenceResolver;
use OCP\AppFramework\Db\DoesNotExistException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * The pair a recompute runs over: the register and the schema it names, both read across tenants.
 *
 * A queued recompute runs as a background job, where no organisation is active, so a read scoped to
 * the active organisation would find nothing (computed-fields).
 */
#[CoversClass(\OCA\OpenRegister\Service\Calculation\CalculationRematerialiser::class)]
#[UsesClass(\OCA\OpenRegister\Command\Support\RematerialiseEvaluation::class)]
#[UsesClass(\OCA\OpenRegister\Command\Support\RematerialiseStorage::class)]
#[UsesClass(\OCA\OpenRegister\Db\RegisterSchema::class)]
#[UsesClass(\OCA\OpenRegister\Service\Schemas\SchemaRefInRegister::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register\RegisterSchemaIds::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\StatisticsScope::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\ListQuery::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[UsesClass(\OCA\OpenRegister\Contract\BulkBatchDefaults::class)]
#[UsesClass(\OCA\OpenRegister\Contract\BulkSaveOptions::class)]
#[UsesClass(\OCA\OpenRegister\Contract\ObjectFindTarget::class)]
#[UsesClass(\OCA\OpenRegister\Contract\ObjectSaveOptions::class)]
#[UsesClass(\OCA\OpenRegister\Contract\ObjectSelection::class)]
#[UsesClass(\OCA\OpenRegister\Contract\SaveActor::class)]
#[UsesClass(\OCA\OpenRegister\Contract\SavePolicy::class)]
#[UsesClass(\OCA\OpenRegister\Contract\SearchOptions::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Command\Support\RematerialisePreResolvers::class)]
final class CalculationRematerialiserTableDirectTest extends TestCase {

	/**
	 * Every register read, as [id, rbac, multitenancy].
	 *
	 * @var list<array{0: int|string, 1: bool, 2: bool}>
	 */
	private array $registerReads = [];

	/**
	 * Every global schema read, as [id, rbac, multitenancy].
	 *
	 * @var list<array{0: int|string, 1: bool, 2: bool}>
	 */
	private array $schemaReads = [];

	/**
	 * The rematerialiser over a register listing these schema ids, whose scoped slug lookup answers $scoped.
	 *
	 * @param array<int, int|string> $schemaIds The register's schema ids.
	 * @param Schema|null            $scoped    The register's own schema for the slug.
	 * @param Schema                 $global    The global lookup's schema.
	 * @param bool                   $found     Whether the register exists.
	 *
	 * @return CalculationRematerialiser
	 */
	private function rematerialiser(array $schemaIds, ?Schema $scoped, Schema $global, bool $found = true): CalculationRematerialiser {
		$register = new Register();
		$register->setSchemas($schemaIds);

		$registers = $this->createMock(RegisterMapperInterface::class);
		$registers->method('find')->willReturnCallback(
			function (int|string $id, bool $_rbac = true, bool $_multitenancy = true) use ($register, $found): Register {
				$this->registerReads[] = [$id, $_rbac, $_multitenancy];
				if ($found === false) {
					throw new DoesNotExistException('no register');
				}

				return $register;
			}
		);

		$schemas = $this->createMock(SchemaMapperInterface::class);
		$schemas->method('findBySlugInIds')->willReturn($scoped);
		$schemas->method('find')->willReturnCallback(
			function (int|string $id, ?array $_extend = [], bool $_rbac = true, bool $_multitenancy = true) use ($global): Schema {
				$this->schemaReads[] = [$id, $_rbac, $_multitenancy];
				return $global;
			}
		);

		$storage = new RematerialiseStorage(
			$registers,
			$schemas,
			$this->createMock(ObjectReaderInterface::class),
			$this->createMock(ObjectOperationsInterface::class)
		);
		$evaluation = new RematerialiseEvaluation(
			$this->getMockBuilder(CalculationEvaluator::class)->disableOriginalConstructor()->getMock(),
			new RematerialisePreResolvers(
				$this->getMockBuilder(ReferenceResolver::class)->disableOriginalConstructor()->getMock(),
				$this->getMockBuilder(AggregateReferenceResolver::class)->disableOriginalConstructor()->getMock()
			)
		);

		return new CalculationRematerialiser(
			storage: $storage,
			evaluation: $evaluation,
			types: $this->createMock(StringTypedValuesRestorerInterface::class)
		);
	}//end rematerialiser()

	/**
	 * A schema slug the register lists is its own schema; the register is read across tenants and no global read follows.
	 *
	 * @return void
	 */
	public function testTheRegistersOwnSchemaWins(): void {
		$own    = new Schema();
		$global = new Schema();

		$pair = $this->rematerialiser(schemaIds: [7], scoped: $own, global: $global)->table(register: 'cases', schema: 'case');

		$this->assertSame($own, $pair->schema);
		$this->assertSame([7], $pair->register->getSchemas());
		$this->assertSame([['cases', true, false]], $this->registerReads);
		$this->assertSame([], $this->schemaReads);
	}//end testTheRegistersOwnSchemaWins()

	/**
	 * A slug the register does not carry, and a numeric id, fall back to the global read, across tenants.
	 *
	 * @return void
	 */
	public function testTheGlobalReadIsAcrossTenants(): void {
		$global = new Schema();

		$this->assertSame($global, $this->rematerialiser(schemaIds: [7], scoped: null, global: $global)->table(register: 3, schema: 'case')->schema);
		$this->assertSame($global, $this->rematerialiser(schemaIds: [7], scoped: new Schema(), global: $global)->table(register: 3, schema: 12)->schema);

		$this->assertSame([[3, true, false], [3, true, false]], $this->registerReads);
		$this->assertSame([['case', true, false], [12, true, false]], $this->schemaReads);
	}//end testTheGlobalReadIsAcrossTenants()

	/**
	 * A register that does not exist stops the lookup with the mapper's exception; no schema is read.
	 *
	 * @return void
	 */
	public function testAMissingRegisterThrows(): void {
		$rematerialiser = $this->rematerialiser(schemaIds: [], scoped: null, global: new Schema(), found: false);

		try {
			$rematerialiser->table(register: 'gone', schema: 'case');
			$this->fail('a missing register must throw');
		} catch (DoesNotExistException $e) {
			$this->assertSame('no register', $e->getMessage());
		}

		$this->assertSame([], $this->schemaReads);
	}//end testAMissingRegisterThrows()
}//end class
