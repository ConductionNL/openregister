<?php

/**
 * Tests for WebhookDeliveryOutcome.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Db
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Db;

use OCA\OpenRegister\Db\Webhook;
use OCA\OpenRegister\Db\WebhookDeliveryOutcome;
use PHPUnit\Framework\TestCase;

/**
 * A delivery's outcome counts on the webhook and names the columns it writes.
 */
final class WebhookDeliveryOutcomeTest extends TestCase {

	/**
	 * A success adds one to the total and to the successes, and stamps only the success.
	 *
	 * @return void
	 */
	public function testASuccessCountsAndStampsTheSuccess(): void {
		$webhook = $this->webhook();

		(new WebhookDeliveryOutcome(success: true))->count(webhook: $webhook);

		$this->assertSame([5, 3, 1], [$webhook->getTotalDeliveries(), $webhook->getSuccessfulDeliveries(), $webhook->getFailedDeliveries()]);
		$this->assertNotNull($webhook->getLastTriggeredAt());
		$this->assertNotNull($webhook->getLastSuccessAt());
		$this->assertNull($webhook->getLastFailureAt());
	}//end testASuccessCountsAndStampsTheSuccess()

	/**
	 * A failure adds one to the total and to the failures, and stamps only the failure.
	 *
	 * @return void
	 */
	public function testAFailureCountsAndStampsTheFailure(): void {
		$webhook = $this->webhook();

		(new WebhookDeliveryOutcome(success: false))->count(webhook: $webhook);

		$this->assertSame([5, 2, 2], [$webhook->getTotalDeliveries(), $webhook->getSuccessfulDeliveries(), $webhook->getFailedDeliveries()]);
		$this->assertNotNull($webhook->getLastTriggeredAt());
		$this->assertNull($webhook->getLastSuccessAt());
		$this->assertNotNull($webhook->getLastFailureAt());
	}//end testAFailureCountsAndStampsTheFailure()

	/**
	 * Each outcome writes its own counter and moment columns, with its own moment.
	 *
	 * @return void
	 */
	public function testEachOutcomeNamesItsOwnColumns(): void {
		$webhook = $this->webhook();
		$success = new WebhookDeliveryOutcome(success: true);
		$failure = new WebhookDeliveryOutcome(success: false);
		$success->count(webhook: $webhook);
		$failure->count(webhook: $webhook);

		$this->assertSame(['successful_deliveries', 'last_success_at', $webhook->getLastSuccessAt()], $success->columns(webhook: $webhook));
		$this->assertSame(['failed_deliveries', 'last_failure_at', $webhook->getLastFailureAt()], $failure->columns(webhook: $webhook));
	}//end testEachOutcomeNamesItsOwnColumns()

	/**
	 * A webhook with 4 deliveries, 2 successful and 1 failed, never triggered.
	 *
	 * @return Webhook The webhook.
	 */
	private function webhook(): Webhook {
		$webhook = new Webhook();
		$webhook->setTotalDeliveries(4);
		$webhook->setSuccessfulDeliveries(2);
		$webhook->setFailedDeliveries(1);
		return $webhook;
	}//end webhook()
}//end class
