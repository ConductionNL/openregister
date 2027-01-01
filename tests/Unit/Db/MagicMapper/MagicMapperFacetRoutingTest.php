<?php

/**
 * How MagicMapper routes a facet request to one table or a UNION over several.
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
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\RegisterSchema;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\IDBConnection;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use ReflectionProperty;

/**
 * GetSimpleFacets, getSimpleFacetsUnion, getSimpleFacetsFromRegisterSchemaTable and
 * getFacetableFieldsFromSchemas, with the table and facet work they hand on doubled.
 *
 * @spec openspec/specs/magic-table-reads/spec.md
 */
class MagicMapperFacetRoutingTest extends TestCase {

	/**
	 * Registers the register double knows, by id.
	 *
	 * @var array<int, Register>
	 */
	private array $registers = [];

	/**
	 * Schemas the schema double knows, by id.
	 *
	 * @var array<int, Schema>
	 */
	private array $schemas = [];

	/**
	 * A mapper with the given public methods doubled, over the registers and schemas of this test.
	 *
	 * @param string[]             $methods Methods to double.
	 * @param LoggerInterface|null $logger  Logger to inject.
	 *
	 * @return MagicMapper&MockObject
	 */
	private function mapper(array $methods, ?LoggerInterface $logger=null): MagicMapper {
		$mapper = $this->getMockBuilder(MagicMapper::class)
			->disableOriginalConstructor()
			->onlyMethods($methods)
			->getMock();

		$registers = $this->createMock(RegisterMapperInterface::class);
		$registers->method('find')->willReturnCallback(
			function (string|int $id): Register {
				if (isset($this->registers[(int)$id]) === false) {
					throw new DoesNotExistException('register '.$id.' not found');
				}

				return $this->registers[(int)$id];
			}
		);
		$schemas = $this->createMock(SchemaMapperInterface::class);
		$schemas->method('find')->willReturnCallback(
			function (string|int $id): Schema {
				if (isset($this->schemas[(int)$id]) === false) {
					throw new DoesNotExistException('schema '.$id.' not found');
				}

				return $this->schemas[(int)$id];
			}
		);

		// Nothing here may build the table, search or facet handlers.
		$container = $this->createMock(ContainerInterface::class);
		$container->expects($this->never())->method('get');
		$db = $this->createMock(IDBConnection::class);
		$db->expects($this->never())->method('getQueryBuilder');

		$this->inject($mapper, 'registerMapper', $registers);
		$this->inject($mapper, 'schemaMapper', $schemas);
		$this->inject($mapper, 'container', $container);
		$this->inject($mapper, 'db', $db);
		$this->inject($mapper, 'logger', ($logger ?? new NullLogger()));

		return $mapper;
	}//end mapper()

	/**
	 * Set a private property of the mapper.
	 *
	 * @param MagicMapper $mapper The mapper.
	 * @param string      $name   Property name.
	 * @param mixed       $value  Value.
	 *
	 * @return void
	 */
	private function inject(MagicMapper $mapper, string $name, mixed $value): void {
		MagicMapperFields::set($name, $mapper, $value);
	}//end inject()

	/**
	 * A register this test's register double can find.
	 *
	 * @param int        $id            The register id.
	 * @param array|null $schemas       The schemas it lists.
	 * @param array      $configuration Its configuration.
	 *
	 * @return Register
	 */
	private function register(int $id, ?array $schemas=[], array $configuration=[]): Register {
		$register = new Register();
		$register->setId($id);
		$register->setSchemas($schemas);
		$register->setConfiguration($configuration);
		$this->registers[$id] = $register;

		return $register;
	}//end register()

	/**
	 * A schema this test's schema double can find.
	 *
	 * @param int   $id         The schema id.
	 * @param array $properties Its properties.
	 *
	 * @return Schema
	 */
	private function schema(int $id, array $properties=[]): Schema {
		$schema = new Schema();
		$schema->setId($id);
		$schema->setSlug('schema-'.$id);
		$schema->setProperties($properties);
		$this->schemas[$id] = $schema;

		return $schema;
	}//end schema()

