<?php

/**
 * The event listener registrations of OpenRegister.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Listener
 * @package  OCA\OpenRegister\Listener
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Listener;

use OCA\OpenRegister\Kernel\Contracts\Core\SchemaDeclarationChecksInterface;
use OCA\OpenRegister\Event\DraftCreatedEvent;
use OCA\OpenRegister\Event\DraftDeletedEvent;
use OCA\OpenRegister\Event\DraftUpdatedEvent;
use OCA\OpenRegister\Event\ObjectCreatedEvent;
use OCA\OpenRegister\Event\ObjectNoteAddedEvent;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\OpenRegister\Event\ObjectDeletedEvent;
use OCA\OpenRegister\Event\ObjectTransitionedEvent;
use OCA\OpenRegister\Event\ObjectUpdatedEvent;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use OCA\OpenRegister\Event\RegisterDeletedEvent;
use OCA\OpenRegister\Event\RegisterUpdatedEvent;
use OCA\OpenRegister\Event\SchemaDeletedEvent;
use OCA\OpenRegister\Event\SchemaUpdatedEvent;
use OCA\OpenRegister\Kernel\Contracts\Processes\ObjectWriteCacheFollowerInterface;
use OCA\OpenRegister\Kernel\Contracts\Integrations\ContextChatObjectListenerInterface;
use OCA\OpenRegister\Kernel\Contracts\Integrations\HandoffDeclarationChecksListenerInterface;
use OCA\OpenRegister\Kernel\Contracts\Integrations\McpDeclarationChecksListenerInterface;
use OCA\OpenRegister\Kernel\Contracts\Processes\ObjectWritePushInterface;
use OCA\OpenRegister\Listener\Registrar\ComplianceListenerRegistrar;
use OCA\OpenRegister\Listener\Registrar\IntegrationsListenerRegistrar;
use OCA\OpenRegister\Notifications\Listener\Registrar\NotificationsListenerRegistrar;
use OCA\OpenRegister\Search\Listener\Registrar\SearchListenerRegistrar;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use OCA\OpenRegister\Kernel\Compat\DirectServiceAliases;

/**
 * Subscribes every OpenRegister listener to its events.
 *
 * Application::register() calls register() once. The registrations run in a
 * fixed order, and the order is part of the behaviour: listeners on the same
 * event run in the order they were registered.
 *
 * An event that only one component listens to is registered by that
 * component's registrar in Registrar\. An event with listeners from more than
 * one component stays here, in one ordered list. ListenerOrderTest pins the
 * order of every event.
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects) A registrar names every listener
 *   and every event it subscribes to; that coupling is what it is for.
 */
final class ListenerRegistrar {

	/**
	 * The interfaces callers outside the component type against, bound to their class.
	 *
	 * @var array<class-string, class-string>
	 */
	public const BINDINGS = [
		DecisionTableValidationListenerInterface::class => DecisionTableValidationListener::class,
		SchemaFlowImportListenerInterface::class => SchemaFlowImportListener::class,
	];

	/**
	 * Register all event listeners for the application, in order.
	 *
	 * @param IRegistrationContext $context The registration context
	 *
	 * @return void
	 *
	 * @spec openspec/archive/retrofit-b2b-crossrefs-2026-04-28/tasks.md
	 */
	public static function register(IRegistrationContext $context): void {
		self::registerBindings(context: $context);
		self::registerComponentListeners(context: $context);
		self::registerFileAndPlatformListeners(context: $context);
		(new FlowTaskListenerRegistrar())->flowsTasksAndPublish(context: $context);
		(new SaveRuleListenerRegistrar())->saveRules(context: $context);
		self::registerSideEffectListeners(context: $context);
		self::registerDeliveryListeners(context: $context);
		self::registerAuditListeners(context: $context);
		self::registerAutomationRecordListeners(context: $context);
		self::registerDraftListeners(context: $context);
	}//end register()

