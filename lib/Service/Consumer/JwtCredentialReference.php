<?php

/**
 * OpenRegister JWT Credential Reference
 *
 * Names the credential a JWT-authenticated consumer used, without the token itself.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Consumer
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/changes/authorization-service-public-hardened/specs/auth-system/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Consumer;

/**
 * The credential a JWT names: its own id (jti) when it carries one, else the consumer's uuid.
 *
 * The token itself is never passed on: the audit trail is shipped off the
 * instance and retained for years, and a credential in it is a breach waiting
 * for somebody to grep for it. Moved out of AuthorizationService::authorizeJwt().
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Consumer
 *
 * @spec openspec/changes/authorization-service-public-hardened/specs/auth-system/spec.md
 */
final class JwtCredentialReference {

	/**
	 * The credential claimed for a JWT, so a single credential can be revoked by name.
	 *
	 * @param array            $payload The token payload.
	 * @param ResolvedConsumer $issuer  The consumer that issued the token.
	 *
	 * @return array{mechanism: string, reference: string|null} The credential.
	 *
	 * @spec openspec/changes/authorization-service-public-hardened/specs/auth-system/spec.md
	 */
	public function of(array $payload, ResolvedConsumer $issuer): array {
		$jti = ($payload['jti'] ?? null);
		if (is_string($jti) === false || $jti === '') {
			$jti = $issuer->uuid;
		}

		return ['mechanism' => 'jwt', 'reference' => $jti];
	}//end of()
}//end class
