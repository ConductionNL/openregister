<?php

/**
 * ReferentialIntegrityService Unit Tests
 *
 * Tests for the referential integrity service that enforces onDelete constraints
 * when objects are deleted. Covers relation index building, graph walking,
 * all five action types (CASCADE, RESTRICT, SET_NULL, SET_DEFAULT, NO_ACTION),
 * fallback chains, cycle detection, and depth limiting.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Object
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://OpenRegister.app
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects) Test class requires many collaborator mocks
 * @SuppressWarnings(PHPMD.TooManyPublicMethods)   Comprehensive coverage requires many test methods
 * @SuppressWarnings(PHPMD.ExcessiveClassLength)   Comprehensive test suite
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use OCA\OpenRegister\Db\MagicMapper\MagicIdentifierFind;
use OCA\OpenRegister\Service\Object\CascadeDeleteOrigin;
use OCA\OpenRegister\Db\AuditTrailMapper;
use OCA\OpenRegister\Kernel\Contracts\Core\Audit\IntegrityAuditEntry;
use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\AuditTrail;
use OCA\OpenRegister\Db\AuditTrail\AuditedChange;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Dto\DeletionAnalysis;
use OCA\OpenRegister\Exception\ReferentialIntegrityException;
use OCA\OpenRegister\Service\Object\RefusedDeletion;
use OCA\OpenRegister\Dto\DeletionEffects;
use OCA\OpenRegister\Service\Object\IntegrityCascadeControls;
use OCA\OpenRegister\Service\Object\IntegrityRelationIndex;
use OCA\OpenRegister\Service\Object\IntegrityStorage;
use OCA\OpenRegister\Service\Object\ReferentialIntegrityService;
use OCP\IDBConnection;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use OCA\OpenRegister\Service\Archival\ArchivalRetentionGuard;
use OCA\OpenRegister\Db\SchemaCatalog;
use OCA\OpenRegister\Db\MagicMapperInterface;

/**
 * Unit tests for ReferentialIntegrityService
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service
 */
class ReferentialIntegrityOnDeleteActionsTest extends TestCase {

	/**
	 * Service under test.
	 *
	 * @var ReferentialIntegrityService
	 */
	private ReferentialIntegrityService $service;

	/**
	 * Mock schema mapper.
	 *
	 * @var SchemaMapper&MockObject
	 */
	private SchemaMapper $schemaMapper;

	/**
	 * Mock object entity mapper.
	 *
	 * @var MagicMapper&MockObject
	 */
	private MagicMapper $objectMapper;

	/**
	 * Mock audit trail mapper.
	 *
	 * @var AuditTrailMapper&MockObject
	 */
	private AuditTrailMapper $auditTrailMapper;

	/**
	 * Mock register mapper.
	 *
	 * @var RegisterMapper&MockObject
	 */
	private RegisterMapper $registerMapper;

	/**
	 * Mock logger.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface $logger;

	/**
	 * Reflection for accessing private members.
	 *
	 * @var \ReflectionClass
	 */
	private \ReflectionClass $reflection;

	/**
	 * Set up test fixtures.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->schemaMapper = $this->createMock(SchemaMapper::class);
		$this->registerMapper = $this->createMock(RegisterMapper::class);
		$this->objectMapper = $this->createMock(MagicMapper::class);
		$this->auditTrailMapper = $this->createMock(AuditTrailMapper::class);
		$this->logger = $this->createMock(LoggerInterface::class);

		$this->service = new ReferentialIntegrityService(
			index: new IntegrityRelationIndex(catalog: new SchemaCatalog(registers: $this->registerMapper, schemas: $this->schemaMapper, tables: $this->createMock(MagicMapperInterface::class)), cacheFactory: $this->createNullCacheFactory()),
			storage: new IntegrityStorage(objectEntityMapper: $this->objectMapper, db: $this->createMock(IDBConnection::class)),
			controls: new IntegrityCascadeControls(auditTrailMapper: $this->auditTrailMapper, archivalGuard: $this->makeArchivalGuard()),
			logger: $this->logger
		);

		$this->reflection = new \ReflectionClass($this->service);
	}//end setUp()

	/**
	 * Build a cache factory whose cache never reports a hit.
	 *
	 * Keeps these tests exercising a freshly built relation index, which is the
	 * behaviour they were originally written against.
	 *
	 * @return \OCP\ICacheFactory
	 */
	private function createNullCacheFactory(): \OCP\ICacheFactory {
		$factory = $this->createMock(\OCP\ICacheFactory::class);
		$factory->method('createDistributed')
			->willReturn($this->createMock(\OCP\ICache::class));

		return $factory;
	}//end createNullCacheFactory()

	// ─── Helper methods ──────────────────────────────────────────────

	/**
	 * Create a real Schema entity with given properties.
	 *
	 * Uses real Schema instances (not mocks) because Nextcloud Entity
	 * uses __call magic for getters/setters which PHPUnit cannot mock.
	 *
	 * @param int $id Schema ID.
	 * @param string $slug Schema slug.
	 * @param array|null $properties Schema properties array.
	 * @param array $required Required property names.
	 * @param string|null $uuid Schema UUID.
	 *
	 * @return Schema
	 */
	private function createTestSchema(
		int $id,
		string $slug,
		?array $properties = null,
		array $required = [],
		?string $uuid = null,
	): Schema {
		$schema = new Schema();
		$schema->setId($id);
		$schema->setSlug($slug);
		$schema->setUuid($uuid ?? "uuid-schema-{$id}");
		$schema->setProperties($properties);
		$schema->setRequired($required);
		return $schema;
	}//end createTestSchema()

	/**
	 * Create a real ObjectEntity with given values.
	 *
	 * Uses real ObjectEntity instances (not mocks) because Nextcloud Entity
	 * uses __call magic for getters/setters which PHPUnit cannot mock.
	 *
	 * @param string $uuid Object UUID.
	 * @param string $schema Schema ID.
	 * @param array $object Object data.
	 * @param array|null $deleted Deleted metadata (null = not deleted).
	 *
	 * @return ObjectEntity
	 */
	private function createTestObject(
		string $uuid,
		string $schema,
		array $object = [],
		?array $deleted = null,
	): ObjectEntity {
		$entity = new ObjectEntity();
		$entity->setUuid($uuid);
		$entity->setSchema($schema);
		$entity->setObject($object);
		if ($deleted !== null) {
			$entity->setDeleted($deleted);
		}

		return $entity;
	}//end createTestObject()

	/**
	 * Invoke a private method on the service.
	 *
	 * @param string $methodName Method name.
	 * @param array $args Arguments.
	 *
	 * @return mixed Return value.
	 */
	private function invokePrivate(string $methodName, array $args = []): mixed {
		$method = $this->reflection->getMethod($methodName);
		$method->setAccessible(true);
		return $method->invokeArgs($this->service, $args);
	}//end invokePrivate()

	/**
	 * Set a private property on the service.
	 *
	 * @param string $name Property name.
	 * @param mixed $value Value to set.
	 *
	 * @return void
	 */
	private function setProperty(string $name, mixed $value): void {
		$property = $this->reflection->getProperty($name);
		$property->setAccessible(true);
		$property->setValue($this->service, $value);
	}//end setProperty()

	/**
	 * Set up schemas on the mapper mock and build the relation index.
	 *
	 * @param Schema[] $schemas Array of Schema objects.
	 *
	 * @return void
	 */
	private function setupSchemas(array $schemas): void {
		$this->schemaMapper->method('findAll')->willReturn($schemas);
		// Force index rebuild.
		$this->setProperty('relationIndex', null);
		$this->setProperty('schemaCache', null);
	}//end setupSchemas()

	// ─── Relation index building tests ───────────────────────────────

	/**
	 * Test that ensureRelationIndex builds index from schemas with onDelete.
	 *
	 * @return void
	 */
	public function testEnsureRelationIndexBuildsFromSchemas(): void {
		$personSchema = $this->createTestSchema(1, 'person');
		$contactSchema = $this->createTestSchema(
			id: 2,
			slug: 'contact-detail',
			properties: [
				'person' => [
					'type' => 'string',
					'$ref' => '1',
					'onDelete' => 'CASCADE',
				],
			]
		);

		$this->setupSchemas([$personSchema, $contactSchema]);

		$result = $this->service->hasIncomingOnDeleteReferences('1');
		$this->assertTrue($result);
	}//end testEnsureRelationIndexBuildsFromSchemas()

