<?php

/**
 * OpenRegister ConstraintInput
 *
 * What one constraint component checks: the data graph, the focus node and its value nodes.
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

use EasyRdf\Graph;
use EasyRdf\Literal;
use EasyRdf\Resource;

/**
 * The data graph and the value nodes a constraint component checks for one focus node.
 *
 * @spec openspec/changes/shacl-validation/tasks.md#task-2.4
 */
final class ConstraintInput {

	/**
	 * Constructor.
	 *
	 * @param Graph      $data  The data graph.
	 * @param ValueNodes $nodes The focus node and its value nodes.
	 */
	public function __construct(
		private readonly Graph $data,
		private readonly ValueNodes $nodes
	) {
	}//end __construct()

	/**
	 * The data graph.
	 *
	 * @return Graph
	 *
	 * @spec openspec/changes/shacl-validation/tasks.md#task-2.4
	 */
	public function data(): Graph {
		return $this->data;
	}//end data()

	/**
	 * The focus node.
	 *
	 * @return Resource|Literal
	 *
	 * @spec openspec/changes/shacl-validation/tasks.md#task-2.4
	 */
	public function focus(): Resource|Literal {
		return $this->nodes->focus;
	}//end focus()

	/**
	 * The value nodes.
	 *
	 * @return array<int, Resource|Literal>
	 *
	 * @spec openspec/changes/shacl-validation/tasks.md#task-2.4
	 */
	public function values(): array {
		return $this->nodes->values;
	}//end values()
}//end class
