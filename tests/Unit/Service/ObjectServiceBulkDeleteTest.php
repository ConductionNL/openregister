<?php

/**
 * Unit coverage for ObjectService::deleteObjects(), the engine behind
 * `POST /api/bulk/{register}/{schema}/delete`.
 *
 * Two properties are pinned here, and both were broken.
 *
 * ACCOUNTING. The endpoint reports `requested_count`, `deleted_count` and
 * `skipped_count`, and a caller reads them to learn what happened to each row it
 * submitted. Those three only mean anything if every requested row lands in exactly
 * one of the two outcome buckets. It did not: UUIDs the permission filter removed
 * were dropped without a trace, and so was any UUID whose delete handler answered
 * `false` rather than throwing — the loop's `if ($result === true)` had no else. A
 * live rig answered `requested 1, deleted 0, skipped 0, success: true` with the row
 * still in place, which is the worst possible answer: it names no failure to act on.
 *
 * ARCHIVAL IMMUTABILITY. openregister#3428 made `Schema::hasArchivalAnnotation()`
 * the single definition of the rule and routed `ObjectService::deleteObject()` and
 * the purge routes through it. The bulk loop calls `DeleteObject::deleteObject()`
 * directly, so it never passed that gate — a third door onto the same destruction.
 *
 * These tests run the real `deleteObjects()` over doubled collaborators rather than
 * reimplementing its conditions: the archival decision is taken by the shipped
 * predicate reading a real Schema entity, so removing or weakening the gate fails
 * the test instead of agreeing with it.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service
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

namespace OCA\OpenRegister\Tests\Unit\Service;

use OCA\OpenRegister\Tests\Unit\Support\AdminFollowsGroups;
use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Service\Object\CacheHandler;
use OCA\OpenRegister\Service\Object\DeleteObject;
use OCA\OpenRegister\Service\Object\DeletionRequest;
use OCA\OpenRegister\Service\Object\PermissionHandler;
use OCA\OpenRegister\Service\ObjectService;
use OCA\OpenRegister\Service\ObjectSource\ObjectSourceRegistry;
use OCA\OpenRegister\Service\Object\Collaborators\ObjectStorageServices;
use OCA\OpenRegister\Service\Object\CacheHandlerInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectFolderAccessInterface;
use OCA\OpenRegister\Service\Object\CascadingHandler;
use OCA\OpenRegister\Service\Object\Collaborators\ObjectRemovalServices;
use OCA\OpenRegister\Service\Object\MergeHandler;
use OCA\OpenRegister\Service\Object\MigrationHandler;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionClass;
use OCA\OpenRegister\Service\Object\Collaborators\ObjectCallerServices;
use OCP\IUserManager;

/**
 * Locks the accounting and the archival refusal of the bulk delete loop.
 */
class ObjectServiceBulkDeleteTest extends TestCase {
	use AdminFollowsGroups;


	/**
	 * The archival retention annotation a schema carries to become immutable.
	 *
	 * @var array<string, mixed>
	 */
	private const ARCHIVAL_CONFIGURATION = [
		'x-openregister-archival' => ['retention' => ['default' => 'P10Y']],
	];

	private ObjectService $service;

	private DeleteObject&MockObject $deleteHandler;

	/**
	 * Schema entities this test's SchemaMapper double resolves, keyed by id.
	 *
	 * @var array<int, Schema>
	 */
	private array $schemas = [];

	/**
	 * Register/schema ids of the objects the mappers resolve, keyed by uuid.
	 *
	 * @var array<string, array{register: int, schema: int}>
	 */
	private array $scopes = [];

	/**
	 * Build a Schema entity with a given id and configuration.
	 *
	 * @param int   $id            The schema id.
	 * @param array $configuration The schema configuration.
	 *
	 * @return Schema The entity.
	 */
	private function schema(int $id, array $configuration): Schema {
		$schema = new Schema();
		$schema->setId($id);
		$schema->setSlug('schema-'.$id);
		$schema->setConfiguration($configuration);

		return $schema;
	}//end schema()