	/**
	 * Test that NO_ACTION schemas are excluded from the index.
	 *
	 * @return void
	 */
	public function testRelationIndexExcludesNoAction(): void {
		$personSchema = $this->createTestSchema(1, 'person');
		$logSchema = $this->createTestSchema(
			id: 2,
			slug: 'log',
			properties: [
				'user' => [
					'type' => 'string',
					'$ref' => '1',
					'onDelete' => 'NO_ACTION',
				],
			]
		);

		$this->setupSchemas([$personSchema, $logSchema]);

		$result = $this->service->hasIncomingOnDeleteReferences('1');
		$this->assertFalse($result);
	}//end testRelationIndexExcludesNoAction()

	/**
	 * Test that schemas without onDelete are excluded from the index.
	 *
	 * @return void
	 */
	public function testRelationIndexExcludesNoOnDelete(): void {
		$personSchema = $this->createTestSchema(1, 'person');
		$logSchema = $this->createTestSchema(
			id: 2,
			slug: 'log',
			properties: [
				'user' => [
					'type' => 'string',
					'$ref' => '1',
					// No onDelete configured.
				],
			]
		);

		$this->setupSchemas([$personSchema, $logSchema]);

		$result = $this->service->hasIncomingOnDeleteReferences('1');
		$this->assertFalse($result);
	}//end testRelationIndexExcludesNoOnDelete()

	/**
	 * Test that array $ref (items.$ref) is handled correctly.
	 *
	 * @return void
	 */
	public function testRelationIndexHandlesArrayRef(): void {
		$personSchema = $this->createTestSchema(1, 'person');
		$teamSchema = $this->createTestSchema(
			id: 2,
			slug: 'team',
			properties: [
				'members' => [
					'type' => 'array',
					'items' => ['$ref' => '1'],
					'onDelete' => 'CASCADE',
				],
			]
		);

		$this->setupSchemas([$personSchema, $teamSchema]);

		$result = $this->service->hasIncomingOnDeleteReferences('1');
		$this->assertTrue($result);
	}//end testRelationIndexHandlesArrayRef()

	/**
	 * Test slug-based $ref resolution.
	 *
	 * @return void
	 */
	public function testRelationIndexResolvesSlugRef(): void {
		$personSchema = $this->createTestSchema(1, 'person');
		$contactSchema = $this->createTestSchema(
			id: 2,
			slug: 'contact',
			properties: [
				'person' => [
					'type' => 'string',
					'$ref' => 'person',
					'onDelete' => 'RESTRICT',
				],
			]
		);

		$this->setupSchemas([$personSchema, $contactSchema]);

		$result = $this->service->hasIncomingOnDeleteReferences('1');
		$this->assertTrue($result);
	}//end testRelationIndexResolvesSlugRef()

	/**
	 * Test that multiple schemas referencing the same target are all indexed.
	 *
	 * @return void
	 */
	public function testMultipleSchemasReferencingSameTarget(): void {
		$personSchema = $this->createTestSchema(1, 'person');
		$contactSchema = $this->createTestSchema(
			id: 2,
			slug: 'contact',
			properties: [
				'person' => ['type' => 'string', '$ref' => '1', 'onDelete' => 'CASCADE'],
			]
		);
		$serviceSchema = $this->createTestSchema(
			id: 3,
			slug: 'service',
			properties: [
				'manager' => ['type' => 'string', '$ref' => '1', 'onDelete' => 'RESTRICT'],
			]
		);

		$this->setupSchemas([$personSchema, $contactSchema, $serviceSchema]);

		$this->assertTrue($this->service->hasIncomingOnDeleteReferences('1'));
	}//end testMultipleSchemasReferencingSameTarget()

	/**
	 * Test that index is cached and not rebuilt on second call.
	 *
	 * @return void
	 */
	public function testRelationIndexIsCached(): void {
		$personSchema = $this->createTestSchema(1, 'person');

		// findAll should only be called once.
		$this->schemaMapper->expects($this->once())
			->method('findAll')
			->willReturn([$personSchema]);

		$this->service->hasIncomingOnDeleteReferences('1');
		$this->service->hasIncomingOnDeleteReferences('1');
	}//end testRelationIndexIsCached()

	// ─── canDelete tests ─────────────────────────────────────────────

	/**
	 * Test canDelete returns empty analysis when object has no schema.
	 *
	 * @return void
	 */
	public function testCanDeleteNoSchema(): void {
		$object = $this->createTestObject('uuid-1', '999');
		$this->setupSchemas([]);

		$analysis = $this->service->canDelete($object);

		$this->assertTrue($analysis->deletable);
		$this->assertEmpty($analysis->cascadeTargets);
	}//end testCanDeleteNoSchema()

	/**
	 * Test canDelete returns empty analysis when no schemas reference this schema.
	 *
	 * @return void
	 */
	public function testCanDeleteNoIncomingReferences(): void {
		$personSchema = $this->createTestSchema(1, 'person');
		$this->setupSchemas([$personSchema]);

		$object = $this->createTestObject('person-uuid', '1');

		$analysis = $this->service->canDelete($object);

		$this->assertTrue($analysis->deletable);
		$this->assertEmpty($analysis->cascadeTargets);
	}//end testCanDeleteNoIncomingReferences()

	/**
	 * Test canDelete detects CASCADE dependent.
	 *
	 * @return void
	 */
	public function testCanDeleteDetectsCascade(): void {
		$personSchema = $this->createTestSchema(1, 'person');
		$contactSchema = $this->createTestSchema(
			id: 2,
			slug: 'contact',
			properties: [
				'person' => ['type' => 'string', '$ref' => '1', 'onDelete' => 'CASCADE'],
			]
		);

		$this->setupSchemas([$personSchema, $contactSchema]);

		$personObj = $this->createTestObject('person-uuid', '1');
		$contactObj = $this->createTestObject(
			'contact-uuid',
			'2',
			['person' => 'person-uuid']
		);

		$this->objectMapper->method('findByRelation')
			->willReturn([$contactObj]);

		$analysis = $this->service->canDelete($personObj);

		$this->assertTrue($analysis->deletable);
		$this->assertCount(1, $analysis->cascadeTargets);
		$this->assertSame('contact-uuid', $analysis->cascadeTargets[0]['objectUuid']);
	}//end testCanDeleteDetectsCascade()

	/**
	 * Test canDelete detects RESTRICT blocker.
	 *
	 * @return void
	 */
	public function testCanDeleteDetectsRestrict(): void {
		$personSchema = $this->createTestSchema(1, 'person');
		$serviceSchema = $this->createTestSchema(
			id: 2,
			slug: 'service',
			properties: [
				'manager' => ['type' => 'string', '$ref' => '1', 'onDelete' => 'RESTRICT'],
			]
		);

		$this->setupSchemas([$personSchema, $serviceSchema]);

		$personObj = $this->createTestObject('person-uuid', '1');
		$serviceObj = $this->createTestObject(
			'service-uuid',
			'2',
			['manager' => 'person-uuid']
		);

		$this->objectMapper->method('findByRelation')
			->willReturn([$serviceObj]);

		$analysis = $this->service->canDelete($personObj);

		$this->assertFalse($analysis->deletable);
		$this->assertCount(1, $analysis->blockers);
		$this->assertSame('RESTRICT', $analysis->blockers[0]['action']);
		$this->assertSame('service-uuid', $analysis->blockers[0]['objectUuid']);
	}//end testCanDeleteDetectsRestrict()

	/**
	 * Three orders whose assignee is person-1 under RESTRICT give three blockers,
	 * each naming the order, its schema, the property and the action.
	 *
	 * @spec openspec/specs/referential-integrity/spec.md#scenario-configure-restrict
	 *
	 * @return void
	 */
	public function testThreeRestrictingOrdersGiveThreeNamedBlockers(): void {
		$personSchema = $this->createTestSchema(1, 'person');
		$orderSchema = $this->createTestSchema(
			id: 2,
			slug: 'order',
			properties: [
				'assignee' => ['type' => 'string', '$ref' => '1', 'onDelete' => 'RESTRICT'],
			]
		);
		$this->setupSchemas([$personSchema, $orderSchema]);

		$orders = [
			$this->createTestObject('order-1', '2', ['assignee' => 'person-1']),
			$this->createTestObject('order-2', '2', ['assignee' => 'person-1']),
			$this->createTestObject('order-3', '2', ['assignee' => 'person-1']),
		];
		$this->objectMapper->method('findByRelation')->willReturn($orders);

		$analysis = $this->service->canDelete($this->createTestObject('person-1', '1'));

		$this->assertFalse($analysis->deletable);
		$this->assertCount(3, $analysis->blockers);
		$this->assertSame(['order-1', 'order-2', 'order-3'], array_column($analysis->blockers, 'objectUuid'));
		foreach ($analysis->blockers as $blocker) {
			$this->assertSame('2', (string) $blocker['schema']);
			$this->assertSame('assignee', $blocker['property']);
			$this->assertSame('RESTRICT', $blocker['action']);
		}

		// The 409 body the controller answers carries that same list.
		$body = (new ReferentialIntegrityException($analysis))->toResponseBody();
		$this->assertSame('DELETION_BLOCKED', $body['error']);
		$this->assertSame($analysis->blockers, $body['blockers']);
	}//end testThreeRestrictingOrdersGiveThreeNamedBlockers()

