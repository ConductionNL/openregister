<?php

/**
 * ConsumerTokenGrantBinderInterface: bind an accepted consumer's token grant to this request.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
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

use OCA\OpenRegister\Exception\TokenRateLimitExceededException;
use OCP\ICacheFactory;

/**
 * What the authorisation layer (Integrations) runs once a consumer's credential
 * is accepted, without naming the Core TokenGrantSource, which implements it.
 *
 * Bound to the ONE shared TokenGrantSource, so the grant bound here is the
 * grant the permission handler reads later in the same request.
 */
interface ConsumerTokenGrantBinderInterface {

	/**
	 * Bind the consumer's stored grant and count it against its own rate limit.
	 *
	 * @param array|null         $storedAuthorization The consumer's stored authorization configuration.
	 * @param string             $tokenId             Grant id: the consumer's uuid, or the caller's fallback.
	 * @param ICacheFactory|null $cacheFactory        Distributed cache for the rate limit, null to skip it.
	 * @param int                $now                 Current Unix time.
	 *
	 * @return void
	 *
	 * @throws TokenRateLimitExceededException When the grant's rate limit is spent.
	 *
	 * @spec openspec/specs/auth-system/spec.md
	 */
	public function bindConsumerGrant(?array $storedAuthorization, string $tokenId, ?ICacheFactory $cacheFactory, int $now): void;
}//end interface
