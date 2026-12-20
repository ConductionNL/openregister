<?php

/**
 * OpenRegister task note parameters
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/specs/flow-tasks/spec.md#requirement-every-lifecycle-verb-is-authorized-fail-closed
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectNotesQuery;

/**
 * What a task notes request asks for: the page of notes, or the message of a note.
 *
 * @spec openspec/specs/flow-tasks/spec.md#requirement-every-lifecycle-verb-is-authorized-fail-closed
 */
final class TaskNoteParams {

	/**
	 * Constructor.
	 *
	 * @param array<string, mixed> $params The request parameters.
	 */
	public function __construct(
		private readonly array $params,
	) {
	}//end __construct()

	/**
	 * The notes page of a task: `limit` (50 by default) and `offset` (0 by default).
	 *
	 * @param string $objectUuid The task's uuid.
	 *
	 * @return ObjectNotesQuery The query.
	 *
	 * @spec openspec/specs/flow-tasks/spec.md#requirement-every-lifecycle-verb-is-authorized-fail-closed
	 */
	public function notesQuery(string $objectUuid): ObjectNotesQuery {
		$page = new ListQuery(limit: (int)($this->params['limit'] ?? 50), offset: (int)($this->params['offset'] ?? 0));

		return new ObjectNotesQuery(objectUuid: $objectUuid, page: $page);
	}//end notesQuery()

	/**
	 * The note body the request carries, or null when it says nothing.
	 *
	 * A whitespace-only message is nothing: it is stored as a comment that
	 * renders blank, which reads on the task as a note somebody wrote and
	 * the page failed to show.
	 *
	 * @return string|null The message, or null.
	 *
	 * @spec openspec/specs/flow-tasks/spec.md#requirement-every-lifecycle-verb-is-authorized-fail-closed
	 */
	public function message(): ?string {
		$message = trim((string)($this->params['message'] ?? ''));
		if ($message === '') {
			return null;
		}

		return $message;
	}//end message()
}//end class
