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
 * Pins the incoming-webhook trigger's config form and the naming of a non-scalar
 * authentication method in its refusal.
 *
 * @spec openspec/changes/archive/2026-12-05-flow-calendar-and-webhook-triggers/tasks.md#2-incoming-webhook-trigger
 */
#[CoversClass(\OCA\OpenRegister\Service\Flow\Nodes\TriggerWebhookNode::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\FlowNodePresentation::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\TriggerNodeBase::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\WebhookAuthentication::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowWebhookResponse::class)]
class TriggerWebhookNodeFormTest extends TestCase {

	/**
	 * The node, with `betalingen` the one existing account and every text marked as translated.
	 *
	 * @return TriggerWebhookNode
	 */
	private function node(): TriggerWebhookNode {
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text): string => 'T:' . $text);
		$users = $this->createMock(IUserManager::class);
		$users->method('get')->willReturnCallback(fn (string $uid): ?IUser => ($uid === 'betalingen' ? $this->createMock(IUser::class) : null));

		return new TriggerWebhookNode(new FlowNodePresentation(l10n: $l10n, urls: $this->createMock(IURLGenerator::class)), $users);
	}//end node()

	/**
	 * The form asks for the acting identity, the proof method, a rotation and the three JSON options, in that order.
	 *
	 * @return void
	 */
	public function testTheFormIsRunAsAuthenticationRotationAndTheJsonOptions(): void {
		$expected = [
			[
				'key' => 'runAs',
				'label' => 'T:Run as user',
				'type' => 'text',
				'help' => 'T:The account the runs act as. The caller has no account here, and the flow\'s author is never used in its place.',
				'required' => true,
			],
			[
				'key' => 'authentication',
				'label' => 'T:How the caller proves itself',
				'type' => 'select',
				'options' => [
					['value' => 'signature', 'label' => 'T:Signs the body with the secret'],
					['value' => 'secret', 'label' => 'T:Sends the secret in a header'],
					['value' => 'none', 'label' => 'T:No proof: anyone with the address'],
					['value' => 'profile', 'label' => 'T:Signs as the signature profile describes'],
				],
				'help' => 'T:Empty means the body is signed. A call that fails the check starts no run.',
			],
			[
				'key' => 'rotateSecret',
				'label' => 'T:Rotate the signing secret on save',
				'type' => 'boolean',
				'help' => 'T:A new secret is shown once; calls signed with the old one are refused straight away.',
			],
			[
				'key' => 'verification',
				'label' => 'T:Signature profile',
				'type' => 'textarea',
				'help' => 'T:Used when the caller signs as a profile describes. A JSON object: credentialRef, algorithm, header, prefix, encoding, '
					. 'signedContent, timestampHeader, toleranceSeconds and secretSelector. The secret stays in the credential.',
			],
			[
				'key' => 'deliveryId',
				'label' => 'T:Delivery id',
				'type' => 'textarea',
				'help' => 'T:Where the caller puts the id of a delivery, so a repeat starts no second run: {"header": "…"} or {"bodyPath": "…"}. Empty reads X-Delivery-Id.',
			],
			[
				'key' => 'challenge',
				'label' => 'T:Challenge',
				'type' => 'textarea',
				'help' => 'T:Answer a GET that checks the address by echoing one query parameter: {"queryParam": "…", "pattern": "…"}.',
			],
		];

		$this->assertSame($expected, $this->node()->configForm());
	}//end testTheFormIsRunAsAuthenticationRotationAndTheJsonOptions()

	/**
	 * A non-scalar method is named by its type in the refusal.
	 *
	 * @return void
	 */
	public function testANonScalarMethodIsNamedByItsType(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('"authentication" is "array"; it must be one of signature, secret, none, profile.');
		$this->node()->validateConfig(['runAs' => 'betalingen', 'authentication' => ['x']]);
	}//end testANonScalarMethodIsNamedByItsType()

	/**
	 * A missing acting identity is refused before an unknown method is looked at.
	 *
	 * @return void
	 */
	public function testAMissingRunAsIsRefusedBeforeTheMethod(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('must carry a "runAs"');
		$this->node()->validateConfig(['runAs' => '  ', 'authentication' => 'basic']);
	}//end testAMissingRunAsIsRefusedBeforeTheMethod()

	/**
	 * An unknown method is refused before the account is looked up.
	 *
	 * @return void
	 */
	public function testAnUnknownMethodIsRefusedBeforeTheAccount(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('"authentication" is "basic"');
		$this->node()->validateConfig(['runAs' => 'nobody', 'authentication' => 'basic']);
	}//end testAnUnknownMethodIsRefusedBeforeTheAccount()

	/**
	 * A numeric method is named by its value.
	 *
	 * @return void
	 */
	public function testAScalarMethodIsNamedByItsValue(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('"authentication" is "7"');
		$this->node()->validateConfig(['runAs' => 'betalingen', 'authentication' => 7]);
	}//end testAScalarMethodIsNamedByItsValue()
}//end class
