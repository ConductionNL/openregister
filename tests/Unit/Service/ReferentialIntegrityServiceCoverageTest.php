<?php

/**
 * ReferentialIntegrityService Coverage Tests
 *
 * Tests for uncovered branches: extractOnDelete,
 * extractTargetRef, resolveSchemaRef, isRequiredProperty, getDefaultValue,
 * hasIncomingOnDeleteReferences, canDelete with no schema, logRestrictBlock,
 * and walkDeletionGraph edge cases.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @SuppressWarnings(PHPMD.TooManyPublicMethods)
 * @SuppressWarnings(PHPMD.ExcessiveClassLength)
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)
 */

namespace OCA\OpenRegister\Tests\Unit\Service;

use OCA\OpenRegister\Service\Object\RefusedDeletion;
use OCA\OpenRegister\Service\Object\CascadeDeleteOrigin;
use Exception;
use OCA\OpenRegister\Db\AuditTrailMapper;
use OCA\OpenRegister\Tests\Unit\Support\IntegrityAuditTrailDouble;
use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Dto\DeletionAnalysis;
use OCA\OpenRegister\Service\Object\IntegrityCascadeControls;
use OCA\OpenRegister\Service\Object\IntegrityRelationIndex;
use OCA\OpenRegister\Service\Object\IntegrityStorage;
use OCA\OpenRegister\Service\Object\ReferentialIntegrityService;
use OCP\IDBConnection;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionClass;
use OCA\OpenRegister\Service\Archival\ArchivalRetentionGuard;
use OCA\OpenRegister\Db\SchemaCatalog;
use OCA\OpenRegister\Db\MagicMapperInterface;

class ReferentialIntegrityServiceCoverageTest extends TestCase {
	private ReferentialIntegrityService $service;
	private SchemaMapper|MockObject $schemaMapper;
	private RegisterMapper|MockObject $registerMapper;
	private MagicMapper|MockObject $objectMapper;
	private AuditTrailMapper|MockObject $auditTrailMapper;
	private LoggerInterface|MockObject $logger;

