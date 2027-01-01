<?php

/**
 * OAuth2InstanceHost: the injectable face of the per-account API host rules.
 *
 * Mastodon and Bluesky have no single API host: the host belongs to the connected
 * ACCOUNT's own server. Their catalogue entries therefore declare
 * `baseUrlFrom: "instanceBaseUrl"` instead of a fixed `baseUrl`, and the host comes
 * from the credential's own metadata.
 *
 * That MOVES the host-lock rather than removing it, and this class is where the
 * move is paid for. The host is checked once, at mint, and then pinned onto the
 * credential and made immutable, so a credential is locked to one server for its
 * whole life — a narrower statement than a shared catalogue entry can make, because
 * it is per credential rather than per provider.
 *
 * The rules exist for two different reasons. `https`, no userinfo, no query and no
 * fragment keep the resolved URL from being anything other than a host: a userinfo
 * component in particular is how `https://api.example.com@evil.example/` reads as
 * one host to a person and another to a parser. The private-address rules stop the
 * broker being turned into a request forger against the instance's own network —
 * the broker holds credentials and makes outbound calls, which is precisely the
 * shape an SSRF wants.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Credential
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Credential;

use InvalidArgumentException;

/**
 * The per-account API host guard, for callers holding the interface.
 *
 * The rules themselves live in {@see OAuth2InstanceOrigin}, static and stateless on
 * purpose: nobody can inject a version of a host-lock that says yes.
 */
final class OAuth2InstanceHost implements OAuth2InstanceHostInterface {
	/**
	 * The normalised origin of a candidate instance base URL, for callers holding the interface.
	 *
	 * @param string $candidate The URL supplied at connect time.
	 *
	 * @return string The normalised origin (`https://host` with no trailing slash).
	 *
	 * @throws InvalidArgumentException When the candidate is not a safe, absolute https origin.
	 *
	 * @spec openspec/specs/credential-oauth2-token-set/spec.md#requirement-a-per-account-host-is-pinned-at-mint-and-immutable-afterwards
	 */
	#[\Override]
	public function origin(string $candidate): string {
		return OAuth2InstanceOrigin::normalise(candidate: $candidate);
	}//end origin()
}//end class