	/**
	 * The register and schema ids of UNION pairs.
	 *
	 * @param array $pairs The pairs handed to getSimpleFacetsUnion.
	 *
	 * @return list<array{int, int}>
	 */
	private static function pairIds(array $pairs): array {
		return array_map(
			static fn (array $pair): array => [$pair['register']->getId(), $pair['schema']->getId()],
			$pairs
		);
	}//end pairIds()

	public function testOneRegisterAndSeveralSchemasAreFacetedInOneUnionPairedWithThatRegister(): void {
		$this->register(1, [7, 8]);
		$this->schema(7);
		$this->schema(8);

		$query  = ['_register' => '1', '_schemas' => ['7', '8'], '_facets' => ['status' => ['type' => 'terms']]];
		$mapper = $this->mapper(['getSimpleFacetsUnion', 'getSimpleFacetsFromRegisterSchemaTable']);
		$mapper->expects($this->never())->method('getSimpleFacetsFromRegisterSchemaTable');
		$mapper->expects($this->once())->method('getSimpleFacetsUnion')->willReturnCallback(
			function (array $given, ?Register $register, array $schemas, array $registerSchemaPairs) use ($query): array {
				$this->assertSame($query, $given);
				$this->assertNull($register);
				$this->assertSame([], $schemas);
				$this->assertSame([[1, 7], [1, 8]], self::pairIds($registerSchemaPairs));

				return ['status' => ['buckets' => []]];
			}
		);

		$this->assertSame(['status' => ['buckets' => []]], $mapper->getSimpleFacets($query));
	}//end testOneRegisterAndSeveralSchemasAreFacetedInOneUnionPairedWithThatRegister()

	public function testEachSchemaIsPairedWithTheRegisterThatListsIt(): void {
		// Register 2 lists schema 7 as a string and schema 6; register 1 lists schemas 1 and 8.
		// Schema 1 is position 1 of register 2's list, which is no reason to pair them;
		// schema 9 is listed by neither and falls back to the first register asked, 2.
		$this->register(2, ['7', 6]);
		$this->register(1, [1, 8]);
		$this->schema(1);
		$this->schema(7);
		$this->schema(8);
		$this->schema(9);

		$pairs  = null;
		$mapper = $this->mapper(['getSimpleFacetsUnion']);
		$mapper->method('getSimpleFacetsUnion')->willReturnCallback(
			static function (array $query, ?Register $register, array $schemas, array $registerSchemaPairs) use (&$pairs): array {
				$pairs = $registerSchemaPairs;
				return [];
			}
		);

		$mapper->getSimpleFacets(['@self' => ['registers' => [2, 1], 'schemas' => [7, 8, 1, 9]]]);

		$this->assertSame([[2, 7], [1, 8], [1, 1], [2, 9]], self::pairIds($pairs));
	}//end testEachSchemaIsPairedWithTheRegisterThatListsIt()

	public function testARegisterWithoutASchemaListFallsBackToTheFirstRegister(): void {
		$this->register(4, null);
		$this->register(5, ['3']);
		$this->schema(6);

		$pairs  = null;
		$mapper = $this->mapper(['getSimpleFacetsUnion']);
		$mapper->method('getSimpleFacetsUnion')->willReturnCallback(
			static function (array $query, ?Register $register, array $schemas, array $registerSchemaPairs) use (&$pairs): array {
				$pairs = $registerSchemaPairs;
				return [];
			}
		);

		$mapper->getSimpleFacets(['_registers' => ['4', '5'], '_schemas' => ['6']]);

		$this->assertSame([[4, 6]], self::pairIds($pairs));
	}//end testARegisterWithoutASchemaListFallsBackToTheFirstRegister()

