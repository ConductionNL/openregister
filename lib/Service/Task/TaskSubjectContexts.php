<?php

/**
 * Resolves the subject context of a page of tasks, in one batch, for the inbox.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Task
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Task;

use OCA\OpenRegister\Db\PortalTaskDelivery;
use OCA\OpenRegister\Db\PortalTaskDeliveryMapper;
use OCA\OpenRegister\Kernel\Contracts\TaskInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * The identifying context (uuid, register, schema, title, identifier) of the subject objects of a
 * page of tasks, fetched in ONE batch. A failed or absent object store yields empty context.
 *
 * @spec openspec/specs/flow-tasks/spec.md#requirement-the-inbox-answers-what-is-waiting-for-me-in-one-query
 *
 * @SuppressWarnings(PHPMD.StaticAccess) PortalTaskDelivery::summarise is a
 * stateless fold over rows; an instance to call it would be a second copy.
 */
final class TaskSubjectContexts {
	/**
	 * Constructor.
	 *
	 * @param TaskInboxSubjectSources $subjects Where the subject objects come from.
	 * @param LoggerInterface         $logger   Failure reporting.
	 */
	public function __construct(
		private readonly TaskInboxSubjectSources $subjects,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Resolve subject context for a page of tasks, in ONE batch.
	 *
	 * A failed or absent object store yields empty context, logged at debug:
	 * the inbox never fails over enrichment, and never fires a query per row.
	 *
	 * @param array<int, TaskInterface> $tasks The page.
	 *
	 * @return array<string, array<string, mixed>> Context by object uuid:
	 *         {uuid, registerId, schemaId, title}.
	 *
	 * @spec openspec/specs/flow-tasks/spec.md#requirement-the-inbox-answers-what-is-waiting-for-me-in-one-query
	 */
	public function contextsFor(array $tasks): array {
		$uuids = self::subjectUuids(tasks: $tasks);
		if ($uuids === [] || $this->subjects->objects === null) {
			return [];
		}

		return $this->contextsOf(objects: $this->subjectObjects(tasks: $tasks, uuids: $uuids));
	}//end contextsFor()

	/**
	 * The distinct subject uuids of a page, in first-seen order.
	 *
	 * @param array<int, TaskInterface> $tasks The page.
	 *
	 * @return array<int, int|string> The uuids.
	 */
	private static function subjectUuids(array $tasks): array {
		$uuids = [];
		foreach ($tasks as $task) {
			$objectUuid = trim((string)$task->getObjectUuid());
			if ($objectUuid !== '') {
				$uuids[$objectUuid] = true;
			}
		}

		return array_keys($uuids);
	}//end subjectUuids()

	/**
	 * The context of every subject object that yields one, by uuid.
	 *
	 * @param array<array-key, mixed> $objects The subject objects.
	 *
	 * @return array<string, array<string, mixed>> Context by object uuid.
	 */
	private function contextsOf(array $objects): array {
		$contexts = [];
		foreach ($objects as $object) {
			$serialised = [];
			if (method_exists($object, 'jsonSerialize') === true) {
				$serialised = $object->jsonSerialize();
			}

			$context = $this->contextRow(serialised: (array)$serialised);
			if ($context !== null) {
				$contexts[(string)$context['uuid']] = $context;
			}
		}

		return $contexts;
	}//end contextsOf()

	/**
	 * The subject objects of a page: located ones from their own tables, the
	 * rest through the cross-table search.
	 *
	 * @param array<int, TaskInterface> $tasks The page.
	 * @param array<int, string> $uuids The page's subject uuids.
	 *
	 * @return array<array-key, mixed> The subject objects.
	 *
	 * @spec openspec/specs/flow-tasks/spec.md
	 */
	private function subjectObjects(array $tasks, array $uuids): array {
		$found = ($this->subjects->locator?->readLocated(tasks: $tasks) ?? []);
		$unlocated = array_values(array_diff($uuids, array_keys($found)));
		if ($unlocated === [] || $this->subjects->objects === null) {
			return $found;
		}

		$more = $this->unlocatedObjects(uuids: $unlocated);
		if ($more === null) {
			return $found;
		}

		return array_merge($found, $more);
	}//end subjectObjects()

	/**
	 * The subject objects no locator found, read by uuid; null (logged) when the read failed.
	 *
	 * @param array<int, string> $uuids The unlocated uuids.
	 *
	 * @return array<mixed>|null
	 */
	private function unlocatedObjects(array $uuids): ?array {
		try {
			return $this->subjects->objects->findMultiple(ids: $uuids);
		} catch (Throwable $failure) {
			$this->logger->debug(
				'[TaskInboxService] Could not resolve subject objects: ' . $failure->getMessage(),
				['count' => count($uuids)]
			);

			return null;
		}
	}//end unlocatedObjects()

	/**
	 * One subject's context row, read from its REAL serialised shape.
	 *
	 * 🔴 THE REAL SHAPE. ObjectEntity::jsonSerialize() puts the object's own
	 * data at top level and its identity under `@self` (uuid keyed `id` there,
	 * mirrored as top-level `id`); there is no top-level `uuid`, `register` or
	 * `schema` key. Reading those flat keys made every row's subject null —
	 * the portal contract (flow-portal-task: "with their case context")
	 * shipped null case context while the unit test's hand-rolled stub agreed
	 * with the wrong shape. The flat keys stay as fallbacks for stores that
	 * serialise flat.
	 *
	 * @param array<string, mixed> $serialised The object's serialised form.
	 *
	 * @return array<string, mixed>|null The context row, or null without an identity.
	 *
	 * @spec openspec/specs/flow-portal-task/spec.md#requirement-delivery-rides-the-portal-contribution-surface-and-nothing-else
	 */
	private function contextRow(array $serialised): ?array {
		$self = self::selfOf(serialised: $serialised);
		$uuid = trim((string)self::subjectUuid(self: $self, serialised: $serialised));
		if ($uuid === '') {
			return null;
		}

		return [
			'uuid' => $uuid,
			'register' => ($self['register'] ?? ($serialised['register'] ?? null)),
			'schema' => ($self['schema'] ?? ($serialised['schema'] ?? null)),
			'title' => self::subjectTitle(self: $self, serialised: $serialised),
			'identifier' => $this->subjectIdentifier(serialised: $serialised),
		];
	}//end contextRow()

	/**
	 * The subject's uuid: the `@self` id, else its `id`, else its `uuid`; empty when none is set.
	 *
	 * @param array<string, mixed> $self       The `@self` block.
	 * @param array<string, mixed> $serialised The object's serialised form.
	 *
	 * @return mixed The uuid as stored.
	 */
	private static function subjectUuid(array $self, array $serialised): mixed {
		return ($self['id'] ?? ($serialised['id'] ?? ($serialised['uuid'] ?? '')));
	}//end subjectUuid()

	/**
	 * The subject's title: the `@self` name, else its `name`, else its `title`; null when none is set.
	 *
	 * @param array<string, mixed> $self       The `@self` block.
	 * @param array<string, mixed> $serialised The object's serialised form.
	 *
	 * @return mixed The title as stored.
	 */
	private static function subjectTitle(array $self, array $serialised): mixed {
		return ($self['name'] ?? ($serialised['name'] ?? ($serialised['title'] ?? null)));
	}//end subjectTitle()

	/**
	 * A serialised object's `@self` block, or an empty one.
	 *
	 * @param array<string, mixed> $serialised The serialised object.
	 *
	 * @return array<string, mixed>
	 */
	private static function selfOf(array $serialised): array {
		$self = ($serialised['@self'] ?? null);
		if (is_array($self) === false) {
			return [];
		}

		return $self;
	}//end selfOf()

	/**
	 * The subject's own human number, such as a case number ("2026-0074"):
	 * its `identifier` property when that is a non-empty string or number,
	 * else null. A list shows it beside the subject's title.
	 *
	 * @param array<string, mixed> $serialised The object's serialised form.
	 *
	 * @return string|null The identifier, or null when the object has none.
	 *
	 * @spec openspec/specs/flow-tasks/spec.md
	 */
	private function subjectIdentifier(array $serialised): ?string {
		$identifier = ($serialised['identifier'] ?? null);
		if (is_string($identifier) === false && is_int($identifier) === false) {
			return null;
		}

		$identifier = trim((string)$identifier);
		if ($identifier === '') {
			return null;
		}

		return $identifier;
	}//end subjectIdentifier()

	/**
	 * The delivery state of an external task's ask, for its row.
	 *
	 * Summarised from the delivery request records: `requested` until every
	 * channel reports, `delivered` when the portal inbox message went out,
	 * `failed` when a channel failed, and `not-recorded` when no request row
	 * exists at all (the outage case the spec wants visible). Never throws:
	 * the task list does not fail over a delivery lookup.
	 *
	 * @param TaskInterface $task The external task.
	 *
	 * @return array<string, mixed> {state, channels, requestedAt, deliveredAt}.
	 *
	 * @spec openspec/specs/flow-tasks/spec.md#requirement-the-external-performer-type-is-portal-scoped-and-never-pooled
	 */
	public function deliveryState(TaskInterface $task): array {
		$rows = null;
		if ($this->subjects->deliveries !== null) {
			$rows = $this->deliveryRows(deliveries: $this->subjects->deliveries, task: $task);
		}

		if ($rows === null) {
			return [
				'state' => PortalTaskDelivery::STATE_NOT_RECORDED,
				'channels' => [],
				'requestedAt' => null,
				'deliveredAt' => null,
			];
		}

		return PortalTaskDelivery::summarise(rows: $rows);
	}//end deliveryState()

	/**
	 * The task's recorded delivery rows, or null when they cannot be read.
	 *
	 * @param PortalTaskDeliveryMapper $deliveries The delivery store.
	 * @param TaskInterface            $task       The task.
	 *
	 * @return array|null The rows, or null after logging why they could not be read.
	 */
	private function deliveryRows(PortalTaskDeliveryMapper $deliveries, TaskInterface $task): ?array {
		try {
			return $deliveries->findForTask(taskUuid: (string)$task->getUuid());
		} catch (Throwable $failure) {
			$this->logger->debug(
				'[TaskInboxService] Could not read delivery state: ' . $failure->getMessage(),
				['task' => $task->getUuid()]
			);

			return null;
		}
	}//end deliveryRows()
}//end class