	/**
	 * The listeners that put administrator changes on the audit trail.
	 *
	 * Registered after every other listener on the schema events, so the entry
	 * is written once their work is done; only the draft listeners follow.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/enhanced-audit-trail/spec.md#requirement-changes-to-authorisation-rules-api-tokens-and-record-types-are-on-the-audit-trail
	 */
	private static function registerAuditListeners(IRegistrationContext $context): void {
		ComplianceListenerRegistrar::authorizationAudit(context: $context);
	}//end registerAuditListeners()

	/**
	 * Let each component registrar subscribe its own listeners, in component order.
	 *
	 * @param IRegistrationContext $context The registration context
	 *
	 * @return void
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) The component registrars are static, like this one; there is no instance to inject at registration time.
	 */
	private static function registerComponentListeners(IRegistrationContext $context): void {
		Registrar\AccessListenerRegistrar::register(context: $context);
		Registrar\FlowsListenerRegistrar::register(context: $context);
		\OCA\OpenRegister\Mcp\Listener\Registrar\McpListenerRegistrar::register(context: $context);
		NotificationsListenerRegistrar::register(context: $context);
		Registrar\WorkListenerRegistrar::register(context: $context);
		self::registerSchemaDeclarationChecks(context: $context);
	}//end registerComponentListeners()

	/**
	 * The listeners that contribute checks to the schema save.
	 *
	 * Processes, Compliance, Integrations (hand-off and MCP), Notifications and Search (widgets) each add their checks, so the event stays here.
	 * It is a positioned collection: every check names its slot of
	 * SchemaDeclarationOrder and the mapper runs them in slot order, whatever
	 * order the listeners run in.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/runtime-schema-api/spec.md
	 */
	private static function registerSchemaDeclarationChecks(IRegistrationContext $context): void {
		$context->registerEventListener(SchemaDeclarationChecksInterface::class, SchemaDeclarationChecksListener::class);
		ComplianceListenerRegistrar::declarationChecks(context: $context);
		$context->registerEventListener(SchemaDeclarationChecksInterface::class, HandoffDeclarationChecksListenerInterface::class);
		NotificationsListenerRegistrar::declarationCheck(context: $context, checksEvent: SchemaDeclarationChecksInterface::class);
		$context->registerEventListener(SchemaDeclarationChecksInterface::class, McpDeclarationChecksListenerInterface::class);
		SearchListenerRegistrar::declarationChecks(context: $context);
		CoreListenerRegistrar::teamResources(context: $context);
	}//end registerSchemaDeclarationChecks()

	/**
	 * Alias each interface in BINDINGS to its class.
	 *
	 * @param IRegistrationContext $context The registration context
	 *
	 * @return void
	 *
	 * @spec exclude Container wiring; no behaviour of its own.
	 */
	private static function registerBindings(IRegistrationContext $context): void {
		(new DirectServiceAliases())->aliasAll(context: $context, bindings: self::BINDINGS);
	}//end registerBindings()

	/**
	 * Hook the platform: file changes and writes, sign-in, discovery events, OCM and Context Chat.
	 *
	 * @param IRegistrationContext $context The registration context
	 *
	 * @return void
	 */
	private static function registerFileAndPlatformListeners(IRegistrationContext $context): void {
		// The organisation tree guard. A party's parent is checked on the SAVE,
		// not in whatever wrote the object: a check that lives in one caller is
		// a check the next caller does not have, and a written cycle reaches
		// every later reader as a parent chain with no end.
		$context->registerEventListener(ObjectCreatingEvent::class, PartyTreeGuardListener::class);
		$context->registerEventListener(ObjectUpdatingEvent::class, PartyTreeGuardListener::class);
	}//end registerFileAndPlatformListeners()


	/**
	 * What follows a write: reported content, notifications, cache eviction, projections, handoffs and pruning.
	 *
	 * @param IRegistrationContext $context The registration context
	 *
	 * @return void
	 */
	private static function registerSideEffectListeners(IRegistrationContext $context): void {
		self::registerContentAndNotificationListeners(context: $context);
		self::registerCacheEvictionListeners(context: $context);
		self::registerProjectionAndHandoffListeners(context: $context);
		self::registerPruneAndFollowListeners(context: $context);
	}//end registerSideEffectListeners()

