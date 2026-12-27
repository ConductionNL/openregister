<?php

/**
 * OpenRegister State Entry Freeze Listener
 *
 * Freezes an object the moment it enters a lifecycle state whose block in
 * `x-openregister-lifecycle.states` declares `freezesObject: true`, so the
 * registration data stops changing when the phase closes, not when somebody
 * remembers to click Freeze.
 *
 * THE TRANSITION HAS ALREADY HAPPENED BY THE TIME THIS RUNS, so a failure here
 * must not undo it. A freeze that could not be written is logged at error and
 * the transition stands.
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
 *
 * @spec openspec/changes/archive/2026-12-05-object-archive-state/specs/object-lifecycle/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Listener;

use DateTime;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Event\ObjectTransitionedEvent;
use OCA\OpenRegister\Kernel\Contracts\Core\AuditRecorderInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\EventSchemaLookup;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use Throwable;

/**
 * Freeze an object on entering a state that declares it.
 *
 * @spec openspec/changes/archive/2026-12-05-object-archive-state/specs/object-lifecycle/spec.md
 *
 * @template-implements IEventListener<ObjectTransitionedEvent>
 */
class StateEntryFreezeListener implements IEventListener {

	/**
	 * The key on a state block that declares the freeze.
	 */
	public const FREEZES_OBJECT = 'freezesObject';

	/**
	 * The `by` recorded when no person made the move (a scheduled or automatic transition).
	 */
	public const SYSTEM_ACTOR = 'system';

	/**
	 * Constructor.
	 *
	 * @param EventSchemaLookup         $lookup     The schema, register and object tables, and the logger.
	 * @param AuditRecorderInterface    $auditTrail Where the freeze is recorded.
	 *
	 * @spec openspec/changes/archive/2026-12-05-object-archive-state/specs/object-lifecycle/spec.md
	 */
	public function __construct(
		private readonly EventSchemaLookup $lookup,
		private readonly AuditRecorderInterface $auditTrail,
	) {
	}//end __construct()

	/**
	 * Freeze the object when the state it entered declares `freezesObject: true`.
	 *
	 * @param Event $event The dispatched event.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-05-object-archive-state/specs/object-lifecycle/spec.md
	 */
	#[\Override]
	public function handle(Event $event): void {
		if (($event instanceof ObjectTransitionedEvent) === false) {
			return;
		}

		$object = $event->getObject();
		if ($object->isFrozen() === true) {
			// Already frozen keeps the first freeze: who froze it, when and why.
			return;
		}

		try {
			$this->freezeIfDeclared(object: $object, event: $event);
		} catch (Throwable $e) {
			// The transition already happened. A missed freeze is said out loud;
			// throwing would not undo the move and would report a failure for it.
			$this->reportMissedFreeze(event: $event, failure: $e);
		}
	}//end handle()

	/**
	 * Log a freeze that failed, naming the object, the state it entered and why.
	 *
	 * @param ObjectTransitionedEvent $event   The transition.
	 * @param Throwable               $failure What failed.
	 *
	 * @return void
	 */
	private function reportMissedFreeze(ObjectTransitionedEvent $event, Throwable $failure): void {
		$this->lookup->logger->error(
			message: '[StateEntryFreezeListener] Could not freeze '
				. (string)$event->getObject()->getUuid() . ' on entering "' . $event->getTo() . '": ' . $failure->getMessage(),
			context: ['file' => __FILE__, 'line' => __LINE__]
		);
	}//end reportMissedFreeze()

	/**
	 * Freeze the object when its schema declares that the state it entered freezes it.
	 *
	 * @param ObjectEntity            $object The transitioned object.
	 * @param ObjectTransitionedEvent $event  The transition.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-05-object-archive-state/specs/object-lifecycle/spec.md
	 */
	private function freezeIfDeclared(ObjectEntity $object, ObjectTransitionedEvent $event): void {
		$schema = $this->lookup->catalog->schemas()->find(id: (string)$object->getSchema());
		if (self::stateFreezes(schema: $schema, state: $event->getTo()) === false) {
			return;
		}

		$this->freeze(object: $object, schema: $schema, event: $event);
	}//end freezeIfDeclared()

	/**
	 * Whether the schema's block for this state declares `freezesObject: true`.
	 *
	 * A block switched off with `enabled: false` declares nothing, as for the
	 * state field rules.
	 *
	 * @param Schema $schema The object's schema.
	 * @param string $state  The state entered.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/archive/2026-12-05-object-archive-state/specs/object-lifecycle/spec.md
	 */
	public static function stateFreezes(Schema $schema, string $state): bool {
		$block = self::stateBlock(schema: $schema, state: $state);
		if (($block['enabled'] ?? true) === false) {
			return false;
		}

		return ($block[self::FREEZES_OBJECT] ?? false) === true;
	}//end stateFreezes()

	/**
	 * The schema's lifecycle block for one state, or [] when it declares none.
	 *
	 * @param Schema $schema The object's schema.
	 * @param string $state  The state.
	 *
	 * @return array<string, mixed>
	 */
	private static function stateBlock(Schema $schema, string $state): array {
		$states = (self::lifecycleOf(schema: $schema)['states'] ?? null);
		if (is_array($states) === false) {
			return [];
		}

		$block = ($states[$state] ?? null);
		if (is_array($block) === false) {
			return [];
		}

		return $block;
	}//end stateBlock()

	/**
	 * The schema's `x-openregister-lifecycle` configuration, or [] when it has none.
	 *
	 * @param Schema $schema The object's schema.
	 *
	 * @return array<string, mixed>
	 */
	private static function lifecycleOf(Schema $schema): array {
		$lifecycle = (($schema->getConfiguration() ?? [])['x-openregister-lifecycle'] ?? null);
		if (is_array($lifecycle) === false) {
			return [];
		}

		return $lifecycle;
	}//end lifecycleOf()

	/**
	 * Write the freeze marker naming the state, and its audit entry.
	 *
	 * @param ObjectEntity           $object The transitioned object.
	 * @param Schema                 $schema Its schema.
	 * @param ObjectTransitionedEvent $event The transition: the state entered and the actor.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-05-object-archive-state/specs/object-lifecycle/spec.md
	 */
	private function freeze(ObjectEntity $object, Schema $schema, ObjectTransitionedEvent $event): void {
		$register = $this->lookup->catalog->registers()->find(id: (string)$object->getRegister());

		$before = clone $object;
		$object->setFrozen(self::freezeMarker(event: $event));

		$saved = $this->lookup->catalog->tables()->updateObjectEntity(
			entity: $object,
			register: $register,
			schema: $schema,
			oldEntity: $before
		);

		$this->auditTrail->recordChange(old: $before, new: $saved, action: 'freeze');
	}//end freeze()

	/**
	 * The freeze marker of a state entry: who froze the object (the system when no user did), when, why and the state.
	 *
	 * @param ObjectTransitionedEvent $event The transition: the state entered and the actor.
	 *
	 * @return array<string, string> The marker.
	 */
	private static function freezeMarker(ObjectTransitionedEvent $event): array {
		$state = $event->getTo();

		return [
			'by' => ($event->getUserId() ?? self::SYSTEM_ACTOR),
			'at' => (new DateTime())->format('c'),
			'reason' => 'Entered state "' . $state . '"',
			'state' => $state,
		];
	}//end freezeMarker()
}//end class
