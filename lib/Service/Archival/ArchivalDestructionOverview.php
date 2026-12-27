<?php

/**
 * OpenRegister ArchivalDestructionOverview
 *
 * Reads the destruction lists for the archival overview: one row per list, and what waits for approval.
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
use OCP\IL10N;

/**
 * Reads the destruction lists for the archival overview: one row per list, and what waits for approval.
 *
 * @spec openspec/specs/archival-destruction-workflow/spec.md
 */
class ArchivalDestructionOverview {
	/**
	 * Constructor.
	 *
	 * @param DestructionListRepository $lists   Finds the destruction lists.
	 * @param DestructionReviewService  $reviews Reads the entries of a list.
	 * @param ArchivalDisplayNames      $names   Resolves who drew up a list.
	 * @param IL10N                     $l10n    Translates the titles and status labels.
	 */
	public function __construct(
		private readonly DestructionListRepository $lists,
		private readonly DestructionReviewService $reviews,
		private readonly ArchivalDisplayNames $names,
		private readonly IL10N $l10n,
	) {
	}//end __construct()

	/**
	 * Whether a destruction list register is configured.
	 *
	 * @return bool True when it is.
	 *
	 * @spec openspec/specs/archival-destruction-workflow/spec.md#requirement-the-archiving-work-has-one-overview-read-req-aov-001
	 */
	public function isConfigured(): bool {
		return $this->lists->isConfigured();
	}//end isConfigured()

	/**
	 * The destruction lists as rows, newest first.
	 *
	 * @return array<int, array<string, mixed>> One row per list.
	 *
	 * @spec openspec/specs/archival-destruction-workflow/spec.md#requirement-the-archiving-work-has-one-overview-read-req-aov-001
	 */
	public function rows(): array {
		$rows = [];
		foreach ($this->lists->findLists() as $list) {
			$rows[] = $this->listRow(list: $list);
		}

		usort(
			$rows,
			static fn (array $left, array $right): int => strcmp((string) $right['createdAt'], (string) $left['createdAt'])
		);

		return $rows;
	}//end rows()

	/**
	 * One destruction list as an overview row.
	 *
	 * @param ObjectEntity $list The list object.
	 *
	 * @return array<string, mixed> The row.
	 */
	private function listRow(ObjectEntity $list): array {
		$data       = $list->getObject();
		$entryCount = count($this->reviews->entries(listData: $data));

		return [
			'uuid'    => $list->getUuid(),
			'title'   => $this->listTitle(list: $list, data: $data),
			'summary' => $this->l10n->n('%n record', '%n records', $entryCount),
		] + $this->listAuthorship(data: $data) + $this->listProgress(data: $data, entryCount: $entryCount);
	}//end listRow()

	/**
	 * When a list was drawn up and by whom.
	 *
	 * @param array<string, mixed> $data The list's data.
	 *
	 * @return array{createdAt: mixed, createdBy: mixed, createdByName: string|null} The row's authorship columns.
	 */
	private function listAuthorship(array $data): array {
		$createdBy = ($data['createdBy'] ?? null);

		return [
			'createdAt'     => ($data['createdAt'] ?? null),
			'createdBy'     => $createdBy,
			'createdByName' => $this->names->displayName(userId: $createdBy),
		];
	}//end listAuthorship()

	/**
	 * Where a list stands: its status, how many records it holds and how many were taken off it.
	 *
	 * @param array<string, mixed> $data       The list's data.
	 * @param int                  $entryCount How many records the list holds.
	 *
	 * @return array{status: string, statusLabel: string, entryCount: int, excludedCount: int} The row's progress columns.
	 */
	private function listProgress(array $data, int $entryCount): array {
		$status   = (string) ($data['status'] ?? '');
		$excluded = ($data['excluded'] ?? []);
		if (is_array($excluded) === false) {
			$excluded = [];
		}

		return [
			'status'        => $status,
			'statusLabel'   => $this->listStatusLabel(status: $status),
			'entryCount'    => $entryCount,
			'excludedCount' => count(array_filter($excluded, 'is_array')),
		];
	}//end listProgress()

	/**
	 * A list's title: its own name, or the date it was drawn up.
	 *
	 * @param ObjectEntity         $list The list object.
	 * @param array<string, mixed> $data The list's data.
	 *
	 * @return string The title.
	 */
	private function listTitle(ObjectEntity $list, array $data): string {
		foreach ([($data['title'] ?? null), ($data['name'] ?? null), $list->getName()] as $candidate) {
			if (self::isTitle(candidate: $candidate, uuid: $list->getUuid()) === true) {
				return trim($candidate);
			}
		}

		$createdAt = substr((string) ($data['createdAt'] ?? ''), 0, 10);
		if ($createdAt === '') {
			return $this->l10n->t('Destruction list');
		}

		return $this->l10n->t('Destruction list of %s', [$createdAt]);
	}//end listTitle()

	/**
	 * Whether a candidate title is a non-blank string other than the list's uuid.
	 *
	 * @param mixed       $candidate The candidate.
	 * @param string|null $uuid      The list's uuid.
	 *
	 * @return bool True when it can serve as the title.
	 */
	private static function isTitle(mixed $candidate, string|null $uuid): bool {
		return is_string($candidate) === true && trim($candidate) !== '' && $candidate !== $uuid;
	}//end isTitle()

	/**
	 * The label a destruction list status is shown with.
	 *
	 * @param string $status The stored status.
	 *
	 * @return string The translated label, or the status itself when unknown.
	 */
	private function listStatusLabel(string $status): string {
		return match ($status) {
			DestructionService::STATUS_IN_REVIEW => $this->l10n->t('Awaiting approval'),
			DestructionService::STATUS_AWAITING_SECOND => $this->l10n->t('Awaiting second approval'),
			DestructionService::STATUS_APPROVED => $this->l10n->t('Approved'),
			DestructionService::STATUS_REJECTED => $this->l10n->t('Rejected'),
			DestructionService::STATUS_COMPLETED => $this->l10n->t('Destroyed'),
			default => $status,
		};
	}//end listStatusLabel()

	/**
	 * How many destruction lists wait for a (second) approval.
	 *
	 * @param array<int, array<string, mixed>> $lists The destruction list rows.
	 *
	 * @return int The count.
	 *
	 * @spec openspec/specs/archival-destruction-workflow/spec.md#requirement-the-archiving-work-has-one-overview-read-req-aov-001
	 */
	public function awaitingApproval(array $lists): int {
		$awaiting = [DestructionService::STATUS_IN_REVIEW, DestructionService::STATUS_AWAITING_SECOND];

		return count(array_filter($lists, static fn (array $list): bool => in_array($list['status'], $awaiting, true)));
	}//end awaitingApproval()

	/**
	 * How many records are held off the destruction lists that are not carried out yet.
	 *
	 * @param array<int, array<string, mixed>> $lists The destruction list rows.
	 *
	 * @return int The count.
	 *
	 * @spec openspec/specs/archival-destruction-workflow/spec.md#requirement-the-archiving-work-has-one-overview-read-req-aov-001
	 */
	public function heldOffLists(array $lists): int {
		$heldOff = 0;
		foreach ($lists as $list) {
			if ($list['status'] !== DestructionService::STATUS_COMPLETED) {
				$heldOff += $list['excludedCount'];
			}
		}

		return $heldOff;
	}//end heldOffLists()
}//end class
