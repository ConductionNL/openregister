<?php

/**
 * ExportAuditRecorderInterface: the export audit ledger as callers outside the component use it.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Export
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Export;

/**
 * Records a completed or refused export on the hash-chained audit trail.
 *
 * Declares only what callers outside the component use; the rest of the
 * class stays its own. Bound to ExportAuditRecorder.
 */
interface ExportAuditRecorderInterface {

	/**
	 * Record a completed export.
	 *
	 * @param ExportCompletion $completion The profile, the row count, the format and the value mode.
	 * @param ExportScope      $scope      The register and schema exported, and the principal when it is not the session user.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	public function recordCompletion(ExportCompletion $completion, ExportScope $scope): void;

	/**
	 * Record a refused export.
	 *
	 * @param ExportRefusal $refusal The profile asked for, the rule that refused and the reason given.
	 * @param ExportScope   $scope   The register and schema asked for, and the principal when it is not the session user.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	public function recordRefusal(ExportRefusal $refusal, ExportScope $scope): void;
}//end interface
