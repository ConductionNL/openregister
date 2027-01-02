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
use OCA\OpenRegister\Event\ObjectDeletedEvent;
use OCA\OpenRegister\Event\ObjectUpdatedEvent;
use OCA\OpenRegister\Service\Lifecycle\LifecycleScheduleReconciler;
use OCA\OpenRegister\Service\Lifecycle\LifecycleScheduleWrite;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * After a create or an update, arms, re-arms or cancels the object's lifecycle timers; after a delete, cancels them.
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
	 * Seconds a schema's lifecycle declaration is remembered, so a bulk write reads each schema once.
	 */
	private const SCHEMA_TTL = 60;

	/**
	 * The lifecycle declaration per schema reference: its annotation (null when it declares none), its properties and when it was read.
	 *
	 * @var array<string, array{annotation: array<string, mixed>|null, properties: array<string, mixed>, readAt: int}>
	 */
	private array $declarations = [];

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
		if ($event instanceof ObjectDeletedEvent) {
			$this->cancelDeleted(object: $event->getObject());

			return;
		}

		if ($event instanceof ObjectCreatedEvent || $event instanceof ObjectUpdatedEvent) {
			$this->reconcile(object: $event->getObject());
		}
	}//end handle()

	/**
	 * Reconcile a written object's timers; a failure is logged and the write stands.
	 *
	 * @param ObjectEntity $object The object after the write.
	 *
	 * @return void
	 */
	private function reconcile(ObjectEntity $object): void {
		try {
			$write = $this->writeOf(object: $object);
			if ($write !== null) {
				$this->reconciler->reconcile(write: $write);
			}
		} catch (Throwable $e) {
			$this->logFailure(object: $object, error: $e);
		}
	}//end reconcile()

	/**
	 * Cancel the lifecycle timers of a deleted object, so no refused transition is logged when their moment passes.
	 *
	 * @param ObjectEntity $object The deleted object.
	 *
	 * @return void
	 */
	private function cancelDeleted(ObjectEntity $object): void {
		try {
			$this->reconciler->cancelAll(object: $object, now: new DateTimeImmutable());
		} catch (Throwable $e) {
			$this->logFailure(object: $object, error: $e);
		}
	}//end cancelDeleted()

	/**
	 * Log a reconciliation that failed; the write itself stands.
	 *
	 * @param ObjectEntity $object The object.
	 * @param Throwable    $error  The failure.
	 *
	 * @return void
	 */
	private function logFailure(ObjectEntity $object, Throwable $error): void {
		$this->logger->warning(
			'[LifecycleScheduleListener] The firesAt timers of object {object} were not reconciled: {reason}',
			['object' => (string)$object->getUuid(), 'reason' => $error->getMessage()]
		);
	}//end logFailure()

	/**
	 * The object with its schema's lifecycle declaration, or null when the schema declares none.
	 *
	 * @param ObjectEntity $object The object after the write.
	 *
	 * @return LifecycleScheduleWrite|null The write to reconcile.
	 */
	private function writeOf(ObjectEntity $object): ?LifecycleScheduleWrite {
		$schemaRef = (string)$object->getSchema();
		if ($schemaRef === '') {
			return null;
		}

		$declaration = $this->declarationOf(schemaRef: $schemaRef);
		if ($declaration['annotation'] === null) {
			return null;
		}

		return $this->writeFrom(object: $object, declaration: $declaration);
	}//end writeOf()

	/**
	 * The write to reconcile, from the object and its schema's lifecycle declaration.
	 *
	 * @param ObjectEntity                                                                              $object      The object after the write.
	 * @param array{annotation: array<string, mixed>|null, properties: array<string, mixed>, readAt: int} $declaration The schema's declaration.
	 *
	 * @return LifecycleScheduleWrite The write.
	 */
	private function writeFrom(ObjectEntity $object, array $declaration): LifecycleScheduleWrite {
		return new LifecycleScheduleWrite(
			object: $object,
			annotation: (array)$declaration['annotation'],
			properties: $declaration['properties'],
			now: new DateTimeImmutable()
		);
	}//end writeFrom()

	/**
	 * The schema's lifecycle declaration, read once per minute.
	 *
	 * A schema changed within that minute is picked up by the next one; a write never waits on a stale read longer.
	 *
	 * @param string $schemaRef The schema reference of the object.
	 *
	 * @return array{annotation: array<string, mixed>|null, properties: array<string, mixed>, readAt: int} The declaration.
	 */
	private function declarationOf(string $schemaRef): array {
		$now = time();
		$known = ($this->declarations[$schemaRef] ?? null);
		if ($known !== null && ($now - $known['readAt']) < self::SCHEMA_TTL) {
			return $known;
		}

		$this->declarations[$schemaRef] = $this->readDeclaration(schemaRef: $schemaRef, now: $now);

		return $this->declarations[$schemaRef];
	}//end declarationOf()

	/**
	 * Read the schema's lifecycle declaration from the mapper.
	 *
	 * @param string $schemaRef The schema reference of the object.
	 * @param int    $now       The read time.
	 *
	 * @return array{annotation: array<string, mixed>|null, properties: array<string, mixed>, readAt: int} The declaration.
	 */
	private function readDeclaration(string $schemaRef, int $now): array {
		// System read: the definition serves this step's own work (register-schema-read-rbac).
		$schema = $this->schemaMapper->find($schemaRef, _rbac: false, _multitenancy: false);
		$annotation = (($schema->getConfiguration() ?? [])['x-openregister-lifecycle'] ?? null);
		if (is_array($annotation) === false) {
			return ['annotation' => null, 'properties' => [], 'readAt' => $now];
		}

		return ['annotation' => $annotation, 'properties' => $schema->getProperties(), 'readAt' => $now];
	}//end readDeclaration()
}//end class