	/**
	 * Three restricting orders block the deletion, and the audit entry names the object that was NOT deleted, the blockers and the reason.
	 *
	 * @spec openspec/specs/deletion-audit-trail/spec.md#scenario-deletion-blocked-by-restrict
	 *
	 * @return void
	 */
	public function testARestrictBlockIsAuditedOnTheObjectThatWasNotDeleted(): void {
		$personSchema = $this->createTestSchema(1, 'person');
		$orderSchema = $this->createTestSchema(
			id: 2,
			slug: 'order',
			properties: ['assignee' => ['type' => 'string', '$ref' => '1', 'onDelete' => 'RESTRICT']]
		);
		$this->setupSchemas([$personSchema, $orderSchema]);
		$this->objectMapper->method('findByRelation')->willReturn(
			[
				$this->createTestObject('order-1', '2', ['assignee' => 'person-1']),
				$this->createTestObject('order-2', '2', ['assignee' => 'person-1']),
				$this->createTestObject('order-3', '2', ['assignee' => 'person-1']),
			]
		);
		$analysis = $this->service->canDelete($this->createTestObject('person-1', '1'));
		$this->assertFalse($analysis->deletable);

		$recorded = null;
		$this->auditTrailMapper->expects($this->once())->method('recordIntegrityAction')->willReturnCallback(
			static function (IntegrityAuditEntry $entry) use (&$recorded): AuditTrail {
				$recorded = $entry;

				return new AuditTrail();
			}
		);

		$this->service->logRestrictBlock(new RefusedDeletion(objectUuid: 'person-1', schemaId: '1', userId: 'admin'), $analysis);

		$this->assertSame('referential_integrity.restrict_blocked', $recorded->action);
		$this->assertSame('person-1', $recorded->objectUuid);
		$changed = $recorded->changed;
		$this->assertSame(3, $changed['blockerCount']);
		$this->assertSame('2', (string)$changed['blockerSchema']);
		$this->assertSame('assignee', $changed['blockerProperty']);
		$this->assertSame('RESTRICT constraint prevents deletion', $changed['reason']);
	}//end testARestrictBlockIsAuditedOnTheObjectThatWasNotDeleted()

	/**
	 * A self-referencing category tree cascades all the way down, and a child that
	 * also points back up the chain is not processed twice.
	 *
	 * @spec openspec/specs/referential-integrity/spec.md#scenario-self-referencing-schema
	 *
	 * @return void
	 */
	public function testASelfReferencingTreeCascadesEveryDescendantOnce(): void {
		$category = $this->createTestSchema(
			id: 1,
			slug: 'category',
			properties: [
				'parentCategory' => ['type' => 'string', '$ref' => '1', 'onDelete' => 'CASCADE'],
			]
		);
		$this->setupSchemas([$category]);

		// The chain closes: root itself points at child-3, so the walk reaches root again from child-3.
		$root = $this->createTestObject('root', '1', ['parentCategory' => 'child-3']);
		$child1 = $this->createTestObject('child-1', '1', ['parentCategory' => 'root']);
		$child2 = $this->createTestObject('child-2', '1', ['parentCategory' => 'child-1']);
		$child3 = $this->createTestObject('child-3', '1', ['parentCategory' => 'child-2']);
		$children = ['root' => [$child1], 'child-1' => [$child2], 'child-2' => [$child3], 'child-3' => [$root]];

		$walked = [];
		$this->objectMapper->method('findByRelation')->willReturnCallback(
			function (string $search) use ($children, &$walked): array {
				$walked[] = $search;
				return ($children[$search] ?? []);
			}
		);

		$analysis = $this->service->canDelete($root);
		$this->assertSame(['root', 'child-1', 'child-2', 'child-3'], $walked, 'each node is walked once: the visited set stops child-3 being re-processed');

		$this->assertTrue($analysis->deletable);
		$counts = array_count_values(array_column($analysis->cascadeTargets, 'objectUuid'));
		foreach (['child-1', 'child-2', 'child-3'] as $descendant) {
			$this->assertSame(1, ($counts[$descendant] ?? 0), $descendant.' must cascade exactly once');
		}
	}//end testASelfReferencingTreeCascadesEveryDescendantOnce()

	/**
	 * Test canDelete with SET_NULL on non-required property.
	 *
	 * @return void
	 */
	public function testCanDeleteSetNullNonRequired(): void {
		$personSchema = $this->createTestSchema(1, 'person');
		$orderSchema = $this->createTestSchema(
			id: 2,
			slug: 'order',
			properties: [
				'coupon' => ['type' => 'string', '$ref' => '1', 'onDelete' => 'SET_NULL'],
			],
			required: []
		);

		$this->setupSchemas([$personSchema, $orderSchema]);

		$personObj = $this->createTestObject('person-uuid', '1');
		$orderObj = $this->createTestObject(
			'order-uuid',
			'2',
			['coupon' => 'person-uuid']
		);

		$this->objectMapper->method('findByRelation')
			->willReturn([$orderObj]);

		$analysis = $this->service->canDelete($personObj);

		$this->assertTrue($analysis->deletable);
		$this->assertCount(1, $analysis->nullifyTargets);
		$this->assertSame('order-uuid', $analysis->nullifyTargets[0]['objectUuid']);
	}//end testCanDeleteSetNullNonRequired()

	/**
	 * Test SET_NULL on required property falls back to RESTRICT.
	 *
	 * @return void
	 */
	public function testCanDeleteSetNullOnRequiredFallsBackToRestrict(): void {
		$personSchema = $this->createTestSchema(1, 'person');
		$orderSchema = $this->createTestSchema(
			id: 2,
			slug: 'order',
			properties: [
				'coupon' => ['type' => 'string', '$ref' => '1', 'onDelete' => 'SET_NULL'],
			],
			required: ['coupon']
		);

		$this->setupSchemas([$personSchema, $orderSchema]);

		$personObj = $this->createTestObject('person-uuid', '1');
		$orderObj = $this->createTestObject(
			'order-uuid',
			'2',
			['coupon' => 'person-uuid']
		);

		$this->objectMapper->method('findByRelation')
			->willReturn([$orderObj]);

		$analysis = $this->service->canDelete($personObj);

		$this->assertFalse($analysis->deletable);
		$this->assertCount(1, $analysis->blockers);
		$this->assertSame('RESTRICT', $analysis->blockers[0]['action']);
		$this->assertEmpty($analysis->nullifyTargets);
	}//end testCanDeleteSetNullOnRequiredFallsBackToRestrict()

	/**
	 * Test SET_DEFAULT with a default value defined.
	 *
	 * @return void
	 */
	public function testCanDeleteSetDefaultWithDefault(): void {
		$personSchema = $this->createTestSchema(1, 'person');
		$taskSchema = $this->createTestSchema(
			id: 2,
			slug: 'task',
			properties: [
				'assignee' => [
					'type' => 'string',
					'$ref' => '1',
					'onDelete' => 'SET_DEFAULT',
					'default' => 'unassigned-uuid',
				],
			]
		);

		$this->setupSchemas([$personSchema, $taskSchema]);

		$personObj = $this->createTestObject('person-uuid', '1');
		$taskObj = $this->createTestObject(
			'task-uuid',
			'2',
			['assignee' => 'person-uuid']
		);

		$this->objectMapper->method('findByRelation')
			->willReturn([$taskObj]);

		$analysis = $this->service->canDelete($personObj);

		$this->assertTrue($analysis->deletable);
		$this->assertCount(1, $analysis->defaultTargets);
		$this->assertSame('unassigned-uuid', $analysis->defaultTargets[0]['defaultValue']);
	}//end testCanDeleteSetDefaultWithDefault()

