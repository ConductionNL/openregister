<?php

/**
 * HandoffProvenanceWriter: the two relations linking a handoff source and target.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Handoff
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec exclude Unit test of the handoff provenance relations.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Handoff;

use OCA\OpenRegister\Db\AuditTrailMapperInterface;
use OCA\OpenRegister\Db\HandoffQueueEntryMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectRowStoreInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectAccessInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\SemanticTypeResolverInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Service\Handoff\HandoffLedger;
use OCA\OpenRegister\Service\Handoff\HandoffMappingEvaluator;
use OCA\OpenRegister\Service\Handoff\HandoffObjectAccess;
use OCA\OpenRegister\Service\Handoff\HandoffPlan;
use OCA\OpenRegister\Service\Handoff\HandoffProvenanceWriter;
use OCA\OpenRegister\Service\Handoff\HandoffProviders;
use OCA\OpenRegister\Kernel\Contracts\Integrations\HandoffRequest;
use OCA\OpenRegister\Service\Handoff\HandoffRun;
use OCA\OpenRegister\Kernel\Contracts\Integrations\HandoffSourceRef;
use OCA\OpenRegister\Service\Handoff\HandoffTarget;
use OCP\IDBConnection;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionClass;
use RuntimeException;

/**
 * Tests for HandoffProvenanceWriter.
 */
class HandoffProvenanceWriterTest extends TestCase {

	/**
	 * The object service.
	 *
	 * @var ObjectOperationsInterface&MockObject
	 */
	private ObjectOperationsInterface&MockObject $objectService;

	/**
	 * The object mapper.
	 *
	 * @var ObjectRowStoreInterface&MockObject
	 */
	private ObjectRowStoreInterface&MockObject $objectMapper;

	/**
	 * The semantic type resolver.
	 *
	 * @var SemanticTypeResolverInterface&MockObject
	 */
	private SemanticTypeResolverInterface&MockObject $resolver;

	/**
	 * The logger.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	/**
	 * Mock the object service, mapper, resolver and logger.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->objectService = $this->createMock(ObjectOperationsInterface::class);
		$this->objectMapper  = $this->createMock(ObjectRowStoreInterface::class);
		$this->resolver      = $this->createMock(SemanticTypeResolverInterface::class);
		$this->logger        = $this->createMock(LoggerInterface::class);
	}

	/**
	 * The object access bundle over the mocks.
	 *
	 * @return HandoffObjectAccess
	 */
	private function access(): HandoffObjectAccess {
		return new HandoffObjectAccess(
			objectService: $this->objectService,
			schemaMapper: $this->createMock(SchemaMapperInterface::class),
			objectMapper: $this->objectMapper,
			permissionHandler: $this->createMock(ObjectAccessInterface::class)
		);
	}

	/**
	 * The providers bundle over the resolver.
	 *
	 * @return HandoffProviders
	 */
	private function providers(): HandoffProviders {
		$evaluator = (new ReflectionClass(HandoffMappingEvaluator::class))->newInstanceWithoutConstructor();
		return new HandoffProviders(semanticTypeResolver: $this->resolver, mappingEvaluator: $evaluator);
	}

	/**
	 * The ledger over the logger.
	 *
	 * @return HandoffLedger
	 */
	private function ledger(): HandoffLedger {
		return new HandoffLedger(
			auditTrailMapper: $this->createMock(AuditTrailMapperInterface::class),
			queueMapper: $this->createMock(HandoffQueueEntryMapperInterface::class),
			db: $this->createMock(IDBConnection::class),
			logger: $this->logger
		);
	}

	/**
	 * An object with this uuid and data.
	 *
	 * @param string $uuid The uuid.
	 * @param array  $data The object data.
	 *
	 * @return ObjectEntity
	 */
	private function object(string $uuid, array $data=[]): ObjectEntity {
		$object = new ObjectEntity();
		$object->setUuid($uuid);
		$object->setObject($data);
		return $object;
	}