	/**
	 * Register the scope and schema of one object this test operates on.
	 *
	 * @param string $uuid          The object's uuid.
	 * @param int    $schemaId      The schema the object belongs to.
	 * @param array  $configuration The schema's configuration.
	 *
	 * @return ObjectEntity The entity the mappers will resolve for this uuid.
	 */
	private function givenObject(string $uuid, int $schemaId, array $configuration = []): ObjectEntity {
		$this->schemas[$schemaId] = $this->schema(id: $schemaId, configuration: $configuration);
		$this->scopes[$uuid]      = ['register' => 7, 'schema' => $schemaId];

		$object = new ObjectEntity();
		$object->setUuid($uuid);
		$object->setRegister('7');
		$object->setSchema((string) $schemaId);

		return $object;
	}//end givenObject()

	/**
	 * Assemble an ObjectService carrying only the collaborators deleteObjects() uses.
	 *
	 * ObjectService takes ~40 constructor arguments; the bulk delete loop touches
	 * seven of them, so the rest are left uninitialised rather than doubled.
	 *
	 * @param array<int, ObjectEntity> $resolvable Objects the mappers can resolve.
	 *
	 * @return void
	 */
	private function buildService(array $resolvable): void {
		$permissionHandler = $this->createMock(PermissionHandler::class);
		$permissionHandler->method('filterUuidsForPermissions')
			->willReturnCallback(
				static function (array $uuids) use ($resolvable): array {
					$known = array_map(static fn (ObjectEntity $o): string => (string) $o->getUuid(), $resolvable);

					return array_values(array_intersect($uuids, $known));
				}
			);

		$objectMapper = $this->createMock(MagicMapper::class);
		$objectMapper->method('findStoredAcrossAllMagicTablesIncludingDeleted')->willReturn($resolvable);

		$schemaMapper = $this->createMock(SchemaMapper::class);
		$schemaMapper->method('find')->willReturnCallback(
			function (int|string $id): Schema {
				return $this->schemas[(int) $id];
			}
		);

		$register = new Register();
		$register->setId(7);
		$registerMapper = $this->createMock(RegisterMapper::class);
		$registerMapper->method('find')->willReturn($register);

		$this->deleteHandler = $this->createMock(DeleteObject::class);
		$this->deleteHandler->method('getLastCascadeCount')->willReturn(0);

		$this->service = (new ReflectionClass(ObjectService::class))->newInstanceWithoutConstructor();
		$this->inject('permissionHandler', $permissionHandler);
		$this->inject('objectMapper', $objectMapper);
		$this->inject('schemaMapper', $schemaMapper);
		$this->inject('registerMapper', $registerMapper);
		$this->inject('removal', new ObjectRemovalServices(
			deleteHandler: $this->deleteHandler,
			cascadingHandler: $this->createMock(originalClassName: CascadingHandler::class),
			mergeHandler: $this->createMock(originalClassName: MergeHandler::class),
			migrationHandler: $this->createMock(originalClassName: MigrationHandler::class)
		));
		$this->inject('storage', new ObjectStorageServices(
			fileService: $this->createMock(originalClassName: ObjectFolderAccessInterface::class),
			cacheHandler: $this->createMock(CacheHandler::class),
			objectSourceRegistry: $this->createMock(originalClassName: ObjectSourceRegistry::class)
		));
		$this->inject('logger', $this->createMock(LoggerInterface::class));
	}//end buildService()

	/**
	 * Set one private property on the service under test.
	 *
	 * @param string $name  Property name.
	 * @param mixed  $value Value to set.
	 *
	 * @return void
	 */
	private function inject(string $name, mixed $value): void {
		$property = (new ReflectionClass(ObjectService::class))->getProperty($name);
		$property->setValue($this->service, $value);
	}//end inject()

