<?php

declare(strict_types=1);

/**
 * ReferentialIntegrityService batched CASCADE delete unit tests.
 *
 * Covers the integrity-analysis cascade batching (issue #409):
 * - CASCADE targets are resolved with ONE batched cross-table lookup and
 *   soft-deleted via MagicMapper::softDeleteMultipleObjectEntities (one
 *   UPDATE per magic table) with ONE multi-row audit INSERT whose rows carry
 *   the canonical cascade-context fold — instead of the per-object
 *   deleteObjects() re-resolution plus a single-row audit INSERT per target;
 * - targets the batch lookup cannot resolve fall back to the unchanged
 *   per-object pipeline (deleteObjects + legacy-shape audit insert);
 * - batched resolve/write failures route every target to the fallback,
 *   fail-soft;
 * - hook-skipped targets are not force-retried per object;
 * - SET_NULL / SET_DEFAULT handling stays untouched.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Object
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)
 * @SuppressWarnings(PHPMD.TooManyPublicMethods)
 */

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use OCA\OpenRegister\Service\Object\CascadeDeleteOrigin;
use OCA\OpenRegister\Db\AuditTrail;
use OCA\OpenRegister\Db\AuditTrailMapper;
use OCA\OpenRegister\Tests\Unit\Support\IntegrityAuditTrailDouble;
use OCA\OpenRegister\Db\AuditTrail\AuditedChange;
use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Exception\HookStoppedException;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Dto\DeletionAnalysis;
use OCA\OpenRegister\Dto\DeletionEffects;
use OCA\OpenRegister\Service\Object\IntegrityCascadeControls;
use OCA\OpenRegister\Service\Object\IntegrityRelationIndex;
use OCA\OpenRegister\Service\Object\IntegrityStorage;
use OCA\OpenRegister\Service\Object\ReferentialIntegrityService;
use OCP\IDBConnection;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Archival\ArchivalRetentionGuard;
use OCA\OpenRegister\Db\SchemaCatalog;
use OCA\OpenRegister\Db\MagicMapperInterface;

/**
 * Unit tests for the batched referential-integrity CASCADE delete path.
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)
 * @SuppressWarnings(PHPMD.TooManyPublicMethods)
 */
class ReferentialIntegrityBatchCascadeTest extends TestCase {

	/**
	 * Subject under test.
	 *
	 * @var ReferentialIntegrityService
	 */
	private ReferentialIntegrityService $service;

	/**
	 * Schema mapper mock.
	 *
	 * @var SchemaMapper&MockObject
	 */
	private SchemaMapper $schemaMapper;

	/**
	 * Register mapper mock.
	 *
	 * @var RegisterMapper&MockObject
	 */
	private RegisterMapper $registerMapper;

	/**
	 * Object entity mapper mock.
	 *
	 * @var MagicMapper&MockObject
	 */
	private MagicMapper $objectMapper;

	/**
	 * Audit-trail mapper mock.
	 *
	 * @var AuditTrailMapper&MockObject
	 */
	private AuditTrailMapper $auditTrailMapper;

	/**
	 * Logger mock.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface $logger;

	/**
	 * Set up test fixtures.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		$this->schemaMapper = $this->createMock(SchemaMapper::class);
		$this->registerMapper = $this->createMock(RegisterMapper::class);
		$this->objectMapper = $this->createMock(MagicMapper::class);
		$this->auditTrailMapper = IntegrityAuditTrailDouble::create(test: $this);
		$this->logger = $this->createMock(LoggerInterface::class);

		$this->service = new ReferentialIntegrityService(
			index: new IntegrityRelationIndex(catalog: new SchemaCatalog(registers: $this->registerMapper, schemas: $this->schemaMapper, tables: $this->createMock(MagicMapperInterface::class)), cacheFactory: $this->createNullCacheFactory()),
			storage: new IntegrityStorage(objectEntityMapper: $this->objectMapper, db: $this->createMock(IDBConnection::class)),
			controls: new IntegrityCascadeControls(auditTrailMapper: $this->auditTrailMapper, archivalGuard: $this->makeArchivalGuard()),
			logger: $this->logger
		);
	}//end setUp()

	/**
	 * Build a cache factory whose cache never reports a hit.
	 *
	 * @return \OCP\ICacheFactory
	 */
	private function createNullCacheFactory(): \OCP\ICacheFactory {
		$factory = $this->createMock(\OCP\ICacheFactory::class);
		$factory->method('createDistributed')
			->willReturn($this->createMock(\OCP\ICache::class));

		return $factory;
	}//end createNullCacheFactory()

