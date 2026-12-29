<?php

/**
 * GitHubRepoPaths: which repository paths a GitHub read wants, and which paths leave the repository.
 *
 * A read names exact paths and prefixes ending in `/`; an empty list wants
 * every file. A path that is empty, carries a NUL byte or a backslash, or has
 * an empty, `.` or `..` segment is never wanted and never fetched. Split out
 * of {@see GitHubRepoReader} so the reader keeps the fetching.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Config
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/apphost-store-plane/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Config;

/**
 * Path rules for repository reads.
 *
 * @spec openspec/specs/apphost-store-plane/spec.md
 */
final class GitHubRepoPaths {

	/**
	 * Path segments that would leave the repository or name nothing.
	 *
	 * @var array<int, string>
	 */
	private const FORBIDDEN_SEGMENTS = ['', '.', '..'];

	/**
	 * A predicate over repository paths: exact paths, and prefixes ending in `/`; [] matches all.
	 *
	 * @param array<int, string> $paths The wanted paths and prefixes.
	 *
	 * @return callable(string): bool
	 *
	 * @spec openspec/specs/apphost-store-plane/spec.md
	 */
	public function matcher(array $paths): callable {
		$wanted = array_values(array_filter(array_map(static fn ($path): string => ltrim(trim((string)$path), '/'), $paths)));

		return function (string $path) use ($wanted): bool {
			if ($this->segments(path: $path) === null) {
				return false;
			}

			return $wanted === [] || $this->matchesAny(path: $path, wanted: $wanted);
		};
	}//end matcher()

	/**
	 * Whether a path equals one of the wanted paths or lies below one of the wanted prefixes.
	 *
	 * @param string             $path   The repository path.
	 * @param array<int, string> $wanted Exact paths, and prefixes ending in `/`.
	 *
	 * @return bool
	 */
	private function matchesAny(string $path, array $wanted): bool {
		foreach ($wanted as $entry) {
			if ($path === $entry || $this->isBelowPrefix(path: $path, prefix: $entry) === true) {
				return true;
			}
		}

		return false;
	}//end matchesAny()

	/**
	 * Whether a wanted entry is a prefix (it ends in `/`) and the path lies below it.
	 *
	 * @param string $path   The repository path.
	 * @param string $prefix The wanted entry.
	 *
	 * @return bool
	 */
	private function isBelowPrefix(string $path, string $prefix): bool {
		return str_ends_with($prefix, '/') === true && str_starts_with($path, $prefix) === true;
	}//end isBelowPrefix()

	/**
	 * The segments of a repository-relative path, or null when it is empty or leaves the repository.
	 *
	 * @param string $path The path.
	 *
	 * @return array<int, string>|null
	 *
	 * @spec openspec/specs/apphost-store-plane/spec.md
	 */
	public function segments(string $path): ?array {
		if ($this->hasForbiddenCharacters(path: $path) === true) {
			return null;
		}

		$segments = explode('/', ltrim($path, '/'));
		foreach ($segments as $segment) {
			if (in_array($segment, self::FORBIDDEN_SEGMENTS, true) === true) {
				return null;
			}
		}

		return $segments;
	}//end segments()

	/**
	 * Whether a path is empty or carries a NUL byte or a backslash.
	 *
	 * @param string $path The path.
	 *
	 * @return bool
	 */
	private function hasForbiddenCharacters(string $path): bool {
		return $path === '' || str_contains($path, "\0") === true || str_contains($path, '\\') === true;
	}//end hasForbiddenCharacters()
}//end class
