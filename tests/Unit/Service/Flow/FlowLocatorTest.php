<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Tests\Unit\Support\OneServiceContainer;
use OCA\OpenRegister\Kernel\Contracts\RegisterSchemaRef;
use OCA\OpenRegister\Db\Flow;
use OCA\OpenRegister\Db\FlowMapper;
use OCA\OpenRegister\Db\FlowTriggerMapper;
use OCA\OpenRegister\Db\FlowVersion;
use OCA\OpenRegister\Db\FlowVersionMapper;
use OCA\OpenRegister\Service\Flow\FlowLocator;
use OCA\OpenRegister\Service\Flow\FlowLocatorStores;
use OCA\OpenRegister\Service\ObjectService;
use OCP\AppFramework\Db\DoesNotExistException;
use PHPUnit\Framework\TestCase;

/**
 * The locator replaces the resolver registry: one store, one answer.
 *
 * @spec openspec/changes/flow-engine-unification/specs/flow-storage/spec.md
 */
class FlowLocatorTest extends TestCase {
	/**
	 * Build a Flow with the given fields.
	 *
	 * @param array<string, mixed> $fields Overrides.
	 *
	 * @return Flow The flow.
	 */
	private function flow(array $fields = []): Flow {
		// array_key_exists, NOT `?? 'alice'`: an explicit null owner is the whole
		// point of the refusal tests, and `??` treats a present-but-null value
		// as absent — so `['owner' => null]` would silently build an OWNED flow
		// and the refusal tests would pass against a default they never set.
		$owner = 'alice';
		if (array_key_exists('owner', $fields) === true) {
			$owner = $fields['owner'];
		}

		$flow = new Flow();
		$flow->setUuid(($fields['uuid'] ?? 'f1'));
		$flow->setName(($fields['name'] ?? 'A flow'));
		$flow->setEnabled(($fields['enabled'] ?? true));
		$flow->setOwner($owner);
		$flow->setTrigger(($fields['trigger'] ?? 'object.created'));
		$flow->setCron(($fields['cron'] ?? null));
		$flow->setNodes(($fields['nodes'] ?? [['id' => 'n1', 'type' => 'openregister.set-fields']]));
		$flow->setEdges(($fields['edges'] ?? []));
		$flow->setLimits(($fields['limits'] ?? ['maxNodes' => 10]));

		return $flow;
	}//end flow()

	private function locator(FlowMapper $mapper): FlowLocator {
		// An EMPTY trigger index, deliberately: these tests are about the
		// column path, and a flow absent from the index is exactly the flow
		// whose columns still decide. The cutover's own behaviour — nodes
		// first, fallback second — is asserted in FlowLocatorTriggerCutoverTest.
		return new FlowLocator(
			new FlowLocatorStores($mapper, $this->createMock(FlowTriggerMapper::class), $this->publishedVersions()),
			new OneServiceContainer(ObjectOperationsInterface::class, $this->createMock(ObjectService::class)),
			new \Psr\Log\NullLogger()
		);
	}//end locator()

	/**
	 * A version store where every flow has a published version — the shape a
	 * backfilled instance has, so the column-path tests stay about columns.
	 *
	 * @return FlowVersionMapper The mapped double.
	 */
	private function publishedVersions(): FlowVersionMapper {
		$published = new FlowVersion();
		$published->setStatus(FlowVersion::STATUS_PUBLISHED);
		$published->setVersion(1);

		$versions = $this->createMock(FlowVersionMapper::class);
		$versions->method('findPublished')->willReturn($published);

		return $versions;
	}//end publishedVersions()

	public function testResolveFlowReturnsTheDocument(): void {
		$mapper = $this->createMock(FlowMapper::class);
		$mapper->method('findByUuid')->willReturn($this->flow(['uuid' => 'f1']));

		$doc = $this->locator($mapper)->resolveFlow('f1');

		$this->assertSame('f1', $doc['id']);
		$this->assertSame(['maxNodes' => 10], $doc['limits']);
		$this->assertSame('alice', $doc['owner']);
	}//end testResolveFlowReturnsTheDocument()

	public function testAMissingFlowResolvesToNull(): void {
		$mapper = $this->createMock(FlowMapper::class);
		$mapper->method('findByUuid')->willThrowException(new DoesNotExistException('nope'));

		$this->assertNull($this->locator($mapper)->resolveFlow('gone'));
	}//end testAMissingFlowResolvesToNull()

	/**
	 * The memo must cache a MISS too, or a trigger that fires several times for
	 * one object re-queries the store for a flow that is not there.
	 */
	public function testAMissIsMemoisedAndNotRequeried(): void {
		$mapper = $this->createMock(FlowMapper::class);
		$mapper->expects($this->once())
			->method('findByUuid')
			->willThrowException(new DoesNotExistException('nope'));

		$locator = $this->locator($mapper);
		$locator->resolveFlow('gone');
		$locator->resolveFlow('gone');
	}//end testAMissIsMemoisedAndNotRequeried()