	/**
	 * Create an ObjectEntity cascade target.
	 *
	 * @param string $uuid The object UUID.
	 * @param string $register The register id.
	 * @param string $schema The schema id.
	 *
	 * @return ObjectEntity
	 */
	private function createEntity(string $uuid, string $register = '5', string $schema = '10'): ObjectEntity {
		$entity = new ObjectEntity();
		$entity->setUuid($uuid);
		$entity->setRegister($register);
		$entity->setSchema($schema);
		$entity->setObject(['name' => 'target-' . $uuid]);
		return $entity;
	}//end createEntity()

	/**
	 * Build a DeletionAnalysis with the given cascade targets.
	 *
	 * @param array $targets The cascade target arrays.
	 *
	 * @return DeletionAnalysis
	 */
	private function analysisWithCascade(array $targets): DeletionAnalysis {
		return new DeletionAnalysis(deletable: true, effects: new DeletionEffects(cascadeTargets: $targets));
	}//end analysisWithCascade()

	/**
	 * Build a cascade target array entry.
	 *
	 * @param string $uuid The target UUID.
	 * @param string $property The referencing property.
	 *
	 * @return array The target entry.
	 */
	private function target(string $uuid, string $property = 'parentRef'): array {
		return [
			'objectUuid' => $uuid,
			'register' => '5',
			'schema' => '10',
			'property' => $property,
		];
	}//end target()

	// =========================================================================
	// Fully batched path
	// =========================================================================

	/**
	 * N targets → ONE batched resolve, ONE batched soft delete, ONE multi-row
	 * audit INSERT — and zero per-object deleteObjects()/insert() calls.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/deletion-audit-trail/spec.md#requirement-batched-integrity-cascade-deletions-must-be-audited-with-one-multi-row-insert
	 */
	public function testBatchedCascadeResolvesSoftDeletesAndAuditsOnce(): void {
		$entities = [
			$this->createEntity('uuid-1'),
			$this->createEntity('uuid-2'),
			$this->createEntity('uuid-3'),
		];

		// Targets are reversed by applyDeletionActions (deepest first).
		$this->objectMapper->expects($this->once())
			->method('findStoredAcrossAllMagicTables')
			->with($this->equalTo(['uuid-3', 'uuid-2', 'uuid-1']))
			->willReturn($entities);

		$capturedDeleted = [];
		$this->objectMapper->expects($this->once())
			->method('softDeleteMultipleObjectEntities')
			->willReturnCallback(
				function (array $entities, array $oldEntities) use (&$capturedDeleted) {
					foreach ($entities as $entity) {
						$capturedDeleted[$entity->getUuid()] = $entity->getDeleted();
					}

					$this->assertCount(3, $oldEntities);
					return $entities;
				}
			);

		$builtRows = [];
		$this->auditTrailMapper->method('buildEntry')
			->willReturnCallback(
				function (AuditedChange $change) use (&$builtRows) {
					$builtRows[] = [
						'uuid' => $change->old?->getUuid(),
						'new' => $change->new,
						'action' => $change->action,
						'cascadeContext' => $change->details->cascadeContext,
					];
					$trail = new AuditTrail();
					$trail->setUuid('audit-' . count($builtRows));
					return $trail;
				}
			);

		$insertedRowCount = null;
		$this->auditTrailMapper->expects($this->once())
			->method('insertAuditTrails')
			->willReturnCallback(
				function (array $entries) use (&$insertedRowCount) {
					$insertedRowCount = count($entries);
					return $entries;
				}
			);

		// The per-object pipeline must not run.
		$this->objectMapper->expects($this->never())->method('deleteObjects');
		$this->auditTrailMapper->expects($this->never())->method('insert');

		$analysis = $this->analysisWithCascade(
			[
				$this->target('uuid-1', 'refA'),
				$this->target('uuid-2', 'refB'),
				$this->target('uuid-3', 'refC'),
			]
		);

		$this->service->applyDeletionActions(
			$analysis,
			new CascadeDeleteOrigin(userId: 'admin', root: new \OCA\OpenRegister\Service\Object\CascadeRoot(uuid: 'root-uuid', schemaSlug: 'root-slug'), organisationId: 'org-1')
		);

		// Deletion attribution metadata shape (deletedBy/deletedAt/objectId/organisation).
		$this->assertCount(3, $capturedDeleted);
		foreach (['uuid-1', 'uuid-2', 'uuid-3'] as $uuid) {
			$this->assertSame('admin', $capturedDeleted[$uuid]['deletedBy']);
			$this->assertSame($uuid, $capturedDeleted[$uuid]['objectId']);
			$this->assertSame('org-1', $capturedDeleted[$uuid]['organisation']);
			$this->assertArrayHasKey('deletedAt', $capturedDeleted[$uuid]);
		}

		// One audit row per target, canonical cascade-context fold shape.
		$this->assertSame(3, $insertedRowCount);
		$this->assertCount(3, $builtRows);
		// Rows follow the reversed target order.
		$this->assertSame(['uuid-3', 'uuid-2', 'uuid-1'], array_column($builtRows, 'uuid'));
		foreach ($builtRows as $row) {
			$this->assertNull($row['new']);
			$this->assertSame('referential_integrity.cascade_delete', $row['action']);
			$this->assertSame(
				[
					'triggerObject' => 'root-uuid',
					'triggerSchema' => 'root-slug',
					'action_type' => 'referential_integrity.cascade_delete',
					'property' => ['uuid-3' => 'refC', 'uuid-2' => 'refB', 'uuid-1' => 'refA'][$row['uuid']],
				],
				$row['cascadeContext']
			);
		}
	}//end testBatchedCascadeResolvesSoftDeletesAndAuditsOnce()

