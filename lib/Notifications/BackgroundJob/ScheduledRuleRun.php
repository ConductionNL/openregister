<?php

/**
 * OpenRegister Scheduled Notification Rule Run
 *
 * One due scheduled rule walked over its schema's objects: match, deduplicate, dispatch.
 *
 * @category BackgroundJob
 * @package  OCA\OpenRegister\BackgroundJob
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

namespace OCA\OpenRegister\Notifications\BackgroundJob;

use OCA\OpenRegister\Db\MagicMapper\MagicObjectFinderInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Notifications\Service\Notification\ScheduledFilterTarget;

/**
 * Fires one due scheduled rule on every object of its schema that matches the
 * rule's filter and changed since the last dispatch.
 *
 * @spec openspec/specs/notificatie-engine/spec.md
 */
final class ScheduledRuleRun {

	/**
	 * Watched fields and fingerprints of a fire. It holds no state, so the run builds it itself.
	 *
	 * @var ScheduledFireFingerprint
	 */
	private readonly ScheduledFireFingerprint $fingerprints;

	/**
	 * Dispatches for an object unless its fingerprint is unchanged. The run builds it over its own delivery.
	 *
	 * @var ScheduledDedupedDispatch
	 */
	private readonly ScheduledDedupedDispatch $dispatch;

	/**
	 * Constructor.
	 *
	 * @param ScheduledObjectSources        $sources  Schemas, objects and the filter evaluator.
	 * @param ScheduledNotificationDelivery $delivery Dispatcher, dedup state, app config and logger.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly ScheduledObjectSources $sources,
		private readonly ScheduledNotificationDelivery $delivery,
	) {
		$this->fingerprints = new ScheduledFireFingerprint();
		$this->dispatch     = new ScheduledDedupedDispatch(delivery: $delivery);
	}//end __construct()

	/**
	 * The object finder, typed against the role this job needs: it only reads
	 * a schema's objects.
	 *
	 * @return MagicObjectFinderInterface The magic mapper, read-only.
	 */
	private function objectFinder(): MagicObjectFinderInterface {
		return $this->sources->tables->objects;
	}//end objectFinder()

	/**
	 * Dispatch the rule for every object of the schema that matches its filter and changed.
	 *
	 * @param ScheduledFire $fire The rule to fire
	 *
	 * @return void
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md
	 */
	public function fire(ScheduledFire $fire): void {
		$objects = $this->loadObjects(fire: $fire);
		if ($objects === null) {
			return;
		}

		$objects = (new ScheduledFireWindow(delivery: $this->delivery))->window(fire: $fire, objects: $objects);
		$fire->watchedFields = $this->fingerprints->watchedFields(trigger: $fire->trigger);
		foreach ($objects as $object) {
			$this->fireOn(fire: $fire, object: $object);
		}

		$message = '[ScheduledNotificationJob] fired "%s" on schema %d: matched=%d dispatched=%d deduped=%d of %d';
		$this->delivery->logger->info(
			sprintf($message, $fire->name, $fire->schema->getId(), $fire->matched, $fire->dispatched, $fire->deduplicated, count($objects))
		);
	}//end fire()

	/**
	 * The objects of the schema; null (with a warning) when they cannot be read.
	 *
	 * @param ScheduledFire $fire The rule being fired
	 *
	 * @return array|null
	 */
	private function loadObjects(ScheduledFire $fire): ?array {
		try {
			// A system sweep over every object, so no caller scoping. Under system
			// cron (CLI) none applies anyway; under webcron or AJAX cron the job runs
			// inside an anonymous web request, and RBAC/multitenancy hid every row,
			// so no scheduled notification ever fired there.
			return $this->objectFinder()->findBySchema(
				schemaId: $fire->schemaId,
				filter: ['_rbac' => false, '_multitenancy' => false]
			);
		} catch (\Throwable $e) {
			$message = '[ScheduledNotificationJob] findBySchema(%d, "%s") failed: %s';
			$this->delivery->logger->warning(sprintf($message, $fire->schema->getId(), $fire->name, $e->getMessage()));
			return null;
		}
	}//end loadObjects()

	/**
	 * Dispatch for one object when it matches the filter and its fingerprint changed.
	 *
	 * @param ScheduledFire $fire   The rule being fired
	 * @param mixed         $object One object of the window
	 *
	 * @return void
	 */
	private function fireOn(ScheduledFire $fire, mixed $object): void {
		if (($object instanceof ObjectEntity) === false) {
			return;
		}

		$objectData = (array)($object->getObject());
		$target     = new ScheduledFilterTarget(objectData: $objectData, now: $fire->nowDt, types: $fire->types);
		if ($this->sources->filterEvaluator->matchesTarget(filter: $fire->filter, target: $target) === true) {
			$fire->matched++;
			$this->fireOnMatch(fire: $fire, object: $object);
		}
	}//end fireOn()

	/**
	 * Dispatch for an object that matched the filter, unless it has no uuid.
	 *
	 * @param ScheduledFire $fire   The rule being fired
	 * @param ObjectEntity  $object The matching object
	 *
	 * @return void
	 */
	private function fireOnMatch(ScheduledFire $fire, ObjectEntity $object): void {
		$objectData = (array)($object->getObject());
		$fire->objectUuid = (string)$object->getUuid();
		if ($fire->objectUuid === '') {
			return;
		}

		// A reminder counts from its anchor instead of deduplicating on a fingerprint.
		if ($fire->reminder !== []) {
			(new ScheduledReminders(sources: $this->sources, delivery: $this->delivery))->onMatch(fire: $fire, object: $object);
			return;
		}

		$fire->fingerprint = $this->fingerprints->fingerprint(objectData: $objectData, watchedFields: $fire->watchedFields);
		$this->dispatch->dispatchUnlessUnchanged(fire: $fire, object: $object);
	}//end fireOnMatch()
}//end class
