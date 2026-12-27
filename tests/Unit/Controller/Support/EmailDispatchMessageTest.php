<?php

/**
 * Building and refusing the e-mail of a send request.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/integration-message-dispatch/spec.md#requirement-e-mail-is-a-channel-of-the-dispatch-leaf
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.
// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use OCA\OpenRegister\Controller\Support\EmailDispatchMessage;
use OCP\IRequest;
use PHPUnit\Framework\TestCase;

/**
 * The e-mail a send request names, built or refused with a sentence.
 */
class EmailDispatchMessageTest extends TestCase {
	/**
	 * Build from request parameters.
	 *
	 * @param array<string,mixed> $params The request parameters.
	 *
	 * @return array<mixed>|string
	 */
	private function build(array $params): array|string {
		$request = $this->createMock(IRequest::class);
		$request->method('getParam')->willReturnCallback(
			static fn (string $key, mixed $default = null): mixed => ($params[$key] ?? $default)
		);
		$request->method('getServerHost')->willReturn('cloud.example');

		return (new EmailDispatchMessage(request: $request))->build();
	}//end build()

	public function testBuildsMessageWithMintedIdAndTrimmedAddresses(): void {
		$built = $this->build(['to' => ' a@example.nl ', 'subject' => 'Hi', 'text' => 'Body', 'html' => '<b>x</b>', 'replyTo' => ' r@example.nl ', 'path' => ' /send ']);

		$this->assertIsArray($built);
		$message = $built['message'];
		$this->assertSame('/send', $message->path);
		$this->assertSame(['to' => ['a@example.nl'], 'subject' => 'Hi', 'text' => 'Body', 'html' => '<b>x</b>', 'replyTo' => 'r@example.nl'], $message->body);
		$this->assertContains($built['messageId'], $message->headers);
		$this->assertStringContainsString('@cloud.example', $built['messageId']);
	}

	public function testRefusesMissingOrInvalidFields(): void {
		$this->assertSame('to must be an e-mail address or a list of them', $this->build(['to' => [], 'subject' => 's', 'text' => 't']));
		$this->assertSame('to must be an e-mail address or a list of them', $this->build(['to' => ['a@example.nl', 'nope'], 'subject' => 's', 'text' => 't']));
		$this->assertSame('subject is required', $this->build(['to' => 'a@example.nl', 'text' => 't']));
		$this->assertSame('text is required', $this->build(['to' => ['a@example.nl'], 'subject' => 's', 'text' => '  ']));
		$this->assertSame('replyTo must be an e-mail address', $this->build(['to' => 'a@example.nl', 'subject' => 's', 'text' => 't', 'replyTo' => 'bad']));
	}

	public function testOmitsBlankHtmlAndEmptyReplyTo(): void {
		$built = $this->build(['to' => ['a@example.nl', 'b@example.nl'], 'subject' => 's', 'text' => 't', 'html' => ' ', 'replyTo' => '']);

		$this->assertSame(['to' => ['a@example.nl', 'b@example.nl'], 'subject' => 's', 'text' => 't'], $built['message']->body);
	}
}
