<?php

/**
 * OpenRegister archival overridden answer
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
 * A reviewer's answer with the link conflicts a destroy overrode.
 *
 * @spec openspec/specs/archival-destruction-workflow/spec.md
 */
final readonly class ArchivalOverriddenAnswer {
	/**
	 * Bundle an answer with its overridden conflicts.
	 *
	 * @param ArchivalReviewAnswer $answer     The answer.
	 * @param array                $overridden The conflicts overridden.
	 */
	public function __construct(
		public ArchivalReviewAnswer $answer,
		public array $overridden,
	) {
	}//end __construct()
}//end class
