<?php

/**
 * The reference a JWT use is recorded under.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Consumer
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/auth-system/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Consumer;

/**
 * The JWT's own `jti`, else the issuer's uuid.
 *
 * The JWT's own id lets a single credential be revoked by name. The token
 * itself is never passed on: the audit trail is shipped off the instance and
 * retained for years, and a credential in it is a breach waiting for somebody
 * to grep for it.
 *
 * @spec openspec/specs/auth-system/spec.md
 */
final class JwtReference {

	/**
	 * The reference a JWT use is recorded under.
	 *
	 * @param array<string, mixed> $payload The verified JWT payload.
	 * @param ResolvedConsumer     $issuer  The consumer that issued the token.
	 *
	 * @return string|null The reference.
	 *
	 * @spec openspec/specs/auth-system/spec.md
	 */
	public function of(array $payload, ResolvedConsumer $issuer): string|null {
		if (isset($payload['jti']) === true && is_string($payload['jti']) === true && $payload['jti'] !== '') {
			return $payload['jti'];
		}

		return $issuer->uuid;
	}//end of()
}//end class
