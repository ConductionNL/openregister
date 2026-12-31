<?php

/**
 * Characterisation test for MessageDispatchController: the e-mail fields no other test pins, and
 * how the `object` a scheduled send names is read.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/integration-message-dispatch/spec.md#requirement-a-send-may-be-scheduled-and-bound-to-an-object
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Controller\MessageDispatchController;
use OCA\OpenRegister\Kernel\Contracts\Notifications\ScheduledMessagesInterface;
use OCA\OpenRegister\Kernel\Contracts\Notifications\MessageDispatcherInterface;
use OCA\OpenRegister\Kernel\Contracts\Notifications\OutboundMessage;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\EmailDispatchMessage::class)]
#[CoversClass(MessageDispatchController::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Integration\Providers\MessageIdMinter::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Kernel\Contracts\Notifications\OutboundMessage::class)]
final class MessageDispatchComposeAndBindTest extends TestCase {

	private const MAIL = ['to' => 'inwoner@example.org', 'subject' => 'Uw aanvraag', 'text' => 'Hallo'];

	private const SMS = ['source' => 'twilio-sms', 'path' => '/messages', 'sendAt' => '2026-12-24T09:00:00+01:00'];

	private MessageDispatcherInterface&MockObject $dispatcher;

	private ScheduledMessagesInterface&MockObject $scheduler;

	protected function setUp(): void {
		$this->dispatcher = $this->createMock(MessageDispatcherInterface::class);
		$this->scheduler  = $this->createMock(ScheduledMessagesInterface::class);
	}

	private function controller(array $params): MessageDispatchController {
		$request = $this->createMock(IRequest::class);
		$request->method('getParam')->willReturnCallback(static fn (string $key, mixed $default = null): mixed => ($params[$key] ?? $default));
		$request->method('getServerHost')->willReturn('mail.example.org');

		return new MessageDispatchController($request, $this->dispatcher, $this->scheduler);
	}

	/**
	 * The body the e-mail source receives for these parameters.
	 *
	 * @return array<string,mixed>
	 */
	private function sentBody(array $params): array {
		$sent = null;
		$this->dispatcher->expects($this->once())->method('dispatch')
			->willReturnCallback(static function (string $source, OutboundMessage $message) use (&$sent): array {
				$sent = $message->body;
				return ['status' => 200, 'body' => []];
			});

		$this->controller($params)->emailSend();

		return $sent;
	}

	public function testANonBlankHtmlAlternativeAndATrimmedReplyToAreSent(): void {
		$body = $this->sentBody(self::MAIL + ['html' => '<p>Hallo</p>', 'replyTo' => ' balie@example.org ']);

		$this->assertSame(
			['to' => ['inwoner@example.org'], 'subject' => 'Uw aanvraag', 'text' => 'Hallo', 'html' => '<p>Hallo</p>', 'replyTo' => 'balie@example.org'],
			$body
		);
	}

	public function testABlankHtmlAndAnEmptyReplyToAreLeftOut(): void {
		$this->assertSame(['to', 'subject', 'text'], array_keys($this->sentBody(self::MAIL + ['html' => '   ', 'replyTo' => ''])));
	}

	public function testANonStringHtmlIsLeftOut(): void {
		$this->assertSame(['to', 'subject', 'text'], array_keys($this->sentBody(self::MAIL + ['html' => ['x']])));
	}

	/**
	 * @return array<string, array{0: mixed}>
	 */
	public static function notRecipients(): array {
		return [
			'a number' => [5],
			'a list holding a number' => [['a@example.org', 5]],
		];
	}

	#[DataProvider('notRecipients')]
	public function testRecipientsThatAreNotAddressesAreRefused(mixed $to): void {
		$this->dispatcher->expects($this->never())->method('dispatch');

		$response = $this->controller(array_merge(self::MAIL, ['to' => $to]))->emailSend();

		$this->assertSame([400, ['error' => 'to must be an e-mail address or a list of them']], [$response->getStatus(), $response->getData()]);
	}

	public function testAReplyToThatIsNotTextIsRefused(): void {
		$this->dispatcher->expects($this->never())->method('dispatch');

		$response = $this->controller(self::MAIL + ['replyTo' => ['balie@example.org']])->emailSend();

		$this->assertSame([400, ['error' => 'replyTo must be an e-mail address']], [$response->getStatus(), $response->getData()]);
	}

	/**
	 * @return array<string, array{0: mixed}>
	 */
	public static function malformedObjects(): array {
		return [
			'a string' => ['zaken/zaak/1'],
			'no id' => [['register' => 'zaken', 'schema' => 'zaak']],
			'a blank schema' => [['register' => 'zaken', 'schema' => ' ', 'id' => 'obj-1']],
			'a nested id' => [['register' => 'zaken', 'schema' => 'zaak', 'id' => ['obj-1']]],
		];
	}

	#[DataProvider('malformedObjects')]
	public function testAnObjectThatDoesNotNameRegisterSchemaAndIdIsA400(mixed $object): void {
		$this->scheduler->expects($this->never())->method('schedule');

		$response = $this->controller(self::SMS + ['object' => $object])->smsSend();

		$this->assertSame([400, ['error' => 'object must name register, schema and id']], [$response->getStatus(), $response->getData()]);
	}

	/**
	 * @return array<string, array{0: mixed}>
	 */
	public static function noObject(): array {
		return [
			'absent' => [null],
			'an empty string' => [''],
			'an empty list' => [[]],
		];
	}

	#[DataProvider('noObject')]
	public function testAnAbsentOrEmptyObjectSchedulesUnbound(mixed $object): void {
		$this->scheduler->expects($this->once())->method('schedule')
			->with($this->anything(), $this->isNull(), $this->anything())
			->willReturn(['id' => 'msg-1']);

		$response = $this->controller(self::SMS + ['object' => $object])->smsSend();

		$this->assertInstanceOf(JSONResponse::class, $response);
		$this->assertSame([202, ['id' => 'msg-1']], [$response->getStatus(), $response->getData()]);
	}
}