	/**
	 * Test SET_DEFAULT without default value falls back to SET_NULL.
	 *
	 * @return void
	 */
	public function testCanDeleteSetDefaultNoDefaultFallsToSetNull(): void {
		$personSchema = $this->createTestSchema(1, 'person');
		$taskSchema = $this->createTestSchema(
			id: 2,
			slug: 'task',
			properties: [
				'assignee' => [
					'type' => 'string',
					'$ref' => '1',
					'onDelete' => 'SET_DEFAULT',
					// No default value.
				],
			],
			required: []
		);

		$this->setupSchemas([$personSchema, $taskSchema]);

		$personObj = $this->createTestObject('person-uuid', '1');
		$taskObj = $this->createTestObject(
			'task-uuid',
			'2',
			['assignee' => 'person-uuid']
		);

		$this->objectMapper->method('findByRelation')
			->willReturn([$taskObj]);

		$analysis = $this->service->canDelete($personObj);

		$this->assertTrue($analysis->deletable);
		$this->assertCount(1, $analysis->nullifyTargets);
		$this->assertEmpty($analysis->defaultTargets);
	}//end testCanDeleteSetDefaultNoDefaultFallsToSetNull()

	/**
	 * Test SET_DEFAULT without default on required property falls to RESTRICT.
	 *
	 * @return void
	 */
	public function testCanDeleteSetDefaultNoDefaultRequiredFallsToRestrict(): void {
		$personSchema = $this->createTestSchema(1, 'person');
		$taskSchema = $this->createTestSchema(
			id: 2,
			slug: 'task',
			properties: [
				'assignee' => [
					'type' => 'string',
					'$ref' => '1',
					'onDelete' => 'SET_DEFAULT',
				],
			],
			required: ['assignee']
		);

		$this->setupSchemas([$personSchema, $taskSchema]);

		$personObj = $this->createTestObject('person-uuid', '1');
		$taskObj = $this->createTestObject(
			'task-uuid',
			'2',
			['assignee' => 'person-uuid']
		);

		$this->objectMapper->method('findByRelation')
			->willReturn([$taskObj]);

		$analysis = $this->service->canDelete($personObj);

		$this->assertFalse($analysis->deletable);
		$this->assertCount(1, $analysis->blockers);
		$this->assertSame('RESTRICT', $analysis->blockers[0]['action']);
	}//end testCanDeleteSetDefaultNoDefaultRequiredFallsToRestrict()

	/**
	 * Test RESTRICT with no actual dependents allows deletion.
	 *
	 * @return void
	 */
	public function testCanDeleteRestrictWithNoDependentsAllowsDeletion(): void {
		$personSchema = $this->createTestSchema(1, 'person');
		$serviceSchema = $this->createTestSchema(
			id: 2,
			slug: 'service',
			properties: [
				'manager' => ['type' => 'string', '$ref' => '1', 'onDelete' => 'RESTRICT'],
			]
		);

		$this->setupSchemas([$personSchema, $serviceSchema]);

		$personObj = $this->createTestObject('person-uuid', '1');

		// No objects reference this person.
		$this->objectMapper->method('findByRelation')
			->willReturn([]);

		$analysis = $this->service->canDelete($personObj);

		$this->assertTrue($analysis->deletable);
		$this->assertEmpty($analysis->blockers);
	}//end testCanDeleteRestrictWithNoDependentsAllowsDeletion()

	/**
	 * Test chained CASCADE: A → B (CASCADE) → C (CASCADE).
	 *
	 * @return void
	 */
	public function testCanDeleteChainedCascade(): void {
		$personSchema = $this->createTestSchema(1, 'person');
		$contactSchema = $this->createTestSchema(
			id: 2,
			slug: 'contact',
			properties: [
				'person' => ['type' => 'string', '$ref' => '1', 'onDelete' => 'CASCADE'],
			]
		);
		$phoneSchema = $this->createTestSchema(
			id: 3,
			slug: 'phone',
			properties: [
				'contact' => ['type' => 'string', '$ref' => '2', 'onDelete' => 'CASCADE'],
			]
		);

		$this->setupSchemas([$personSchema, $contactSchema, $phoneSchema]);

		$personObj = $this->createTestObject('person-uuid', '1');
		$contactObj = $this->createTestObject('contact-uuid', '2', ['person' => 'person-uuid']);
		$phoneObj = $this->createTestObject('phone-uuid', '3', ['contact' => 'contact-uuid']);

		// First call (for person-uuid): returns contactObj.
		// Second call (for contact-uuid, recursion): returns phoneObj.
		$this->objectMapper->method('findByRelation')
			->willReturnCallback(
				function (string $search) use ($contactObj, $phoneObj) {
					if ($search === 'person-uuid') {
						return [$contactObj];
					}

					if ($search === 'contact-uuid') {
						return [$phoneObj];
					}

					return [];
				}
			);

		$analysis = $this->service->canDelete($personObj);

		$this->assertTrue($analysis->deletable);
		$this->assertCount(2, $analysis->cascadeTargets);
	}//end testCanDeleteChainedCascade()

	/**
	 * Chain cascade deletion across multiple levels: person -> order
	 * (CASCADE) -> order-line (CASCADE). Deleting person-1 analyses the order
	 * AND both of its lines as cascade targets, every one of them gets its
	 * own cascade_delete audit entry, and each entry's trigger traces back to
	 * the ROOT person-1, not to the order that pulled the lines in. The count
	 * DeleteObject::getLastCascadeCount() reports is these targets
	 * (DeleteObjectCascadeCountingTest pins cascadeCount over the analysis).
	 *
	 * @return void
	 *
	 * @spec openspec/specs/deletion-audit-trail/spec.md#scenario-chain-cascade-deletion-across-multiple-levels
	 */
	public function testAChainCascadeAuditsEveryLevelAgainstTheRootTrigger(): void {
		$personSchema = $this->createTestSchema(1, 'person');
		$orderSchema = $this->createTestSchema(
			id: 2,
			slug: 'order',
			properties: ['assignee' => ['type' => 'string', '$ref' => '1', 'onDelete' => 'CASCADE']]
		);
		$lineSchema = $this->createTestSchema(
			id: 3,
			slug: 'order-line',
			properties: ['order' => ['type' => 'string', '$ref' => '2', 'onDelete' => 'CASCADE']]
		);
		$this->setupSchemas([$personSchema, $orderSchema, $lineSchema]);

		$person = $this->createTestObject('person-1', '1');
		$order = $this->createTestObject('order-1', '2', ['assignee' => 'person-1']);
		$lineA = $this->createTestObject('line-1', '3', ['order' => 'order-1']);
		$lineB = $this->createTestObject('line-2', '3', ['order' => 'order-1']);
		$this->objectMapper->method('findByRelation')->willReturnCallback(
			static fn (string $search): array => ['person-1' => [$order], 'order-1' => [$lineA, $lineB]][$search] ?? []
		);

		$analysis = $this->service->canDelete($person);
		$this->assertTrue($analysis->deletable);
		$this->assertEqualsCanonicalizing(['order-1', 'line-1', 'line-2'], array_column($analysis->cascadeTargets, 'objectUuid'));

		$this->registerMapper->method('find')->willReturn(new Register());
		$this->schemaMapper->method('find')->willReturn(new Schema());
		$this->objectMapper->method('deleteObjects')->willReturnCallback(static fn (array $uuids): array => ['deleted' => $uuids]);
		$this->objectMapper->method('findAcross')->willReturn([]);
		$entries = [];
		$this->auditTrailMapper->method('recordIntegrityAction')->willReturnCallback(
			function (IntegrityAuditEntry $entry) use (&$entries): AuditTrail {
				$entries[] = $entry;
				return new AuditTrail();
			}
		);

		$this->service->applyDeletionActions(
			analysis: $analysis,
			origin: new CascadeDeleteOrigin(userId: 'admin', root: new \OCA\OpenRegister\Service\Object\CascadeRoot(uuid: 'person-1', schemaSlug: 'person'), organisationId: null)
		);

		$this->assertEqualsCanonicalizing(['order-1', 'line-1', 'line-2'], array_map(static fn (IntegrityAuditEntry $e): string => $e->objectUuid, $entries));
		foreach ($entries as $entry) {
			$this->assertSame('referential_integrity.cascade_delete', $entry->action);
			$this->assertSame('person-1', $entry->changed['triggerObject']);
			$this->assertSame('person', $entry->changed['triggerSchema']);
		}
	}//end testAChainCascadeAuditsEveryLevelAgainstTheRootTrigger()