	/**
	 * Every requested UUID is accounted for, and a permitted row is really deleted.
	 *
	 * `stays` is a row whose delete handler answers false without throwing — a
	 * RESTRICT-adjacent refusal the handler reports by return value. It used to
	 * fall out of both buckets, so `requested_count` exceeded
	 * `deleted_count + skipped_count` and the caller could not tell which row
	 * survived.
	 *
	 * @return void
	 */
	public function testEveryRequestedUuidLandsInExactlyOneBucket(): void {
		$goes  = $this->givenObject(uuid: 'uuid-goes', schemaId: 11);
		$stays = $this->givenObject(uuid: 'uuid-stays', schemaId: 11);
		$this->buildService([$goes, $stays]);

		$this->deleteHandler->method('deleteObject')->willReturnCallback(
			static fn (DeletionRequest $request): bool => $request->uuid === 'uuid-goes'
		);

		$result = $this->service->deleteObjects(['uuid-goes', 'uuid-stays']);

		$this->assertSame(['uuid-goes'], $result['deleted_uuids'], 'the permitted row is deleted');
		$this->assertSame(['uuid-stays'], $result['skipped_uuids'], 'the refused row is named as skipped');
		$this->assertCount(
			2,
			array_merge($result['deleted_uuids'], $result['skipped_uuids']),
			'requested must equal deleted + skipped'
		);
	}//end testEveryRequestedUuidLandsInExactlyOneBucket()

	/**
	 * A UUID the permission filter removes is reported, not dropped.
	 *
	 * @return void
	 */
	public function testUuidRefusedByThePermissionFilterIsReportedAsSkipped(): void {
		$permitted = $this->givenObject(uuid: 'uuid-permitted', schemaId: 11);
		$this->buildService([$permitted]);

		$this->deleteHandler->method('deleteObject')->willReturn(true);

		$result = $this->service->deleteObjects(['uuid-permitted', 'uuid-forbidden']);

		$this->assertSame(['uuid-permitted'], $result['deleted_uuids']);
		$this->assertSame(['uuid-forbidden'], $result['skipped_uuids']);
	}//end testUuidRefusedByThePermissionFilterIsReportedAsSkipped()

	/**
	 * Inside an organisation context switching both flags off still runs the permission filter.
	 *
	 * @return void
	 */
	public function testInsideAnOrganisationContextTheFilterRunsWithBothFlagsOff(): void {
		$own = $this->givenObject(uuid: 'uuid-own', schemaId: 11);
		$this->givenObject(uuid: 'uuid-foreign', schemaId: 11);
		// The permission filter keeps only the resolvable (own) row; the scopes know both.
		$this->buildService([$own]);
		$this->deleteHandler->method('deleteObject')->willReturn(true);

		$outside = $this->service->deleteObjects(uuids: ['uuid-own', 'uuid-foreign'], _rbac: false, _multitenancy: false);
		$inside = (new \OCA\OpenRegister\Service\OrganisationContext())->run(
			'org-a',
			fn (): array => $this->service->deleteObjects(uuids: ['uuid-own', 'uuid-foreign'], _rbac: false, _multitenancy: false)
		);

		$this->assertNotSame('OBJECT_NOT_PERMITTED', $outside['skipped_reasons']['uuid-foreign']['error'] ?? null, 'outside a context both flags off skip the filter');
		$this->assertSame('OBJECT_NOT_PERMITTED', $inside['skipped_reasons']['uuid-foreign']['error'] ?? null);
		$this->assertSame(['uuid-own'], $inside['deleted_uuids']);
	}//end testInsideAnOrganisationContextTheFilterRunsWithBothFlagsOff()

