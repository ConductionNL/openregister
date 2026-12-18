<?php

/**
 * The public timeline, built the first time somebody reads it.
 *
 * WHY IT IS DEFERRED. The note service normalises a note's visibility through
 * the object timeline, the object timeline reads the public half through
 * PublicTimeline, and PublicTimeline reads the public notes through the note
 * service. Built eagerly that is a loop: the container resolved NoteService,
 * then ObjectTimeline, then PublicTimeline, then NoteService again, until PHP
 * ran out of stack. Every request that needed the note service died on it,
 * deleting an object among them (the delete event reaches a listener that
 * holds the note service). Resolving PublicTimeline on the first read breaks
 * the loop without changing what any of the three does.
 *
 * @category Service
 * @package  OCA\OpenRegister\Notifications\Service\Timeline
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec exclude Container wiring; the behaviour is PublicTimeline's.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Notifications\Service\Timeline;

use OCA\OpenRegister\Db\ObjectEntity;
use Psr\Container\ContainerInterface;

/**
 * Hands every read to the PublicTimeline it resolves on first use.
 */
final class DeferredPublicTimeline implements PublicTimelineInterface {

	/**
	 * The timeline, once resolved.
	 *
	 * @var PublicTimelineInterface|null
	 */
	private ?PublicTimelineInterface $timeline = null;

	/**
	 * Constructor.
	 *
	 * @param ContainerInterface $container Resolves PublicTimeline on the first read.
	 */
	public function __construct(
		private readonly ContainerInterface $container,
	) {
	}//end __construct()

	/**
	 * The public entries of one object, as PublicTimeline reads them.
	 *
	 * @param ObjectEntity $object The object whose timeline is read.
	 * @param int          $limit  The most entries to return.
	 *
	 * @return array<int, array<string, mixed>> The projected entries.
	 */
	#[\Override]
	public function forObject(ObjectEntity $object, int $limit = 50): array {
		if ($this->timeline === null) {
			$this->timeline = $this->container->get(PublicTimeline::class);
		}

		return $this->timeline->forObject(object: $object, limit: $limit);
	}//end forObject()
}//end class
