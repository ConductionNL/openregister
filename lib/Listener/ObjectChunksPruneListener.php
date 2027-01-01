<?php

/**
 * A deleted object leaves no content-search chunks behind.
 *
 * Without this, a search for a word only a deleted object held keeps finding
 * its text. The chunks are removed by the object's uuid, which is unique across
 * register and schema tables, so a second object that shares the numeric id
 * keeps its own chunks.
 *
 * Best-effort: a failure to prune never blocks the deletion path.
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
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/text-extraction/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Listener;

use OCA\OpenRegister\Event\ObjectDeletedEvent;
use OCA\OpenRegister\Kernel\Contracts\ChunkMapperInterface;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use Psr\Log\LoggerInterface;

/**
 * Removes the content-search chunks of a permanently deleted object.
 *
 * @template-implements IEventListener<ObjectDeletedEvent>
 *
 * @spec openspec/specs/text-extraction/spec.md
 */
final class ObjectChunksPruneListener implements IEventListener {
	/**
	 * Constructor.
	 *
	 * @param ChunkMapperInterface $chunks The chunk store.
	 * @param LoggerInterface      $logger PSR logger.
	 */
	public function __construct(
		private readonly ChunkMapperInterface $chunks,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Delete every chunk of a permanently deleted object by its uuid.
	 *
	 * A soft delete keeps them, so a restored object stays searchable. A failure
	 * is logged and never reaches the deletion.
	 *
	 * @param Event $event The dispatched event.
	 *
	 * @return void
	 *
	 * @listener-placement inline correctness — one delete by the indexed source uuid, so no search sees the text
	 *   of an object that is already gone; it is bounded by that object's own chunks.
	 *
	 * @spec openspec/specs/text-extraction/spec.md
	 */
	#[\Override]
	public function handle(Event $event): void {
		$uuid = $this->permanentlyDeletedUuid(event: $event);
		if ($uuid === null) {
			return;
		}

		try {
			$this->chunks->deleteByObjectUuid(objectUuid: $uuid);
		} catch (\Throwable $e) {
			$this->logger->warning(
				sprintf('[ObjectChunksPruneListener] chunks of %s not pruned: %s', $uuid, $e->getMessage())
			);
		}
	}//end handle()

	/**
	 * The uuid of an object that was deleted for good, or null for any other event, a soft delete or a missing uuid.
	 *
	 * @param Event $event The dispatched event.
	 *
	 * @return string|null The uuid.
	 */
	private function permanentlyDeletedUuid(Event $event): ?string {
		if (($event instanceof ObjectDeletedEvent) === false || $event->isSoft() === true) {
			return null;
		}

		$uuid = (string)($event->getObject()->getUuid() ?? '');
		if ($uuid === '') {
			return null;
		}

		return $uuid;
	}//end permanentlyDeletedUuid()
}//end class
