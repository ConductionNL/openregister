<?php

/**
 * OpenRegister AnnotationNotificationDispatchJob
 *
 * Actor-forwarded background job carrying the deferred work of
 * AnnotationNotificationListener: evaluates and fires the schema-declared
 * `x-openregister-notifications` (which can perform synchronous outbound
 * HTTP and mail — ADR-009 Rule 5 material) off the write path. Runs under
 * the forwarded actor so the dispatcher's RBAC-scoped relation-deeplink
 * resolution (`ObjectService::find(_rbac: true)`) evaluates as the user who
 * made the change instead of failing closed as Anonymous.
 *
 * Entry payload: `trigger` plus trigger-specific context — `transition`
 * carries {action, from, to}; `updated` carries the pre-update data snapshot
 * (`oldData`), because the old state is unrecoverable once the job runs, and
 * the fields the update changed (`changes`), so the job rebuilds the data as
 * that update left it: conditions evaluate each update on its own, as the
 * inline listener did, and a later update queued before the job runs does not
 * count as a change of an earlier one. An entry without `changes` falls back
 * to the current object. Duplicate
 * delivery on at-least-once re-runs is suppressed by the dispatcher's
 * dispatch-log dedup.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category BackgroundJob
 * @package  OCA\OpenRegister\BackgroundJob
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @psalm-suppress UnusedClass
 */

declare(strict_types=1);

namespace OCA\OpenRegister\BackgroundJob;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Core\ActorForwardedRunInterface;
use OCA\OpenRegister\Kernel\Contracts\Notifications\NotificationRulesInterface;
use OCA\OpenRegister\Service\Deferral\DeferredEntryObjectResolverInterface;
use OCA\OpenRegister\Service\Notification\UpdatedDataChanges;
use OCP\BackgroundJob\QueuedJob;
use Psr\Log\LoggerInterface;

/**
 * Deferred x-openregister-notifications dispatch under the forwarded actor.
 *
 * The actor forwarding (restoring entries stored aside, impersonating the
 * captured user, the captured write cause) runs through Core's
 * ActorForwardedRunInterface port.
 *
 * @spec openspec/specs/event-driven-architecture/spec.md
 */
class AnnotationNotificationDispatchJob extends QueuedJob {
	/**
	 * Forwarded, taken from the constructor bundle.
	 *
	 * @var ActorForwardedRunInterface
	 */
	private readonly ActorForwardedRunInterface $forwarded;

	/**
	 * Logger, taken from the constructor bundle.
	 *
	 * @var LoggerInterface
	 */
	private readonly LoggerInterface $logger;

	/**
	 * Resolver, taken from the constructor bundle.
	 *
	 * @var DeferredEntryObjectResolverInterface
	 */
	private readonly DeferredEntryObjectResolverInterface $resolver;

	/**
	 * Wire the dispatcher.
	 *
	 * @param DeferredEntryJobServices   $services   The job runtime and the actor-forwarded entry replay.
	 * @param NotificationRulesInterface $dispatcher Notification dispatcher doing the real work.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/event-driven-architecture/spec.md
	 */
	public function __construct(
		DeferredEntryJobServices $services,
		private readonly NotificationRulesInterface $dispatcher,
	) {
		$this->forwarded = $services->entries->forwarded;
		$this->logger = $services->runtime->logger;
		$this->resolver = $services->entries->resolver;
		parent::__construct(time: $services->runtime->time);
	}//end __construct()

	/**
	 * Run the job's entries as the actor captured with them.
	 *
	 * @param mixed $argument The job argument ListenerDeferralService wrote.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/event-driven-architecture/spec.md
	 */
	#[\Override]
	protected function run($argument): void {
		$this->forwarded->runForwarded(
			argument: $argument,
			job: self::class,
			work: fn (array $entries) => $this->runDeferred(entries: $entries)
		);
	}//end run()

