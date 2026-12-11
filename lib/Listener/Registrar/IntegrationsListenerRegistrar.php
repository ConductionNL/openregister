<?php

/**
 * IntegrationsListenerRegistrar: the event listeners of the Integrations area, one slot per position.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Listener
 * @package  OCA\OpenRegister\Listener\Registrar
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Listener\Registrar;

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
use OCA\OpenRegister\Kernel\Contracts\AppEventWebhookListenerInterface;
use OCA\OpenRegister\Listener\HandoffDeclarationChecksListener;
use OCA\OpenRegister\Listener\HandoffQueueDrainListener;
use OCA\OpenRegister\Listener\LeafScriptListener;
use OCA\OpenRegister\Listener\WebhookEventListener;
use OCA\OpenRegister\Mcp\Listener\ContextChatSubmissionListener;
use OCA\OpenRegister\Mcp\Listener\McpDeclarationChecksListener;
use OCA\OpenRegister\Mcp\Listener\Registrar\McpListenerRegistrar;
use OCP\App\Events\AppEnableEvent;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use OCP\AppFramework\Http\Events\BeforeTemplateRenderedEvent;

/**
 * Subscribes the Integrations area's listeners, one public slot per position.
 *
 * Listeners on one event run in the order they were registered, and that
 * order is pinned (ListenerRegistrationOrderGoldenTest). So Integrations does
 * not register its listeners in a block of its own: each slot holds the lines
 * of one position, and the registrar that owns the ordered list calls the slot
 * exactly where those lines stood.
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects) A registrar names every listener
 *   and every event it subscribes to; that coupling is what it is for.
 *
 * @spec openspec/specs/event-driven-architecture/spec.md
 */
final class IntegrationsListenerRegistrar {

	/**
	 * The listeners of the Mcp component on events no other component listens to.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 *
	 * @spec exclude Container wiring; the listeners carry their own specs.
	 */
	public static function mcp(IRegistrationContext $context): void {
		McpListenerRegistrar::register(context: $context);
	}//end mcp()

	/**
	 * The hand-off check on the schema save, in its own slot of SchemaDeclarationOrder.
	 *
	 * The caller names the event, so this component does not depend on the schema mapper for it.
	 *
	 * @param IRegistrationContext $context     The registration context.
	 * @param string               $checksEvent The event class the schema save collects its checks with.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/runtime-schema-api/spec.md
	 */
	public static function handoffDeclarationChecks(IRegistrationContext $context, string $checksEvent): void {
		$context->registerEventListener($checksEvent, HandoffDeclarationChecksListener::class);
	}//end handoffDeclarationChecks()

	/**
	 * The MCP check on the schema save, in its own slot of SchemaDeclarationOrder.
	 *
	 * The caller names the event, so this component does not depend on the schema mapper for it.
	 *
	 * @param IRegistrationContext $context     The registration context.
	 * @param string               $checksEvent The event class the schema save collects its checks with.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/runtime-schema-api/spec.md
	 */
	public static function mcpDeclarationChecks(IRegistrationContext $context, string $checksEvent): void {
		$context->registerEventListener($checksEvent, McpDeclarationChecksListener::class);
	}//end mcpDeclarationChecks()

	/**
	 * Context Chat submission of object content on create, update and delete.
	 *
	 * Submits or removes object content to OCP\ContextChat for schemas opted in
	 * via x-openregister-contextchat. Fail-soft: never aborts the write it
	 * observes; a no-op when `context_chat` is not installed.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 *
	 * @spec exclude Container wiring; the listener carries its own spec.
	 */
	public static function contextChatSubmission(IRegistrationContext $context): void {
		$context->registerEventListener(ObjectCreatedEvent::class, ContextChatSubmissionListener::class);
		$context->registerEventListener(ObjectUpdatedEvent::class, ContextChatSubmissionListener::class);
		$context->registerEventListener(ObjectDeletedEvent::class, ContextChatSubmissionListener::class);
	}//end contextChatSubmission()

	/**
	 * The queue-mode hand-off drain: on a schema save and on app enable a provider may have appeared.
	 *
	 * The fallback HandoffQueueDrainJob catches the rest (ADR-051).
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 *
	 * @spec exclude Container wiring; the listener carries its own spec.
	 */
	public static function handoffQueueDrain(IRegistrationContext $context): void {
		$context->registerEventListener(SchemaCreatedEvent::class, HandoffQueueDrainListener::class);
		$context->registerEventListener(SchemaUpdatedEvent::class, HandoffQueueDrainListener::class);
		$context->registerEventListener(AppEnableEvent::class, HandoffQueueDrainListener::class);
	}//end handoffQueueDrain()

	/**
	 * Webhook delivery on object, register and schema changes.
	 *
	 * OPS-2: registered for every event the listener's extractPayload() handles,
	 * not just create, or update, delete, register and schema webhooks never deliver.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 *
	 * @spec exclude Container wiring; the listener carries its own spec.
	 */
	public static function webhooks(IRegistrationContext $context): void {
		$events = [
			ObjectCreatedEvent::class,
			ObjectUpdatedEvent::class,
			ObjectDeletedEvent::class,
			RegisterCreatedEvent::class,
			RegisterUpdatedEvent::class,
			RegisterDeletedEvent::class,
			SchemaCreatedEvent::class,
			SchemaUpdatedEvent::class,
			SchemaDeletedEvent::class,
		];
		foreach ($events as $event) {
			$context->registerEventListener($event, WebhookEventListener::class);
		}
	}//end webhooks()

	/**
	 * Webhook delivery on lock, unlock and revert.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 *
	 * @spec exclude Container wiring; the listener carries its own spec.
	 */
	public static function objectStateWebhooks(IRegistrationContext $context): void {
		$context->registerEventListener(ObjectLockedEvent::class, WebhookEventListener::class);
		$context->registerEventListener(ObjectUnlockedEvent::class, WebhookEventListener::class);
		$context->registerEventListener(ObjectRevertedEvent::class, WebhookEventListener::class);
	}//end objectStateWebhooks()

	/**
	 * Bind the Kernel webhook-delivery port to the webhook listener.
	 *
	 * AppWebhookEvents::declare() subscribes the port by its service name to
	 * each app-declared event; this alias makes that resolve to
	 * WebhookEventListener. It registers no listener, so the order is unchanged.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/app-declared-webhook-events/spec.md
	 */
	public static function appEventWebhookListener(IRegistrationContext $context): void {
		$context->registerServiceAlias(AppEventWebhookListenerInterface::class, WebhookEventListener::class);
	}//end appEventWebhookListener()

	/**
	 * The script that enqueues each providing app's `leaves` entry on the pages of consuming apps.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 *
	 * @spec exclude Container wiring; the listener carries its own spec.
	 */
	public static function leafScripts(IRegistrationContext $context): void {
		$context->registerEventListener(BeforeTemplateRenderedEvent::class, LeafScriptListener::class);
	}//end leafScripts()
}//end class
