<?php

/**
 * A client's end date moves, and its contact persons' destruction dates follow.
 *
 * Runs the real index, calculator and retention service over mocked mappers,
 * so the assertion is on the dates the job stores, not on which collaborator
 * it called.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\BackgroundJob
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/retention-management/spec.md#requirement-the-destruction-date-follows-its-source-date-under-every-method
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\BackgroundJob;

use OCA\OpenRegister\BackgroundJob\RelatedRetentionRecalculationJob;
use OCA\OpenRegister\BackgroundJob\Support\RelatedRetentionLookup;
use OCA\OpenRegister\BackgroundJob\Support\RelatedRetentionRules;
use OCA\OpenRegister\Db\AuditTrailMapper;
use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaCatalog;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Event\ObjectUpdatedEvent;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Listener\RelatedRetentionRecalculationListener;
use OCA\OpenRegister\Service\Archival\ArchiveActionDateCalculator;
use OCA\OpenRegister\Service\Archival\DependantRetentionIndex;
use OCA\OpenRegister\Service\Archival\RetentionRowScanner;
use OCA\OpenRegister\Service\Archival\SelectielijstResolver;
use OCA\OpenRegister\Service\RetentionRules;
use OCA\OpenRegister\Service\RetentionService;
use OCA\OpenRegister\Service\RetentionRuntime;
use OCA\OpenRegister\Service\RetentionStores;
use OCA\OpenRegister\Service\Settings\ObjectRetentionHandler;
use OCA\OpenRegister\Service\SystemOperationContext;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\IJobList;
use OCP\IAppConfig;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use OCA\OpenRegister\Service\Archival\SelectielijstStorage;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectWriterInterface;
use OCA\OpenRegister\Db\MagicMapper\RelationBatchLookup;
use OCA\OpenRegister\Kernel\Contracts\RegisterSchemaRef;

#[CoversClass(\OCA\OpenRegister\BackgroundJob\RelatedRetentionRecalculationJob::class)]
#[CoversClass(\OCA\OpenRegister\Listener\RelatedRetentionRecalculationListener::class)]
#[CoversClass(\OCA\OpenRegister\Service\Archival\DependantRetentionIndex::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Event\ObjectUpdatedEvent::class)]
#[UsesClass(\OCA\OpenRegister\Service\Archival\ActionDateFollower::class)]
#[UsesClass(\OCA\OpenRegister\Service\Archival\ArchiveActionDateCalculator::class)]
#[UsesClass(\OCA\OpenRegister\Service\Archival\SelectielijstResolver::class)]
#[UsesClass(\OCA\OpenRegister\Service\RetentionService::class)]
#[UsesClass(\OCA\OpenRegister\BackgroundJob\Support\RelatedRetentionLookup::class)]
#[UsesClass(\OCA\OpenRegister\BackgroundJob\Support\RelatedRetentionRules::class)]
#[UsesClass(\OCA\OpenRegister\BackgroundJob\Support\RetentionDependantPlace::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaCatalog::class)]
#[UsesClass(\OCA\OpenRegister\Service\Archival\ArchivalText::class)]
#[UsesClass(\OCA\OpenRegister\Service\Archival\DateSource::class)]
#[UsesClass(\OCA\OpenRegister\Service\Archival\RecordDating::class)]
#[UsesClass(\OCA\OpenRegister\Service\Archival\SelectielijstStorage::class)]
#[UsesClass(\OCA\OpenRegister\Service\RetentionRules::class)]
#[UsesClass(\OCA\OpenRegister\Service\RetentionStores::class)]
#[UsesClass(\OCA\OpenRegister\Service\SystemOperationContext::class)]
#[UsesClass(\OCA\OpenRegister\Service\AnonymousEvaluationContext::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\RelationBatchLookup::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\RegisterSchemaRef::class)]
class RelatedRetentionRecalculationJobTest extends TestCase {

	private const CLIENT = 'c1c1c1c1-0000-0000-0000-000000000001';

	private MagicMapper&MockObject $objectMapper;
	private SchemaMapper&MockObject $schemaMapper;
	private RegisterMapper&MockObject $registerMapper;
	private DependantRetentionIndex $index;
	private RelatedRetentionRecalculationJob $job;
	private Schema $clientSchema;
	private Schema $contactSchema;

	protected function setUp(): void {
		parent::setUp();

		$this->objectMapper = $this->createMock(MagicMapper::class);
		$this->schemaMapper = $this->createMock(SchemaMapper::class);
		$this->registerMapper = $this->createMock(RegisterMapper::class);
		$logger = $this->createMock(LoggerInterface::class);

		$this->clientSchema = new Schema();
		$this->clientSchema->setId(7);
		$this->clientSchema->setSlug('client');
		$this->clientSchema->setArchive([
			'enabled' => true,
			'afleidingswijze' => 'ander_datumkenmerk',
			'sourceDateProperty' => 'relationshipEndedAt',
			'defaultBewaartermijn' => 'P2Y',
		]);

		$this->contactSchema = new Schema();
		$this->contactSchema->setId(8);
		$this->contactSchema->setSlug('contact');
		$this->contactSchema->setProperties(['client' => ['type' => 'string', '$ref' => '#/components/schemas/client']]);
		$this->contactSchema->setArchive([
			'enabled' => true,
			'afleidingswijze' => 'gerelateerde_zaak',
			'sourceRelation' => 'client',
			'sourceRelationProperty' => 'relationshipEndedAt',
			'defaultBewaartermijn' => 'P2Y',
		]);

		$this->schemaMapper->method('findAll')->willReturn([$this->clientSchema, $this->contactSchema]);
		$this->schemaMapper->method('findAllWithArchiveKey')->willReturn([$this->contactSchema]);
		$this->schemaMapper->method('find')->willReturn($this->clientSchema);

		$calculator = new ArchiveActionDateCalculator($this->objectMapper, $logger);
		$this->index = new DependantRetentionIndex($this->schemaMapper, $calculator);

		$settings = $this->createMock(ObjectRetentionHandler::class);
		$retention = new RetentionService(
			new RetentionStores(objectMapper: $this->objectMapper, schemaMapper: $this->schemaMapper, registerMapper: $this->registerMapper, auditMapper: $this->createMock(AuditTrailMapper::class)),
			new RetentionRules(
				$settings,
				$this->createMock(RetentionRowScanner::class),
				$calculator,
				new SelectielijstResolver(new SelectielijstStorage(settings: $settings, catalog: new SchemaCatalog(registers: $this->registerMapper, schemas: $this->schemaMapper, tables: $this->objectMapper), writer: $this->createMock(ObjectWriterInterface::class)), $logger)
			),
			new RetentionRuntime($this->createMock(IUserSession::class), $logger)
		);

		$this->job = new RelatedRetentionRecalculationJob(
			new \OCA\OpenRegister\BackgroundJob\JobRuntime(time: $this->createMock(ITimeFactory::class), logger: $logger),
			new \OCA\OpenRegister\BackgroundJob\Support\RelatedRetentionInputs(lookup: new RelatedRetentionLookup(new SchemaCatalog($this->registerMapper, $this->schemaMapper, $this->objectMapper)), rules: new RelatedRetentionRules($this->index, $calculator, $retention, $this->systemScope()))
		);
	}//end setUp()

	/**
	 * An object port whose system scope is the real one.
	 *
	 * @return ObjectOperationsInterface The port.
	 */
	private function systemScope(): ObjectOperationsInterface {
		$objects = $this->createMock(ObjectOperationsInterface::class);
		$objects->method('runAsSystem')->willReturnCallback(
			static fn (callable $operation): mixed => (new SystemOperationContext())->run($operation)
		);
		return $objects;
	}//end systemScope()

	/**
	 * A contact person of the client, created before the client had an end date.
	 *
	 * @param string $uuid   The contact's uuid.
	 * @param string $client The client it points at.
	 *
	 * @return ObjectEntity The contact.
	 */
	private function contact(string $uuid, string $client): ObjectEntity {
		$contact = new ObjectEntity();
		$contact->setUuid($uuid);
		$contact->setSchema('8');
		$contact->setObject(['name' => $uuid, 'client' => $client]);
		$contact->setRetention(['archiefnominatie' => 'vernietigen', 'archiefstatus' => 'active', 'bewaartermijn' => 'P2Y']);
		$contact->setOwner('alice');

		return $contact;
	}//end contact()

	/**
	 * A row as the relation lookup returns it: name, register, schema and data only.
	 *
	 * @param ObjectEntity $row The stored row.
	 *
	 * @return ObjectEntity The slim entity.
	 */
	private function slim(ObjectEntity $row): ObjectEntity {
		$slim = new ObjectEntity();
		$slim->setUuid($row->getUuid());
		$slim->setSchema($row->getSchema());
		$slim->setObject($row->getObject());

		return $slim;
	}//end slim()

	/**
	 * @spec openspec/specs/retention-management/spec.md#requirement-the-destruction-date-follows-its-source-date-under-every-method
	 */
	public function testAClientsEndDateRecalculatesItsTwoContactPersons(): void {
		$client = new ObjectEntity();
		$client->setUuid(self::CLIENT);
		$client->setSchema('7');
		$client->setObject(['name' => 'Bakkerij Jansen', 'relationshipEndedAt' => '2026-10-01']);

		$register = new Register();
		$register->setId(3);
		$this->registerMapper->method('getAllRegisterIdsWithSchema')->with(8)->willReturn([3]);
		$this->registerMapper->method('find')->willReturn($register);

		$first = $this->contact(uuid: 'k1', client: self::CLIENT);
		$second = $this->contact(uuid: 'k2', client: self::CLIENT);
		// Found through the relation index, but its derivation reference is
		// another client: it must be left alone.
		$other = $this->contact(uuid: 'k3', client: 'another-client');
		$rows = [self::CLIENT => $client, 'k1' => $first, 'k2' => $second, 'k3' => $other];
		$this->objectMapper->method('find')->willReturnCallback(
			static fn (string $identifier): ObjectEntity => $rows[$identifier]
		);
		// The calculator follows the relation through the reader port.
		$this->objectMapper->method('findOne')->willReturnCallback(
			static fn (string $identifier): ObjectEntity => $rows[$identifier]
		);
		$this->objectMapper->method('findByRelationBatchIn')
			->with(new RegisterSchemaRef(register: 3, schema: 8), new RelationBatchLookup(uuids: [self::CLIENT], fieldName: 'client', additionalFieldNames: ['client']))
			->willReturn([$this->slim(row: $first), $this->slim(row: $second), $this->slim(row: $other)]);

		$stored = [];
		$this->objectMapper->expects($this->exactly(2))
			->method('update')
			->willReturnCallback(
				static function (ObjectEntity $entity) use (&$stored): ObjectEntity {
					$stored[$entity->getUuid()] = [$entity->getRetention()['archiefactiedatum'], $entity->getOwner()];
					return $entity;
				}
			);

		$changed = $this->job->recalculateDependantsOf(uuid: self::CLIENT);

		$this->assertSame(2, $changed);
		$this->assertSame(['k1' => ['2028-10-01', 'alice'], 'k2' => ['2028-10-01', 'alice']], $stored);
		$this->assertArrayNotHasKey('archiefactiedatum', $other->getRetention());
	}//end testAClientsEndDateRecalculatesItsTwoContactPersons()

	/**
	 * The lookup and the store run as the system, and the scope ends with the job.
	 *
	 * A web or AJAX cron request has no user and is not a trusted caller, so
	 * without the scope the relation lookup kept only rows without an
	 * organisation (seen live on Nextcloud 34: the contact kept its old date).
	 *
	 * @return void
	 *
	 * @spec openspec/specs/retention-management/spec.md#requirement-the-destruction-date-follows-its-source-date-under-every-method
	 */
	public function testTheDependantsAreReadAndStoredAsTheSystem(): void {
		$client = new ObjectEntity();
		$client->setUuid(self::CLIENT);
		$client->setSchema('7');
		$client->setObject(['name' => 'Bakkerij Jansen', 'relationshipEndedAt' => '2026-10-01']);

		$register = new Register();
		$register->setId(3);
		$this->registerMapper->method('getAllRegisterIdsWithSchema')->with(8)->willReturn([3]);
		$this->registerMapper->method('find')->willReturn($register);

		$contact = $this->contact(uuid: 'k1', client: self::CLIENT);
		$rows    = [self::CLIENT => $client, 'k1' => $contact];
		$this->objectMapper->method('find')->willReturnCallback(
			static fn (string $identifier): ObjectEntity => $rows[$identifier]
		);
		// The calculator follows the relation through the reader port.
		$this->objectMapper->method('findOne')->willReturnCallback(
			static fn (string $identifier): ObjectEntity => $rows[$identifier]
		);

		$scopes = [];
		$this->objectMapper->method('findByRelationBatchIn')->willReturnCallback(
			function () use (&$scopes, $contact): array {
				$scopes['lookup'] = (new SystemOperationContext())->isActive();
				return [$this->slim(row: $contact)];
			}
		);
		$this->objectMapper->method('update')->willReturnCallback(
			static function (ObjectEntity $entity) use (&$scopes): ObjectEntity {
				$scopes['store'] = (new SystemOperationContext())->isActive();
				return $entity;
			}
		);

		$this->assertFalse((new SystemOperationContext())->isActive());
		$this->assertSame(1, $this->job->recalculateDependantsOf(uuid: self::CLIENT));
		$this->assertSame(['lookup' => true, 'store' => true], $scopes);
		$this->assertFalse((new SystemOperationContext())->isActive());
	}//end testTheDependantsAreReadAndStoredAsTheSystem()

	/**
	 * A dependant that cannot be stored is logged and skipped; the others still follow.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/retention-management/spec.md#requirement-the-destruction-date-follows-its-source-date-under-every-method
	 */
	public function testADependantThatFailsToStoreIsSkippedAndTheRestFollow(): void {
		$client = new ObjectEntity();
		$client->setUuid(self::CLIENT);
		$client->setSchema('7');
		$client->setObject(['name' => 'Bakkerij Jansen', 'relationshipEndedAt' => '2026-10-01']);

		$register = new Register();
		$register->setId(3);
		$this->registerMapper->method('getAllRegisterIdsWithSchema')->with(8)->willReturn([3]);
		$this->registerMapper->method('find')->willReturn($register);

		$first = $this->contact(uuid: 'k1', client: self::CLIENT);
		$second = $this->contact(uuid: 'k2', client: self::CLIENT);
		$rows = [self::CLIENT => $client, 'k1' => $first, 'k2' => $second];
		$this->objectMapper->method('find')->willReturnCallback(
			static fn (string $identifier): ObjectEntity => $rows[$identifier]
		);
		// The calculator follows the relation through the reader port.
		$this->objectMapper->method('findOne')->willReturnCallback(
			static fn (string $identifier): ObjectEntity => $rows[$identifier]
		);
		$this->objectMapper->method('findByRelationBatchIn')
			->willReturn([$this->slim(row: $first), $this->slim(row: $second)]);

		$stored = [];
		$this->objectMapper->expects($this->exactly(2))
			->method('update')
			->willReturnCallback(
				static function (ObjectEntity $entity) use (&$stored): ObjectEntity {
					if ($entity->getUuid() === 'k1') {
						throw new \RuntimeException('locked');
					}

					$stored[] = $entity->getUuid();
					return $entity;
				}
			);

		$this->assertSame(1, $this->job->recalculateDependantsOf(uuid: self::CLIENT));
		$this->assertSame(['k2'], $stored);
	}//end testADependantThatFailsToStoreIsSkippedAndTheRestFollow()

	/**
	 * A long-running worker drops the table memos before it looks the source up, so a
	 * table created after the worker started is found.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/retention-management/spec.md#requirement-the-destruction-date-follows-its-source-date-under-every-method
	 */
	public function testTheTableMemosAreDroppedBeforeTheSourceIsLookedUp(): void {
		$order = [];
		$client = new ObjectEntity();
		$client->setUuid(self::CLIENT);
		$client->setSchema('7');
		$this->objectMapper->expects($this->once())->method('invalidateTableMemos')
			->willReturnCallback(function () use (&$order): void {
				$order[] = 'memos';
			});
		$this->objectMapper->method('find')->willReturnCallback(function () use (&$order, $client): ObjectEntity {
			$order[] = 'find';
			return $client;
		});
		$this->registerMapper->method('getAllRegisterIdsWithSchema')->willReturn([]);

		$this->job->recalculateDependantsOf(uuid: self::CLIENT);

		$this->assertSame(['memos', 'find'], $order);
	}//end testTheTableMemosAreDroppedBeforeTheSourceIsLookedUp()

	/**
	 * @spec openspec/specs/retention-management/spec.md#requirement-the-destruction-date-follows-its-source-date-under-every-method
	 */
	public function testTheListenerQueuesOnceWhenTheWatchedDateChanges(): void {
		$jobList = $this->createMock(IJobList::class);
		$listener = new RelatedRetentionRecalculationListener(
			$this->schemaMapper,
			$this->index,
			$jobList,
			$this->createMock(LoggerInterface::class)
		);

		$old = new ObjectEntity();
		$old->setUuid(self::CLIENT);
		$old->setSchema('7');
		$old->setObject(['name' => 'Bakkerij Jansen']);
		$new = clone $old;
		$new->setObject(['name' => 'Bakkerij Jansen', 'relationshipEndedAt' => '2026-10-01']);

		$jobList->method('has')->willReturnOnConsecutiveCalls(false, true);
		$jobList->expects($this->once())
			->method('add')
			->with(RelatedRetentionRecalculationJob::class, ['uuid' => self::CLIENT]);

		$listener->handle(new ObjectUpdatedEvent($new, $old));
		$listener->handle(new ObjectUpdatedEvent($new, $old));
	}//end testTheListenerQueuesOnceWhenTheWatchedDateChanges()

	/**
	 * @spec openspec/specs/retention-management/spec.md#requirement-the-destruction-date-follows-its-source-date-under-every-method
	 */
	public function testTheListenerIgnoresAnEditThatLeavesTheDateAlone(): void {
		$jobList = $this->createMock(IJobList::class);
		$listener = new RelatedRetentionRecalculationListener(
			$this->schemaMapper,
			$this->index,
			$jobList,
			$this->createMock(LoggerInterface::class)
		);

		$old = new ObjectEntity();
		$old->setUuid(self::CLIENT);
		$old->setSchema('7');
		$old->setObject(['name' => 'Bakkerij Jansen', 'relationshipEndedAt' => '2026-10-01']);
		$new = clone $old;
		$new->setObject(['name' => 'Bakker Jansen', 'relationshipEndedAt' => '2026-10-01']);

		$jobList->expects($this->never())->method('add');

		$listener->handle(new ObjectUpdatedEvent($new, $old));
	}//end testTheListenerIgnoresAnEditThatLeavesTheDateAlone()
}//end class
