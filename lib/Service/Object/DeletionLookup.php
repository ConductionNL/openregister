<?php

/**
 * How a deletion finds the row it deletes.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V.
 *
 * @category  Service
 * @package   OCA\OpenRegister
 * @author    Conduction <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/openregister
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Object;

use OCA\OpenRegister\Db\ObjectEntity;

/**
 * Whether one deletion looks its row up in one magic table, and the entity
 * already fetched for it, the part of {@see DeletionOptions} that says how the
 * row is found. The defaults are the legacy cross-table lookup and no entity.
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */
final class DeletionLookup {

	/**
	 * Constructor.
	 *
	 * @param bool              $scoped      The register and schema resolve to one magic table and the lookup targets only
	 *                                       that table (#1638); false uses the legacy cross-table lookup.
	 * @param ObjectEntity|null $preResolved An already-fetched entity for the uuid; used only when its uuid matches and
	 *                                       both scope values are concrete entities.
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) Named option fields with defaults.
	 */
	public function __construct(
		public readonly bool $scoped=false,
		public readonly ?ObjectEntity $preResolved=null,
	) {
	}//end __construct()
}//end class
