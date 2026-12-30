<?php

/**
 * Referential integrity: a reference that cites a row by a key property.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Object
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/referential-integrity/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use OCA\OpenRegister\Db\AuditTrailMapper;
use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Exception\ReferentialIntegrityException;
use OCA\OpenRegister\Kernel\Contracts\Core\CascadeRetentionCheckInterface;
use OCA\OpenRegister\Service\Object\IntegrityCascadeControls;
use OCA\OpenRegister\Service\Object\IntegrityRelationIndex;
use OCA\OpenRegister\Service\Object\IntegrityStorage;
use OCA\OpenRegister\Service\Object\ReferentialIntegrityService;
use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Platforms\MySQLPlatform;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use OCP\DB\IPreparedStatement;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\ICache;
use OCP\ICacheFactory;
use OCP\IDBConnection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use OCA\OpenRegister\Db\SchemaCatalog;
use OCA\OpenRegister\Db\MagicMapperInterface;

/**
 * A ground row (`code`) cited by code from an assessment's array property.
 *
 * The fixture is neutral: a `label` schema whose rows carry a `code`, and a
 * `note` schema whose `labels` property lists codes.
 */
#[CoversClass(\OCA\OpenRegister\Service\Object\ReferentialIntegrityService::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Core\Audit\IntegrityAuditEntry::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Dto\DeletionAnalysis::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\ReferenceKey::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\DeletionGraph\DeletionGraphNode::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\DeletionGraph\DeletionGraphStep::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\DeletionGraph\DeletionGraphWalk::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\DeletionGraph\DeclaredRelation::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaCatalog::class)]
#[UsesClass(\OCA\OpenRegister\Dto\DeletionEffects::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\IntegrityCascadeControls::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\IntegrityRelationIndex::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\IntegrityStorage::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\StatisticsScope::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\ListQuery::class)]
#[UsesClass(\OCA\OpenRegister\Db\RegisterSchema::class)]
#[UsesClass(\OCA\OpenRegister\Exception\ReferentialIntegrityException::class)]
class ReferentialIntegrityKeyReferenceTest extends TestCase {

	/**
	 * The database connection mock.
	 *
	 * @var IDBConnection&MockObject
	 */
	private IDBConnection $db;

	/**
	 * The schema mapper mock.
	 *
	 * @var SchemaMapper&MockObject
	 */
	private SchemaMapper $schemaMapper;

	/**
	 * The service under test.
	 *
	 * @var ReferentialIntegrityService
	 */
	private ReferentialIntegrityService $service;

	/**
	 * The mapper mock: it names the citing table and its columns.
	 *
	 * @var MagicMapper&MockObject
	 */
	private MagicMapper $mapper;

	/**
	 * The SQL the citing-table query was prepared with.
	 *
	 * @var string
	 */
	private string $sql = '';

	/**
	 * The platform the connection reports; MySQL unless a test says otherwise.
	 *
	 * @var AbstractPlatform
	 */
	private AbstractPlatform $reported;

