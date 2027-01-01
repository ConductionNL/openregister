<?php

/**
 * OpenRegister State Delete Guard Listener
 *
 * Refuses the delete of an object whose current lifecycle state declares
 * `refusesDelete: true` in `x-openregister-lifecycle.states`, for everyone,
 * on every path that dispatches the deleting event (the permanent and the
 * soft delete both do).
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
 * @spec openspec/specs/object-lifecycle/spec.md#requirement-a-lifecycle-state-may-refuse-delete
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Listener;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Event\ObjectDeletingEvent;
use OCA\OpenRegister\Kernel\Contracts\Core\EventSchemaLookup;
use OCA\OpenRegister\Listener\Support\ConflictVeto;
use OCA\OpenRegister\Service\Object\RetentionDestructionInterface;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use Throwable;

/**
 * Refuse a delete the object's state declares it refuses.
 *
 * A signed decision is evidence: correcting it is a successor, removing it
 * is never an answer. The schema says so on the state, and this listener
 * holds it for every caller, administrators and system operations included,
 * as the frozen-object guard does. Only the retention machinery's destruction
 * at the end of the record's term goes through, as for a locked object.
 *
 * @template-implements IEventListener<ObjectDeletingEvent>
 *
 * @spec openspec/specs/object-lifecycle/spec.md#requirement-a-lifecycle-state-may-refuse-delete
 */
class StateDeleteGuardListener implements IEventListener {
	use ConflictVeto;

	/**
	 * The key on a state block that refuses the delete.
	 */
	public const REFUSES_DELETE = 'refusesDelete';

	/**
	 * The optional key on a state block that words the refusal.
	 */
	public const REFUSES_DELETE_MESSAGE = 'refusesDeleteMessage';

	/**
	 * The error code a refused delete carries.
	 */
	public const ERROR_CODE = 'state-refuses-delete';

	/**
	 * Constructor.
	 *
	 * @param EventSchemaLookup             $lookup    The schema catalogue and the logger.
	 * @param RetentionDestructionInterface $retention Whether the retention machinery is destroying, which a state does not stop.
	 */
	public function __construct(
		private readonly EventSchemaLookup $lookup,
		private readonly RetentionDestructionInterface $retention,
	) {
	}//end __construct()

	/**
	 * Refuse the delete when the object's current state declares `refusesDelete: true`.
	 *
	 * @param Event $event The dispatched event.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md#requirement-a-lifecycle-state-may-refuse-delete
	 */
	#[\Override]
	public function handle(Event $event): void {
		// The retention machinery destroys on the date, as for a locked or an
		// archived object: evidence is kept for its term, not for ever.
		if (($event instanceof ObjectDeletingEvent) === false || $this->retention->isRunning() === true) {
			return;
		}

		$object = $event->getObject();
		$block  = $this->refusingBlockOf(object: $object);
		if ($block === null) {
			return;
		}

		$this->vetoAsConflict(event: $event, refusal: $this->refusalFor(object: $object, block: $block));
	}//end handle()

	/**
	 * The refusal a vetoed delete carries.
	 *
	 * @param ObjectEntity                          $object The object about to be deleted.
	 * @param array{state: string, message: string} $block  The lifecycle block that refuses the delete.
	 *
	 * @return array{code: string, message: string, state: string, uuid: string|null}
	 */
	private function refusalFor(ObjectEntity $object, array $block): array {
		return [
			'code' => self::ERROR_CODE,
			'message' => $block['message'],
			'state' => $block['state'],
			'uuid' => $object->getUuid(),
		];
	}//end refusalFor()

	/**
	 * The lifecycle block that refuses deleting the object in its current state, or null.
	 *
	 * @param ObjectEntity $object The object about to be deleted.
	 *
	 * @return array{state: string, message: string}|null
	 */
	private function refusingBlockOf(ObjectEntity $object): ?array {
		$schema = $this->schemaOf(object: $object);
		if ($schema === null) {
			return null;
		}

		return self::refusingBlock(schema: $schema, data: $object->getObject());
	}//end refusingBlockOf()