	/**
	 * A failing multi-row audit INSERT is logged as a warning and never aborts the cascade.
	 *
	 * The targets were soft-deleted before the audit write, and they stay so:
	 * applyDeletionActions() returns normally.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/deletion-audit-trail/spec.md#requirement-batched-integrity-cascade-deletions-must-be-audited-with-one-multi-row-insert
	 */
	public function testAFailingAuditInsertNeverAbortsTheCascade(): void {
		$entities = [$this->createEntity('uuid-1'), $this->createEntity('uuid-2')];
		$this->objectMapper->method('findStoredAcrossAllMagicTables')->willReturn($entities);

		$softDeleted = [];
		$this->objectMapper->expects($this->once())
			->method('softDeleteMultipleObjectEntities')
			->willReturnCallback(
				function (array $entities) use (&$softDeleted) {
					$softDeleted = array_map(static fn ($entity): string => (string) $entity->getUuid(), $entities);
					return $entities;
				}
			);
		$this->auditTrailMapper->method('buildEntry')->willReturnCallback(static fn (): AuditTrail => new AuditTrail());
		$this->auditTrailMapper->expects($this->once())
			->method('insertAuditTrails')
			->willThrowException(new \RuntimeException('audit store down'));

		$this->logger->expects($this->once())
			->method('warning')
			->with(
				'[ReferentialIntegrity] Bulk cascade audit insert failed',
				$this->callback(static fn (array $context): bool => $context['count'] === 2 && $context['error'] === 'audit store down')
			);
		// Nothing undoes the soft delete.
		$this->objectMapper->expects($this->never())->method('restoreObject');

		$this->service->applyDeletionActions(
			$this->analysisWithCascade([$this->target('uuid-1', 'refA'), $this->target('uuid-2', 'refB')]),
			new CascadeDeleteOrigin(userId: 'admin', root: new \OCA\OpenRegister\Service\Object\CascadeRoot(uuid: 'root-uuid', schemaSlug: 'root-slug'), organisationId: 'org-1')
		);

		$this->assertEqualsCanonicalizing(['uuid-1', 'uuid-2'], $softDeleted);
	}//end testAFailingAuditInsertNeverAbortsTheCascade()

