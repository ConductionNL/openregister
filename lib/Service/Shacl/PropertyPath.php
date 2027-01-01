<?php

/**
 * OpenRegister PropertyPath
 *
 * Compiles a SHACL property path from the shapes graph and evaluates it over
 * a data graph.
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

use EasyRdf\Graph;
use EasyRdf\Resource;

/**
 * SHACL property paths (section 2.3.1 of the recommendation).
 *
 * A compiled path is a plain array, so it can sit in CompiledShapes and the
 * distributed cache: `['predicate' => iri]`, `['inverse' => path]`,
 * `['sequence' => [path, ...]]`, `['alternative' => [path, ...]]`,
 * `['zeroOrMore' => path]`, `['oneOrMore' => path]`, `['zeroOrOne' => path]`.
 *
 * Evaluation returns the distinct value nodes in the order they are first
 * reached. It keeps a visited set for the repeating paths and counts every
 * node it expands; past 10,000 visits or 2,000 value nodes it throws
 * PathLimitExceededException (REQ-SHV-015), so a cyclic graph cannot keep it
 * busy.
 *
 * @spec openspec/changes/shacl-validation/tasks.md#task-2.3
 */
final class PropertyPath {

	/**
	 * Value nodes one path may reach (REQ-SHV-015).
	 */
	public const VALUE_CAP = 2000;

	/**
	 * Nodes one evaluation may expand (REQ-SHV-015).
	 */
	public const VISIT_CAP = 10000;

	/**
	 * Compile the path that a shapes graph declares at a node.
	 *
	 * @param Graph    $shapes The shapes graph.
	 * @param Resource $node   The object of `sh:path`.
	 *
	 * @return array<string, mixed> The compiled path.
	 *
	 * @throws \InvalidArgumentException When the node is not a well-formed path.
	 *
	 * @spec openspec/changes/shacl-validation/specs/shacl-validation/spec.md
	 */
	public function compile(Graph $shapes, Resource $node): array {
		return (new PathCompiler(shapes: $shapes))->compile(node: $node);
	}//end compile()

	/**
	 * A walker that evaluates compiled paths over a data graph.
	 *
	 * @param Graph $data The data graph.
	 *
	 * @return PathWalker
	 *
	 * @spec openspec/changes/shacl-validation/specs/shacl-validation/spec.md
	 */
	public function over(Graph $data): PathWalker {
		return new PathWalker(data: $data);
	}//end over()
}//end class