	/**
	 * Set up.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->db = $this->createMock(IDBConnection::class);
		$this->schemaMapper = $this->createMock(SchemaMapper::class);
		$cacheFactory = $this->createMock(ICacheFactory::class);
		$cacheFactory->method('createDistributed')->willReturn($this->createMock(ICache::class));

		// The citing table, as the mapper names it and as the connection prefixes it.
		$this->mapper = $this->createMock(MagicMapper::class);
		$this->mapper->method('getTableNameForRegisterSchema')->willReturn('openregister_table_7_2');
		$queryBuilder = $this->createMock(IQueryBuilder::class);
		// Like Nextcloud's own: the prefixed name comes back ALREADY quoted for the platform.
		$queryBuilder->method('getTableName')->willReturnCallback(fn (string $table): string => $this->reported->quoteIdentifier('oc_' . $table));
		$this->db->method('getQueryBuilder')->willReturn($queryBuilder);
		$this->reported = new MySQLPlatform();
		$this->db->method('getDatabasePlatform')->willReturnCallback(fn (): AbstractPlatform => $this->reported);

		$this->service = new ReferentialIntegrityService(
			index: new IntegrityRelationIndex(catalog: new SchemaCatalog(registers: $this->createMock(RegisterMapper::class), schemas: $this->schemaMapper, tables: $this->createMock(MagicMapperInterface::class)), cacheFactory: $cacheFactory),
			storage: new IntegrityStorage(objectEntityMapper: $this->mapper, db: $this->db),
			controls: new IntegrityCascadeControls(auditTrailMapper: $this->createMock(AuditTrailMapper::class), archivalGuard: $this->createMock(CascadeRetentionCheckInterface::class)),
			logger: $this->createMock(LoggerInterface::class)
		);
	}//end setUp()

	/**
	 * Index the two fixture schemas, the citing one with the given property.
	 *
	 * @param array<string, mixed> $labelsProperty The citing property's definition.
	 * @param bool $withRegister Whether the citing schema lives in a register.
	 * @param array<string, mixed>|null $columns The citing table's column map; null gives `labels` its column.
	 *
	 * @return void
	 */
	private function schemas(array $labelsProperty, bool $withRegister = true, ?array $columns = null): void {
		$label = new Schema();
		$label->setId(1);
		$label->setSlug('label');
		$label->setUuid('uuid-schema-1');
		$label->setProperties(['code' => ['type' => 'string']]);

		$note = new Schema();
		$note->setId(2);
		$note->setSlug('note');
		$note->setUuid('uuid-schema-2');
		$note->setProperties(['labels' => $labelsProperty]);
		$note->setRequired([]);

		$this->schemaMapper->method('findAll')->willReturn([$label, $note]);
		// The citing table's column for its property, as the table was built (a collision suffix included).
		$this->mapper->method('buildTableColumnsFromSchema')->willReturn($columns ?? ['labels' => ['name' => 'labels_1', 'type' => 'json']]);

		$register = new Register();
		$register->setId(7);

		$this->setProperty(name: 'schemaCache', value: ['1' => $label, '2' => $note]);
		$this->setProperty(name: 'schemaRegisterMap', value: $withRegister === true ? ['2' => $register] : []);
	}//end schemas()

	/**
	 * Set a private property on the service.
	 *
	 * @param string $name The property.
	 * @param mixed $value The value.
	 *
	 * @return void
	 */
	private function setProperty(string $name, mixed $value): void {
		$property = new \ReflectionProperty(ReferentialIntegrityService::class, $name);
		$property->setValue($this->service, $value);
	}//end setProperty()

	/**
	 * A label row with a code.
	 *
	 * @param string $code The code.
	 *
	 * @return ObjectEntity The row.
	 */
	private function label(string $code): ObjectEntity {
		$entity = new ObjectEntity();
		$entity->setUuid('label-uuid');
		$entity->setSchema('1');
		$entity->setObject(['code' => $code]);

		return $entity;
	}//end label()

	/**
	 * The citing-table query answers with these rows, and records the value it was asked for.
	 *
	 * @param array<int, array<string, mixed>> $rows The rows.
	 * @param array<int, mixed> $params Receives the bound parameters.
	 *
	 * @return void
	 */
	private function citingRows(array $rows, array &$params): void {
		$statement = $this->createMock(IPreparedStatement::class);
		$statement->method('execute')->willReturnCallback(
			function (?array $bound = null) use (&$params) {
				$params = (array)$bound;
				return $this->createMock(\OCP\DB\IResult::class);
			}
		);
		$statement->method('fetchAll')->willReturn($rows);
		$this->db->method('prepare')->willReturnCallback(
			function (string $sql) use ($statement) {
				$this->sql = $sql;

				return $statement;
			}
		);
	}//end citingRows()

	/**
	 * A row cited by its code may not be deleted; the citing row is named.
	 *
	 * @spec openspec/specs/referential-integrity/spec.md#scenario-a-cited-code-refuses-the-delete
	 *
	 * @return void
	 */
	public function testCitedByKeyIsRestricted(): void {
		$this->schemas(labelsProperty: ['type' => 'array', 'items' => ['type' => 'string'], 'referenceSchema' => 'label', 'referenceKey' => 'code', 'onDelete' => 'RESTRICT']);
		$params = [];
		$this->citingRows(rows: [['_uuid' => 'note-1', '_register' => '7', '_schema' => '2', '_deleted' => null, '_prop' => '["A1"]']], params: $params);

		$analysis = $this->service->canDelete($this->label(code: 'A1'));

		self::assertFalse($analysis->deletable);
		self::assertSame('note-1', $analysis->blockers[0]['objectUuid']);
		self::assertSame('RESTRICT', $analysis->blockers[0]['action']);
		self::assertSame(['A1'], $params, 'the citing table must be searched for the CODE, not the uuid');

		// The refusal the delete raises from this analysis is DELETION_BLOCKED naming the note.
		$body = (new ReferentialIntegrityException($analysis))->toResponseBody();
		self::assertSame('DELETION_BLOCKED', $body['error']);
		self::assertSame('note-1', $body['blockers'][0]['objectUuid']);
	}//end testCitedByKeyIsRestricted()

