<?php

/**
 * WebhookSubscriptionsTest
 *
 * The webhook subscriptions port: rows come back as serialised arrays with the
 * secret masked, subscribe creates and answers the id, resubscribe updates.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/notificatie-engine/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

use OCA\OpenRegister\Db\Webhook;
use OCA\OpenRegister\Db\WebhookMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\Integrations\WebhookSubscriptionsInterface;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCA\OpenRegister\Service\Integration\IntegrationWiring;
use OCA\OpenRegister\Service\WebhookSubscriptions;
use PHPUnit\Framework\TestCase;

/**
 * WebhookSubscriptions over a mocked webhook mapper.
 */
final class WebhookSubscriptionsTest extends TestCase {

	/**
	 * Integrations binds the port to the implementation.
	 *
	 * @return void
	 */
	public function testIntegrationsBindsThePort(): void {
		$this->assertSame(WebhookSubscriptions::class, IntegrationWiring::bindings()[WebhookSubscriptionsInterface::class]);
	}//end testIntegrationsBindsThePort()

	/**
	 * Every row comes back serialised, with the secret masked.
	 *
	 * @return void
	 */
	public function testSubscriptionsAreSerialisedRows(): void {
		$webhook = new Webhook();
		$webhook->setId(7);
		$webhook->setName('or-notif-meeting-closed');
		$webhook->setSecret('s3cret-value');

		$mapper = $this->createMock(WebhookMapperInterface::class);
		$mapper->expects($this->once())->method('findAll')
			->with($this->isInstanceOf(ListQuery::class))
			->willReturn([$webhook]);

		$rows = (new WebhookSubscriptions($mapper))->subscriptions();

		$this->assertCount(1, $rows);
		$this->assertSame(7, $rows[0]['id']);
		$this->assertSame('or-notif-meeting-closed', $rows[0]['name']);
		$this->assertNotSame('s3cret-value', $rows[0]['secret']);
	}//end testSubscriptionsAreSerialisedRows()

	/**
	 * Subscribe creates the row and answers its id; resubscribe updates by id.
	 *
	 * @return void
	 */
	public function testSubscribeAndResubscribe(): void {
		$created = new Webhook();
		$created->setId(11);

		$mapper = $this->createMock(WebhookMapperInterface::class);
		$mapper->expects($this->once())->method('createFromArray')->with(['name' => 'a'])->willReturn($created);
		$mapper->expects($this->once())->method('updateFromArray')->with(11, ['name' => 'b'])->willReturn($created);

		$subscriptions = new WebhookSubscriptions($mapper);
		$this->assertSame(11, $subscriptions->subscribe(definition: ['name' => 'a']));
		$subscriptions->resubscribe(webhookId: 11, definition: ['name' => 'b']);
	}//end testSubscribeAndResubscribe()
}//end class
