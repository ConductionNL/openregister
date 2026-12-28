<?php

/**
 * The integration registry registrations of OpenRegister.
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

use OCA\OpenRegister\Kernel\Contracts\RequestMetricsInterface;
use OCA\OpenRegister\Service\Observability\RequestMetricsRecorder;
use OCA\OpenRegister\Contract\ToolInvocationRecorderInterface;
use OCA\OpenRegister\Controller\IntegrationControllersRegistrar;
use OCA\OpenRegister\Db\Integration\IntegrationIdIndexInterface;
use OCA\OpenRegister\Kernel\Contracts\Compliance\AccountConsumerInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\AppDeepLinksInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\DeepLinkRegistryServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ConnectedSourcesInterface;
use OCA\OpenRegister\Db\ConnectedSources;
use OCA\OpenRegister\Kernel\Contracts\Notifications\ScheduledMessageDeliveryInterface;
use OCA\OpenRegister\Kernel\Contracts\Search\PageWidgetDeclarationInterface;
use OCA\OpenRegister\Kernel\Contracts\Compliance\ConnectionStatusReporterInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\CredentialSecretReaderInterface;
use OCA\OpenRegister\Kernel\Contracts\OutboundMailLinkRecorderInterface;
use OCA\OpenRegister\Mcp\BuiltIn\ToolInvocationRecorder;
use OCA\OpenRegister\Service\Consumer\AccountConsumerLookup;
use OCA\OpenRegister\Service\DeepLinkRegistryService;
use OCA\OpenRegister\Service\Connection\ConnectionReporter;
use OCA\OpenRegister\Service\Credential\CredentialStore;
use OCA\OpenRegister\Notifications\Service\EmailService;
use OCA\OpenRegister\Notifications\Service\EmailServiceInterface;
use OCA\OpenRegister\Notifications\Service\OutboundMailLinkWriter;
use OCA\OpenRegister\Notifications\Service\Webhook\CloudEventFormatter;
use OCA\OpenRegister\Notifications\Service\Webhook\CloudEventFormatterInterface;
use OCA\OpenRegister\Notifications\Service\Webhook\WebhookInterceptionCache;
use OCA\OpenRegister\Notifications\Service\Webhook\WebhookInterceptionCacheInterface;
use OCA\OpenRegister\Service\Capability\ToolReachLevels;
use OCA\OpenRegister\Service\Capability\ToolReachResolver;
use OCA\OpenRegister\Service\Integration\Providers\KvkLookupInterface;
use OCA\OpenRegister\Service\Integration\Providers\KvkProvider;
use OCA\OpenRegister\Service\Integration\Providers\MessageDispatcherInterface;
use OCA\OpenRegister\Service\Integration\Providers\MessageDispatchProvider;
use OCA\OpenRegister\Service\Integration\Providers\OpenCorporatesProvider;
use OCA\OpenRegister\Service\Integration\Providers\OpenCorporatesSearchInterface;
use OCA\OpenRegister\Service\Integration\Providers\ScheduledMessageDelivery;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectTimelineLinksInterface;
use OCA\OpenRegister\Service\ObjectRelationCleanupService;
use OCA\OpenRegister\Kernel\Contracts\ConsumerGrantsInterface;
use OCA\OpenRegister\Kernel\Contracts\ConsumerCredentialCheckInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectRoleOccupantsInterface;
use OCA\OpenRegister\Kernel\Contracts\PartyRelationshipRecordsInterface;
use OCA\OpenRegister\Service\Consumer\ConsumerGrantListing;
use OCA\OpenRegister\Service\AuthorizationService;
use OCA\OpenRegister\Service\ContactLinkRoleOccupants;
use OCA\OpenRegister\Service\Credential\OAuth2InstanceHost;
use OCA\OpenRegister\Service\Credential\OAuth2InstanceHostInterface;
use OCA\OpenRegister\Service\Integration\Providers\CompanySearchFactory;
use OCA\OpenRegister\Service\Integration\Providers\CompanySearchFactoryInterface;
use OCA\OpenRegister\Service\SearchedPartyRelationshipRecords;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use Psr\Container\ContainerInterface;
use OCA\OpenRegister\Service\FlowLinkService;
use OCA\OpenRegister\Service\FlowLinkServiceInterface;
use OCA\OpenRegister\Kernel\Compat\DirectServiceAliases;
use OCA\OpenRegister\Service\ObjectSource\ObjectSourceRegistry;
use OCA\OpenRegister\Service\ObjectSource\OpenConnectorHttpProvider;

/**
 * The wiring behind IntegrationRegistrar.
 *
 * IntegrationRegistrar keeps the public entry points and delegates each of them here.
 *
 * Registers the integration registry, the external integration router, the
 * built-in integration providers and the services around them, and adds the
 * providers and the leaf loader to the registry at boot.
 *
 * It keeps BINDINGS and the static entry points; the work itself sits in
 * small instance-built wirings: IntegrationServiceWiring (registry, router,
 * validators, leaf registry), IntegrationSeamWiring (mail seams, credential
 * store, source-fetcher registry, flow link service), IntegrationListenerWiring
 * (event listeners), IntegrationOutboundWiring (proxy-aware outbound client) and
 * IntegrationBootWiring (the boot-time loaders and the federation provider).
 *
 * Application::register() calls register() once; Application::boot() calls boot() once.
 *
 * @spec openspec/specs/integration-registry/spec.md
 */
