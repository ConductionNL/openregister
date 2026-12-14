<?php

/**
 * WholeSetExportWrites — where the whole-set extract writes a row to.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category  BulkAction
 * @package   OCA\OpenRegister\BulkAction
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/data-import-export/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\BulkAction;

use OCA\OpenRegister\Service\Export\ExportAuditRecorderInterface;
use OCA\OpenRegister\Service\Export\ExportProfileWriterInterface;
use OCA\OpenRegister\Service\Export\ExportRunRecorder;
use OCP\Files\IRootFolder;

/**
 * The collaborators {@see ExportWholeSetAction} writes with: the CSV writer,
 * the audit trail, the actor's Files folder and the export run the file is.
 *
 * @spec openspec/specs/data-import-export/spec.md
 */
final class WholeSetExportWrites {
	/**
	 * Bundle the collaborators.
	 *
	 * @param ExportProfileWriterInterface $writer     Projection and CSV lines.
	 * @param ExportAuditRecorderInterface $recorder   The audit trail.
	 * @param IRootFolder                  $rootFolder The actor's Files folder.
	 * @param ExportRunRecorder|null       $runs       Records the file as one export run that
	 *                                                 grows per row. Nullable so a hand-built
	 *                                                 action still writes.
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	public function __construct(
		public readonly ExportProfileWriterInterface $writer,
		public readonly ExportAuditRecorderInterface $recorder,
		public readonly IRootFolder $rootFolder,
		public readonly ?ExportRunRecorder $runs = null,
	) {
	}//end __construct()
}//end class
