<?php

/**
 * OpenRegister ObjectMetricsListener
 *
 * Records an operational metric row for every object create, update, and delete.
 *
 * The canonical production-observability spec requires monotonic CRUD counters that
 * survive PHP process boundaries: "Counters MUST persist across PHP request
 * boundaries using the `openregister_metrics` database table (already used by
 * `MetricsService`)." Until this listener existed, `MetricsService::recordMetric()`
 * had no caller anywhere in `lib/` — the metrics table was created by a migration,
 * read by nothing, and never written to. The capability was implemented, unit
 * tested, and spec'd `done`, yet no operational metric row was ever produced
 * (openregister#393, hydra gate-52 `orphaned-write-capability`).
 *
 * It listens on the object lifecycle events already dispatched by `MagicMapper` —
 * the canonical write path that every Conduction app inherits — so no hot-path
 * service had to be modified to obtain full CRUD coverage. Each metric row carries
 * the `register` and `schema` as metadata, which is what the spec's
 * `{register=…,schema=…}` counter labels are derived from.
 *
 * Recording is best-effort by construction: `recordMetric()` catches and logs its
 * own database failures, and this listener additionally swallows any Throwable, so
 * observability can never abort the object write it is observing.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Listener
 * @package  OCA\OpenRegister\Listener
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Listener;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectCreatedEvent;
use OCA\OpenRegister\Event\ObjectDeletedEvent;
use OCA\OpenRegister\Event\ObjectUpdatedEvent;
use OCA\OpenRegister\Event\SoftDeleteAnnouncements;
use OCA\OpenRegister\Search\Service\MetricRecord;
use OCA\OpenRegister\Search\Service\MetricsService;
use OCA\OpenRegister\Search\Service\MetricSubject;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Persist a CRUD metric row for every object create / update / delete.
 *
 * @template-implements IEventListener<ObjectCreatedEvent|ObjectUpdatedEvent|ObjectDeletedEvent>
 *
 * @spec openspec/specs/production-observability/spec.md#crud-operation-counters
 */
