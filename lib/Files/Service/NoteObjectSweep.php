<?php

/**
 * Walks every note on an OpenRegister object.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Files\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/object-interactions/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Files\Service;

use OCP\Comments\ICommentsManager;
use OCP\Comments\IComment;

/**
 * Names every note on an object, page by page, so their histories can go with them.
 *
 * @spec openspec/specs/object-interactions/spec.md
 */
class NoteObjectSweep {

	/**
	 * How many notes are read per page when every note on an object is walked.
	 *
	 * `deleteNotesForObject()` has to name the comments before they go, and
	 * `getForObject()` is paged, so an object with four hundred notes would
	 * otherwise leave three hundred and fifty histories behind.
	 *
	 * @var integer
	 */
	private const SWEEP_PAGE = 100;

	/**
	 * Constructor.
	 *
	 * @param ICommentsManager $commentsManager The comments the notes are stored as.
	 */
	public function __construct(
		private readonly ICommentsManager $commentsManager,
	) {
	}//end __construct()

	/**
	 * Every note id on an object, walked page by page.
	 *
	 * @param string $objectUuid The UUID of the OpenRegister object
	 *
	 * @return int[] The note ids
	 *
	 * @spec openspec/specs/object-interactions/spec.md
	 */
	public function noteIds(string $objectUuid): array {
		$ids = [];
		$offset = 0;

		do {
			$page = $this->idsOnPage(objectUuid: $objectUuid, offset: $offset);
			$ids = array_merge($ids, $page);
			$offset += self::SWEEP_PAGE;
			$fullPage = (count($page) === self::SWEEP_PAGE);
		} while ($fullPage === true);

		return $ids;
	}//end noteIds()

	/**
	 * The note ids on one sweep page of an object.
	 *
	 * @param string $objectUuid The UUID of the OpenRegister object
	 * @param int    $offset     The first note of the page.
	 *
	 * @return int[] The note ids
	 */
	private function idsOnPage(string $objectUuid, int $offset): array {
		$comments = $this->commentsManager->getForObject(
			NoteService::OBJECT_TYPE,
			$objectUuid,
			self::SWEEP_PAGE,
			$offset
		);

		return array_map(static fn (IComment $comment): int => (int) $comment->getId(), $comments);
	}//end idsOnPage()
}//end class
