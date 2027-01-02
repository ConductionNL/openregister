<?php

/**
 * OpenRegister DeletableRow
 *
 * A stored row together with the register and schema it lives in, as one delete check reads it.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Object
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Object;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\RegisterSchema;

/**
 * The row a delete check is asked about, and the table it lives in.
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */
final readonly class DeletableRow {
	/**
	 * Constructor.
	 *
	 * @param ObjectEntity   $row   The stored row.
	 * @param RegisterSchema $table The register and schema the row lives in.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function __construct(
		public ObjectEntity $row,
		public RegisterSchema $table,
	) {
	}//end __construct()
}//end class