	/**
	 * A row nothing cites by its code may be deleted.
	 *
	 * @return void
	 */
	public function testUncitedKeyIsDeletable(): void {
		$this->schemas(labelsProperty: ['type' => 'array', 'items' => ['type' => 'string', 'referenceSchema' => 'label', 'referenceKey' => 'code'], 'onDelete' => 'RESTRICT']);
		$params = [];
		$this->citingRows(rows: [], params: $params);

		self::assertTrue($this->service->canDelete($this->label(code: 'B2'))->deletable);
	}//end testUncitedKeyIsDeletable()

	/**
	 * A citation that cannot be read refuses the delete as unverifiable.
	 *
	 * @return void
	 */
	public function testUnreadableCitationFailsClosed(): void {
		$this->schemas(labelsProperty: ['type' => 'array', 'referenceSchema' => 'label', 'referenceKey' => 'code', 'onDelete' => 'RESTRICT']);
		$this->db->method('prepare')->willThrowException(new RuntimeException('connection lost'));
		$this->db->method('tableExists')->willReturn(true);

		$analysis = $this->service->canDelete($this->label(code: 'A1'));

		self::assertFalse($analysis->deletable);
		self::assertSame('unverifiable', $analysis->blockers[0]['reason']);
	}//end testUnreadableCitationFailsClosed()

	/**
	 * A citing table that does not exist yet means nothing cites the row.
	 *
	 * @return void
	 */
	public function testMissingCitingTableMeansNoCitation(): void {
		$this->schemas(labelsProperty: ['type' => 'array', 'referenceSchema' => 'label', 'referenceKey' => 'code', 'onDelete' => 'RESTRICT']);
		$this->db->method('prepare')->willThrowException(new RuntimeException('no such table'));
		$this->db->method('tableExists')->willReturn(false);

		self::assertTrue($this->service->canDelete($this->label(code: 'A1'))->deletable);
	}//end testMissingCitingTableMeansNoCitation()

	/**
	 * A citing schema outside any register cannot be checked, so the delete is refused.
	 *
	 * @return void
	 */
	public function testCitingSchemaWithoutRegisterFailsClosed(): void {
		$this->schemas(labelsProperty: ['type' => 'array', 'referenceSchema' => 'label', 'referenceKey' => 'code', 'onDelete' => 'RESTRICT'], withRegister: false);

		$analysis = $this->service->canDelete($this->label(code: 'A1'));

		self::assertSame('unverifiable', $analysis->blockers[0]['reason']);
	}//end testCitingSchemaWithoutRegisterFailsClosed()

	/**
	 * A row without a value for the key cannot be cited by it.
	 *
	 * @return void
	 */
	public function testRowWithoutKeyIsDeletable(): void {
		$this->schemas(labelsProperty: ['type' => 'array', 'referenceSchema' => 'label', 'referenceKey' => 'code', 'onDelete' => 'RESTRICT']);
		$this->db->expects(self::never())->method('prepare');

		self::assertTrue($this->service->canDelete($this->label(code: ''))->deletable);
	}//end testRowWithoutKeyIsDeletable()

	/**
	 * A key of only spaces cites nothing, so nothing is asked of the citing table.
	 *
	 * @return void
	 */
	public function testBlankKeyIsDeletable(): void {
		$this->schemas(labelsProperty: ['type' => 'array', 'referenceSchema' => 'label', 'referenceKey' => 'code', 'onDelete' => 'RESTRICT']);
		$this->db->expects(self::never())->method('prepare');

		self::assertTrue($this->service->canDelete($this->label(code: '   '))->deletable);
	}//end testBlankKeyIsDeletable()

