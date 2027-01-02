<?php

/**
 * Registers a Smart Picker entry and its search provider for every app that declares one.
 *
 * @category Reference
 * @package  OCA\OpenRegister\Reference
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Reference;

use OCA\OpenRegister\Search\AppPickerSearchProvider;
use OCA\OpenRegister\Search\AppPickerSearchScope;
use OCA\OpenRegister\Service\Reference\AppRoute\AppPickerCatalog;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use Psr\Container\ContainerInterface;

/**
 * Registers, at `register()` time, one reference provider and one search provider per declaring app.
 *
 * Nextcloud lists reference and search providers by the service name given at
 * `register()`, and loads each through the server container, which hands any
 * `OCA\OpenRegister\...` name to this app's container. So each app's pair is
 * registered under its own name (`OCA\OpenRegister\Reference\AppPicker\<appId>`,
 * `OCA\OpenRegister\Search\AppPicker\<appId>`) with a factory, and no class
 * per app is needed (design D8). Only the declarations are read here, from the
 * cached route indexes; the providers are built when Nextcloud asks for them.
 * A failure to read the declarations registers no entries and never fails the boot.
 *
 * @spec openspec/changes/app-route-references/specs/app-route-references/spec.md#requirement-an-app-can-ask-for-its-own-smart-picker-entry
 */
final class AppPickerRegistrar {

	/**
	 * The service name prefix of an app's reference provider.
	 */
	public const REFERENCE_SERVICE = 'OCA\\OpenRegister\\Reference\\AppPicker\\';

	/**
	 * The service name prefix of an app's search provider.
	 */
	public const SEARCH_SERVICE = 'OCA\\OpenRegister\\Search\\AppPicker\\';

	/**
	 * Constructor.
	 *
	 * @param AppPickerCatalog $catalog The declaring apps, their names and icons.
	 */
	public function __construct(
		private readonly AppPickerCatalog $catalog,
	) {
	}//end __construct()

	/**
	 * The registrar over the app manager, cache and logger of the given container, or null when it has none.
	 *
	 * `register()` has no injected services; Application passes the app container it already holds.
	 *
	 * @param ContainerInterface|null $container The app container, or null outside a running server.
	 *
	 * @return self|null
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) AppPickerCatalog::fromContainer() is the catalog's named constructor.
	 *
	 * @spec openspec/changes/app-route-references/specs/app-route-references/spec.md#requirement-an-app-can-ask-for-its-own-smart-picker-entry
	 */
	public static function forContainer(?ContainerInterface $container): ?self {
		if ($container === null) {
			return null;
		}

		$catalog = AppPickerCatalog::fromContainer(container: $container);
		if ($catalog === null) {
			return null;
		}

		return new self(catalog: $catalog);
	}//end forContainer()

	/**
	 * Register the reference and search provider of every declaring app.
	 *
	 * The catalog answers no apps, with a warning, when it cannot read them, so the boot goes on.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/app-route-references/specs/app-route-references/spec.md#requirement-an-app-can-ask-for-its-own-smart-picker-entry
	 */
	public function register(IRegistrationContext $context): void {
		foreach (array_keys($this->catalog->declarations()) as $appId) {
			$this->registerEntry(context: $context, appId: (string)$appId);
			$this->registerSearch(context: $context, appId: (string)$appId);
		}
	}//end register()

	/**
	 * Register one app's Smart Picker entry under its own service name.
	 *
	 * @param IRegistrationContext $context The registration context.
	 * @param string               $appId   The app.
	 *
	 * @return void
	 */
	private function registerEntry(IRegistrationContext $context, string $appId): void {
		$catalog = $this->catalog;
		$name    = self::REFERENCE_SERVICE.$appId;
		$context->registerService(
			$name,
			static fn (): AppPickerReferenceProvider => new AppPickerReferenceProvider(
				appId: $appId,
				title: $catalog->appName(appId: $appId),
				iconUrl: $catalog->appIcon(appId: $appId)
			)
		);
		$context->registerReferenceProvider($name);
	}//end registerEntry()

	/**
	 * Register one app's search provider under its own service name, built when Nextcloud asks for it.
	 *
	 * @param IRegistrationContext $context The registration context.
	 * @param string               $appId   The app.
	 *
	 * @return void
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) fromContainer() is the search provider's named constructor.
	 */
	private function registerSearch(IRegistrationContext $context, string $appId): void {
		$scope = fn (): AppPickerSearchScope => $this->scopeOf(appId: $appId);
		$name  = self::SEARCH_SERVICE.$appId;
		$context->registerService(
			$name,
			static fn (ContainerInterface $container): AppPickerSearchProvider => AppPickerSearchProvider::fromContainer(
				container: $container,
				scope: $scope()
			)
		);
		$context->registerSearchProvider($name);
	}//end registerSearch()

	/**
	 * What one app's picker search covers: the app, its name and the schema slugs it declared.
	 *
	 * @param string $appId The app.
	 *
	 * @return AppPickerSearchScope
	 */
	private function scopeOf(string $appId): AppPickerSearchScope {
		return new AppPickerSearchScope(
			appId: $appId,
			appName: $this->catalog->appName(appId: $appId),
			schemaSlugs: ($this->catalog->declaration(appId: $appId)?->schemaSlugs() ?? [])
		);
	}//end scopeOf()
}//end class
