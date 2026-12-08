<?php

/**
 * OpenRegister SchemaChangeNote
 *
 * The administrator's note on a breaking-change notice, validated.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Schema
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/schema-breaking-change-notice/specs/schema-migration/spec.md#requirement-an-acknowledged-breaking-change-tells-the-people-who-build-on-the-schema
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Schema;

use InvalidArgumentException;

/**
 * The administrator's note on a breaking-change notice, validated.
 *
 * A pure function with no state and no collaborators, reached by name from the
 * notice job (listed in phpmd.xml StaticAccess). Split out of
 * SchemaChangeNoticeService, which sends the notice and whose note() delegates
 * here; the limit stays self::NOTE_MAX.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Schema
 *
 * @spec openspec/changes/schema-breaking-change-notice/specs/schema-migration/spec.md#requirement-an-acknowledged-breaking-change-tells-the-people-who-build-on-the-schema
 * @spec openspec/changes/openregister-legacy-quality-cleanup/tasks.md
 */
final class SchemaChangeNote {

	/**
	 * The longest note, in characters.
	 *
	 * @var int
	 */
	public const NOTE_MAX = 500;

	/**
	 * Validate the administrator's note: plain text, at most 500 characters.
	 *
	 * @param mixed $note The submitted note.
	 *
	 * @return string|null The note, or null when none was given.
	 *
	 * @throws InvalidArgumentException When it is not a text or too long.
	 *
	 * @spec openspec/changes/schema-breaking-change-notice/specs/schema-migration/spec.md#requirement-an-acknowledged-breaking-change-tells-the-people-who-build-on-the-schema
	 * @spec openspec/changes/openregister-legacy-quality-cleanup/tasks.md
	 */
	public static function of(mixed $note): ?string {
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

		if (mb_strlen($text) > self::NOTE_MAX) {
			throw new InvalidArgumentException(sprintf('changeNotice may be at most %d characters.', self::NOTE_MAX));
		}

		return $text;
	}//end of()
}//end class
