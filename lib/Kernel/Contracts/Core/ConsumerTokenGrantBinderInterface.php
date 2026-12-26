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

use OCP\ICacheFactory;

/**
 * What the consumer authorisation (Integrations) runs once it accepted a
 * consumer's credential, without naming the Core TokenGrantSource
 * (ADR-013 Rule 1), which implements it.
 */
interface ConsumerTokenGrantBinderInterface {

	/**
	 * Bind the consumer's stored grant to this request and count the call against its rate limit.
	 *
	 * A consumer without a grant binds null, which narrows nothing.
	 *
	 * @param array<string, mixed>|null $storedAuthorization The consumer's stored authorisation configuration.
	 * @param string                    $tokenId             The grant id: the consumer's uuid, or a fallback.
	 * @param ICacheFactory|null        $cacheFactory        Distributed cache for the rate limit; null skips the count.
	 * @param int                       $now                 The current time (unix seconds).
	 *
	 * @return void
	 *
	 * @throws \OCA\OpenRegister\Exception\TokenRateLimitExceededException When the call is over the grant's limit.
	 *
	 * @spec openspec/specs/auth-system/spec.md
	 */
	public function bindConsumer(?array $storedAuthorization, string $tokenId, ?ICacheFactory $cacheFactory, int $now): void;
}//end interface
