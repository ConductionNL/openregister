<?php
/**
 * ShapesGraphAdvertisingControllerInterface: a controller whose answers name the schema's SHACL shapes.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Contract
 * @package  OCA\OpenRegister\Kernel\Contracts\Core
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Core;

/**
 * Marks a Core controller whose successful answers of some actions link to
 * the schema's shapes document. The shapes link middleware (Platform) asks
 * this contract, so it need not name the controller.
 *
 * @spec openspec/changes/shacl-validation/specs/shacl-shapes-export/spec.md
 */
interface ShapesGraphAdvertisingControllerInterface {
	/**
	 * The actions whose successful answers carry the shapes link.
	 *
	 * @return list<string> The action (method) names.
	 *
	 * @spec openspec/changes/shacl-validation/specs/shacl-shapes-export/spec.md
	 */
	public function shapesGraphActions(): array;
}//end interface
