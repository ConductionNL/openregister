<?php

/**
 * OpenRegister ConstraintComponent
 *
 * A SHACL constraint component.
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
 * One SHACL constraint component: its IRI, its parameters, and the check.
 *
 * `validate()` returns one entry per result: the offending value node, or
 * null for a result without `sh:value` (as a cardinality result has), or a
 * PathedValue when the result names a path of its own (as sh:closed does).
 *
 * @spec openspec/changes/shacl-validation/tasks.md#task-2.1
 */
interface ConstraintComponent {

	/**
	 * The component IRI, for example sh:MinCountConstraintComponent.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/shacl-validation/tasks.md#task-2.1
	 */
	public function iri(): string;

	/**
	 * The parameter IRIs; a shape uses the component when it declares the first.
	 *
	 * @return array<int, string>
	 *
	 * @spec openspec/changes/shacl-validation/tasks.md#task-2.1
	 */
	public function parameters(): array;

	/**
	 * The results for one focus node.
	 *
	 * @param ConstraintInput $input The data graph, focus node, value nodes and parameter values.
	 *
	 * @return array<int, Resource|Literal|PathedValue|null>
	 *
	 * @spec openspec/changes/shacl-validation/tasks.md#task-2.1
	 */
	public function validate(ConstraintInput $input): array;
}//end interface
