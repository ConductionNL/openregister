<?php

/**
 * MagicMapper::appendRelation(): the inverse relation write still announces the object's update.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db\MagicMapper
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\MagicMapper\MagicMapperIdentity;
use OCA\OpenRegister\Db\MagicMapper\MagicMapperLookups;
use OCA\OpenRegister\Db\MagicMapper\MagicMapperRuntime;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\RegisterSchema;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Event\ObjectUpdatedEvent;
use OCA\OpenRegister\Service\ConditionMatcher;
use OCA\OpenRegister\Service\DateTimeNormalizer;
use OCA\OpenRegister\Service\DateTimeNormalizerInterface;
use OCA\OpenRegister\Service\Object\SchemaTypeConverter;
use OCA\OpenRegister\Service\Object\SchemaTypeConverterInterface;
use OCA\OpenRegister\Service\SystemOperationContext;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IAppConfig;
use OCP\IConfig;
use OCP\IDBConnection;
use OCP\IGroupManager;
use OCP\IUserManager;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * @spec openspec/specs/object-lifecycle/spec.md
 */
#[CoversClass(\OCA\OpenRegister\Db\MagicMapper::class)]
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
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicMapperIdentity::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicMapperLookups::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicMapperRuntime::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicRbacSettings::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicRbacSupport::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicTableSql::class)]
#[UsesClass(\OCA\OpenRegister\Db\RegisterSchema::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaCatalog::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Event\AbstractObjectEntityEvent::class)]
#[UsesClass(\OCA\OpenRegister\Event\ObjectUpdatedEvent::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\ObjectEventGate::class)]
#[UsesClass(\OCA\OpenRegister\Service\Query\PropertyReadGuard::class)]
#[UsesClass(\OCA\OpenRegister\Service\Query\RelatedRowAccess::class)]
#[UsesClass(\OCA\OpenRegister\Service\Query\RelatedRowLookups::class)]
#[UsesClass(\OCA\OpenRegister\Service\Query\RelatedRowQueryApplier::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\RuleColumns::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\StoredRuleBlocks::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\UnknownRuleKeyFindings::class)]
#[UsesClass(\OCA\OpenRegister\Service\Search\SearchGrammar::class)]
#[UsesClass(\OCA\OpenRegister\Service\SystemOperationContext::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\EmptyTables::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\RbacResolvers::class)]
#[UsesClass(\OCA\OpenRegister\Service\AnonymousEvaluationContext::class)]
#[UsesClass(\OCA\OpenRegister\Service\Search\TextSearchConfiguration::class)]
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
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicUpsertLog::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\MagicMapper\OrganisationBoundaryRules::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\MagicMapper\StatisticsEntityCache::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Kernel\Contracts\Objects\QuietWrites::class)]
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
class MagicMapperAppendRelationEventTest extends TestCase {

	private const UUID = '11111111-2222-3333-4444-555555555555';

	private const SAVED = '99999999-8888-7777-6666-555555555555';

	private const OTHER = 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee';

	/**
	 * Events in the order they were dispatched.
	 *
	 * @var list<object>
	 */
	private array $dispatched = [];

	/**
	 * Arguments of every find() call.
	 *
	 * @var list<array<int, mixed>>
	 */
	private array $finds = [];

	/**
	 * The mapper with the column write and the read stubbed.
	 *
	 * @param int                     $rows The rows the column write reports.
	 * @param ObjectEntity|\Throwable $read        What find() answers.
	 * @param bool                    $tableExists Whether the register and schema have a table.
	 *
	 * @return MagicMapper&MockObject
	 */
	private function mapper(int $rows, ObjectEntity|\Throwable $read, bool $tableExists = true): MagicMapper&MockObject {
		$this->dispatched = [];
		$this->finds      = [];
		$events = $this->createMock(IEventDispatcher::class);
		$events->method('dispatchTyped')->willReturnCallback(
			function (object $event): void {
				$this->dispatched[] = $event;
			}
		);

		$services = [
			DateTimeNormalizerInterface::class => $this->createMock(DateTimeNormalizer::class),
			ConditionMatcher::class => $this->createMock(ConditionMatcher::class),
			SchemaTypeConverterInterface::class => $this->createMock(SchemaTypeConverter::class),
		];
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(static fn (string $id): ?object => ($services[$id] ?? null));

		$mapper = $this->getMockBuilder(MagicMapper::class)
			->setConstructorArgs(
				[
					$this->createMock(IDBConnection::class),
					new MagicMapperLookups($this->createMock(SchemaMapper::class), $this->createMock(RegisterMapper::class), $container),
					new MagicMapperIdentity(
						$this->createMock(IUserSession::class),
						$this->createMock(IGroupManager::class),
						$this->createMock(IUserManager::class)
					),
					new MagicMapperRuntime(
						$this->createMock(IConfig::class),
						$this->createMock(IAppConfig::class),
						$events,
						$this->createMock(LoggerInterface::class)
					),
				]
			)
			->onlyMethods(['existsTableForRegisterSchema', 'getTableNameForRegisterSchema', 'appendToRelationsColumn', 'find'])
			->getMock();
		$mapper->method('existsTableForRegisterSchema')->willReturn($tableExists);
		$mapper->method('getTableNameForRegisterSchema')->willReturn('openregister_table_3_7');
		$mapper->expects($tableExists === true ? $this->once() : $this->never())->method('appendToRelationsColumn')
			->with('openregister_table_3_7', self::UUID, self::SAVED)
			->willReturn($rows);
		$mapper->method('find')->willReturnCallback(
			function (...$args) use ($read): ObjectEntity {
				$this->finds[] = $args;
				if ($read instanceof \Throwable) {
					throw $read;
				}

				return $read;
			}
		);

		return $mapper;
	}//end mapper()

