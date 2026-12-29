<?php

/**
 * Checks that an Authorization header is a non-empty Bearer value.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Consumer
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/authorization-service-public-hardened/specs/auth-system/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Consumer;

use OCA\OpenRegister\Exception\AuthenticationException;

/**
 * An Authorization header that must carry a Bearer token.
 *
 * @spec openspec/changes/authorization-service-public-hardened/specs/auth-system/spec.md
 */
final class BearerHeader {

	/**
	 * Constructor.
	 *
	 * @param string $header The Authorization header value.
	 */
	public function __construct(
		private readonly string $header
	) {
	}//end __construct()

	/**
	 * Refuse a header that is not a non-empty Bearer value.
	 *
	 * @return void
	 *
	 * @throws AuthenticationException If the method is not Bearer or the token is empty.
	 *
	 * @spec openspec/changes/authorization-service-public-hardened/specs/auth-system/spec.md
	 */
	public function assertPresent(): void {
		if (str_starts_with(haystack: $this->header, needle: 'Bearer') === false) {
			throw new AuthenticationException(
				message: 'Invalid method',
				details: ['reason' => 'The authentication method you are using is not allowed on this resource.']
			);
		}

		if (ltrim(substr($this->header, strlen('Bearer'))) === '') {
			throw new AuthenticationException(message: 'Invalid token', details: ['reason' => 'Bearer token value is empty.']);
		}
	}//end assertPresent()
}//end class
