<?php

/**
 * OpenRegister NextcloudAppPasswordIssuer
 *
 * Issues a service account's app password through Nextcloud's own token store.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Authorization
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/auth-system/spec.md#requirement-an-administrator-provisions-lists-and-revokes-machine-credentials-with-a-named-owner-req-sat-007
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Authorization;

use OCP\Authentication\Token\IProvider as PublicTokenProvider;
use OCP\Authentication\Token\IToken;
use OCP\Security\ISecureRandom;
use Psr\Container\ContainerInterface;
use RuntimeException;
use Throwable;

/**
 * App passwords through Nextcloud's token manager.
 *
 * 🔴 PRIVATE API, IN THIS ONE PLACE. The public token provider can read and
 * invalidate tokens but cannot create one: only the server's own provider
 * (`OC\Authentication\Token\IProvider`) generates an app password. It is
 * fetched from the container by name so nothing else in the app depends on
 * it, and a server that renames it fails here with a clear message instead
 * of at boot.
 *
 * @spec openspec/specs/auth-system/spec.md#requirement-an-administrator-provisions-lists-and-revokes-machine-credentials-with-a-named-owner-req-sat-007
 */
class NextcloudAppPasswordIssuer implements AppPasswordIssuerInterface {

	/**
	 * The server's token provider, by name.
	 *
	 * @var string
	 */
	private const SERVER_PROVIDER = 'OC\\Authentication\\Token\\IProvider';

	/**
	 * Length of an app password, as Nextcloud's own generator makes them.
	 *
	 * @var int
	 */
	private const TOKEN_LENGTH = 72;

	/**
	 * Constructor.
	 *
	 * @param ContainerInterface  $container The server container holding the token provider.
	 * @param PublicTokenProvider $tokens    Revokes a user's tokens.
	 * @param ISecureRandom       $random    Makes the password.
	 */
	public function __construct(
		private readonly ContainerInterface $container,
		private readonly PublicTokenProvider $tokens,
		private readonly ISecureRandom $random,
	) {
	}//end __construct()

	/**
	 * Issue a permanent app password for a user.
	 *
	 * @param string $uid  The user the password authenticates as.
	 * @param string $name The name the token carries in the user's device list.
	 *
	 * @return array{token: string, tokenId: string} The password, shown once, and its token id.
	 *
	 * @spec openspec/specs/auth-system/spec.md#requirement-an-administrator-provisions-lists-and-revokes-machine-credentials-with-a-named-owner-req-sat-007
	 */
	#[\Override]
	public function issue(string $uid, string $name): array {
		$password = $this->newPassword();
		$token    = $this->provider()->generateToken(
			$password,
			$uid,
			$uid,
			null,
			$name,
			IToken::PERMANENT_TOKEN,
			IToken::DO_NOT_REMEMBER
		);

		return ['token' => $password, 'tokenId' => (string)$token->getId()];
	}//end issue()

	/**
	 * A fresh random app password of TOKEN_LENGTH letters and digits.
	 *
	 * @return string The password.
	 */
	private function newPassword(): string {
		return $this->random->generate(
			self::TOKEN_LENGTH,
			ISecureRandom::CHAR_UPPER.ISecureRandom::CHAR_LOWER.ISecureRandom::CHAR_DIGITS
		);
	}//end newPassword()

	/**
	 * When a token was last used.
	 *
	 * @param string $tokenId The token id.
	 *
	 * @return int|null A Unix timestamp, or null when the token is unknown.
	 *
	 * @spec openspec/specs/auth-system/spec.md#requirement-an-administrator-provisions-lists-and-revokes-machine-credentials-with-a-named-owner-req-sat-007
	 */
	#[\Override]
	public function lastUsed(string $tokenId): ?int {
		try {
			$token = $this->provider()->getTokenById((int)$tokenId);
		} catch (Throwable $unknown) {
			return null;
		}

		if (method_exists($token, 'getLastActivity') === false) {
			return null;
		}

		return (int)$token->getLastActivity();
	}//end lastUsed()

	/**
	 * Revoke every app password of a user.
	 *
	 * @param string $uid The user.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/auth-system/spec.md#requirement-an-administrator-provisions-lists-and-revokes-machine-credentials-with-a-named-owner-req-sat-007
	 */
	#[\Override]
	public function revokeAll(string $uid): void {
		$this->tokens->invalidateTokensOfUser($uid, null);
	}//end revokeAll()

	/**
	 * The server's token provider.
	 *
	 * @return object The provider, with `generateToken()` and `getTokenById()`.
	 *
	 * @throws RuntimeException When the server has none under that name.
	 */
	private function provider(): object {
		try {
			return $this->container->get(self::SERVER_PROVIDER);
		} catch (Throwable $missing) {
			throw new RuntimeException('This Nextcloud offers no token provider to issue an app password with.', 0, $missing);
		}
	}//end provider()
}//end class
