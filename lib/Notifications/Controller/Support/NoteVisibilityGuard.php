<?php

/**
 * OpenRegister note visibility guard
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Notifications\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Notifications\Controller\Support;

use OCA\OpenRegister\Db\ObjectEntity;
use OCP\AppFramework\Http\JSONResponse;

/**
 * Refuses a note visibility the caller may not set, or one it spelled wrong.
 *
 * Split out of NotesController (phpmd CouplingBetweenObjects).
 *
 * @spec openspec/specs/object-interactions/spec.md
 */
final class NoteVisibilityGuard {
	/**
	 * Constructor.
	 *
	 * @param NotesControllerServices $services The notes services.
	 */
	public function __construct(
		private readonly NotesControllerServices $services,
	) {
	}//end __construct()

	/**
	 * Refuse a visibility write the caller may not make, or one it spelled wrong.
	 *
	 * Returns null when the write may proceed, so a call site reads as one
	 * guard clause. The permission asked for is `update` on the object: moving
	 * a note across the counter is a write on the object's audience, not on
	 * the note's text, so the author's own right is not enough.
	 *
	 * @param ObjectEntity $object The object the note hangs on
	 * @param mixed $requested The raw `visibility` value from the payload
	 *
	 * @return JSONResponse|null A 400 or 403 response, or null when the write is allowed
	 *
	 * @spec openspec/changes/timeline-entry-visibility/specs/object-interactions/spec.md
	 */
	public function refusal(ObjectEntity $object, mixed $requested): ?JSONResponse {
		$value = null;
		if (is_string($requested) === true) {
			$value = $requested;
		}

		if ($this->services->visibility->isKnownValue(value: $value) === false) {
			return new JSONResponse(data: ['error' => 'Visibility must be either internal or public'], statusCode: 400);
		}

		if ($this->services->visibility->mayManage(object: $object) === false) {
			$error = 'You do not have permission to set the visibility of this note';
			return new JSONResponse(data: ['error' => $error], statusCode: 403);
		}

		return null;
	}//end refusal()
}//end class
