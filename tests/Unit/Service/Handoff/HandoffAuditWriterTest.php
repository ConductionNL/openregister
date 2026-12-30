<?php

/**
 * HandoffAuditWriter: the executed and dequeued audit rows of a handoff.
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
 * @spec exclude Unit test of the handoff audit rows.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Handoff;

use DateTime;
use OCA\OpenRegister\Db\AuditTrail;
use OCA\OpenRegister\Db\AuditTrail\ObjectAuditEvent;
use OCA\OpenRegister\Db\AuditTrailMapperInterface;
use OCA\OpenRegister\Db\HandoffQueueEntry;
use OCA\OpenRegister\Db\HandoffQueueEntryMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectRowStoreInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectAccessInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\SemanticTypeResolverInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\Handoff\HandoffAuditWriter;
use OCA\OpenRegister\Service\Handoff\HandoffLedger;
use OCA\OpenRegister\Service\Handoff\HandoffMappingEvaluator;
use OCA\OpenRegister\Service\Handoff\HandoffObjectAccess;
use OCA\OpenRegister\Service\Handoff\HandoffPlan;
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
 * Tests for HandoffAuditWriter.
 */
class HandoffAuditWriterTest extends TestCase {

	/**
	 * The audit trail mapper.
	 *
	 * @var AuditTrailMapperInterface&MockObject
	 */
	private AuditTrailMapperInterface&MockObject $audit;

	/**
	 * The schema mapper.
	 *
	 * @var SchemaMapperInterface&MockObject
	 */
	private SchemaMapperInterface&MockObject $schemas;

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
	 * The events recordObjectEvent() received.
	 *
	 * @var ObjectAuditEvent[]
	 */
	private array $events = [];

	/**
	 * The unit under test.
	 *
	 * @var HandoffAuditWriter
	 */
	private HandoffAuditWriter $writer;

	/**
	 * Wire the writer; the audit mapper records its events.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->audit        = $this->createMock(AuditTrailMapperInterface::class);
		$this->schemas      = $this->createMock(SchemaMapperInterface::class);
		$this->objectMapper = $this->createMock(ObjectRowStoreInterface::class);
		$this->resolver     = $this->createMock(SemanticTypeResolverInterface::class);
		$this->logger       = $this->createMock(LoggerInterface::class);
		$this->audit->method('recordObjectEvent')->willReturnCallback(
			function (ObjectAuditEvent $event): AuditTrail {
				$this->events[] = $event;
				return new AuditTrail();
			}
		);
		$evaluator    = (new ReflectionClass(HandoffMappingEvaluator::class))->newInstanceWithoutConstructor();
		$this->writer = new HandoffAuditWriter(
			objects: new HandoffObjectAccess(
				objectService: $this->createMock(ObjectOperationsInterface::class),
				schemaMapper: $this->schemas,
				objectMapper: $this->objectMapper,
				permissionHandler: $this->createMock(ObjectAccessInterface::class)
			),
			providers: new HandoffProviders(semanticTypeResolver: $this->resolver, mappingEvaluator: $evaluator),
			ledger: new HandoffLedger(
				auditTrailMapper: $this->audit,
				queueMapper: $this->createMock(HandoffQueueEntryMapperInterface::class),
				db: $this->createMock(IDBConnection::class),
				logger: $this->logger
			)
		);
	}

	/**
	 * An object with this uuid.
	 *
	 * @param string $uuid The uuid.
	 *
	 * @return ObjectEntity
	 */
	private function object(string $uuid): ObjectEntity {
		$object = new ObjectEntity();
		$object->setUuid($uuid);
		return $object;
	}

	/**
	 * A run from src-1 to tgt-1 on a target schema with this slug.
	 *
	 * @param bool        $deferred Whether the handoff was queued.
	 * @param string|null $appId    The calling app.
	 * @param string|null $slug     The target schema slug.
	 *
	 * @return HandoffRun
	 */
	private function handoffRun(bool $deferred=false, ?string $appId=null, ?string $slug='invoice'): HandoffRun {
		$schema = new Schema();
		$schema->setId(31);
		$schema->setSlug($slug);
		return new HandoffRun(
			plan: new HandoffPlan(
				request: new HandoffRequest(
					source: new HandoffSourceRef(register: 'r', schema: 's', id: 'src-1'),
					handoffId: 'h-1',
					deferred: $deferred,
					correlationId: 'corr-1',
					appId: $appId
				),
				source: $this->object('src-1'),
				sourceSchema: new Schema(),
				entry: ['targetSemanticType' => 'https://openregister.app/ns#Invoice']
			),
			target: new HandoffTarget(object: $this->object('tgt-1'), register: new Register(), schema: $schema)
		);
	}

