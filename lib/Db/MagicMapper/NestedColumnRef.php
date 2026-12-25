<?php

/**
 * A nested match path together with the column it reads.
 *
 * @category Db
 * @package  OCA\OpenRegister\Db\MagicMapper
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/row-field-level-security/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db\MagicMapper;

use OCA\OpenRegister\Service\Rbac\NestedMatchPath;

/**
 * The path inside an object property and the qualified, quoted column that holds it.
 *
 * @spec openspec/specs/row-field-level-security/spec.md
 */
final class NestedColumnRef {

	/**
	 * Bind a path to its column.
	 *
	 * @param NestedMatchPath $path   The path.
	 * @param string          $column The qualified, quoted column.
	 *
	 * @return void
	 */
	public function __construct(
		public readonly NestedMatchPath $path,
		public readonly string $column,
	) {
	}//end __construct()
}//end class
