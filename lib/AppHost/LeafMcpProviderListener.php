<?php

/**
 * OpenRegister AppHost — LeafMcpProviderListener
 *
 * Announces the MCP tool provider a leaf app named through
 * {@see Bootstrap::register()}'s `mcpProvider` option.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category AppHost
 * @package  OCA\OpenRegister\AppHost
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/apphost-boilerplate/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\AppHost;

use OCA\OpenRegister\Mcp\IMcpToolProvider;
use OCA\OpenRegister\Mcp\RegisterMcpToolProvidersEvent;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;

/**
 * Bootstrap registers one instance per leaf, as a service in that leaf's own
 * container, so the provider is built there with its own dependencies.
 *
 * @implements IEventListener<Event>
 *
 * @spec openspec/specs/apphost-boilerplate/spec.md
 */
final class LeafMcpProviderListener implements IEventListener {

	/**
	 * Hold the leaf's provider.
	 *
	 * @param IMcpToolProvider $provider The provider the leaf named.
	 */
	public function __construct(
		private readonly IMcpToolProvider $provider,
	) {
	}//end __construct()

	/**
	 * Register the provider when OpenRegister builds its MCP tool catalogue.
	 *
	 * @param Event $event The dispatched event.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/apphost-boilerplate/spec.md
	 */
	#[\Override]
	public function handle(Event $event): void {
		if ($event instanceof RegisterMcpToolProvidersEvent === false) {
			return;
		}

		$event->registerProvider($this->provider);
	}//end handle()
}//end class
