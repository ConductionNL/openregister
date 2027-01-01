<?php

/**
 * Sending SMS, WhatsApp and e-mail is rate limited per signed-in user.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/integration-message-dispatch/spec.md
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Controller;

use OCA\OpenRegister\Controller\MessageDispatchController;
use OCP\AppFramework\Http\Attribute\UserRateLimit;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * Every message costs money or reputation, so a signed-in user may not send an unbounded number (#5147).
 */
#[CoversNothing]
final class MessageDispatchRateLimitTest extends TestCase {

	/**
	 * The send actions.
	 *
	 * @return array<string, array{string}>
	 */
	public static function sendMethods(): array {
		return [
			'smsSend'      => ['smsSend'],
			'whatsappSend' => ['whatsappSend'],
			'emailSend'    => ['emailSend'],
		];
	}//end sendMethods()

	/**
	 * A send action carries a finite per-user limit.
	 *
	 * @param string $method The MessageDispatchController method.
	 *
	 * @return void
	 */
	#[DataProvider('sendMethods')]
	public function testSendingIsLimitedPerUser(string $method): void {
		$limits = (new ReflectionMethod(MessageDispatchController::class, $method))->getAttributes(UserRateLimit::class);

		$this->assertCount(1, $limits);
		$limit = $limits[0]->newInstance();
		$this->assertSame(30, $limit->getLimit());
		$this->assertSame(60, $limit->getPeriod());
	}//end testSendingIsLimitedPerUser()
}//end class
