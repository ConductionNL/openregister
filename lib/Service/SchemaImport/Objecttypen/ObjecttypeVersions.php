<?php

/**
 * OpenRegister Schema Import — ObjecttypeVersions.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\SchemaImport\Objecttypen
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\SchemaImport\Objecttypen;

/**
 * Chooses the version of an objecttype to import: the pinned one, else the latest published one.
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-005
 */
final class ObjecttypeVersions {

	/**
	 * The version to import.
	 *
	 * @param array<int, array<string, mixed>> $versions The objecttype's versions as the API lists them.
	 * @param int|null                         $pinned   The pinned version number, or null.
	 *
	 * @return array<string, mixed>|null The chosen version record, or null when there is none to import.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-005
	 */
	public function choose(array $versions, int|null $pinned): array|null {
		$chosen = null;
		foreach ($versions as $version) {
			if ($this->eligible(version: $version, pinned: $pinned) === false) {
				continue;
			}

			if ($chosen === null || (int) $version['version'] > (int) $chosen['version']) {
				$chosen = $version;
			}
		}

		return $chosen;
	}//end choose()

	/**
	 * The latest published version number, or null when nothing is published.
	 *
	 * @param array<int, array<string, mixed>> $versions The objecttype's versions.
	 *
	 * @return int|null The version number.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-005
	 */
	public function latestPublished(array $versions): ?int {
		$latest = $this->choose(versions: $versions, pinned: null);

		if ($latest === null) {
			return null;
		}

		return (int) $latest['version'];
	}//end latestPublished()

	/**
	 * The browse summary of the versions: number, status and URL, newest first.
	 *
	 * @param array<int, array<string, mixed>> $versions The objecttype's versions.
	 *
	 * @return array<int, array<string, mixed>> The summary rows.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-005
	 */
	public function summary(array $versions): array {
		$rows = [];
		foreach ($versions as $version) {
			if (isset($version['version']) === false) {
				continue;
			}

			$rows[] = ['version' => (int) $version['version'], 'status' => (string) ($version['status'] ?? ''), 'url' => (string) ($version['url'] ?? '')];
		}

		usort($rows, static fn (array $left, array $right): int => ($right['version'] <=> $left['version']));

		return $rows;
	}//end summary()

	/**
	 * Whether a version may be imported: it names the pinned number, or, unpinned, it is published.
	 *
	 * @param array<string, mixed> $version The version record.
	 * @param int|null             $pinned  The pinned number, or null.
	 *
	 * @return bool True when eligible.
	 */
	private function eligible(array $version, ?int $pinned): bool {
		if (isset($version['version']) === false || is_array($version['jsonSchema'] ?? null) === false) {
			return false;
		}

		if ($pinned !== null) {
			return (int) $version['version'] === $pinned;
		}

		return ($version['status'] ?? '') === 'published';
	}//end eligible()

}//end class