	/**
	 * Replay the inline listener's dispatch calls for every live entry.
	 *
	 * Per-entry failures are logged and do not abort the chunk.
	 *
	 * @param list<array<string, mixed>> $entries The restored deferred entries.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/event-driven-architecture/spec.md
	 */
	private function runDeferred(array $entries): void {
		foreach ($entries as $entry) {
			$object = $this->resolver->resolve(entry: $entry);
			if ($object !== null) {
				$this->dispatchSafely(entry: $entry, object: $object);
			}
		}
	}//end runDeferred()

	/**
	 * Dispatch one entry, logging a failure without aborting the chunk.
	 *
	 * @param array<string, mixed> $entry  The deferred entry.
	 * @param ObjectEntity         $object The live object.
	 *
	 * @return void
	 */
	private function dispatchSafely(array $entry, ObjectEntity $object): void {
		try {
			$this->dispatchEntry(entry: $entry, object: $object);
		} catch (\Throwable $e) {
			$this->logFailure(entry: $entry, error: $e);
		}
	}//end dispatchSafely()

	/**
	 * Log a dispatch that failed for one entry.
	 *
	 * @param array<string, mixed> $entry The deferred entry.
	 * @param \Throwable           $error The failure.
	 *
	 * @return void
	 */
	private function logFailure(array $entry, \Throwable $error): void {
		$this->logger->warning(
			message: '[AnnotationNotificationDispatchJob] Dispatch failed for entry',
			context: [
				'file'    => __FILE__,
				'line'    => __LINE__,
				'uuid'    => ($entry['uuid'] ?? null),
				'trigger' => ($entry['trigger'] ?? null),
				'error'   => $error->getMessage(),
			]
		);
	}//end logFailure()

	/**
	 * Mirror the inline AnnotationNotificationListener dispatch semantics.
	 *
	 * - `created`    → dispatch('created') on the data as the create left it.
	 * - `transition` → dispatch('transition', {action, from, to}).
	 * - `noteAdded`  → dispatch('noteAdded', {noteId, actorType, actorId, visibility}).
	 * - `updated`    → dispatch('updated', old/new context when a snapshot
	 *   exists) followed by dispatch('calculatedChange', same context) —
	 *   exactly the pair the inline listener fired.
	 *
	 * @param array<string, mixed> $entry The job entry.
	 * @param ObjectEntity $object The re-fetched current object.
	 *
	 * @return void
	 */
	private function dispatchEntry(array $entry, ObjectEntity $object): void {
		$trigger = (string)($entry['trigger'] ?? '');

		if ($trigger === 'created') {
			$this->dispatcher->dispatch(object: self::atCreate(entry: $entry, object: $object), trigger: 'created');
			return;
		}

		$this->dispatchFollowUp(entry: $entry, object: $object);
	}//end dispatchEntry()

	/**
	 * Dispatch an entry whose trigger follows a create: a transition, an
	 * update or an added note. Any other trigger dispatches nothing.
	 *
	 * @param array<string, mixed> $entry  The job entry, with its trigger.
	 * @param ObjectEntity         $object The re-fetched current object.
	 *
	 * @return void
	 */
	private function dispatchFollowUp(array $entry, ObjectEntity $object): void {
		$trigger = (string)($entry['trigger'] ?? '');
		if ($trigger === 'transition') {
			$this->dispatchTransition(entry: $entry, object: $object);
			return;
		}

		if ($trigger === 'updated') {
			$this->dispatchUpdated(entry: $entry, object: $object);
			return;
		}

		if ($trigger === 'noteAdded') {
			$this->dispatchNoteAdded(entry: $entry, object: $object);
		}
	}//end dispatchFollowUp()

	/**
	 * The object as its create left it: a copy of the live row carrying the entry's data.
	 *
	 * An update queued before this job ran must not decide the recipients,
	 * subject or filter of the create. An entry without data (queued before
	 * entries carried it) falls back to the live row.
	 *
	 * @param array<string, mixed> $entry  The deferred entry.
	 * @param ObjectEntity         $object The live object.
	 *
	 * @return ObjectEntity
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md#requirement-trigger-types-created-and-updated-must-be-supported
	 */
	private static function atCreate(array $entry, ObjectEntity $object): ObjectEntity {
		$data = ($entry['data'] ?? null);
		if (is_array($data) === false) {
			return $object;
		}

		return self::withData(object: $object, data: $data);
	}//end atCreate()

