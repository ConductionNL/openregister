<?php

/**
 * OpenRegister SubjectGroup
 *
 * The triples of one subject in a basic graph pattern.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Sparql\Planner
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/sparql-endpoint/tasks.md#task-F.1
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Sparql\Planner;

/**
 * The triples of one subject: one row of one schema. Its types are the `rdf:type` objects, its
 * triples the other predicate-object pairs, and its prefix names the scans planned for it.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Sparql\Planner
 * @author   Conduction Development Team <dev@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://OpenRegister.app
 *
 * @spec openspec/changes/sparql-endpoint/tasks.md#task-F.1
 */
final class SubjectGroup {

	/**
	 * The `rdf:type` IRIs.
	 *
	 * @var list<string>
	 */
	public array $types = [];

	/**
	 * The other predicate and object pairs.
	 *
	 * @var list<array{0: array<string,mixed>, 1: array<string,mixed>}>
	 */
	public array $triples = [];

	/**
	 * Create the group.
	 *
	 * @param array<string,mixed> $subject The subject term.
	 * @param string              $prefix  The alias prefix of its scans.
	 */
	public function __construct(
		public readonly array $subject,
		public readonly string $prefix,
	) {
	}//end __construct()
}//end class
