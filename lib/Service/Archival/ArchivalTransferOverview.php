<?php

/**
 * OpenRegister ArchivalTransferOverview
 *
 * Reads the e-Depot transfer lists for the archival overview, and the facts about the last transfer and failure.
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

use OCA\OpenRegister\Service\Edepot\TransferListServiceInterface;
use OCA\OpenRegister\Service\Edepot\TransferRecordService;
use OCP\IL10N;

/**
 * Reads the e-Depot transfer lists for the archival overview, and the facts about the last transfer and failure.
 *
 * @spec openspec/specs/archival-destruction-workflow/spec.md
 */
class ArchivalTransferOverview {
	/**
	 * Constructor.
	 *
	 * @param TransferRecordService $transfers Reads the e-Depot transfer lists.
	 * @param IL10N                 $l10n      Translates the status labels.
	 */
	public function __construct(
		private readonly TransferRecordService $transfers,
		private readonly IL10N $l10n,
	) {
	}//end __construct()

	/**
	 * The e-Depot transfer lists as rows, newest first.
	 *
	 * @return array<int, array<string, mixed>> One row per transfer list.
	 *
	 * @spec openspec/specs/archival-destruction-workflow/spec.md#requirement-the-archiving-work-has-one-overview-read-req-aov-001
	 */
	public function rows(): array {
		$rows = [];
		foreach ($this->transfers->listTransferLists() as $list) {
			$rows[] = $this->transferRow(list: $list);
		}

		usort(
			$rows,
			static fn (array $left, array $right): int => strcmp((string) $right['createdAt'], (string) $left['createdAt'])
		);

		return $rows;
	}//end rows()

	/**
	 * One transfer list as a row.
	 *
	 * @param array<string, mixed> $list The stored transfer list.
	 *
	 * @return array<string, mixed> The row.
	 */
	private function transferRow(array $list): array {
		$status = (string) ($list['status'] ?? '');

		return [
			'uuid' => ($list['uuid'] ?? ($list['id'] ?? null)),
			'status' => $status,
			'statusLabel' => $this->transferStatusLabel(status: $status),
			'recordCount' => (int) ($list['objectCount'] ?? count(($list['objectReferences'] ?? []))),
			'packageFormat' => ($list['packageFormat'] ?? null),
			'createdAt' => ($list['createdAt'] ?? null),
			'completedAt' => $this->completedAt(list: $list),
			'lastAttempt' => $this->lastAttempt(list: $list),
		];
	}//end transferRow()

	/**
	 * When the transfer of a list completed, as its transfer result records it.
	 *
	 * @param array<string, mixed> $list The stored transfer list.
	 *
	 * @return mixed The completion time, or null when the list has no transfer result.
	 */
	private function completedAt(array $list): mixed {
		$result = ($list['transferResult'] ?? null);
		if (is_array($result) === false) {
			return null;
		}

		return ($result['completedAt'] ?? null);
	}//end completedAt()

	/**
	 * The last transfer attempt a transfer list records.
	 *
	 * @param array<string, mixed> $list The stored transfer list.
	 *
	 * @return mixed The last attempt, or null when there was none.
	 */
	private function lastAttempt(array $list): mixed {
		$attempts = ($list['attempts'] ?? null);
		if (is_array($attempts) === false || $attempts === []) {
			return null;
		}

		return end($attempts);
	}//end lastAttempt()

	/**
	 * The label a transfer status is shown with.
	 *
	 * @param string $status The stored status.
	 *
	 * @return string The translated label, or the status itself when unknown.
	 */
	private function transferStatusLabel(string $status): string {
		return match ($status) {
			TransferListServiceInterface::STATUS_IN_REVIEW => $this->l10n->t('Awaiting approval'),
			TransferListServiceInterface::STATUS_APPROVED => $this->l10n->t('Approved'),
			TransferListServiceInterface::STATUS_REJECTED => $this->l10n->t('Rejected'),
			TransferListServiceInterface::STATUS_IN_PROGRESS => $this->l10n->t('Transferring'),
			TransferListServiceInterface::STATUS_COMPLETED => $this->l10n->t('Transferred'),
			TransferListServiceInterface::STATUS_PARTIALLY_FAILED => $this->l10n->t('Partly failed'),
			TransferListServiceInterface::STATUS_FAILED => $this->l10n->t('Failed'),
			default => $status,
		};
	}//end transferStatusLabel()

	/**
	 * The e-Depot fact card: the last completed transfer and the last failure.
	 *
	 * @param array<int, array<string, mixed>> $transfers The transfer rows, newest first.
	 *
	 * @return array<string, mixed> The facts; null values when nothing was transferred yet.
	 *
	 * @spec openspec/specs/archival-destruction-workflow/spec.md#requirement-the-archiving-work-has-one-overview-read-req-aov-001
	 */
	public function facts(array $transfers): array {
		$completed = $this->firstTransferIn(transfers: $transfers, statuses: [TransferListServiceInterface::STATUS_COMPLETED]);
		$failed = $this->firstTransferIn(
			transfers: $transfers,
			statuses: [TransferListServiceInterface::STATUS_FAILED, TransferListServiceInterface::STATUS_PARTIALLY_FAILED]
		);

		return [
			'lastTransferAt' => ($completed['completedAt'] ?? ($completed['createdAt'] ?? null)),
			'lastTransferRecords' => $this->recordCountOf(completed: $completed),
			'packageFormat' => ($completed['packageFormat'] ?? null),
			'lastFailure' => ($failed['statusLabel'] ?? null),
			'lastFailureAt' => ($failed['lastAttempt']['timestamp'] ?? ($failed['createdAt'] ?? null)),
		];
	}//end facts()

	/**
	 * How many records the last completed transfer carried, as a phrase, or null without one.
	 *
	 * @param array<string, mixed>|null $completed The last completed transfer, if any.
	 *
	 * @return string|null The phrase, such as "12 records", or null.
	 *
	 * @spec openspec/specs/archival-destruction-workflow/spec.md#requirement-the-archiving-work-has-one-overview-read-req-aov-001
	 */
	private function recordCountOf(?array $completed): ?string {
		if ($completed === null) {
			return null;
		}

		return $this->l10n->n('%n record', '%n records', (int) $completed['recordCount']);
	}//end recordCountOf()

	/**
	 * The first (newest) transfer row in one of the given statuses.
	 *
	 * @param array<int, array<string, mixed>> $transfers The transfer rows, newest first.
	 * @param array<int, string>               $statuses  The statuses to look for.
	 *
	 * @return array<string, mixed>|null The row, or null when none is in those statuses.
	 */
	private function firstTransferIn(array $transfers, array $statuses): ?array {
		foreach ($transfers as $row) {
			if (in_array($row['status'], $statuses, true) === true) {
				return $row;
			}
		}

		return null;
	}//end firstTransferIn()
}//end class
