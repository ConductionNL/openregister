<?php

/**
 * OpenRegister ShapeTarget
 *
 * The schema a shape is generated for, where it is served and at which URL.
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
 * @spec openspec/changes/shacl-validation/specs/shacl-validation/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Shacl;
namespace OCA\OpenRegister\Service\Shacl;

use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;

/**
 * The schema to generate a shape for, the register it is served in, and the
 * shape document's URL.
 *
 * @spec openspec/changes/shacl-validation/specs/shacl-shapes-export/spec.md
 */
final class ShapeTarget {

	/**
	 * Constructor.
	 *
	 * @param Schema   $schema   The schema.
	 * @param Register $register The register it is served in.
	 * @param string   $shapeUrl The shape document's URL, `/api/shapes/{register}/{schema}`.
	 */
	public function __construct(
		public readonly Schema $schema,
		public readonly Register $register,
		public readonly string $shapeUrl,
	) {
	}//end __construct()
}//end class