final class IntegrationWiring {

	/**
	 * Contract => the service that implements it.
	 *
	 * Callers that only read the registry type against its read-side contracts;
	 * registration (addProvider, withProviders, setLeafLoader) stays on
	 * IntegrationRegistry. The lookup and dispatch controllers type against the
	 * provider contracts. The mail-sidebar link service is bound here because
	 * linking Mail messages to objects is integration work. The CloudEvent
	 * formatter and the webhook interception cache are bound here because
	 * their only users are the webhook services, which are integration work.
	 * The MCP tool reach levels are bound here because the tool grants and reach
	 * of lib/Service/Capability are MCP agent work and count to Integrations.
	 * The Core credential reader port resolves to the active credential store
	 * leaf, so Core's DBAL connection factory reads secrets without naming it.
	 * The link services (one per linked Nextcloud app, contacts, deck cards,
	 * persons and linked entities) are bound here rather than in ContractBindings
	 * because their implementations are integration work. So are the OAuth2 and
	 * Doriath credential services, the app-token service and the provider catalogue,
	 * and the sync, harvest, handoff, mapping, endpoint, well-known, proxy, BRP,
	 * analytics, activity filter, case token, federation share, connection
	 * reporter, calendar event and external router services. So are the OAuth2
	 * instance host, the consumer grant listing, the contact-link role occupants,
	 * the searched party relationship records and the company search factory,
	 * which ContractBindings used to spread from Service/Bindings.
	 *
	 * @var array<class-string, class-string>
	 */
	public const BINDINGS = [
		\OCA\OpenRegister\Kernel\Contracts\IntegrationPromotionRowsInterface::class => PromotionIntegrationRows::class,
		AccountConsumerInterface::class => AccountConsumerLookup::class,
		ConnectedSourcesInterface::class => ConnectedSources::class,
		\OCA\OpenRegister\Service\AuthenticationTokenFetcherInterface::class => \OCA\OpenRegister\Service\AuthenticationService::class,
		AppDeepLinksInterface::class => DeepLinkRegistryService::class,
		DeepLinkRegistryServiceInterface::class => DeepLinkRegistryService::class,
		\OCA\OpenRegister\Kernel\Contracts\Core\DeepLinkResolverInterface::class => DeepLinkRegistryService::class,
		CloudEventFormatterInterface::class => CloudEventFormatter::class,
		ConnectionStatusReporterInterface::class => ConnectionReporter::class,
		\OCA\OpenRegister\Kernel\Contracts\ConnectionStatusReportInterface::class => ConnectionReporter::class,
		CredentialSecretReaderInterface::class => CredentialStore::class,
		\OCA\OpenRegister\Kernel\Contracts\Integrations\CredentialBrokerInterface::class
			=> \OCA\OpenRegister\Service\Credential\CredentialBrokerService::class,
		\OCA\OpenRegister\Kernel\Contracts\Integrations\CredentialBrokerInjectionInterface::class
			=> \OCA\OpenRegister\Service\Credential\CredentialBrokerService::class,
		\OCA\OpenRegister\Kernel\Contracts\Integrations\CredentialBrokerRequestInterface::class
			=> \OCA\OpenRegister\Service\Credential\CredentialBrokerService::class,
		\OCA\OpenRegister\Kernel\Contracts\Integrations\CredentialBrokerStoreInterface::class
			=> \OCA\OpenRegister\Service\Credential\CredentialBrokerService::class,
		\OCA\OpenRegister\Kernel\Contracts\Integrations\CredentialBrokerHmacInterface::class
			=> \OCA\OpenRegister\Service\Credential\CredentialBrokerService::class,
		EmailServiceInterface::class => EmailService::class,
		OutboundMailLinkRecorderInterface::class => OutboundMailLinkWriter::class,
		IntegrationCatalogueInterface::class => IntegrationRegistry::class,
		IntegrationIdIndexInterface::class => IntegrationRegistry::class,
		ExternalRegisterLookupInterface::class => ExternalRegisterLookup::class,
		KvkLookupInterface::class => KvkProvider::class,
		LeafRegistryInterface::class => LeafRegistry::class,
		\OCA\OpenRegister\Kernel\Contracts\Integrations\PersonLinkEventsInterface::class => \OCA\OpenRegister\Service\PersonLinkEvents::class,
		\OCA\OpenRegister\Kernel\Contracts\Integrations\LeafClientBundlesInterface::class => LeafRegistry::class,
		MessageDispatcherInterface::class => MessageDispatchProvider::class,
		OpenCorporatesSearchInterface::class => OpenCorporatesProvider::class,
		PageWidgetDeclarationInterface::class => IntegrationRegistry::class,
		PageWidgetRegistryInterface::class => IntegrationRegistry::class,
		ScheduledMessageDeliveryInterface::class => ScheduledMessageDelivery::class,
		ObjectTimelineLinksInterface::class => ObjectRelationCleanupService::class,
		\OCA\OpenRegister\Kernel\Contracts\Integrations\ObjectLinkSeedsInterface::class => \OCA\OpenRegister\Service\ObjectLinkSeeds::class,
		ToolInvocationRecorderInterface::class => ToolInvocationRecorder::class,
		ToolReachLevels::class => ToolReachResolver::class,
		WebhookInterceptionCacheInterface::class => WebhookInterceptionCache::class,
		\OCA\OpenRegister\Kernel\Contracts\Integrations\WebhookSubscriptionsInterface::class => \OCA\OpenRegister\Service\WebhookSubscriptions::class,
		\OCA\OpenRegister\Kernel\Contracts\SourceHarvesterInterface::class => \OCA\OpenRegister\Service\Sync\SourceHarvester::class,
		\OCA\OpenRegister\Kernel\Contracts\McpToolCallerInterface::class => McpToolClient::class,
		RequestMetricsInterface::class => RequestMetricsRecorder::class,
		\OCA\OpenRegister\Service\AnalyticsLinkServiceInterface::class => \OCA\OpenRegister\Service\AnalyticsLinkService::class,
		\OCA\OpenRegister\Service\ShareLinkServiceInterface::class => \OCA\OpenRegister\Service\ShareLinkService::class,
		\OCA\OpenRegister\Service\BookmarkLinkServiceInterface::class => \OCA\OpenRegister\Service\BookmarkLinkService::class,
		\OCA\OpenRegister\Service\CalendarLinkServiceInterface::class => \OCA\OpenRegister\Service\CalendarLinkService::class,
		\OCA\OpenRegister\Kernel\Contracts\Integrations\ObjectCalendarEventLinksInterface::class => \OCA\OpenRegister\Service\CalendarLinkService::class,
		\OCA\OpenRegister\Service\CollectiveLinkServiceInterface::class => \OCA\OpenRegister\Service\CollectiveLinkService::class,
		\OCA\OpenRegister\Service\ContactServiceInterface::class => \OCA\OpenRegister\Service\ContactService::class,
		\OCA\OpenRegister\Service\CospendLinkServiceInterface::class => \OCA\OpenRegister\Service\CospendLinkService::class,
		\OCA\OpenRegister\Service\DeckCardServiceInterface::class => \OCA\OpenRegister\Service\DeckCardService::class,
		\OCA\OpenRegister\Service\DeckLinkServiceInterface::class => \OCA\OpenRegister\Service\DeckLinkService::class,
		\OCA\OpenRegister\Service\EmailLinkServiceInterface::class => \OCA\OpenRegister\Service\EmailLinkService::class,
		FlowLinkServiceInterface::class => FlowLinkService::class,
		\OCA\OpenRegister\Kernel\Contracts\Integrations\LinkedFlowOperationsInterface::class => FlowLinkServiceInterface::class,
		\OCA\OpenRegister\Service\FormLinkServiceInterface::class => \OCA\OpenRegister\Service\FormLinkService::class,
		\OCA\OpenRegister\Service\LinkedEntityServiceInterface::class => \OCA\OpenRegister\Service\LinkedEntityService::class,
		\OCA\OpenRegister\Service\MapLinkServiceInterface::class => \OCA\OpenRegister\Service\MapLinkService::class,
		\OCA\OpenRegister\Service\OpenProjectLinkServiceInterface::class => \OCA\OpenRegister\Service\OpenProjectLinkService::class,
		\OCA\OpenRegister\Service\PersonLinkServiceInterface::class => \OCA\OpenRegister\Service\PersonLinkService::class,
		\OCA\OpenRegister\Service\PhotoLinkServiceInterface::class => \OCA\OpenRegister\Service\PhotoLinkService::class,
		\OCA\OpenRegister\Service\PollLinkServiceInterface::class => \OCA\OpenRegister\Service\PollLinkService::class,
		\OCA\OpenRegister\Service\TalkLinkServiceInterface::class => \OCA\OpenRegister\Service\TalkLinkService::class,
		\OCA\OpenRegister\Service\TimeTrackerLinkServiceInterface::class => \OCA\OpenRegister\Service\TimeTrackerLinkService::class,
		\OCA\OpenRegister\Service\XwikiLinkServiceInterface::class => \OCA\OpenRegister\Service\XwikiLinkService::class,
		\OCA\OpenRegister\Service\Credential\DoriathCredentialKeys::class => \OCA\OpenRegister\Service\Credential\DoriathCredentialStore::class,
		\OCA\OpenRegister\Service\Credential\DoriathApplicationRegistrarInterface::class
			=> \OCA\OpenRegister\Service\Credential\DoriathApplicationRegistrar::class,
		\OCA\OpenRegister\Service\Credential\OAuth2ConnectServiceInterface::class => \OCA\OpenRegister\Service\Credential\OAuth2ConnectService::class,
		\OCA\OpenRegister\Service\Credential\OAuth2EndpointsInterface::class => \OCA\OpenRegister\Service\Credential\OAuth2Endpoints::class,
		\OCA\OpenRegister\Service\Credential\OAuth2InstanceClientInterface::class => \OCA\OpenRegister\Service\Credential\OAuth2InstanceClient::class,
		\OCA\OpenRegister\Service\Credential\OAuth2RelayGuardInterface::class => \OCA\OpenRegister\Service\Credential\OAuth2RelayGuard::class,
		\OCA\OpenRegister\Service\Credential\OAuth2StateServiceInterface::class => \OCA\OpenRegister\Service\Credential\OAuth2StateService::class,
		\OCA\OpenRegister\Service\Credential\OAuth2ConnectionRepositoryInterface::class
			=> \OCA\OpenRegister\Service\Credential\OAuth2ConnectionRepository::class,
		\OCA\OpenRegister\Service\Credential\OAuth2CredentialSweepInterface::class => \OCA\OpenRegister\Service\Credential\OAuth2RefreshService::class,
		\OCA\OpenRegister\Service\Credential\CredentialAppTokenServiceInterface::class
			=> \OCA\OpenRegister\Service\Credential\CredentialAppTokenService::class,
		\OCA\OpenRegister\Service\Credential\ProviderCatalogueInterface::class => \OCA\OpenRegister\Service\Credential\ProviderCatalogue::class,
		\OCA\OpenRegister\Service\ActivityFilterServiceInterface::class => \OCA\OpenRegister\Service\ActivityFilterService::class,
		\OCA\OpenRegister\Service\AnalyticsSeriesServiceInterface::class => \OCA\OpenRegister\Service\AnalyticsSeriesService::class,
		\OCA\OpenRegister\Service\Connection\ConnectionReporterInterface::class => \OCA\OpenRegister\Service\Connection\ConnectionReporter::class,
		\OCA\OpenRegister\Service\Integration\Providers\BrpPersonProviderInterface::class
			=> \OCA\OpenRegister\Service\Integration\Providers\BrpPersonProvider::class,
		\OCA\OpenRegister\Kernel\Contracts\Integrations\PersonByBsnLookupInterface::class
			=> \OCA\OpenRegister\Service\Integration\Providers\BrpPersonProvider::class,
		\OCA\OpenRegister\Service\CaseTokenServiceInterface::class => \OCA\OpenRegister\Service\CaseTokenService::class,
		\OCA\OpenRegister\Service\FederationShareServiceInterface::class => \OCA\OpenRegister\Service\FederationShareService::class,
		\OCA\OpenRegister\Service\WellKnown\SecurityTxtBuilderInterface::class => \OCA\OpenRegister\Service\WellKnown\SecurityTxtBuilder::class,
		\OCA\OpenRegister\Service\Outbound\ProxySettingsInterface::class => \OCA\OpenRegister\Service\Outbound\ProxySettings::class,
		\OCA\OpenRegister\Service\EndpointServiceInterface::class => \OCA\OpenRegister\Service\EndpointService::class,
		\OCA\OpenRegister\Service\Handoff\HandoffAnnotationValidatorInterface::class => \OCA\OpenRegister\Service\Handoff\HandoffAnnotationValidator::class,
		\OCA\OpenRegister\Service\Handoff\HandoffContractBindingValidatorInterface::class
			=> \OCA\OpenRegister\Service\Handoff\HandoffContractBindingValidator::class,
		\OCA\OpenRegister\Service\Handoff\HandoffServiceInterface::class => \OCA\OpenRegister\Service\Handoff\HandoffService::class,
		\OCA\OpenRegister\Kernel\Contracts\Integrations\ObjectHandoffInterface::class => \OCA\OpenRegister\Service\Handoff\HandoffService::class,
		\OCA\OpenRegister\Kernel\Contracts\Integrations\LifecycleHandoffsInterface::class => \OCA\OpenRegister\Service\Handoff\HandoffService::class,
		\OCA\OpenRegister\Kernel\Contracts\Integrations\ParkedHandoffDrainInterface::class => \OCA\OpenRegister\Service\Handoff\HandoffService::class,
		\OCA\OpenRegister\Service\Sync\HarvestPipelineServiceInterface::class => \OCA\OpenRegister\Service\Sync\HarvestPipelineService::class,
		\OCA\OpenRegister\Service\MappingServiceInterface::class => \OCA\OpenRegister\Service\MappingService::class,
		\OCA\OpenRegister\Kernel\Contracts\Integrations\MappingRunnerInterface::class => \OCA\OpenRegister\Service\MappingService::class,
		\OCA\OpenRegister\Kernel\Contracts\ObjectCalendarEventsInterface::class => \OCA\OpenRegister\Service\CalendarEventService::class,
		\OCA\OpenRegister\Kernel\Contracts\Integrations\ObjectCalendarLinkInterface::class => \OCA\OpenRegister\Service\CalendarEventService::class,
		\OCA\OpenRegister\Kernel\Contracts\Core\UserCalendarEventsInterface::class => \OCA\OpenRegister\Service\CalendarEventService::class,
		\OCA\OpenRegister\Service\Sync\SourceFetcherLookupInterface::class => \OCA\OpenRegister\Service\Sync\SourceFetcherRegistry::class,
		\OCA\OpenRegister\Service\Sync\SyncScheduleInterface::class => \OCA\OpenRegister\Service\Sync\SyncScheduleService::class,
		\OCA\OpenRegister\Service\Integration\ExternalIntegrationRouterInterface::class
			=> \OCA\OpenRegister\Service\Integration\ExternalIntegrationRouter::class,
		OAuth2InstanceHostInterface::class => OAuth2InstanceHost::class,
		ConsumerGrantsInterface::class => ConsumerGrantListing::class,
		ConsumerCredentialCheckInterface::class => AuthorizationService::class,
		ObjectRoleOccupantsInterface::class => ContactLinkRoleOccupants::class,
		PartyRelationshipRecordsInterface::class => SearchedPartyRelationshipRecords::class,
		CompanySearchFactoryInterface::class => CompanySearchFactory::class,
	];

