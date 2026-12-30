<?php

/**
 * Unit tests for FlowSendGate: the opt-out refusal and the rate budget per recipient.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

use OCA\OpenRegister\Kernel\Contracts\Notifications\MailOptOutInterface;
use OCA\OpenRegister\Kernel\Contracts\Notifications\MessageAudienceInterface;
use OCA\OpenRegister\Service\Flow\FlowMessagingService;
use OCA\OpenRegister\Service\Flow\FlowSend;
use OCA\OpenRegister\Service\Flow\FlowSendGate;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Flow\FlowSendGate::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowSend::class)]
final class FlowSendGateTest extends TestCase {

	private function send(): FlowSend {
		$send = new FlowSend(channel: 'email', config: [], items: [], context: []);
		$send->stepName = 'notify-step';
		$send->decisions = ['a@example.org' => ['send' => false]];
		return $send;
	}

	private function gate(?array $decision=null, bool $consumed=true): FlowSendGate {
		$optOut = $this->createMock(MailOptOutInterface::class);
		if ($decision !== null) {
			$optOut->method('decisionFor')->willReturn($decision);
		}

		$audience = $this->createMock(MessageAudienceInterface::class);
		$audience->method('tryConsume')->willReturn($consumed);
		return new FlowSendGate(optOut: $optOut, audience: $audience);
	}

	public function testAnAddressThatMaySendIsNotRefused(): void {
		$send = $this->send();
		$this->assertFalse($this->gate(decision: ['send' => true, 'code' => null])->refused(send: $send, address: 'a@example.org'));
		$this->assertSame([], $send->outcomes['optedOut'] ?? []);
	}

	public function testTheDecisionIsAskedWithTheSendsDecisions(): void {
		$send = $this->send();
		$optOut = $this->createMock(MailOptOutInterface::class);
		$optOut->expects($this->once())->method('decisionFor')
			->with($send->decisions, 'a@example.org')
			->willReturn(['send' => true, 'code' => null]);
		(new FlowSendGate(optOut: $optOut, audience: $this->createMock(MessageAudienceInterface::class)))
			->refused(send: $send, address: 'a@example.org');
	}

	public function testAnOptedOutAddressIsRefusedIntoTheOptedOutBucket(): void {
		$send = $this->send();
		$this->assertTrue($this->gate(decision: ['send' => false, 'code' => 'opted-out'])->refused(send: $send, address: 'a@example.org'));
		$this->assertSame(['a@example.org'], $send->outcomes[FlowMessagingService::BUCKET_OPTED_OUT]);
	}

	public function testAnUnavailableAuthorityIsRefusedIntoItsOwnBucket(): void {
		$send = $this->send();
		$decision = ['send' => false, 'code' => MailOptOutInterface::CODE_AUTHORITY_UNAVAILABLE];
		$this->assertTrue($this->gate(decision: $decision)->refused(send: $send, address: 'a@example.org'));
		$this->assertSame(['a@example.org'], $send->outcomes[FlowMessagingService::BUCKET_AUTHORITY_UNAVAILABLE]);
		$this->assertArrayNotHasKey(FlowMessagingService::BUCKET_OPTED_OUT, $send->outcomes);
	}

	public function testARecipientWithinTheBudgetIsNotRecorded(): void {
		$send = $this->send();
		$audience = $this->createMock(MessageAudienceInterface::class);
		$audience->expects($this->once())->method('tryConsume')->with('notify-step', 'alice')->willReturn(true);
		$gate = new FlowSendGate(optOut: $this->createMock(MailOptOutInterface::class), audience: $audience);

		$this->assertTrue($gate->withinBudget(send: $send, recipient: 'alice'));
		$this->assertSame([], $send->outcomes['rateLimited']);
	}

	public function testARecipientOverTheBudgetIsRateLimited(): void {
		$send = $this->send();
		$this->assertFalse($this->gate(consumed: false)->withinBudget(send: $send, recipient: 'alice'));
		$this->assertSame(['alice'], $send->outcomes['rateLimited']);
	}
}
