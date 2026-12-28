<?php

/**
 * Tests for RegistryInboundUpdateApplier: settling a requested subscription, refusing, patching and recording.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Registry
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/registry-subscriptions/specs/registry-subscriptions/spec.md#requirement-an-inbound-registry-update-writes-owned-properties-only
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Registry;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\RegistrySubscription;
use OCA\OpenRegister\Db\RegistrySubscriptionMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectPatch;
use OCA\OpenRegister\Service\Registry\InboundUpdate;
use OCA\OpenRegister\Service\Registry\RegistryIdentity;
use OCA\OpenRegister\Service\Registry\RegistryInboundServices;
use OCA\OpenRegister\Service\Registry\RegistryInboundUpdateApplier;
use OCA\OpenRegister\Service\Registry\RegistrySubscriptionNotifier;
use OCA\OpenRegister\Service\Registry\RegistryUpdateTargetGuard;
use OCA\OpenRegister\Service\ObjectService;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use RuntimeException;

/**
 * Tests for RegistryInboundUpdateApplier.
 */
class RegistryInboundUpdateApplierTest extends TestCase {

	private RegistrySubscriptionMapperInterface&MockObject $mapper;
	private RegistrySubscriptionNotifier&MockObject $notifier;
	private ObjectService&MockObject $objects;
	private RegistryUpdateTargetGuard&MockObject $guard;
	private RegistryInboundUpdateApplier $applier;

	protected function setUp(): void {
		parent::setUp();
		$this->mapper   = $this->createMock(RegistrySubscriptionMapperInterface::class);
		$this->notifier = $this->createMock(RegistrySubscriptionNotifier::class);
		$this->objects  = $this->createMock(ObjectService::class);
		$this->guard    = $this->createMock(RegistryUpdateTargetGuard::class);
		$this->applier  = new RegistryInboundUpdateApplier(
			subscriptionMapper: $this->mapper,
			notifier: $this->notifier,
			inbound: new RegistryInboundServices(objectService: $this->objects, updateTargetGuard: $this->guard),
			logger: new NullLogger()
		);
	}

	/**
	 * A subscription row in the given state for object obj-1.
	 *
	 * @param string $state The row's state.
	 *
	 * @return RegistrySubscription The row.
	 */
	private function row(string $state): RegistrySubscription {
		$row = new RegistrySubscription();
		$row->setObjectUuid('obj-1');
		$row->setState($state);

		return $row;
	}

	/**
	 * An update for brp/123 offering the given properties.
	 *
	 * @param array<string, mixed> $properties The offered properties.
	 * @param string|null          $state      The connector's subscription state, if it sent one.
	 * @param string               $error      The connector's error, if any.
	 *
	 * @return InboundUpdate The update.
	 */
	private function update(array $properties, ?string $state = null, string $error = ''): InboundUpdate {
		return new InboundUpdate(
			identity: new RegistryIdentity(registry: 'brp', identityValue: '123'),
			properties: $properties,
			eventReference: 'evt-7',
			subscriptionState: $state,
			error: $error
		);
	}

	public function testNoSubscriptionMatchesNothing(): void {
		$this->mapper->method('findLiveByIdentity')->willReturn([]);

		$this->assertSame(['matched' => 0, 'applied' => [], 'rejected' => []], $this->applier->apply(update: $this->update(properties: ['naam' => 'X'])));
	}

	public function testARequestedRowTheConnectorCouldNotSubscribeFailsWithItsReasonAndIsNotPatched(): void {
		$row = $this->row(state: RegistrySubscription::STATE_REQUESTED);
		$this->mapper->method('findLiveByIdentity')->willReturn([$row]);
		$this->mapper->expects($this->once())->method('save');
		$this->objects->expects($this->never())->method('patchObject');

		$result = $this->applier->apply(update: $this->update(properties: [], state: RegistrySubscription::STATE_FAILED, error: 'unknown BSN'));

		$this->assertSame(1, $result['matched']);
		$this->assertSame(RegistrySubscription::STATE_FAILED, $row->getState());
		$this->assertSame('unknown BSN', $row->getRefusalReason());
	}

	public function testAConfirmationMakesARequestedRowActiveWithoutAWrite(): void {
		$row = $this->row(state: RegistrySubscription::STATE_REQUESTED);
		$this->mapper->method('findLiveByIdentity')->willReturn([$row]);
		$this->guard->method('evaluate')->willReturn(['allowed' => true, 'rejected' => []]);
		$this->objects->expects($this->never())->method('patchObject');

		$result = $this->applier->apply(update: $this->update(properties: []));

		$this->assertSame(RegistrySubscription::STATE_ACTIVE, $row->getState());
		$this->assertNull($row->getRefusalReason());
		$this->assertSame([], $result['applied']);
	}

	public function testAFailureWithoutAnErrorIsStoredWithThePlainReason(): void {
		$row = $this->row(state: RegistrySubscription::STATE_REQUESTED);
		$this->mapper->method('findLiveByIdentity')->willReturn([$row]);
		$this->objects->expects($this->never())->method('patchObject');

		$this->applier->apply(update: $this->update(properties: [], state: RegistrySubscription::STATE_FAILED, error: ''));

		$this->assertSame(RegistrySubscription::STATE_FAILED, $row->getState());
		$this->assertSame('The connector could not subscribe.', $row->getRefusalReason());
	}

	public function testAnOwnedUpdateIsPatchedStampedAndAudited(): void {
		$row = $this->row(state: RegistrySubscription::STATE_ACTIVE);
		$this->mapper->method('findLiveByIdentity')->willReturn([$row]);
		$this->guard->method('evaluate')->willReturn(['allowed' => true, 'rejected' => []]);
		$patched = new ObjectEntity();
		$this->objects->expects($this->once())->method('patchObject')
			->with($this->callback(fn (ObjectPatch $patch): bool => $patch->objectId === 'obj-1' && $patch->data === ['naam' => 'X']))
			->willReturn($patched);
		$this->notifier->expects($this->once())->method('auditInboundUpdate')->with($patched, $this->anything());

		$result = $this->applier->apply(update: $this->update(properties: ['naam' => 'X']));

		$this->assertSame(['obj-1'], $result['applied']);
		$this->assertSame('evt-7', $row->getLastUpdateSource());
	}

	public function testAnUpdateTheGuardRefusesIsRejectedWhole(): void {
		$this->mapper->method('findLiveByIdentity')->willReturn([$this->row(state: RegistrySubscription::STATE_ACTIVE)]);
		$this->guard->method('evaluate')->willReturn(['allowed' => false, 'rejected' => ['adres']]);
		$this->objects->expects($this->never())->method('patchObject');

		$result = $this->applier->apply(update: $this->update(properties: ['naam' => 'X', 'adres' => 'Y']));

		$this->assertSame([], $result['applied']);
		$this->assertSame([['objectUuid' => 'obj-1', 'properties' => ['adres']]], $result['rejected']);
	}

	public function testAWriteThatFailsIsRejectedWithEveryOfferedProperty(): void {
		$this->mapper->method('findLiveByIdentity')->willReturn([$this->row(state: RegistrySubscription::STATE_ACTIVE)]);
		$this->guard->method('evaluate')->willReturn(['allowed' => true, 'rejected' => []]);
		$this->objects->method('patchObject')->willThrowException(new RuntimeException('locked'));
		$this->notifier->expects($this->never())->method('auditInboundUpdate');

		$result = $this->applier->apply(update: $this->update(properties: ['naam' => 'X', 'adres' => 'Y']));

		$this->assertSame([['objectUuid' => 'obj-1', 'properties' => ['naam', 'adres']]], $result['rejected']);
	}
}
