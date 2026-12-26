<?php

/**
 * OpenRegister personal token grant refusals
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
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

namespace OCA\OpenRegister\Controller\Support;

use DateTimeImmutable;
use OCA\OpenRegister\Service\Authorization\TokenGrantCeiling;
use OCA\OpenRegister\Service\Rbac\TokenGrantIssue;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IUser;

/**
 * The reasons a personal token grant is refused before it is stored.
 *
 * @spec openspec/specs/auth-system/spec.md#requirement-a-token-carries-a-required-end-date-and-is-warned-before-it-lapses-req-sat-003
 */
final class PersonalTokenGrantRefusals {
	/**
	 * Bundle the collaborators.
	 *
	 * @param PersonalTokenGrantsServices $services Store, callers, issuing and previewing.
	 * @param IUser|null                  $user     The issuer, whose own rights cap the grant.
	 * @param TokenGrantCeiling|null      $ceiling  Refuses a grant beyond the issuer's own rights (REQ-RAH-002).
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md#requirement-nobody-grants-a-right-they-do-not-hold-req-rah-002
	 *
	 * @spec openspec/specs/auth-system/spec.md
	 */
	public function __construct(
		private readonly PersonalTokenGrantsServices $services,
		private readonly ?IUser $user,
		private readonly ?TokenGrantCeiling $ceiling=null,
	) {
	}//end __construct()

	/**
	 * Refuse a grant that is not an object or cannot be issued (422), or that exceeds the issuer's own rights (403).
	 *
	 * @param mixed             $grant The grant as sent.
	 * @param DateTimeImmutable $now   The moment of issue.
	 *
	 * @return JSONResponse|null The refusal, or null when the grant may be stored.
	 *
	 * @spec openspec/specs/auth-system/spec.md
	 */
	public function forGrant(mixed $grant, DateTimeImmutable $now): ?JSONResponse {
		if (is_array($grant) === false) {
			return $this->refusal(status: Http::STATUS_UNPROCESSABLE_ENTITY, message: 'a grant must be an object');
		}

		$refusal = $this->services->issuing->validator->refusalFor(
			issue: new TokenGrantIssue(grant: $grant, issuerVerbs: $this->services->issuing->catalogue->verbs(), now: $now)
		);
		if ($refusal !== null) {
			return $this->refusal(status: Http::STATUS_UNPROCESSABLE_ENTITY, message: $refusal);
		}

		return $this->grantCeilingRefusal(grant: $grant);
	}//end grantRefusal()

	/**
	 * Refuse a token grant that names a verb on a schema the issuer does not hold there.
	 *
	 * @param array<string, mixed> $grant The grant as sent.
	 *
	 * @return JSONResponse|null A 403 naming every excess right, or null when the grant may be stored.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md#requirement-nobody-grants-a-right-they-do-not-hold-req-rah-002
	 */
	private function grantCeilingRefusal(array $grant): ?JSONResponse {
		$body = ($this->ceiling ?? new TokenGrantCeiling())->refusal(issuer: $this->user, grant: $grant);
		if ($body === null) {
			return null;
		}

		return new JSONResponse(data: $body, statusCode: Http::STATUS_FORBIDDEN);
	}//end grantCeilingRefusal()

	/**
	 * A refusal naming its reason.
	 *
	 * @param int    $status  The HTTP status.
	 * @param string $message The reason.
	 *
	 * @return JSONResponse The refusal.
	 */
	private function refusal(int $status, string $message): JSONResponse {
		return new JSONResponse(data: ['error' => $message], statusCode: $status);
	}//end refusal()
}//end class