	/**
	 * Test chained CASCADE into RESTRICT blocks deletion.
	 *
	 * @return void
	 */
	public function testCanDeleteChainedCascadeIntoRestrict(): void {
		$personSchema = $this->createTestSchema(1, 'person');
		$contactSchema = $this->createTestSchema(
			id: 2,
			slug: 'contact',
			properties: [
				'person' => ['type' => 'string', '$ref' => '1', 'onDelete' => 'CASCADE'],
			]
		);
		$auditSchema = $this->createTestSchema(
			id: 3,
			slug: 'audit',
			properties: [
				'contact' => ['type' => 'string', '$ref' => '2', 'onDelete' => 'RESTRICT'],
			]
		);

		$this->setupSchemas([$personSchema, $contactSchema, $auditSchema]);

		$personObj = $this->createTestObject('person-uuid', '1');
		$contactObj = $this->createTestObject('contact-uuid', '2', ['person' => 'person-uuid']);
		$auditObj = $this->createTestObject('audit-uuid', '3', ['contact' => 'contact-uuid']);

		$this->objectMapper->method('findByRelation')
			->willReturnCallback(
				function (string $search) use ($contactObj, $auditObj) {
					if ($search === 'person-uuid') {
						return [$contactObj];
					}

					if ($search === 'contact-uuid') {
						return [$auditObj];
					}

					return [];
				}
			);

		$analysis = $this->service->canDelete($personObj);

		$this->assertFalse($analysis->deletable);
		$this->assertCount(1, $analysis->blockers);
		$this->assertSame('audit-uuid', $analysis->blockers[0]['objectUuid']);
	}//end testCanDeleteChainedCascadeIntoRestrict()

	/**
	 * Test that already soft-deleted dependents are skipped.
	 *
	 * @return void
	 */
	public function testCanDeleteSkipsAlreadyDeletedDependents(): void {
		$personSchema = $this->createTestSchema(1, 'person');
		$serviceSchema = $this->createTestSchema(
			id: 2,
			slug: 'service',
			properties: [
				'manager' => ['type' => 'string', '$ref' => '1', 'onDelete' => 'RESTRICT'],
			]
		);

		$this->setupSchemas([$personSchema, $serviceSchema]);

		$personObj = $this->createTestObject('person-uuid', '1');
		$serviceObj = $this->createTestObject(
			'service-uuid',
			'2',
			['manager' => 'person-uuid'],
			['deletedBy' => 'admin', 'deletedAt' => '2024-01-01']
		);

		$this->objectMapper->method('findByRelation')
			->willReturn([$serviceObj]);

		$analysis = $this->service->canDelete($personObj);

		// Soft-deleted dependent should be skipped — no blocker.
		$this->assertTrue($analysis->deletable);
		$this->assertEmpty($analysis->blockers);
	}//end testCanDeleteSkipsAlreadyDeletedDependents()

	/**
	 * A dependent that is already soft-deleted is not a cascade target, so
	 * deleting its parent neither re-deletes it nor writes a second audit entry.
	 *
	 * @spec openspec/specs/deletion-audit-trail/spec.md#scenario-skip-already-soft-deleted-objects-during-cascade
	 *
	 * @return void
	 */
	public function testACascadeSkipsAnAlreadySoftDeletedDependent(): void {
		$personSchema = $this->createTestSchema(1, 'person');
		$orderSchema = $this->createTestSchema(
			id: 2,
			slug: 'order',
			properties: [
				'assignee' => ['type' => 'string', '$ref' => '1', 'onDelete' => 'CASCADE'],
			]
		);

		$this->setupSchemas([$personSchema, $orderSchema]);

		$person = $this->createTestObject('person-1', '1');
		$live   = $this->createTestObject('order-1', '2', ['assignee' => 'person-1']);
		$gone   = $this->createTestObject('order-2', '2', ['assignee' => 'person-1'], ['deletedBy' => 'admin', 'deletedAt' => '2024-01-01']);

		$this->objectMapper->method('findByRelation')->willReturn([$live, $gone]);

		$analysis = $this->service->canDelete($person);

		$this->assertTrue($analysis->deletable);
		$targets = array_map(static fn (array $target): string => $target['objectUuid'], $analysis->cascadeTargets);
		$this->assertContains('order-1', $targets);
		$this->assertNotContains('order-2', $targets);
	}//end testACascadeSkipsAnAlreadySoftDeletedDependent()

	/**
	 * Test circular reference detection prevents infinite recursion.
	 *
	 * @return void
	 */
	public function testCanDeleteCircularReferenceDetection(): void {
		$schemaA = $this->createTestSchema(
			id: 1,
			slug: 'schema-a',
			properties: [
				'refB' => ['type' => 'string', '$ref' => '2', 'onDelete' => 'CASCADE'],
			]
		);
		$schemaB = $this->createTestSchema(
			id: 2,
			slug: 'schema-b',
			properties: [
				'refA' => ['type' => 'string', '$ref' => '1', 'onDelete' => 'CASCADE'],
			]
		);

		$this->setupSchemas([$schemaA, $schemaB]);

		$objA = $this->createTestObject('uuid-a', '1', ['refB' => 'uuid-b']);
		$objB = $this->createTestObject('uuid-b', '2', ['refA' => 'uuid-a']);

		$this->objectMapper->method('findByRelation')
			->willReturnCallback(
				function (string $search) use ($objA, $objB) {
					if ($search === 'uuid-a') {
						return [$objB];
					}

					if ($search === 'uuid-b') {
						return [$objA];
					}

					return [];
				}
			);

		// Should not infinite loop — cycle detection kicks in.
		$analysis = $this->service->canDelete($objA);

		$this->assertTrue($analysis->deletable);
		// objB should be in cascade targets but objA should NOT be revisited.
		$this->assertNotEmpty($analysis->cascadeTargets);
	}//end testCanDeleteCircularReferenceDetection()

	/**
	 * Test mixed action types: CASCADE + SET_NULL + RESTRICT.
	 *
	 * @return void
	 */
	public function testCanDeleteMixedActionTypes(): void {
		$personSchema = $this->createTestSchema(1, 'person');
		$contactSchema = $this->createTestSchema(
			id: 2,
			slug: 'contact',
			properties: [
				'person' => ['type' => 'string', '$ref' => '1', 'onDelete' => 'CASCADE'],
			]
		);
		$orderSchema = $this->createTestSchema(
			id: 3,
			slug: 'order',
			properties: [
				'assignee' => ['type' => 'string', '$ref' => '1', 'onDelete' => 'SET_NULL'],
			],
			required: []
		);
		$serviceSchema = $this->createTestSchema(
			id: 4,
			slug: 'service',
			properties: [
				'manager' => ['type' => 'string', '$ref' => '1', 'onDelete' => 'RESTRICT'],
			]
		);

		$this->setupSchemas([$personSchema, $contactSchema, $orderSchema, $serviceSchema]);

		$personObj = $this->createTestObject('person-uuid', '1');
		$contactObj = $this->createTestObject('contact-uuid', '2', ['person' => 'person-uuid']);
		$orderObj = $this->createTestObject('order-uuid', '3', ['assignee' => 'person-uuid']);
		$serviceObj = $this->createTestObject('service-uuid', '4', ['manager' => 'person-uuid']);

		$this->objectMapper->method('findByRelation')
			->willReturn([$contactObj, $orderObj, $serviceObj]);

		$analysis = $this->service->canDelete($personObj);

		// RESTRICT blocks it.
		$this->assertFalse($analysis->deletable);
		$this->assertNotEmpty($analysis->blockers);
		// But CASCADE and SET_NULL are still reported.
		$this->assertNotEmpty($analysis->cascadeTargets);
		$this->assertNotEmpty($analysis->nullifyTargets);
	}//end testCanDeleteMixedActionTypes()

