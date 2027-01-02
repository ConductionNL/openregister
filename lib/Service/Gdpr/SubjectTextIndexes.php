<?php

/**
 * OpenRegister data-subject text indexes
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Gdpr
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

namespace OCA\OpenRegister\Service\Gdpr;

use OCA\OpenRegister\Service\Gdpr\Subject\SubjectDeclaredFieldIndex;
use OCA\OpenRegister\Service\Gdpr\Subject\SubjectDraftTextIndex;

/**
 * The two optional discovery indexes that search beyond the entity index: schema-declared subject id fields and the
 * text of drafts.
 *
 * @spec openspec/specs/gdpr-data-subject-rights/spec.md#requirement-discovery-also-finds-records-through-schema-declared-subject-id-fields
 */
final readonly class SubjectTextIndexes {

	/**
	 * Bundle the indexes.
	 *
	 * @param SubjectDeclaredFieldIndex|null $declaredFields Discovery through schema-declared subject id fields.
	 * @param SubjectDraftTextIndex|null     $draftText      Discovery of the subject in the text of drafts.
	 */
	public function __construct(
		public ?SubjectDeclaredFieldIndex $declaredFields = null,
		public ?SubjectDraftTextIndex $draftText = null,
	) {
	}//end __construct()
}//end class
