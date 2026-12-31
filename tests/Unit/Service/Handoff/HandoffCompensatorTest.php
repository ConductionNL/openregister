<?php

/**
 * HandoffCompensator: undoing a handoff that failed half-way.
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
 * @spec exclude Unit test of the handoff compensation.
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
use OCA\OpenRegister\Service\Handoff\HandoffCompensator;
use OCA\OpenRegister\Service\Handoff\HandoffLedger;
use OCA\OpenRegister\Service\Handoff\HandoffMappingEvaluator;
use OCA\OpenRegister\Service\Handoff\HandoffObjectAccess;
use OCA\OpenRegister\Service\Handoff\HandoffPlan;
use OCA\OpenRegister\Service\Handoff\HandoffProviders;
use OCA\OpenRegister\Kernel\Contracts\Integrations\HandoffRequest;
use OCA\OpenRegister\Kernel\Contracts\Integrations\HandoffSourceRef;
use OCA\OpenRegister\Service\Handoff\HandoffSourceRestore;
use OCA\OpenRegister\Service\Handoff\HandoffTarget;
use OCP\IDBConnection;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionClass;
use RuntimeException;

/**
 * Tests for HandoffCompensator.
 */
class HandoffCompensatorTest extends TestCase {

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
	 * The compensator over the mocks.
	 *
	 * @return HandoffCompensator
	 */
	private function compensator(): HandoffCompensator {
		return new HandoffCompensator(objects: $this->access(), providers: $this->providers(), ledger: $this->ledger());
	}

	/**
	 * The restore of src-1 to its snapshot.
	 *
	 * @return HandoffSourceRestore
	 */
	private function restore(): HandoffSourceRestore {
		return new HandoffSourceRestore(source: $this->object('src-1'), snapshot: ['title' => 'before'], registerRef: 'reg', schemaRef: 'sch');
	}

	/**
	 * The created target is read raw (no RBAC, no tenancy) and deleted.
	 *
	 * @return void
	 */
	public function testTheTargetIsRemoved(): void {
		$target = $this->target();
		$raw    = $this->object('tgt-1');
		$this->objectMapper->expects($this->once())->method('find')
			->with('tgt-1', $target->register, $target->schema, false, false, false)->willReturn($raw);
		$this->objectMapper->expects($this->once())->method('delete')->with($raw);
		$this->objectService->expects($this->never())->method('saveObject');
		$this->logger->expects($this->never())->method('error');
		$this->compensator()->compensate($target);
	}

	/**
	 * With a restore, the source snapshot is saved back after the target is removed.
	 *
	 * @return void
	 */
	public function testTheSourceIsRestored(): void {
		$this->objectMapper->method('find')->willReturn($this->object('tgt-1'));
		$saved = [];
		$this->objectService->expects($this->once())->method('saveObject')->willReturnCallback(
			function (array $object, ObjectSaveOptions $options) use (&$saved): ObjectEntity {
				$saved = [$object, $options->uuid, $options->target->register, $options->target->schema];
				return new ObjectEntity();
			}
		);
		$this->logger->expects($this->never())->method('error');
		$this->compensator()->compensate($this->target(), $this->restore());
		// Asserted here: the compensator catches every Throwable, an assertion inside the callback included.
		$this->assertSame([['title' => 'before'], 'src-1', 'reg', 'sch'], $saved);
	}

	/**
	 * A failed removal is logged and the restore still runs; a failed restore is logged too.
	 *
	 * @return void
	 */
	public function testFailuresAreLoggedAndDoNotStopTheRest(): void {
		$this->objectMapper->method('find')->willThrowException(new RuntimeException('gone'));
		$this->objectService->expects($this->once())->method('saveObject')->willThrowException(new RuntimeException('locked'));
		$logged = [];
		$this->logger->expects($this->exactly(2))->method('error')->willReturnCallback(
			function (string $message, array $context) use (&$logged): void {
				$logged[] = [$message, ($context['target'] ?? $context['source']), $context['error']];
			}
		);
		$this->compensator()->compensate($this->target(), $this->restore());
		$this->assertSame(
			[
				['[HandoffService] Compensation could not remove the created target — manual cleanup required', 'tgt-1', 'gone'],
				['[HandoffService] Compensation could not restore the source object — manual review required', 'src-1', 'locked'],
			],
			$logged
		);
	}
}
