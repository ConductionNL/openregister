<?php

/**
 * OpenRegister SchemaChangeNote
 *
 * An administrator's note on a breaking schema change: plain text, at most 500 characters.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Schema
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/openregister-legacy-quality-cleanup/tasks.md#task-3.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Schema;

use InvalidArgumentException;

/**
 * Validates the note that comes with an acknowledged breaking change.
 *
 * A class of static functions and nothing else (split out of
 * SchemaChangeNoticeService so callers reach it without static access to a
 * service with collaborators).
 *
 * @spec openspec/specs/schema-migration/spec.md#requirement-an-acknowledged-breaking-change-tells-the-people-who-build-on-the-schema
 * @spec openspec/changes/openregister-legacy-quality-cleanup/tasks.md#task-3.2
 */
final class SchemaChangeNote {

	/**
	 * The longest note an administrator may add, in characters.
	 */
	public const MAX = 500;

	/**
	 * Validate the administrator's note: plain text, at most 500 characters.
	 *
	 * @param mixed $note The submitted note.
	 *
	 * @return string|null The note, or null when none was given.
	 *
	 * @throws InvalidArgumentException When it is not a text or too long.
	 *
	 * @spec openspec/specs/schema-migration/spec.md#requirement-an-acknowledged-breaking-change-tells-the-people-who-build-on-the-schema
	 */
	public static function of(mixed $note): string|null {
		if ($note === null) {
			return null;
		}

		if (is_string($note) === false) {
			throw new InvalidArgumentException('changeNotice must be a text.');
		}

		$text = trim(strip_tags($note));
		if ($text === '') {
			return null;
		}

		return self::withinMax(text: $text);
	}//end of()

	/**
	 * Refuse a note longer than the maximum.
	 *
	 * @param string $text The trimmed, tag-free note.
	 *
	 * @return string The same note.
	 *
	 * @throws InvalidArgumentException When it is longer than MAX characters.
	 */
	private static function withinMax(string $text): string {
		if (mb_strlen($text) > self::MAX) {
			throw new InvalidArgumentException(sprintf('changeNotice may be at most %s characters.', (string)self::MAX));
		}

		return $text;
	}//end withinMax()
}//end class
