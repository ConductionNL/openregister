<?php

/**
 * Unit tests for the helpers split out of HandoffService: parking, availability and the queue drain.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Handoff
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/semantic-object-handoff/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Handoff;

use OCA\OpenRegister\Db\AuditTrail;
use OCA\OpenRegister\Db\AuditTrailMapper;
use OCA\OpenRegister\Db\HandoffQueueEntry;
use OCA\OpenRegister\Db\HandoffQueueEntryMapper;
use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Exception\HandoffException;
use OCA\OpenRegister\Service\Handoff\HandoffAuditWriter;
use OCA\OpenRegister\Service\Handoff\HandoffAvailability;
use OCA\OpenRegister\Service\Handoff\HandoffBindings;
use OCA\OpenRegister\Service\Handoff\HandoffExecutionInterface;
use OCA\OpenRegister\Service\Handoff\HandoffLedger;
use OCA\OpenRegister\Service\Handoff\HandoffMappingEvaluator;
use OCA\OpenRegister\Service\Handoff\HandoffObjectAccess;
use OCA\OpenRegister\Service\Handoff\HandoffParking;
use OCA\OpenRegister\Service\Handoff\HandoffPlan;
use OCA\OpenRegister\Service\Handoff\HandoffProviders;
use OCA\OpenRegister\Service\Handoff\HandoffQueueDrainer;
use OCA\OpenRegister\Service\Handoff\HandoffReplay;
use OCA\OpenRegister\Kernel\Contracts\Integrations\HandoffRequest;
use OCA\OpenRegister\Service\Handoff\HandoffRequesters;
use OCA\OpenRegister\Service\Handoff\HandoffService;
use OCA\OpenRegister\Kernel\Contracts\Integrations\HandoffSourceRef;
use OCA\OpenRegister\Service\JsonLd\JsonLdContextService;
use OCA\OpenRegister\Service\Object\PermissionHandler;
use OCA\OpenRegister\Service\ObjectService;
use OCA\OpenRegister\Service\SemanticTypeResolver;
use OCP\App\IAppManager;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IDBConnection;
use OCP\IURLGenerator;
use OCP\IUser;
use OCP\IUserManager;
use OCP\IUserSession;
use OCP\Notification\IManager as INotificationManager;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * The parking, availability and drain helpers, each against mocked mappers.
 */
class HandoffServiceSplitHelpersTest extends TestCase {

	private const KIND = 'https://schema.org/Case';

	private HandoffQueueEntryMapper&MockObject $queueMapper;

	private AuditTrailMapper&MockObject $auditTrailMapper;

	private SchemaMapper&MockObject $schemaMapper;

	private IUserSession&MockObject $userSession;

	private IUserManager&MockObject $userManager;

	private HandoffObjectAccess $objects;

	private HandoffProviders $providers;

	private HandoffLedger $ledger;

	private HandoffRequesters $requesters;

	protected function setUp(): void {
		$this->queueMapper = $this->createMock(HandoffQueueEntryMapper::class);
		$this->auditTrailMapper = $this->createMock(AuditTrailMapper::class);
		$this->schemaMapper = $this->createMock(SchemaMapper::class);
		$this->userSession = $this->createMock(IUserSession::class);
		$this->userManager = $this->createMock(IUserManager::class);

		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('alice');
		$this->userSession->method('getUser')->willReturn($user);

		$this->objects = new HandoffObjectAccess(
			objectService: $this->createMock(ObjectService::class),
			schemaMapper: $this->schemaMapper,
			objectMapper: $this->createMock(MagicMapper::class),
			permissionHandler: $this->createMock(PermissionHandler::class),
		);
		// No schema implements any kind: every provider resolution answers null.
		$this->providers = new HandoffProviders(
			semanticTypeResolver: new SemanticTypeResolver(
				catalog: new \OCA\OpenRegister\Db\SchemaCatalog(
					registers: $this->createMock(RegisterMapper::class),
					schemas: $this->schemaMapper,
					tables: $this->createMock(\OCA\OpenRegister\Db\MagicMapperInterface::class)
				),
				jsonLdContextService: new JsonLdContextService($this->createMock(IURLGenerator::class)),
				logger: $this->createMock(LoggerInterface::class),
				appManager: $this->createMock(IAppManager::class)
			),
			mappingEvaluator: new HandoffMappingEvaluator(),
		);
		$this->ledger = new HandoffLedger(
			auditTrailMapper: $this->auditTrailMapper,
			queueMapper: $this->queueMapper,
			db: $this->createMock(IDBConnection::class),
			logger: $this->createMock(LoggerInterface::class),
		);
		$this->requesters = new HandoffRequesters(
			userSession: $this->userSession,
			userManager: $this->userManager,
			notificationManager: $this->createMock(INotificationManager::class),
			eventDispatcher: $this->createMock(IEventDispatcher::class),
		);
	}

	/**
	 * A source object in register 7, schema 12.
	 *
	 * @return ObjectEntity The source.
	 */
	private function source(): ObjectEntity {
		$source = new ObjectEntity();
		$source->setUuid('src-uuid');
		$source->setRegister('7');
		$source->setSchema('12');

		return $source;
	}

	/**
	 * A plan for the given declared entry, optionally asked by an app.
	 *
	 * @param array<string, mixed> $entry The declared entry.
	 * @param string|null          $appId The asking app.
	 *
	 * @return HandoffPlan The plan.
	 */
	private function plan(array $entry, ?string $appId = null): HandoffPlan {
		$request = new HandoffRequest(
			source: new HandoffSourceRef(register: '7', schema: '12', id: 'src-uuid'),
			handoffId: 'request-to-case',
			deferred: false,
			correlationId: 'corr-1',
			appId: $appId
		);

		return new HandoffPlan(request: $request, source: $this->source(), sourceSchema: new Schema(), entry: $entry);
	}