	/**
	 * Duplicate targets (same uuid via two properties) resolve/delete once but
	 * still produce one audit row per analysis target.
	 *
	 * @return void
	 */
	public function testDuplicateTargetsDeleteOnceButAuditPerTarget(): void {
		$entity = $this->createEntity('uuid-1');

		$this->objectMapper->expects($this->once())
			->method('findStoredAcrossAllMagicTables')
			->with($this->equalTo(['uuid-1']))
			->willReturn([$entity]);

		$this->objectMapper->expects($this->once())
			->method('softDeleteMultipleObjectEntities')
			->willReturnArgument(0);

		$properties = [];
		$this->auditTrailMapper->method('buildEntry')
			->willReturnCallback(
				function (AuditedChange $change) use (&$properties) {
					$properties[] = $change->details->cascadeContext['property'];
					$trail = new AuditTrail();
					$trail->setUuid('audit-' . count($properties));
					return $trail;
				}
			);

		$this->auditTrailMapper->expects($this->once())
			->method('insertAuditTrails')
			->with($this->callback(fn (array $entries): bool => count($entries) === 2))
			->willReturn([]);

		$this->objectMapper->expects($this->never())->method('deleteObjects');

		$analysis = $this->analysisWithCascade(
			[
				$this->target('uuid-1', 'refA'),
				$this->target('uuid-1', 'refB'),
			]
		);

		$this->service->applyDeletionActions(
			$analysis,
			new CascadeDeleteOrigin(userId: 'admin', root: new \OCA\OpenRegister\Service\Object\CascadeRoot(uuid: 'root-uuid', schemaSlug: null), organisationId: null)
		);

		// Reversed target order: refB first.
		$this->assertSame(['refB', 'refA'], $properties);
	}//end testDuplicateTargetsDeleteOnceButAuditPerTarget()

	// =========================================================================
	// Fallback paths
	// =========================================================================

	/**
	 * A batch-resolve miss routes ONLY that target through the per-object
	 * pipeline (deleteObjects + legacy-shape single-row audit insert).
	 *
	 * @return void
	 */
	public function testBatchMissFallsBackPerObjectForThatTargetOnly(): void {
		$resolved = $this->createEntity('uuid-1');

		$this->objectMapper->expects($this->once())
			->method('findStoredAcrossAllMagicTables')
			->willReturn([$resolved]);

		$this->objectMapper->expects($this->once())
			->method('softDeleteMultipleObjectEntities')
			->willReturnArgument(0);

		$trail = new AuditTrail();
		$trail->setUuid('audit-1');
		$this->auditTrailMapper->method('buildEntry')->willReturn($trail);

		$this->auditTrailMapper->expects($this->once())
			->method('insertAuditTrails')
			->with($this->callback(fn (array $entries): bool => count($entries) === 1))
			->willReturn([]);

		// The miss goes through the legacy pipeline.
		$this->objectMapper->expects($this->once())
			->method('deleteObjects')
			->with($this->equalTo(['uuid-missing']), $this->equalTo(false))
			->willReturn([]);

		// Legacy single-row audit with the unchanged legacy changed-shape.
		$this->auditTrailMapper->expects($this->once())
			->method('insert')
			->with(
				$this->callback(
					function (AuditTrail $row): bool {
						return $row->getAction() === 'referential_integrity.cascade_delete'
							&& $row->getObjectUuid() === 'uuid-missing'
							&& $row->getChanged() === [
								'deletedBecause' => 'cascade',
								'triggerObject' => 'root-uuid',
								'triggerSchema' => 'root-slug',
								'property' => 'refMissing',
							];
					}
				)
			);

		$analysis = $this->analysisWithCascade(
			[
				$this->target('uuid-missing', 'refMissing'),
				$this->target('uuid-1', 'refA'),
			]
		);

		$this->service->applyDeletionActions(
			$analysis,
			new CascadeDeleteOrigin(userId: 'admin', root: new \OCA\OpenRegister\Service\Object\CascadeRoot(uuid: 'root-uuid', schemaSlug: 'root-slug'), organisationId: null)
		);
	}//end testBatchMissFallsBackPerObjectForThatTargetOnly()