	/**
	 * Reported content removal, Context Chat submission, annotation and system entity notifications.
	 *
	 * @param IRegistrationContext $context The registration context
	 *
	 * @return void
	 */
	private static function registerContentAndNotificationListeners(IRegistrationContext $context): void {
		// Reported content: a removal is noted on every report filed against the
		// content, and the removal record names the copies taken at filing time.
		// Fail-soft: never blocks the removal it observes.
		ComplianceListenerRegistrar::contentReportRemoval(context: $context);

		// Context Chat submission listener (Integrations) — submits/removes object
		// content to OCP\ContextChat on create/update/delete for schemas opted in via
		// x-openregister-contextchat. Fail-soft: never aborts the write it
		// observes; safe no-op when `context_chat` is not installed.
		$context->registerEventListener(ObjectCreatedEvent::class, ContextChatObjectListenerInterface::class);
		$context->registerEventListener(ObjectUpdatedEvent::class, ContextChatObjectListenerInterface::class);
		$context->registerEventListener(ObjectDeletedEvent::class, ContextChatObjectListenerInterface::class);

		// Notifications annotation listener — fires INotificationManager
		// notifications declared on the schema's x-openregister-notifications.
		$context->registerEventListener(ObjectCreatedEvent::class, AnnotationNotificationListener::class);
		$context->registerEventListener(ObjectUpdatedEvent::class, AnnotationNotificationListener::class);
		$context->registerEventListener(ObjectTransitionedEvent::class, AnnotationNotificationListener::class);
		$context->registerEventListener(ObjectNoteAddedEvent::class, AnnotationNotificationListener::class);
		$context->registerEventListener(ObjectDeletedEvent::class, AnnotationNotificationListener::class);

		// Object-lifecycle flow triggers have ONE listener: FlowTriggerListener,
		// registered above with the other flow triggers. EventCatalogListener
		// used to be registered here for the SAME seven events, each handler
		// calling FlowTriggerService::fire() — every object event reached the
		// trigger service twice. The double-fire was invisible only because both
		// listeners fired the object's numeric register/schema ids against an
		// index that holds slugs, so neither ever matched; the moment the
		// vocabulary was fixed, two registrations would have queued every
		// matched flow twice per event. FlowTriggerListener is the one kept
		// because it is the superset: it attributes the acting user to the run
		// and carries the transition's action/from/to as context, both of which
		// EventCatalogListener dropped.

		// System-entity notification bridge (Notifications registers it in this slot).
		NotificationsListenerRegistrar::systemEntities(context: $context);

		// A register's share into Files follows its filesShare switch at once (#4473).
		CoreListenerRegistrar::slot(context: $context, slot: 'registerFilesShare');
	}//end registerContentAndNotificationListeners()

	/**
	 * Authorization, aggregation and facet cache eviction, and the state history projection.
	 *
	 * @param IRegistrationContext $context The registration context
	 *
	 * @return void
	 */
	private static function registerCacheEvictionListeners(IRegistrationContext $context): void {
		self::registerAuthorizationCacheEviction(context: $context);

		// Aggregation cache eviction on every object write.
		$context->registerEventListener(ObjectCreatedEvent::class, AggregationCacheInvalidationListener::class);
		$context->registerEventListener(ObjectUpdatedEvent::class, AggregationCacheInvalidationListener::class);
		$context->registerEventListener(ObjectDeletedEvent::class, AggregationCacheInvalidationListener::class);

		// The redaction policy index follows its termRule, detectionPattern and redactionProfile objects
		// (Configuration binds the contract to RedactionPolicyCacheListener).
		$context->registerEventListener(ObjectCreatedEvent::class, ObjectWriteCacheFollowerInterface::class);
		$context->registerEventListener(ObjectUpdatedEvent::class, ObjectWriteCacheFollowerInterface::class);
		$context->registerEventListener(ObjectDeletedEvent::class, ObjectWriteCacheFollowerInterface::class);

		// Facet freshness on every object write: bumps the counter for the written
		// object's (register, schema) scope so the next facet read cannot serve a
		// bucket list computed before the write (openregister#3560).
		CoreListenerRegistrar::slot(context: $context, slot: 'facetCache');
		CoreListenerRegistrar::slot(context: $context, slot: 'searchIndex');

		// A transition becomes an interval a history filter can join. The
		// listener never fails the move: the projection is derived and
		// rebuildable, the transition is not.
		CoreListenerRegistrar::slot(context: $context, slot: 'stateHistory');

		// The semantic provider list the integrations capability advertises follows schemas, registers and apps.
		CoreListenerRegistrar::semanticProviders(context: $context);
	}//end registerCacheEvictionListeners()

