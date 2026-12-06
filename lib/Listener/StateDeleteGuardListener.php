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

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Event\ObjectDeletingEvent;
use OCA\OpenRegister\Listener\Support\ConflictVeto;
use OCA\OpenRegister\Listener\Support\EventSchemaLookup;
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
	public function handle(Event $event): void {
		// The retention machinery destroys on the date, as for a locked or an
		// archived object: evidence is kept for its term, not for ever.
		if (($event instanceof ObjectDeletingEvent) === false || $this->retention->isRunning() === true) {
			return;
		}

		$object = $event->getObject();
		$schemaId = (string)$object->getSchema();
		if ($schemaId === '') {
			return;
		}

		try {
			$schema = $this->lookup->catalog->schemas()->find(id: $schemaId);
		} catch (Throwable $e) {
			// No schema, no declaration: the other delete guards still run.
			$this->lookup->logger->debug(
				message: '[StateDeleteGuardListener] No schema for ' . (string)$object->getUuid() . ': ' . $e->getMessage(),
				context: ['file' => __FILE__, 'line' => __LINE__]
			);
			return;
		}

		$block = self::refusingBlock(schema: $schema, data: ($object->getObject() ?? []));
		if ($block === null) {
			return;
		}

		$this->vetoAsConflict(
			event: $event,
			refusal: ['code' => self::ERROR_CODE, 'message' => $block['message']],
			detail: ['state' => $block['state'], 'uuid' => $object->getUuid()]
		);
	}//end handle()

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
		$lifecycle = (($schema->getConfiguration() ?? [])['x-openregister-lifecycle'] ?? null);
		if (is_array($lifecycle) === false || is_array($lifecycle['states'] ?? null) === false) {
			return null;
		}

		$state = ($data[(string)($lifecycle['field'] ?? '')] ?? null);
		if (is_string($state) === false || $state === '') {
			return null;
		}

		$block = ($lifecycle['states'][$state] ?? null);
		if (is_array($block) === false || ($block['enabled'] ?? true) === false || ($block[self::REFUSES_DELETE] ?? false) !== true) {
			return null;
		}

		return ['state' => $state, 'message' => self::messageOf(block: $block, state: $state)];
	}//end refusingBlock()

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
