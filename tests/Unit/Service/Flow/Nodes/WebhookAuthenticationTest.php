<?php

/**
 * Direct test of the stateless webhook authentication reader.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Flow\Nodes
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow\Nodes;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\Flow\Nodes\TriggerWebhookNode;
use OCA\OpenRegister\Service\Flow\Nodes\WebhookAuthentication;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Pins WebhookAuthentication::of and that TriggerWebhookNode answers the same.
 */
#[CoversClass(\OCA\OpenRegister\Service\Flow\Nodes\WebhookAuthentication::class)]
#[CoversClass(\OCA\OpenRegister\Service\Flow\Nodes\TriggerWebhookNode::class)]
final class WebhookAuthenticationTest extends TestCase {

	/**
	 * No declaration means signature; a declared value, known or not, is kept as is.
	 *
	 * @return void
	 */
	public function testTheDeclaredMethodOrSignature(): void {
		$this->assertSame('signature', WebhookAuthentication::DEFAULT);
		$this->assertSame(WebhookAuthentication::DEFAULT, TriggerWebhookNode::AUTH_SIGNATURE);
		$this->assertSame('signature', WebhookAuthentication::of([]));
		$this->assertSame('signature', WebhookAuthentication::of(['authentication' => null]));
		$this->assertSame('signature', WebhookAuthentication::of(['authentication' => '']));
		$this->assertSame('none', WebhookAuthentication::of(['authentication' => 'none']));
		$this->assertSame('bogus', WebhookAuthentication::of(['authentication' => 'bogus']));
		$this->assertSame(['x'], WebhookAuthentication::of(['authentication' => ['x']]));
		$this->assertSame('secret', TriggerWebhookNode::authenticationOf(['authentication' => 'secret']));
	}//end testTheDeclaredMethodOrSignature()
}//end class
