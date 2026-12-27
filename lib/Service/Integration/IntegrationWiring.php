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
use OCA\OpenRegister\Contract\EmailLinkReaderInterface;
use OCA\OpenRegister\Contract\ReplyThreadResolutionInterface;
use OCA\OpenRegister\Contract\ToolInvocationRecorderInterface;
use OCA\OpenRegister\Controller\IntegrationControllersRegistrar;
use OCA\OpenRegister\Kernel\Contracts\Core\IntegrationIdIndexInterface;
use OCA\OpenRegister\Event\ObjectWriteRequestEvent;
use OCA\OpenRegister\Kernel\Contracts\Compliance\AccountConsumerInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\AppDeepLinksInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ConnectedSourcesInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectSourceProvidersInterface;
use OCA\OpenRegister\Db\ConnectedSources;
use OCA\OpenRegister\Kernel\Contracts\Notifications\ScheduledMessageDeliveryInterface;
use OCA\OpenRegister\Kernel\Contracts\Search\PageWidgetDeclarationInterface;
use OCA\OpenRegister\Kernel\Contracts\Compliance\ConnectionStatusReporterInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\CredentialSecretReaderInterface;
use OCA\OpenRegister\Kernel\Contracts\OutboundMailLinkRecorderInterface;
use OCA\OpenRegister\Listener\MailMessageLinksListener;
use OCA\OpenRegister\Listener\SourceFetcherRegistrationListener;
use OCA\OpenRegister\Listener\WebhookRequestInterceptionListener;
use OCA\OpenRegister\Service\CalendarEvent\CalendarLinkListenerRegistrar;
use OCA\OpenRegister\Mcp\BuiltIn\ToolInvocationRecorder;
use OCA\OpenRegister\Service\Consumer\AccountConsumerLookup;
use OCA\OpenRegister\Service\DeepLinkRegistryService;
use OCA\OpenRegister\Service\DeepLinkRegistryServiceInterface;
use OCA\OpenRegister\Service\DeepLinkResolverInterface;
use OCA\OpenRegister\Service\Connection\ConnectionReporter;
use OCA\OpenRegister\Service\Credential\CredentialStore;
use OCA\OpenRegister\Service\Credential\CredentialStoreResolver;
use OCA\OpenRegister\Service\EmailLinkService;
use OCA\OpenRegister\Notifications\Service\EmailService;
use OCA\OpenRegister\Notifications\Service\EmailServiceInterface;
use OCA\OpenRegister\Notifications\Service\OutboundMailLinkWriter;
use OCA\OpenRegister\Notifications\Service\ReplyThreadService;
use OCA\OpenRegister\Notifications\Service\Webhook\CloudEventFormatter;
use OCA\OpenRegister\Notifications\Service\Webhook\CloudEventFormatterInterface;
use OCA\OpenRegister\Notifications\Service\Webhook\WebhookInterceptionCache;
use OCA\OpenRegister\Notifications\Service\Webhook\WebhookInterceptionCacheInterface;
use OCA\OpenRegister\Service\Capability\ToolReachLevels;
use OCA\OpenRegister\Service\Capability\ToolReachResolver;
use OCA\OpenRegister\Service\Integration\BuiltinProviders\AuditTrailProvider;
use OCA\OpenRegister\Service\Integration\BuiltinProviders\FilesProvider;
use OCA\OpenRegister\Service\Integration\BuiltinProviders\NotesProvider;
use OCA\OpenRegister\Service\Integration\BuiltinProviders\TagsProvider;
use OCA\OpenRegister\Service\Integration\BuiltinProviders\TasksProvider;
use OCA\OpenRegister\Service\Integration\Providers\BookmarksProvider;
use OCA\OpenRegister\Service\Integration\Providers\CalendarProvider;
use OCA\OpenRegister\Service\Integration\Providers\ContactsProvider;
use OCA\OpenRegister\Service\Integration\Providers\DeckProvider;
use OCA\OpenRegister\Service\Integration\Providers\EmailProvider;
use OCA\OpenRegister\Service\Integration\Providers\KvkLookupInterface;
use OCA\OpenRegister\Service\Integration\Providers\ExternalRegisterProvider;
use OCA\OpenRegister\Service\Integration\Providers\KvkProvider;
use OCA\OpenRegister\Service\Integration\Providers\MessageDispatcherInterface;
use OCA\OpenRegister\Service\Integration\Providers\MessageDispatchProvider;
use OCA\OpenRegister\Service\Integration\Providers\OpenCorporatesProvider;
use OCA\OpenRegister\Service\Integration\Providers\OpenCorporatesSearchInterface;
use OCA\OpenRegister\Service\Integration\Providers\OpenProjectProvider;
use OCA\OpenRegister\Service\Integration\Providers\PollsProvider;
use OCA\OpenRegister\Service\Integration\Providers\ScheduledMessageDelivery;
use OCA\OpenRegister\Service\Integration\Providers\SharesProvider;
use OCA\OpenRegister\Service\Integration\Providers\TalkProvider;
use OCA\OpenRegister\Service\Integration\Providers\XwikiProvider;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectTimelineLinksInterface;
use OCA\OpenRegister\Service\ObjectRelationCleanupService;
use OCA\OpenRegister\Service\ObjectRelationCleanupServiceInterface;
use OCA\OpenRegister\Service\ObjectSource\OpenConnectorHttpProvider;
use OCA\OpenRegister\Service\Sync\RegisterSourceFetchersEvent;
use OCA\OpenRegister\Service\Sync\SourceFetcherRegistry;
use OCA\OpenRegister\Service\Outbound\OutboundClientFactory;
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
use OCA\OpenRegister\Calendar\RegisterCalendarProvider;
use OCA\OpenRegister\Federation\OpenRegisterCloudFederationProvider;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use OCP\Federation\ICloudFederationProviderManager;
use Psr\Container\ContainerInterface;
use OCA\OpenRegister\Service\FlowLinkPlatform;
use OCA\OpenRegister\Service\FlowLinkService;
use OCA\OpenRegister\Service\FlowLinkServiceInterface;
use OCA\OpenRegister\Kernel\Compat\DirectServiceAliases;

