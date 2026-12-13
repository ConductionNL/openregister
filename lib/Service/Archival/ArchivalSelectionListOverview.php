<?php

/**
 * OpenRegister ArchivalSelectionListOverview
 *
 * Reads the stored selection lists for the archival overview, and which one is in force.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Archival
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/archival-destruction-workflow/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Archival;

use OCA\OpenRegister\Kernel\Contracts\Compliance\ArchivalSettingsInterface;
use OCP\IL10N;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Reads the stored selection lists for the archival overview, and which one is in force.
 *
 * @spec openspec/specs/archival-destruction-workflow/spec.md
 */
class ArchivalSelectionListOverview {
	/**
	 * Constructor.
	 *
	 * @param SelectielijstImportService $selectielijst   Reads the stored selection lists.
	 * @param ArchivalSettingsInterface  $settingsHandler Reads the archival settings.
	 * @param IL10N                      $l10n            Translates the labels.
	 * @param LoggerInterface            $logger          Logger.
	 */
	public function __construct(
		private readonly SelectielijstImportService $selectielijst,
		private readonly ArchivalSettingsInterface $settingsHandler,
		private readonly IL10N $l10n,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The selection lists stored here and the one in force.
	 *
	 * @return array{versionCount: int, versions: array<int, array<string, mixed>>, inUse: array<string, mixed>} The versions.
	 *
	 * @spec openspec/specs/archival-destruction-workflow/spec.md#requirement-the-archiving-work-has-one-overview-read-req-aov-001
	 */
	public function read(): array {
		$counts = $this->storedSelectionLists();
		$inUse = $this->selectionListInUse();
		$versions = $this->selectionListVersions(counts: $counts, inUse: $inUse);

		return [
			'versionCount' => count($versions),
			'versions' => $versions,
			'inUse' => $this->currentSelectionList(counts: $counts, inUse: $inUse),
		];
	}//end read()

	/**
	 * The stored selection list versions with their category counts; empty (logged) when unreadable.
	 *
	 * @return array<string|int, int|string> Category count per version.
	 */
	private function storedSelectionLists(): array {
		try {
			return $this->selectielijst->versions();
		} catch (Throwable $e) {
			$this->logger->warning('[ArchivalOverviewService] Could not read the selection lists: ' . $e->getMessage());
			return [];
		}
	}//end storedSelectionLists()

	/**
	 * The selection list version the archival settings put in force.
	 *
	 * @return string|null The version, or null when none is set or the settings are unreadable (logged).
	 */
	private function selectionListInUse(): ?string {
		try {
			$setting = ($this->settingsHandler->getArchivalSettingsOnly()['selectielijstVersion'] ?? null);
		} catch (Throwable $e) {
			$this->logger->warning('[ArchivalOverviewService] Could not read the archival settings: ' . $e->getMessage());
			return null;
		}

		if (is_string($setting) === true && trim($setting) !== '') {
			return trim($setting);
		}

		return null;
	}//end selectionListInUse()

	/**
	 * The stored selection list versions as rows.
	 *
	 * @param array<string|int, int|string> $counts Category count per stored version.
	 * @param string|null                   $inUse  The version in force.
	 *
	 * @return array<int, array<string, mixed>> One row per version.
	 */
	private function selectionListVersions(array $counts, ?string $inUse): array {
		$versions = [];
		foreach ($counts as $version => $categories) {
			$active = ((string) $version === $inUse);
			$versions[] = [
				'version' => (string) $version,
				'categoryCount' => (int) $categories,
				'categories' => $this->l10n->n('%n category', '%n categories', (int) $categories),
				'active' => $active,
				'statusLabel' => $this->selectionListStatusLabel(active: $active),
			];
		}

		return $versions;
	}//end selectionListVersions()

	/**
	 * The label a stored selection list version is shown with.
	 *
	 * @param bool $active Whether it is the version in force.
	 *
	 * @return string The translated label.
	 */
	private function selectionListStatusLabel(bool $active): string {
		if ($active === true) {
			return $this->l10n->t('Active');
		}

		return $this->l10n->t('Stored');
	}//end selectionListStatusLabel()

	/**
	 * The selection list in force, as the fact card shows it.
	 *
	 * @param array<string|int, int|string> $counts Category count per stored version.
	 * @param string|null                   $inUse  The version in force.
	 *
	 * @return array<string, mixed> The card.
	 */
	private function currentSelectionList(array $counts, ?string $inUse): array {
		$current = [
			'version' => $inUse,
			'categoryCount' => (int) ($counts[$inUse] ?? 0),
			'categories' => null,
			'statusLabel' => null,
		];
		if ($inUse !== null) {
			$current['categories'] = $this->l10n->n('%n category', '%n categories', $current['categoryCount']);
			$current['statusLabel'] = $this->l10n->t('Active');
		}

		return $current;
	}//end currentSelectionList()
}//end class
