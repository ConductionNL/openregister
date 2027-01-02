<?php

/**
 * OpenRegister provenance grant ask
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Rbac
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Rbac;

/**
 * What the provenance resolver asks of each configured level: the verb, the
 * roles whose definition carries it and the slots the caller holds.
 *
 * @spec openspec/specs/rbac-scopes/spec.md
 */
final class ProvenanceGrantAsk {

	/**
	 * Constructor.
	 *
	 * @param string                 $action    The verb.
	 * @param array<int, int|string> $carrying  The roles whose definition carries the verb.
	 * @param array<int, string>     $heldSlots The party roles the caller occupies on the object.
	 */
	public function __construct(
		public readonly string $action,
		public readonly array $carrying,
		public readonly array $heldSlots = [],
	) {
	}//end __construct()
}//end class
