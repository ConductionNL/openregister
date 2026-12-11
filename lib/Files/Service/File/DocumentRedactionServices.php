<?php

/**
 * OpenRegister document redaction services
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
use OCA\OpenRegister\Files\Db\EntityRelationMapperInterface;
use OCA\OpenRegister\Files\Service\TextExtraction\EmlParser;
use OCA\OpenRegister\Kernel\Contracts\DetectorRecordInterface;
use OCA\OpenRegister\Kernel\Contracts\Files\RedactionSettingsInterface;
use OCA\OpenRegister\Service\File\ImageRedactionService;
use OCA\OpenRegister\Service\Anonymisation\RedactionVerdictStore;

/**
 * The redaction collaborators of the document processing handler.
 *
 * @spec openspec/specs/file-actions/spec.md
 */
final class DocumentRedactionServices {
	/**
	 * Bundle the collaborators.
	 *
	 * @param EntityRelationMapperInterface   $entityRelationMapper   Used to honour skip-anonymization flags during the redaction pass.
	 * @param OfficeDocumentSanitizer         $sanitizer              Office document sanitiser (DOCX / ODT).
	 * @param AnonymisationLogMapper|null     $anonymisationLogs      Mapper for per-run anonymisation log rows; null keeps the handler construct-safe
	 *                                                                without persistence.
	 * @param RedactionSettingsInterface|null $fileSettings           The file settings, for the mask form per entity type; null masks nothing.
	 * @param ImageRedactionService|null      $images                 The image seam that burns decided regions; without it an image
	 *                                                                is refused, never sent down the text path.
	 * @param RedactionVerdictStore|null      $verdicts               Keeps the written copy's irreversibility verdict on the copy;
	 *                                                                null verifies without keeping the verdict on the file.
	 * @param DetectorRecordInterface|null    $detectors              The detector version record each run stores;
	 *                                                                null stores none.
	 * @param EmlParser|null                  $emlParser              Parses an e-mail message for the decoded-content redaction;
	 *                                                                null refuses e-mail messages.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 * @spec openspec/specs/image-anonymisation/spec.md#requirement-every-redaction-path-reaches-the-seam-req-ais-004
	 * @spec openspec/changes/anonymisation-discloses-itself/specs/anonymisation-disclosure/spec.md#requirement-every-detection-backend-reports-what-it-is-built-from-req-adi-001
	 */
	public function __construct(
		public readonly EntityRelationMapperInterface $entityRelationMapper,
		public readonly OfficeDocumentSanitizer $sanitizer,
		public readonly ?AnonymisationLogMapper $anonymisationLogs = null,
		public readonly ?RedactionSettingsInterface $fileSettings = null,
		public readonly ?ImageRedactionService $images = null,
		public readonly ?RedactionVerdictStore $verdicts = null,
		public readonly ?DetectorRecordInterface $detectors = null,
		public readonly ?EmlParser $emlParser = null,
	) {
	}//end __construct()
}//end class