	/**
	 * A row on an archival schema is refused, named, and left intact —
	 * while the rest of the batch is still processed.
	 *
	 * The refusal is decided by `Schema::hasArchivalAnnotation()` reading the real
	 * configuration below, so this fails if the gate is removed rather than
	 * agreeing with a copy of its condition.
	 *
	 * @return void
	 */
	public function testArchivalRowIsRefusedWhileTheRestOfTheBatchProceeds(): void {
		$archival = $this->givenObject(
			uuid: 'uuid-archival',
			schemaId: 12,
			configuration: self::ARCHIVAL_CONFIGURATION
		);
		$plain = $this->givenObject(uuid: 'uuid-plain', schemaId: 11);
		$this->buildService([$archival, $plain]);

		// The archival row must never reach the destructive call at all.
		$this->deleteHandler->expects($this->once())
			->method('deleteObject')
			->with($this->callback(static fn (DeletionRequest $request): bool => $request->uuid === 'uuid-plain'))
			->willReturn(true);

		$result = $this->service->deleteObjects(['uuid-archival', 'uuid-plain']);

		$this->assertSame(['uuid-plain'], $result['deleted_uuids'], 'the rest of the batch still runs');
		$this->assertSame(['uuid-archival'], $result['skipped_uuids'], 'the refused row is named');
		$this->assertSame(
			'SCHEMA_ARCHIVAL_IMMUTABLE',
			$result['skipped_reasons']['uuid-archival']['error'] ?? null,
			'the refusal says why'
		);
	}//end testArchivalRowIsRefusedWhileTheRestOfTheBatchProceeds()

	/**
	 * A row on an append-only schema is refused, as a single delete refuses it.
	 *
	 * @return void
	 */
	public function testAppendOnlyRowIsRefusedWhileTheRestOfTheBatchProceeds(): void {
		$logged = $this->givenObject(uuid: 'uuid-logged', schemaId: 13);
		$this->schemas[13]->setAppendOnly(true);
		$plain = $this->givenObject(uuid: 'uuid-plain', schemaId: 11);
		$this->buildService([$logged, $plain]);

		$this->deleteHandler->expects($this->once())
			->method('deleteObject')
			->with($this->callback(static fn (DeletionRequest $request): bool => $request->uuid === 'uuid-plain'))
			->willReturn(true);

		$result = $this->service->deleteObjects(['uuid-logged', 'uuid-plain']);

		$this->assertSame(['uuid-plain'], $result['deleted_uuids']);
		$this->assertSame(['uuid-logged'], $result['skipped_uuids']);
		$this->assertSame(
			[
				'error' => 'SCHEMA_APPEND_ONLY',
				'message' => 'SCHEMA_APPEND_ONLY: Schema "schema-13" is append-only; delete operations are not permitted.',
				'schema' => 'schema-13',
				'operation' => 'delete',
			],
			$result['skipped_reasons']['uuid-logged']
		);
	}//end testAppendOnlyRowIsRefusedWhileTheRestOfTheBatchProceeds()

	/**
	 * An append-only schema keeps a draft too: the single delete asks before the draft exception.
	 *
	 * @return void
	 */
	public function testAppendOnlyHoldsForADraft(): void {
		$draft = $this->givenObject(uuid: 'uuid-draft', schemaId: 13);
		$this->schemas[13]->setAppendOnly(true);
		$draft->setStatus('draft');
		$this->buildService([$draft]);
		$this->inject('caller', new ObjectCallerServices(userSession: $this->createMock(IUserSession::class), userManager: $this->createMock(IUserManager::class), groupManager: $this->createMock(IGroupManager::class)));

		$this->deleteHandler->expects($this->never())->method('deleteObject');

		$result = $this->service->deleteObjects(uuids: ['uuid-draft'], _rbac: false);

		$this->assertSame('SCHEMA_APPEND_ONLY', $result['skipped_reasons']['uuid-draft']['error'] ?? null);
	}//end testAppendOnlyHoldsForADraft()

