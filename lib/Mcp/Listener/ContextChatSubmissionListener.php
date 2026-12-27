<?php

/**
 * OpenRegister ContextChatSubmissionListener
 *
 * Submits (and removes) register object content to Nextcloud's Context Chat
 * (`OCP\ContextChat`) RAG pipeline on the existing object lifecycle events —
 * the same events `ObjectMetricsListener` already consumes — so no hot-path
 * service needs modification. Content is only ever submitted for objects on
 * a schema that opted in via `x-openregister-contextchat` AND that satisfy
 * a publication predicate.
 *
 * Publication predicate note: the design this listener implements was
 * written against OpenRegister's now-removed `@self.published` /
 * `@self.depublished` object metadata columns (see
 * `openspec/specs/deprecate-published-metadata/spec.md` — those columns
 * were dropped and replaced fleet-wide by RBAC `$now`-based authorization
 * rules). This listener therefore implements the living equivalent: an
 * object is treated as "published" when the `public` group would be granted
 * `read` under the schema's currently-resolved authorization — the exact
 * mechanism the deprecation spec's own migration guide documents for
 * expressing a publication window (`{"read": [{"group": "public", "match":
 * {"field": {"$lte": "$now"}}}]}`). This preserves the design's intent
 * ("never submit content a given searcher would not otherwise be allowed to
 * see") using the mechanism that actually exists in the codebase today.
 *
 * Recording is fail-soft by construction: every public entry point catches
 * `Throwable` and only logs, so a Context Chat / `ContentManager` failure
 * can never abort the object write that triggered it.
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
 *
 * @template-implements IEventListener<ObjectCreatedEvent|ObjectUpdatedEvent|ObjectDeletedEvent>
 *
 * @spec openspec/specs/context-chat-provider/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Mcp\Listener;

use OCA\OpenRegister\ContextChat\Listener\ContextChatSubmissionListenerInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\Integrations\ContextChatObjectListenerInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectAccessInterface;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Submit/remove object content on the object lifecycle events.
 *
 * @spec openspec/specs/context-chat-provider/spec.md
 */
class ContextChatSubmissionListener implements IEventListener, ContextChatSubmissionListenerInterface, ContextChatObjectListenerInterface {

	/**
	 * Submits and removes the Context Chat content items; resolves Context Chat lazily.
	 *
	 * @var ContextChatContentWriter
	 */
	private readonly ContextChatContentWriter $content;

	/**
	 * Schema lookup mapper.
	 *
	 * @var SchemaMapperInterface
	 */
	private readonly SchemaMapperInterface $schemaMapper;

	/**
	 * Resolves who may read a publicly readable object.
	 *
	 * @var ContextChatAudience
	 */
	private readonly ContextChatAudience $audience;

	/**
	 * PSR logger.
	 *
	 * @var LoggerInterface
	 */
	private readonly LoggerInterface $logger;

	/**
	 * Reads the object an event carries and defers the work when deferral is on.
	 *
	 * @var ContextChatEvents
	 */
	private readonly ContextChatEvents $events;

	/**
	 * Wire collaborators.
	 *
	 * ⚠️ `IContentManager` is resolved LAZILY, in {@see ContextChatContentWriter::contentManager()}.
	 * The docblock this replaces claimed it is "always resolvable via DI"; it
	 * is not, and the difference is instance-wide.
	 *
	 * `OCP\ContextChat` is core API only from **Nextcloud 32**. It is absent
	 * from `stable31` and `stable32`, and this app's `info.xml` declares
	 * `min-version="28"`. A constructor typehint on a class that does not
	 * exist is fatal the moment the container resolves this listener —
	 * `SimpleContainer::resolve()` calls `new ReflectionClass()` on each
	 * parameter type, which is the load.
	 *
	 * That matters far more here than it would in a command, because this
	 * listener is registered for ObjectCreatedEvent, ObjectUpdatedEvent and
	 * ObjectDeletedEvent — it is resolved on EVERY object write. On NC 28-32
	 * the old signature made every create, update and delete throw
	 * `ReflectionException: Class "OCP\ContextChat\IContentManager" does not
	 * exist`, from a feature the instance is not even using.
	 *
	 * Reproduced under a probe that maps OCP\ContextChat\* to nothing, exactly
	 * as those servers do; see the fleet note in ContextChatReindexCommand.
	 *
	 * @param ContextChatSubmissionServices $services          Container, schema lookup, user manager and logger.
	 * @param ObjectAccessInterface         $permissionHandler RBAC evaluator (Core's object-access port), used for the publication predicate + audience.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/context-chat-provider/spec.md
	 */
	public function __construct(
		ContextChatSubmissionServices $services,
		ObjectAccessInterface $permissionHandler,
	) {
		$this->content = new ContextChatContentWriter(container: $services->container, logger: $services->logger);
		$this->schemaMapper = $services->schemaMapper;
		$this->logger = $services->logger;
		$this->events = new ContextChatEvents(deferral: $services->deferral);
		$this->audience = new ContextChatAudience(
			permissionHandler: $permissionHandler,
			userManager: $services->userManager,
			logger: $services->logger
		);
	}//end __construct()

