<?php

/**
 * OpenRegister note audience check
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

use OCA\OpenRegister\Notifications\Service\Timeline\TimelineAudience;
use OCA\OpenRegister\Notifications\Service\Timeline\TimelineValidationException;
use OCA\OpenRegister\Notifications\Service\TimelineVisibilityService;
use OCP\AppFramework\Http\JSONResponse;

/**
 * The groups a new note is restricted to, checked against what the instance
 * can resolve and against the visibility the note asks for.
 *
 * @spec openspec/specs/object-interactions/spec.md
 */
final class NoteAudienceCheck {
	/**
	 * Constructor.
	 *
	 * @param NotesControllerServices $services   The notes services; the reader's groups and the visibility rules are used here.
	 * @param string|null             $visibility The visibility the payload asks for, or null when it carries none.
	 */
	public function __construct(
		private readonly NotesControllerServices $services,
		private readonly ?string $visibility,
	) {
	}//end __construct()

	/**
	 * The groups a new note is restricted to, checked, or the refusal.
	 *
	 * The same rules as an entry for named groups: a list of group ids, never
	 * on a public note, and only on an instance that can resolve groups.
	 *
	 * @param array<string, mixed> $data The request parameters.
	 *
	 * @return array{groups: array<int, string>, refusal: JSONResponse|null}
	 *
	 * @spec openspec/specs/object-interactions/spec.md
	 */
	public function of(array $data): array {
		if (self::namesNoGroups(requested: ($data['audienceGroups'] ?? null)) === true) {
			return ['groups' => [], 'refusal' => null];
		}

		$audience = $this->services->audience;
		if ($audience === null || $audience->canRestrict() === false) {
			return self::audienceRefusal(error: 'This instance cannot restrict a note to groups');
		}

		return $this->restrictedAudience(audience: $audience, data: $data);
	}//end of()

	/**
	 * Whether the requested audience names no groups: absent, an empty list or an empty string.
	 *
	 * @param mixed $requested The request's `audienceGroups`.
	 *
	 * @return bool
	 */
	private static function namesNoGroups(mixed $requested): bool {
		return $requested === null || $requested === [] || $requested === '';
	}//end namesNoGroups()

	/**
	 * The groups a note restricted to named groups is for, checked against the payload's visibility.
	 *
	 * @param TimelineAudience     $audience The reader's groups.
	 * @param array<string, mixed> $data     The request parameters, naming at least one group.
	 *
	 * @return array{groups: array<int, string>, refusal: JSONResponse|null}
	 */
	private function restrictedAudience(TimelineAudience $audience, array $data): array {
		try {
			$groups = $audience->fromPayload(value: $data['audienceGroups']);
		} catch (TimelineValidationException $e) {
			return self::audienceRefusal(error: 'audienceGroups must be a list of group ids');
		}

		if ($groups === []) {
			return self::audienceRefusal(error: 'This instance cannot restrict a note to groups');
		}

		if ($this->services->visibility->normalise(value: $this->visibility) === TimelineVisibilityService::PUBLIC_ENTRY) {
			return self::audienceRefusal(error: 'A note for named groups is internal and cannot be public');
		}

		return ['groups' => $groups, 'refusal' => null];
	}//end restrictedAudience()

	/**
	 * An audience that refuses the note.
	 *
	 * @param string $error The reason.
	 *
	 * @return array{groups: array<int, string>, refusal: JSONResponse}
	 */
	private static function audienceRefusal(string $error): array {
		return ['groups' => [], 'refusal' => new JSONResponse(data: ['error' => $error], statusCode: 400)];
	}//end audienceRefusal()
}//end class
