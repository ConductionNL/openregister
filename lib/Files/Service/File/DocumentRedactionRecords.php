<?php

/**
 * OpenRegister document redaction records
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Files\Service\File
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Files\Service\File;

use OCA\OpenRegister\Files\Db\AnonymisationLogMapper;
use OCA\OpenRegister\Kernel\Contracts\DetectorRecordInterface;
use OCA\OpenRegister\Service\Anonymisation\RedactionVerdictStore;

/**
 * What a redaction run keeps about itself: the anonymisation log, the irreversibility verdict and the detector record; each is null when absent.
 *
 * @spec openspec/specs/file-actions/spec.md
 */
final class DocumentRedactionRecords {
	/**
	 * Bundle the collaborators.
	 *
	 * @param AnonymisationLogMapper|null  $anonymisationLogs Mapper for per-run anonymisation log rows; null keeps the handler construct-safe
	 *                                                       without persistence.
	 * @param RedactionVerdictStore|null   $verdicts          Keeps the written copy's irreversibility verdict on the copy;
	 *                                                       null verifies without keeping the verdict on the file.
	 * @param DetectorRecordInterface|null $detectors         The detector version record each run stores;
	 *                                                       null stores none.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 * @spec openspec/changes/anonymisation-discloses-itself/specs/anonymisation-disclosure/spec.md#requirement-every-detection-backend-reports-what-it-is-built-from-req-adi-001
	 */
	public function __construct(
		public readonly ?AnonymisationLogMapper $anonymisationLogs = null,
		public readonly ?RedactionVerdictStore $verdicts = null,
		public readonly ?DetectorRecordInterface $detectors = null,
	) {
	}//end __construct()
}//end class