	/**
	 * Authorization cache eviction when a schema or register is rewritten or deleted.
	 *
	 * @param IRegistrationContext $context The registration context
	 *
	 * @return void
	 */
	private static function registerAuthorizationCacheEviction(IRegistrationContext $context): void {
		// Authorization cache eviction when the POLICY behind a memoised verdict
		// is rewritten. PermissionHandlerInterface::clearInheritFromPublicCache() has
		// always documented that "any path that mutates authorization and then
		// re-reads it within the same request must bust this cache"; until this
		// registration, nothing in production called it or its sibling
		// clearPermissionCache(), so the invariant was stated and unenforced —
		// in the repo every other app inherits its RBAC from.
		$context->registerEventListener(SchemaUpdatedEvent::class, AuthorizationCacheInvalidationListener::class);
		$context->registerEventListener(SchemaDeletedEvent::class, AuthorizationCacheInvalidationListener::class);
		$context->registerEventListener(RegisterUpdatedEvent::class, AuthorizationCacheInvalidationListener::class);
		$context->registerEventListener(RegisterDeletedEvent::class, AuthorizationCacheInvalidationListener::class);
	}//end registerAuthorizationCacheEviction()

	/**
	 * Translation projections, notification annotations, handoffs and archival nomination.
	 *
	 * @param IRegistrationContext $context The registration context
	 *
	 * @return void
	 */
	private static function registerProjectionAndHandoffListeners(IRegistrationContext $context): void {
		// Translation sidecar projection — keeps oc_openregister_translations in sync with JSONB property data.
		$context->registerEventListener(ObjectCreatedEvent::class, TranslationProjectionListener::class);
		$context->registerEventListener(ObjectUpdatedEvent::class, TranslationProjectionListener::class);
		$context->registerEventListener(ObjectDeletedEvent::class, TranslationProjectionListener::class);
		$context->registerEventListener(ObjectTransitionedEvent::class, TranslationProjectionListener::class);
		$context->registerEventListener(ObjectTransitionedEvent::class, AggregationCacheInvalidationListener::class);

		// Webhook auto-create installer for x-openregister-notifications with webhook.persistent: true.
		NotificationsListenerRegistrar::annotationInstall(context: $context);

		// Semantic-object handoff engine (ADR-051):
		// - lifecycle-triggered handoffs run off ObjectTransitionedEvent (real actors only);
		// - queue-mode drain triggers: schema save + app enable (a provider may
		// have appeared); the fallback HandoffQueueDrainJob catches the rest.
		$context->registerEventListener(ObjectTransitionedEvent::class, HandoffLifecycleListener::class);

		// Nomination at closure: a record reaching a state its schema declares
		// final gets its archiefnominatie and archiefactiedatum derived and
		// written, with the rule that produced each.
		ComplianceListenerRegistrar::archivalNomination(context: $context);

		// A state that declares `freezesObject: true` freezes the object on entry,
		// so a closed phase's data stops changing without anybody clicking Freeze.
		$context->registerEventListener(ObjectTransitionedEvent::class, StateEntryFreezeListener::class);
		// Queue-mode handoff drain on schema save and app enable (Integrations registers it in this slot).
		IntegrationsListenerRegistrar::handoffQueueDrain(context: $context);
	}//end registerProjectionAndHandoffListeners()

