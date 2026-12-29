<?php

/**
 * OpenRegister ShippedConstraints
 *
 * The constraint components OpenRegister ships, in registry order.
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
 * The SHACL Core components OpenRegister evaluates, in registry order, for
 * ConstraintRegistry's default table. A component added here is evaluated for every shape that
 * declares its first parameter.
 *
 * @spec openspec/changes/shacl-validation/tasks.md#task-2.1
 */
final class ShippedConstraints {

	/**
	 * Every shipped component.
	 *
	 * @return array<int, ConstraintComponent>
	 *
	 * @spec openspec/changes/shacl-validation/tasks.md#task-2.1
	 */
	public function all(): array {
		return array_merge((new NodeValueConstraints())->all(), (new OtherConstraints())->all());
	}//end all()
}//end class
