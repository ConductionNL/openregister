<?php

/**
 * BaseStagedImport: one queued whole-base import job, its staged export and who runs it.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Import
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/data-import-export/spec.md#requirement-a-whole-base-from-another-product-is-imported-as-one-job-req-ipc-006
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Import;

use OCP\IUser;

/**
 * The job {@see BaseImportRun::run()} works on: the job record, the staged export it reads and the actor.
 *
 * @spec openspec/specs/data-import-export/spec.md#requirement-a-whole-base-from-another-product-is-imported-as-one-job-req-ipc-006
 */
final readonly class BaseStagedImport {
	/**
	 * Constructor.
	 *
	 * @param array<string, mixed> $job  The job record.
	 * @param string               $path The staged export.
	 * @param IUser|null           $user The actor.
	 *
	 * @spec openspec/specs/data-import-export/spec.md#requirement-a-whole-base-from-another-product-is-imported-as-one-job-req-ipc-006
	 */
	public function __construct(
		public array $job,
		public string $path,
		public ?IUser $user,
	) {
	}//end __construct()

	/**
	 * The job id.
	 *
	 * @return int
	 *
	 * @spec openspec/specs/data-import-export/spec.md#requirement-a-whole-base-from-another-product-is-imported-as-one-job-req-ipc-006
	 */
	public function jobId(): int {
		return (int) $this->job['id'];
	}//end jobId()

	/**
	 * The job parameters: format, overrides, policy, trial and views.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/data-import-export/spec.md#requirement-a-whole-base-from-another-product-is-imported-as-one-job-req-ipc-006
	 */
	public function parameters(): array {
		return (array) ($this->job['parameters'] ?? []);
	}//end parameters()

	/**
	 * Who owns what the import saves: the actor, else whoever started the job.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/data-import-export/spec.md#requirement-the-whole-base-import-screen-follows-its-board-req-wbb-001
	 */
	public function owner(): string {
		return (string) ($this->user?->getUID() ?? ($this->job['startedBy'] ?? ''));
	}//end owner()
}//end class