	/**
	 * The object-source providers of this component bootObjectSources() adds to the object source registry, in order.
	 *
	 * @var list<class-string>
	 */
	private const OBJECT_SOURCE_PROVIDERS = [
		// An external register (BAG, BRK, WOZ, ...) through a configured OpenConnector source.
		OpenConnectorHttpProvider::class,
	];



	/**
	 * Register the IntegrationRegistry + ExternalIntegrationRouter
	 * services used by the pluggable integration registry.
	 *
	 * Both are shared per-request singletons. Apps that ship their own
	 * IntegrationProvider implementations register them via
	 * `$this->container->get(IntegrationRegistry::class)->addProvider(...)`
	 * from their own Application::register() hook — see
	 * `openspec/changes/pluggable-integration-registry/proposal.md` (AD-1).
	 * The read-side contracts in BINDINGS alias the same shared registry.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/integration-registry/spec.md
	 */
	public static function register(IRegistrationContext $context): void {
		$services = new IntegrationServiceWiring();
		$services->registerRegistryAndRouter(context: $context);
		$services->registerValidators(context: $context);
		$services->registerLeafRegistry(context: $context);
		self::registerBuiltinIntegrationProviders(context: $context);
		(new IntegrationSeamWiring())->registerSeams(context: $context);
		IntegrationControllersRegistrar::register(context: $context);
		(new IntegrationListenerWiring())->registerListeners(context: $context);

		(new DirectServiceAliases())->aliasAll(context: $context, bindings: self::BINDINGS);

		$services->registerCalendarProvider(context: $context);
	}//end register()








