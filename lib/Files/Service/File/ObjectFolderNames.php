<?php

/**
 * ObjectFolderNames: path segments and names inside an object's folder.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Files\Service\File
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/file-actions/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Files\Service\File;

use InvalidArgumentException;

/**
 * Refuses a relative path or a single name that could leave, or cannot live in, an object folder.
 *
 * @spec openspec/specs/file-actions/spec.md
 */
final class ObjectFolderNames {

	/**
	 * Characters a single name may not hold: the set FileService::renameFile()
	 * refuses, so a name accepted here is never refused one call later.
	 *
	 * @var list<string>
	 */
	private const FORBIDDEN_IN_NAME = ['/', '\\', ':', '*', '?', '"', '<', '>', '|', "\0"];

	/**
	 * Split a relative path into safe segments.
	 *
	 * Leading and trailing slashes are dropped; anything else that is not a
	 * plain name is refused, before any lookup.
	 *
	 * @param string $path The relative path.
	 *
	 * @return list<string> The segments, outermost first.
	 *
	 * @throws InvalidArgumentException When a segment is empty, `.`, `..`, or holds a backslash or NUL.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	public function segments(string $path): array {
		$trimmed = trim($path, '/');
		if ($trimmed === '') {
			return [];
		}

		$segments = explode('/', $trimmed);
		foreach ($segments as $segment) {
			if (self::isPlainSegment(segment: $segment) === false) {
				throw new InvalidArgumentException(message: 'The path is not a folder of this object', code: ObjectFolderBrowser::BAD_PATH);
			}
		}

		return $segments;
	}//end segments()

	/**
	 * Whether a path segment is a plain name: not empty, `.` or `..`, and without a backslash or NUL.
	 *
	 * @param string $segment The segment.
	 *
	 * @return bool
	 */
	private static function isPlainSegment(string $segment): bool {
		if (in_array($segment, ['', '.', '..'], true) === true) {
			return false;
		}

		return str_contains($segment, '\\') === false && str_contains($segment, "\0") === false;
	}//end isPlainSegment()

	/**
	 * A single name, trimmed, or a refusal.
	 *
	 * @param string $name The name.
	 *
	 * @return string The trimmed name.
	 *
	 * @throws InvalidArgumentException When it is empty, `.`, `..`, or holds a character of FORBIDDEN_IN_NAME.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	public function validName(string $name): string {
		$name = trim($name);
		if ($name === '' || $name === '.' || $name === '..') {
			throw new InvalidArgumentException(message: 'A name is required', code: ObjectFolderBrowser::BAD_NAME);
		}

		if (self::holdsForbiddenCharacter(name: $name) === true) {
			throw new InvalidArgumentException(message: 'A name cannot contain / \\ : * ? " < > |', code: ObjectFolderBrowser::BAD_NAME);
		}

		return $name;
	}//end validName()

	/**
	 * Whether a name holds a character of FORBIDDEN_IN_NAME.
	 *
	 * @param string $name The name.
	 *
	 * @return bool
	 */
	private static function holdsForbiddenCharacter(string $name): bool {
		foreach (self::FORBIDDEN_IN_NAME as $character) {
			if (str_contains($name, $character) === true) {
				return true;
			}
		}

		return false;
	}//end holdsForbiddenCharacter()
}//end class
