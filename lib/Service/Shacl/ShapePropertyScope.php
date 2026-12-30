<?php

/**
 * OpenRegister ShapePropertyScope
 *
 * What a run of property shapes reads: the required names, the derived context
 * and the relation classes.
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
 *
 * @spec openspec/changes/shacl-validation/specs/shacl-shapes-export/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Shacl;

/**
 * The scope of one level of property shapes: the schema, or a nested object.
 *
 * @spec openspec/changes/shacl-validation/specs/shacl-shapes-export/spec.md
 */
final class ShapePropertyScope {
	/**
	 * The scope.
	 *
	 * @param array<mixed>          $required        The names this level requires.
	 * @param array<string, mixed>  $context         The schema's derived JSON-LD context.
	 * @param array<string, string> $relationClasses The target class IRI per relation property, where known.
	 */
	public function __construct(
		public readonly array $required,
		public readonly array $context,
		public readonly array $relationClasses=[],
	) {
	}//end __construct()
}//end class