	/**
	 * THE RULE THIS CLASS EXISTS TO HOLD. A trigger fires with no acting user, so
	 * an ownerless flow has no identity to execute as. It must be refused, and
	 * refused VISIBLY — dropping it silently is indistinguishable from "no flow
	 * was interested", which is how a misconfigured trigger reads as working.
	 */
	public function testAnOwnerlessFlowIsNotDispatchedByATrigger(): void {
		$mapper = $this->createMock(FlowMapper::class);
		$mapper->method('findByTrigger')->willReturn(
			[
				$this->flow(['uuid' => 'owned', 'owner' => 'alice']),
				$this->flow(['uuid' => 'orphan', 'owner' => null]),
			]
		);

		$ids = $this->locator($mapper)->flowsForEvent(event: 'object.created', table: new RegisterSchemaRef(register: 'r', schema: 's'));

		$this->assertSame(['owned'], $ids, 'the ownerless flow must not be dispatched');
	}//end testAnOwnerlessFlowIsNotDispatchedByATrigger()

	public function testADisabledFlowIsNotDispatchedByATrigger(): void {
		$mapper = $this->createMock(FlowMapper::class);
		$mapper->method('findByTrigger')->willReturn(
			[
				$this->flow(['uuid' => 'off', 'enabled' => false]),
			]
		);

		$this->assertSame([], $this->locator($mapper)->flowsForEvent(event: 'object.created', table: new RegisterSchemaRef(register: 'r', schema: 's')));
	}//end testADisabledFlowIsNotDispatchedByATrigger()

	/**
	 * Positive control for the two refusal tests above: with the same call shape
	 * and a flow that IS dispatchable, the id comes back. Without this, a
	 * flowsForEvent() that returned [] for every input would pass both.
	 */
	public function testADispatchableFlowIsReturned(): void {
		$mapper = $this->createMock(FlowMapper::class);
		$mapper->method('findByTrigger')->willReturn([$this->flow(['uuid' => 'good'])]);

		$this->assertSame(['good'], $this->locator($mapper)->flowsForEvent(event: 'object.created', table: new RegisterSchemaRef(register: 'r', schema: 's')));
	}//end testADispatchableFlowIsReturned()

	/**
	 * Asking which flows listen (every file, share and tag event asks) never
	 * builds the object service; only resolving a run's object does.
	 */
	public function testFindingListeningFlowsNeverBuildsTheObjectService(): void {
		$mapper = $this->createMock(FlowMapper::class);
		$mapper->method('findByTrigger')->willReturn([$this->flow(['uuid' => 'good', 'trigger' => 'file.created'])]);
		$container = $this->createMock(\Psr\Container\ContainerInterface::class);
		$container->expects($this->never())->method('get');
		$locator = new FlowLocator(
			new FlowLocatorStores($mapper, $this->createMock(FlowTriggerMapper::class), $this->publishedVersions()),
			$container,
			new \Psr\Log\NullLogger()
		);

		$this->assertSame(['good'], $locator->flowsForEvent(event: 'file.created', table: new RegisterSchemaRef(register: '', schema: '')));
		$this->assertNull($locator->resolveObject(new \OCA\OpenRegister\Kernel\Contracts\ObjectRef(id: '', register: 'r', schema: 's')));
	}//end testFindingListeningFlowsNeverBuildsTheObjectService()

	public function testScheduledFlowsCarryTheirCronAndOwner(): void {
		$mapper = $this->createMock(FlowMapper::class);
		$mapper->method('findScheduled')->willReturn(
			[
				$this->flow(['uuid' => 's1', 'trigger' => 'schedule', 'cron' => '0 9 * * 1']),
			]
		);

		$candidates = $this->locator($mapper)->scheduledFlows();

		$this->assertCount(1, $candidates);
		$this->assertSame('s1', $candidates[0]['id']);
		$this->assertSame('0 9 * * 1', $candidates[0]['cron']);
		$this->assertSame('alice', $candidates[0]['owner']);
	}//end testScheduledFlowsCarryTheirCronAndOwner()

	public function testAScheduledFlowCarriesWhenItWasLastSaved(): void {
		$saved = $this->flow(['uuid' => 's1', 'trigger' => 'schedule', 'cron' => '0 6 2 12 *']);
		$saved->setCreated(new \DateTime('2026-11-02T21:02:38+00:00'));
		$saved->setUpdated(new \DateTime('2026-11-02T21:02:39+00:00'));
		$created = $this->flow(['uuid' => 's2', 'trigger' => 'schedule', 'cron' => '0 6 2 12 *']);
		$created->setCreated(new \DateTime('2026-11-02T21:02:38+00:00'));
		$unknown = $this->flow(['uuid' => 's3', 'trigger' => 'schedule', 'cron' => '0 6 2 12 *']);

		$mapper = $this->createMock(FlowMapper::class);
		$mapper->method('findScheduled')->willReturn([$saved, $created, $unknown]);

		$candidates = $this->locator($mapper)->scheduledFlows();

		$this->assertSame('2026-11-02T21:02:39+00:00', $candidates[0]['since']);
		$this->assertSame('2026-11-02T21:02:38+00:00', $candidates[1]['since']);
		$this->assertSame('', $candidates[2]['since']);
	}//end testAScheduledFlowCarriesWhenItWasLastSaved()

