<?php

/**
 * FlowEmailMessageOriginTest — a sent flow email's message and origin carry what their parts hold.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Event
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Event;

use OCA\OpenRegister\Event\FlowEmailContent;
use OCA\OpenRegister\Event\FlowEmailMessage;
use OCA\OpenRegister\Event\FlowEmailOrigin;
use OCA\OpenRegister\Event\FlowEmailRecipient;
use OCA\OpenRegister\Event\FlowEmailRunRef;
use OCA\OpenRegister\Event\FlowEmailSender;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Listeners read the four fields of a message and of an origin; each comes from its part unchanged.
 */
#[CoversClass(FlowEmailMessage::class)]
#[CoversClass(FlowEmailOrigin::class)]
#[UsesClass(FlowEmailRecipient::class)]
#[UsesClass(FlowEmailContent::class)]
#[UsesClass(FlowEmailRunRef::class)]
#[UsesClass(FlowEmailSender::class)]
final class FlowEmailMessageOriginTest extends TestCase {

	/**
	 * The recipient and channel come from the recipient part, the subject and body from the content.
	 *
	 * @return void
	 */
	public function testTheMessageReadsItsRecipientAndContent(): void {
		$message = new FlowEmailMessage(
			to: new FlowEmailRecipient(recipient: 'burger@example.org', channelKind: 'external'),
			content: new FlowEmailContent(subject: 'Uw aanvraag', body: 'Ontvangen.')
		);

		$this->assertSame(expected: 'burger@example.org', actual: $message->recipient);
		$this->assertSame(expected: 'external', actual: $message->channelKind);
		$this->assertSame(expected: 'Uw aanvraag', actual: $message->subject);
		$this->assertSame(expected: 'Ontvangen.', actual: $message->body);
	}//end testTheMessageReadsItsRecipientAndContent()

	/**
	 * The flow and run come from the run reference, the step and acting user from the sender.
	 *
	 * @return void
	 */
	public function testTheOriginReadsItsRunAndSender(): void {
		$origin = new FlowEmailOrigin(
			run: new FlowEmailRunRef(flowId: 'flow-1', runId: 'run-9'),
			sender: new FlowEmailSender(stepName: 'node-3', actingUser: 'alice')
		);

		$this->assertSame(expected: 'flow-1', actual: $origin->flowId);
		$this->assertSame(expected: 'run-9', actual: $origin->runId);
		$this->assertSame(expected: 'node-3', actual: $origin->stepName);
		$this->assertSame(expected: 'alice', actual: $origin->actingUser);
	}//end testTheOriginReadsItsRunAndSender()

	/**
	 * A run outside a known flow keeps its flow and run id null.
	 *
	 * @return void
	 */
	public function testAnUnknownRunStaysNull(): void {
		$origin = new FlowEmailOrigin(
			run: new FlowEmailRunRef(flowId: null, runId: null),
			sender: new FlowEmailSender(stepName: 'sendEmail', actingUser: 'bob')
		);

		$this->assertNull(actual: $origin->flowId);
		$this->assertNull(actual: $origin->runId);
	}//end testAnUnknownRunStaysNull()
}//end class
