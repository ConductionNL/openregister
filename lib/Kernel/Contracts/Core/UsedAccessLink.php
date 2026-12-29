<?php

/**
 * OpenRegister UsedAccessLink
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Contracts
 * @package  OCA\OpenRegister\Kernel\Contracts\Core
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/public-access-links/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Core;

/**
 * The parts of an access link that its use is recorded under: who acted, with what, on whose behalf.
 *
 * Core builds it from its link row; the audit trail (Compliance) reads it without naming the entity.
 *
 * @spec openspec/specs/public-access-links/spec.md#requirement-a-revoked-or-expired-link-answers-404-and-every-use-is-recorded-req-abl-003
 */
final class UsedAccessLink {

	/**
	 * Constructor.
	 *
	 * @param string             $uuid          The link's uuid.
	 * @param string             $principalId   The audit actor, as `link:<uuid>`.
	 * @param string             $principalName The name shown beside the link's acts.
	 * @param array<int, string> $capabilities  The capabilities the link declares.
	 * @param string|null        $subjectType   The kind of subject the link was handed to, or null.
	 * @param string|null        $subjectId     The subject's id, or null.
	 */
	public function __construct(
		public readonly string $uuid,
		public readonly string $principalId,
		public readonly string $principalName,
		public readonly array $capabilities,
		public readonly ?string $subjectType=null,
		public readonly ?string $subjectId=null,
	) {
	}//end __construct()
}//end class
