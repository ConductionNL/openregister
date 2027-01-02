<?php

/**
 * OpenRegister ShapeBasedComponent
 *
 * A constraint component whose parameters name other shapes.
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

/**
 * A component that asks whether value nodes conform to other shapes
 * (sh:not, sh:and, sh:or, sh:xone and, later, sh:node). ShapeEvaluator hands its
 * validate() the conformance check one nesting level deeper in
 * ConstraintInput::shapes(); ShapeCompiler compiles every shape named
 * by a parameter listed in shapeParameters().
 *
 * @spec openspec/changes/shacl-validation/tasks.md#task-3.2
 */
interface ShapeBasedComponent extends ConstraintComponent {

	/**
	 * The parameters whose values are shapes.
	 *
	 * @return list<string>
	 *
	 * @spec openspec/changes/shacl-validation/tasks.md#task-3.2
	 */
	public function shapeParameters(): array;
}//end interface
