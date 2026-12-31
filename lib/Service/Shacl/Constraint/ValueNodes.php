<?php

/**
 * OpenRegister ValueNodes
 *
 * The focus node of one shape and the value nodes its path reaches.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Shacl\Constraint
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

namespace OCA\OpenRegister\Service\Shacl\Constraint;

use EasyRdf\Literal;
use EasyRdf\Resource;

/**
 * The focus node and its value nodes, as a constraint component sees them.
 *
 * @spec openspec/changes/shacl-validation/tasks.md#task-2.4
 */
final class ValueNodes {

	/**
	 * Constructor.
	 *
	 * @param Resource|Literal             $focus  The focus node.
	 * @param array<int, Resource|Literal> $values The value nodes.
	 */
	public function __construct(
		public readonly Resource|Literal $focus,
		public readonly array $values
	) {
	}//end __construct()
}//end class
