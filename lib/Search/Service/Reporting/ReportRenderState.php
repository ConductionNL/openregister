<?php

/**
 * What a report render knows about the sections it has computed so far.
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
 * @spec openspec/changes/report-section-keep-groups/specs/rapportage-bi-export/spec.md#requirement-a-grouped-report-section-keeps-only-the-groups-that-reach-a-figure
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Service\Reporting;

/**
 * Orders a template's sections, limits each computed section by `within` and `keep`,
 * and remembers the group keys, group counts and totals later sections read.
 *
 * @spec openspec/changes/report-section-keep-groups/specs/rapportage-bi-export/spec.md#requirement-a-grouped-report-section-keeps-only-the-groups-that-reach-a-figure
 */
final class ReportRenderState {

	/**
	 * The group keys of each keyed section.
	 *
	 * @var array<string, list<string>>
	 */
	private array $keys = [];

	/**
	 * The size of each keyed section's key set and its kept groups.
	 *
	 * @var array<string, array{within: int, groups: int}>
	 */
	private array $sets = [];

	/**
	 * The value of each keyed `total` section.
	 *
	 * @var array<string, int|float>
	 */
	private array $totals = [];

	/**
	 * The positions of the sections in the order they are computed.
	 *
	 * @param array<int, array<string, mixed>> $sections The template's sections.
	 *
	 * @return list<int> The positions.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) ReportSectionWithin is a stateless function class.
	 * @throws \InvalidArgumentException When a `within`, expression or `keep` cannot be met.
	 */
	public function order(array $sections): array {
		return ReportSectionWithin::computingOrder(sections: $sections);
	}//end order()

	/**
	 * The sections computed so far, by key, for WITHIN and GROUPS.
	 *
	 * @return array<string, array{within: int, groups: int}>
	 */
	public function sets(): array {
		return $this->sets;
	}//end sets()

	/**
	 * A computed section's data limited by `within` and `keep`, remembered for later sections.
	 *
	 * @param array<string, mixed> $section The section.
	 * @param array<string, mixed> $data    Its data.
	 *
	 * @return array<string, mixed> The data.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) ReportSectionWithin is a stateless function class.
	 * @throws \InvalidArgumentException When a `keep` bound is not a computed total.
	 */
	public function settle(array $section, array $data): array {
		$within = ($section['within'] ?? null);
		if (is_string($within) === true) {
			$data = ReportSectionWithin::limited(data: $data, keys: ($this->keys[$within] ?? []));
		}

		$data = (new ReportSectionKeep(totals: $this->totals))->apply(section: $section, data: $data);
		$this->remember(section: $section, data: $data);

		return $data;
	}//end settle()

	/**
	 * Keep a keyed section's group keys, counts and, for a total, its value.
	 *
	 * @param array<string, mixed> $section The section.
	 * @param array<string, mixed> $data    Its data.
	 *
	 * @return void
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) ReportSectionWithin is a stateless function class.
	 */
	private function remember(array $section, array $data): void {
		$key = ($section['key'] ?? null);
		if (is_string($key) === false) {
			return;
		}

		if ((string)($section['type'] ?? '') === 'total') {
			$this->totals[$key] = ($data['groups'][0]['value'] ?? 0);
		}

		$this->keys[$key] = ReportSectionWithin::keysOf(data: $data);
		$this->sets[$key] = ['within' => count($this->keys[$key]), 'groups' => count((array)($data['groups'] ?? []))];
	}//end remember()
}//end class
