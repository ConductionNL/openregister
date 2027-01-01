<?php

/**
 * Unit tests for FlowEmailSentEventComposer: the event built from a sent item, its run context and its sender.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Flow
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

use OCA\OpenRegister\Event\FlowEmailSender;
use OCA\OpenRegister\Service\Flow\FlowEmailSentEventComposer;
use OCA\OpenRegister\Service\Flow\FlowRunContextInterface;
use OCA\OpenRegister\Service\Flow\FlowRunServiceInterface;
use OCA\OpenRegister\Service\Flow\FlowSendItem;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The composed event carries the item's object, the run's ids, the message and the given sender.
 */
#[CoversClass(FlowEmailSentEventComposer::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Event\FlowEmailContent::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Event\FlowEmailItem::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Event\FlowEmailMessage::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Event\FlowEmailOrigin::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Event\FlowEmailRecipient::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Event\FlowEmailRunRef::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Event\FlowEmailSender::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Event\FlowEmailSentEvent::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Flow\FlowScalarText::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Flow\FlowSendItem::class)]
final class FlowEmailSentEventComposerTest extends TestCase {

	/**
	 * Every field comes from the item, the context or the sender it was given.
	 *
	 * @return void
	 */
	public function testTheEventCarriesTheItemTheRunAndTheSender(): void {
		$composer = new FlowEmailSentEventComposer();
		$event    = $composer->compose(
			item: $this->item(json: ['@self' => ['register' => ' 5 ', 'schema' => 7, 'id' => 'u-1'], 'uuid' => 'u-2']),
			origin: $composer->origin(
				context: [FlowRunServiceInterface::FLOW_ID_CONTEXT_KEY => 'f-1', FlowRunContextInterface::CONTEXT_RUN => 'r-1', 'runUuid' => 'r-2'],
				sender: new FlowEmailSender(stepName: 'mail-node', actingUser: 'alice')
			)
		);

		$this->assertSame('a@example.org', $event->getRecipient());
		$this->assertSame('external', $event->getChannelKind());
		$this->assertSame('Hi', $event->getSubject());
		$this->assertSame('Body', $event->getBody());
		$this->assertSame(['5', '7', 'u-1'], [$event->getRegister(), $event->getSchema(), $event->getObjectUuid()]);
		$this->assertSame(['f-1', 'r-1'], [$event->getFlowId(), $event->getRunId()]);
		$this->assertSame(['mail-node', 'alice'], [$event->getStepName(), $event->getActingUser()]);
	}//end testTheEventCarriesTheItemTheRunAndTheSender()

	/**
	 * Without `@self` the object is the item's uuid, and the run id falls back to `runUuid`.
	 *
	 * @return void
	 */
	public function testFallbacksForTheObjectAndTheRun(): void {
		$composer = new FlowEmailSentEventComposer();
		$event    = $composer->compose(
			item: $this->item(json: ['uuid' => 'u-2']),
			origin: $composer->origin(context: ['runUuid' => 'r-2'], sender: new FlowEmailSender(stepName: 'step', actingUser: 'bob'))
		);

		$this->assertSame([null, null, 'u-2'], [$event->getRegister(), $event->getSchema(), $event->getObjectUuid()]);
		$this->assertSame([null, 'r-2'], [$event->getFlowId(), $event->getRunId()]);
		$this->assertSame('bob', $event->getActingUser());
	}//end testFallbacksForTheObjectAndTheRun()

	/**
	 * One sent item with a fixed recipient and message.
	 *
	 * @param array $json The item json.
	 *
	 * @return FlowSendItem The item.
	 */
	private function item(array $json): FlowSendItem {
		$item = new FlowSendItem(json: $json, uids: [], addresses: []);
		$item->recipient = 'a@example.org';
		$item->kind = 'external';
		$item->title = 'Hi';
		$item->body = 'Body';

		return $item;
	}//end item()
}//end class
