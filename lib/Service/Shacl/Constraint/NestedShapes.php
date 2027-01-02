<?php

/**
 * OpenRegister NestedShapes
 *
 * Conformance of a node to a shape, for the shape-based components.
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

use Closure;
use EasyRdf\Literal;
use EasyRdf\Resource;

/**
 * Whether a node conforms to a shape named by a parameter term.
 *
 * ShapeEvaluator builds one per nesting level around its own evaluation, so
 * the components need no access to the compiled shapes. A node conforms when
 * the shape produces no result of any severity; a shape that declares no
 * constraints, or that the shapes graph does not describe, always conforms.
 *
 * @spec openspec/changes/shacl-validation/tasks.md#task-3.2
 */
final class NestedShapes {

	/**
	 * Constructor.
	 *
	 * @param Closure(string, Resource|Literal): bool $conforms Conformance of a node to the shape with that id.
	 *
	 * @spec openspec/changes/shacl-validation/tasks.md#task-3.2
	 */
	public function __construct(
		private readonly Closure $conforms,
	) {
	}//end __construct()

	/**
	 * Whether the node conforms to the shape the term names.
	 *
	 * @param array<string, string> $shape The shape as an RDF/PHP term (IRI or blank node).
	 * @param Resource|Literal      $node  The node.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/shacl-validation/tasks.md#task-3.2
	 */
	public function conforms(array $shape, Resource|Literal $node): bool {
		if (in_array(($shape['type'] ?? ''), ['uri', 'bnode'], true) === false) {
			return true;
		}

		return ($this->conforms)((string)$shape['value'], $node);
	}//end conforms()
}//end class
