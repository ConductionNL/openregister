<?php

/**
 * ScheduledReportsInterface: manage and run scheduled reports.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Contract
 * @package  OCA\OpenRegister\Kernel\Contracts
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts;

/**
 * Creates, reads, updates and deletes scheduled reports, and guards them by owner.
 * Runs them through ScheduledReportRunnerInterface. Implemented by ScheduledReportService.
 */
interface ScheduledReportsInterface extends ScheduledReportRunnerInterface {

	/**
	 * Assert the caller owns the report or is an admin.
	 *
	 * @param ScheduledReportInterface $report The report.
	 * @param ReportCaller             $caller The calling user's uid and whether they are an admin.
	 *
	 * @return void
	 *
	 * @throws \RuntimeException When the assertion fails.
	 *
	 * @spec openspec/specs/scheduled-report-jobs/spec.md
	 */
	public function assertMayAccess(ScheduledReportInterface $report, ReportCaller $caller): void;

	/**
	 * Create a scheduled report owned by the given user.
	 *
	 * @param array<string,mixed> $data Request payload.
	 * @param string $ownerUid The owning uid (always the caller — self-service creation).
	 *
	 * @return ScheduledReportInterface
	 *
	 * @throws \InvalidArgumentException When validation fails.
	 *
	 * @spec openspec/specs/scheduled-report-jobs/spec.md
	 */
	public function create(array $data, string $ownerUid): ScheduledReportInterface;

	/**
	 * Delete a scheduled report. Only the owner or an admin may delete.
	 *
	 * @param int          $id     The scheduled report id.
	 * @param ReportCaller $caller The calling user's uid and whether they are a Nextcloud administrator.
	 *
	 * @return void
	 *
	 * @throws \OCP\AppFramework\Db\DoesNotExistException When no row matches.
	 * @throws \RuntimeException When the caller does not own the row and is not an admin.
	 *
	 * @spec openspec/specs/scheduled-report-jobs/spec.md
	 */
	public function deleteAs(int $id, ReportCaller $caller): void;

	/**
	 * Find a scheduled report by id.
	 *
	 * @param int $id The scheduled report id.
	 *
	 * @return ScheduledReportInterface
	 *
	 * @throws \OCP\AppFramework\Db\DoesNotExistException When no row matches.
	 *
	 * @spec openspec/specs/scheduled-report-jobs/spec.md
	 */
	public function find(int $id): ScheduledReportInterface;

	/**
	 * List every scheduled report (admin listing).
	 *
	 * @return ScheduledReportInterface[]
	 *
	 * @spec openspec/specs/scheduled-report-jobs/spec.md
	 */
	public function findAllForAdmin(): array;

	/**
	 * List the reports owned by a user.
	 *
	 * @param string $ownerUid The owning uid.
	 *
	 * @return ScheduledReportInterface[]
	 *
	 * @spec openspec/specs/scheduled-report-jobs/spec.md
	 */
	public function findForOwner(string $ownerUid): array;

	/**
	 * Update an existing scheduled report. Only the owner or an admin may update.
	 *
	 * @param ScheduledReportUpdate $update The report id, the fields to update (same shape as create())
	 *                                      and the caller (uid, and whether they are a Nextcloud administrator).
	 *
	 * @return ScheduledReportInterface
	 *
	 * @throws \OCP\AppFramework\Db\DoesNotExistException When no row matches.
	 * @throws \RuntimeException When the caller does not own the row and is not an admin.
	 * @throws \InvalidArgumentException When validation fails.
	 *
	 * @spec openspec/specs/scheduled-report-jobs/spec.md
	 */
	public function applyUpdate(ScheduledReportUpdate $update): ScheduledReportInterface;
}//end interface