	/**
	 * A plan handing off source src-1 (register reg, schema sch) under handoff h-1 with this entry.
	 *
	 * @param array $entry The handoff entry.
	 * @param array $data  The source data.
	 *
	 * @return HandoffPlan
	 */
	private function plan(array $entry=[], array $data=[]): HandoffPlan {
		return new HandoffPlan(
			request: new HandoffRequest(
				source: new HandoffSourceRef(register: 'reg', schema: 'sch', id: 'src-1'),
				handoffId: 'h-1',
				deferred: false,
				correlationId: 'c-1'
			),
			source: $this->object('src-1', $data),
			sourceSchema: new Schema(),
			entry: $entry
		);
	}

	/**
	 * The created target tgt-1.
	 *
	 * @return HandoffTarget
	 */
	private function target(): HandoffTarget {
		return new HandoffTarget(object: $this->object('tgt-1'), register: new Register(), schema: new Schema());
	}

	/**
	 * The writer over the mocks.
	 *
	 * @return HandoffProvenanceWriter
	 */
	private function writer(): HandoffProvenanceWriter {
		return new HandoffProvenanceWriter(objects: $this->access(), providers: $this->providers());
	}

	/**
	 * The source points at the target and the target back at the source, keeping other relations.
	 *
	 * @return void
	 */
	public function testBothRelationsAreWritten(): void {
		$plan      = $this->plan();
		$target    = $this->target();
		$register  = new Register();
		$rawSource = $this->object('src-1');
		$rawSource->setRelations(['existing' => 'x']);
		$rawTarget = $this->object('tgt-1');
		$this->resolver->expects($this->once())->method('findRegisterForSchema')->with($plan->sourceSchema)->willReturn($register);
		$this->objectMapper->method('find')->willReturnCallback(
			function (string $identifier, ?Register $reg, ?Schema $schema, bool $includeDeleted, bool $rbac, bool $tenancy) use ($rawSource, $rawTarget): ObjectEntity {
				$this->assertFalse($rbac);
				$this->assertFalse($tenancy);
				return ($identifier === 'src-1') ? $rawSource : $rawTarget;
			}
		);
		$updated = [];
		$this->objectMapper->expects($this->exactly(2))->method('update')->willReturnCallback(
			function (ObjectEntity $entity, ?Register $reg, ?Schema $schema) use (&$updated): ObjectEntity {
				$updated[] = [$entity->getUuid(), $reg, $schema];
				return $entity;
			}
		);
		$this->writer()->writeProvenanceRelations(new HandoffRun(plan: $plan, target: $target));
		$this->assertSame(['existing' => 'x', 'handoff:h-1:handed-off-to' => 'tgt-1'], $rawSource->getRelations());
		$this->assertSame(['handoff:h-1:originated-from' => 'src-1'], $rawTarget->getRelations());
		$this->assertSame([['src-1', $register, $plan->sourceSchema], ['tgt-1', $target->register, $target->schema]], $updated);
	}

	/**
	 * rawTarget reads the target without RBAC or tenancy filtering.
	 *
	 * @return void
	 */
	public function testRawTargetSkipsAccessFilters(): void {
		$target = $this->target();
		$raw    = $this->object('tgt-1');
		$this->objectMapper->expects($this->once())->method('find')
			->with('tgt-1', $target->register, $target->schema, false, false, false)->willReturn($raw);
		$this->assertSame($raw, $this->writer()->rawTarget($target));
	}

	/**
	 * A failing source read stops before anything is updated.
	 *
	 * @return void
	 */
	public function testASourceReadFailurePropagates(): void {
		$this->resolver->method('findRegisterForSchema')->willReturn(new Register());
		$this->objectMapper->method('find')->willThrowException(new RuntimeException('gone'));
		$this->objectMapper->expects($this->never())->method('update');
		$this->expectException(RuntimeException::class);
		$this->writer()->writeProvenanceRelations(new HandoffRun(plan: $this->plan(), target: $this->target()));
	}
}
