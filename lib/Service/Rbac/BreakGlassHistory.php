<?php

/**
 * One grantee's earlier emergency takes on a record, at a moment.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Rbac
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/changes/grants-that-follow-a-slot-a-relation-or-a-reason/specs/rbac-scopes/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Rbac;

/**
 * Who asks, the takes already on the record's trail, and the moment of asking:
 * what {@see BreakGlassPolicy} reads to find the run that still holds.
 */
final class BreakGlassHistory {

	/**
	 * Constructor.
	 *
	 * @param string                     $grantee    Who takes, or uses, the emergency access.
	 * @param array<int, BreakGlassTake> $priorTakes The earlier takes on the record; other grantees' takes and
	 *                                               anything that is no take are passed over.
	 * @param int                        $now        The moment.
	 *
	 * @spec openspec/changes/grants-that-follow-a-slot-a-relation-or-a-reason/specs/rbac-scopes/spec.md#requirement-emergency-self-granted-access-is-declared-bounded-and-announced-req-gsr-004
	 */
	public function __construct(
		public readonly string $grantee,
		public readonly array $priorTakes,
		public readonly int $now,
	) {
	}//end __construct()
}//end class
