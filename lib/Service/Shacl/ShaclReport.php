<?php

/**
 * OpenRegister ShaclReport
 *
 * A SHACL validation report: whether the data conforms, and its results.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Shacl
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Shacl;

/**
 * A `sh:ValidationReport`. The data conforms when there is no result at all,
 * whatever the severity (section 3.6.1 of the recommendation).
 *
 * @spec openspec/changes/shacl-validation/tasks.md#task-2.1
 */
final class ShaclReport {

	/**
	 * Constructor.
	 *
	 * @param array<int, ShaclResult> $results The results.
	 */
	public function __construct(
		private readonly array $results=[],
	) {
	}//end __construct()

	/**
	 * Whether the data conforms to the shapes.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/shacl-validation/specs/shacl-validation/spec.md
	 */
	public function conforms(): bool {
		return $this->results === [];
	}//end conforms()

	/**
	 * The results, in the order they were found.
	 *
	 * @return array<int, ShaclResult>
	 *
	 * @spec openspec/changes/shacl-validation/specs/shacl-validation/spec.md
	 */
	public function results(): array {
		return $this->results;
	}//end results()
}//end class
