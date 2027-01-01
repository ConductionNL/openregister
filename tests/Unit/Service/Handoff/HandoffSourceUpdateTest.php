<?php

/**
 * HandoffSourceUpdate: the onSuccess.set write-back onto the source.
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
 * @spec exclude Unit test of the handoff source write-back.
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
use OCA\OpenRegister\Service\Handoff\HandoffProviders;
use OCA\OpenRegister\Kernel\Contracts\Integrations\HandoffRequest;
use OCA\OpenRegister\Kernel\Contracts\Integrations\HandoffSourceRef;
use OCA\OpenRegister\Service\Handoff\HandoffSourceUpdate;
use OCA\OpenRegister\Service\Handoff\HandoffTarget;
use OCP\IDBConnection;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionClass;
use RuntimeException;

/**
 * Tests for HandoffSourceUpdate.
 */
class HandoffSourceUpdateTest extends TestCase {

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
	 * onSuccess.set is merged over the source and saved on the source's register and schema.
	 *
	 * @return void
	 */
	public function testTheSetValuesAreWrittenBack(): void {
		$this->objectService->expects($this->once())->method('saveObject')->willReturnCallback(
			function (array $object, ObjectSaveOptions $options): ObjectEntity {
				$this->assertSame(['id' => 'src-1', 'title' => 'A', 'status' => 'handed-off', 'extra' => 1], $object);
				$this->assertSame('src-1', $options->uuid);
				$this->assertSame('reg', $options->target->register);
				$this->assertSame('sch', $options->target->schema);
				return new ObjectEntity();
			}
		);
		(new HandoffSourceUpdate(objects: $this->access()))->applyOnSuccess(
			$this->plan(['onSuccess' => ['set' => ['status' => 'handed-off', 'extra' => 1]]], ['title' => 'A', 'status' => 'open'])
		);
	}

	/**
	 * Without onSuccess, or with an empty set, nothing is saved.
	 *
	 * @return void
	 */
	public function testNothingToSetSavesNothing(): void {
		$this->objectService->expects($this->never())->method('saveObject');
		$update = new HandoffSourceUpdate(objects: $this->access());
		$update->applyOnSuccess($this->plan([]));
		$update->applyOnSuccess($this->plan(['onSuccess' => []]));
		$update->applyOnSuccess($this->plan(['onSuccess' => ['set' => []]]));
	}

	/**
	 * A save failure is not swallowed: the caller decides.
	 *
	 * @return void
	 */
	public function testASaveFailurePropagates(): void {
		$this->objectService->method('saveObject')->willThrowException(new RuntimeException('locked'));
		$this->expectException(RuntimeException::class);
		(new HandoffSourceUpdate(objects: $this->access()))->applyOnSuccess($this->plan(['onSuccess' => ['set' => ['a' => 1]]]));
	}
}
