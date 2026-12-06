<?php

/**
 * Flow helpers that only their callers reached, called directly.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Flow
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

use OCA\OpenRegister\Notifications\Service\Notification\NotificationRecipientResolverInterface;
use OCA\OpenRegister\Service\Flow\FlowAccessInterface;
use OCA\OpenRegister\Service\Flow\FlowMessagingService;
use OCA\OpenRegister\Service\Flow\FlowNodeRegistryInterface;
use OCA\OpenRegister\Service\Flow\FlowNodeRightsGuard;
use OCA\OpenRegister\Service\Flow\FlowRecipientAddresses;
use OCA\OpenRegister\Service\Flow\FlowSend;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * FlowNodeRightsGuard::adminMap, FlowRecipientAddresses::policyFor and FlowSend::add.
 *
 * @spec openspec/specs/flow-engine/spec.md
 */
class FlowHelpersDirectTest extends TestCase {
	private function guard(string $stored): FlowNodeRightsGuard {
		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default): string => ($app === 'openregister' && $key === FlowNodeRightsGuard::CONFIG_KEY) ? $stored : $default
		);
		return new FlowNodeRightsGuard($this->createMock(FlowNodeRegistryInterface::class), $this->createMock(FlowAccessInterface::class), $config);
	}

	/**
	 * @return array<string, array{0: string, 1: array<string, string|null>}>
	 */
	public static function storedMaps(): array {
		return [
			'nothing stored'          => ['{}', []],
			'not json'                => ['not json', []],
			'json but no map'         => ['"text"', []],
			'a right per node'        => ['{"openregister.sendEmail":"flow.mail","openregister.writeFile":"flow.files"}', ['openregister.sendEmail' => 'flow.mail', 'openregister.writeFile' => 'flow.files']],
			'null lifts the right'    => ['{"openregister.sendEmail":null}', ['openregister.sendEmail' => null]],
			'empty right dropped'     => ['{"openregister.sendEmail":"","openregister.writeFile":"flow.files"}', ['openregister.writeFile' => 'flow.files']],
			'non-text right dropped'  => ['{"openregister.sendEmail":7,"openregister.audit":["a"],"openregister.writeFile":true}', []],
			'empty node type dropped' => ['{"":"flow.mail"}', []],
			'a list has no types'     => ['["flow.mail"]', []],
		];
	}

	/**
	 * @param array<string, string|null> $expected
	 */
	#[DataProvider('storedMaps')]
	public function testAdminMapKeepsOnlyNodeTypesWithATextRightOrNull(string $stored, array $expected): void {
		$this->assertSame($expected, $this->guard($stored)->adminMap());
	}

	public function testTheObjectModeCollectsTheAddressesOnTheItemOnce(): void {
		$addresses = new FlowRecipientAddresses($this->createMock(NotificationRecipientResolverInterface::class));

		$policy = $addresses->policyFor(
			['email' => ' Anna@Example.org ', 'contacts' => [['mail' => 'bob@example.org'], 'anna@example.org', 'not an address', 3, null]],
			FlowMessagingService::EXTERNAL_OBJECT
		);

		$this->assertSame(FlowMessagingService::EXTERNAL_OBJECT, $policy->mode);
		$this->assertSame(['anna@example.org' => true, 'bob@example.org' => true], $policy->onItem);
	}

	public function testOtherModesReadNothingOffTheItem(): void {
		$addresses = new FlowRecipientAddresses($this->createMock(NotificationRecipientResolverInterface::class));

		foreach ([FlowMessagingService::EXTERNAL_NONE, FlowMessagingService::EXTERNAL_ANY] as $mode) {
			$policy = $addresses->policyFor(['email' => 'anna@example.org'], $mode);
			$this->assertSame([$mode, []], [$policy->mode, $policy->onItem]);
		}
	}

	public function testAddAppendsARecipientToItsBucket(): void {
		$send = new FlowSend('email', [], [], []);

		$send->add('delivered', 'anna');
		$send->add('delivered', 'bob');
		$send->add('rateLimited', 'carol');
		$send->add('custom', 'dave');

		$this->assertSame(['anna', 'bob'], $send->outcomes['delivered']);
		$this->assertSame(['carol'], $send->outcomes['rateLimited']);
		$this->assertSame(['dave'], $send->outcomes['custom']);
		$this->assertSame([], $send->outcomes['failed']);
		$this->assertSame(0, $send->recipientCount(), 'an outcome is not a resolved recipient');
	}
}