	/**
	 * Register the integration providers and link services listed in
	 * BuiltinIntegrationServices so they resolve lazily from the container.
	 *
	 * The providers self-register with the IntegrationRegistry during
	 * `boot()` through `bootBuiltinIntegrationProviders()`.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/integration-registry/spec.md
	 */
	private static function registerBuiltinIntegrationProviders(IRegistrationContext $context): void {
		foreach (array_keys(BuiltinIntegrationServices::FACTORIES) as $class) {
			$context->registerService(
				$class,
				static function (ContainerInterface $container) use ($class) {
					return BuiltinIntegrationServices::build(container: $container, class: $class);
				}
			);
		}
	}//end registerBuiltinIntegrationProviders()

	/**
	 * Bind this app's IClientService to the proxy-aware outbound client factory.
	 *
	 * Every outbound call this app makes goes through the administered
	 * proxy (api-as-a-versioned-surface, design D-6). Most gemeenten have
	 * no direct egress, so a call that bypasses the proxy does not fail
	 * visibly: it works on a developer's laptop and times out in
	 * production.
	 *
	 * 🔑 BOUND UNDER `IClientService` RATHER THAN MIGRATING CALL SITES.
	 * This app creates clients from fourteen files across twenty call
	 * sites. Editing all twenty would leave the guarantee resting on
	 * nobody ever adding a twenty-first, which is exactly the failure D-6
	 * names. Overriding the binding means every existing call site is
	 * untouched and every future one is covered by construction.
	 *
	 * The override is scoped to this app's container: nothing resolved
	 * outside OpenRegister sees it. IntegrationRegistrar::register() calls
	 * this right after register().
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/api-surface-governance/spec.md#requirement-the-instance-answers-the-well-known-paths-and-honours-an-administered-proxy-req-avs-004
	 */
	public static function registerOutboundClient(IRegistrationContext $context): void {
		(new IntegrationOutboundWiring())->registerOutboundClient(context: $context);
	}//end registerOutboundClient()

