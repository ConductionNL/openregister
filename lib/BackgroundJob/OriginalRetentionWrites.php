<?php

/**
 * OriginalRetentionWrites — what the original-retention job changes and reports with.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category BackgroundJob
 * @package  OCA\OpenRegister\BackgroundJob
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/redaction-output-guarantee/spec.md#requirement-the-unredacted-originals-custody-is-stated-and-its-deletion-scheduled-req-rrs-005
 */

declare(strict_types=1);

namespace OCA\OpenRegister\BackgroundJob;

use OCA\OpenRegister\Files\Service\File\FileAuditHandlerInterface;
use OCA\OpenRegister\Service\File\DeleteFileHandler;
use Psr\Log\LoggerInterface;

/**
 * The collaborators {@see OriginalRetentionJob} acts with: the file delete
 * path, the audit row of a deletion and the run's report.
 *
 * @spec openspec/specs/redaction-output-guarantee/spec.md#requirement-the-unredacted-originals-custody-is-stated-and-its-deletion-scheduled-req-rrs-005
 */
final class OriginalRetentionWrites {
	/**
	 * Bundle the collaborators.
	 *
	 * @param DeleteFileHandler         $deleter The file delete path.
	 * @param FileAuditHandlerInterface $audit   Writes the audit row.
	 * @param LoggerInterface           $logger  Where the run's report goes.
	 *
	 * @spec openspec/specs/redaction-output-guarantee/spec.md#requirement-the-unredacted-originals-custody-is-stated-and-its-deletion-scheduled-req-rrs-005
	 */
	public function __construct(
		public readonly DeleteFileHandler $deleter,
		public readonly FileAuditHandlerInterface $audit,
		public readonly LoggerInterface $logger,
	) {
	}//end __construct()
}//end class
