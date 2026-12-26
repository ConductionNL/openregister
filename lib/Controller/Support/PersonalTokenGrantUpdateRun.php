<?php

/**
 * OpenRegister personal token grant update run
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
use OCA\OpenRegister\Service\Rbac\PersonalTokenRef;
use OCA\OpenRegister\Service\Rbac\TokenGrant;
use OCA\OpenRegister\Service\Rbac\TokenGrantWrite;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use OCP\IUser;

/**
 * Puts a grant on one of the caller's tokens, or replaces it, once the caller is known to be allowed to.
 *
 * @spec openspec/specs/auth-system/spec.md#requirement-a-token-carries-a-required-end-date-and-is-warned-before-it-lapses-req-sat-003
 */
final class PersonalTokenGrantUpdateRun {
	/**
	 * Bundle the collaborators.
	 *
	 * @param PersonalTokenGrantsServices $services Store, callers, issuing and previewing.
	 * @param IUser|null                  $user     The issuer, whose own rights cap the grant.
	 * @param TokenGrantCeiling|null      $ceiling  Refuses a grant beyond the issuer's own rights (REQ-RAH-002).
	 *
	 * @spec openspec/specs/auth-system/spec.md#requirement-a-token-carries-a-required-end-date-and-is-warned-before-it-lapses-req-sat-003
	 */
	public function __construct(
		private readonly PersonalTokenGrantsServices $services,
		private readonly ?IUser $user,
		private readonly ?TokenGrantCeiling $ceiling=null,
	) {
	}//end __construct()

	/**
	 * Store the grant the request carries on the token; a changed end date is recorded as a renewal.
	 *
	 * @param IRequest $request The request.
	 * @param string   $uid     The calling user's uid.
	 * @param string   $tokenId The token id.
	 *
	 * @return JSONResponse The stored record; 403 or 422 when refused.
	 *
	 * @spec openspec/specs/auth-system/spec.md#requirement-a-token-carries-a-required-end-date-and-is-warned-before-it-lapses-req-sat-003
	 */
	public function answer(IRequest $request, string $uid, string $tokenId): JSONResponse {
		$now      = new DateTimeImmutable();
		$grant    = $request->getParam(TokenGrant::KEY);
		$refusals = new PersonalTokenGrantRefusals(services: $this->services, user: $this->user, ceiling: $this->ceiling);
		$refusal  = $refusals->forGrant(grant: $grant, now: $now);
		if ($refusal !== null) {
			return $refusal;
		}

		$description = new PersonalTokenGrantDescription();
		$record      = $this->services->store->write(
			token: new PersonalTokenRef(uid: $uid, tokenId: $tokenId),
			issue: new TokenGrantWrite(grant: $grant, actor: $uid, now: $now, label: $description->labelOf(label: $request->getParam('label')))
		);

		return new JSONResponse(data: $description->describe(tokenId: $tokenId, record: $record));
	}//end answer()
}//end class
