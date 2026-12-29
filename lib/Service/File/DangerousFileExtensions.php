<?php

/**
 * OpenRegister DangerousFileExtensions
 *
 * The file extensions that are never accepted as uploads.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Service
 * @package   OCA\OpenRegister
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/openregister
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\File;

/**
 * The one list of executable and script file extensions that uploads refuse.
 *
 * Shared by the file upload validation (FileValidationHandler) and the file
 * property upload guard (FilePropertyParts), so both refuse the same set.
 *
 * @spec openspec/specs/file-actions/spec.md
 */
final class DangerousFileExtensions {

	/**
	 * Dangerous executable extensions to block, lower case, without the dot, read once per
	 * process from dangerous-file-extensions.json beside this class. The file groups them:
	 * Windows and Unix executables, scripts and code, containers and packages, macOS, Android
	 * and other dangerous formats; this list is the groups in that order.
	 *
	 * @return list<string>
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	public static function all(): array {
		static $all = null;
		if ($all === null) {
			$groups = json_decode((string) file_get_contents(__DIR__ . '/dangerous-file-extensions.json'), true, 4, JSON_THROW_ON_ERROR);
			$all    = array_merge(...array_values($groups));
		}

		return $all;
	}//end all()
}//end class
