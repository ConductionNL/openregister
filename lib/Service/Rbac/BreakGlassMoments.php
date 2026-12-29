<?php

/**
 * The three moments of one emergency take: when it was taken, when it ends and when its run began.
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
 * When a take was taken, when it ends by itself and when the first take of its
 * unbroken run began, each a Unix timestamp: the part of a {@see BreakGlassTake}
 * that says when, apart from who and what.
 *
 * @spec openspec/changes/grants-that-follow-a-slot-a-relation-or-a-reason/specs/rbac-scopes/spec.md#requirement-emergency-self-granted-access-is-declared-bounded-and-announced-req-gsr-004
 */
final readonly class BreakGlassMoments {
	/**
	 * Constructor.
	 *
	 * @param int $takenAt    When it was taken.
	 * @param int $until      When it ends by itself.
	 * @param int $chainStart When the first take of an unbroken run of takes began.
	 */
	public function __construct(
		public int $takenAt,
		public int $until,
		public int $chainStart,
	) {
	}//end __construct()
}//end class