	/**
	 * Both sides get a handoff.executed row naming the other side.
	 *
	 * @return void
	 */
	public function testBothSidesAreAudited(): void {
		$this->writer->writeAuditRows($this->handoffRun());
		$this->assertCount(2, $this->events);
		[$source, $target] = $this->events;
		$this->assertSame(['src-1', 'handoff.executed'], [$source->object->getUuid(), $source->action]);
		$this->assertSame(['tgt-1', 'handoff.executed'], [$target->object->getUuid(), $target->action]);
		$this->assertSame(
			[
				'handoffId' => 'h-1',
				'targetKind' => 'https://openregister.app/ns#Invoice',
				'correlationId' => 'corr-1',
				'resolvedSchema' => 'invoice',
				'deferred' => false,
				'drainedAt' => null,
				'direction' => 'handed-off-to',
				'counterpart' => 'tgt-1',
			],
			$source->context
		);
		$this->assertSame(['originated-from', 'src-1'], [$target->context['direction'], $target->context['counterpart']]);
	}

	/**
	 * A deferred run records when it drained, an app call its actor, and a slugless schema its id.
	 *
	 * @return void
	 */
	public function testDeferredAppRunsAndSluglessSchemas(): void {
		$this->writer->writeAuditRows($this->handoffRun(deferred: true, appId: 'pipelinq', slug: null));
		$context = $this->events[0]->context;
		$this->assertTrue($context['deferred']);
		$this->assertNotNull($context['drainedAt']);
		$this->assertSame('app:pipelinq', $context['actor']);
		$this->assertSame('31', $context['resolvedSchema']);
		$this->writer->writeAuditRows($this->handoffRun());
		$this->assertArrayNotHasKey('actor', $this->events[2]->context);
	}

	/**
	 * A queue entry's source, read raw, gets a handoff.dequeued row with the entry's timestamps.
	 *
	 * @return void
	 */
	public function testADequeuedEntryIsAudited(): void {
		$schema   = new Schema();
		$register = new Register();
		$source   = $this->object('src-9');
		$this->schemas->expects($this->once())->method('find')->with('14')->willReturn($schema);
		$this->resolver->method('findRegisterForSchema')->with($schema)->willReturn($register);
		$this->objectMapper->expects($this->once())->method('find')
			->with('src-9', $register, $schema, false, false, false)->willReturn($source);
		$entry = new HandoffQueueEntry();
		$entry->setHandoffId('h-9');
		$entry->setTargetKind('Invoice');
		$entry->setCorrelationId('corr-9');
		$entry->setSourceSchema(14);
		$entry->setSourceObjectUuid('src-9');
		$entry->setCreated(new DateTime('2026-12-01T10:00:00+00:00'));
		$entry->setExecutedAt(new DateTime('2026-12-01T10:05:00+00:00'));
		$this->writer->auditDequeued($entry);
		$this->assertCount(1, $this->events);
		$this->assertSame($source, $this->events[0]->object);
		$this->assertSame('handoff.dequeued', $this->events[0]->action);
		$this->assertSame(
			[
				'handoffId' => 'h-9',
				'targetKind' => 'Invoice',
				'correlationId' => 'corr-9',
				'deferred' => true,
				'parkedAt' => '2026-12-01T10:00:00+00:00',
				'drainedAt' => '2026-12-01T10:05:00+00:00',
			],
			$this->events[0]->context
		);
	}

	/**
	 * A failing dequeue audit is logged as a warning, not thrown.
	 *
	 * @return void
	 */
	public function testADequeueAuditFailureIsLogged(): void {
		$this->schemas->method('find')->willThrowException(new RuntimeException('schema gone'));
		$this->logger->expects($this->once())->method('warning')->with(
			'[HandoffService] Could not write dequeue audit row',
			$this->callback(static fn (array $context): bool => $context['entry'] === 5 && $context['error'] === 'schema gone')
		);
		$entry = new HandoffQueueEntry();
		$entry->setId(5);
		$this->writer->auditDequeued($entry);
		$this->assertSame([], $this->events);
	}
}
