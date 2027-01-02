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
use OCA\OpenRegister\Service\Reference\AppRoute\AppPickerCatalog;
use OCA\OpenRegister\Service\Reference\AppRoute\AppPickerDeclaration;
use OCA\OpenRegister\Service\Reference\AppRoute\AppRouteIndexes;
use OCP\App\IAppManager;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use OCP\ICacheFactory;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Throwable;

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
	 * @param AppPickerCatalog $catalog The declaring apps.
	 * @param LoggerInterface  $logger  Receives the reason when the declarations cannot be read.
	 */
	public function __construct(
		private readonly AppPickerCatalog $catalog,
		private readonly LoggerInterface $logger,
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
	 * @spec openspec/changes/app-route-references/specs/app-route-references/spec.md#requirement-an-app-can-ask-for-its-own-smart-picker-entry
	 */
	public static function forContainer(?ContainerInterface $container): ?self {
		try {
			$apps   = $container?->get(IAppManager::class);
			$caches = $container?->get(ICacheFactory::class);
			$logger = $container?->get(LoggerInterface::class);
		} catch (Throwable) {
			return null;
		}

		if (($apps instanceof IAppManager && $caches instanceof ICacheFactory && $logger instanceof LoggerInterface) === false) {
			return null;
		}

		$indexes = new AppRouteIndexes(appManager: $apps, cacheFactory: $caches, logger: $logger);
		return new self(catalog: new AppPickerCatalog(indexes: $indexes, appManager: $apps, cacheFactory: $caches), logger: $logger);
	}//end forContainer()

	/**
	 * Register the reference and search provider of every declaring app.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/app-route-references/specs/app-route-references/spec.md#requirement-an-app-can-ask-for-its-own-smart-picker-entry
	 */
	public function register(IRegistrationContext $context): void {
		try {
			$declarations = $this->catalog->declarations();
		} catch (Throwable $exception) {
			$this->logger->warning('[AppPickerRegistrar] No app picker entries this request: '.$exception->getMessage(), ['exception' => $exception]);
			return;
		}

		foreach ($declarations as $appId => $declaration) {
			$this->registerApp(context: $context, appId: (string)$appId, declaration: $declaration);
		}
	}//end register()

	/**
	 * Register one app's reference provider and search provider under their own names.
	 *
	 * @param IRegistrationContext $context     The registration context.
	 * @param string               $appId       The app.
	 * @param AppPickerDeclaration $declaration The schemas it declared.
	 *
	 * @return void
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) fromContainer() is the search provider's named constructor.
	 */
	private function registerApp(IRegistrationContext $context, string $appId, AppPickerDeclaration $declaration): void {
		$catalog = $this->catalog;

		$reference = self::REFERENCE_SERVICE.$appId;
		$context->registerService(
			$reference,
			static fn (): AppPickerReferenceProvider => new AppPickerReferenceProvider(
				appId: $appId,
				title: $catalog->appName(appId: $appId),
				iconUrl: $catalog->appIcon(appId: $appId)
			)
		);
		$context->registerReferenceProvider($reference);

		$search = self::SEARCH_SERVICE.$appId;
		$context->registerService(
			$search,
			static fn (ContainerInterface $container): AppPickerSearchProvider => AppPickerSearchProvider::fromContainer(
				container: $container,
				appId: $appId,
				appName: $catalog->appName(appId: $appId),
				schemaSlugs: $declaration->schemaSlugs()
			)
		);
		$context->registerSearchProvider($search);
	}//end registerApp()
}//end class
