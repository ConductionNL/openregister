<?php

/**
 * The registry subscription and portal delivery mappers against their migrated tables.
 *
 * The services that use them mock both, so their queries only ran on mocked
 * query builders. These tests run them as SQL on the migrated
 * `openregister_registry_subs` and `openregister_portal_deliveries` tables: an
 * object's subscription (one, or keyed for many), the active and the live
 * subscriptions of one registry identity, save and delete; a delivery's
 * identity and state on insert, a task's deliveries in request order, the
 * pending queue, and marking a delivery delivered or failed.
 *
 * It needs a Nextcloud server's classes for the migrated tables, like the other
 * MigratedSqliteDatabase tests, so it runs in CI and not in a bare clone.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db;

use DateTime;
use OCA\OpenRegister\Db\PortalTaskDelivery;
use OCA\OpenRegister\Db\PortalTaskDeliveryMapper;
use OCA\OpenRegister\Db\RegistrySubscription;
use OCA\OpenRegister\Db\RegistrySubscriptionMapper;
use OCA\OpenRegister\Tests\Support\MigratedSqliteDatabase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Db\RegistrySubscriptionMapper::class)]
#[CoversClass(\OCA\OpenRegister\Db\PortalTaskDeliveryMapper::class)]
#[UsesClass(\OCA\OpenRegister\Db\RegistrySubscription::class)]
#[UsesClass(\OCA\OpenRegister\Db\PortalTaskDelivery::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
class SubscriptionAndDeliveryMappersMigratedTest extends TestCase {

	private RegistrySubscriptionMapper $subscriptions;

	private PortalTaskDeliveryMapper $deliveries;

	protected function setUp(): void {
		$database            = new MigratedSqliteDatabase($this, ['openregister_registry_subs', PortalTaskDeliveryMapper::TABLE]);
		$this->subscriptions = new RegistrySubscriptionMapper(db: $database->idbConnection());
		$this->deliveries    = new PortalTaskDeliveryMapper(db: $database->idbConnection());
	}//end setUp()

	/**
	 * Store a subscription.
	 *
	 * @param string $object   The object uuid.
	 * @param string $identity The registry identity.
	 * @param string $state    The state.
	 * @param string $registry The registry.
	 *
	 * @return RegistrySubscription
	 */
	private function subscription(string $object, string $identity, string $state, string $registry='brp'): RegistrySubscription {
		$row = new RegistrySubscription();
		$row->setObjectUuid($object);
		$row->setRegister('r1');
		$row->setSchema('s1');
		$row->setRegistry($registry);
		$row->setIdentityValue($identity);
		$row->setState($state);
		$row->setCreatedAt(new DateTime('2026-12-01 09:00:00'));
		$row->setUpdatedAt(new DateTime('2026-12-01 09:00:00'));

		return $this->subscriptions->save(subscription: $row);
	}//end subscription()

	/**
	 * The object uuids of the given subscriptions, sorted.
	 *
	 * @param RegistrySubscription[] $rows The subscriptions.
	 *
	 * @return string[]
	 */
	private static function objects(array $rows): array {
		$objects = array_map(static fn (RegistrySubscription $row): string => (string) $row->getObjectUuid(), $rows);
		sort($objects);
		return $objects;
	}//end objects()

	/**
	 * An object's subscription, keyed lookups, and the active and live ones of an identity.
	 *
	 * @return void
	 */
	public function testSubscriptionReaders(): void {
		$this->subscription(object: 'obj-a', identity: '999990019', state: RegistrySubscription::STATE_ACTIVE);
		$this->subscription(object: 'obj-b', identity: '999990019', state: RegistrySubscription::STATE_REQUESTED);
		$this->subscription(object: 'obj-c', identity: '999990019', state: RegistrySubscription::STATE_ENDED);
		$this->subscription(object: 'obj-d', identity: '999990019', state: RegistrySubscription::STATE_ACTIVE, registry: 'kvk');
		$this->subscription(object: 'obj-e', identity: '999990020', state: RegistrySubscription::STATE_ACTIVE);

		$this->assertSame('999990020', $this->subscriptions->findForObject(objectUuid: 'obj-e')?->getIdentityValue());
		$this->assertNull($this->subscriptions->findForObject(objectUuid: 'obj-none'));

		$keyed = $this->subscriptions->findForObjects(objectUuids: ['obj-a', 'obj-c', 'obj-none']);
		ksort($keyed);
		$this->assertSame(['obj-a', 'obj-c'], array_keys($keyed));
		$this->assertSame(RegistrySubscription::STATE_ENDED, $keyed['obj-c']->getState());
		$this->assertSame([], $this->subscriptions->findForObjects(objectUuids: []));

		$this->assertSame(['obj-a'], self::objects($this->subscriptions->findActiveByIdentity(registry: 'brp', identityValue: '999990019')));
		$this->assertSame(['obj-a', 'obj-b'], self::objects($this->subscriptions->findLiveByIdentity(registry: 'brp', identityValue: '999990019')));
		$this->assertSame(['obj-d'], self::objects($this->subscriptions->findLiveByIdentity(registry: 'kvk', identityValue: '999990019')));
	}//end testSubscriptionReaders()

	/**
	 * Save updates a stored subscription in place; delete removes an object's one.
	 *
	 * @return void
	 */
	public function testSubscriptionSaveAndDelete(): void {
		$row = $this->subscription(object: 'obj-a', identity: '999990019', state: RegistrySubscription::STATE_REQUESTED);
		$row->setState(RegistrySubscription::STATE_ACTIVE);
		$this->subscriptions->save(subscription: $row);

		$read = $this->subscriptions->findForObject(objectUuid: 'obj-a');
		$this->assertSame($row->getId(), $read?->getId());
		$this->assertSame(RegistrySubscription::STATE_ACTIVE, $read->getState());

		$this->subscriptions->deleteForObject(objectUuid: 'obj-none');
		$this->subscriptions->deleteForObject(objectUuid: 'obj-a');
		$this->assertNull($this->subscriptions->findForObject(objectUuid: 'obj-a'));
	}//end testSubscriptionSaveAndDelete()

	/**
	 * Store a delivery.
	 *
	 * @param string      $task        The task uuid.
	 * @param string      $party       The party reference, used as a label.
	 * @param string|null $requestedAt When requested, or null for now.
	 * @param string|null $state       The state, or null for the default.
	 *
	 * @return PortalTaskDelivery
	 */
	private function delivery(string $task, string $party, ?string $requestedAt=null, ?string $state=null): PortalTaskDelivery {
		$row = new PortalTaskDelivery();
		$row->setTaskUuid($task);
		$row->setPartyReference($party);
		$row->setChannel('portal');
		$row->setKind('task');
		$row->setState($state);
		$row->setRequestedAt($requestedAt === null ? null : new DateTime($requestedAt));

		return $this->deliveries->insert($row);
	}//end delivery()

	/**
	 * The party labels of the given deliveries, in the order they came back.
	 *
	 * @param PortalTaskDelivery[] $rows The deliveries.
	 *
	 * @return string[]
	 */
	private static function parties(array $rows): array {
		return array_map(static fn (PortalTaskDelivery $row): string => (string) $row->getPartyReference(), $rows);
	}//end parties()

	/**
	 * Insert fills identity and state; a task's deliveries and the pending queue in request order.
	 *
	 * @return void
	 */
	public function testDeliveryReaders(): void {
		$fresh = $this->delivery(task: 'task-1', party: 'd-now');
		$this->assertSame(36, strlen((string) $fresh->getUuid()));
		$this->assertSame(PortalTaskDelivery::STATE_REQUESTED, $fresh->getState());
		$this->assertNotNull($fresh->getRequestedAt());
		$this->assertNotNull($fresh->getCreated());

		$this->delivery(task: 'task-1', party: 'd-old', requestedAt: '2026-12-01 09:00:00');
		$this->delivery(task: 'task-2', party: 'd-2', requestedAt: '2026-12-02 09:00:00');
		$this->delivery(task: 'task-1', party: 'd-done', requestedAt: '2026-12-01 08:00:00', state: PortalTaskDelivery::STATE_DELIVERED);

		$this->assertSame(['d-done', 'd-old', 'd-now'], self::parties($this->deliveries->findForTask(taskUuid: 'task-1')));
		$this->assertSame(['d-old', 'd-2', 'd-now'], self::parties($this->deliveries->findPending()));
		$this->assertSame(['d-old'], self::parties($this->deliveries->findPending(limit: 0)));
		$this->assertSame('d-2', $this->deliveries->findByUuid(uuid: (string) $this->deliveries->findForTask(taskUuid: 'task-2')[0]->getUuid())->getPartyReference());
	}//end testDeliveryReaders()

	/**
	 * Marking delivered clears the error and stamps the time; marking failed keeps a capped error.
	 *
	 * @return void
	 */
	public function testMarkDeliveredAndFailed(): void {
		$row = $this->delivery(task: 'task-1', party: 'd-1', requestedAt: '2026-12-01 09:00:00');

		$this->deliveries->markFailed(delivery: $row, error: str_repeat('x', 1200));
		$failed = $this->deliveries->findByUuid(uuid: (string) $row->getUuid());
		$this->assertSame(PortalTaskDelivery::STATE_FAILED, $failed->getState());
		$this->assertSame(1000, strlen((string) $failed->getError()));
		$this->assertSame([], $this->deliveries->findPending());

		$this->deliveries->markDelivered(delivery: $failed);
		$delivered = $this->deliveries->findByUuid(uuid: (string) $row->getUuid());
		$this->assertSame(PortalTaskDelivery::STATE_DELIVERED, $delivered->getState());
		$this->assertNull($delivered->getError());
		$this->assertNotNull($delivered->getDeliveredAt());
	}//end testMarkDeliveredAndFailed()
}//end class
