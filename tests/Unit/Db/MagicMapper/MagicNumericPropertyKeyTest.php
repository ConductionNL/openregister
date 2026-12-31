<?php

/**
 * A property named with digits only reaches the code as an int key: PHP turns "7" into 7.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db\MagicMapper
 *
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

use Doctrine\DBAL\Platforms\MariaDBPlatform;
use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\MagicMapper\MagicMetadataColumn;
use OCA\OpenRegister\Db\MagicMapper\MagicPgTrgmProbe;
use OCA\OpenRegister\Db\MagicMapper\MagicSchemaColumns;
use OCA\OpenRegister\Db\MagicMapper\MagicSearchHandler;
use OCA\OpenRegister\Db\MagicMapper\MagicPostgresIndexes;
use OCA\OpenRegister\Db\MagicMapper\MagicTableIndexer;
use OCA\OpenRegister\Db\MagicMapper\MagicTableIndexRun;
use OCA\OpenRegister\Db\MagicMapper\SearchLeafScope;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCP\IDBConnection;
use PHPUnit\Framework\Attributes\CoversTrait;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionClass;
use ReflectionMethod;
use OCA\OpenRegister\Search\Service\Search\PropertySearchProfile;
use ReflectionProperty;

#[CoversClass(\OCA\OpenRegister\Db\MagicMapper::class)]
#[CoversTrait(\OCA\OpenRegister\Db\MagicMapper\MagicColumnNameTrait::class)]
#[CoversClass(\OCA\OpenRegister\Db\MagicMapper\MagicMetadataColumn::class)]
#[CoversClass(\OCA\OpenRegister\Db\MagicMapper\MagicSchemaColumns::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicObjectReferenceShape::class)]
#[CoversClass(\OCA\OpenRegister\Db\MagicMapper\MagicSearchHandler::class)]
#[CoversClass(\OCA\OpenRegister\Db\MagicMapper\MagicTableIndexer::class)]
#[CoversClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicColumnNameClaims::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicColumnSql::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicPgTrgmProbe::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicUnaccentProbe::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\SearchFolding::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicTableIndexRun::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\SearchLeafScope::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\SearchLeaf::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectHandling::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Search\PropertySearchProfile::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\ExplicitReveal::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\ExplicitRevealMasks::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicTableIdentityIndex::class)]
#[UsesClass(\OCA\OpenRegister\Service\Schemas\SchemaDeclarationValidators::class)]
#[UsesClass(\OCA\OpenRegister\Service\Schemas\UniqueConstraintEvaluator::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\ExplicitRevealRules::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicSearchColumns::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicPostgresIndexes::class)]
class MagicNumericPropertyKeyTest extends TestCase {
	private const PROPERTIES = ['7' => ['type' => 'string', 'facetable' => true], 'title' => ['type' => 'string']];

	private function schema(): Schema {
		$schema = new Schema();
		$schema->setProperties(self::PROPERTIES);

		return $schema;
	}//end schema()

	public function testTheColumnPlanHoldsTheProperty(): void {
		$logger = $this->createMock(LoggerInterface::class);

		$plan = (new MagicSchemaColumns(logger: $logger))->forSchema(schema: $this->schema());

		$this->assertSame('7', $plan[7]['name']);
		$this->assertSame('title', $plan['title']['name']);
	}//end testTheColumnPlanHoldsTheProperty()

	public function testTheFacetIndexIsCreated(): void {
		$statements = [];
		$db = $this->createMock(IDBConnection::class);
		$db->method('getDatabasePlatform')->willReturn(new MariaDBPlatform());
		$db->method('executeStatement')->willReturnCallback(
			static function (string $sql) use (&$statements): int {
				$statements[] = $sql;
				return 0;
			}
		);
		$logger = $this->createMock(LoggerInterface::class);

		(new MagicTableIndexer(new MagicPostgresIndexes($db, $logger, new MagicPgTrgmProbe($db, $logger))))->create(new MagicTableIndexRun('t', 'oc_t'), $this->schema());

		$this->assertStringContainsString('t_7_facet_idx', implode("\n", $statements));
	}//end testTheFacetIndexIsCreated()

	public function testADigitColumnOfARowIsNoMetadata(): void {
		$this->assertNull((new MagicMetadataColumn())->field(column: 7, columnToPropertyMap: []));
		$this->assertSame('uuid', (new MagicMetadataColumn())->field(column: '_uuid', columnToPropertyMap: []));
	}//end testADigitColumnOfARowIsNoMetadata()

	public function testARowReadsBackThePropertyAndItsValue(): void {
		$schemaMapper = $this->createMock(SchemaMapperInterface::class);
		$schemaMapper->method('find')->willReturn($this->schema());
		$reflection = new ReflectionClass(MagicMapper::class);
		$mapper = $reflection->newInstanceWithoutConstructor();
		$reflection->getProperty('schemaMapper')->setValue($mapper, $schemaMapper);
		$reflection->getProperty('logger')->setValue($mapper, $this->createMock(LoggerInterface::class));

		$row = ['_uuid' => 'u-1', '_schema' => 3, '7' => 'seven', 'title' => 'T'];
		$entity = (new ReflectionMethod(MagicMapper::class, 'rowToObjectEntity'))->invoke($mapper, $row);

		$this->assertSame(['id' => 'u-1', 7 => 'seven', 'title' => 'T'], $entity->getObject());
	}//end testARowReadsBackThePropertyAndItsValue()

	public function testTheFreeTextSearchMatchesTheColumn(): void {
		$handler = (new ReflectionClass(MagicSearchHandler::class))->newInstanceWithoutConstructor();
		(new ReflectionProperty(MagicSearchHandler::class, 'columns'))->setValue($handler, new \OCA\OpenRegister\Db\MagicMapper\MagicSearchColumns(searchProfile: new PropertySearchProfile()));
		$scope = new SearchLeafScope(schema: $this->schema(), isPostgres: true);
		$scope->connection = new class {
			public function quote(string $value): string {
				return "'" . $value . "'";
			}//end quote()
		};

		$conditions = (new ReflectionMethod(MagicSearchHandler::class, 'propertyLeafConditions'))->invoke($handler, $scope->term(pattern: '%x%', literal: 'x'));

		$this->assertStringContainsString('"7"', implode(' ', $conditions));
	}//end testTheFreeTextSearchMatchesTheColumn()
}//end class
