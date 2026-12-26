<?php
/**
 * ConsumerGrantBinderInterface: binds an authenticated consumer's grant for the request, as a caller outside Core does it.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Contract
 * @package  OCA\OpenRegister\Kernel\Contracts\Core
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Core;

use OCP\ICacheFactory;

/**
 * The two calls the authentication path makes on the request's grant holder.
 *
 * Core's Service/Rbac/TokenGrantSource implements it and is the one shared
 * instance the alias resolves to, so binding through this port binds the same
 * grant every permission decision of the request reads.
 *
 * @spec openspec/specs/auth-system/spec.md
 */
interface ConsumerGrantBinderInterface {

	/**
	 * Bind the grant stored in a consumer's authorization block for this request.
	 *
	 * @param array<string, mixed>|null $storedAuthorization The consumer's stored authorization block, or null.
	 * @param string                    $tokenId             The id the grant is counted and logged under.
	 *
	 * @return object|null The grant now in force, or null when the consumer carries none.
	 *
	 * @spec openspec/specs/auth-system/spec.md
	 */
	public function bindFromConsumer(?array $storedAuthorization, string $tokenId): ?object;

	/**
	 * Count this call against the bound grant's own rate limit, refusing it when it is over.
	 *
	 * Throws the token rate limit exception (HTTP 429) when the call is over the limit.
	 *
	 * @param ICacheFactory|null $cacheFactory The cache the counter lives in, or null for no counting.
	 * @param int                $now          The current time (unix seconds).
	 *
	 * @return void
	 *
	 * @spec openspec/specs/auth-system/spec.md#scenario-one-runaway-integration-does-not-take-the-balie-down
	 */
	public function refuseOverBoundGrantLimit(?ICacheFactory $cacheFactory, int $now): void;
}//end interface
