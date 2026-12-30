<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow\Nodes;

use InvalidArgumentException;
use OCA\OpenRegister\Service\Flow\Nodes\FlowNodePresentation;
use OCA\OpenRegister\Service\Flow\Nodes\TriggerWebhookNode;
use OCP\IL10N;
use OCP\IURLGenerator;
use OCP\IUser;
use OCP\IUserManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * The incoming-webhook trigger refuses a config without an existing acting identity.
 *
 * @spec openspec/changes/archive/2026-12-05-flow-calendar-and-webhook-triggers/tasks.md#2-incoming-webhook-trigger
 */
#[CoversClass(\OCA\OpenRegister\Service\Flow\Nodes\TriggerWebhookNode::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\FlowNodePresentation::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowWebhookResponse::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\TriggerNodeBase::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\WebhookAuthentication::class)]
class TriggerWebhookNodeTest extends TestCase {

	/**
	 * The node, with `betalingen` the one existing account.
	 *
	 * @return TriggerWebhookNode
	 */
	private function node(): TriggerWebhookNode {
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text): string => $text);
		$users = $this->createMock(IUserManager::class);
		$users->method('get')->willReturnCallback(fn (string $uid): ?IUser => ($uid === 'betalingen' ? $this->createMock(IUser::class) : null));

		return new TriggerWebhookNode(new FlowNodePresentation(l10n: $l10n, urls: $this->createMock(IURLGenerator::class)), $users);
	}//end node()

	public function testItIsTheWebhookTriggerType(): void {
		$this->assertSame('openregister.trigger-webhook', $this->node()->getId());
		$this->assertSame(
			['runAs', 'token', 'rotateSecret', 'authentication', 'response', 'verification', 'deliveryId', 'challenge'],
			$this->node()->configKeys()
		);
	}//end testItIsTheWebhookTriggerType()

	public function testAnExistingActingIdentityIsAccepted(): void {
		$this->node()->validateConfig(['runAs' => 'betalingen']);
		$this->addToAssertionCount(1);
	}//end testAnExistingActingIdentityIsAccepted()

	public function testAMissingActingIdentityIsRefused(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('must carry a "runAs"');

		$this->node()->validateConfig(['runAs' => '  ']);
	}//end testAMissingActingIdentityIsRefused()

	public function testAnUnknownActingIdentityIsRefused(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('"nobody", which is not an existing user account');

		$this->node()->validateConfig(['runAs' => 'nobody']);
	}//end testAnUnknownActingIdentityIsRefused()

	public function testADisabledFlowMayCarryTheTriggerWithoutAnActingIdentity(): void {
		$this->node()->validateConfigWhileDisabled(['runAs' => '']);
		$this->node()->validateConfigWhileDisabled([]);
		$this->addToAssertionCount(2);
	}//end testADisabledFlowMayCarryTheTriggerWithoutAnActingIdentity()

	public function testADisabledFlowStillRefusesAnUnknownActingIdentity(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('"nobody", which is not an existing user account');

		$this->node()->validateConfigWhileDisabled(['runAs' => 'nobody']);
	}//end testADisabledFlowStillRefusesAnUnknownActingIdentity()

	public function testADisabledFlowStillRefusesAnUnknownAuthentication(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('"authentication"');

		$this->node()->validateConfigWhileDisabled(['authentication' => 'carrier-pigeon']);
	}//end testADisabledFlowStillRefusesAnUnknownAuthentication()

	public function testTheFormNeverAsksForTheSecret(): void {
		$keys = array_column($this->node()->configForm(), 'key');

		$this->assertSame(['runAs', 'authentication', 'rotateSecret', 'verification', 'deliveryId', 'challenge'], $keys);
	}//end testTheFormNeverAsksForTheSecret()

	public function testAProfileTriggerNeedsAWellFormedProfile(): void {
		$profile = ['credentialRef' => 'cred-1', 'header' => 'X-Hub-Signature-256', 'prefix' => 'sha256='];
		$this->node()->validateConfig(['runAs' => 'betalingen', 'authentication' => 'profile', 'verification' => $profile]);
		$this->node()->validateConfig(['runAs' => 'betalingen', 'authentication' => 'profile', 'verification' => json_encode($profile)]);
		$this->addToAssertionCount(2);

		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('"verification" object');
		$this->node()->validateConfig(['runAs' => 'betalingen', 'authentication' => 'profile']);
	}//end testAProfileTriggerNeedsAWellFormedProfile()

	public function testAMalformedChallengeIsRefusedAtSave(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('"challenge" must name its "queryParam"');
		$this->node()->validateConfig(['runAs' => 'betalingen', 'challenge' => ['pattern' => '[a-z]+']]);
	}//end testAMalformedChallengeIsRefusedAtSave()

	public function testEachDeclaredMethodIsAccepted(): void {
		foreach (['signature', 'secret', 'none', ''] as $method) {
			$this->node()->validateConfig(['runAs' => 'betalingen', 'authentication' => $method]);
		}

		$this->addToAssertionCount(1);
	}//end testEachDeclaredMethodIsAccepted()

	public function testAnUnknownMethodIsRefusedAtSave(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('"authentication" is "basic"');

		$this->node()->validateConfig(['runAs' => 'betalingen', 'authentication' => 'basic']);
	}//end testAnUnknownMethodIsRefusedAtSave()

	public function testNoDeclarationMeansTheSignatureNeverNone(): void {
		$this->assertSame('signature', TriggerWebhookNode::authenticationOf(config: []));
		$this->assertSame('signature', TriggerWebhookNode::authenticationOf(config: ['authentication' => '']));
		$this->assertSame('none', TriggerWebhookNode::authenticationOf(config: ['authentication' => 'none']));
	}//end testNoDeclarationMeansTheSignatureNeverNone()

	public function testAMalformedResponseIsRefusedAtSave(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('"status" must be a whole number');

		$this->node()->validateConfig(['runAs' => 'betalingen', 'response' => ['status' => '200 OK']]);
	}//end testAMalformedResponseIsRefusedAtSave()
}//end class
