<?php

/**
 * TrailRedactionRequest — what one redaction of an object's audit trail names and keeps.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Archival
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Archival;

/**
 * The profile, kept properties, remaining data and acting job of one
 * {@see ObjectTrailRedaction::redactTrail()} call.
 *
 * @spec openspec/specs/expired-object-sweep/spec.md#requirement-anonymisation-takes-the-removed-values-out-of-the-audit-trail-req-exp-004
 */
final class TrailRedactionRequest {

	/**
	 * Constructor.
	 *
	 * @param string               $profile The profile and decision the act entry names.
	 * @param array<int, string>   $keep    Properties whose values stay in the trail.
	 * @param array<string, mixed> $after   The object's data once its values are removed.
	 * @param string|null          $job     The job acting, or null when a user (or nobody) does.
	 *
	 * @spec openspec/specs/expired-object-sweep/spec.md#requirement-anonymisation-takes-the-removed-values-out-of-the-audit-trail-req-exp-004
	 */
	public function __construct(
		public readonly string $profile,
		public readonly array $keep=[],
		public readonly array $after=[],
		public readonly ?string $job=null,
	) {
	}//end __construct()
}//end class