	/**
	 * A throwing batch resolve routes every target through the per-object
	 * pipeline without throwing.
	 *
	 * @return void
	 */
	public function testResolveFailureFallsBackEntirely(): void {
		$this->objectMapper->method('findStoredAcrossAllMagicTables')
			->willThrowException(new \RuntimeException('union query failed'));

		$this->objectMapper->expects($this->never())
			->method('softDeleteMultipleObjectEntities');
		$this->auditTrailMapper->expects($this->never())->method('insertAuditTrails');

		$this->objectMapper->expects($this->once())
			->method('deleteObjects')
			->with($this->equalTo(['uuid-2', 'uuid-1']), $this->equalTo(false))
			->willReturn([]);

		$this->auditTrailMapper->expects($this->exactly(2))->method('insert');
		$this->logger->expects($this->atLeastOnce())->method('warning');

		$analysis = $this->analysisWithCascade(
			[
				$this->target('uuid-1'),
				$this->target('uuid-2'),
			]
		);

		$this->service->applyDeletionActions(
			$analysis,
			new CascadeDeleteOrigin(userId: 'admin', root: new \OCA\OpenRegister\Service\Object\CascadeRoot(uuid: 'root-uuid', schemaSlug: null), organisationId: null)
		);
	}//end testResolveFailureFallsBackEntirely()

	/**
	 * A target the delete guards refuse refuses the cascade before any target is written.
	 *
	 * @return void
	 */
	public function testARefusedTargetStopsTheBatchedCascade(): void {
		$this->objectMapper->method('findStoredAcrossAllMagicTables')
			->willReturn([$this->createEntity('uuid-1'), $this->createEntity('uuid-2')]);
		$this->objectMapper->method('assertDeletable')->willReturnCallback(
			static function (ObjectEntity $entity): void {
				if ($entity->getUuid() === 'uuid-1') {
					throw new HookStoppedException(message: 'kept');
				}
			}
		);

		$this->objectMapper->expects($this->never())->method('softDeleteMultipleObjectEntities');
		$this->objectMapper->expects($this->never())->method('deleteObjects');
		$this->auditTrailMapper->expects($this->never())->method('insertAuditTrails');

		$this->expectException(HookStoppedException::class);

		$this->service->applyDeletionActions(
			$this->analysisWithCascade([$this->target('uuid-1'), $this->target('uuid-2')]),
			new CascadeDeleteOrigin(userId: 'admin', root: new \OCA\OpenRegister\Service\Object\CascadeRoot(uuid: 'root-uuid', schemaSlug: null), organisationId: null)
		);
	}//end testARefusedTargetStopsTheBatchedCascade()

	/**
	 * The refusal of a dependent target reaches the caller without naming who holds it.
	 *
	 * @return void
	 */
	public function testARefusedTargetDoesNotNameItsLockHolder(): void {
		$holder = 'Cannot delete object: Object is locked by Alice Example.';
		$this->objectMapper->method('findStoredAcrossAllMagicTables')->willReturn([$this->createEntity(uuid: 'uuid-1')]);
		$this->objectMapper->method('assertDeletable')->willThrowException(
			new HookStoppedException(
				message: $holder,
				errors: ['code' => 'object-locked', 'message' => $holder, 'status' => 423, 'uuid' => 'uuid-1']
			)
		);

		try {
			$this->service->applyDeletionActions(
				analysis: $this->analysisWithCascade(targets: [$this->target(uuid: 'uuid-1')]),
				origin: new CascadeDeleteOrigin(userId: 'bob', root: new \OCA\OpenRegister\Service\Object\CascadeRoot(uuid: 'root-uuid', schemaSlug: null), organisationId: null)
			);
			$this->fail('The cascade should be refused.');
		} catch (HookStoppedException $refusal) {
			$this->assertStringNotContainsString('Alice', $refusal->getMessage());
			$this->assertSame(
				['message' => $refusal->getMessage(), 'code' => 'object-locked', 'status' => 423],
				$refusal->getErrors()
			);
		}
	}//end testARefusedTargetDoesNotNameItsLockHolder()

	/**
	 * The per-object fallback passes a guard's refusal on: it does not log it as a failed
	 * group and audit the target as deleted.
	 *
	 * @return void
	 */
	public function testARefusalInThePerObjectFallbackIsNotSwallowed(): void {
		$this->objectMapper->method('findStoredAcrossAllMagicTables')
			->willThrowException(new \RuntimeException('union query failed'));
		$this->objectMapper->method('deleteObjects')
			->willThrowException(new HookStoppedException(message: 'kept'));

		$this->auditTrailMapper->expects($this->never())->method('insert');

		$this->expectException(HookStoppedException::class);

		$this->service->applyDeletionActions(
			$this->analysisWithCascade([$this->target('uuid-1')]),
			new CascadeDeleteOrigin(userId: 'admin', root: new \OCA\OpenRegister\Service\Object\CascadeRoot(uuid: 'root-uuid', schemaSlug: null), organisationId: null)
		);
	}//end testARefusalInThePerObjectFallbackIsNotSwallowed()

