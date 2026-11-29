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
	 * @param string $appId The consuming app ID (e.g., "procest")
	 * @param string $registerSlug The register slug
	 * @param string $schemaSlug The schema slug
	 * @param string $urlTemplate URL template with placeholders (e.g., "/apps/procest/#/cases/{uuid}")
	 * @param string $icon Optional icon identifier
	 * @param string|null $displayName Optional human-readable label for the app's
	 *                                 unified-search results (defaults to null → app id)
	 * @param string|null $taskUrlTemplate Optional route of the app's own task view, e.g. "/apps/dossiq/#/tasks/{uuid}"
	 * @param string|null $fileUrlTemplate Optional route of the app's own view of an attached file,
	 *                                     e.g. "/apps/filinq/my-documents?file={fileId}"
	 *
	 * @return void
	 *
	 * @spec openspec/specs/event-driven-architecture/spec.md#requirement-event-payloads-for-webhook-delivery-must-include-register-and-schema-context-for-object-events
	 * @spec openspec/specs/deep-link-registry/spec.md
	 *
	 * @spec openspec/changes/flow-task-search-provider/specs/unified-search-provider/spec.md#requirement-a-flow-task-search-result-names-the-task-and-opens-it
	 * @spec openspec/changes/file-hits-open-in-their-app/specs/deep-link-registry/spec.md#requirement-a-file-hit-opens-in-the-app-that-registered-a-file-route
	 */
	public function register(
		string $appId,
		string $registerSlug,
		string $schemaSlug,
		string $urlTemplate,
		string $icon = '',
		?string $displayName = null,
		?string $taskUrlTemplate = null,
		?string $fileUrlTemplate = null,
	): void {
		$this->registry->add(
			registration: new DeepLinkRegistration(
				appId: $appId,
				registerSlug: $registerSlug,
				schemaSlug: $schemaSlug,
				urlTemplate: $urlTemplate,
				icon: $icon,
				displayName: $displayName,
				taskUrlTemplate: $taskUrlTemplate,
				fileUrlTemplate: $fileUrlTemplate
			)
		);
	}//end register()
}//end class