	/**
	 * Deleting a person cascades to the order that references it, and the order's audit row carries the cascade context.
	 *
	 * @spec openspec/specs/deletion-audit-trail/spec.md#scenario-single-cascade-deletion
	 *
	 * @return void
	 */
	public function testACascadedOrderIsAuditedWithItsCascadeContext(): void {
		$personSchema = $this->createTestSchema(1, 'person');
		$orderSchema  = $this->createTestSchema(id: 2, slug: 'order', properties: ['assignee' => ['type' => 'string', '$ref' => '1', 'onDelete' => 'CASCADE']]);
		$this->setupSchemas([$personSchema, $orderSchema]);
		$orderObj = $this->createTestObject('order-1', '2', ['assignee' => 'person-1']);
		$this->objectMapper->method('findByRelation')->willReturn([$orderObj]);
		$analysis = $this->service->canDelete($this->createTestObject('person-1', '1'));
		$this->assertSame(['order-1'], array_column($analysis->cascadeTargets, 'objectUuid'));

		$this->registerMapper->method('find')->willReturn(new Register());
		$this->schemaMapper->method('find')->willReturn(new Schema());
		$this->objectMapper->method('findStoredAcrossAllMagicTables')->willReturn([$orderObj]);
		$this->objectMapper->method('softDeleteMultipleObjectEntities')->willReturnArgument(0);
		$this->objectMapper->method('deleteObjects')->willReturnCallback(static fn (array $uuids): array => ['deleted' => $uuids]);
		$changes = [];
		$this->auditTrailMapper->method('buildEntry')->willReturnCallback(
			function (AuditedChange $change) use (&$changes): AuditTrail {
				$changes[] = $change;
				$row = new AuditTrail();
				$row->setUuid('row-' . count($changes));

				return $row;
			}
		);
		$this->auditTrailMapper->method('insertAuditTrails')->willReturnArgument(0);
		$this->auditTrailMapper->method('insert')->willReturnArgument(0);

		$this->service->applyDeletionActions(
			analysis: $analysis,
			origin: new CascadeDeleteOrigin(userId: 'admin', root: new \OCA\OpenRegister\Service\Object\CascadeRoot(uuid: 'person-1', schemaSlug: 'person'), organisationId: null)
		);

		$this->assertCount(1, $changes);
		$this->assertSame('referential_integrity.cascade_delete', $changes[0]->action);
		$this->assertSame('order-1', $changes[0]->old?->getUuid());
		$context = $changes[0]->details->cascadeContext;
		$this->assertSame('person-1', $context['triggerObject']);
		$this->assertSame('person', $context['triggerSchema']);
		$this->assertSame('assignee', $context['property']);
	}//end testACascadedOrderIsAuditedWithItsCascadeContext()

	/**
	 * CASCADE orders and NO_ACTION tasks: only the order is a target and only the order is written or audited.
	 *
	 * @spec openspec/specs/deletion-audit-trail/spec.md#scenario-mixed-actions-include-no_action-properties
	 * @e2e deletion-audit-trail::mixed-actions-include-no-action-properties
	 *
	 * @return void
	 */
	public function testANoActionDependentIsNeitherTouchedNorAudited(): void {
		$personSchema = $this->createTestSchema(1, 'person');
		$orderSchema  = $this->createTestSchema(id: 2, slug: 'order', properties: ['person' => ['type' => 'string', '$ref' => '1', 'onDelete' => 'CASCADE']]);
		$taskSchema   = $this->createTestSchema(id: 3, slug: 'task', properties: ['person' => ['type' => 'string', '$ref' => '1', 'onDelete' => 'NO_ACTION']]);
		$this->setupSchemas([$personSchema, $orderSchema, $taskSchema]);

		$personObj = $this->createTestObject('person-uuid', '1');
		$orderObj  = $this->createTestObject('order-uuid', '2', ['person' => 'person-uuid']);
		$taskObj   = $this->createTestObject('task-uuid', '3', ['person' => 'person-uuid']);
		$this->objectMapper->method('findByRelation')->willReturn([$orderObj, $taskObj]);

		$analysis = $this->service->canDelete($personObj);

		$this->assertTrue($analysis->deletable);
		$this->assertSame(['order-uuid'], array_column($analysis->cascadeTargets, 'objectUuid'));
		$this->assertSame([], $analysis->nullifyTargets);
		$this->assertSame([], $analysis->defaultTargets);

		$this->registerMapper->method('find')->willReturn(new Register());
		$this->schemaMapper->method('find')->willReturn(new Schema());
		$this->objectMapper->method('findStoredAcrossAllMagicTables')->willReturn([$orderObj]);
		$touched = [];
		$this->objectMapper->method('softDeleteMultipleObjectEntities')->willReturnCallback(
			function (array $entities) use (&$touched): array {
				foreach ($entities as $entity) {
					$touched[] = $entity->getUuid();
				}

				return $entities;
			}
		);
		$this->objectMapper->method('deleteObjects')->willReturnCallback(
			function (array $uuids) use (&$touched): array {
				$touched = array_merge($touched, $uuids);
				return ['deleted' => $uuids];
			}
		);
		$this->objectMapper->expects($this->never())->method('update');
		$audited = [];
		$this->auditTrailMapper->method('buildEntry')->willReturnCallback(
			function (AuditedChange $change) use (&$audited): AuditTrail {
				$audited[] = [$change->old?->getUuid(), $change->action];
				$row = new AuditTrail();
				$row->setUuid('row-' . count($audited));
				return $row;
			}
		);
		$this->auditTrailMapper->method('insertAuditTrails')->willReturnArgument(0);
		$this->auditTrailMapper->method('insert')->willReturnCallback(
			function (AuditTrail $row) use (&$audited): AuditTrail {
				$audited[] = [$row->getObjectUuid(), $row->getAction()];
				return $row;
			}
		);

		$this->service->applyDeletionActions(
			analysis: $analysis,
			origin: new CascadeDeleteOrigin(userId: 'admin', root: new \OCA\OpenRegister\Service\Object\CascadeRoot(uuid: 'person-uuid', schemaSlug: 'person'), organisationId: null)
		);

		$this->assertSame(['order-uuid'], $touched, 'the task keeps its now-broken reference');
		$this->assertSame([['order-uuid', 'referential_integrity.cascade_delete']], $audited);
	}//end testANoActionDependentIsNeitherTouchedNorAudited()

	// ─── hasIncomingOnDeleteReferences tests ──────────────────────────

	/**
	 * Test hasIncomingOnDeleteReferences returns false for unreferenced schema.
	 *
	 * @return void
	 */
	public function testHasIncomingReferencesReturnsFalseForUnreferenced(): void {
		$personSchema = $this->createTestSchema(1, 'person');
		$this->setupSchemas([$personSchema]);

		$this->assertFalse($this->service->hasIncomingOnDeleteReferences('1'));
	}//end testHasIncomingReferencesReturnsFalseForUnreferenced()

	/**
	 * Test hasIncomingOnDeleteReferences returns true for referenced schema.
	 *
	 * @return void
	 */
	public function testHasIncomingReferencesReturnsTrueForReferenced(): void {
		$personSchema = $this->createTestSchema(1, 'person');
		$contactSchema = $this->createTestSchema(
			id: 2,
			slug: 'contact',
			properties: [
				'person' => ['type' => 'string', '$ref' => '1', 'onDelete' => 'CASCADE'],
			]
		);

		$this->setupSchemas([$personSchema, $contactSchema]);

		$this->assertTrue($this->service->hasIncomingOnDeleteReferences('1'));
	}//end testHasIncomingReferencesReturnsTrueForReferenced()

	// ─── applyDeletionActions tests ──────────────────────────────────

	/**
	 * Test applyDeletionActions with empty analysis does nothing.
	 *
	 * @return void
	 */
	public function testApplyDeletionActionsEmptyAnalysis(): void {
		$analysis = DeletionAnalysis::empty();

		// Should not call any mapper methods.
		$this->objectMapper->expects($this->never())
			->method('findAcross');

		$this->service->applyDeletionActions(
			analysis: $analysis,
			origin: new CascadeDeleteOrigin(userId: 'admin', root: new \OCA\OpenRegister\Service\Object\CascadeRoot(uuid: 'root-uuid', schemaSlug: null), organisationId: null)
		);

		// No exception means success.
		$this->assertTrue(true);
	}//end testApplyDeletionActionsEmptyAnalysis()