	/**
	 * Route an inbound object lifecycle event to submit or remove.
	 *
	 * @param Event $event Inbound dispatcher event.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/context-chat-provider/spec.md
	 */
	#[\Override]
	public function handle(Event $event): void {
		try {
			if ($this->events->defers() === true) {
				$this->deferEvent(event: $event);
				return;
			}

			$this->processNow(event: $event);
		} catch (Throwable $e) {
			// Context Chat submission must never break the write it observes.
			$this->logEventFailure(event: $event, error: $e);
		}//end try
	}//end handle()

	/**
	 * Log a lifecycle event that could not be processed, without rethrowing.
	 *
	 * @param Event     $event The event that failed.
	 * @param Throwable $error What went wrong.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/context-chat-provider/spec.md
	 */
	private function logEventFailure(Event $event, Throwable $error): void {
		$this->logger->warning(
			message: '[ContextChatSubmissionListener] Failed to process object lifecycle event',
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'event' => get_class($event),
				'error' => $error->getMessage(),
			]
		);
	}//end logEventFailure()

	/**
	 * Defer an object lifecycle event to a ContextChatSubmissionJob.
	 *
	 * Only an object on an opted-in schema is enqueued, so a write that Context
	 * Chat ignores adds no job. The entry carries the uuid and the schema id:
	 * the job reads the object as it is then, submits it when it still exists
	 * and removes its content when it is gone. Entries coalesce on the uuid, so
	 * a create and an update in one request become one job entry.
	 *
	 * @param Event $event Inbound dispatcher event.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/event-driven-architecture/spec.md#requirement-post-event-object-listeners-must-defer-heavy-work-through-the-existing-deferral-contract
	 */
	private function deferEvent(Event $event): void {
		$object = $this->events->objectOf(event: $event);
		if ($object === null) {
			return;
		}

		$uuid = (string)($object->getUuid() ?? '');
		if ($uuid === '' || $this->optedInSchema(object: $object, schema: null) === null) {
			return;
		}

		$this->events->defer(uuid: $uuid, schemaId: (string)$object->getSchema());
	}//end deferEvent()

	/**
	 * Submit or remove the object of a lifecycle event right away.
	 *
	 * A delete removes the object's content; a create or update submits the
	 * object when it is eligible. Any other event is ignored.
	 *
	 * @param Event $event Inbound dispatcher event.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/context-chat-provider/spec.md
	 */
	private function processNow(Event $event): void {
		$object = $this->events->objectOf(event: $event);
		if ($object === null) {
			return;
		}

		if ($this->events->isDeletion(event: $event) === true) {
			$this->remove(object: $object);
			return;
		}

		$this->submitIfEligible(object: $object);
	}//end processNow()

	/**
	 * Submit an object's content when its schema is opted in AND it
	 * satisfies the publication predicate. When the schema is opted in but
	 * the object does NOT satisfy the predicate (e.g. a depublished update),
	 * any previously-submitted content is removed instead of resubmitted.
	 *
	 * @param ObjectEntity $object The affected object (new state, for updates).
	 * @param Schema|null $schema Optional pre-resolved schema (avoids a repeat lookup during a batch walk).
	 *
	 * @return bool True when content was actually submitted.
	 *
	 * @spec openspec/specs/context-chat-provider/spec.md#requirement-only-opted-in-published-objects-are-submitted-to-context-chat
	 * @spec openspec/specs/context-chat-provider/spec.md#requirement-only-opted-in-published-objects-are-submitted-to-context-chat
	 */
	#[\Override]
	public function submitIfEligible(ObjectEntity $object, ?Schema $schema = null): bool {
		$schema = $this->optedInSchema(object: $object, schema: $schema);
		if ($schema === null) {
			return false;
		}

		return $this->submitToAudience(object: $object, schema: $schema);
	}//end submitIfEligible()

	/**
	 * Submit an opted-in object to its public-read audience, or remove its content
	 * when it is not publicly readable.
	 *
	 * @param ObjectEntity $object The object.
	 * @param Schema       $schema Its opted-in schema.
	 *
	 * @return bool True when content was actually submitted.
	 *
	 * @spec openspec/specs/context-chat-provider/spec.md#requirement-only-opted-in-published-objects-are-submitted-to-context-chat
	 */
	private function submitToAudience(ObjectEntity $object, Schema $schema): bool {
		$audience = $this->audience->publicReaders(object: $object, schema: $schema);
		if ($audience === null) {
			// Not publicly readable: remove any previously-submitted content
			// rather than resubmitting a now-depublished object.
			$this->content->remove(object: $object);
			return false;
		}

		$this->content->submit(
			candidate: new ContextChatCandidate(object: $object, schema: $schema),
			audience: $audience
		);
		return true;
	}//end submitToAudience()

	/**
	 * Remove an object's content from Context Chat, provided its schema is
	 * (or was) opted in. Runs regardless of the object's published state at
	 * delete time.
	 *
	 * @param ObjectEntity $object The deleted object.
	 * @param Schema|null $schema Optional pre-resolved schema.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/context-chat-provider/spec.md#requirement-only-opted-in-published-objects-are-submitted-to-context-chat
	 */
	#[\Override]
	public function remove(ObjectEntity $object, ?Schema $schema = null): void {
		if ($this->optedInSchema(object: $object, schema: $schema) === null) {
			return;
		}

		$this->content->remove(object: $object);
	}//end remove()

	/**
	 * The object's schema when it opted in to Context Chat indexing.
	 *
	 * @param ObjectEntity $object The object.
	 * @param Schema|null  $schema A pre-resolved schema, or null to resolve it from the object.
	 *
	 * @return Schema|null The opted-in schema, or null when unresolvable or not opted in.
	 *
	 * @spec openspec/specs/context-chat-provider/spec.md#requirement-only-opted-in-published-objects-are-submitted-to-context-chat
	 */
	private function optedInSchema(ObjectEntity $object, ?Schema $schema): ?Schema {
		$schema = ($schema ?? $this->resolveSchema(object: $object));
		if ($schema === null || $schema->isContextChatIndexingEnabled() === false) {
			return null;
		}

		return $schema;
	}//end optedInSchema()

	/**
	 * Resolve the schema an object belongs to.
	 *
	 * @param ObjectEntity $object The object.
	 *
	 * @return Schema|null The schema, or null when unresolvable.
	 */
	private function resolveSchema(ObjectEntity $object): ?Schema {
		$schemaId = $object->getSchema();
		if ($schemaId === null || $schemaId === '') {
			return null;
		}

		try {
			return $this->schemaMapper->find(id: $schemaId, _rbac: false, _multitenancy: false);
		} catch (Throwable $e) {
			$this->logSchemaMiss(schemaId: $schemaId, error: $e);
			return null;
		}
	}//end resolveSchema()

	/**
	 * Log, at debug level, a schema id that did not resolve.
	 *
	 * @param string     $schemaId The schema id the object names.
	 * @param Throwable  $error    Why the lookup failed.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/context-chat-provider/spec.md
	 */
	private function logSchemaMiss(string $schemaId, Throwable $error): void {
		$this->logger->debug(
			message: '[ContextChatSubmissionListener] Failed to resolve schema for object',
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'schemaId' => $schemaId,
				'error' => $error->getMessage(),
			]
		);
	}//end logSchemaMiss()
}//end class
