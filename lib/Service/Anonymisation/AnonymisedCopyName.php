<?php

/**
 * OpenRegister AnonymisedCopyName
 *
 * The file name of an anonymised copy and of the original it was made from.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Anonymisation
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

namespace OCA\OpenRegister\Service\Anonymisation;

/**
 * Maps an original's file name to its anonymised copy's and back.
 *
 * A class of static functions and nothing else (split out of
 * OriginalCustodyService so file handlers reach it without static access to a
 * service with collaborators).
 *
 * @spec openspec/specs/redaction-output-guarantee/spec.md#requirement-the-unredacted-originals-custody-is-stated-and-its-deletion-scheduled-req-rrs-005
 * @spec openspec/changes/openregister-legacy-quality-cleanup/tasks.md#task-3.2
 */
final class AnonymisedCopyName {

	/**
	 * The suffix an anonymised copy carries before its extension.
	 */
	public const SUFFIX = '_anonymized';

	/**
	 * Whether a file name is an anonymised copy's.
	 *
	 * @param string $name The file name.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/redaction-output-guarantee/spec.md#requirement-the-unredacted-originals-custody-is-stated-and-its-deletion-scheduled-req-rrs-005
	 */
	public static function isCopy(string $name): bool {
		return self::originalNameFor(copyName: $name) !== null;
	}//end isCopy()

	/**
	 * The original's name for an anonymised copy's name, or null when the
	 * name is not a copy's (`besluit_anonymized.pdf` → `besluit.pdf`).
	 *
	 * @param string $copyName The copy's name.
	 *
	 * @return string|null
	 *
	 * @spec openspec/specs/redaction-output-guarantee/spec.md#requirement-the-unredacted-originals-custody-is-stated-and-its-deletion-scheduled-req-rrs-005
	 */
	public static function originalNameFor(string $copyName): ?string {
		$extension = pathinfo($copyName, PATHINFO_EXTENSION);
		$base      = pathinfo($copyName, PATHINFO_FILENAME);
		if (str_ends_with($base, self::SUFFIX) === false || $base === self::SUFFIX) {
			return null;
		}

		$original = substr($base, 0, -strlen(self::SUFFIX));
		if ($extension !== '') {
			$original .= '.' . $extension;
		}

		return $original;
	}//end originalNameFor()

	/**
	 * The copy's name for an original's name (`besluit.pdf` → `besluit_anonymized.pdf`).
	 *
	 * @param string $originalName The original's name.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/redaction-output-guarantee/spec.md#requirement-the-unredacted-originals-custody-is-stated-and-its-deletion-scheduled-req-rrs-005
	 */
	public static function copyNameFor(string $originalName): string {
		$extension = pathinfo($originalName, PATHINFO_EXTENSION);
		$copy      = pathinfo($originalName, PATHINFO_FILENAME) . self::SUFFIX;
		if ($extension !== '') {
			$copy .= '.' . $extension;
		}

		return $copy;
	}//end copyNameFor()
}//end class
