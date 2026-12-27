<?php

/**
 * The outcome a notification run's tally reports.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Notifications\Service\Notification
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Notifications\Service\Notification;

use OCA\OpenRegister\Notifications\Service\Notification\NotificationRunTally;
use PHPUnit\Framework\TestCase;

/**
 * NotificationRunTally::outcome: skipped, sent, failed or partial.
 */
class NotificationRunTallyOutcomeTest extends TestCase {

	public function testARunWithoutDeliveriesIsSkipped(): void {
		$this->assertSame(NotificationRunTally::SKIPPED, (new NotificationRunTally())->outcome());
	}

	public function testASkipReasonWinsOverDeliveries(): void {
		$tally = new NotificationRunTally();
		$tally->delivery(channel: 'mail', delivered: true);
		$tally->skip(reason: NotificationRunTally::REASON_QUIET_HOURS);

		$this->assertSame(NotificationRunTally::SKIPPED, $tally->outcome());
	}

	public function testEveryDeliverySentIsSent(): void {
		$tally = new NotificationRunTally();
		$tally->delivery(channel: 'mail', delivered: true);
		$tally->delivery(channel: 'push', delivered: true);

		$this->assertSame(NotificationRunTally::SENT, $tally->outcome());
	}

	public function testEveryDeliveryFailedIsFailed(): void {
		$tally = new NotificationRunTally();
		$tally->delivery(channel: 'mail', delivered: false);

		$this->assertSame(NotificationRunTally::FAILED, $tally->outcome());
	}

	public function testSomeSentAndSomeFailedIsPartial(): void {
		$tally = new NotificationRunTally();
		$tally->delivery(channel: 'mail', delivered: true);
		$tally->delivery(channel: 'push', delivered: false);

		$this->assertSame(NotificationRunTally::PARTIAL, $tally->outcome());
	}

	public function testAHeldRecipientMakesASentRunPartial(): void {
		$tally = new NotificationRunTally();
		$tally->delivery(channel: 'mail', delivered: true);
		$tally->held(gate: NotificationRunTally::REASON_RATE_LIMIT);

		$this->assertSame(NotificationRunTally::PARTIAL, $tally->outcome());
	}

	public function testAHeldRecipientMakesAFailedRunPartial(): void {
		$tally = new NotificationRunTally();
		$tally->delivery(channel: 'mail', delivered: false);
		$tally->held(gate: NotificationRunTally::REASON_RATE_LIMIT);

		$this->assertSame(NotificationRunTally::PARTIAL, $tally->outcome());
	}
}