	/**
	 * Test that applyDeletionActions processes targets in correct order.
	 *
	 * Order: SET_NULL → SET_DEFAULT → CASCADE.
	 *
	 * @return void
	 */
	public function testApplyDeletionActionsExecutionOrder(): void {
		$callOrder = [];

		$nullifyTarget = [
			'objectUuid' => 'null-uuid',
			'schema' => '2',
			'property' => 'ref',
			'isArray' => false,
			'sourceUuid' => 'root-uuid',
		];
		$defaultTarget = [
			'objectUuid' => 'default-uuid',
			'schema' => '3',
			'property' => 'ref',
			'defaultValue' => 'fallback',
		];
		$cascadeTarget = [
			'objectUuid' => 'cascade-uuid',
			'schema' => '4',
			'property' => 'ref',
			'chain' => [],
		];

		$analysis = new DeletionAnalysis(
			deletable: true,
			effects: new DeletionEffects(cascadeTargets: [$cascadeTarget], nullifyTargets: [$nullifyTarget], defaultTargets: [$defaultTarget])
		);

		// Create real entities for findAcrossAllSources results.
		$nullObj = $this->createTestObject('null-uuid', '2', ['ref' => 'root-uuid']);
		$defaultObj = $this->createTestObject('default-uuid', '3', ['ref' => 'root-uuid']);
		$cascadeObj = $this->createTestObject('cascade-uuid', '4', ['ref' => 'root-uuid']);

		$mockRegister = new Register();
		$mockSchema = new Schema();

		$this->objectMapper->method('findAcross')
			->willReturnCallback(
				function (MagicIdentifierFind $find) use (&$callOrder, $nullObj, $defaultObj, $cascadeObj, $mockRegister, $mockSchema) {
					$identifier = $find->identifier;
					$callOrder[] = $identifier;
					$objMap = [
						'null-uuid' => $nullObj,
						'default-uuid' => $defaultObj,
						'cascade-uuid' => $cascadeObj,
					];
					return [
						'object' => $objMap[$identifier],
						'register' => $mockRegister,
						'schema' => $mockSchema,
					];
				}
			);

		$this->objectMapper->method('update')->willReturnArgument(0);

		// CASCADE now goes through applyBatchCascadeDelete which calls
		// registerMapper->find() + schemaMapper->find() + deleteObjects(),
		// not findAcrossAllSources. Track cascade via deleteObjects.
		$cascadeDeletedUuids = [];
		$this->registerMapper->method('find')->willReturn($mockRegister);
		$this->schemaMapper->method('find')->willReturn($mockSchema);
		$this->objectMapper->method('deleteObjects')
			->willReturnCallback(
				function (array $uuids) use (&$callOrder, &$cascadeDeletedUuids) {
					$cascadeDeletedUuids = array_merge($cascadeDeletedUuids, $uuids);
					// Track that cascade happened after SET_NULL and SET_DEFAULT.
					$callOrder[] = 'cascade-batch';
					return ['deleted' => $uuids];
				}
			);

		$this->service->applyDeletionActions(
			analysis: $analysis,
			origin: new CascadeDeleteOrigin(userId: 'admin', root: new \OCA\OpenRegister\Service\Object\CascadeRoot(uuid: 'root-uuid', schemaSlug: null), organisationId: null)
		);

		// SET_NULL first, SET_DEFAULT second, CASCADE third.
		$this->assertSame('null-uuid', $callOrder[0]);
		$this->assertSame('default-uuid', $callOrder[1]);
		$this->assertSame('cascade-batch', $callOrder[2]);
		$this->assertContains('cascade-uuid', $cascadeDeletedUuids);
	}//end testApplyDeletionActionsExecutionOrder()

	/**
	 * Two SET_NULL tasks and one SET_DEFAULT contract give three audit entries:
	 * set_null with the property, the previous value and a null new value, and
	 * set_default with the property, the previous value and the default.
	 *
	 * @spec openspec/specs/referential-integrity/spec.md#scenario-audit-set_null-and-set_default-actions
	 *
	 * @return void
	 */
	public function testSetNullAndSetDefaultEachWriteTheirAuditEntry(): void {
		$tasks    = [
			['objectUuid' => 'task-1', 'schema' => '2', 'property' => 'assignee', 'isArray' => false, 'sourceUuid' => 'person-1'],
			['objectUuid' => 'task-2', 'schema' => '2', 'property' => 'assignee', 'isArray' => false, 'sourceUuid' => 'person-1'],
		];
		$contract = ['objectUuid' => 'contract-1', 'schema' => '3', 'property' => 'owner', 'defaultValue' => 'unassigned'];
		$objects  = [
			'task-1'     => $this->createTestObject('task-1', '2', ['assignee' => 'person-1']),
			'task-2'     => $this->createTestObject('task-2', '2', ['assignee' => 'person-1']),
			'contract-1' => $this->createTestObject('contract-1', '3', ['owner' => 'person-1']),
		];
		$this->objectMapper->method('findAcross')->willReturnCallback(
			static fn (MagicIdentifierFind $find): array => ['object' => $objects[$find->identifier], 'register' => new Register(), 'schema' => new Schema()]
		);
		$this->objectMapper->method('update')->willReturnArgument(0);

		$entries = [];
		$this->auditTrailMapper->method('recordIntegrityAction')->willReturnCallback(
			function (IntegrityAuditEntry $entry) use (&$entries): AuditTrail {
				$entries[] = $entry;
				return new AuditTrail();
			}
		);

		$this->service->applyDeletionActions(
			analysis: new DeletionAnalysis(deletable: true, effects: new DeletionEffects(cascadeTargets: [], nullifyTargets: $tasks, defaultTargets: [$contract])),
			origin: new CascadeDeleteOrigin(userId: 'admin', root: new \OCA\OpenRegister\Service\Object\CascadeRoot(uuid: 'person-1', schemaSlug: 'person'), organisationId: null)
		);

		$this->assertCount(3, $entries);
		$this->assertSame(
			[
				['referential_integrity.set_null', 'task-1', ['property' => 'assignee', 'previousValue' => 'person-1', 'newValue' => null, 'triggerObject' => 'person-1', 'triggerSchema' => 'person']],
				['referential_integrity.set_null', 'task-2', ['property' => 'assignee', 'previousValue' => 'person-1', 'newValue' => null, 'triggerObject' => 'person-1', 'triggerSchema' => 'person']],
				['referential_integrity.set_default', 'contract-1', ['property' => 'owner', 'previousValue' => 'person-1', 'defaultValue' => 'unassigned', 'triggerObject' => 'person-1', 'triggerSchema' => 'person']],
			],
			array_map(static fn (IntegrityAuditEntry $entry): array => [$entry->action, $entry->objectUuid, $entry->changed], $entries)
		);
		$this->assertSame(['admin', 'admin', 'admin'], array_map(static fn (IntegrityAuditEntry $entry): string => $entry->userId, $entries));
	}//end testSetNullAndSetDefaultEachWriteTheirAuditEntry()

	// ─── applyDeletionActions: SET_NULL on array property ────────────

	/**
	 * Test that applySetNull removes a UUID from an array property.
	 *
	 * @return void
	 */
	public function testApplyDeletionActionsSetNullOnArrayProperty(): void {
		$personSchema = $this->createTestSchema(1, 'person');
		$teamSchema = $this->createTestSchema(
			id: 2,
			slug: 'team',
			properties: [
				'members' => [
					'type' => 'array',
					'items' => ['$ref' => '1'],
					'onDelete' => 'SET_NULL',
				],
			],
			required: []
		);

		$this->setupSchemas([$personSchema, $teamSchema]);

		$personObj = $this->createTestObject('person-uuid', '1');
		$teamObj = $this->createTestObject(
			'team-uuid',
			'2',
			['members' => ['person-uuid', 'other-uuid']]
		);

		$this->objectMapper->method('findByRelation')
			->willReturn([$teamObj]);

		$analysis = $this->service->canDelete($personObj);

		// Team object should be in nullifyTargets (since members is not required).
		$this->assertTrue($analysis->deletable);
		$this->assertNotEmpty($analysis->nullifyTargets);
		$this->assertSame('team-uuid', $analysis->nullifyTargets[0]['objectUuid']);
		$this->assertTrue($analysis->nullifyTargets[0]['isArray']);
	}//end testApplyDeletionActionsSetNullOnArrayProperty()

	/**
	 * SET_NULL on an array property removes only the deleted uuid from the array and keeps the rest,
	 * and its audit row names the removed reference.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/deletion-audit-trail/spec.md#scenario-set_null-on-array-property-removes-specific-uuid
	 */
	public function testSetNullOnAnArrayPropertyRemovesOnlyTheDeletedUuid(): void {
		$team = $this->createTestObject('team-1', '2', ['members' => ['person-1', 'person-2', 'person-3']]);
		$this->objectMapper->method('findAcross')->willReturn(['object' => $team, 'register' => new Register(), 'schema' => new Schema()]);
		$this->objectMapper->method('update')->willReturnArgument(0);
		$entries = [];
		$this->auditTrailMapper->method('recordIntegrityAction')->willReturnCallback(
			function (IntegrityAuditEntry $entry) use (&$entries): AuditTrail {
				$entries[] = $entry;
				return new AuditTrail();
			}
		);

		$this->service->applyDeletionActions(
			analysis: new DeletionAnalysis(
				deletable: true,
				effects: new DeletionEffects(
					cascadeTargets: [],
					nullifyTargets: [['objectUuid' => 'team-1', 'schema' => '2', 'property' => 'members', 'isArray' => true, 'sourceUuid' => 'person-2']],
					defaultTargets: []
				)
			),
			origin: new CascadeDeleteOrigin(userId: 'admin', root: new \OCA\OpenRegister\Service\Object\CascadeRoot(uuid: 'person-2', schemaSlug: 'person'), organisationId: null)
		);

		$this->assertSame(['person-1', 'person-3'], $team->getObject()['members']);
		$this->assertSame(
			[['referential_integrity.set_null', 'team-1', ['property' => 'members', 'previousValue' => 'person-2', 'newValue' => null, 'triggerObject' => 'person-2', 'triggerSchema' => 'person']]],
			array_map(static fn (IntegrityAuditEntry $entry): array => [$entry->action, $entry->objectUuid, $entry->changed], $entries),
			'the audit row names the one reference that was removed'
		);
	}//end testSetNullOnAnArrayPropertyRemovesOnlyTheDeletedUuid()