	/**
	 * A key reference with an action other than RESTRICT is not indexed at all.
	 *
	 * @return void
	 */
	public function testKeyReferenceOnlyRestricts(): void {
		$this->schemas(labelsProperty: ['type' => 'array', 'referenceSchema' => 'label', 'referenceKey' => 'code', 'onDelete' => 'CASCADE']);

		self::assertFalse($this->service->hasIncomingOnDeleteReferences('1'));
	}//end testKeyReferenceOnlyRestricts()

	/**
	 * On MySQL and MariaDB a key reference is searched by comparing the column, never a quoted string.
	 *
	 * A double-quoted identifier is a string literal there (no ANSI_QUOTES): `"code" = ?` is
	 * `'code' = ?`, false for every row, so the delete went through. The identifier is
	 * quoted by the platform (backticks), the column is the one the schema's table was
	 * built with, and the table carries the instance's prefix.
	 *
	 * @return void
	 */
	public function testAScalarKeyIsComparedAsAColumnOnMySql(): void {
		$this->schemas(labelsProperty: ['type' => 'string', 'referenceSchema' => 'label', 'referenceKey' => 'code', 'onDelete' => 'RESTRICT']);
		$params = [];
		$this->citingRows(rows: [['_uuid' => 'note-1', '_register' => '7', '_schema' => '2', '_deleted' => null, '_prop' => 'A1']], params: $params);

		$analysis = $this->service->canDelete($this->label(code: 'A1'));

		self::assertFalse($analysis->deletable);
		self::assertStringContainsString('`labels_1` = ?', $this->sql);
		self::assertStringNotContainsString('"', $this->sql, 'No double-quoted identifier: MySQL reads it as a string.');
		self::assertStringContainsString('FROM `oc_openregister_table_7_2`', $this->sql);
		self::assertStringNotContainsString('``', $this->sql, 'The table must not be quoted twice: that names a table that does not exist and the lookup answers "no referrers".');
		self::assertSame(['A1'], $params);
	}//end testAScalarKeyIsComparedAsAColumnOnMySql()

	/**
	 * On PostgreSQL the same query quotes with double quotes, the platform's own way.
	 *
	 * @return void
	 */
	public function testAScalarKeyIsComparedAsAColumnOnPostgres(): void {
		$this->reported = new PostgreSQLPlatform();
		$this->schemas(labelsProperty: ['type' => 'string', 'referenceSchema' => 'label', 'referenceKey' => 'code', 'onDelete' => 'RESTRICT']);
		$params = [];
		$this->citingRows(rows: [], params: $params);

		self::assertTrue($this->service->canDelete($this->label(code: 'A1'))->deletable);
		self::assertStringContainsString('"labels_1" = ?', $this->sql);
		self::assertStringContainsString('FROM "oc_openregister_table_7_2"', $this->sql);
	}//end testAScalarKeyIsComparedAsAColumnOnPostgres()

	/**
	 * A property the citing table has no column for cannot be checked, so the delete is refused.
	 *
	 * @return void
	 */
	public function testAPropertyWithoutAColumnFailsClosed(): void {
		$this->schemas(labelsProperty: ['type' => 'array', 'referenceSchema' => 'label', 'referenceKey' => 'code', 'onDelete' => 'RESTRICT'], columns: []);
		$this->db->expects(self::never())->method('prepare');
		$this->db->method('tableExists')->willReturn(true);

		self::assertSame('unverifiable', $this->service->canDelete($this->label(code: 'A1'))->blockers[0]['reason']);
	}//end testAPropertyWithoutAColumnFailsClosed()

	/**
	 * A relation's own `$ref` goes first, then the one on its items, then `referenceSchema`.
	 *
	 * @return void
	 */
	public function testTheTargetOfARelationIsReadInOrder(): void {
		$read = new \ReflectionMethod(ReferentialIntegrityService::class, 'extractTargetRef');
		$service = (new \ReflectionClass(ReferentialIntegrityService::class))->newInstanceWithoutConstructor();

		$all = ['$ref' => 'own', 'referenceSchema' => 'key', 'items' => ['$ref' => 'items', 'referenceSchema' => 'itemKey']];
		self::assertSame('own', $read->invoke($service, $all));
		self::assertSame('items', $read->invoke($service, array_diff_key($all, ['$ref' => true])));

		$noRef = ['referenceSchema' => 'key', 'items' => ['referenceSchema' => 'itemKey']];
		self::assertSame('key', $read->invoke($service, $noRef));
		self::assertSame('itemKey', $read->invoke($service, ['items' => ['referenceSchema' => 'itemKey']]));
		self::assertNull($read->invoke($service, ['items' => 'string']));
	}

