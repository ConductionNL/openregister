<?php

/**
 * SearchRegistrar: container registrations of the Search component.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Search
 * @package  OCA\OpenRegister\Search
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search;

use OCP\AppFramework\Bootstrap\IRegistrationContext;

/**
 * The body and the binding map live in SearchWiring, in this component;
 * this class keeps the entry points its callers use.
 *
 * Registers the services of the Search component that the container cannot
 * autowire, and binds the interfaces other components type against.
 */
final class SearchRegistrar {

	/**
	 * The interfaces callers outside the component type against, bound to their class.
	 *
	 * @return array<class-string, class-string>
	 *
	 * @spec exclude Container wiring; no behaviour of its own.
	 */
	public static function bindings(): array {
		return SearchWiring::bindings();
	}//end bindings()

	/**
	 * Register the Search component's services and its unified search providers.
	 *
	 * The providers register here, inside the component that owns them, the way
	 * Notifications and Processes register theirs; Application names no Search
	 * provider class. Nextcloud orders providers by their getOrder(), not by
	 * registration, so registering them earlier in Application::register()
	 * changes nothing a searcher sees.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 *
	 * @spec exclude Container wiring; no behaviour of its own.
	 */
	public static function register(IRegistrationContext $context): void {
		SearchWiring::register(context: $context);
		(new SearchProviderRegistrar())->register(context: $context);
	}//end register()
}//end class