	public function testARegisterOrSchemaThatCannotBeFoundIsSkippedWithAWarning(): void {
		$this->register(1, [7]);
		$this->schema(7);

		$warnings = [];
		$logger   = $this->createMock(LoggerInterface::class);
		$logger->method('warning')->willReturnCallback(
			static function (string $message, array $context) use (&$warnings): void {
				$warnings[] = [$message, ($context['registerId'] ?? $context['schemaId'] ?? null)];
			}
		);

		$pairs  = null;
		$mapper = $this->mapper(['getSimpleFacetsUnion'], $logger);
		$mapper->method('getSimpleFacetsUnion')->willReturnCallback(
			static function (array $query, ?Register $register, array $schemas, array $registerSchemaPairs) use (&$pairs): array {
				$pairs = $registerSchemaPairs;
				return ['kept' => true];
			}
		);

		$this->assertSame(['kept' => true], $mapper->getSimpleFacets(['_registers' => [1, 404], '_schemas' => [7, 405]]));
		$this->assertSame([[1, 7]], self::pairIds($pairs));
		$this->assertSame(
			[
				['[MagicMapper] Failed to find register for multi-schema facets', 404],
				['[MagicMapper] Failed to find schema for multi-schema facets', 405],
			],
			$warnings
		);
	}//end testARegisterOrSchemaThatCannotBeFoundIsSkippedWithAWarning()

	public function testNoFacetsWhenNoRegisterOfAMultiSchemaRequestCanBeFound(): void {
		$this->schema(7);

		$mapper = $this->mapper(['getSimpleFacetsUnion', 'getSimpleFacetsFromRegisterSchemaTable']);
		$mapper->expects($this->never())->method('getSimpleFacetsUnion');
		$mapper->expects($this->never())->method('getSimpleFacetsFromRegisterSchemaTable');

		$this->assertSame([], $mapper->getSimpleFacets(['register' => 404, '_schemas' => [7]]));
	}//end testNoFacetsWhenNoRegisterOfAMultiSchemaRequestCanBeFound()

	public function testNoFacetsWhenNoSchemaOfAMultiSchemaRequestCanBeFound(): void {
		$this->register(1, [7]);

		$mapper = $this->mapper(['getSimpleFacetsUnion']);
		$mapper->expects($this->never())->method('getSimpleFacetsUnion');

		$this->assertSame([], $mapper->getSimpleFacets(['_register' => 1, '_schemas' => [404]]));
	}//end testNoFacetsWhenNoSchemaOfAMultiSchemaRequestCanBeFound()

	public function testASchemaListWithoutAnyRegisterIsNoMultiSchemaRequest(): void {
		$mapper = $this->mapper(['getSimpleFacetsUnion', 'getSimpleFacetsFromRegisterSchemaTable']);
		$mapper->expects($this->never())->method('getSimpleFacetsUnion');
		$mapper->expects($this->never())->method('getSimpleFacetsFromRegisterSchemaTable');

		$this->assertSame([], $mapper->getSimpleFacets(['_schemas' => [7], '_registers' => []]));
		$this->assertSame([], $mapper->getSimpleFacets(['_schemas' => 7, '_register' => 1]));
		$this->assertSame([], $mapper->getSimpleFacets());
	}//end testASchemaListWithoutAnyRegisterIsNoMultiSchemaRequest()

	public function testOneRegisterAndOneSchemaAreFacetedOnTheirOwnTable(): void {
		$register = $this->register(2, [5]);
		$schema   = $this->schema(5);

		$query  = ['@self' => ['register' => '2', 'schema' => '5'], '_facets' => []];
		$mapper = $this->mapper(['getSimpleFacetsUnion', 'getSimpleFacetsFromRegisterSchemaTable']);
		$mapper->expects($this->never())->method('getSimpleFacetsUnion');
		$mapper->expects($this->once())->method('getSimpleFacetsFromRegisterSchemaTable')->willReturnCallback(
			function (RegisterSchema $table, array $given) use ($register, $schema, $query): array {
				$this->assertSame($register, $table->register);
				$this->assertSame($schema, $table->schema);
				$this->assertSame($query, $given);

				return ['one' => 1];
			}
		);

		$this->assertSame(['one' => 1], $mapper->getSimpleFacets($query));
	}//end testOneRegisterAndOneSchemaAreFacetedOnTheirOwnTable()

