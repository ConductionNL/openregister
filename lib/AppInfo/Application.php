<?php

/**
 * OpenConnector Consumers Controller
 *
 * This file contains the controller for handling consumer related operations
 * in the OpenRegister application.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category AppInfo
 * @package  OCA\OpenRegister\AppInfo
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @psalm-suppress UnusedClass
 */

declare(strict_types=1);

namespace OCA\OpenRegister\AppInfo;

use OCA\OpenRegister\AppHost\AppHostRegistrar;
use OCA\OpenRegister\AppHost\FeatureToggleRegistrar;
use OCA\OpenRegister\AppHost\ObservabilityRegistrar;
use OCA\OpenRegister\BulkAction\BulkActionRegistrar;
use OCA\OpenRegister\Capabilities\CapabilityRegistrar;
use OCA\OpenRegister\ContextChat\ContextChatRegistrar;
use OCA\OpenRegister\Db\DbRegistrar;
use OCA\OpenRegister\Db\MapperRegistrar;
use OCA\OpenRegister\Db\PlatformMapperRegistrar;
use OCA\OpenRegister\Db\ConfigurationMapperRegistrar;
use OCA\OpenRegister\Db\ComplianceMapperRegistrar;
use OCA\OpenRegister\Db\FilesMapperRegistrar;
use OCA\OpenRegister\Db\IntegrationsMapperRegistrar;
use OCA\OpenRegister\Db\ProcessesMapperRegistrar;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Kernel\Contracts\AppIdentity;
use OCA\OpenRegister\Listener\ListenerBootstrap;
use OCA\OpenRegister\Middleware\MiddlewareRegistrar;
use OCA\OpenRegister\Service\Configuration\ConfigurationServiceRegistrar;
use OCA\OpenRegister\Files\FilesRegistrar;
use OCA\OpenRegister\Mcp\McpRegistrar;
use OCA\OpenRegister\Search\SearchRegistrar;
use OCA\OpenRegister\Notifications\NotificationsRegistrar;
use OCA\OpenRegister\Service\ContractBindingsRegistrar;
use OCA\OpenRegister\Service\Flow\FlowRegistrar;
use OCA\OpenRegister\Service\Integration\IntegrationRegistrar;
use OCA\OpenRegister\Service\ObjectSource\ObjectSourceRegistrar;
use OCA\OpenRegister\Service\NotificationsServiceRegistrar;
use OCA\OpenRegister\Service\PlatformServiceRegistrar;
use OCA\OpenRegister\Service\ComplianceServiceRegistrar;
use OCA\OpenRegister\Service\Rbac\RbacRegistrar;
use OCA\OpenRegister\Service\ServiceBootstrap;
use OCP\AppFramework\App;
use OCP\AppFramework\Bootstrap\IBootContext;
use OCP\AppFramework\Bootstrap\IBootstrap;
use OCA\OpenRegister\Kernel\Compat\DirectServiceAliases;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use OCP\IContainer;
use ReflectionProperty;
use OCP\AppFramework\Http\ContentSecurityPolicy;
use OCP\IAppConfig;
use OCP\Security\IContentSecurityPolicyManager;
use Psr\Container\ContainerInterface;

/**
 * Class Application
 *
 * Application class for the OpenRegister app that handles bootstrapping.
 *
 * @category AppInfo
 * @package  OCA\OpenRegister\AppInfo
 *
 * @author  Nextcloud Dev Team
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://github.com/nextcloud/server/blob/master/apps-extra/openregister
 *
 * Public services exposed for consumer apps via Nextcloud DI:
 * - {@see \OCA\OpenRegister\Service\RegisterService}            CRUD + helpers on Register entities.
 * - {@see \OCA\OpenRegister\Service\SchemaService}              CRUD + helpers on Schema entities.
 * - {@see \OCA\OpenRegister\Service\ObjectService}              CRUD + search on registered objects.
 * - {@see \OCA\OpenRegister\Service\RegisterResolverService}    Resolve `<context>_register` / `<context>_schema`
 *   IAppConfig keys to slug/UUID strings or hydrated entities; request-scoped cache + tenant aware.
 * - {@see \OCA\OpenRegister\Service\Serializer\RegisterSerializer} Serialize Register entities with `_extend`
 *   expansion (schemas, @self.stats) — single source of truth shared between HTTP and DI callers.
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects) Bootstrap class must reference every
 *   service, mapper, event listener, and middleware registered for the entire app; the
 *   coupling is structural and cannot be reduced without breaking the NC bootstrap contract.
 * @SuppressWarnings(PHPMD.ExcessiveMethodLength)  Service registration methods enumerate
 *   all DI bindings in one place per NC bootstrap pattern; splitting them would spread
 *   the wire-up across unrelated files and obscure the dependency graph.
 * @SuppressWarnings(PHPMD.ExcessiveClassLength)   Single IBootstrap implementation per NC
 *   app-info convention; all register/boot logic must live in this one class.
 * @SuppressWarnings(PHPMD.UnusedFormalParameter)  IBootstrap::boot(IBootContext) signature
 *   is fixed by the NC framework contract; the $context parameter may not be used in
 *   every version of the boot method.
 * @SuppressWarnings(PHPMD.TooManyMethods)         Bootstrap class groups its register/boot
 *   wire-up into per-concern helper methods (services, listeners, middleware, capabilities);
 *   inlining them to satisfy the method-count threshold would recreate one unreadable
 *   mega-method that the ExcessiveMethodLength suppression already guards against.
 */
