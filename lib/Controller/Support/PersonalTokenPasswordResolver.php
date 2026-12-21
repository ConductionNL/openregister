<?php

/**
 * OpenRegister PersonalTokenPasswordResolver
 *
 * Names one of the caller's app passwords by the password itself.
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
 * @spec openspec/specs/auth-system/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\Authentication\Token\IToken;
use OCP\IRequest;
use Throwable;

/**
 * POST /api/tokens/grants/resolve after the change check: the pasted app
 * password resolved to the caller's token id, name and grant. A password that
 * is not a token, or is somebody else's, answers the same 404.
 *
 * @spec openspec/specs/auth-system/spec.md#requirement-a-token-or-consumer-may-carry-a-grant-narrower-than-its-user
 */
final class PersonalTokenPasswordResolver {

	/**
	 * Describes a stored grant.
	 *
	 * @var PersonalTokenGrantView
	 */
	private readonly PersonalTokenGrantView $view;

	/**
	 * Constructor.
	 *
	 * @param IRequest                    $request  The request carrying the password.
	 * @param PersonalTokenGrantsServices $services Store and callers.
	 */
	public function __construct(
		private readonly IRequest $request,
		private readonly PersonalTokenGrantsServices $services,
	) {
		$this->view = new PersonalTokenGrantView();
	}//end __construct()

	/**
	 * `{tokenId, name, grant}` for the caller's token, or 422/404.
	 *
	 * @param string $uid The caller.
	 *
	 * @return JSONResponse The resolved token, or a refusal.
	 *
	 * @spec openspec/specs/auth-system/spec.md#requirement-a-token-or-consumer-may-carry-a-grant-narrower-than-its-user
	 */
	public function respond(string $uid): JSONResponse {
		$password = $this->request->getParam('password');
		if (is_string($password) === false || trim($password) === '') {
			return new JSONResponse(data: ['error' => 'an app password is required'], statusCode: Http::STATUS_UNPROCESSABLE_ENTITY);
		}

		$token = $this->tokenOf(password: trim($password));
		if ($token === null || $token->getUID() !== $uid) {
			return new JSONResponse(data: ['error' => 'This is not one of your app passwords'], statusCode: Http::STATUS_NOT_FOUND);
		}

		return new JSONResponse(data: $this->resolved(uid: $uid, token: $token));
	}//end respond()

	/**
	 * The token behind an app password, or null when it is none.
	 *
	 * @param string $password The pasted app password.
	 *
	 * @return IToken|null The token, or null.
	 */
	private function tokenOf(string $password): ?IToken {
		try {
			return $this->services->callers->tokenProvider?->getToken($password);
		} catch (Throwable $unknown) {
			return null;
		}
	}//end tokenOf()

	/**
	 * The token's id, name and described grant.
	 *
	 * @param string $uid   The caller.
	 * @param IToken $token The caller's token.
	 *
	 * @return array{tokenId: string, name: string, grant: array<string, mixed>|null}
	 */
	private function resolved(string $uid, IToken $token): array {
		$tokenId   = (string) $token->getId();
		$record    = $this->services->store->read(uid: $uid, tokenId: $tokenId);
		$described = null;
		if ($record !== null) {
			$described = $this->view->describe(tokenId: $tokenId, record: $record);
		}

		return [
			'tokenId' => $tokenId,
			'name'    => $token->getName(),
			'grant'   => $described,
		];
	}//end resolved()
}//end class