	public function testParkRefusesInHideMode(): void {
		$this->queueMapper->expects($this->never())->method('insert');

		try {
			(new HandoffParking(ledger: $this->ledger, requesters: $this->requesters))
				->park(plan: $this->plan(entry: ['targetSemanticType' => self::KIND]));
			$this->fail('Hide mode must refuse.');
		} catch (HandoffException $e) {
			$this->assertSame(HandoffException::PROVIDER_UNAVAILABLE, $e->getErrorCode());
			$this->assertStringContainsString(self::KIND, $e->getMessage());
		}
	}

	public function testParkRefusesWhenAnAppAsks(): void {
		$this->expectException(HandoffException::class);
		(new HandoffParking(ledger: $this->ledger, requesters: $this->requesters))
			->park(plan: $this->plan(entry: ['targetSemanticType' => self::KIND, 'whenUnavailable' => 'queue'], appId: 'pipelinq'));
	}

	public function testParkQueuesAndAudits(): void {
		$this->queueMapper->expects($this->once())->method('insert')->willReturnCallback(
			static fn (HandoffQueueEntry $entry): HandoffQueueEntry => $entry
		);
		$audited = [];
		$this->auditTrailMapper->method('recordObjectEvent')->willReturnCallback(
			function ($event) use (&$audited): AuditTrail {
				$audited[] = $event;
				return new AuditTrail();
			}
		);

		$result = (new HandoffParking(ledger: $this->ledger, requesters: $this->requesters))
			->park(plan: $this->plan(entry: ['targetSemanticType' => self::KIND, 'whenUnavailable' => 'queue']));

		$this->assertSame('parked', $result['status']);
		$this->assertSame(HandoffQueueEntry::STATUS_PARKED, $result['queueEntry']['status']);
		$this->assertSame('alice', $result['queueEntry']['requestingUser']);
		$this->assertSame(self::KIND, $result['queueEntry']['targetKind']);
		$this->assertSame($result['correlationId'], $result['queueEntry']['correlationId']);
		$this->assertCount(1, $audited);
		$this->assertSame(HandoffService::AUDIT_QUEUED, $audited[0]->action);
	}

	public function testAvailabilityListsQueuedAndUnavailable(): void {
		$parked = new HandoffQueueEntry();
		$parked->setHandoffId('queued-one');
		$parked->setStatus(HandoffQueueEntry::STATUS_PARKED);
		$this->queueMapper->method('findParkedForObject')->willReturn([$parked]);
		$this->schemaMapper->method('find')->willReturn(new Schema());

		$handoffs = $this->createMock(HandoffExecutionInterface::class);
		$handoffs->method('declaredHandoffs')->willReturn([
			['id' => 'queued-one', 'targetSemanticType' => self::KIND, 'whenUnavailable' => 'queue'],
			['id' => 'plain', 'targetSemanticType' => self::KIND],
		]);

		$availability = (new HandoffAvailability(
			objects: $this->objects,
			ledger: $this->ledger,
			bindings: new HandoffBindings(providers: $this->providers),
			handoffs: $handoffs
		))->of(source: $this->source());

		$this->assertCount(2, $availability);
		$this->assertSame('queued', $availability[0]['state']);
		$this->assertSame('queue', $availability[0]['whenUnavailable']);
		$this->assertSame('queued-one', $availability[0]['queueEntry']['handoffId']);
		$this->assertSame(
			['id' => 'plain', 'targetSemanticType' => self::KIND, 'trigger' => 'manual', 'whenUnavailable' => 'hide', 'state' => 'unavailable', 'reason' => HandoffException::PROVIDER_UNAVAILABLE],
			$availability[1]
		);
	}

	public function testDrainSkipsEntriesWithoutProvider(): void {
		$entry = new HandoffQueueEntry();
		$entry->setTargetKind(self::KIND);
		$entry->setSourceRegister(7);
		$this->queueMapper->expects($this->once())->method('findParkedByKind')->with(self::KIND)->willReturn([$entry]);
		$this->queueMapper->expects($this->never())->method('findParked');
		$this->queueMapper->expects($this->never())->method('update');

		$handoffs = $this->createMock(HandoffExecutionInterface::class);
		$handoffs->expects($this->never())->method('execute');

		$summary = (new HandoffQueueDrainer(
			providers: $this->providers,
			ledger: $this->ledger,
			requesters: $this->requesters,
			replay: new HandoffReplay(
				auditWriter: new HandoffAuditWriter(objects: $this->objects, providers: $this->providers, ledger: $this->ledger),
				handoffs: $handoffs
			)
		))->drain(kindUri: self::KIND);

		$this->assertSame(['drained' => 0, 'failed' => 0, 'skipped' => 1], $summary);
	}

	public function testDrainWithoutKindReadsEveryParkedEntry(): void {
		$this->queueMapper->expects($this->once())->method('findParked')->willReturn([]);
		$this->queueMapper->expects($this->never())->method('findParkedByKind');

		$summary = (new HandoffQueueDrainer(
			providers: $this->providers,
			ledger: $this->ledger,
			requesters: $this->requesters,
			replay: new HandoffReplay(
				auditWriter: new HandoffAuditWriter(objects: $this->objects, providers: $this->providers, ledger: $this->ledger),
				handoffs: $this->createMock(HandoffExecutionInterface::class)
			)
		))->drain();

		$this->assertSame(['drained' => 0, 'failed' => 0, 'skipped' => 0], $summary);
	}
}