	/**
	 * The per-object fallback groups targets by register and schema, gives a
	 * target without register or schema its own group, logs a failed group
	 * delete and still writes one audit row per target.
	 *
	 * @return void
	 */
	public function testPerObjectFallbackGroupsByRegisterAndSchema(): void {
		$this->objectMapper->method('findStoredAcrossAllMagicTables')
			->willThrowException(new \RuntimeException('union query failed'));
		$deletes = [];
		$this->objectMapper->method('deleteObjects')->willReturnCallback(
			function (array $uuids, bool $hardDelete) use (&$deletes): array {
				$deletes[] = [$uuids, $hardDelete];
				if ($uuids === ['uuid-b']) {
					throw new \Exception('delete failed');
				}

				return [];
			}
		);
		$rows = [];
		$this->auditTrailMapper->method('insert')->willReturnCallback(
			function (AuditTrail $row) use (&$rows): AuditTrail {
				$rows[] = [$row->getObjectUuid(), $row->getAction(), $row->getUser(), $row->getSchema(), $row->getRegister(), $row->getChanged()];
				return $row;
			}
		);
		$warnings = [];
		$this->logger->method('warning')->willReturnCallback(
			function (string $message, array $context = []) use (&$warnings): void {
				$warnings[] = [$message, ($context['uuids'] ?? null), ($context['cascadeSource'] ?? null), ($context['error'] ?? null)];
			}
		);
		$noRegister = ['objectUuid' => 'uuid-b', 'register' => null, 'schema' => '10', 'property' => 'refB'];
		$analysis = $this->analysisWithCascade(
			[
				$this->target('uuid-a', 'refA'),
				$noRegister,
				$this->target('uuid-c', 'refC'),
				$noRegister,
				['objectUuid' => 'uuid-d', 'register' => '5', 'schema' => '11', 'property' => 'refD'],
			]
		);

		$this->service->applyDeletionActions(
			$analysis,
			new CascadeDeleteOrigin(userId: 'admin', root: new \OCA\OpenRegister\Service\Object\CascadeRoot(uuid: 'root-uuid', schemaSlug: 'root-slug'), organisationId: null)
		);

		$this->assertSame([[['uuid-d'], false], [['uuid-b'], false], [['uuid-c', 'uuid-a'], false]], $deletes);
		$changed = static fn (string $property): array => [
			'deletedBecause' => 'cascade',
			'triggerObject' => 'root-uuid',
			'triggerSchema' => 'root-slug',
			'property' => $property,
		];
		$action = 'referential_integrity.cascade_delete';
		$this->assertSame(
			[
				['uuid-d', $action, 'admin', 11, 5, $changed('refD')],
				['uuid-b', $action, 'admin', 10, null, $changed('refB')],
				['uuid-c', $action, 'admin', 10, 5, $changed('refC')],
				['uuid-a', $action, 'admin', 10, 5, $changed('refA')],
			],
			$rows
		);
		$this->assertSame(
			[
				['[ReferentialIntegrity] Batched cascade lookup failed; falling back to per-object deletes', null, null, 'union query failed'],
				['[ReferentialIntegrity] Batch CASCADE delete failed', ['uuid-b'], 'root-uuid', 'delete failed'],
			],
			$warnings
		);
	}//end testPerObjectFallbackGroupsByRegisterAndSchema()