class Application extends App implements IBootstrap {
	/**
	 * Application ID for the OpenRegister app
	 *
	 * @var string
	 */
	public const APP_ID = AppIdentity::APP_ID;

	/**
	 * Constructor for the Application class
	 *
	 * @return void
	 *
	 * @spec openspec/archive/retrofit-b2b-crossrefs-2026-04-28/tasks.md
	 */
	public function __construct() {
		parent::__construct(appName: self::APP_ID);
	}//end __construct()

	/**
	 * Register application components
	 *
	 * @param IRegistrationContext $context The registration context
	 *
	 * @return void
	 *
	 * @spec openspec/archive/retrofit-b2b-crossrefs-2026-04-28/tasks.md
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) The 33 *Registrar / *Bootstrap classes are stateless boot-time registration steps. Registration
	 * runs before the container can inject. WritePhase is a stateless helper over its arguments; there is nothing to inject.
	 */
	public function register(IRegistrationContext $context): void {
		include_once __DIR__ . '/../../vendor/autoload.php';
		\OCA\OpenRegister\Service\WritePhase::stamp('or.register.in');

		// Which release registered: RefuseInProcessUpdate stops an update that runs on another release's registrations (#11363).
		RegisteredRelease::record(infoXml: __DIR__ . '/../../appinfo/info.xml');

		// Aliases go straight onto this app's container: Nextcloud's queue for them drains in quadratic time.
		DirectServiceAliases::bind(container: $this->aliasContainer());
		try {
			// Old names of classes that moved to a component directory.
			ClassAliasMap::fromFile()->apply(context: $context);

			$this->registerComponents(context: $context);
			$this->registerBindingsAndMappers(context: $context);
			$this->registerProvidersAndListeners(context: $context);
		} finally {
			DirectServiceAliases::bind(container: null);
		}

		\OCA\OpenRegister\Service\WritePhase::stamp('or.register.out');
	}//end register()

	/**
	 * Register the components' own registrars: feature toggles, app hosting, search,
	 * files, MCP, notifications, context chat, bulk actions, flows and RBAC.
	 *
	 * @param IRegistrationContext $context The registration context
	 *
	 * @return void
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) The registrars are stateless boot-time registration steps.
	 */
	private function registerComponents(IRegistrationContext $context): void {
		FeatureToggleRegistrar::register(context: $context);
		AppHostRegistrar::register(context: $context);
		AppHostRegistrar::aliasOwnStoreController(context: $context);
		ServiceBootstrap::register(context: $context);
		SearchRegistrar::register(context: $context);
		FilesRegistrar::register(context: $context);
		McpRegistrar::register(context: $context);
		NotificationsRegistrar::register(context: $context);
		ContextChatRegistrar::register(context: $context);
		BulkActionRegistrar::register(context: $context);
		FlowRegistrar::register(context: $context);
		RbacRegistrar::register(context: $context);
	}//end registerComponents()

	/**
	 * Bind the contracts other components type-hint to their services, then the
	 * components' mappers.
	 *
	 * @param IRegistrationContext $context The registration context
	 *
	 * @return void
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) The registrars are stateless boot-time registration steps.
	 */
	private function registerBindingsAndMappers(IRegistrationContext $context): void {
		ContractBindingsRegistrar::register(context: $context);
		PlatformServiceRegistrar::register(context: $context);
		NotificationsServiceRegistrar::register(context: $context);
		ComplianceServiceRegistrar::register(context: $context);
		DbRegistrar::register(context: $context);
		PlatformMapperRegistrar::register(context: $context);
		ConfigurationMapperRegistrar::register(context: $context);
		ComplianceMapperRegistrar::register(context: $context);
		FilesMapperRegistrar::register(context: $context);
		IntegrationsMapperRegistrar::register(context: $context);
		ProcessesMapperRegistrar::register(context: $context);
	}//end registerBindingsAndMappers()

