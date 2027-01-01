<?php

/**
 * An update whose caller already read the live row writes it without reading it again.
 *
 * @category  Test
 * @package   OCA\OpenRegister\Tests\Unit\Db\MagicMapper
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\MagicMapper\MagicMapperIdentity;
use OCA\OpenRegister\Db\MagicMapper\MagicMapperLookups;
use OCA\OpenRegister\Db\MagicMapper\MagicMapperRuntime;
use OCA\OpenRegister\Db\EmptyPropertyClaim;
use OCA\OpenRegister\Db\MagicMapper\MagicRowWrite;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\RegisterSchema;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Tests\Unit\Db\RecordingQueryBuilderTrait;
use OCP\DB\IPreparedStatement;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IAppConfig;
use OCP\IConfig;
use OCP\IDBConnection;
use OCP\IGroupManager;
use OCP\IUserManager;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

#[CoversClass(\OCA\OpenRegister\Db\MagicMapper::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicFlaggedEncryption::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicRowMetadata::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicSharePrincipals::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicDroppedProperties::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicPropertyColumns::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicPropertyDate::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicUnprocessedUploads::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicColumnSql::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicPgTrgmProbe::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicUnaccentProbe::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\SearchFolding::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicTableCreator::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicTableIndexer::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicBulkHandler::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicFacetHandler::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicMetadataColumnHealer::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicOrganizationHandler::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicRbacHandler::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicSearchHandler::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicStatisticsHandler::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicTableHandler::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicMetadataColumn::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicRowWrite::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Exception\ObjectExistsException::class)]
#[UsesClass(\OCA\OpenRegister\Service\Query\PropertyReadGuard::class)]
#[UsesClass(\OCA\OpenRegister\Service\Query\RelatedRowAccess::class)]
#[UsesClass(\OCA\OpenRegister\Service\Query\RelatedRowQueryApplier::class)]
#[UsesClass(\OCA\OpenRegister\Db\EmptyPropertyClaim::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicNumberColumn::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicNumberColumnSizes::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\DraftStatusPolicy::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicMapperIdentity::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicMapperLookups::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicMapperRuntime::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicRbacSettings::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicRbacSupport::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicTableSql::class)]
#[UsesClass(\OCA\OpenRegister\Db\RegisterSchema::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaCatalog::class)]
#[UsesClass(\OCA\OpenRegister\Service\Query\RelatedRowLookups::class)]
#[UsesClass(\OCA\OpenRegister\Service\Search\SearchGrammar::class)]
#[UsesClass(\OCA\OpenRegister\Db\CatalogueScope::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\EmptyTables::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\RbacResolvers::class)]
#[UsesClass(\OCA\OpenRegister\Service\Search\TextSearchConfiguration::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicNotSuppliedColumn::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\SqliteCatalogue::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\NotSuppliedHandler::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicCatalogueCache::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicBulkPropertyColumns::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicBulkRowPreparer::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicBulkTableColumns::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicExpiredRowPurge::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicMetadataColumnCache::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicPacketSizing::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicRowHydrator::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicSearchAccess::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicSearchColumns::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicSearchCore::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicSearchSettings::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicTableCatalogQuery::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicTombstoneReuse::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicUpsertLog::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\MagicMapper\OrganisationBoundaryRules::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\MagicMapper\StatisticsEntityCache::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\Schema\SchemaPropertyFlags::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Object\OwnIdProperty::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Query\RelatedRowExistsClause::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Query\RelatedRowFilterApplication::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Query\RelatedRowFilterReading::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Query\RelatedRowNames::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Query\RelatedRowParts::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Query\RelatedRowReadRefusal::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Query\RelatedRowReferenceFollowing::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Query\RelatedRowReferenceJoins::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Query\RelatedRowSqlParts::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Query\RelatedRowSubqueries::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicObjectChange::class)]
class MagicMapperHeldRowUpdateTest extends TestCase {
	use RecordingQueryBuilderTrait;

	private const UUID = '0b6a4f8e-2c1d-4e5f-9a7b-3c2d1e0f9a8b';

	/**
	 * How many times the save looked the row up by uuid.
	 *
	 * @var integer
	 */
	private int $finds = 0;

	protected function tearDown(): void {
		EmptyPropertyClaim::consume(uuid: self::UUID);
		\OCA\OpenRegister\Service\Object\DraftStatusPolicy::resetPromotions();
		parent::tearDown();
	}//end tearDown()

	public function testAHeldLiveRowIsUpdatedWithoutAFind(): void {
		$mapper = $this->makeMapper();
		$write  = $this->write(storedLiveUuid: self::UUID);

		$this->assertSame(self::UUID, $this->save(mapper: $mapper, write: $write));
		$this->assertSame(0, $this->finds);
		$this->assertSame('update', $mapper->getLastWriteAction());
		$this->assertCount(1, $this->statements());
		$this->assertTrue($this->logged(needle: 'isNull(_deleted)'), 'The update matches a live row only.');
	}//end testAHeldLiveRowIsUpdatedWithoutAFind()

	public function testARowGoneSinceTheReadFallsBackToTheFind(): void {
		$this->affectedRows = 0;
		$mapper = $this->makeMapper();

		$this->save(mapper: $mapper, write: $this->write(storedLiveUuid: self::UUID));

		$this->assertSame(1, $this->finds);
		$this->assertCount(2, $this->statements(), 'The held update, then the update after the find.');
	}//end testARowGoneSinceTheReadFallsBackToTheFind()

	public function testAWriteWithoutAHeldRowFindsItFirst(): void {
		$mapper = $this->makeMapper();

		$this->save(mapper: $mapper, write: $this->write(storedLiveUuid: ''));

		$this->assertSame(1, $this->finds);
		$this->assertFalse($this->logged(needle: 'isNull(_deleted)'));
	}//end testAWriteWithoutAHeldRowFindsItFirst()

	public function testAHeldRowOfAnotherUuidIsNotTrusted(): void {
		$mapper = $this->makeMapper();

		$this->save(mapper: $mapper, write: $this->write(storedLiveUuid: '11111111-2222-4333-8444-555555555555'));

		$this->assertSame(1, $this->finds);
	}//end testAHeldRowOfAnotherUuidIsNotTrusted()

	public function testAClaimOnAnEmptyPropertyKeepsTheFind(): void {
		EmptyPropertyClaim::hold(uuid: self::UUID, property: 'assignee');
		$mapper = $this->makeMapper();

		$this->save(mapper: $mapper, write: $this->write(storedLiveUuid: self::UUID));

		$this->assertSame(1, $this->finds);
		$this->assertFalse(EmptyPropertyClaim::isHeld(uuid: self::UUID), 'The update after the find consumed the claim.');
	}//end testAClaimOnAnEmptyPropertyKeepsTheFind()

	public function testAWriteThatLeavesDraftKeepsTheFindAndItsStatusGuard(): void {
		$this->markLeavingDraft();
		$mapper = $this->makeMapper();

		$this->save(mapper: $mapper, write: $this->write(storedLiveUuid: self::UUID));

		$this->assertSame(1, $this->finds);
		$this->assertFalse($this->logged(needle: 'isNull(_deleted)'), 'The held-row shortcut is not taken.');
		$this->assertTrue($this->logged(needle: 'eq(_status'), 'The update only changes a row that is still a draft.');
		$this->assertFalse(\OCA\OpenRegister\Service\Object\DraftStatusPolicy::isLeaving(uuid: self::UUID), 'The update after the find consumed the promotion.');
	}//end testAWriteThatLeavesDraftKeepsTheFindAndItsStatusGuard()

	public function testAnIdentifierClaimKeepsTheFindAndItsRefusal(): void {
		$mapper = $this->makeMapper();
		$write  = $this->write(storedLiveUuid: self::UUID);
		$write->failIfExists = true;

		try {
			$this->save(mapper: $mapper, write: $write);
			$this->fail('A claim on a taken identifier is refused.');
		} catch (\OCA\OpenRegister\Exception\ObjectExistsException) {
			$this->assertGreaterThanOrEqual(1, $this->finds);
			$this->assertCount(0, $this->statements());
		}
	}//end testAnIdentifierClaimKeepsTheFindAndItsRefusal()

	public function testTheStoredObjectStandsForTheRowOnlyWhenLiveAndInThisTable(): void {
		$mapper = $this->makeMapper();
		$table  = $this->table();
		$entity = $this->entity();

		$this->assertSame(self::UUID, $this->liveStoredUuid(mapper: $mapper, table: $table, entity: $entity, stored: $this->entity()));
		$this->assertSame('', $this->liveStoredUuid(mapper: $mapper, table: $table, entity: $entity, stored: null));

		$deleted = $this->entity();
		$deleted->setDeleted(['deletedBy' => 'alice']);
		$this->assertSame('', $this->liveStoredUuid(mapper: $mapper, table: $table, entity: $entity, stored: $deleted));

		$elsewhere = $this->entity();
		$elsewhere->setSchema('3');
		$this->assertSame('', $this->liveStoredUuid(mapper: $mapper, table: $table, entity: $entity, stored: $elsewhere));

		$otherRegister = $this->entity();
		$otherRegister->setRegister('9');
		$this->assertSame('', $this->liveStoredUuid(mapper: $mapper, table: $table, entity: $entity, stored: $otherRegister));

		$other = $this->entity();
		$other->setUuid('11111111-2222-4333-8444-555555555555');
		$this->assertSame('', $this->liveStoredUuid(mapper: $mapper, table: $table, entity: $entity, stored: $other));
	}//end testTheStoredObjectStandsForTheRowOnlyWhenLiveAndInThisTable()

	public function testThePeeksDoNotForget(): void {
		$this->assertFalse(EmptyPropertyClaim::isHeld(uuid: self::UUID));
		EmptyPropertyClaim::hold(uuid: self::UUID, property: 'assignee');
		$this->assertTrue(EmptyPropertyClaim::isHeld(uuid: self::UUID));
		$this->assertTrue(EmptyPropertyClaim::isHeld(uuid: self::UUID));
		$this->assertSame('assignee', EmptyPropertyClaim::consume(uuid: self::UUID));
		$this->assertFalse(EmptyPropertyClaim::isHeld(uuid: self::UUID));

		$this->assertFalse(\OCA\OpenRegister\Service\Object\DraftStatusPolicy::isLeaving(uuid: self::UUID));
		$this->markLeavingDraft();
		$this->assertTrue(\OCA\OpenRegister\Service\Object\DraftStatusPolicy::isLeaving(uuid: self::UUID));
		$this->assertTrue(\OCA\OpenRegister\Service\Object\DraftStatusPolicy::isLeaving(uuid: self::UUID));
		$this->assertTrue(\OCA\OpenRegister\Service\Object\DraftStatusPolicy::consumeLeaving(uuid: self::UUID));
		$this->assertFalse(\OCA\OpenRegister\Service\Object\DraftStatusPolicy::isLeaving(uuid: self::UUID));
	}//end testThePeeksDoNotForget()

	/**
	 * Mark the object's next write as the one that leaves draft, as a granted promotion does.
	 *
	 * @return void
	 */
	private function markLeavingDraft(): void {
		$leaving = new \ReflectionProperty(\OCA\OpenRegister\Service\Object\DraftStatusPolicy::class, 'leaving');
		$leaving->setValue(null, [self::UUID => true]);
	}//end markLeavingDraft()

	private function table(): RegisterSchema {
		$register = new Register();
		$register->setId(1);
		$schema = new Schema();
		$schema->setId(2);
		$schema->setProperties(['title' => ['type' => 'string']]);
		return new RegisterSchema(register: $register, schema: $schema);
	}//end table()

	private function entity(): ObjectEntity {
		$entity = new ObjectEntity();
		$entity->setUuid(self::UUID);
		$entity->setRegister('1');
		$entity->setSchema('2');
		return $entity;
	}//end entity()

	private function write(string $storedLiveUuid): MagicRowWrite {
		$table = $this->table();
		$write = new MagicRowWrite(
			objectData: ['title' => 'A', '@self' => ['id' => self::UUID]],
			register: $table->register,
			schema: $table->schema,
			tableName: 'openregister_table_1_2'
		);
		$write->storedLiveUuid = $storedLiveUuid;
		return $write;
	}//end write()

	private function save(MagicMapper $mapper, MagicRowWrite $write): string {
		$method = new \ReflectionMethod(MagicMapper::class, 'saveObjectToRegisterSchemaTable');
		return $method->invoke($mapper, $write);
	}//end save()

	private function liveStoredUuid(MagicMapper $mapper, RegisterSchema $table, ObjectEntity $entity, ?ObjectEntity $stored): string {
		$method = new \ReflectionMethod(MagicMapper::class, 'liveStoredUuid');
		return $method->invoke($mapper, $table, new \OCA\OpenRegister\Db\MagicMapper\MagicObjectChange(entity: $entity, oldEntity: $stored));
	}//end liveStoredUuid()

	private function statements(): array {
		return array_values(array_filter($this->queryLog, static fn (string $line): bool => str_ends_with($line, 'executeStatement()')));
	}//end statements()

	private function logged(string $needle): bool {
		foreach ($this->queryLog as $line) {
			if (str_contains($line, $needle) === true) {
				return true;
			}
		}

		return false;
	}//end logged()

	private function makeMapper(): MagicMapper {
		$db = $this->createStub(IDBConnection::class);
		$db->method('getDatabasePlatform')->willReturn(new PostgreSQLPlatform());
		$db->method('lastInsertId')->willReturn(41);
		$db->method('prepare')->willReturnCallback(fn (string $sql): IPreparedStatement => $this->statement());
		$db->method('getQueryBuilder')->willReturnCallback(fn (): IQueryBuilder => $this->recordingBuilder());

		$config = $this->createStub(IConfig::class);
		$config->method('getSystemValue')->willReturnCallback(
			static function (string $key, $default = null) {
				if ($key === 'dbtableprefix') {
					return 'oc_';
				}

				return $default;
			}
		);

		$mapper = $this->getMockBuilder(MagicMapper::class)
			->setConstructorArgs(
				[
					$db,
					new MagicMapperLookups($this->createMock(SchemaMapper::class), $this->createMock(RegisterMapper::class), $this->container()),
					new MagicMapperIdentity($this->createMock(IUserSession::class), $this->createMock(IGroupManager::class), $this->createMock(IUserManager::class)),
					new MagicMapperRuntime(
						$config,
						$this->createStub(IAppConfig::class),
						$this->createStub(IEventDispatcher::class),
						$this->createStub(LoggerInterface::class)
					),
				]
			)
			->onlyMethods(['findObjectInRegisterSchemaTable'])
			->getMock();

		$mapper->method('findObjectInRegisterSchemaTable')->willReturnCallback(
			function (string $uuid): array {
				$this->finds++;
				return ['_id' => 5, '_uuid' => $uuid, '_status' => 'active'];
			}
		);

		return $mapper;
	}//end makeMapper()

	private function statement(): IPreparedStatement {
		$statement = $this->createMock(IPreparedStatement::class);
		$statement->method('execute')->willReturnCallback(fn (): \OCP\DB\IResult => $this->servedResult([]));
		$statement->method('fetch')->willReturn(false);
		$statement->method('fetchAll')->willReturn([]);
		return $statement;
	}//end statement()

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
