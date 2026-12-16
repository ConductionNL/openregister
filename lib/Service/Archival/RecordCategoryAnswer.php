<?php

/**
 * OpenRegister archival domain: what a per-record category write answers.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Archival
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version GIT: <git_id>
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/changes/per-record-category-write/specs/archival-destruction-workflow/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Archival;

/**
 * The status and body a category write answers with.
 *
 * @spec openspec/changes/per-record-category-write/specs/archival-destruction-workflow/spec.md
 */
final class RecordCategoryAnswer {
	/**
	 * Constructor.
	 *
	 * @param integer              $status The HTTP status the controller answers with.
	 * @param array<string, mixed> $data   The body.
	 */
	public function __construct(
		public readonly int $status,
		public readonly array $data,
	) {
	}//end __construct()
}//end class
