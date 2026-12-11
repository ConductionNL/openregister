<?php

/**
 * Core port: client address and authentication rate limits.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Kernel
 * @package  OCA\OpenRegister\Kernel\Contracts\Core
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Core;

use OCA\OpenRegister\Service\FailedAttempt;
use OCP\IRequest;

/**
 * What a caller outside Core asks of request security (core.md section 3.2).
 *
 * Implemented by Service/SecurityService with its own methods.
 *
 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
 */
interface RequestSecurityInterface {

	/**
	 * The client address, trusting forwarded headers only from trusted proxies.
	 *
	 * @param IRequest $request The request.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	public function getTrustedClientIpAddress(IRequest $request): string;

	/**
	 * Whether an identity from an address may try to authenticate now.
	 *
	 * @param string $identity  The identity tried.
	 * @param string $ipAddress The client address.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	public function checkAuthRateLimit(string $identity, string $ipAddress): array;

	/**
	 * Count one failed authentication attempt.
	 *
	 * @param FailedAttempt $attempt The attempt.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	public function recordFailedAuthAttempt(FailedAttempt $attempt): void;

	/**
	 * Clear the authentication rate-limit counters of an identity from an address, after it authenticated.
	 *
	 * @param string $identity  The identity that authenticated.
	 * @param string $ipAddress The client address.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	public function recordSuccessfulAuth(string $identity, string $ipAddress): void;

	/**
	 * Lift the rate limits of a user.
	 *
	 * @param string $username The user.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	public function clearUserRateLimits(string $username): void;

	/**
	 * Lift the rate limits of an address.
	 *
	 * @param string $ipAddress The address.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	public function clearIpRateLimits(string $ipAddress): void;
}//end interface
