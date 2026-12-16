<?php

/**
 * OpenRegister Archival Overview Service
 *
 * Gathers what an archivist works on into one answer: the destruction lists,
 * the records under a legal hold, the e-Depot transfers and the selection list
 * in force. It only reads; every change goes through the endpoints that exist
 * for it.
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

/**
 * Reads the archiving work for the Archival page.
 *
 * Each tab is read by its own section: the destruction lists, the records
 * under a legal hold, the e-Depot transfers and the selection lists.
 *
 * @spec openspec/specs/archival-destruction-workflow/spec.md
 */
class ArchivalOverviewService {

	/**
	 * Constructor.
	 *
	 * @param ArchivalDestructionOverview   $destruction Reads the destruction lists.
	 * @param ArchivalRetentionOverview     $retention   Reads the legal holds and draws up a list.
	 * @param ArchivalTransferOverview      $transfers   Reads the e-Depot transfer lists.
	 * @param ArchivalSelectionListOverview $selection   Reads the stored selection lists.
	 */
	public function __construct(
		private readonly ArchivalDestructionOverview $destruction,
		private readonly ArchivalRetentionOverview $retention,
		private readonly ArchivalTransferOverview $transfers,
		private readonly ArchivalSelectionListOverview $selection,
	) {
	}//end __construct()

	/**
	 * The whole overview.
	 *
	 * @return array<string, mixed> The counts, the rows per tab and the two fact cards.
	 *
	 * @spec openspec/specs/archival-destruction-workflow/spec.md#requirement-the-archiving-work-has-one-overview-read-req-aov-001
	 */
	public function overview(): array {
		$configured = $this->destruction->isConfigured();
		$lists = [];
		if ($configured === true) {
			$lists = $this->destruction->rows();
		}

		$facts = $this->overviewFacts(lists: $lists);

		return ['configured' => $configured, 'counts' => $this->overviewCounts(facts: $facts)] + $this->overviewSections(facts: $facts);
	}//end overview()

	/**
	 * What the overview is drawn from: the destruction lists, the legal holds, the transfers and the selection list.
	 *
	 * @param array<int, array<string, mixed>> $lists The destruction lists, none when destruction is not configured.
	 *
	 * @return array{lists: array, held: array, transfers: array, selection: array} The facts.
	 */
	private function overviewFacts(array $lists): array {
		return [
			'lists'     => $lists,
			'held'      => $this->retention->legalHolds(),
			'transfers' => $this->transfers->rows(),
			'selection' => $this->selection->read(),
		];
	}//end overviewFacts()

	/**
	 * The overview's counts.
	 *
	 * @param array{lists: array, held: array, transfers: array, selection: array} $facts What the overview is drawn from.
	 *
	 * @return array<string, int> The counts.
	 */
	private function overviewCounts(array $facts): array {
		return [
			'destructionLists' => count($facts['lists']),
			'awaitingApproval' => $this->destruction->awaitingApproval(lists: $facts['lists']),
			'legalHolds' => count($facts['held']['rows']),
			'transfers' => count($facts['transfers']),
			'selectionListVersions' => $facts['selection']['versionCount'],
		];
	}//end overviewCounts()

	/**
	 * The overview's sections, after its counts.
	 *
	 * @param array{lists: array, held: array, transfers: array, selection: array} $facts What the overview is drawn from.
	 *
	 * @return array<string, mixed> The sections.
	 */
	private function overviewSections(array $facts): array {
		return [
			'destructionLists' => $facts['lists'],
			'heldOffLists' => $this->destruction->heldOffLists(lists: $facts['lists']),
			'legalHolds' => $facts['held']['rows'],
			'legalHoldsTruncated' => $facts['held']['truncated'],
			'transfers' => $facts['transfers'],
			'edepot' => $this->transfers->facts(transfers: $facts['transfers']),
			'selectionList' => $facts['selection']['inUse'],
			'selectionListVersions' => $facts['selection']['versions'],
		];
	}//end overviewSections()

	/**
	 * Draw up a destruction list now from every record the daily sweep would put on one.
	 *
	 * The same rule as the sweep: eligible today and not already on an open list.
	 *
	 * @return array{list: array<string, mixed>|null, refused: array<int, array<string, string>>} The new
	 *               list, or null when nothing may be destroyed now.
	 *
	 * @throws \InvalidArgumentException When no destruction list register is configured.
	 *
	 * @spec openspec/specs/archival-destruction-workflow/spec.md#requirement-a-destruction-list-can-be-drawn-up-from-the-page-req-aov-003
	 */
	public function drawUpList(): array {
		return $this->retention->drawUpList();
	}//end drawUpList()
}//end class