	/**
	 * Register the middleware, the remaining mappers and the configuration services, then
	 * the reference provider, the user migrator, the integrations, capabilities, object
	 * sources, listeners, observability and the dashboard widget.
	 *
	 * @param IRegistrationContext $context The registration context
	 *
	 * @return void
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) The registrars are stateless boot-time registration steps.
	 */
	private function registerProvidersAndListeners(IRegistrationContext $context): void {
		MiddlewareRegistrar::register(context: $context);
		MapperRegistrar::register(context: $context);
		ConfigurationServiceRegistrar::register(context: $context);
		$context->registerReferenceProvider(\OCA\OpenRegister\Reference\ObjectReferenceProvider::class);
		// A user's saved views and watches leave and arrive with them; objects do not (platform-user-migrator).
		$context->registerUserMigrator(\OCA\OpenRegister\Service\UserMigration\PersonalStateMigrator::class);

		IntegrationRegistrar::register(context: $context);
		CapabilityRegistrar::register(context: $context);
		ObjectSourceRegistrar::register(context: $context);
		ListenerBootstrap::register(context: $context);
		ObservabilityRegistrar::register(context: $context, appId: self::APP_ID);

		// ADR-019 Phase E (Option B): single umbrella widget hosted on
		// the Nextcloud user-dashboard. Iterates the integration
		// registry client-side and mounts each leaf's `user-dashboard`
		// widget — locked in over the 24-tile alternative because per-
		// integration NC widgets would clutter the global dashboard.
		$context->registerDashboardWidget(\OCA\OpenRegister\Dashboard\IntegrationDashboardWidget::class);
	}//end registerProvidersAndListeners()

	/**
	 * This app's container for {@see DirectServiceAliases}, or null when there is none to register on.
	 *
	 * A test may build this class without its constructor: its aliases then stay on the context.
	 *
	 * @return IContainer|null The app container.
	 */
	private function aliasContainer(): ?IContainer {
		// NC 32-34 declare App::$container untyped, so a constructor-less
		// instance has it initialised to null and getContainer() would throw a
		// TypeError on its IAppContainer return type; NC 35 types it and leaves
		// it uninitialised. Both mean: no container.
		$property = new ReflectionProperty(App::class, 'container');
		if ($property->isInitialized($this) === false || $property->getValue($this) === null) {
			return null;
		}

		$container = $this->getContainer();
		if ($container instanceof IContainer === false) {
			return null;
		}

		return $container;
	}//end aliasContainer()


	/**
	 * Boot application components
	 *
	 * @param IBootContext $context The boot context
	 *
	 * @return void
	 *
	 * @spec openspec/archive/retrofit-b2b-crossrefs-2026-04-28/tasks.md
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) The 2 *Registrar / *Bootstrap classes are stateless boot-time registration steps.
	 * AppDeclaredVerbs holds the process-wide verb catalogue source set at boot. WritePhase is a stateless helper over its arguments; there
	 * is nothing to inject.
	 */
	public function boot(IBootContext $context): void {
		\OCA\OpenRegister\Service\WritePhase::stamp('or.boot.in');
		// The deep link registry asks the apps for their links on its first
		// read, not here: boot() runs on every Nextcloud request.
		$server = $context->getServerContainer();

		$this->bootRegistries(server: $server);
		$this->relaxContentSecurityPolicy(server: $server);
		\OCA\OpenRegister\Service\WritePhase::stamp('or.boot.out');
	}//end boot()

	/**
	 * Install the loaders for the built-in IntegrationProvider implementations, the leaf
	 * providers and the object sources, then the collaboration provider, federation and
	 * the declared RBAC verbs.
	 *
	 * Both loaders run on the registry's first read, so a request that never reads it
	 * constructs none of them.
	 *
	 * @param mixed $server Server container (passed in from boot()).
	 *
	 * @return void
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) The registrars are stateless boot-time registration steps.
	 */
	private function bootRegistries($server): void {
		IntegrationRegistrar::boot(server: $server);
		IntegrationRegistrar::bootLeafRegistry(server: $server);
		ObjectSourceRegistrar::boot(server: $server);
		// The external-register provider (Integrations) follows the built-in object sources.
		IntegrationRegistrar::bootObjectSources(server: $server);
		// Any object whose schema opts in may join a collaboration collection
		// (platform-collaboration-resources, REQ-PCR-001).
		$server->get(\OCP\Collaboration\Resources\IProviderManager::class)
			->registerResourceProvider(\OCA\OpenRegister\Collaboration\ObjectResourceProvider::class);
		IntegrationRegistrar::bootFederation(server: $server);
		RbacRegistrar::bootDeclaredVerbs(server: $server);
	}//end bootRegistries()

