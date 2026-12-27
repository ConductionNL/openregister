<?php

/**
 * The integration event listener registrations of OpenRegister.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Integration
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Integration;

use OCA\OpenRegister\Event\ObjectWriteRequestEvent;
use OCA\OpenRegister\Listener\MailMessageLinksListener;
use OCA\OpenRegister\Listener\SourceFetcherRegistrationListener;
use OCA\OpenRegister\Listener\WebhookRequestInterceptionListener;
use OCA\OpenRegister\Service\CalendarEvent\CalendarLinkListenerRegistrar;
use OCA\OpenRegister\Service\Sync\RegisterSourceFetchersEvent;
use OCP\AppFramework\Bootstrap\IRegistrationContext;

/**
 * The event listeners of the integration area: webhook interception, harvest
 * fetchers, owned webhooks, the session broker nonce, calendar and mail links.
 *
 * IntegrationWiring::register() builds it with new and calls registerListeners() once.
 *
 * @spec openspec/specs/event-driven-architecture/spec.md
 */
final class IntegrationListenerWiring {

	/**
	 * Register this area's event listeners: webhook interception, harvest fetchers, owned webhooks, the session broker nonce, calendar and mail links.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/event-driven-architecture/spec.md
	 */
	public function registerListeners(IRegistrationContext $context): void {
		$context->registerEventListener(ObjectWriteRequestEvent::class, WebhookRequestInterceptionListener::class);
		// Harvest protocols. OpenRegister registers its own fetchers through the
		// same event an app uses to add one (app-harvest-fetchers-and-flow-node).
		$context->registerEventListener(RegisterSourceFetchersEvent::class, SourceFetcherRegistrationListener::class);
		// A removed or disabled person's owned webhooks are disabled, kept for review.
		$context->registerEventListener(
			\OCP\User\Events\BeforeUserDeletedEvent::class,
			\OCA\OpenRegister\Listener\OwnedWebhooksEndWithOwnerListener::class
		);
		$context->registerEventListener(\OCP\User\Events\UserChangedEvent::class, \OCA\OpenRegister\Listener\OwnedWebhooksEndWithOwnerListener::class);
		$this->registerLinkListeners(context: $context);
	}//end registerListeners()
	/**
	 * Register the listeners that keep links and sessions current: the session broker nonce, calendar and mail links.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 */
	private function registerLinkListeners(IRegistrationContext $context): void {
		// The rendering app's session broker nonce (#2718).
		$context->registerEventListener(
			\OCP\AppFramework\Http\Events\BeforeTemplateRenderedEvent::class,
			\OCA\OpenRegister\Listener\BrokerSessionNonceListener::class
		);
		// Inbound calendar changes refresh the link rows (calendar-leaf-inbound, REQ-CAL-INB-001).
		CalendarLinkListenerRegistrar::register(context: $context);
		// Mail removing, moving or storing a message repoints or removes its email links.
		foreach (MailMessageLinksListener::EVENTS as $event) {
			$context->registerEventListener($event, MailMessageLinksListener::class, MailMessageLinksListener::PRIORITY);
		}
	}//end registerLinkListeners()
}//end class