	public function testAScheduledFlowCarriesItsTriggerTimezone(): void {
		$zoned = $this->flow(['uuid' => 's1', 'trigger' => 'schedule', 'cron' => '0 7 * * *', 'nodes' => [
			['id' => 't0', 'type' => 'openregister.trigger-manual', 'config' => ['timezone' => 'Asia/Tokyo']],
			['id' => 't1', 'type' => 'openregister.trigger-schedule', 'config' => ['cron' => '0 7 * * *', 'runAs' => 'alice', 'timezone' => ' Europe/Amsterdam ']],
		]]);
		$plain = $this->flow(['uuid' => 's2', 'trigger' => 'schedule', 'cron' => '0 7 * * *', 'nodes' => [
			['id' => 't1', 'type' => 'openregister.trigger-schedule', 'config' => ['cron' => '0 7 * * *', 'runAs' => 'alice']],
		]]);

		$mapper = $this->createMock(FlowMapper::class);
		$mapper->method('findScheduled')->willReturn([$zoned, $plain]);

		$candidates = $this->locator($mapper)->scheduledFlows();

		$this->assertSame('Europe/Amsterdam', $candidates[0]['timezone']);
		$this->assertSame('', $candidates[1]['timezone']);
	}//end testAScheduledFlowCarriesItsTriggerTimezone()

	public function testAnOwnerlessScheduledFlowIsNotDispatched(): void {
		$mapper = $this->createMock(FlowMapper::class);
		$mapper->method('findScheduled')->willReturn(
			[
				$this->flow(['uuid' => 's1', 'trigger' => 'schedule', 'cron' => '* * * * *', 'owner' => null]),
			]
		);

		$this->assertSame([], $this->locator($mapper)->scheduledFlows());
	}//end testAnOwnerlessScheduledFlowIsNotDispatched()

	/**
	 * The column fallback refuses a flow with no published version and keeps
	 * its published sibling. Asserted here in the roster-free suite so the
	 * refusal branch is counted by the coverage cell; the behavioural pin
	 * lives in FlowLocatorTriggerCutoverTest too.
	 */
	public function testTheColumnFallbackRefusesAnUnpublishedFlow(): void {
		$mapper = $this->createMock(FlowMapper::class);
		$mapper->method('findByTrigger')->willReturn(
			[$this->flow(['uuid' => 'never-published']), $this->flow(['uuid' => 'published-1'])]
		);

		$published = new FlowVersion();
		$published->setStatus(FlowVersion::STATUS_PUBLISHED);

		$versions = $this->createMock(FlowVersionMapper::class);
		$versions->method('findPublished')->willReturnCallback(
			static function (string $flowUuid) use ($published): ?FlowVersion {
				if ($flowUuid === 'never-published') {
					return null;
				}

				return $published;
			}
		);

		$locator = new FlowLocator(
			new FlowLocatorStores($mapper, $this->createMock(FlowTriggerMapper::class), $versions),
			new OneServiceContainer(ObjectOperationsInterface::class, $this->createMock(ObjectService::class)),
			new \Psr\Log\NullLogger()
		);

		$this->assertSame(['published-1'], $locator->flowsForEvent(event: 'object.created', table: new RegisterSchemaRef(register: 'r', schema: 's')));
	}//end testTheColumnFallbackRefusesAnUnpublishedFlow()

	/**
	 * An unreadable version table fails OPEN: the flow stays matched and the
	 * queue path decides. Roster-free twin of the cutover pin, for coverage.
	 */
	public function testAnUnreadableVersionTableKeepsTheFlowMatched(): void {
		$mapper = $this->createMock(FlowMapper::class);
		$mapper->method('findByTrigger')->willReturn([$this->flow(['uuid' => 'legacy-1'])]);

		$versions = $this->createMock(FlowVersionMapper::class);
		$versions->method('findPublished')->willThrowException(new \RuntimeException('table gone'));

		$locator = new FlowLocator(
			new FlowLocatorStores($mapper, $this->createMock(FlowTriggerMapper::class), $versions),
			new OneServiceContainer(ObjectOperationsInterface::class, $this->createMock(ObjectService::class)),
			new \Psr\Log\NullLogger()
		);

		$this->assertSame(['legacy-1'], $locator->flowsForEvent(event: 'object.created', table: new RegisterSchemaRef(register: 'r', schema: 's')));
	}//end testAnUnreadableVersionTableKeepsTheFlowMatched()

	/**
	 * A store read that throws must not take the triggering action down with it.
	 */
	public function testAStoreFailureYieldsNoFlowsRatherThanThrowing(): void {
		$mapper = $this->createMock(FlowMapper::class);
		$mapper->method('findByTrigger')->willThrowException(new \RuntimeException('db down'));

		$this->assertSame([], $this->locator($mapper)->flowsForEvent(event: 'object.created', table: new RegisterSchemaRef(register: 'r', schema: 's')));
	}//end testAStoreFailureYieldsNoFlowsRatherThanThrowing()
}//end class
