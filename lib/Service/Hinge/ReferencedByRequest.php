<?php

/**
 * ReferencedByRequest — what a caller asks of the reverse view.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Service
 * @package   OCA\OpenRegister\Service\Hinge
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git-id>
 * @link      https://OpenRegister.app
 *
 * @spec openspec/specs/linked-entity-types/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Hinge;

/**
 * The caller's paging query and whether the caller's access is applied inside it.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Hinge
 *
 * @spec openspec/specs/linked-entity-types/spec.md
 */
final class ReferencedByRequest {

	/**
	 * Constructor.
	 *
	 * @param array<string, mixed> $query Paging: `_limit`, `_offset`, and `_schema` to page one group.
	 * @param bool                 $rbac  Apply the caller's access inside the query.
	 */
	public function __construct(
		public readonly array $query,
		public readonly bool $rbac,
	) {
	}//end __construct()
}//end class
