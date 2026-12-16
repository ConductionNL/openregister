<?php

/**
 * The role interfaces MessageChannelsInterface extends.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Kernel\Contracts
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Kernel\Contracts;

use OCA\OpenRegister\Kernel\Contracts\Notifications\ChannelDeliveryInterface;
use OCA\OpenRegister\Kernel\Contracts\Notifications\MailChannelInterface;
use OCA\OpenRegister\Kernel\Contracts\Notifications\MessageChannelsInterface;
use OCA\OpenRegister\Kernel\Contracts\Notifications\MessageTemplatingInterface;
use OCA\OpenRegister\Kernel\Contracts\Notifications\PushChannelInterface;
use OCA\OpenRegister\Notifications\Service\Notification\MessageChannels;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * The split keeps the whole MessageChannelsInterface port: every role is extended, every method and constant is declared once.
 */
final class MessageChannelsRolesTest extends TestCase {

	private const ROLES = [
		MailChannelInterface::class,
		ChannelDeliveryInterface::class,
		PushChannelInterface::class,
		MessageTemplatingInterface::class,
	];

	public function testThePortExtendsEveryRoleAndTheImplementationStillImplementsIt(): void {
		foreach (self::ROLES as $role) {
			$this->assertContains($role, class_implements(MessageChannelsInterface::class));
			$this->assertContains($role, class_implements(MessageChannels::class));
		}

		$this->assertContains(MessageChannelsInterface::class, class_implements(MessageChannels::class));
	}

	public function testEveryMethodAndConstantLivesInExactlyOneRole(): void {
		$methods   = [];
		$constants = [];
		foreach (self::ROLES as $role) {
			$reflection = new ReflectionClass($role);
			foreach ($reflection->getMethods() as $method) {
				$methods[] = $method->getName();
			}

			$constants = array_merge($constants, array_keys($reflection->getConstants()));
		}

		$this->assertCount(7, $methods);
		$this->assertSame($methods, array_values(array_unique($methods)));
		$this->assertCount(5, $constants);
		$this->assertSame($constants, array_values(array_unique($constants)));
	}

	public function testTheConstantsStayReadableThroughThePort(): void {
		$this->assertSame('openregister', MessageChannelsInterface::APP_ID);
		$this->assertSame('dispatched', MessageChannelsInterface::OUTCOME_DISPATCHED);
		$this->assertSame('kill-switch', MessageChannelsInterface::OUTCOME_KILL_SWITCH);
		$this->assertSame('or-object', MessageChannelsInterface::PUSH_OBJECT);
		$this->assertSame('or-collection', MessageChannelsInterface::PUSH_COLLECTION);
	}
}