	/**
	 * A citing table without the `_status` column is read again without the draft condition.
	 *
	 * @return void
	 */
	public function testATableWithoutStatusIsReadWithoutTheDraftCondition(): void {
		$this->schemas(labelsProperty: ['type' => 'string', 'referenceSchema' => 'label', 'referenceKey' => 'code', 'onDelete' => 'RESTRICT']);
		$statement = $this->createMock(IPreparedStatement::class);
		$params = [];
		$statement->expects(self::once())->method('execute')->willReturnCallback(
			function (?array $bound = null) use (&$params) {
				$params = (array)$bound;
				return $this->createMock(\OCP\DB\IResult::class);
			}
		);
		$statement->expects(self::once())->method('fetchAll')->willReturn([['_uuid' => 'note-9', '_register' => '7', '_schema' => '2', '_deleted' => null, '_prop' => 'A1']]);
		$sqls = [];
		$this->db->method('prepare')->willReturnCallback(
			function (string $sql) use ($statement, &$sqls) {
				$sqls[] = $sql;
				if (str_contains($sql, '_status') === true) {
					throw new RuntimeException('column _status does not exist');
				}

				return $statement;
			}
		);

		$analysis = $this->service->canDelete($this->label(code: 'A1'));

		self::assertFalse($analysis->deletable);
		self::assertSame('note-9', $analysis->blockers[0]['objectUuid']);
		self::assertSame(['A1'], $params);
		self::assertCount(2, $sqls);
		self::assertStringNotContainsString('_status', $sqls[1]);
	}//end testATableWithoutStatusIsReadWithoutTheDraftCondition()

	/**
	 * Rows without any update stamp have no newest stamp.
	 *
	 * @return void
	 */
	public function testNoStampsMeansNoNewestStamp(): void {
		$newest = new \ReflectionMethod(ReferentialIntegrityService::class, 'newestStamp');

		self::assertNull($newest->invoke(null, []));
		self::assertNull($newest->invoke(null, [['id' => 1, 'updated' => null], ['id' => 2, 'updated' => '']]));
		self::assertFalse($newest->invoke(null, [['updated' => 'not a date']]));
		self::assertSame(strtotime('2026-01-02 03:04:05'), $newest->invoke(null, [['updated' => '2026-01-01 00:00:00'], ['updated' => '2026-01-02 03:04:05']]));
	}//end testNoStampsMeansNoNewestStamp()

	/**
	 * Schemas that cannot be loaded leave the detail cache empty and read no tables.
	 *
	 * @return void
	 */
	public function testUnloadableSchemasLeaveTheDetailCacheEmpty(): void {
		$this->schemaMapper->method('findAll')->willThrowException(new RuntimeException('db down'));
		$this->db->expects(self::never())->method('prepare');
		$register = new Register();
		$register->setId(7);
		$schema = new Schema();
		$schema->setId(2);

		$table = $this->service->cascadePropertyTable(['$ref' => 'label'], new \OCA\OpenRegister\Db\RegisterSchema(register: $register, schema: $schema));

		self::assertNull($table);
		$cache = new \ReflectionProperty(ReferentialIntegrityService::class, 'schemaCache');
		self::assertSame([], $cache->getValue($this->service));
	}//end testUnloadableSchemasLeaveTheDetailCacheEmpty()

	/**
	 * An object without a schema is cited by no relation.
	 *
	 * @return void
	 */
	public function testAnObjectWithoutSchemaIsCitedByNothing(): void {
		$this->setProperty(name: 'relationIndex', value: ['' => [['sourceSchemaId' => '2', 'property' => 'labels']]]);
		$citing = new \ReflectionMethod(ReferentialIntegrityService::class, 'relationsCiting');
		$object = new ObjectEntity();
		$object->setUuid('orphan');

		self::assertSame([], $citing->invoke($this->service, $object));

		$object->setSchema('');
		self::assertCount(1, $citing->invoke($this->service, $object));
	}//end testAnObjectWithoutSchemaIsCitedByNothing()
}//end class
