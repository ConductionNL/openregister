<?php

/**
 * OpenRegister archival answer request
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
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

namespace OCA\OpenRegister\Controller\Support;

/**
 * A reviewer's answer and whether they acknowledged the link conflicts it overrides.
 *
 * @spec openspec/specs/archival-destruction-workflow/spec.md
 */
final readonly class ArchivalAnswerRequest {
	/**
	 * Bundle one answer request.
	 *
	 * @param ArchivalReviewAnswer $answer       The answer.
	 * @param bool                 $acknowledged Whether the conflicts were acknowledged.
	 */
	public function __construct(
		public ArchivalReviewAnswer $answer,
		public bool $acknowledged,
	) {
	}//end __construct()
}//end class