	/**
	 * Dispatch a note added to the object, with the note's id, author and visibility.
	 *
	 * @param array<string, mixed> $entry  The deferred entry.
	 * @param ObjectEntity         $object The live object.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md#requirement-a-rule-can-fire-when-a-note-is-added
	 */
	private function dispatchNoteAdded(array $entry, ObjectEntity $object): void {
		$this->dispatcher->dispatch(
			object: $object,
			trigger: 'noteAdded',
			context: [
				'noteId' => (string)($entry['noteId'] ?? ''),
				'actorType' => (string)($entry['actorType'] ?? ''),
				'actorId' => (string)($entry['actorId'] ?? ''),
				'visibility' => (string)($entry['visibility'] ?? ''),
			]
		);
	}//end dispatchNoteAdded()

	/**
	 * Dispatch a lifecycle transition with the action and the states it moved between.
	 *
	 * @param array<string, mixed> $entry  The deferred entry.
	 * @param ObjectEntity         $object The live object.
	 *
	 * @return void
	 */
	private function dispatchTransition(array $entry, ObjectEntity $object): void {
		$this->dispatcher->dispatch(
			object: $object,
			trigger: 'transition',
			context: [
				'action' => (string)($entry['action'] ?? ''),
				'from' => (string)($entry['from'] ?? ''),
				'to' => (string)($entry['to'] ?? ''),
			]
		);
	}//end dispatchTransition()

	/**
	 * Dispatch an update, and a calculated change when the entry carries the old data.
	 *
	 * @param array<string, mixed> $entry  The deferred entry.
	 * @param ObjectEntity         $object The live object.
	 *
	 * @return void
	 */
	private function dispatchUpdated(array $entry, ObjectEntity $object): void {
		$oldData = ($entry['oldData'] ?? null);
		if (is_array($oldData) === false) {
			$this->dispatcher->dispatch(object: $object, trigger: 'updated', context: []);
			return;
		}

		$change = self::changeOf(object: $object, update: ['oldData' => $oldData, 'changes' => ($entry['changes'] ?? null)]);
		$atUpdate = self::withData(object: $object, data: $change['_newData']);
		$this->dispatcher->dispatch(object: $atUpdate, trigger: 'updated', context: $change);
		$this->dispatcher->dispatch(object: $atUpdate, trigger: 'calculatedChange', context: $change);
	}//end dispatchUpdated()

	/**
	 * The object as this update left it: a copy of the live row carrying the rebuilt data.
	 *
	 * Recipients (`field`, `relation`), the subject and the action links are
	 * read from the dispatched object's data. The live row can already hold a
	 * later update queued before this job ran: two reassignments in a row then
	 * told the second assignee twice and the first not at all (planninq bulk
	 * assignee, 12 Dec 2026). The live row itself is not changed.
	 *
	 * @param ObjectEntity         $object The live object.
	 * @param array<string, mixed> $data   The data as this update left it.
	 *
	 * @return ObjectEntity
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md#requirement-trigger-types-created-and-updated-must-be-supported
	 */
	private static function withData(ObjectEntity $object, array $data): ObjectEntity {
		$atUpdate = clone $object;
		$atUpdate->setObject($data);
		return $atUpdate;
	}//end withData()

	/**
	 * The old/new context of an update.
	 *
	 * The new data is the data as this update left it, rebuilt from the
	 * entry's change set; an entry without one (queued before change sets
	 * existed) falls back to the object as it is now.
	 *
	 * @param ObjectEntity                                    $object The live object.
	 * @param array{oldData: array<string, mixed>, changes: mixed} $update The data before the update, and the entry's
	 *                                                                change set, if any.
	 *
	 * @return array{_newData: array, _oldData: array}
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md#requirement-trigger-types-created-and-updated-must-be-supported
	 */
	private static function changeOf(ObjectEntity $object, array $update): array {
		return [
			'_newData' => (UpdatedDataChanges::applyTo(oldData: $update['oldData'], changes: $update['changes']) ?? $object->getObject()),
			'_oldData' => $update['oldData'],
		];
	}//end changeOf()
}//end class
