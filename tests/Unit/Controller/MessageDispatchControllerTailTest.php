<?php

/**
 * Tail test for MessageDispatchController: a scheduled send bound to an object, without object access.
 *
 * On an instance where the controller has no object service, an object named
 * by a scheduled send cannot be read, so the send is refused 404 and nothing
 * is scheduled.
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
use OCP\IRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[UsesClass(\OCA\OpenRegister\Controller\Support\EmailDispatchMessage::class)]
#[CoversClass(MessageDispatchController::class)]
final class MessageDispatchControllerTailTest extends TestCase {

	public function testAScheduledSendBoundToAnObjectIsNotFoundWithoutObjectAccess(): void {
		$params = [
			'source' => 'twilio-sms',
			'path' => '/messages',
			'sendAt' => '2026-12-24T09:00:00+01:00',
			'object' => ['register' => 'zaken', 'schema' => 'zaak', 'id' => 'obj-1'],
		];
		$request = $this->createMock(IRequest::class);
		$request->method('getParam')->willReturnCallback(static fn (string $key, mixed $default = null): mixed => ($params[$key] ?? $default));

		$scheduler = $this->createMock(ScheduledMessagesInterface::class);
		$scheduler->expects($this->never())->method('schedule');
		$dispatcher = $this->createMock(MessageDispatcherInterface::class);
		$dispatcher->expects($this->never())->method('dispatch');

		$response = (new MessageDispatchController($request, $dispatcher, $scheduler))->smsSend();

		$this->assertSame(404, $response->getStatus());
		$this->assertSame(['error' => 'Object not found'], $response->getData());
	}
}