	/**
	 * A throwing batched soft-delete write routes every target through the
	 * per-object pipeline without throwing.
	 *
	 * @return void
	 */
	public function testBatchWriteFailureFallsBackEntirely(): void {
		$this->objectMapper->method('findStoredAcrossAllMagicTables')
			->willReturn([$this->createEntity('uuid-1'), $this->createEntity('uuid-2')]);

		$this->objectMapper->method('softDeleteMultipleObjectEntities')
			->willThrowException(new \RuntimeException('batched UPDATE failed'));

		$this->auditTrailMapper->expects($this->never())->method('insertAuditTrails');

		$this->objectMapper->expects($this->once())
			->method('deleteObjects')
			->with($this->equalTo(['uuid-2', 'uuid-1']), $this->equalTo(false))
			->willReturn([]);

		$this->auditTrailMapper->expects($this->exactly(2))->method('insert');
		$this->logger->expects($this->atLeastOnce())->method('error');

		$analysis = $this->analysisWithCascade(
			[
				$this->target('uuid-1'),
				$this->target('uuid-2'),
			]
		);

		$this->service->applyDeletionActions(
			$analysis,
			new CascadeDeleteOrigin(userId: 'admin', root: new \OCA\OpenRegister\Service\Object\CascadeRoot(uuid: 'root-uuid', schemaSlug: null), organisationId: null)
		);
	}//end testBatchWriteFailureFallsBackEntirely()

	/**
	 * A target whose write the mapper skipped (hook stopped propagation) is
	 * neither audited nor force-retried through the per-object pipeline.
	 *
	 * @return void
	 */
	public function testHookSkippedTargetIsNotRetriedPerObject(): void {
		$kept = $this->createEntity('uuid-1');
		$skipped = $this->createEntity('uuid-2');

		$this->objectMapper->method('findStoredAcrossAllMagicTables')
			->willReturn([$kept, $skipped]);

		// Mapper only reports uuid-1 as actually soft-deleted.
		$this->objectMapper->method('softDeleteMultipleObjectEntities')
			->willReturn([$kept]);

		$trail = new AuditTrail();
		$trail->setUuid('audit-1');
		$this->auditTrailMapper->method('buildEntry')->willReturn($trail);

		$this->auditTrailMapper->expects($this->once())
			->method('insertAuditTrails')
			->with($this->callback(fn (array $entries): bool => count($entries) === 1))
			->willReturn([]);

		// uuid-2 was handled (deliberately skipped) — no per-object retry.
		$this->objectMapper->expects($this->never())->method('deleteObjects');
		$this->auditTrailMapper->expects($this->never())->method('insert');

		$analysis = $this->analysisWithCascade(
			[
				$this->target('uuid-1'),
				$this->target('uuid-2'),
			]
		);

		$this->service->applyDeletionActions(
			$analysis,
			new CascadeDeleteOrigin(userId: 'admin', root: new \OCA\OpenRegister\Service\Object\CascadeRoot(uuid: 'root-uuid', schemaSlug: null), organisationId: null)
		);
	}//end testHookSkippedTargetIsNotRetriedPerObject()

	// =========================================================================
	// Fail-soft audit
	// =========================================================================

	/**
	 * A throwing multi-row audit INSERT is logged and never aborts the cascade
	 * or triggers a per-object retry of already-deleted targets.
	 *
	 * @return void
	 */
	public function testAuditInsertFailureIsFailSoft(): void {
		$this->objectMapper->method('findStoredAcrossAllMagicTables')
			->willReturn([$this->createEntity('uuid-1')]);

		$this->objectMapper->method('softDeleteMultipleObjectEntities')
			->willReturnArgument(0);

		$trail = new AuditTrail();
		$trail->setUuid('audit-1');
		$this->auditTrailMapper->method('buildEntry')->willReturn($trail);

		$this->auditTrailMapper->method('insertAuditTrails')
			->willThrowException(new \RuntimeException('bulk insert failed'));

		$this->logger->expects($this->atLeastOnce())->method('warning');
		$this->objectMapper->expects($this->never())->method('deleteObjects');

		$analysis = $this->analysisWithCascade([$this->target('uuid-1')]);

		// Should not throw.
		$this->service->applyDeletionActions(
			$analysis,
			new CascadeDeleteOrigin(userId: 'admin', root: new \OCA\OpenRegister\Service\Object\CascadeRoot(uuid: 'root-uuid', schemaSlug: null), organisationId: null)
		);
	}//end testAuditInsertFailureIsFailSoft()

