<?php

/**
 * OpenRegister PathedValue
 *
 * A failing value node with its own result path.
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
 * A value node a component reports under a path of its own instead of the
 * shape's path: sh:closed names the predicate that is not allowed.
 *
 * @spec openspec/changes/shacl-validation/tasks.md#task-3.4
 */
final class PathedValue {

	/**
	 * Constructor.
	 *
	 * @param array<string, mixed> $path  The result path in compiled form, for example ['predicate' => iri].
	 * @param Resource|Literal     $value The value node.
	 *
	 * @spec openspec/changes/shacl-validation/tasks.md#task-3.4
	 */
	public function __construct(
		public readonly array $path,
		public readonly Resource|Literal $value,
	) {
	}//end __construct()
}//end class
