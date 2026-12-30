<?php

/**
 * OpenRegister RedactionReviewMarkServices
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/redaction-output-guarantee/spec.md#requirement-nothing-is-written-until-a-person-has-checked-it-req-rrs-002-carried-from-filinq-req-rwb-02
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use OCA\OpenRegister\Db\RedactionReviewMarkMapper;
use OCA\OpenRegister\Files\Db\EntityRelationRedactionReadsInterface;
use OCA\OpenRegister\Files\Service\File\CallerFileAccess;

/**
 * What the review-mark API reads and writes: whether the caller may open the
 * file, the file's detections and the stored marks.
 *
 * @spec openspec/specs/redaction-output-guarantee/spec.md#requirement-nothing-is-written-until-a-person-has-checked-it-req-rrs-002-carried-from-filinq-req-rwb-02
 */
final class RedactionReviewMarkServices {

	/**
	 * Constructor.
	 *
	 * @param CallerFileAccess              $fileAccess Whether the caller may read the file.
	 * @param EntityRelationRedactionReadsInterface $relations  The file's detections.
	 * @param RedactionReviewMarkMapper     $marks      Where marks are kept.
	 *
	 * @spec openspec/specs/redaction-output-guarantee/spec.md#requirement-nothing-is-written-until-a-person-has-checked-it-req-rrs-002-carried-from-filinq-req-rwb-02
	 */
	public function __construct(
		public readonly CallerFileAccess $fileAccess,
		public readonly EntityRelationRedactionReadsInterface $relations,
		public readonly RedactionReviewMarkMapper $marks,
	) {
	}//end __construct()
}//end class
