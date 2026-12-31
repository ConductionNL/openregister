<?php

/**
 * Unit tests for FlowRecipientBound: a flow message refuses a recipient list above the configured bound.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

use OCA\OpenRegister\Service\Flow\FlowMessagingService;
use OCA\OpenRegister\Service\Flow\FlowRecipientBound;
use OCA\OpenRegister\Service\Flow\FlowSend;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[CoversClass(\OCA\OpenRegister\Service\Flow\FlowRecipientBound::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowSend::class)]
final class FlowRecipientBoundTest extends TestCase {

	private function send(int $users, int $addresses=0): FlowSend {
		$send = new FlowSend(channel: 'email', config: [], items: [], context: []);
		for ($i = 0; $i < $users; $i++) {
			$send->distinct['user'.$i] = true;
		}

		for ($i = 0; $i < $addresses; $i++) {
			$send->distinctAddresses['a'.$i.'@example.org'] = true;
		}

		return $send;
	}

	private function bound(int|\Throwable $configured): FlowRecipientBound {
		$config = $this->createMock(IAppConfig::class);
		if ($configured instanceof \Throwable) {
			$config->method('getValueInt')->willThrowException($configured);
		} else {
			$config->method('getValueInt')
				->with('openregister', FlowMessagingService::CONFIG_RECIPIENT_BOUND, FlowMessagingService::DEFAULT_RECIPIENT_BOUND)
				->willReturn($configured);
		}

		return new FlowRecipientBound(appConfig: $config);
	}

	public function testAListAtTheBoundPassesWithoutReporting(): void {
		$reported = false;
		$this->bound(configured: 3)->assert(send: $this->send(users: 2, addresses: 1), report: function () use (&$reported): void {
			$reported = true;
		});
		$this->assertFalse($reported);
	}

	public function testAListAboveTheBoundIsReportedAndRefused(): void {
		$reported = false;
		try {
			$this->bound(configured: 3)->assert(send: $this->send(users: 2, addresses: 2), report: function () use (&$reported): void {
				$reported = true;
			});
			$this->fail('Four recipients above a bound of three must be refused.');
		} catch (RuntimeException $e) {
			$this->assertStringContainsString('resolved to 4 recipients, above the bound of 3', $e->getMessage());
		}

		$this->assertTrue($reported);
	}

	public function testABoundBelowOneCountsAsOne(): void {
		$bound = $this->bound(configured: 0);
		$bound->assert(send: $this->send(users: 1), report: static function (): void {
		});
		$this->expectExceptionMessage('above the bound of 1');
		$bound->assert(send: $this->send(users: 2), report: static function (): void {
		});
	}

	public function testAnUnreadableConfigFallsBackToTheDefault(): void {
		$bound = $this->bound(configured: new \RuntimeException('config down'));
		$bound->assert(send: $this->send(users: FlowMessagingService::DEFAULT_RECIPIENT_BOUND), report: static function (): void {
		});
		$this->expectExceptionMessage('above the bound of '.FlowMessagingService::DEFAULT_RECIPIENT_BOUND);
		$bound->assert(send: $this->send(users: FlowMessagingService::DEFAULT_RECIPIENT_BOUND + 1), report: static function (): void {
		});
	}
}
