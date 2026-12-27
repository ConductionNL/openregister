<?php

/**
 * BrokerSessionNonce: binds a browser broker call to the app whose page was booted.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Credential
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/credential-broker/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Credential;

use OCP\IAppConfig;
use OCP\IConfig;
use OCP\ISession;
use OCP\IUserSession;

/**
 * A per-app session nonce for the session broker path (#2718).
 *
 * The nonce is an HMAC over the app id, the session user and the session id,
 * keyed with the instance secret. The server mints it for the app whose page
 * it renders, so the browser receives a nonce only for that app; the broker
 * recomputes it and refuses a call whose body names another app. Nothing is
 * stored: a new session or another user yields another nonce.
 *
 * @spec openspec/specs/credential-broker/spec.md
 */
final class BrokerSessionNonce {

	/**
	 * Constructor.
	 *
	 * @param IConfig      $config      Holds the instance secret.
	 * @param ISession     $session     The PHP session the nonce is bound to.
	 * @param IUserSession $userSession The logged-in user the nonce is bound to.
	 * @param IAppConfig   $appConfig   Holds whether a call without a nonce is refused.
	 */
	public function __construct(
		private readonly IConfig $config,
		private readonly ISession $session,
		private readonly IUserSession $userSession,
		private readonly IAppConfig $appConfig,
	) {
	}//end __construct()

	/**
	 * Whether a session broker call without a nonce is refused.
	 *
	 * Off until the shared frontend sends the nonce everywhere; a call that does
	 * carry one is always checked.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/credential-broker/spec.md
	 */
	public function required(): bool {
		return $this->appConfig->getValueBool('openregister', 'broker_session_nonce_required', false);
	}//end required()

	/**
	 * The nonce for an app in this session, or null without a user, session or secret.
	 *
	 * @param string $appId The app whose page is rendered.
	 *
	 * @return string|null
	 *
	 * @spec openspec/specs/credential-broker/spec.md
	 */
	public function mint(string $appId): string|null {
		$appId  = trim($appId);
		$user   = $this->userSession->getUser();
		$secret = $this->config->getSystemValueString('secret', '');
		if ($appId === '' || $user === null || $secret === '') {
			return null;
		}

		$sessionId = $this->sessionId();
		if ($sessionId === '') {
			return null;
		}

		$material = 'openregister-broker-session|'.$appId.'|'.$user->getUID().'|'.$sessionId;

		return hash_hmac('sha256', $material, $secret);
	}//end mint()

	/**
	 * The current session's id, or '' when it cannot be read.
	 *
	 * @return string The session id, or ''.
	 */
	private function sessionId(): string {
		try {
			return $this->session->getId();
		} catch (\Throwable $e) {
			return '';
		}
	}//end sessionId()

	/**
	 * Whether a nonce was minted for this app in this session.
	 *
	 * @param string $appId The app id the call names.
	 * @param string $nonce The nonce the call carries.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/credential-broker/spec.md
	 */
	public function verify(string $appId, string $nonce): bool {
		$expected = $this->mint(appId: $appId);
		if ($expected === null || $nonce === '') {
			return false;
		}

		return hash_equals($expected, $nonce);
	}//end verify()
}//end class
