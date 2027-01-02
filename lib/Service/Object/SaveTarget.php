<?php

/**
 * SaveTarget: the object a save writes to, by uuid, with the row the permission check already found.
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
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Object;

use OCA\OpenRegister\Db\ObjectEntity;

/**
 * The two values the write checks of ObjectService read together: which object, and the stored row when known.
 */
final class SaveTarget {

	/**
	 * Constructor.
	 *
	 * @param string|null       $uuid   The uuid being written, or null for a create.
	 * @param ObjectEntity|null $stored The row the permission check of this save found, if any.
	 */
	public function __construct(
		public readonly ?string $uuid=null,
		public readonly ?ObjectEntity $stored=null,
	) {
	}//end __construct()
}//end class