	protected function setUp(): void {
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
	}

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
	}

	private function invokeMethod(object $obj, string $method, array $args = []): mixed {
		$ref = new ReflectionClass($obj);
		$m = $ref->getMethod($method);
		$m->setAccessible(true);
		return $m->invokeArgs($obj, $args);
	}

	private function setProperty(object $obj, string $prop, mixed $value): void {
		$ref = new ReflectionClass($obj);
		$p = $ref->getProperty($prop);
		$p->setAccessible(true);
		$p->setValue($obj, $value);
	}

	// =========================================================================
	// extractOnDelete
	// =========================================================================

	public function testExtractOnDeletePresent(): void {
		$result = $this->invokeMethod($this->service, 'extractOnDelete', [
			['onDelete' => 'cascade'],
		]);

		$this->assertSame('CASCADE', $result);
	}

	public function testExtractOnDeleteMissing(): void {
		$result = $this->invokeMethod($this->service, 'extractOnDelete', [
			['type' => 'string'],
		]);

		$this->assertNull($result);
	}

	// =========================================================================
	// extractTargetRef
	// =========================================================================

	public function testExtractTargetRefDirect(): void {
		$result = $this->invokeMethod($this->service, 'extractTargetRef', [
			['$ref' => 'my-schema'],
		]);

		$this->assertSame('my-schema', $result);
	}

	public function testExtractTargetRefArrayItems(): void {
		$result = $this->invokeMethod($this->service, 'extractTargetRef', [
			['type' => 'array', 'items' => ['$ref' => 'other-schema']],
		]);

		$this->assertSame('other-schema', $result);
	}

	public function testExtractTargetRefNone(): void {
		$result = $this->invokeMethod($this->service, 'extractTargetRef', [
			['type' => 'string'],
		]);

		$this->assertNull($result);
	}

	// =========================================================================
	// resolveSchemaRef
	// =========================================================================

	public function testResolveSchemaRefById(): void {
		$schema = new Schema();
		$schema->setId(42);
		$schema->setUuid('uuid-42');

		$result = $this->invokeMethod($this->service, 'resolveSchemaRef', [
			'42',
			[$schema],
		]);

		$this->assertSame('42', $result);
	}

	public function testResolveSchemaRefBySlug(): void {
		$schema = new Schema();
		$schema->setId(10);
		$schema->setUuid('uuid-10');
		$schema->setSlug('my-schema');

		$result = $this->invokeMethod($this->service, 'resolveSchemaRef', [
			'my-schema',
			[$schema],
		]);

		$this->assertSame('10', $result);
	}

	public function testResolveSchemaRefByUuid(): void {
		$schema = new Schema();
		$schema->setId(5);
		$schema->setUuid('abc-def-123');

		$result = $this->invokeMethod($this->service, 'resolveSchemaRef', [
			'abc-def-123',
			[$schema],
		]);

		$this->assertSame('5', $result);
	}

	public function testResolveSchemaRefByPathBasename(): void {
		$schema = new Schema();
		$schema->setId(7);
		$schema->setUuid('uuid-7');

		$result = $this->invokeMethod($this->service, 'resolveSchemaRef', [
			'/schemas/uuid-7',
			[$schema],
		]);

		$this->assertSame('7', $result);
	}

	public function testResolveSchemaRefNotFound(): void {
		$schema = new Schema();
		$schema->setId(1);
		$schema->setUuid('uuid-1');

		$result = $this->invokeMethod($this->service, 'resolveSchemaRef', [
			'nonexistent',
			[$schema],
		]);

		$this->assertNull($result);
	}

	// =========================================================================
	// isRequiredProperty
	// =========================================================================

	public function testIsRequiredPropertyTrue(): void {
		$schema = new Schema();
		$schema->setRequired(['name', 'email']);

		$this->setProperty($this->service, 'schemaCache', ['1' => $schema]);

		$result = $this->invokeMethod($this->service, 'isRequiredProperty', ['1', 'name']);

		$this->assertTrue($result);
	}

	public function testIsRequiredPropertyFalse(): void {
		$schema = new Schema();
		$schema->setRequired(['name']);

		$this->setProperty($this->service, 'schemaCache', ['1' => $schema]);

		$result = $this->invokeMethod($this->service, 'isRequiredProperty', ['1', 'optional_field']);

		$this->assertFalse($result);
	}

	public function testIsRequiredPropertySchemaNotCached(): void {
		$this->setProperty($this->service, 'schemaCache', []);

		$result = $this->invokeMethod($this->service, 'isRequiredProperty', ['999', 'name']);

		$this->assertFalse($result);
	}

	// =========================================================================
	// getDefaultValue
	// =========================================================================

	public function testGetDefaultValuePresent(): void {
		$schema = new Schema();
		$schema->setProperties([
			'status' => ['type' => 'string', 'default' => 'active'],
		]);

		$this->setProperty($this->service, 'schemaCache', ['1' => $schema]);

		$result = $this->invokeMethod($this->service, 'getDefaultValue', ['1', 'status']);

		$this->assertSame('active', $result);
	}

	public function testGetDefaultValueMissing(): void {
		$schema = new Schema();
		$schema->setProperties([
			'status' => ['type' => 'string'],
		]);

		$this->setProperty($this->service, 'schemaCache', ['1' => $schema]);

		$result = $this->invokeMethod($this->service, 'getDefaultValue', ['1', 'status']);

		$this->assertNull($result);
	}

	public function testGetDefaultValueSchemaNotCached(): void {
		$this->setProperty($this->service, 'schemaCache', []);

		$result = $this->invokeMethod($this->service, 'getDefaultValue', ['999', 'field']);

		$this->assertNull($result);
	}

	public function testGetDefaultValuePropertyNotFound(): void {
		$schema = new Schema();
		$schema->setProperties(['name' => ['type' => 'string']]);

		$this->setProperty($this->service, 'schemaCache', ['1' => $schema]);

		$result = $this->invokeMethod($this->service, 'getDefaultValue', ['1', 'nonexistent']);

		$this->assertNull($result);
	}

	public function testGetDefaultValueNullProperties(): void {
		$schema = new Schema();
		$schema->setProperties(null);

		$this->setProperty($this->service, 'schemaCache', ['1' => $schema]);

		$result = $this->invokeMethod($this->service, 'getDefaultValue', ['1', 'field']);

		$this->assertNull($result);
	}

	// =========================================================================
	// canDelete — no schema on object
	// =========================================================================

	public function testCanDeleteNoSchema(): void {
		$object = new ObjectEntity();
		$object->setUuid('test-uuid');

		// Set up empty relation index
		$this->setProperty($this->service, 'relationIndex', []);

		$result = $this->service->canDelete($object);

		$this->assertTrue($result->deletable);
		$this->assertEmpty($result->blockers);
	}

	// =========================================================================
	// canDelete — schema not in relation index
	// =========================================================================

	public function testCanDeleteSchemaNotInIndex(): void {
		$object = new ObjectEntity();
		$object->setUuid('test-uuid');
		$object->setSchema('5');

		$this->setProperty($this->service, 'relationIndex', [
			'10' => [['sourceSchemaId' => '3', 'property' => 'ref']],
		]);

		$result = $this->service->canDelete($object);

		$this->assertTrue($result->deletable);
	}

	// =========================================================================
	// hasIncomingOnDeleteReferences
	// =========================================================================

	public function testHasIncomingOnDeleteReferencesTrue(): void {
		$this->setProperty($this->service, 'relationIndex', [
			'5' => [['sourceSchemaId' => '3']],
		]);

		$this->assertTrue($this->service->hasIncomingOnDeleteReferences('5'));
	}

	public function testHasIncomingOnDeleteReferencesFalse(): void {
		$this->setProperty($this->service, 'relationIndex', [
			'5' => [['sourceSchemaId' => '3']],
		]);

		$this->assertFalse($this->service->hasIncomingOnDeleteReferences('99'));
	}

	// =========================================================================
	// logRestrictBlock
	// =========================================================================

	public function testLogRestrictBlock(): void {
		$analysis = new DeletionAnalysis(
			deletable: false,
			blockers: [
				['schema' => '1', 'property' => 'ref_field', 'objectUuid' => 'blocker-1'],
				['schema' => '1', 'property' => 'ref_field', 'objectUuid' => 'blocker-2'],
				['schema' => '2', 'property' => 'other_ref', 'objectUuid' => 'blocker-3'],
			]
		);

		$this->auditTrailMapper->expects($this->once())->method('insert');

		$this->service->logRestrictBlock(new RefusedDeletion(objectUuid: 'target-uuid', schemaId: '5', userId: 'admin'), $analysis);
	}

	public function testLogRestrictBlockWithEmptyBlockers(): void {
		$analysis = new DeletionAnalysis(deletable: true, blockers: []);

		$this->auditTrailMapper->expects($this->once())->method('insert');

		$this->service->logRestrictBlock(new RefusedDeletion(objectUuid: 'target-uuid', schemaId: '5', userId: 'admin'), $analysis);
	}

	// =========================================================================
	// applyDeletionActions — empty analysis
	// =========================================================================

	public function testApplyDeletionActionsEmptyAnalysis(): void {
		$analysis = DeletionAnalysis::empty();

		// Should not call any mapper methods
		$this->objectMapper->expects($this->never())->method('findAcross');
		$this->objectMapper->expects($this->never())->method('deleteObjects');

		$this->service->applyDeletionActions(
			$analysis,
			new CascadeDeleteOrigin(userId: 'admin', root: new \OCA\OpenRegister\Service\Object\CascadeRoot(uuid: 'root-uuid', schemaSlug: null), organisationId: null)
		);
	}

	// =========================================================================
	// logIntegrityAction — exception handling
	// =========================================================================

	public function testLogIntegrityActionExceptionIsSwallowed(): void {
		$this->auditTrailMapper->method('insert')
			->willThrowException(new Exception('DB insert failed'));

		$this->logger->expects($this->once())->method('warning');

		// Call logRestrictBlock which calls logIntegrityAction internally
		$analysis = new DeletionAnalysis(deletable: false, blockers: [
			['schema' => '1', 'property' => 'ref'],
		]);

		// Should not throw
		$this->service->logRestrictBlock(new RefusedDeletion(objectUuid: 'uuid', schemaId: '1', userId: 'admin'), $analysis);
	}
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
}
