<?php

/**
 * OpenRegister provenance party
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Rbac
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Rbac;

/**
 * What the caller is to the object: the party roles they occupy and the party relationships that grant them a verb.
 *
 * @spec openspec/specs/rbac-scopes/spec.md
 */
final readonly class ProvenanceParty {
	/**
	 * Constructor.
	 *
	 * @param array<int, string>   $heldSlots     The party roles the caller occupies on the object, for a grant to a slot.
	 * @param array<string, array> $relationships The current party relationship granting each verb, where one does.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	public function __construct(
		public array $heldSlots = [],
		public array $relationships = [],
	) {
	}//end __construct()
}//end class
