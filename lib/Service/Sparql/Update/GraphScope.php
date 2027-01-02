<?php

/**
 * OpenRegister GraphScope
 *
 * The register graph a SPARQL update maps, and how.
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
 * The register graph a SPARQL update maps: insert or delete, the register,
 * and the register's schemas by slug.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Sparql\Update
 *
 * @spec openspec/changes/sparql-endpoint/tasks.md#task-H.2
 */
final class GraphScope {

	/**
	 * Name the graph.
	 *
	 * @param bool                        $insert   Insert or delete.
	 * @param string                      $register The register slug.
	 * @param array<string,SchemaTarget>  $schemas  The register's schemas, by slug.
	 */
	public function __construct(
		public readonly bool $insert,
		public readonly string $register,
		public readonly array $schemas,
	) {
	}//end __construct()

	/**
	 * A fresh walk of this graph's nodes.
	 *
	 * @param array<string,list<array<int,array<string,mixed>>>> $subjects Every subject's triples in the graph.
	 *
	 * @return Traversal
	 *
	 * @spec openspec/changes/sparql-endpoint/tasks.md#task-H.2
	 */
	public function walk(array $subjects): Traversal {
		return new Traversal(insert: $this->insert, subjects: $subjects);
	}//end walk()
}//end class