class ObjectMetricsListener implements IEventListener {
	/**
	 * Wire collaborators.
	 *
	 * @param MetricsService $metricsService Operational metric writer (fail-soft).
	 * @param IUserSession $userSession Session, to attribute the metric to a user.
	 * @param LoggerInterface $logger PSR logger for warnings.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/production-observability/spec.md#crud-operation-counters
	 */
	public function __construct(
		private readonly MetricsService $metricsService,
		private readonly IUserSession $userSession,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Record the matching CRUD metric for an inbound object lifecycle event.
	 *
	 * @param Event $event Inbound dispatcher event.
	 *
	 * @return void
	 *
	 * @listener-placement inline cheap-bounded — one fail-soft metric insert; a job-list insert plus a
	 *   cron round trip to save it is strictly more work and blurs the metric timestamp.
	 *
	 * @spec openspec/specs/production-observability/spec.md#crud-operation-counters
	 */
	#[\Override]
	public function handle(Event $event): void {
		if ($this->handledAsSoftDelete(event: $event) === true) {
			return;
		}

		$metricType = $this->metricTypeFor(event: $event);
		$object     = $this->objectFor(event: $event);
		if ($metricType === null || $object === null) {
			return;
		}

		$this->record(metricType: $metricType, object: $object);
	}//end handle()

	/**
	 * Record the delete metric for a soft delete, once per object.
	 *
	 * One soft delete is one delete metric, whether it arrives as the update that stamps it,
	 * the soft delete event, or both.
	 *
	 * @param Event $event Inbound dispatcher event.
	 *
	 * @return bool True when the event announces a soft delete (recorded or already counted).
	 *
	 * @spec openspec/specs/production-observability/spec.md#crud-operation-counters
	 */
	private function handledAsSoftDelete(Event $event): bool {
		$announcements = new SoftDeleteAnnouncements(consumer: 'metrics');
		$softDeleted   = $announcements->deletedObject(event: $event);
		if ($softDeleted === null) {
			return false;
		}

		if ($announcements->isFirst(object: $softDeleted) === true) {
			$this->record(metricType: MetricsService::METRIC_OBJECT_DELETED, object: $softDeleted);
		}

		return true;
	}//end handledAsSoftDelete()

	/**
	 * Record one CRUD metric; a failure is logged, never thrown.
	 *
	 * @param string       $metricType The metric type.
	 * @param ObjectEntity $object     The affected object.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/production-observability/spec.md#crud-operation-counters
	 */
	private function record(string $metricType, ObjectEntity $object): void {
		try {
			$this->metricsService->recordMetric(record: $this->metricRecord(metricType: $metricType, object: $object));
		} catch (Throwable $e) {
			// Observability must never break the write it observes.
			$this->logRecordFailure(metricType: $metricType, error: $e);
		}//end try
	}//end record()

	/**
	 * The successful CRUD metric row for an object, attributed to the acting user.
	 *
	 * @param string       $metricType The metric type constant.
	 * @param ObjectEntity $object     The affected object.
	 *
	 * @return MetricRecord The metric row.
	 *
	 * @spec openspec/specs/production-observability/spec.md#crud-operation-counters
	 */
	private function metricRecord(string $metricType, ObjectEntity $object): MetricRecord {
		return new MetricRecord(
			metricType: $metricType,
			subject: new MetricSubject(
				entityType: 'object',
				entityId: $object->getUuid(),
				userId: $this->currentUserId()
			),
			metadata: [
				'register' => (string)($object->getRegister() ?? ''),
				'schema' => (string)($object->getSchema() ?? ''),
			]
		);
	}//end metricRecord()

	/**
	 * Log a CRUD metric that could not be recorded.
	 *
	 * @param string    $metricType The metric type constant.
	 * @param Throwable $error      Why recording failed.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/production-observability/spec.md#crud-operation-counters
	 */
	private function logRecordFailure(string $metricType, Throwable $error): void {
		$this->logger->warning(
			message: '[ObjectMetricsListener] Failed to record CRUD metric',
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'metric_type' => $metricType,
				'error' => $error->getMessage(),
			]
		);
	}//end logRecordFailure()

	/**
	 * Map an inbound event to its metric type constant.
	 *
	 * @param Event $event Inbound dispatcher event.
	 *
	 * @return string|null The metric type, or null when the event is not one we track.
	 *
	 * @spec openspec/specs/production-observability/spec.md#crud-operation-counters
	 */
	private function metricTypeFor(Event $event): ?string {
		return match (true) {
			$event instanceof ObjectCreatedEvent => MetricsService::METRIC_OBJECT_CREATED,
			$event instanceof ObjectUpdatedEvent => MetricsService::METRIC_OBJECT_UPDATED,
			$event instanceof ObjectDeletedEvent => MetricsService::METRIC_OBJECT_DELETED,
			default => null,
		};
	}//end metricTypeFor()

	/**
	 * Extract the subject object from an inbound event.
	 *
	 * @param Event $event Inbound dispatcher event.
	 *
	 * @return ObjectEntity|null The affected object, or null when the event is not one we track.
	 *
	 * @spec openspec/specs/production-observability/spec.md#crud-operation-counters
	 */
	private function objectFor(Event $event): ?ObjectEntity {
		return match (true) {
			$event instanceof ObjectUpdatedEvent => $event->getNewObject(),
			$event instanceof ObjectCreatedEvent, $event instanceof ObjectDeletedEvent => $event->getObject(),
			default => null,
		};
	}//end objectFor()

	/**
	 * Resolve the acting user id, when there is a session.
	 *
	 * @return string|null The acting user id, or null for background / system writes.
	 *
	 * @spec openspec/specs/production-observability/spec.md#crud-operation-counters
	 */
	private function currentUserId(): ?string {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return null;
		}

		return $user->getUID();
	}//end currentUserId()
}//end class
