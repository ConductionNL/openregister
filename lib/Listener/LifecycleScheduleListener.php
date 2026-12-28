<?php

/**
 * Keeps an object's `firesAt` timers in step after every write.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Listener
 * @package  OCA\OpenRegister\Listener
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/scheduled-lifecycle-transition/specs/object-lifecycle/spec.md#requirement-a-lifecycle-transition-may-fire-when-a-named-date-property-passes
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Listener;

use DateTimeImmutable;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Event\ObjectCreatedEvent;
use OCA\OpenRegister\Event\ObjectUpdatedEvent;
use OCA\OpenRegister\Service\Lifecycle\LifecycleScheduleReconciler;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * After a create or an update, arms, re-arms or cancels the object's lifecycle timers.
 *
 * A failure here is logged and never reaches the write: the object is saved,
 * and the next save reconciles again.
 *
 * @template-implements IEventListener<Event>
 *
 * @spec openspec/changes/scheduled-lifecycle-transition/specs/object-lifecycle/spec.md#requirement-a-lifecycle-transition-may-fire-when-a-named-date-property-passes
 */
class LifecycleScheduleListener implements IEventListener {

	/**
	 * Constructor.
	 *
	 * @param SchemaMapperInterface       $schemaMapper Reads the object's schema.
	 * @param LifecycleScheduleReconciler $reconciler   Arms, re-arms and cancels the timers.
	 * @param LoggerInterface             $logger       Receives a failed reconciliation.
	 */
	public function __construct(
		private readonly SchemaMapperInterface $schemaMapper,
		private readonly LifecycleScheduleReconciler $reconciler,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Reconcile the written object.
	 *
	 * @param Event $event The object event.
	 *
	 * @return void
	 *
	 * @listener-placement inline correctness — a deferred re-arm or cancel lands after the timer
	 *  sweep may already have fired the old moment: an object whose date was just moved into the
	 *  future, or that just left the source state, would still be moved. The work is bounded: one
	 *  indexed read of the object's armed timers and one write per `firesAt` transition, and
	 *  nothing for a schema that declares no `firesAt`.
	 *
	 * @spec openspec/changes/scheduled-lifecycle-transition/specs/object-lifecycle/spec.md#requirement-a-lifecycle-transition-may-fire-when-a-named-date-property-passes
	 */
	#[\Override]
	public function handle(Event $event): void {
		if ($event instanceof ObjectUpdatedEvent) {
			$this->reconcile(object: $event->getObject());
			return;
		}

		if ($event instanceof ObjectCreatedEvent) {
			$this->reconcile(object: $event->getObject());
		}
	}//end handle()

	/**
	 * Reconcile one object against its schema's lifecycle declaration.
	 *
	 * @param ObjectEntity $object The object after the write.
	 *
	 * @return void
	 */
	private function reconcile(ObjectEntity $object): void {
		$schemaRef = (string)$object->getSchema();
		if ($schemaRef === '') {
			return;
		}

		try {
			$schema = $this->schemaMapper->find($schemaRef, _multitenancy: false);
			$annotation = (($schema->getConfiguration() ?? [])['x-openregister-lifecycle'] ?? null);
			if (is_array($annotation) === false) {
				return;
			}

			$this->reconciler->reconcile(
				object: $object,
				annotation: $annotation,
				properties: $schema->getProperties(),
				now: new DateTimeImmutable()
			);
		} catch (Throwable $e) {
			$this->logger->warning(
				'[LifecycleScheduleListener] The firesAt timers of object {object} were not reconciled: {reason}',
				['object' => (string)$object->getUuid(), 'reason' => $e->getMessage()]
			);
		}//end try
	}//end reconcile()
}//end class