	/**
	 * The register and schema of the related object.
	 *
	 * @return RegisterSchema
	 */
	private function table(): RegisterSchema {
		$register = new Register();
		$register->setId(3);
		$schema = new Schema();
		$schema->setId(7);
		return new RegisterSchema(register: $register, schema: $schema);
	}//end table()

	/**
	 * The related object as read back after the write.
	 *
	 * @return ObjectEntity
	 */
	private function stored(): ObjectEntity {
		$entity = new ObjectEntity();
		$entity->setUuid(self::UUID);
		$entity->setObject(['title' => 'Related']);
		$entity->setRelations(['owner' => self::OTHER, 0 => self::SAVED]);
		return $entity;
	}//end stored()

	/**
	 * A changed column dispatches ObjectUpdatedEvent: new holds the UUID, old does not.
	 *
	 * @return void
	 */
	public function testAChangedColumnDispatchesTheUpdateEvent(): void {
		$mapper = $this->mapper(rows: 1, read: $this->stored());

		$this->assertSame(1, $mapper->appendRelation(table: $this->table(), uuid: self::UUID, relatedUuid: self::SAVED));

		$this->assertCount(1, $this->dispatched);
		$event = $this->dispatched[0];
		$this->assertInstanceOf(ObjectUpdatedEvent::class, $event);
		$this->assertSame(['owner' => self::OTHER, 0 => self::SAVED], $event->getNewObject()->getRelations());
		$this->assertSame(['owner' => self::OTHER], $event->getOldObject()->getRelations());
		$this->assertSame('Related', $event->getOldObject()->getObject()['title']);
		$this->assertCount(1, $this->finds);
		$this->assertSame(self::UUID, $this->finds[0]['identifier'] ?? $this->finds[0][0]);
		$this->assertFalse($this->finds[0]['_rbac'] ?? $this->finds[0][4]);
		$this->assertFalse($this->finds[0]['_multitenancy'] ?? $this->finds[0][5]);
	}//end testAChangedColumnDispatchesTheUpdateEvent()

	/**
	 * Nothing written (already related, missing or deleted): no read and no event.
	 *
	 * @return void
	 */
	public function testAnUnchangedColumnDispatchesNothing(): void {
		$mapper = $this->mapper(rows: 0, read: $this->stored());

		$this->assertSame(0, $mapper->appendRelation(table: $this->table(), uuid: self::UUID, relatedUuid: self::SAVED));

		$this->assertSame([], $this->dispatched);
		$this->assertSame([], $this->finds);
	}//end testAnUnchangedColumnDispatchesNothing()

	/**
	 * Inside a system operation the event is withheld, as for every lifecycle event.
	 *
	 * @return void
	 */
	public function testASystemOperationWithholdsTheEvent(): void {
		$mapper = $this->mapper(rows: 1, read: $this->stored());

		$rows = (new SystemOperationContext())->run(
			fn (): int => $mapper->appendRelation(table: $this->table(), uuid: self::UUID, relatedUuid: self::SAVED)
		);

		$this->assertSame(1, $rows);
		$this->assertSame([], $this->dispatched);
	}//end testASystemOperationWithholdsTheEvent()

	/**
	 * A failed read-back keeps the written row and dispatches nothing.
	 *
	 * @return void
	 */
	public function testAFailedReadBackKeepsTheWrite(): void {
		$mapper = $this->mapper(rows: 1, read: new RuntimeException('gone'));

		$this->assertSame(1, $mapper->appendRelation(table: $this->table(), uuid: self::UUID, relatedUuid: self::SAVED));

		$this->assertSame([], $this->dispatched);
	}//end testAFailedReadBackKeepsTheWrite()

	/**
	 * A register and schema without a table: no statement is sent, so a PostgreSQL
	 * transaction the save runs in is not aborted by a missing relation.
	 *
	 * @return void
	 */
	public function testATargetWithoutATableSendsNothing(): void {
		$mapper = $this->mapper(rows: 1, read: $this->stored(), tableExists: false);

		$this->assertSame(0, $mapper->appendRelation(table: $this->table(), uuid: self::UUID, relatedUuid: self::SAVED));

		$this->assertSame([], $this->dispatched);
		$this->assertSame([], $this->finds);
	}//end testATargetWithoutATableSendsNothing()
}//end class