	/**
	 * Dedupe, watcher and read-state pruning, assignee follow and aggregation thresholds.
	 *
	 * @param IRegistrationContext $context The registration context
	 *
	 * @return void
	 */
	private static function registerPruneAndFollowListeners(IRegistrationContext $context): void {
		// Scheduled-notification per-object dedup pruning (Notifications registers it in this slot).
		NotificationsListenerRegistrar::dedupe(context: $context);

		// Watcher pruning (`object-watchers`): a deleted object must not leave
		// its audience behind, or a re-created uuid inherits followers who
		// never chose to follow it.
		$context->registerEventListener(ObjectDeletedEvent::class, WatcherPruneListener::class);

		// Assignment follows (`merge-follow-and-favourites`): the user a save
		// puts in a schema's `x-openregister-role: assignee` property follows
		// the object with notifications on.
		$context->registerEventListener(ObjectCreatedEvent::class, AssigneeFollowListener::class);
		$context->registerEventListener(ObjectUpdatedEvent::class, AssigneeFollowListener::class);

		// Read state (`object-read-state`). A substantive change puts the object
		// back to unread for every reader but its author; a deletion takes the
		// read states with it and archives the notices that pointed at it, which
		// would otherwise sit unread for ever pointing at nothing.
		$context->registerEventListener(ObjectUpdatedEvent::class, ReadStateInvalidationListener::class);
		$context->registerEventListener(ObjectDeletedEvent::class, ReadStatePruneListener::class);
		// Its content-search chunks go with it, so a search never finds the text of a deleted object.
		$context->registerEventListener(ObjectDeletedEvent::class, ObjectChunksPruneListener::class);

		// Threshold trigger evaluator: re-runs aggregations on writes and dispatches when thresholds are crossed.
		SearchListenerRegistrar::thresholds(context: $context);

		// Geo-fences: a new object fires one event per geo-fence of its schema it lands in.
		SearchListenerRegistrar::geoFences(context: $context);
	}//end registerPruneAndFollowListeners()

	/**
	 * Delivery to the outside: webhooks, GraphQL, push, front-end scripts, comments and activity.
	 *
	 * @param IRegistrationContext $context The registration context
	 *
	 * @return void
	 */
	private static function registerDeliveryListeners(IRegistrationContext $context): void {
		self::registerWebhookAndGraphQlListeners(context: $context);
		self::registerPushAndCleanupListeners(context: $context);
		self::registerActivityListeners(context: $context);
	}//end registerDeliveryListeners()

	/**
	 * Webhook delivery on object, register and schema changes, and GraphQL subscriptions.
	 *
	 * @param IRegistrationContext $context The registration context
	 *
	 * @return void
	 */
	private static function registerWebhookAndGraphQlListeners(IRegistrationContext $context): void {
		// Webhook delivery on object, register and schema changes (Integrations registers it in this slot).
		IntegrationsListenerRegistrar::webhookDelivery(context: $context);

		// A brokered credential's stored secret goes with its object, by any delete route.
		IntegrationsListenerRegistrar::credentialSecretPurge(context: $context);

		// GraphQL subscription event listeners.
		NotificationsListenerRegistrar::graphQlSubscriptions(context: $context);
	}//end registerWebhookAndGraphQlListeners()

	/**
	 * Push notifications and the object cleanup on delete.
	 *
	 * @param IRegistrationContext $context The registration context
	 *
	 * @return void
	 */
	private static function registerPushAndCleanupListeners(IRegistrationContext $context): void {
		// Notify_push real-time push listeners (soft-fail when notify_push not installed;
		// Platform binds the contract to NotifyPushListener).
		$context->registerEventListener(ObjectCreatedEvent::class, ObjectWritePushInterface::class);
		$context->registerEventListener(ObjectUpdatedEvent::class, ObjectWritePushInterface::class);
		$context->registerEventListener(ObjectDeletedEvent::class, ObjectWritePushInterface::class);

		// ObjectCleanupListener cleans up notes and tasks when an object is deleted.
		CoreListenerRegistrar::slot(context: $context, slot: 'objectCleanup');
	}//end registerPushAndCleanupListeners()

