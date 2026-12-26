<?php

/**
 * ConsumerGrantBindingInterface: bind a consumer's stored token grant to this request.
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
 * Binds the grant a consumer's credential carries and counts the call against
 * the grant's rate limit, so the authorisation layer (Integrations) does this
 * without naming the Core TokenGrantSource (ADR-013 Rule 1). Implemented by
 * Service\Rbac\TokenGrantSource and aliased to its one shared instance.
 */
interface ConsumerGrantBindingInterface {

	/**
	 * Bind the consumer's grant (null narrows nothing) and refuse the call when it is over the grant's rate limit.
	 *
	 * @param array<string, mixed>|null $storedAuthorization The consumer's stored authorization configuration.
	 * @param string                    $tokenId             The grant id: the consumer's uuid, or a fallback.
	 * @param ICacheFactory|null        $cacheFactory        The cache the rate counter lives in, or null.
	 * @param int                       $now                 The current time (unix seconds).
	 *
	 * @return void
	 *
	 * @throws \OCA\OpenRegister\Exception\TokenRateLimitExceededException When the call is over the grant's limit.
	 *
	 * @spec openspec/specs/auth-system/spec.md#scenario-one-runaway-integration-does-not-take-the-balie-down
	 */
	public function bindConsumerGrant(?array $storedAuthorization, string $tokenId, ?ICacheFactory $cacheFactory, int $now): void;
}//end interface
