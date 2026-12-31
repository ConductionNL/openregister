<?php

/**
 * Unit tests for FlowSendRecipients: resolving and screening each item's recipients onto a send.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

use OCA\OpenRegister\Service\Flow\FlowMessagingService;
use OCA\OpenRegister\Service\Flow\ExternalRecipientPolicy;
use OCA\OpenRegister\Service\Flow\FlowRecipientAddresses;
use OCA\OpenRegister\Service\Flow\FlowSend;
use OCA\OpenRegister\Service\Flow\FlowSendRecipients;
use OCA\OpenRegister\Service\Flow\RecipientLookup;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

#[CoversClass(\OCA\OpenRegister\Service\Flow\FlowSendRecipients::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowSend::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowSendItem::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\RecipientLookup::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\ExternalRecipientPolicy::class)]
final class FlowSendRecipientsTest extends TestCase {

	private function send(string $channel): FlowSend {
		return new FlowSend(
			channel: $channel,
			config: ['recipients' => ['group:staff', '{{owner}}']],
			items: [['json' => ['owner' => 'alice']], ['json' => ['owner' => 'bob']]],
			context: []
		);
	}

	/**
	 * Addresses that answer per item: the item's owner as uid, one unknown entry, one allowed and one refused address.
	 */
	private function addresses(): FlowRecipientAddresses {
		$addresses = $this->createMock(FlowRecipientAddresses::class);
		$addresses->method('externalRecipientMode')->willReturn('allow');
		$addresses->method('resolveAll')->willReturnCallback(
			static fn (mixed $recipients, RecipientLookup $lookup): array => [
				'uids'      => [$lookup->json['owner']],
				'addresses' => [$lookup->json['owner'].'@example.org' => true, 'x@evil.test' => true],
				'unknown'   => ['group:nobody'],
			]
		);
		// The item's own address is the one its policy allows; the stand-in policy carries it as onItem.
		$addresses->method('policyFor')->willReturnCallback(
			static fn (array $json, string $mode): ExternalRecipientPolicy => new ExternalRecipientPolicy(
				mode: $mode,
				onItem: [$json['owner'].'@example.org' => true]
			)
		);
		$addresses->method('screenAddresses')->willReturnCallback(
			static fn (array $found, ExternalRecipientPolicy $policy): array => [
				'allowed' => $policy->onItem,
				'refused' => ['x@evil.test' => ['address' => 'x@evil.test', 'mode' => $policy->mode]],
			]
		);
		return $addresses;
	}

	public function testEveryItemGetsItsOwnRecipientsAndTheSendCountsThemOnce(): void {
		$send = $this->send(channel: 'notification');
		(new FlowSendRecipients(addresses: $this->addresses(), logger: $this->createMock(LoggerInterface::class)))->resolve(send: $send);

		$this->assertSame(['alice'], $send->perItem[0]->uids);
		$this->assertSame(['bob@example.org' => true], $send->perItem[1]->addresses);
		$this->assertSame(['owner' => 'bob'], $send->perItem[1]->json);
		$this->assertSame(['alice' => true, 'bob' => true], $send->distinct);
		$this->assertSame(['group:nobody' => true], $send->unknown);
		$this->assertSame(['x@evil.test'], array_keys($send->refused));
	}

	public function testOnlyAnEmailSendOpensTheOptOutBuckets(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$notification = $this->send(channel: 'notification');
		(new FlowSendRecipients(addresses: $this->addresses(), logger: $logger))->resolve(send: $notification);
		$this->assertArrayNotHasKey(FlowMessagingService::BUCKET_OPTED_OUT, $notification->outcomes);

		$email = $this->send(channel: 'email');
		(new FlowSendRecipients(addresses: $this->addresses(), logger: $logger))->resolve(send: $email);
		$this->assertSame([], $email->outcomes[FlowMessagingService::BUCKET_OPTED_OUT]);
		$this->assertSame([], $email->outcomes[FlowMessagingService::BUCKET_AUTHORITY_UNAVAILABLE]);
	}

	public function testUnknownRecipientsAreLoggedOnce(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('info')
			->with($this->stringContains('1 recipient entries did not resolve to a user or group: group:nobody'));
		(new FlowSendRecipients(addresses: $this->addresses(), logger: $logger))->resolve(send: $this->send(channel: 'notification'));
	}

	public function testASendWhoseRecipientsAllResolveLogsNothing(): void {
		$addresses = $this->createMock(FlowRecipientAddresses::class);
		$addresses->method('externalRecipientMode')->willReturn('allow');
		$addresses->method('resolveAll')->willReturn(['uids' => ['alice'], 'addresses' => [], 'unknown' => []]);
		$addresses->method('policyFor')->willReturn(new ExternalRecipientPolicy(mode: 'allow', onItem: []));
		$addresses->method('screenAddresses')->willReturn(['allowed' => [], 'refused' => []]);
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->never())->method('info');
		(new FlowSendRecipients(addresses: $addresses, logger: $logger))->resolve(send: $this->send(channel: 'notification'));
	}
}