	/**
	 * A row transferred to the e-Depot is refused under both vocabularies; the rest proceeds.
	 *
	 * @param string $status The stored archiefstatus.
	 *
	 * @return void
	 */
	#[DataProvider('transferredStatuses')]
	public function testTransferredRowIsRefusedWhileTheRestOfTheBatchProceeds(string $status): void {
		$transferred = $this->givenObject(uuid: 'uuid-transferred', schemaId: 11);
		$transferred->setRetention(['archiefstatus' => $status]);
		$plain = $this->givenObject(uuid: 'uuid-plain', schemaId: 11);
		$this->buildService([$transferred, $plain]);

		$this->deleteHandler->expects($this->once())
			->method('deleteObject')
			->with($this->callback(static fn (DeletionRequest $request): bool => $request->uuid === 'uuid-plain'))
			->willReturn(true);

		$result = $this->service->deleteObjects(['uuid-transferred', 'uuid-plain']);

		$this->assertSame(['uuid-plain'], $result['deleted_uuids']);
		$this->assertSame(
			[
				'error' => 'OBJECT_TRANSFERRED',
				'message' => 'This object has been transferred to the e-Depot and is read-only.',
			],
			$result['skipped_reasons']['uuid-transferred']
		);
	}//end testTransferredRowIsRefusedWhileTheRestOfTheBatchProceeds()

	/**
	 * The archiefstatus values that mean transferred.
	 *
	 * @return array<string, array{0: string}>
	 */
	public static function transferredStatuses(): array {
		return ['current' => ['transferred'], 'legacy' => ['overgebracht']];
	}//end transferredStatuses()

	/**
	 * NEGATIVE CONTROL: a row not yet transferred goes.
	 *
	 * @return void
	 */
	public function testARowNotYetTransferredIsDeleted(): void {
		$row = $this->givenObject(uuid: 'uuid-row', schemaId: 11);
		$row->setRetention(['archiefstatus' => 'nog_te_archiveren']);
		$this->buildService([$row]);

		$this->deleteHandler->method('deleteObject')->willReturn(true);

		$this->assertSame(['uuid-row'], $this->service->deleteObjects(['uuid-row'])['deleted_uuids']);
	}//end testARowNotYetTransferredIsDeleted()

	/**
	 * NEGATIVE CONTROL: the same row on a schema WITHOUT the annotation is deleted.
	 *
	 * The only difference from the test above is the schema configuration. Without
	 * this, a gate that refused every bulk delete outright would look correct.
	 *
	 * @return void
	 */
	public function testRowOnANonArchivalSchemaIsNotRefused(): void {
		$object = $this->givenObject(
			uuid: 'uuid-archival',
			schemaId: 12,
			configuration: ['x-openregister-lifecycle' => ['default' => 'P10Y']]
		);
		$this->buildService([$object]);

		$this->deleteHandler->expects($this->once())
			->method('deleteObject')
			->willReturn(true);

		$result = $this->service->deleteObjects(['uuid-archival']);

		$this->assertSame(['uuid-archival'], $result['deleted_uuids']);
		$this->assertSame([], $result['skipped_uuids']);
	}//end testRowOnANonArchivalSchemaIsNotRefused()

