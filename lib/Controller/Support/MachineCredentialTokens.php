<?php

/**
 * Stored token grants of machine credentials: listing, issuing and removal.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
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
 * @spec openspec/specs/auth-system/spec.md#requirement-an-administrator-provisions-lists-and-revokes-machine-credentials-with-a-named-owner-req-sat-007
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use DateTimeImmutable;
use OCA\OpenRegister\Service\Rbac\PersonalTokenRef;
use OCA\OpenRegister\Service\Rbac\TokenGrant;
use OCA\OpenRegister\Service\Rbac\TokenGrantIssue;
use OCA\OpenRegister\Service\Rbac\TokenGrantWrite;
use OCP\IRequest;
use OCP\IUserSession;

/**
 * Reads, writes and removes the token grants behind machine credentials.
 *
 * @spec openspec/specs/auth-system/spec.md#requirement-an-administrator-provisions-lists-and-revokes-machine-credentials-with-a-named-owner-req-sat-007
 */
final class MachineCredentialTokens {

	/**
	 * Constructor.
	 *
	 * @param MachineCredentialsServices $services    Accounts, passwords, grants and platform.
	 * @param IUserSession               $userSession The calling administrator.
	 *
	 * @spec openspec/specs/auth-system/spec.md#requirement-an-administrator-provisions-lists-and-revokes-machine-credentials-with-a-named-owner-req-sat-007
	 */
	public function __construct(
		private readonly MachineCredentialsServices $services,
		private readonly IUserSession $userSession,
	) {
	}//end __construct()

	/**
	 * The issue request for the grant in the request, or null when it carries no grant object.
	 *
	 * @param IRequest $request The request
	 *
	 * @return TokenGrantIssue|null
	 *
	 * @spec openspec/specs/auth-system/spec.md#requirement-an-administrator-provisions-lists-and-revokes-machine-credentials-with-a-named-owner-req-sat-007
	 */
	public function issueFrom(IRequest $request): ?TokenGrantIssue {
		$grant = $request->getParam(TokenGrant::KEY);
		if (is_array($grant) === false) {
			return null;
		}

		return new TokenGrantIssue(grant: $grant, issuerVerbs: $this->services->grants->catalogue->verbs(), now: new DateTimeImmutable());
	}//end issueFrom()

	/**
	 * The ids of every stored token grant, per user.
	 *
	 * @return array<string, list<string>>
	 *
	 * @spec openspec/specs/auth-system/spec.md#requirement-an-administrator-provisions-lists-and-revokes-machine-credentials-with-a-named-owner-req-sat-007
	 */
	public function tokenIdsByUser(): array {
		$tokensByUser = [];
		foreach ($this->services->grants->store->all() as $entry) {
			$tokensByUser[$entry['uid']][] = $entry['tokenId'];
		}

		return $tokensByUser;
	}//end tokenIdsByUser()

	/**
	 * Issue the account's app password and keep the grant on the issued token.
	 *
	 * @param array<string, mixed> $account The provisioned service account
	 * @param TokenGrantIssue      $issue   The validated grant being issued
	 *
	 * @return array{tokenId: string, token: string} The issued token
	 *
	 * @spec openspec/specs/auth-system/spec.md#requirement-an-administrator-provisions-lists-and-revokes-machine-credentials-with-a-named-owner-req-sat-007
	 */
	public function storeToken(array $account, TokenGrantIssue $issue): array {
		$issued = $this->services->passwords->issue(uid: $account['uid'], name: 'OpenRegister machine credential');
		$actor  = (string)$this->userSession->getUser()?->getUID();
		$this->services->grants->store->write(
			token: new PersonalTokenRef(uid: $account['uid'], tokenId: $issued['tokenId']),
			issue: new TokenGrantWrite(grant: $issue->grant, actor: $actor, now: $issue->now, label: $account['name'])
		);

		return $issued;
	}//end storeToken()

	/**
	 * Remove every stored token grant of one user.
	 *
	 * @param string $uid The user whose grants go
	 *
	 * @return void
	 *
	 * @spec openspec/specs/auth-system/spec.md#requirement-an-administrator-provisions-lists-and-revokes-machine-credentials-with-a-named-owner-req-sat-007
	 */
	public function removeGrantsOf(string $uid): void {
		foreach ($this->services->grants->store->all() as $entry) {
			if ($entry['uid'] === $uid) {
				$this->services->grants->store->remove(uid: $uid, tokenId: $entry['tokenId']);
			}
		}
	}//end removeGrantsOf()

	/**
	 * The tokens of one account, with grant, expiry and last use.
	 *
	 * @param string       $uid      The account.
	 * @param list<string> $tokenIds Its token ids that carry a grant.
	 *
	 * @return list<array<string, mixed>> The tokens.
	 *
	 * @spec openspec/specs/auth-system/spec.md#requirement-an-administrator-provisions-lists-and-revokes-machine-credentials-with-a-named-owner-req-sat-007
	 */
	public function tokensOf(string $uid, array $tokenIds): array {
		$tokens = [];
		foreach ($tokenIds as $tokenId) {
			$token = $this->tokenOf(uid: $uid, tokenId: $tokenId);
			if ($token !== null) {
				$tokens[] = $token;
			}
		}

		return $tokens;
	}//end tokensOf()

	/**
	 * One token as the list shows it, or null when no grant is stored for it.
	 *
	 * @param string $uid     The service account
	 * @param string $tokenId The token
	 *
	 * @return array<string, mixed>|null
	 */
	private function tokenOf(string $uid, string $tokenId): ?array {
		$record = $this->services->grants->store->read(uid: $uid, tokenId: $tokenId);
		if ($record === null) {
			return null;
		}

		$grant = $record['grant'] ?? null;

		return [
			'tokenId'   => $tokenId,
			'label'     => ($record['label'] ?? null),
			'grant'     => $grant,
			'expiresAt' => self::expiryOf(grant: $grant),
			'lastUsed'  => $this->services->passwords->lastUsed(tokenId: $tokenId),
		];
	}//end tokenOf()

	/**
	 * The expiry a stored grant names, or null when the grant is not readable.
	 *
	 * @param mixed $grant The stored grant
	 *
	 * @return mixed
	 */
	private static function expiryOf(mixed $grant): mixed {
		if (is_array($grant) === false) {
			return null;
		}

		return ($grant['expiresAt'] ?? null);
	}//end expiryOf()
}//end class
