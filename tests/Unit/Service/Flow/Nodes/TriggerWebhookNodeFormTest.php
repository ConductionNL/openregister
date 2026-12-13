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
use PHPUnit\Framework\TestCase;

/**
 * Pins the incoming-webhook trigger's config form and the naming of a non-scalar
 * authentication method in its refusal.
 *
 * @covers \OCA\OpenRegister\Service\Flow\Nodes\TriggerWebhookNode
 * @uses   \OCA\OpenRegister\Service\Flow\Nodes\FlowNodePresentation
 * @uses   \OCA\OpenRegister\Service\Flow\Nodes\TriggerNodeBase
 * @uses   \OCA\OpenRegister\Service\Flow\Nodes\WebhookAuthentication
 * @uses   \OCA\OpenRegister\Service\Flow\FlowWebhookResponse
 *
 * @spec openspec/changes/flow-calendar-and-webhook-triggers/tasks.md#2-incoming-webhook-trigger
 */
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
	 * The form asks for the acting identity, the proof method and a rotation, in that order.
	 *
	 * @return void
	 */
	public function testTheFormIsRunAsAuthenticationAndRotation(): void {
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
				],
				'help' => 'T:Empty means the body is signed. A call that fails the check starts no run.',
			],
			[
				'key' => 'rotateSecret',
				'label' => 'T:Rotate the signing secret on save',
				'type' => 'boolean',
				'help' => 'T:A new secret is shown once; calls signed with the old one are refused straight away.',
			],
		];

		$this->assertSame($expected, $this->node()->configForm());
	}//end testTheFormIsRunAsAuthenticationAndRotation()

	/**
	 * A non-scalar method is named by its type in the refusal.
	 *
	 * @return void
	 */
	public function testANonScalarMethodIsNamedByItsType(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('"authentication" is "array"; it must be one of signature, secret, none.');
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