/**
 * The wiring behind IntegrationRegistrar.
 *
 * IntegrationRegistrar keeps the public entry points and delegates each of them here.
 *
 * Registers the integration registry, the external integration router, the
 * built-in integration providers and the services around them, and adds the
 * providers and the leaf loader to the registry at boot.
 *
 * Application::register() calls register() once; Application::boot() calls boot() once.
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
		\OCA\OpenRegister\Service\LinkServiceRuntimeInterface::class => \OCA\OpenRegister\Service\LinkServiceRuntime::class,
		AccountConsumerInterface::class => AccountConsumerLookup::class,
		ConnectedSourcesInterface::class => ConnectedSources::class,
		\OCA\OpenRegister\Service\AuthenticationTokenFetcherInterface::class => \OCA\OpenRegister\Service\AuthenticationService::class,
		AppDeepLinksInterface::class => DeepLinkRegistryService::class,
		DeepLinkRegistryServiceInterface::class => DeepLinkRegistryService::class,
		DeepLinkResolverInterface::class => DeepLinkRegistryService::class,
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
		\OCA\OpenRegister\Kernel\Contracts\Integrations\ConnectionHealthReportInterface::class => \OCA\OpenRegister\Service\Connection\ConnectionReportKind::class,
		\OCA\OpenRegister\Kernel\Contracts\Integrations\LeafClientBundlesInterface::class => LeafRegistry::class,
		MessageDispatcherInterface::class => MessageDispatchProvider::class,
		OpenCorporatesSearchInterface::class => OpenCorporatesProvider::class,
		PageWidgetDeclarationInterface::class => IntegrationRegistry::class,
		PageWidgetRegistryInterface::class => IntegrationRegistry::class,
		ScheduledMessageDeliveryInterface::class => ScheduledMessageDelivery::class,
		ObjectTimelineLinksInterface::class => ObjectRelationCleanupService::class,
		ObjectRelationCleanupServiceInterface::class => ObjectRelationCleanupService::class,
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
	 * The built-in providers boot() adds to the registry, in this order.
	 *
	 * @var list<class-string>
	 */
	private const BUILTIN_PROVIDERS = [
		FilesProvider::class,
		NotesProvider::class,
		TasksProvider::class,
		TagsProvider::class,
		AuditTrailProvider::class,
		// Leaves: external (OpenConnector-backed).
		// @spec openspec/specs/integration-xwiki/spec.md (canonical spec).
		XwikiProvider::class,
		// @spec openspec/specs/integration-openproject/spec.md (canonical spec).
		OpenProjectProvider::class,
		// @spec openspec/specs/integration-registry/spec.md (canonical spec).
		KvkProvider::class,
		OpenCorporatesProvider::class,
		// @spec openspec/changes/external-register-view-leaf/specs/object-source-providers/spec.md
		ExternalRegisterProvider::class,
		// Leaves: NC-native, backend-shipped (wrap existing OR services).
		// @spec openspec/specs/integration-calendar/spec.md (canonical spec).
		CalendarProvider::class,
		// @spec openspec/specs/integration-contacts/spec.md (canonical spec).
		ContactsProvider::class,
		// @spec openspec/specs/integration-deck/spec.md (canonical spec).
		DeckProvider::class,
		// @spec openspec/specs/integration-email/spec.md (canonical spec).
		EmailProvider::class,
		// Leaves: NC-app-backed greenfield (registry surface only;
		// service + link table land in per-leaf follow-ups).
		// @spec openspec/specs/integration-activity/spec.md (canonical spec).
		\OCA\OpenRegister\Service\Integration\Providers\ActivityProvider::class,
		// @spec openspec/specs/integration-analytics/spec.md (canonical spec).
		\OCA\OpenRegister\Service\Integration\Providers\AnalyticsProvider::class,
		// @spec openspec/specs/integration-bookmarks/spec.md (canonical spec).
		BookmarksProvider::class,
		// @spec openspec/specs/integration-collectives/spec.md (canonical spec).
		\OCA\OpenRegister\Service\Integration\Providers\CollectivesProvider::class,
		// @spec openspec/specs/integration-cospend/spec.md (canonical spec).
		\OCA\OpenRegister\Service\Integration\Providers\CospendProvider::class,
		// @spec openspec/specs/integration-flow/spec.md (canonical spec).
		\OCA\OpenRegister\Service\Integration\Providers\FlowProvider::class,
		// @spec openspec/specs/integration-forms/spec.md (canonical spec).
		\OCA\OpenRegister\Service\Integration\Providers\FormsProvider::class,
		// @spec openspec/specs/integration-maps/spec.md (canonical spec).
		\OCA\OpenRegister\Service\Integration\Providers\MapsProvider::class,
		// @spec openspec/specs/integration-photos/spec.md (canonical spec).
		\OCA\OpenRegister\Service\Integration\Providers\PhotosProvider::class,
		// @spec openspec/specs/integration-polls/spec.md (canonical spec).
		PollsProvider::class,
		// @spec openspec/specs/integration-shares/spec.md (canonical spec).
		SharesProvider::class,
		// @spec openspec/specs/integration-talk/spec.md (canonical spec).
		TalkProvider::class,
		// @spec openspec/specs/integration-time-tracker/spec.md (canonical spec).
		\OCA\OpenRegister\Service\Integration\Providers\TimeProvider::class,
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
		self::registerRegistryAndRouter(context: $context);
		self::registerValidators(context: $context);
		self::registerLeafRegistry(context: $context);
		self::registerBuiltinIntegrationProviders(context: $context);
		self::registerSeams(context: $context);
		IntegrationControllersRegistrar::register(context: $context);
		self::registerListeners(context: $context);

		(new DirectServiceAliases())->aliasAll(context: $context, bindings: self::BINDINGS);

		$context->registerCalendarProvider(RegisterCalendarProvider::class);
	}//end register()

	/**
	 * Register this area's event listeners: webhook interception, harvest fetchers, owned webhooks, the session broker nonce, calendar and mail links.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 */
	private static function registerListeners(IRegistrationContext $context): void {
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
		self::registerLinkListeners(context: $context);
	}//end registerListeners()

	/**
	 * Register the listeners that keep links and sessions current: the session broker nonce, calendar and mail links.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 */
	private static function registerLinkListeners(IRegistrationContext $context): void {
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
	 * @SuppressWarnings(PHPMD.StaticAccess) OCP\Server::get is the public accessor for the server's own binding (see the inline note).
	 *
	 * @spec openspec/specs/api-surface-governance/spec.md#requirement-the-instance-answers-the-well-known-paths-and-honours-an-administered-proxy-req-avs-004
	 */
	public static function registerOutboundClient(IRegistrationContext $context): void {
		$context->registerService(\OCP\Http\Client\IClientService::class, self::buildOutboundClientFactory(...));
	}//end registerOutboundClient()

	/**
	 * Build the proxy-aware outbound client factory around the server's own client service.
	 *
	 * @param ContainerInterface $container The app container.
	 *
	 * @return \OCP\Http\Client\IClientService
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) OCP\Server::get is the public accessor for the server's own binding (see the inline note).
	 */
	private static function buildOutboundClientFactory(ContainerInterface $container): \OCP\Http\Client\IClientService {
		// 🔴 The inner client comes from the SERVER container, not from
		// `$container`. Asking the app container for `IClientService`
		// here would resolve to this very factory and recurse until the
		// stack runs out. `OCP\Server::get()` is the public accessor
		// for the server's own binding, and it is what reaches past
		// the override we are installing.
		// phpcs:ignore CustomSniffs.Nextcloud.NoServiceLocator.GlobalContainerLookup -- the server's own binding, see the note above.
		$serverClients = \OCP\Server::get(\OCP\Http\Client\IClientService::class);
		return new OutboundClientFactory(
			clientService: $serverClients,
			proxy: $container->get(\OCA\OpenRegister\Service\Outbound\ProxySettingsInterface::class),
			breakers: $container->get(\OCA\OpenRegister\Kernel\Contracts\Integrations\OutboundBreakerInterface::class),
		);
	}//end buildOutboundClientFactory()

	/**
	 * Register the shared IntegrationRegistry and the ExternalIntegrationRouter.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 */
	private static function registerRegistryAndRouter(IRegistrationContext $context): void {
		$context->registerService(
			IntegrationRegistry::class,
			static fn (ContainerInterface $container) => new IntegrationRegistry(logger: $container->get('Psr\Log\LoggerInterface'))
		);
		$context->registerService(
			ExternalIntegrationRouter::class,
			static fn (ContainerInterface $container) => new ExternalIntegrationRouter(
				appManager: $container->get('OCP\App\IAppManager'),
				container: $container,
				logger: $container->get('Psr\Log\LoggerInterface')
			)
		);
	}//end registerRegistryAndRouter()

	/**
	 * Register the two property-reference validators.
	 *
	 * PropertyReferenceTypeValidator is consumed by schema-property validation
	 * paths that opt in to the referenceType marker (AD-18); it stays separate
	 * from the entity-level validateLinkedTypesValue path so existing schemas
	 * keep validating exactly as before. PropertySemanticReferenceValidator
	 * validates the opt-in `referenceSemanticType` marker (ADR-048) as a
	 * well-formed absolute IRI.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 */
	private static function registerValidators(IRegistrationContext $context): void {
		$context->registerService(
			PropertyReferenceTypeValidator::class,
			static fn (ContainerInterface $container) => new PropertyReferenceTypeValidator(
				registry: $container->get(IntegrationRegistry::class),
			)
		);
		$context->registerService(
			PropertySemanticReferenceValidator::class,
			static fn (ContainerInterface $container) => new PropertySemanticReferenceValidator(
				jsonLd: $container->get(\OCA\OpenRegister\Kernel\Contracts\Core\AbsoluteIriCheckInterface::class),
			)
		);
	}//end registerValidators()

	/**
	 * Register the LeafRegistry, the cross-app leaf catalogue (ADR-066).
	 *
	 * It collects the leaves sibling apps contribute through
	 * RegisterLeafProvidersEvent, lazily on first read, and lands their data
	 * providers on the shared IntegrationRegistry so existing per-object
	 * routing reaches them.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 */
	private static function registerLeafRegistry(IRegistrationContext $context): void {
		$context->registerService(
			LeafRegistry::class,
			static fn (ContainerInterface $container) => new LeafRegistry(
				eventDispatcher: $container->get(\OCP\EventDispatcher\IEventDispatcher::class),
				integrationRegistry: $container->get(IntegrationRegistry::class),
				appManager: $container->get('OCP\App\IAppManager'),
				logger: $container->get('Psr\Log\LoggerInterface')
			)
		);
	}//end registerLeafRegistry()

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
	 * Register the integration seams that need a factory: the published email-link read, the reply-thread resolve, the credential store and the
	 * source-fetcher registry.
	 *
	 * Each is integration work, so this area binds it rather than Core's
	 * ServiceRegistrar, which only names Core classes.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/credential-broker/spec.md#requirement-credential-store-backend-resolution
	 */
	private static function registerSeams(IRegistrationContext $context): void {
		self::registerMailSeams(context: $context);
		self::registerCredentialStore(context: $context);

		// The data-sync source-fetcher registry; every fetcher, the built-in
		// REST/OpenRegister one included, arrives through
		// RegisterSourceFetchersEvent on first use.
		$context->registerService(SourceFetcherRegistry::class, self::buildSourceFetcherRegistry(...));

		// The flow link service, built with its platform bundle.
		$context->registerService(FlowLinkService::class, self::buildFlowLinkService(...));
	}//end registerSeams()

	/**
	 * Register the mail seams: the published email-link read and the reply-thread resolve.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 */
	private static function registerMailSeams(IRegistrationContext $context): void {
		// The published read of an object's linked emails, for consuming apps.
		$context->registerService(EmailLinkReaderInterface::class, static fn (ContainerInterface $c) => $c->get(EmailLinkService::class));

		// The granted resolve of a reply's headers (ADR-099), for a mail intake.
		$context->registerService(ReplyThreadResolutionInterface::class, static fn (ContainerInterface $c) => $c->get(ReplyThreadService::class));
	}//end registerMailSeams()

	/**
	 * Register the credential store, chosen by the CredentialStoreResolver.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/credential-broker/spec.md#requirement-credential-store-backend-resolution
	 */
	private static function registerCredentialStore(IRegistrationContext $context): void {
		// Credential broker (credential-broker-service + credential-doriath-leaf):
		// bind the CredentialStore abstraction through the CredentialStoreResolver
		// (design D-A) — the Doriath application-vault leaf when the doriath app is
		// eligible (enabled + service classes + application-scoped seam methods +
		// OR self-registration), else the NC encrypted per-user vault leaf. The
		// broker and controller keep depending only on the CredentialStore
		// interface; this factory is the ONLY place the selection happens.
		$context->registerService(
			CredentialStore::class,
			static function (ContainerInterface $c) {
				return $c->get(CredentialStoreResolver::class)->resolve();
			}
		);
	}//end registerCredentialStore()

	/**
	 * Build the FlowLinkService with its platform bundle.
	 *
	 * @param ContainerInterface $container The container.
	 *
	 * @return FlowLinkService
	 *
	 * @spec openspec/specs/integration-flow/spec.md
	 */
	private static function buildFlowLinkService(ContainerInterface $container): FlowLinkService {
		return new FlowLinkService(
			platform: new FlowLinkPlatform(
				flowLinkMapper: $container->get(\OCA\OpenRegister\Db\FlowLinkMapperInterface::class),
				db: $container->get(\OCP\IDBConnection::class),
				appManager: $container->get(\OCP\App\IAppManager::class)
			),
			userSession: $container->get(\OCP\IUserSession::class),
			groupManager: $container->get(\OCP\IGroupManager::class),
			logger: $container->get(\Psr\Log\LoggerInterface::class)
		);
	}//end buildFlowLinkService()

	/**
	 * Build the SourceFetcherRegistry service.
	 *
	 * @param ContainerInterface $container The container.
	 *
	 * @return SourceFetcherRegistry
	 */
	private static function buildSourceFetcherRegistry(ContainerInterface $container): SourceFetcherRegistry {
		// Every fetcher, OpenRegister's own included, arrives through
		// RegisterSourceFetchersEvent on first use.
		return new SourceFetcherRegistry(
			fetchers: [],
			dispatcher: $container->get(\OCP\EventDispatcher\IEventDispatcher::class),
			logger: $container->get(\Psr\Log\LoggerInterface::class)
		);
	}//end buildSourceFetcherRegistry()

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
		$integrationRegistry = self::sharedRegistry(server: $server);
		$integrationRegistry?->setBuiltinLoader(
			static function () use ($server, $integrationRegistry): void {
				self::addBuiltinProviders(server: $server, registry: $integrationRegistry);
			}
		);
	}//end boot()

	/**
	 * The shared IntegrationRegistry, or null when its binding is not available.
	 *
	 * Null is not logged: the service would log its own warning at use-time anyway.
	 *
	 * @param mixed $server Server container.
	 *
	 * @return IntegrationRegistry|null
	 */
	private static function sharedRegistry($server): ?IntegrationRegistry {
		try {
			return $server->get(IntegrationRegistry::class);
		} catch (\Throwable $e) {
			return null;
		}
	}//end sharedRegistry()

	/**
	 * Resolve a logger up-front so a mis-wired factory closure or an absent
	 * wrapped service is visible in the logs instead of a silently-missing tab.
	 * Guarded so a logger-less build still boots.
	 *
	 * @param mixed $server Server container.
	 *
	 * @return \Psr\Log\LoggerInterface|null
	 */
	private static function bootLogger($server): ?\Psr\Log\LoggerInterface {
		try {
			return $server->get(\Psr\Log\LoggerInterface::class);
		} catch (\Throwable $e) {
			return null;
		}
	}//end bootLogger()

	/**
	 * Resolve every built-in provider and add it to the registry.
	 *
	 * Provider construction can fail if a wrapped service is missing on this
	 * NC build, or if the DI factory closure was not updated for a Tier-2
	 * constructor arg. One absent provider does not take the app down — its
	 * tab simply won't render — but it is logged so the cause is diagnosable.
	 *
	 * @param mixed               $server   Server container.
	 * @param IntegrationRegistry $registry The shared registry.
	 *
	 * @return void
	 */
	private static function addBuiltinProviders($server, IntegrationRegistry $registry): void {
		$logger = self::bootLogger(server: $server);
		foreach (self::BUILTIN_PROVIDERS as $providerClass) {
			try {
				$registry->addProvider($server->get($providerClass));
			} catch (\Throwable $e) {
				$logger?->warning(
					'OpenRegister: integration provider failed to construct and was dropped from the registry: {provider} — {message}',
					['provider' => $providerClass, 'message' => $e->getMessage(), 'exception' => $e]
				);
			}
		}
	}//end addBuiltinProviders()

	/**
	 * Add this component's object-source providers to the shared object-source registry.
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
			$registry = $server->get(ObjectSourceProvidersInterface::class);
		} catch (\Throwable $e) {
			return;
		}

		$registry->addLoader(
			static function (ObjectSourceProvidersInterface $registry) use ($server): void {
				self::addObjectSourceProviders(server: $server, registry: $registry);
			}
		);
	}//end bootObjectSources()

	/**
	 * Resolve this component's object-source providers and add them to the registry; one that cannot be resolved is logged and skipped.
	 *
	 * @param mixed                          $server   Server container.
	 * @param ObjectSourceProvidersInterface $registry The shared object source registry.
	 *
	 * @return void
	 */
	private static function addObjectSourceProviders($server, ObjectSourceProvidersInterface $registry): void {
		foreach (self::OBJECT_SOURCE_PROVIDERS as $providerClass) {
			try {
				$registry->addProvider($server->get($providerClass));
			} catch (\Throwable $e) {
				self::bootLogger(server: $server)?->warning('[ObjectSource] could not register ' . $providerClass . ': ' . $e->getMessage());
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
		// Without a registry binding the leaf catalogue simply stays empty on this build.
		self::sharedRegistry(server: $server)?->setLeafLoader(
			static function () use ($server): void {
				// Reading the catalogue triggers LeafRegistry::ensureLoaded(),
				// which dispatches the event and calls addProvider() for each
				// data-provider leaf.
				$server->get(LeafRegistry::class)->getDescriptors();
			}
		);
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
		try {
			$manager = $server->get(ICloudFederationProviderManager::class);
			$manager->addCloudFederationProvider(
				'openregister',
				'OpenRegister',
				function () use ($server) {
					return $server->get(OpenRegisterCloudFederationProvider::class);
				}
			);
		} catch (\Throwable $e) {
			// Without a logger the failure is dropped: never take the app down over federation.
			self::bootLogger(server: $server)?->warning('[Federation] could not register OCM provider: ' . $e->getMessage());
		}
	}//end bootFederation()
}//end class
