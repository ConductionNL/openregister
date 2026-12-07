<?php

/**
 * An "HH:MM" time with a trailing newline is no time of day: not for a delivery window,
 * not for a digest's `at` when it is declared, not when the schedule is evaluated.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Notifications\Service\Notification;

use InvalidArgumentException;
use OCA\OpenRegister\Notifications\Service\Notification\DigestScheduleEvaluator;
use OCA\OpenRegister\Notifications\Service\Notification\NotificationDeliveryWindowService;
use OCA\OpenRegister\Notifications\Service\Notification\NotificationDigestValidator;
use OCP\IConfig;
use PHPUnit\Framework\TestCase;

class NotificationTimeOfDayLineEndingTest extends TestCase {

	/**
	 * The delivery-window service under test.
	 *
	 * @var NotificationDeliveryWindowService
	 */
	private NotificationDeliveryWindowService $windows;

	protected function setUp(): void {
		parent::setUp();
		$this->windows = new NotificationDeliveryWindowService($this->createMock(IConfig::class));
	}//end setUp()

	public function testADeliveryWindowTimeWithALineEndingIsRefused(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('"start" must be an "HH:MM" time string.');

		$this->windows->validateAndNormalize(['start' => "22:00\n", 'end' => '07:00']);
	}//end testADeliveryWindowTimeWithALineEndingIsRefused()

	public function testADigestTimeWithALineEndingIsNotEvaluable(): void {
		$evaluator = new DigestScheduleEvaluator($this->windows);

		$this->assertTrue($evaluator->isValidDigestSpec(['schedule' => 'daily', 'at' => '07:00']));
		$this->assertFalse($evaluator->isValidDigestSpec(['schedule' => 'daily', 'at' => "07:00\n"]));
	}//end testADigestTimeWithALineEndingIsNotEvaluable()

	public function testADeclaredDigestTimeWithALineEndingIsAFault(): void {
		$faults = (new NotificationDigestValidator())->validate(['digest' => ['schedule' => 'daily', 'at' => "07:00\n"]], 'nightly');
		$codes = array_column($faults, 'code');

		$this->assertSame(['notification-digest-bad-time'], $codes);
	}//end testADeclaredDigestTimeWithALineEndingIsAFault()
}//end class
