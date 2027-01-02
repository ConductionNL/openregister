<?php

/**
 * The app password a request's session holds, and the Nextcloud token behind it.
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
 * @spec openspec/specs/auth-system/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Rbac;

use OCP\Authentication\Token\IProvider as ITokenProvider;
use OCP\Authentication\Token\IToken;
use OCP\ISession;
use Throwable;

/**
 * Reads the personal token a request was opened with.
 *
 * Nextcloud accepts an app password before any OpenRegister code runs; the
 * only thread back to it is the session's `app_password`.
 *
 * @spec openspec/specs/auth-system/spec.md
 */
class PersonalTokenSession {

	/**
	 * The session key Nextcloud keeps an API caller's app password under.
	 *
	 * @var string
	 */
	public const SESSION_KEY = 'app_password';

	/**
	 * Constructor.
	 *
	 * @param ISession       $session       The current session.
	 * @param ITokenProvider $tokenProvider Resolves an app password to its token.
	 */
	public function __construct(
		private readonly ISession $session,
		private readonly ITokenProvider $tokenProvider,
	) {
	}//end __construct()

	/**
	 * The app password the session holds.
	 *
	 * @return string|null The password, or null when there is none or the session cannot be read.
	 *
	 * @spec openspec/specs/auth-system/spec.md
	 */
	public function password(): ?string {
		try {
			$password = $this->session->get(self::SESSION_KEY);
		} catch (Throwable $sessionUnavailable) {
			return null;
		}

		if (is_string($password) === false || $password === '') {
			return null;
		}

		return $password;
	}//end password()

	/**
	 * The token behind an app password.
	 *
	 * @param string $password The session's app password.
	 *
	 * @return IToken The token.
	 *
	 * @throws Throwable When the token cannot be resolved.
	 *
	 * @spec openspec/specs/auth-system/spec.md
	 */
	public function tokenOf(string $password): IToken {
		return $this->tokenProvider->getToken($password);
	}//end tokenOf()
}//end class
