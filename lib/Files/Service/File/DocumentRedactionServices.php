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

use OCA\OpenRegister\Files\Db\EntityRelationMapperInterface;
use OCA\OpenRegister\Files\Db\EntityRelationRedactionReadsInterface;

/**
 * The redaction collaborators of the document processing handler.
 *
 * @spec openspec/specs/file-actions/spec.md
 */
final class DocumentRedactionServices {
	/**
	 * Bundle the collaborators.
	 *
	 * @param EntityRelationMapperInterface $entityRelationMapper Used to honour skip-anonymization flags during the redaction pass.
	 * @param EntityRelationRedactionReadsInterface $reads The per-file reads the redaction pass makes.
	 * @param OfficeDocumentSanitizer       $sanitizer            Office document sanitiser (DOCX / ODT).
	 * @param DocumentRedactionRecords      $records              The anonymisation log, the verdict store and the detector record.
	 * @param DocumentRedactionFormats      $formats              The image seam, the e-mail parser and the mask forms.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	public function __construct(
		public readonly EntityRelationMapperInterface $entityRelationMapper,
		public readonly EntityRelationRedactionReadsInterface $reads,
		public readonly OfficeDocumentSanitizer $sanitizer,
		public readonly DocumentRedactionRecords $records = new DocumentRedactionRecords(),
		public readonly DocumentRedactionFormats $formats = new DocumentRedactionFormats(),
	) {
	}//end __construct()
}//end class
