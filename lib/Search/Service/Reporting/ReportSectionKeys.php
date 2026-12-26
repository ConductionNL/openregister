<?php

/**
 * The group keys and set sizes the sections of one render have produced so far.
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
 * @spec openspec/changes/report-section-within/specs/rapportage-bi-export/spec.md#requirement-a-report-section-may-be-limited-to-the-members-of-another-section
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Service\Reporting;

/**
 * Per render: limits a `within` section to the keys of the section it names, and remembers
 * the keys and group count of every section that has a `key`, for WITHIN and GROUPS metrics.
 *
 * @spec openspec/changes/report-section-within/specs/rapportage-bi-export/spec.md#requirement-a-report-section-may-be-limited-to-the-members-of-another-section
 */
final class ReportSectionKeys {

	/**
	 * The ordering and limiting rules.
	 *
	 * @var ReportSectionWithin
	 */
	private readonly ReportSectionWithin $within;

	/**
	 * The group keys of each keyed section computed so far.
	 *
	 * @var array<string, list<string>>
	 */
	private array $keys = [];

	/**
	 * The size of each keyed section's key set and its number of groups.
	 *
	 * @var array<string, array{within: int, groups: int}>
	 */
	private array $sets = [];

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->within = new ReportSectionWithin();
	}//end __construct()

	/**
	 * The positions of the sections in the order they are computed.
	 *
	 * @param array<int, array<string, mixed>> $sections The template's sections.
	 *
	 * @return list<int>
	 *
	 * @throws \InvalidArgumentException When a `within` names no grouped section, or sections name each other.
	 *
	 * @spec openspec/changes/report-section-within/specs/rapportage-bi-export/spec.md#requirement-a-report-section-may-be-limited-to-the-members-of-another-section
	 */
	public function order(array $sections): array {
		return $this->within->computingOrder(sections: $sections);
	}//end order()

	/**
	 * The key set sizes and group counts of the keyed sections computed so far.
	 *
	 * @return array<string, array{within: int, groups: int}>
	 *
	 * @spec openspec/changes/report-section-within/specs/rapportage-bi-export/spec.md#requirement-a-report-section-may-be-limited-to-the-members-of-another-section
	 */
	public function sets(): array {
		return $this->sets;
	}//end sets()

	/**
	 * Limit a computed section to the keys of the section its `within` names, and remember its own keys.
	 *
	 * @param array<string, mixed>                                            $section The section.
	 * @param array{widget: array<string, mixed>, data: array<string, mixed>} $current The section as computed.
	 *
	 * @return array{widget: array<string, mixed>, data: array<string, mixed>} The section, limited when it names a `within`.
	 *
	 * @spec openspec/changes/report-section-within/specs/rapportage-bi-export/spec.md#requirement-a-report-section-may-be-limited-to-the-members-of-another-section
	 */
	public function track(array $section, array $current): array {
		if (is_string($section['within'] ?? null) === true) {
			$current['data'] = $this->within->limited(data: $current['data'], keys: ($this->keys[$section['within']] ?? []));
		}

		if (is_string($section['key'] ?? null) === true) {
			$key = $section['key'];
			$this->keys[$key] = $this->within->keysOf(data: $current['data']);
			$this->sets[$key] = ['within' => count($this->keys[$key]), 'groups' => count((array) ($current['data']['groups'] ?? []))];
		}

		return $current;
	}//end track()
}//end class