	/**
	 * The activity stream on object, register and schema changes.
	 *
	 * @param IRegistrationContext $context The registration context
	 *
	 * @return void
	 */
	private static function registerActivityListeners(IRegistrationContext $context): void {
		// ActivityEventListener publishes Nextcloud Activity events for entity lifecycle.
		NotificationsListenerRegistrar::activity(context: $context);
	}//end registerActivityListeners()

	/**
	 * Register the listeners that must see a draft (decision 227).
	 *
	 * A draft's saves and its delete dispatch DraftCreatedEvent,
	 * DraftUpdatedEvent and DraftDeletedEvent instead of the object events
	 * (ObjectEventGate), so nothing that reacts to a new object sees a
	 * half-typed one. The listeners here are the exception, and each is here
	 * because it keeps the stored draft itself right: what its owner's lists
	 * and counts show, the sidecar of its own values, and what must go when
	 * it goes. None of them tells anybody anything.
	 *
	 * 🔴 THIS IS THE ONLY PLACE A LISTENER MAY BE REGISTERED ON A DRAFT EVENT,
	 * and the list is closed: ObjectEventRuleTest compares it with the list
	 * in the spec and fails on any other. A new listener on object creation
	 * belongs on ObjectCreatedEvent, where it never sees a draft.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/object-events/spec.md#requirement-a-draft-must-have-events-of-its-own-on-a-separate-path
	 */
	private static function registerDraftListeners(IRegistrationContext $context): void {
		$saved = [DraftCreatedEvent::class, DraftUpdatedEvent::class];
		$removed = DraftDeletedEvent::class;

		// The owner sees their own draft in lists, counts and facets, so those caches follow it.
		// The translation sidecar holds the draft's own values per language.
		foreach ([...$saved, $removed] as $event) {
			$context->registerEventListener($event, AggregationCacheInvalidationListener::class);
			CoreListenerRegistrar::draftFacetCache(context: $context, draftEvent: $event);
			$context->registerEventListener($event, TranslationProjectionListener::class);
		}

		// What hangs on a draft goes with it: notes, tasks and links, watchers, read state, notification keys.
		CoreListenerRegistrar::draftCleanup(context: $context, draftEvent: $removed);
		$context->registerEventListener($removed, WatcherPruneListener::class);
		$context->registerEventListener($removed, ReadStatePruneListener::class);
		NotificationsListenerRegistrar::draftDedupe(context: $context, draftRemoved: $removed);
		// What its saves wrote in the audit trail loses its values (openregister#4708).
		ComplianceListenerRegistrar::draftTrailRedaction(context: $context, draftRemoved: $removed);
	}//end registerDraftListeners()

	/**
	 * Automation run records: a transition's action outcomes are held on the
	 * pre-save event and written once its save has resolved. Registered after
	 * every other object listener (only the draft listeners follow), so every
	 * listener before it keeps its place.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md#requirement-every-lifecycle-action-reached-leaves-an-outcome-record
	 */
	private static function registerAutomationRecordListeners(IRegistrationContext $context): void {
		$context->registerEventListener(ObjectUpdatedEvent::class, LifecycleActionRecordListener::class);

		// A plain save that moved the object along a declared transition
		// announces it as ObjectTransitionedEvent, as the engine does for its
		// own moves (which this listener skips, so they fire once). After the
		// action records, so a post-move listener reads them written.
		$context->registerEventListener(ObjectUpdatedEvent::class, LifecycleMoveAnnounceListener::class);
	}//end registerAutomationRecordListeners()
}//end class