	/**
	 * Install the loader that resolves every built-in provider and adds it
	 * to the shared IntegrationRegistry on the registry's first read.
	 *
	 * Kept separate from the DI registration in register() because
	 * addProvider() needs the registry instance. The providers are built
	 * lazily because boot() runs on every Nextcloud request and most of
	 * those never read the registry.
	 *
	 * @param mixed $server Server container (passed in from boot()).
	 *
	 * @return void
	 *
	 * @spec openspec/specs/integration-registry/spec.md
	 */
	public static function boot($server): void {
		(new IntegrationBootWiring())->boot(server: $server);
	}//end boot()

	/**
	 * Add this component's object-source providers to the shared ObjectSourceRegistry.
	 *
	 * Runs in boot() after ObjectSourceRegistrar::boot(), so these providers follow
	 * the built-in ones in the registry. Like that step it installs a loader that
	 * runs on the registry's first read, so boot() builds no provider. Guarded:
	 * without a registry nothing is added, and a provider that cannot be resolved
	 * is logged and skipped.
	 *
	 * @param mixed $server Server container (passed in from boot()).
	 *
	 * @return void
	 *
	 * @spec openspec/changes/external-register-view-leaf/specs/object-source-providers/spec.md
	 */
	public static function bootObjectSources($server): void {
		try {
			$registry = $server->get(ObjectSourceRegistry::class);
		} catch (\Throwable $e) {
			return;
		}

		$registry->addLoader(
			static function (ObjectSourceRegistry $registry) use ($server): void {
				self::addObjectSourceProviders(server: $server, registry: $registry);
			}
		);
	}//end bootObjectSources()

