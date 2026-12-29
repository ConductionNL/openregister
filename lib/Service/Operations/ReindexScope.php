<?php

/**
 * ReindexScope: the register and schema a reindex selection reaches.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Operations
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/zoeken-filteren/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Operations;

/**
 * The register and the schema of a schema or filter selection; both null for
 * an id selection, and either null when a stored selection lacks it.
 *
 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-an-administrator-reindexes-a-selection-and-watches-it-run-req-sqf-007
 */
final readonly class ReindexScope {
	/**
	 * Constructor.
	 *
	 * @param integer|null $registerId The register.
	 * @param integer|null $schemaId   The schema.
	 */
	public function __construct(
		public ?int $registerId = null,
		public ?int $schemaId = null,
	) {
	}//end __construct()
}//end class
