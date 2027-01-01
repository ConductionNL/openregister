<?php

/**
 * OpenRegister NodeVisit
 *
 * One node a SPARQL update walks: its patch, shape, pointer and triples.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Sparql\Update
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/sparql-endpoint/tasks.md#task-H.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Sparql\Update;

/**
 * One node a SPARQL update walks: the patch it changes, its shape, its JSON
 * pointer in the object and the triples whose subject it is.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Sparql\Update
 *
 * @spec openspec/changes/sparql-endpoint/tasks.md#task-H.2
 */
final class NodeVisit {

	/**
	 * Name the node.
	 *
	 * @param ObjectPatch                          $patch   The object's patch.
	 * @param NodeShape                            $node    The node's shape.
	 * @param string                               $pointer The node's JSON pointer in the object.
	 * @param list<array<int,array<string,mixed>>> $triples The node's triples.
	 */
	public function __construct(
		public readonly ObjectPatch $patch,
		public readonly NodeShape $node,
		public readonly string $pointer,
		public readonly array $triples,
	) {
	}//end __construct()
}//end class
