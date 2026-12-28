<?php

/**
 * OpenRegister PersonalTokenGrantCeilingCheck
 *
 * Refuses a token grant beyond the issuer's own rights.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/rbac-scopes/spec.md#requirement-nobody-grants-a-right-they-do-not-hold-req-rah-002
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use OCA\OpenRegister\Service\Authorization\TokenGrantCeiling;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IUserSession;

/**
 * The 403 naming every right a token grant would give beyond what the
 * signed-in issuer holds (REQ-RAH-002).
 *
 * @spec openspec/specs/rbac-scopes/spec.md#requirement-nobody-grants-a-right-they-do-not-hold-req-rah-002
 */
final class PersonalTokenGrantCeilingCheck {

	/**
	 * Constructor.
	 *
	 * @param IUserSession           $userSession The issuer.
	 * @param TokenGrantCeiling|null $ceiling     The ceiling; a default one when null.
	 */
	public function __construct(
		private readonly IUserSession $userSession,
		private readonly ?TokenGrantCeiling $ceiling=null,
	) {
	}//end __construct()

	/**
	 * Refuse a token grant that names a verb on a schema the issuer does not hold there.
	 *
	 * @param array<string, mixed> $grant The grant as sent.
	 *
	 * @return JSONResponse|null A 403 naming every excess right, or null when the grant may be stored.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md#requirement-nobody-grants-a-right-they-do-not-hold-req-rah-002
	 */
	public function refusal(array $grant): ?JSONResponse {
		$body = ($this->ceiling ?? new TokenGrantCeiling())->refusal(issuer: $this->userSession->getUser(), grant: $grant);
		if ($body === null) {
			return null;
		}

		return new JSONResponse(data: $body, statusCode: Http::STATUS_FORBIDDEN);
	}//end refusal()
}//end class
