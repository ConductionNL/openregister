<?php

/**
 * Characterisation of WebhookMapper::updateStatistics().
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db;

use OCA\OpenRegister\Db\Webhook;
use OCA\OpenRegister\Db\WebhookMapper;
use OCA\OpenRegister\Service\SystemOperationContext;
use PHPUnit\Framework\TestCase;

/**
 * The counters and timestamps one delivery outcome writes, and that it is persisted.
 */
final class WebhookMapperUpdateStatisticsTest extends TestCase {

	/**
	 * A success counts the delivery and the success and stamps triggered and success.
	 *
	 * @return void
	 */
	public function testSuccessCountsAndStampsSuccess(): void {
		$webhook = $this->webhook();
		$saved = $this->mapper()->updateStatistics(webhook: $webhook, success: true);

		$this->assertSame($webhook, $saved);
		$this->assertSame([5, 3, 1], [$webhook->getTotalDeliveries(), $webhook->getSuccessfulDeliveries(), $webhook->getFailedDeliveries()]);
		$this->assertNotNull($webhook->getLastTriggeredAt());
		$this->assertNotNull($webhook->getLastSuccessAt());
		$this->assertNull($webhook->getLastFailureAt());
	}//end testSuccessCountsAndStampsSuccess()

	/**
	 * A failure counts the delivery and the failure and stamps triggered and failure.
	 *
	 * @return void
	 */
	public function testFailureCountsAndStampsFailure(): void {
		$webhook = $this->webhook();
		$saved = $this->mapper()->updateStatistics(webhook: $webhook, success: false);

		$this->assertSame($webhook, $saved);
		$this->assertSame([5, 2, 2], [$webhook->getTotalDeliveries(), $webhook->getSuccessfulDeliveries(), $webhook->getFailedDeliveries()]);
		$this->assertNotNull($webhook->getLastTriggeredAt());
		$this->assertNull($webhook->getLastSuccessAt());
		$this->assertNotNull($webhook->getLastFailureAt());
	}//end testFailureCountsAndStampsFailure()

	/**
	 * A webhook with 4 deliveries, 2 successful and 1 failed, never triggered.
	 *
	 * @return Webhook The webhook.
	 */
	/**
	 * The counters are written by id without update(): update()'s RBAC check
	 * refused a delivery job run by webcron or AJAX cron (no user), so a
	 * delivered event was logged as failed. No system elevation is involved.
	 *
	 * @return void
	 */
	public function testCountersBypassTheEditPath(): void {
		$mapper = $this->getMockBuilder(WebhookMapper::class)
			->disableOriginalConstructor()
			->onlyMethods(['update', 'writeCounters'])
			->getMock();
		$mapper->expects($this->never())->method('update');
		$mapper->expects($this->once())->method('writeCounters')->with($this->isInstanceOf(Webhook::class), false);

		$webhook = $this->webhook();
		$webhook->setName('dirty');
		$mapper->updateStatistics(webhook: $webhook, success: false);

		$this->assertSame([], $webhook->getUpdatedFields());
		$this->assertFalse((new SystemOperationContext())->isActive());
	}//end testCountersBypassTheEditPath()

	private function webhook(): Webhook {
		$webhook = new Webhook();
		$webhook->setTotalDeliveries(4);
		$webhook->setSuccessfulDeliveries(2);
		$webhook->setFailedDeliveries(1);
		return $webhook;
	}//end webhook()

	/**
	 * A mapper that writes the counters once and never goes through update().
	 *
	 * @return WebhookMapper The mapper.
	 */
	private function mapper(): WebhookMapper {
		$mapper = $this->getMockBuilder(WebhookMapper::class)
			->disableOriginalConstructor()
			->onlyMethods(['update', 'writeCounters'])
			->getMock();
		$mapper->expects($this->never())->method('update');
		$mapper->expects($this->once())->method('writeCounters');
		return $mapper;
	}//end mapper()
}//end class
