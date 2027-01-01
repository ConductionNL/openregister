<?php

/**
 * OpenRegister DestructionListTally
 *
 * What a carried-out destruction list destroyed, counted for its certificate
 * (verklaring van vernietiging): per schema and classificatie, and the
 * selectielijst sources the entries were appraised under.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Archival
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/archival-destruction-workflow/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Archival;

/**
 * Counts a destruction list's entries for its certificate; stateless.
 *
 * @spec openspec/specs/archival-destruction-workflow/spec.md
 */
final class DestructionListTally {
		/**
	 * The destroyed objects counted per schema and classificatie.
	 *
	 * @param array $destructionList The destruction list data
	 *
	 * @return array<int, array{schema: mixed, classification: mixed, count: int}> One group per schema and classificatie
	 *
	 * @spec openspec/specs/archival-destruction-workflow/spec.md
	 */
	public function groupedBySchema(array $destructionList): array {
		$grouped = [];
		foreach ($destructionList['objects'] ?? [] as $obj) {
			$key = ($obj['schema'] ?? 'unknown') . '/' . ($obj['classification'] ?? 'unknown');
			if (isset($grouped[$key]) === false) {
				$grouped[$key] = [
					'schema' => $obj['schema'] ?? 'unknown',
					'classification' => $obj['classification'] ?? 'unknown',
					'count' => 0,
				];
			}

			$grouped[$key]['count']++;
		}

		return array_values($grouped);
	}//end groupedBySchema()

		/**
	 * Extract selectielijst bron references from a destruction list.
	 *
	 * @param array $destructionList The destruction list data
	 *
	 * @return string[] Unique selectielijst bron references
	 *
	 * @spec openspec/specs/archival-destruction-workflow/spec.md
	 */
	public function selectionListSources(array $destructionList): array {
		$bronnen = [];
		foreach ($destructionList['objects'] ?? [] as $obj) {
			$source = $obj['selectielijstBron'] ?? null;
			if ($source !== null) {
				$bronnen[] = $source;
			}
		}

		return array_values(array_unique($bronnen));
	}//end selectionListSources()
}//end class
