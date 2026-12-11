<?php

/**
 * Integrations' listener slots register Integrations' listeners, in their order.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Listener\Registrar;

use OCA\OpenRegister\Db\SchemaMapper\SchemaDeclarationChecksEvent;
use OCA\OpenRegister\Event\ObjectCreatedEvent;
use OCA\OpenRegister\Event\ObjectDeletedEvent;
use OCA\OpenRegister\Event\ObjectLockedEvent;
use OCA\OpenRegister\Event\ObjectRevertedEvent;
use OCA\OpenRegister\Event\ObjectUnlockedEvent;
use OCA\OpenRegister\Event\ObjectUpdatedEvent;
use OCA\OpenRegister\Event\RegisterCreatedEvent;
use OCA\OpenRegister\Event\RegisterDeletedEvent;
use OCA\OpenRegister\Event\RegisterUpdatedEvent;
use OCA\OpenRegister\Event\SchemaCreatedEvent;
use OCA\OpenRegister\Event\SchemaDeletedEvent;
use OCA\OpenRegister\Event\SchemaUpdatedEvent;
use OCA\OpenRegister\Event\ToolRegistrationEvent;
use OCA\OpenRegister\Kernel\Contracts\AppEventWebhookListenerInterface;
use OCA\OpenRegister\Listener\HandoffDeclarationChecksListener;
use OCA\OpenRegister\Listener\HandoffQueueDrainListener;
use OCA\OpenRegister\Listener\LeafScriptListener;
use OCA\OpenRegister\Listener\Registrar\IntegrationsListenerRegistrar;
use OCA\OpenRegister\Listener\WebhookEventListener;
use OCA\OpenRegister\Mcp\Listener\ContextChatSubmissionListener;
use OCA\OpenRegister\Mcp\Listener\McpDeclarationChecksListener;
use OCA\OpenRegister\Mcp\Listener\ToolRegistrationListener;
use OCA\OpenRegister\Tests\Unit\AppHost\RecordingRegistrationContext;
use OCP\App\Events\AppEnableEvent;
use OCP\AppFramework\Http\Events\BeforeTemplateRenderedEvent;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Each slot holds the lines that stood at one position of the pinned listener order.
 */
final class IntegrationsListenerRegistrarTest extends TestCase {

	/**
	 * Every listener slot with the (event, listener) pairs it registers, in order.
	 *
	 * @return array<string, array{0: string, 1: list<array{0: string, 1: string}>}>
	 */
	public static function slots(): array {
		$webhooks = [];
		foreach ([ObjectCreatedEvent::class, ObjectUpdatedEvent::class, ObjectDeletedEvent::class, RegisterCreatedEvent::class, RegisterUpdatedEvent::class, RegisterDeletedEvent::class, SchemaCreatedEvent::class, SchemaUpdatedEvent::class, SchemaDeletedEvent::class] as $event) {
			$webhooks[] = [$event, WebhookEventListener::class];
		}

		return [
			'mcp' => ['mcp', [[ToolRegistrationEvent::class, ToolRegistrationListener::class]]],
			'handoffDeclarationChecks' => ['handoffDeclarationChecks', [[SchemaDeclarationChecksEvent::class, HandoffDeclarationChecksListener::class]]],
			'mcpDeclarationChecks' => ['mcpDeclarationChecks', [[SchemaDeclarationChecksEvent::class, McpDeclarationChecksListener::class]]],
			'contextChatSubmission' => ['contextChatSubmission', [[ObjectCreatedEvent::class, ContextChatSubmissionListener::class], [ObjectUpdatedEvent::class, ContextChatSubmissionListener::class], [ObjectDeletedEvent::class, ContextChatSubmissionListener::class]]],
			'handoffQueueDrain' => ['handoffQueueDrain', [[SchemaCreatedEvent::class, HandoffQueueDrainListener::class], [SchemaUpdatedEvent::class, HandoffQueueDrainListener::class], [AppEnableEvent::class, HandoffQueueDrainListener::class]]],
			'webhooks' => ['webhooks', $webhooks],
			'objectStateWebhooks' => ['objectStateWebhooks', [[ObjectLockedEvent::class, WebhookEventListener::class], [ObjectUnlockedEvent::class, WebhookEventListener::class], [ObjectRevertedEvent::class, WebhookEventListener::class]]],
			'leafScripts' => ['leafScripts', [[BeforeTemplateRenderedEvent::class, LeafScriptListener::class]]],
		];
	}//end slots()

	/**
	 * A slot registers exactly its lines, in their order, and binds nothing.
	 *
	 * @param string                               $slot     The slot method.
	 * @param list<array{0: string, 1: string}>    $expected The (event, listener) pairs.
	 *
	 * @return void
	 */
	#[DataProvider('slots')]
	public function testTheSlotRegistersItsLines(string $slot, array $expected): void {
		$context = new RecordingRegistrationContext();
		self::callSlot(slot: $slot, context: $context);

		$this->assertSame($expected, $this->pairs(context: $context));
		$this->assertSame([], $context->aliases);
	}//end testTheSlotRegistersItsLines()

	/**
	 * The webhook port slot binds the Kernel port to the webhook listener and registers no listener.
	 *
	 * @return void
	 */
	public function testTheWebhookPortSlotOnlyBindsThePort(): void {
		$context = new RecordingRegistrationContext();
		IntegrationsListenerRegistrar::appEventWebhookListener(context: $context);

		$this->assertSame([], $context->listeners);
		$this->assertSame([['alias' => AppEventWebhookListenerInterface::class, 'target' => WebhookEventListener::class]], $context->aliases);
		$this->assertTrue(is_subclass_of(WebhookEventListener::class, AppEventWebhookListenerInterface::class));
	}//end testTheWebhookPortSlotOnlyBindsThePort()

	/**
	 * Every event and listener a slot names exists.
	 *
	 * @return void
	 */
	public function testEverySlotListenerExists(): void {
		$context = new RecordingRegistrationContext();
		foreach (array_keys(self::slots()) as $slot) {
			self::callSlot(slot: $slot, context: $context);
		}

		$this->assertCount(22, $context->listeners);
		foreach ($this->pairs(context: $context) as [$event, $listener]) {
			$this->assertTrue(class_exists($event), $event);
			$this->assertTrue(class_exists($listener), $listener);
		}
	}//end testEverySlotListenerExists()

	/**
	 * The (event, listener) pairs a recording context saw.
	 *
	 * @param RecordingRegistrationContext $context The recording context.
	 *
	 * @return list<array{0: string, 1: string}>
	 */
	private function pairs(RecordingRegistrationContext $context): array {
		return array_map(
			static fn (array $registration): array => [$registration['event'], $registration['listener']],
			$context->listeners
		);
	}//end pairs()

	/**
	 * Call a slot; the declaration-check slots are told the event the schema save collects its checks with.
	 *
	 * @param string                       $slot    The slot method.
	 * @param RecordingRegistrationContext $context The recording context.
	 *
	 * @return void
	 */
	private static function callSlot(string $slot, RecordingRegistrationContext $context): void {
		if (str_ends_with($slot, 'DeclarationChecks') === true) {
			IntegrationsListenerRegistrar::$slot($context, SchemaDeclarationChecksEvent::class);
			return;
		}

		IntegrationsListenerRegistrar::$slot($context);
	}//end callSlot()
}//end class