	public function testASingleTableRequestWhoseSchemaCannotBeFoundHasNoFacetsAndWarns(): void {
		$this->register(2, [5]);

		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with(
			'[MagicMapper] Failed to resolve register/schema for facets',
			$this->callback(static fn (array $context): bool => $context['error'] === 'schema 404 not found')
		);

		$mapper = $this->mapper(['getSimpleFacetsFromRegisterSchemaTable'], $logger);
		$mapper->expects($this->never())->method('getSimpleFacetsFromRegisterSchemaTable');

		$this->assertSame([], $mapper->getSimpleFacets(['register' => 2, 'schema' => 404]));
	}//end testASingleTableRequestWhoseSchemaCannotBeFoundHasNoFacetsAndWarns()

	public function testAUnionSkipsPairsWithoutATableAndAsksNothingWhenNoneHasOne(): void {
		$mapper = $this->mapper(['existsTableForRegisterSchema', 'getTableNameForRegisterSchema']);
		$mapper->expects($this->exactly(4))->method('existsTableForRegisterSchema')->willReturn(false);
		$mapper->expects($this->never())->method('getTableNameForRegisterSchema');

		$register = $this->register(1, [7, 8]);
		$seven    = $this->schema(7);
		$eight    = $this->schema(8);

		// The register+schema pairs, then the single-register form.
		$pairs = [['register' => $register, 'schema' => $seven], ['register' => $register, 'schema' => $eight]];
		$this->assertSame([], $mapper->getSimpleFacetsUnion(query: [], registerSchemaPairs: $pairs));
		$this->assertSame([], $mapper->getSimpleFacetsUnion(query: [], register: $register, schemas: [$seven, $eight]));
	}//end testAUnionSkipsPairsWithoutATableAndAsksNothingWhenNoneHasOne()

	public function testAUnionWithoutPairsOrRegisterLooksAtNoTable(): void {
		$mapper = $this->mapper(['existsTableForRegisterSchema']);
		$mapper->expects($this->never())->method('existsTableForRegisterSchema');

		$this->assertSame([], $mapper->getSimpleFacetsUnion(query: [], schemas: [$this->schema(7)]));
	}//end testAUnionWithoutPairsOrRegisterLooksAtNoTable()

	public function testAMissingTableOfASchemaWithoutMagicMappingHasNoFacetsAndIsNotCreated(): void {
		$register = $this->register(1, [7], ['schemas' => [8 => ['magicMapping' => true]]]);
		$schema   = $this->schema(7);

		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('debug')->with(
			'[MagicMapper] Register+schema table does not exist for facets, returning empty',
			$this->callback(static fn (array $context): bool => $context['registerId'] === 1 && $context['schemaId'] === 7)
		);

		$mapper = $this->mapper(['existsTableForRegisterSchema', 'ensureTableForRegisterSchema', 'getTableNameForRegisterSchema'], $logger);
		$mapper->expects($this->once())->method('existsTableForRegisterSchema')->with($register, $schema)->willReturn(false);
		$mapper->expects($this->never())->method('ensureTableForRegisterSchema');
		$mapper->expects($this->never())->method('getTableNameForRegisterSchema');

		$this->assertSame([], $mapper->getSimpleFacetsFromRegisterSchemaTable(new RegisterSchema(register: $register, schema: $schema), []));
	}//end testAMissingTableOfASchemaWithoutMagicMappingHasNoFacetsAndIsNotCreated()