	/**
	 * Sign a user in on the service under test.
	 *
	 * @param string        $uid    The user.
	 * @param array<string> $groups The user's groups.
	 *
	 * @return void
	 */
	private function signIn(string $uid, array $groups=['staff']): void {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn($uid);
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);
		$groupManager = $this->createMock(IGroupManager::class);
		$this->adminFollowsGroups(groupManager: $groupManager);
		$groupManager->method('getUserGroupIds')->willReturn($groups);
		$this->inject('caller', new ObjectCallerServices(userSession: $session, userManager: $this->createMock(IUserManager::class), groupManager: $groupManager));
	}//end signIn()

	/**
	 * A stored draft of a user.
	 *
	 * @param string $uuid          The uuid.
	 * @param string $owner         The owner.
	 * @param int    $schemaId      The schema.
	 * @param array  $configuration The schema's configuration.
	 *
	 * @return ObjectEntity The draft.
	 */
	private function givenDraft(string $uuid, string $owner, int $schemaId, array $configuration=[]): ObjectEntity {
		$draft = $this->givenObject(uuid: $uuid, schemaId: $schemaId, configuration: $configuration);
		$draft->setStatus('draft');
		$draft->setOwner($owner);

		return $draft;
	}//end givenDraft()

	/**
	 * Bulk-deleting somebody else's draft skips it and never reaches the delete handler.
	 *
	 * The permission filter is doubled to let it through here, so this is the
	 * loop's own answer; it goes red with the loop check removed.
	 *
	 * @return void
	 */
	public function testSomebodyElsesDraftIsSkippedByTheLoop(): void {
		$draft = $this->givenDraft(uuid: 'uuid-draft', owner: 'alice', schemaId: 11);
		$this->buildService([$draft]);
		$this->signIn(uid: 'bob');

		$this->deleteHandler->expects($this->never())->method('deleteObject');

		$result = $this->service->deleteObjects(['uuid-draft']);

		$this->assertSame([], $result['deleted_uuids']);
		$this->assertSame(['uuid-draft'], $result['skipped_uuids']);
		$this->assertSame('OBJECT_NOT_PERMITTED', $result['skipped_reasons']['uuid-draft']['error'] ?? null);
	}//end testSomebodyElsesDraftIsSkippedByTheLoop()

	/**
	 * The owner bulk-discards their own draft for good, also on an archival schema.
	 *
	 * A draft is not a record: the archival gate does not apply, and the delete
	 * is permanent, so no tombstone of the unsent input stays and the handler
	 * writes the one `draft.removed` entry. Goes red without the permanent flag.
	 *
	 * @return void
	 */
	public function testTheOwnersDraftIsRemovedPermanentlyOnAnArchivalSchema(): void {
		$draft = $this->givenDraft(uuid: 'uuid-draft', owner: 'alice', schemaId: 12, configuration: self::ARCHIVAL_CONFIGURATION);
		$this->buildService([$draft]);
		$this->signIn(uid: 'alice');

		$permanentFlags = [];
		$this->deleteHandler->method('deleteObject')->willReturnCallback(
			static function (mixed ...$args) use (&$permanentFlags): bool {
				$permanentFlags[] = $args[0]->options->permanent;

				return true;
			}
		);

		$result = $this->service->deleteObjects(['uuid-draft']);

		$this->assertSame(['uuid-draft'], $result['deleted_uuids']);
		$this->assertSame([true], $permanentFlags, 'a draft is deleted permanently');
	}//end testTheOwnersDraftIsRemovedPermanentlyOnAnArchivalSchema()

	/**
	 * An administrator bulk-deletes another user's draft, as on the read path.
	 *
	 * @return void
	 */
	public function testAnAdministratorMayBulkDeleteAnyDraft(): void {
		$draft = $this->givenDraft(uuid: 'uuid-draft', owner: 'alice', schemaId: 11);
		$this->buildService([$draft]);
		$this->signIn(uid: 'root', groups: ['admin']);

		$this->deleteHandler->expects($this->once())->method('deleteObject')->willReturn(true);

		$this->assertSame(['uuid-draft'], $this->service->deleteObjects(['uuid-draft'])['deleted_uuids']);
	}//end testAnAdministratorMayBulkDeleteAnyDraft()

	/**
	 * A definitive object is still deleted softly, and still refused on an archival schema.
	 *
	 * @return void
	 */
	public function testARecordIsNotDeletedPermanently(): void {
		$record = $this->givenObject(uuid: 'uuid-record', schemaId: 11);
		$record->setStatus('active');
		$this->buildService([$record]);

		$permanentFlags = [];
		$this->deleteHandler->method('deleteObject')->willReturnCallback(
			static function (mixed ...$args) use (&$permanentFlags): bool {
				$permanentFlags[] = $args[0]->options->permanent;

				return true;
			}
		);

		$this->service->deleteObjects(['uuid-record']);

		$this->assertSame([false], $permanentFlags);
	}//end testARecordIsNotDeletedPermanently()
}//end class
