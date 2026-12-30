<?php

/**
 * OpenRegister ObjectSaveOptions
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Kernel\Contracts\Value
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

namespace OCA\OpenRegister\Kernel\Contracts\Value;

use OCA\OpenRegister\Contract\ObjectEntityInterface;

/**
 * The published ObjectSaveOptions, under the name openregister used before it was published.
 *
 * @deprecated Use \OCA\OpenRegister\Contract\ObjectSaveOptions, the published contract (task 7.2).
 *             This name keeps every construction, instanceof and type hint working.
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */
final class ObjectSaveOptions extends \OCA\OpenRegister\Contract\ObjectSaveOptions {

	/**
	 * The stored row the caller already read for this uuid, register and schema.
	 *
	 * Internal, not part of the published contract: the save reuses it for its permission check
	 * instead of finding it again, and finds it as before when it is not that row.
	 *
	 * @var ObjectEntityInterface|null
	 */
	public ?ObjectEntityInterface $row = null;

	/**
	 * Carry the row the caller already read.
	 *
	 * @param ObjectEntityInterface|null $row The row, or null for none.
	 *
	 * @return self These options.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function withRow(?ObjectEntityInterface $row): self {
		$this->row = $row;

		return $this;
	}//end withRow()
}//end class