	/**
	 * Resolve this component's object-source providers and add them to the registry; one that cannot be resolved is logged and skipped.
	 *
	 * @param mixed                $server   Server container.
	 * @param ObjectSourceRegistry $registry The shared object source registry.
	 *
	 * @return void
	 */
	private static function addObjectSourceProviders($server, ObjectSourceRegistry $registry): void {
		foreach (self::OBJECT_SOURCE_PROVIDERS as $providerClass) {
			try {
				$registry->addProvider($server->get($providerClass));
			} catch (\Throwable $e) {
				$logger = (new IntegrationBootWiring())->bootLogger(server: $server);
				$logger?->warning('[ObjectSource] could not register ' . $providerClass . ': ' . $e->getMessage());
			}
		}
	}//end addObjectSourceProviders()

	/**
	 * Install the lazy leaf loader on the shared IntegrationRegistry.
	 *
	 * The loader is a closure that reads the LeafRegistry catalogue, which
	 * dispatches `RegisterLeafProvidersEvent` once and lands any data-provider
	 * leaves on the IntegrationRegistry. Installing it here (rather than
	 * dispatching now) keeps the collect-event LAZY: it fires only when
	 * something actually reads the registry or the leaf catalogue in a request
	 * (ADR-066). Guarded so a registry-less build still boots.
	 *
	 * @param mixed $server Server container (passed in from boot()).
	 *
	 * @return void
	 *
	 * @spec openspec/changes/app-leaf-provider-registration/specs/leaf-provider-registration/spec.md
	 */
	public static function bootLeafRegistry($server): void {
		(new IntegrationBootWiring())->bootLeafRegistry(server: $server);
	}//end bootLeafRegistry()

	/**
	 * Register OpenRegister's OCM cloud-federation provider so cross-instance
	 * shares of registers/schemas/objects ride Nextcloud's Open Cloud Mesh
	 * transport. Guarded: if the federation stack is unavailable, OpenRegister
	 * still runs (federation simply won't be offered).
	 *
	 * @param mixed $server Server container (passed in from boot()).
	 *
	 * @return void
	 *
	 * @spec openspec/specs/federation/spec.md#requirement-an-object-is-shared-with-a-principal-at-another-instance-with-a-two-sided-lifecycle-req-pcf-001
	 */
	public static function bootFederation($server): void {
		(new IntegrationBootWiring())->bootFederation(server: $server);
	}//end bootFederation()
}//end class