	/**
	 * Test that the schemaRegisterMap cache is rebuilt with relation index.
	 *
	 * @return void
	 */
	public function testRelationIndexAndSchemaCacheBuiltTogether(): void {
		$personSchema = $this->createTestSchema(1, 'person');
		$contactSchema = $this->createTestSchema(
			id: 2,
			slug: 'contact',
			properties: [
				'person' => ['type' => 'string', '$ref' => '1', 'onDelete' => 'CASCADE'],
			]
		);

		$mockRegister = new Register();
		$this->schemaMapper->method('findAll')->willReturn([$personSchema, $contactSchema]);

		// Registers for each schema should be fetched.
		$this->registerMapper->method('findAll')->willReturn([$mockRegister]);

		// Force index rebuild by setting property to null.
		$this->setProperty('relationIndex', null);
		$this->setProperty('schemaCache', null);
		$this->setProperty('schemaRegisterMap', null);

		// First call builds everything.
		$result = $this->service->hasIncomingOnDeleteReferences('1');
		$this->assertTrue($result);
	}//end testRelationIndexAndSchemaCacheBuiltTogether()

	/**
	 * Test canDelete returns deletable=true for object with no schema context.
	 *
	 * @return void
	 */
	public function testCanDeleteWithNullSchema(): void {
		$object = new ObjectEntity();
		// Don't set schema — getSchema() returns null.

		$this->setupSchemas([]);

		$analysis = $this->service->canDelete($object);

		$this->assertTrue($analysis->deletable);
		$this->assertEmpty($analysis->cascadeTargets);
		$this->assertEmpty($analysis->blockers);
	}//end testCanDeleteWithNullSchema()

	/**
	 * Test depth limiting prevents infinite recursion beyond MAX_DEPTH.
	 *
	 * @return void
	 */
	public function testCanDeleteDepthLimitingPreventsDeepRecursion(): void {
		// Build a chain of 12 schemas (beyond the MAX_DEPTH=10 limit).
		$schemas = [];
		for ($i = 1; $i <= 12; $i++) {
			$props = [];
			if ($i > 1) {
				$props['parent'] = [
					'type' => 'string',
					'$ref' => (string)($i - 1),
					'onDelete' => 'CASCADE',
				];
			}

			$schemas[$i] = $this->createTestSchema($i, "schema-{$i}", $props);
		}

		$this->setupSchemas(array_values($schemas));

		// Create a chain of objects.
		$objects = [];
		for ($i = 1; $i <= 12; $i++) {
			$objData = $i > 1 ? ['parent' => 'uuid-' . ($i - 1)] : [];
			$objects[$i] = $this->createTestObject("uuid-{$i}", (string)$i, $objData);
		}

		$this->objectMapper->method('findByRelation')
			->willReturnCallback(
				function (string $search) use ($objects) {
					foreach ($objects as $i => $obj) {
						if ($search === "uuid-{$i}" && isset($objects[$i + 1]) === true) {
							return [$objects[$i + 1]];
						}
					}

					return [];
				}
			);

		// Should complete without infinite recursion.
		$analysis = $this->service->canDelete($objects[1]);
		$this->assertInstanceOf(DeletionAnalysis::class, $analysis);
		// The walk stops at the depth limit: uuid-12 lies beyond it.
		$this->assertCount(10, $analysis->cascadeTargets);
		$this->assertNotContains('uuid-12', array_column($analysis->cascadeTargets, 'objectUuid'));
	}//end testCanDeleteDepthLimitingPreventsDeepRecursion()

	/**
	 * Test applyDeletionActions with only cascade targets (no null/default).
	 *
	 * @return void
	 */
	public function testApplyDeletionActionsOnlyCascade(): void {
		$cascadeTarget = [
			'objectUuid' => 'cascade-uuid',
			'schema' => '2',
			'property' => 'ref',
			'chain' => [],
		];

		$analysis = new DeletionAnalysis(
			deletable: true,
			effects: new DeletionEffects(cascadeTargets: [$cascadeTarget], nullifyTargets: [], defaultTargets: [])
		);

		$mockRegister = new Register();
		$mockSchema = new Schema();

		$this->registerMapper->method('find')->willReturn($mockRegister);
		$this->schemaMapper->method('find')->willReturn($mockSchema);

		$deletedUuids = [];
		$this->objectMapper->method('deleteObjects')
			->willReturnCallback(
				function (array $uuids) use (&$deletedUuids) {
					$deletedUuids = array_merge($deletedUuids, $uuids);
					return ['deleted' => $uuids];
				}
			);

		$this->objectMapper->method('findAcross')->willReturn([]);

		$this->service->applyDeletionActions(
			analysis: $analysis,
			origin: new CascadeDeleteOrigin(userId: 'admin', root: new \OCA\OpenRegister\Service\Object\CascadeRoot(uuid: 'root-uuid', schemaSlug: null), organisationId: null)
		);

		$this->assertContains('cascade-uuid', $deletedUuids);
	}//end testApplyDeletionActionsOnlyCascade()

	/**
	 * Test applyDeletionActions with SET_DEFAULT: object gets default value.
	 *
	 * @return void
	 */
	public function testApplyDeletionActionsSetDefaultUpdatesObject(): void {
		$defaultTarget = [
			'objectUuid' => 'default-uuid',
			'schema' => '2',
			'property' => 'assignee',
			'defaultValue' => 'fallback-uuid',
		];

		$analysis = new DeletionAnalysis(
			deletable: true,
			effects: new DeletionEffects(cascadeTargets: [], nullifyTargets: [], defaultTargets: [$defaultTarget])
		);

		$obj = $this->createTestObject('default-uuid', '2', ['assignee' => 'root-uuid']);

		$mockRegister = new Register();
		$mockSchema = new Schema();

		$this->objectMapper->method('findAcross')
			->willReturn([
				'object' => $obj,
				'register' => $mockRegister,
				'schema' => $mockSchema,
			]);

		$updatedObjects = [];
		$this->objectMapper->method('update')
			->willReturnCallback(
				function ($o) use (&$updatedObjects) {
					$updatedObjects[] = $o;
					return $o;
				}
			);

		$this->service->applyDeletionActions(
			analysis: $analysis,
			origin: new CascadeDeleteOrigin(userId: 'admin', root: new \OCA\OpenRegister\Service\Object\CascadeRoot(uuid: 'root-uuid', schemaSlug: null), organisationId: null)
		);

		$this->assertNotEmpty($updatedObjects);
		// The assignee property should have been set to the default value.
		$updatedObject = $updatedObjects[0];
		$this->assertSame('fallback-uuid', $updatedObject->getObject()['assignee']);
	}//end testApplyDeletionActionsSetDefaultUpdatesObject()

	/**
	 * Test that VALID_ON_DELETE_ACTIONS constant contains expected values.
	 *
	 * @return void
	 */
	public function testValidOnDeleteActionsConstant(): void {
		$this->assertContains('CASCADE', ReferentialIntegrityService::VALID_ON_DELETE_ACTIONS);
		$this->assertContains('RESTRICT', ReferentialIntegrityService::VALID_ON_DELETE_ACTIONS);
		$this->assertContains('SET_NULL', ReferentialIntegrityService::VALID_ON_DELETE_ACTIONS);
		$this->assertContains('SET_DEFAULT', ReferentialIntegrityService::VALID_ON_DELETE_ACTIONS);
		$this->assertContains('NO_ACTION', ReferentialIntegrityService::VALID_ON_DELETE_ACTIONS);
		$this->assertCount(5, ReferentialIntegrityService::VALID_ON_DELETE_ACTIONS);
	}//end testValidOnDeleteActionsConstant()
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
