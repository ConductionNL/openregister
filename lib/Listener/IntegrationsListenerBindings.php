<?php

/**
 * IntegrationsListenerBindings: the Integrations listener contracts the ordered list registers, bound to their listener.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Listener
 * @package  OCA\OpenRegister\Listener
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Listener;

use OCA\OpenRegister\Kernel\Contracts\AppEventWebhookListenerInterface;
use OCA\OpenRegister\Kernel\Contracts\Integrations\CredentialSecretPurgeListenerInterface;
use OCA\OpenRegister\Kernel\Contracts\Integrations\HandoffDeclarationChecksListenerInterface;
use OCA\OpenRegister\Kernel\Contracts\Integrations\HandoffQueueDrainListenerInterface;
use OCA\OpenRegister\Kernel\Contracts\Integrations\LeafScriptListenerInterface;
use OCA\OpenRegister\Kernel\Contracts\Integrations\WebhookDeliveryListenerInterface;

/**
 * Listener contract => Integrations listener, behind IntegrationRegistrar.
 *
 * The ordered listener list (Processes) registers the contract; the alias
 * resolves to the listener's own shared instance, so it runs at the same place
 * in the order. AppWebhookEvents::declare() subscribes the app-event port by
 * its service name, so that alias makes app-declared events reach the same
 * webhook listener.
 *
 * @spec exclude Container wiring; no behaviour of its own.
 */
final class IntegrationsListenerBindings {

	/**
	 * The listener contracts the ordered list registers, bound to their listener.
	 *
	 * @var array<class-string, class-string>
	 */
	public const BINDINGS = [
		AppEventWebhookListenerInterface::class          => WebhookEventListener::class,
		CredentialSecretPurgeListenerInterface::class    => CredentialSecretPurgeListener::class,
		HandoffDeclarationChecksListenerInterface::class => HandoffDeclarationChecksListener::class,
		HandoffQueueDrainListenerInterface::class        => HandoffQueueDrainListener::class,
		LeafScriptListenerInterface::class               => LeafScriptListener::class,
		WebhookDeliveryListenerInterface::class          => WebhookEventListener::class,
	];
}//end class
