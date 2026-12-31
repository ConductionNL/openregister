<?php

/**
 * OpenRegister ArchivalRetentionOverview
 *
 * Reads the records under a legal hold for the archival overview, and draws up a destruction list of the records the daily sweep would put on one.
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

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\RetentionService;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Reads the records under a legal hold for the archival overview, and draws up a destruction list of the records the daily sweep would put on one.
 *
 * @spec openspec/specs/archival-destruction-workflow/spec.md
 */
class ArchivalRetentionOverview {
	/**
	 * The most held records one overview lists.
	 */
	private const MAX_HELD_RECORDS = 200;

	/**
	 * Constructor.
	 *
	 * @param RetentionService       $retention Scans the records that carry retention.
	 * @param DestructionListCreator $creator   Creates a list for the objects named.
	 * @param ArchivalDisplayNames   $names     Resolves who placed a hold.
	 * @param LoggerInterface        $logger    Logger.
	 */
	public function __construct(
		private readonly RetentionService $retention,
		private readonly DestructionListCreator $creator,
		private readonly ArchivalDisplayNames $names,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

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
		$eligible = $this->retention->findEligibleForDestruction(
			excludeUuids: $this->retention->getObjectsOnPendingDestructionLists()
		);
		if ($eligible === []) {
			return ['list' => null, 'refused' => []];
		}

		return $this->creator->createFor(
			uuids: array_map(static fn (ObjectEntity $object): string => (string) $object->getUuid(), $eligible)
		);
	}//end drawUpList()

	/**
	 * The records whose retention carries an active legal hold.
	 *
	 * @return array{rows: array<int, array<string, mixed>>, truncated: bool} The held records.
	 *
	 * @spec openspec/specs/archival-destruction-workflow/spec.md#requirement-the-archiving-work-has-one-overview-read-req-aov-001
	 */
	public function legalHolds(): array {
		$scan = $this->scanHeldRecords();
		if ($scan === null) {
			return ['rows' => [], 'truncated' => true];
		}

		return [
			'rows' => array_map(fn (ObjectEntity $object): array => $this->holdRow(object: $object), $scan['objects']),
			'truncated' => ($scan['truncated'] === true),
		];
	}//end legalHolds()

	/**
	 * Scan the retention records for active legal holds, or null when the scan fails.
	 *
	 * @return array{objects: array<int, ObjectEntity>, truncated: bool}|null The scan, or null.
	 */
	private function scanHeldRecords(): ?array {
		try {
			return $this->retention->scanObjectsWithRetention(
				accept: static fn (ObjectEntity $object): bool => ((($object->getRetention() ?? [])['legalHold'] ?? [])['active'] ?? false) === true,
				maxMatches: self::MAX_HELD_RECORDS
			);
		} catch (Throwable $e) {
			$this->logger->warning('[ArchivalOverviewService] Could not scan for legal holds: ' . $e->getMessage());
			return null;
		}
	}//end scanHeldRecords()

	/**
	 * One legal-hold row for an object.
	 *
	 * @param ObjectEntity $object The held object.
	 *
	 * @return array<string, mixed> The row.
	 */
	private function holdRow(ObjectEntity $object): array {
		$hold     = (($object->getRetention() ?? [])['legalHold'] ?? []);
		$placedBy = ($hold['placedBy'] ?? null);

		return [
			'uuid' => $object->getUuid(),
			'title' => ($object->getName() ?? $object->getUuid()),
			'reason' => ($hold['reason'] ?? null),
			'placedBy' => $placedBy,
			'placedByName' => $this->names->displayName(userId: $placedBy),
			'placedDate' => ($hold['placedDate'] ?? null),
			'holdCount' => count(($hold['holds'] ?? [])),
		];
	}//end holdRow()
}//end class