	public function testAMissingTableOfAMagicMappedSchemaIsCreatedBeforeItIsFaceted(): void {
		$register = $this->register(1, [7], ['schemas' => [7 => ['magicMapping' => true]]]);
		$schema   = $this->schema(7);

		$order  = [];
		$mapper = $this->mapper(['existsTableForRegisterSchema', 'ensureTableForRegisterSchema', 'getTableNameForRegisterSchema']);
		$mapper->method('existsTableForRegisterSchema')->willReturn(false);
		$mapper->expects($this->once())->method('ensureTableForRegisterSchema')->with($register, $schema)
			->willReturnCallback(
				static function () use (&$order): bool {
					$order[] = 'ensure';
					return true;
				}
			);
		// The table name is the first step past the creation; stopping there keeps the facet handlers unbuilt.
		$mapper->expects($this->once())->method('getTableNameForRegisterSchema')->with($register, $schema)
			->willReturnCallback(
				static function () use (&$order): string {
					$order[] = 'name';
					throw new \LogicException('stop after the table is named');
				}
			);

		try {
			$mapper->getSimpleFacetsFromRegisterSchemaTable(new RegisterSchema(register: $register, schema: $schema), []);
			$this->fail('The doubled table name stops the read.');
		} catch (\LogicException $e) {
			$this->assertSame('stop after the table is named', $e->getMessage());
		}

		$this->assertSame(['ensure', 'name'], $order);
	}//end testAMissingTableOfAMagicMappedSchemaIsCreatedBeforeItIsFaceted()

	public function testFacetableFieldsAreTheUnionOfTheSchemasPropertiesFirstSchemaWinning(): void {
		$this->schema(7, ['status' => ['type' => 'string', 'facetable' => true], 'title' => ['type' => 'string']]);
		$this->schema(8, ['status' => ['type' => 'integer'], 'amount' => ['type' => 'number']]);

		$mapper = $this->mapper([]);

		$this->assertSame(
			[
				'status' => ['type' => 'string', 'facetable' => true],
				'title'  => ['type' => 'string'],
				'amount' => ['type' => 'number'],
			],
			$mapper->getFacetableFieldsFromSchemas(['@self' => ['schemas' => ['7', 8]]])
		);
	}//end testFacetableFieldsAreTheUnionOfTheSchemasPropertiesFirstSchemaWinning()

	public function testASingleSchemaGivesItsOwnFieldsAndAListWins(): void {
		$this->schema(7, ['status' => ['type' => 'string']]);
		$this->schema(8, ['amount' => ['type' => 'number']]);

		$mapper = $this->mapper([]);

		$this->assertSame(['status' => ['type' => 'string']], $mapper->getFacetableFieldsFromSchemas(['schema' => 7]));
		$this->assertSame(['status' => ['type' => 'string']], $mapper->getFacetableFieldsFromSchemas(['_schema' => '7']));
		$this->assertSame(
			['amount' => ['type' => 'number']],
			$mapper->getFacetableFieldsFromSchemas(['_schema' => 7, '_schemas' => [8]])
		);
	}//end testASingleSchemaGivesItsOwnFieldsAndAListWins()

	public function testNoSchemaOrASchemaListThatIsNoListGivesNoFields(): void {
		$this->schema(7, ['status' => ['type' => 'string']]);

		$mapper = $this->mapper([]);

		$this->assertSame([], $mapper->getFacetableFieldsFromSchemas());
		$this->assertSame([], $mapper->getFacetableFieldsFromSchemas(['_schemas' => '7']));
	}//end testNoSchemaOrASchemaListThatIsNoListGivesNoFields()

	public function testASchemaThatCannotBeLoadedIsSkippedAndLogged(): void {
		$this->schema(8, ['amount' => ['type' => 'number']]);

		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('debug')->with(
			'[MagicMapper] Skipping facetable fields of a schema that could not be loaded',
			['schemaId' => 404, 'exception' => 'schema 404 not found']
		);

		$mapper = $this->mapper([], $logger);

		$this->assertSame(['amount' => ['type' => 'number']], $mapper->getFacetableFieldsFromSchemas(['_schemas' => [404, 8]]));
	}//end testASchemaThatCannotBeLoadedIsSkippedAndLogged()
}//end class