	/**
	 * The object's schema, or null when it names none or the schema does not load.
	 *
	 * @param ObjectEntity $object The object being deleted.
	 *
	 * @return Schema|null The schema.
	 */
	private function schemaOf(ObjectEntity $object): ?Schema {
		$schemaId = (string)$object->getSchema();
		if ($schemaId === '') {
			return null;
		}

		try {
			return $this->lookup->catalog->schemas()->find(id: $schemaId);
		} catch (Throwable $e) {
			// No schema, no declaration: the other delete guards still run.
			$this->lookup->logger->debug(
				message: '[StateDeleteGuardListener] No schema for ' . (string)$object->getUuid() . ': ' . $e->getMessage(),
				context: ['file' => __FILE__, 'line' => __LINE__]
			);
			return null;
		}
	}//end schemaOf()

	/**
	 * The state and message when the object's current state refuses delete, else null.
	 *
	 * A block switched off with `enabled: false` declares nothing, as for the
	 * state field rules and `freezesObject`.
	 *
	 * @param Schema               $schema The object's schema.
	 * @param array<string, mixed> $data   The object's data.
	 *
	 * @return array{state: string, message: string}|null
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md#requirement-a-lifecycle-state-may-refuse-delete
	 */
	public static function refusingBlock(Schema $schema, array $data): ?array {
		$lifecycle = self::lifecycleOf(schema: $schema);
		if ($lifecycle === null) {
			return null;
		}

		$state = self::stateOf(lifecycle: $lifecycle, data: $data);
		if ($state === null) {
			return null;
		}

		$block = ($lifecycle['states'][$state] ?? null);
		if (self::refusesDelete(block: $block) === false) {
			return null;
		}

		return ['state' => $state, 'message' => self::messageOf(block: $block, state: $state)];
	}//end refusingBlock()

	/**
	 * The object's current lifecycle state, when it has a non-empty one.
	 *
	 * @param array<string, mixed> $lifecycle The schema's lifecycle declaration.
	 * @param array<string, mixed> $data      The object's data.
	 *
	 * @return string|null The state.
	 */
	private static function stateOf(array $lifecycle, array $data): ?string {
		$state = ($data[(string)($lifecycle['field'] ?? '')] ?? null);
		if (is_string($state) === false || $state === '') {
			return null;
		}

		return $state;
	}//end stateOf()

	/**
	 * The schema's lifecycle declaration, when it has one with states.
	 *
	 * @param Schema $schema The object's schema.
	 *
	 * @return array<string, mixed>|null The `x-openregister-lifecycle` block.
	 */
	private static function lifecycleOf(Schema $schema): ?array {
		$lifecycle = (($schema->getConfiguration() ?? [])['x-openregister-lifecycle'] ?? null);
		if (is_array($lifecycle) === false || is_array($lifecycle['states'] ?? null) === false) {
			return null;
		}

		return $lifecycle;
	}//end lifecycleOf()

	/**
	 * Whether a state's block is switched on and declares `refusesDelete: true`.
	 *
	 * @param mixed $block The state's block.
	 *
	 * @return bool
	 *
	 * @phpstan-assert-if-true array<string, mixed> $block
	 */
	private static function refusesDelete(mixed $block): bool {
		return is_array($block) === true && ($block['enabled'] ?? true) !== false && ($block[self::REFUSES_DELETE] ?? false) === true;
	}//end refusesDelete()

	/**
	 * The block's own refusal message, else the default naming the state.
	 *
	 * @param array<string, mixed> $block The state's block.
	 * @param string               $state The state.
	 *
	 * @return string
	 */
	private static function messageOf(array $block, string $state): string {
		$message = ($block[self::REFUSES_DELETE_MESSAGE] ?? null);
		if (is_string($message) === false || $message === '') {
			return sprintf('An object in state "%s" cannot be deleted.', $state);
		}

		return $message;
	}//end messageOf()
}//end class
