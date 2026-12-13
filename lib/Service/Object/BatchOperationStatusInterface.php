<?php

/**
 * BatchOperationStatusInterface: what callers outside the Service component ask of BatchOperationStatus.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Object
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Object;

/**
 * The read of a streaming batch status (counts, failures, summary array), as the
 * bulk save controller and outcome summarise it. Recording outcomes stays on the value object itself.
 *
 * @spec openspec/specs/reference-existence-validation/spec.md
 */
interface BatchOperationStatusInterface {

	/**
	 * Get the failed-row records.
	 *
	 * @return list<array{uuid: string|null, message: string, exceptionClass: string, index: int|null}>
	 *
	 * @spec openspec/specs/reference-existence-validation/spec.md
	 */
	public function getFailed(): array;

	/**
	 * Number of rows recorded as failed.
	 *
	 * @return int
	 *
	 * @spec openspec/specs/reference-existence-validation/spec.md
	 */
	public function getFailedCount(): int;
	/**
	 * Number of rows recorded as created.
	 *
	 * @return int
	 *
	 * @spec openspec/specs/reference-existence-validation/spec.md
	 */
	public function getCreatedCount(): int;

	/**
	 * Number of rows recorded as updated.
	 *
	 * @return int
	 *
	 * @spec openspec/specs/reference-existence-validation/spec.md
	 */
	public function getUpdatedCount(): int;

	/**
	 * Number of rows recorded as unchanged.
	 *
	 * @return int
	 *
	 * @spec openspec/specs/reference-existence-validation/spec.md
	 */
	public function getUnchangedCount(): int;

	/**
	 * The whole status as an array, for the streamed bulk save summary.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/reference-existence-validation/spec.md
	 */
	public function toArray(): array;
}//end interface