	/**
	 * Widen Nextcloud's default Content-Security-Policy where the app needs it.
	 *
	 * GitHub-hosted avatars in img-src, so the CnRoadmapItem component can render
	 * submitter faces alongside the issues surfaced by the github-issue-proxy (the
	 * browser refuses them under Nextcloud's default img-src 'self' data: blob:); the
	 * PDOK and OpenStreetMap tiles the records map draws (geometry-on-a-map); and
	 * `worker-src 'self'` for the Web Push Service Worker
	 * (openregister-web-push-engine), whose script cannot carry the nonce of
	 * Nextcloud's nonce-based script-src.
	 *
	 * @param mixed $server Server container (passed in from boot()).
	 *
	 * @return void
	 */
	private function relaxContentSecurityPolicy($server): void {
		$this->relaxCspForGithubAvatars(server: $server);
		$this->relaxCspForMapTiles(server: $server);
		$this->relaxCspForWebPushWorker(server: $server);
	}//end relaxContentSecurityPolicy()

	/**
	 * Push an `img-src https://avatars.githubusercontent.com` allowlist
	 * onto Nextcloud's default Content-Security-Policy via
	 * `IContentSecurityPolicyManager::addDefaultPolicy()`. Idempotent —
	 * NC merges policies additively, never narrowing.
	 *
	 * @param mixed $server Server container (passed in from boot()).
	 *
	 * @return void
	 *
	 * @spec openspec/specs/features-roadmap-menu/spec.md
	 */
	private function relaxCspForGithubAvatars($server): void {
		try {
			$cspManager = $server->get(IContentSecurityPolicyManager::class);
			$policy = new ContentSecurityPolicy();
			$policy->addAllowedImageDomain('https://avatars.githubusercontent.com');
			$cspManager->addDefaultPolicy($policy);
		} catch (\Throwable $e) {
			// CSP manager unavailable (rare — would break far more than
			// avatars). Stay silent rather than fail the boot.
		}
	}//end relaxCspForGithubAvatars()

	/**
	 * Allow the base map tiles the records map and the geometry editor draw:
	 * `img-src` for PDOK (the Dutch government base maps) and OpenStreetMap,
	 * pushed onto Nextcloud's default Content-Security-Policy like the
	 * avatars above. Additive and idempotent.
	 *
	 * @param mixed $server Server container (passed in from boot()).
	 *
	 * @return void
	 *
	 * @spec openspec/specs/geo-metadata-kaart/spec.md#requirement-req-geomap-002-records-with-a-geometry-can-be-seen-and-searched-on-a-map
	 */
	private function relaxCspForMapTiles($server): void {
		try {
			$cspManager = $server->get(IContentSecurityPolicyManager::class);
			$policy = new ContentSecurityPolicy();
			$policy->addAllowedImageDomain('https://service.pdok.nl');
			$policy->addAllowedImageDomain('https://tile.openstreetmap.org');
			$cspManager->addDefaultPolicy($policy);
		} catch (\Throwable $e) {
			// CSP manager unavailable (rare). The map still lists the records.
		}
	}//end relaxCspForMapTiles()

	/**
	 * Allow the same-origin Web Push Service Worker to register by adding
	 * `worker-src 'self'` to Nextcloud's default Content-Security-Policy via
	 * `IContentSecurityPolicyManager::addDefaultPolicy()`. NC's nonce-based
	 * script-src otherwise rejects `navigator.serviceWorker.register()` with a
	 * CSP violation (a SW script cannot carry a request nonce). Idempotent —
	 * NC merges policies additively, never narrowing.
	 *
	 * @param mixed $server Server container (passed in from boot()).
	 *
	 * @return void
	 *
	 * @spec openspec/specs/web-push-delivery/spec.md
	 */
	private function relaxCspForWebPushWorker($server): void {
		try {
			$cspManager = $server->get(IContentSecurityPolicyManager::class);
			$policy = new ContentSecurityPolicy();
			$policy->addAllowedWorkerSrcDomain("'self'");
			$cspManager->addDefaultPolicy($policy);
		} catch (\Throwable $e) {
			// CSP manager unavailable (rare). Stay silent rather than fail boot.
		}
	}//end relaxCspForWebPushWorker()
}//end class
