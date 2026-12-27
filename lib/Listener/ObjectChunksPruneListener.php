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
 * @spec openspec/changes/object-delete-drops-chunks/specs/text-extraction/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Listener;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectDeletedEvent;
use OCA\OpenRegister\Kernel\Contracts\ChunkMapperInterface;
use OCA\OpenRegister\Listener\Support\HandlesObjectDeletion;
use OCP\EventDispatcher\IEventListener;
use Psr\Log\LoggerInterface;

/**
 * Removes the content-search chunks of a permanently deleted object.
 *
 * @template-implements IEventListener<ObjectDeletedEvent>
 */
final class ObjectChunksPruneListener implements IEventListener {
	use HandlesObjectDeletion;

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
	 * Delete every chunk of the object by its uuid.
	 *
	 * @param ObjectEntity $object The deleted object.
	 * @param string       $uuid   Its uuid.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/object-delete-drops-chunks/specs/text-extraction/spec.md
	 *
	 * @SuppressWarnings(PHPMD.UnusedPrivateMethod) Called by the HandlesObjectDeletion trait.
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter) HandlesObjectDeletion calls this hook with the object and its uuid; pruning needs the uuid only.
	 */
	#[\Override]
	private function onObjectDeleted(ObjectEntity $object, string $uuid): void {
		$this->chunks->deleteByObjectUuid(objectUuid: $uuid);
	}//end onObjectDeleted()

	/**
	 * Log the skipped prune; the deletion itself stands.
	 *
	 * @param \Throwable $error The failure.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/object-delete-drops-chunks/specs/text-extraction/spec.md
	 *
	 * @SuppressWarnings(PHPMD.UnusedPrivateMethod) Called by the HandlesObjectDeletion trait.
	 */
	#[\Override]
	private function onDeletionFailure(\Throwable $error): void {
		$this->logger->debug(
			sprintf('[ObjectChunksPruneListener] prune skipped: %s', $error->getMessage())
		);
	}//end onDeletionFailure()
}//end class
