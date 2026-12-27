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
use OCA\OpenRegister\Event\ObjectCreatedEvent;
use OCA\OpenRegister\Event\ObjectDeletedEvent;
use OCA\OpenRegister\Event\ObjectUpdatedEvent;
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
	 * Submits and removes the content items.
	 *
	 * @var ContextChatContentWriter
	 */
	private readonly ContextChatContentWriter $writer;

	/**
	 * Decides who may read an object's content.
	 *
	 * @var ContextChatPublicAudience
	 */
	private readonly ContextChatPublicAudience $audience;

	/**
	 * Reads the object out of a lifecycle event.
	 *
	 * @var ContextChatLifecycleEvent
	 */
	private readonly ContextChatLifecycleEvent $events;

	/**
	 * Moves the event work to a ContextChatSubmissionJob when deferral is on.
	 *
	 * @var ContextChatEventDeferral
	 */
	private readonly ContextChatEventDeferral $deferral;

	/**
	 * Schema lookup mapper.
	 *
	 * @var SchemaMapperInterface
	 */
	private readonly SchemaMapperInterface $schemaMapper;

	/**
	 * PSR logger.
	 *
	 * @var LoggerInterface
	 */
	private readonly LoggerInterface $logger;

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
		$this->schemaMapper = $services->schemaMapper;
		$this->logger = $services->logger;
		$this->events = new ContextChatLifecycleEvent();
		$this->deferral = new ContextChatEventDeferral(deferral: $services->deferral);
		$this->writer = new ContextChatContentWriter(container: $services->container, logger: $services->logger);
		$this->audience = new ContextChatPublicAudience(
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
			if ($this->deferral->enabled() === true) {
				$this->deferEvent(event: $event);
				return;
			}

			$this->processNow(event: $event);
		} catch (Throwable $e) {
			// Context Chat submission must never break the write it observes.
			$this->logger->warning(
				message: '[ContextChatSubmissionListener] Failed to process object lifecycle event',
				context: [
					'file' => __FILE__,
					'line' => __LINE__,
					'event' => get_class($event),
					'error' => $e->getMessage(),
				]
			);
		}//end try
	}//end handle()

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
		$schema = $this->resolveSchema(object: $object);
		if ($uuid === '' || $schema === null || $schema->isContextChatIndexingEnabled() === false) {
			return;
		}

		$this->deferral->defer(uuid: $uuid, schemaId: (string)$object->getSchema());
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

		if ($this->events->isDelete(event: $event) === true) {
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
		$schema = ($schema ?? $this->resolveSchema(object: $object));
		if ($schema === null || $schema->isContextChatIndexingEnabled() === false) {
			return false;
		}

		$audience = $this->audience->resolve(object: $object, schema: $schema);
		if ($audience === null) {
			// Not publicly readable: remove any previously-submitted content
			// rather than resubmitting a now-depublished object.
			$this->writer->remove(object: $object);
			return false;
		}

		$this->writer->submit(object: $object, schema: $schema, audience: $audience);
		return true;
	}//end submitIfEligible()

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
		$schema = ($schema ?? $this->resolveSchema(object: $object));
		if ($schema === null || $schema->isContextChatIndexingEnabled() === false) {
			return;
		}

		$this->writer->remove(object: $object);
	}//end remove()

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
			$this->logger->debug(
				message: '[ContextChatSubmissionListener] Failed to resolve schema for object',
				context: [
					'file' => __FILE__,
					'line' => __LINE__,
					'schemaId' => $schemaId,
					'error' => $e->getMessage(),
				]
			);
			return null;
		}
	}//end resolveSchema()

}//end class