	/**
	 * A throwing row build skips that row but the remaining rows are inserted.
	 *
	 * @return void
	 */
	public function testRowBuildFailureSkipsOnlyThatRow(): void {
		$this->objectMapper->method('findStoredAcrossAllMagicTables')
			->willReturn([$this->createEntity('uuid-1'), $this->createEntity('uuid-2')]);

		$this->objectMapper->method('softDeleteMultipleObjectEntities')
			->willReturnArgument(0);

		$calls = 0;
		$this->auditTrailMapper->method('buildEntry')
			->willReturnCallback(
				function () use (&$calls) {
					$calls++;
					if ($calls === 1) {
						throw new \RuntimeException('row build failed');
					}

					$trail = new AuditTrail();
					$trail->setUuid('audit-' . $calls);
					return $trail;
				}
			);

		$this->auditTrailMapper->expects($this->once())
			->method('insertAuditTrails')
			->with($this->callback(fn (array $entries): bool => count($entries) === 1))
			->willReturn([]);

		$this->logger->expects($this->atLeastOnce())->method('warning');

		$analysis = $this->analysisWithCascade(
			[
				$this->target('uuid-1'),
				$this->target('uuid-2'),
			]
		);

		// Should not throw.
		$this->service->applyDeletionActions(
			$analysis,
			new CascadeDeleteOrigin(userId: 'admin', root: new \OCA\OpenRegister\Service\Object\CascadeRoot(uuid: 'root-uuid', schemaSlug: null), organisationId: null)
		);
	}//end testRowBuildFailureSkipsOnlyThatRow()

	// =========================================================================
	// Non-CASCADE actions untouched
	// =========================================================================

	/**
	 * SET_NULL targets never touch the batched cascade machinery.
	 *
	 * @return void
	 */
	public function testSetNullDoesNotUseBatchedCascadeMachinery(): void {
		$object = new ObjectEntity();
		$object->setUuid('dep-uuid');
		$object->setObject(['parentRef' => 'root-uuid']);

		$this->objectMapper->method('findAcross')
			->willReturn(
				[
					'object' => $object,
					'register' => new \OCA\OpenRegister\Db\Register(),
					'schema' => new \OCA\OpenRegister\Db\Schema(),
				]
			);

		$this->objectMapper->expects($this->never())->method('findStoredAcrossAllMagicTables');
		$this->objectMapper->expects($this->never())->method('softDeleteMultipleObjectEntities');
		$this->auditTrailMapper->expects($this->never())->method('insertAuditTrails');
		$this->objectMapper->expects($this->once())->method('update');

		$analysis = new DeletionAnalysis(
			deletable: true,
			effects: new DeletionEffects(
				nullifyTargets: [
					[
						'objectUuid' => 'dep-uuid',
						'schema' => '1',
						'property' => 'parentRef',
						'isArray' => false,
						'sourceUuid' => 'root-uuid',
					],
				]
			)
		);

		$this->service->applyDeletionActions(
			$analysis,
			new CascadeDeleteOrigin(userId: 'admin', root: new \OCA\OpenRegister\Service\Object\CascadeRoot(uuid: 'root-uuid', schemaSlug: null), organisationId: null)
		);
	}//end testSetNullDoesNotUseBatchedCascadeMachinery()
	/**
	 * A real ArchivalRetentionGuard over schemas that declare no archival annotation.
	 *
	 * REAL, not a mock: the cascade's retention decision must come from the
	 * production predicate Schema::hasArchivalAnnotation(). These fixtures are
	 * ordinary schemas, so the guard lets every cascade through and these tests
	 * keep asserting the behaviour they were written for.
	 *
	 * @param array<int, string> $archivalSchemas Schema identifiers that ARE archival.
	 *
	 * @return ArchivalRetentionGuard
	 */
	private function makeArchivalGuard(array $archivalSchemas = []): ArchivalRetentionGuard {
		$schemaMapper = $this->createMock(SchemaMapper::class);
		$schemaMapper->method('find')->willReturnCallback(
			function ($id) use ($archivalSchemas): Schema {
				$schema = new Schema();
				$schema->setSlug((string)$id);
				$configuration = [];
				if (in_array((string)$id, $archivalSchemas, true) === true) {
					$configuration['x-openregister-archival'] = ['retention' => ['default' => 'P10Y']];
				}

				$schema->setConfiguration($configuration);

				return $schema;
			}
		);

		return new ArchivalRetentionGuard(new \OCA\OpenRegister\Service\Archival\ArchivalSchemaLookup($schemaMapper, $this->createMock(LoggerInterface::class)));
	}//end makeArchivalGuard()
}//end class
