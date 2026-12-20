<?php

/**
 * OpenRegister DeepLinkRegistrationEvent
 *
 * Event dispatched during OpenRegister boot to allow consuming apps
 * to register their deep link URL patterns.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Event
 * @package  OCA\OpenRegister\Event
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Event;

use ArgumentCountError;
use OCP\EventDispatcher\Event;
use OCA\OpenRegister\Dto\DeepLinkRegistration;

/**
 * Event dispatched during OpenRegister boot to allow consuming apps
 * to register their deep link URL patterns.
 *
 * Consumer apps listen for this event and call register() on the
 * provided DeepLinkRegistryService to claim schemas.
 */
class DeepLinkRegistrationEvent extends Event {
	/**
	 * Constructor for DeepLinkRegistrationEvent.
	 *
	 * @param DeepLinkCollectorInterface $registry The deep link registry service
	 *
	 * @return void
	 */
	public function __construct(
		private readonly DeepLinkCollectorInterface $registry,
	) {
		parent::__construct();
	}//end __construct()

	/**
	 * Get the deep link registry service to register URL patterns.
	 *
	 * @return DeepLinkCollectorInterface The registry service
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-b-event-all/tasks.md#task-9
	 */
	public function getRegistry(): DeepLinkCollectorInterface {
		return $this->registry;
	}//end getRegistry()

	/**
	 * Convenience method to register a deep link pattern directly on the event.
	 *
	 * Takes either a built {@see DeepLinkRegistration}, or the released separate
	 * arguments (by position or by name, exactly as before): `appId`, then
	 * `registerSlug`, `schemaSlug`, `urlTemplate`, and the optional `icon`,
	 * `displayName` and `taskUrlTemplate`. Those go to the registration's own
	 * constructor, so a missing, unknown or mistyped argument fails as it did.
	 *
	 * @param DeepLinkRegistration|string $appId     The registration, or the consuming app ID (e.g., "procest").
	 * @param string|null                 ...$fields The remaining released arguments when `$appId` is an app ID:
	 *                                               registerSlug, schemaSlug, urlTemplate (e.g. "/apps/procest/#/cases/{uuid}"),
	 *                                               icon, displayName (unified-search label, null means the app id) and
	 *                                               taskUrlTemplate (e.g. "/apps/dossiq/#/tasks/{uuid}").
	 *
	 * @return void
	 *
	 * @throws \ArgumentCountError When a built registration comes with further arguments.
	 *
	 * @spec openspec/specs/event-driven-architecture/spec.md#requirement-event-payloads-for-webhook-delivery-must-include-register-and-schema-context-for-object-events
	 * @spec openspec/specs/deep-link-registry/spec.md
	 *
	 * @spec openspec/specs/unified-search-provider/spec.md#requirement-a-flow-task-search-result-names-the-task-and-opens-it
	 */
	public function register(DeepLinkRegistration|string $appId, ?string ...$fields): void {
		if ($appId instanceof DeepLinkRegistration) {
			if ($fields !== []) {
				throw new ArgumentCountError('register() takes no further arguments with a DeepLinkRegistration');
			}

			$this->registry->add(registration: $appId);
			return;
		}

		$this->registry->add(registration: new DeepLinkRegistration(...[$appId, ...$fields]));
	}//end register()
}//end class
