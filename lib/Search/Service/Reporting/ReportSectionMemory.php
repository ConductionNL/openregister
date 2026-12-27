<?php

/**
 * The group keys and set sizes a report's keyed sections leave for later sections.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Search\Service\Reporting
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-a-report-section-may-be-limited-to-the-members-of-another-section
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Service\Reporting;

/**
 * One report generation's memory of its keyed sections: a section with a
 * `key` records its group keys and set sizes, and a later section whose
 * `within` names that key is limited to those groups.
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-a-report-section-may-be-limited-to-the-members-of-another-section
 */
final class ReportSectionMemory {

	/**
	 * Constructor.
	 *
	 * @param ReportSectionWithin $within Limits a section to an earlier one's groups and reads its keys.
	 */
	public function __construct(
		private readonly ReportSectionWithin $within = new ReportSectionWithin(),
	) {
	}//end __construct()

	/**
	 * Group keys per section key.
	 *
	 * @var array<string, list<string>>
	 */
	private array $keys = [];

	/**
	 * Set sizes per section key: `within` (the group keys) and `groups`.
	 *
	 * @var array<string, array{within: int, groups: int}>
	 */
	private array $sets = [];

	/**
	 * The resolved section limited to the groups of the section its `within`
	 * names; a section without `within` comes back unchanged.
	 *
	 * @param array<string, mixed> $section The section's definition.
	 * @param array<string, mixed> $current The resolved section.
	 *
	 * @return array<string, mixed> The resolved section, limited when asked.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-a-report-section-may-be-limited-to-the-members-of-another-section
	 */
	public function limit(array $section, array $current): array {
		if (is_string($section['within'] ?? null) === true) {
			$current['data'] = $this->within->limited(data: $current['data'], keys: ($this->keys[$section['within']] ?? []));
		}

		return $current;
	}//end limit()

	/**
	 * Remember a keyed section's group keys and set sizes; a section without
	 * a `key` is not remembered.
	 *
	 * @param array<string, mixed> $section The section's definition.
	 * @param array<string, mixed> $current The resolved (and limited) section.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-a-report-section-may-be-limited-to-the-members-of-another-section
	 */
	public function record(array $section, array $current): void {
		if (is_string($section['key'] ?? null) === false) {
			return;
		}

		$key = $section['key'];
		$this->keys[$key] = $this->within->keysOf(data: $current['data']);
		$this->sets[$key] = ['within' => count($this->keys[$key]), 'groups' => count((array)($current['data']['groups'] ?? []))];
	}//end record()

	/**
	 * The set sizes recorded so far, by section key.
	 *
	 * @return array<string, array{within: int, groups: int}>
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-a-report-section-may-be-limited-to-the-members-of-another-section
	 */
	public function sets(): array {
		return $this->sets;
	}//end sets()
}//end class
