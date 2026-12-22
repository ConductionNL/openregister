<?php

/**
 * FederatedShareThrottle — counts a failed share-token presentation against the brute-force throttler.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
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

namespace OCA\OpenRegister\Controller\Support;

use OCP\IRequest;
use OCP\Security\Bruteforce\IThrottler;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Registers a rejected share token with the brute-force throttler.
 *
 * @spec openspec/specs/federation-scope-enforcement/spec.md
 */
final class FederatedShareThrottle {
	/**
	 * Brute-force throttler action name for failed share-token presentations.
	 *
	 * Shared by every endpoint on the federation controller so a caller cannot spread
	 * guesses across the entry points to stay under the per-action ceiling.
	 *
	 * @var string
	 */
	public const ACTION = 'openregister_federation_share_token';

	/**
	 * Constructor.
	 *
	 * @param IThrottler      $throttler Brute-force throttler for rejected tokens.
	 * @param LoggerInterface $logger    Logger.
	 * @param IRequest        $request   The current request.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly IThrottler $throttler,
		private readonly LoggerInterface $logger,
		private readonly IRequest $request,
	) {
	}//end __construct()

	/**
	 * Record a failed share-token presentation with the brute-force throttler.
	 *
	 * Every federation endpoint is `#[PublicPage]` and the share token is the
	 * ONLY credential, so an unthrottled endpoint lets a caller guess tokens at
	 * line rate — and three of these endpoints WRITE (`createObject`,
	 * `updateObject`, `deleteObject`).
	 *
	 * This sits in the shared resolver rather than in each of the six call
	 * sites deliberately: a guard added per-endpoint is a guard that the
	 * seventh endpoint forgets. It also registers the attempt where the failure
	 * is actually known, rather than relying on the caller to remember to
	 * throttle its own response.
	 *
	 * `sleepDelayOrThrowOnMax()` is NOT called here, and that is only safe
	 * because every endpoint carries `#[BruteForceProtection]`. The framework's
	 * BruteForceMiddleware calls it on the way IN, per request, using the
	 * attribute's action. Registering without that attribute would write a
	 * counter nobody ever reads — an attempt log, not a control. (That is
	 * exactly what the first draft of this change did.)
	 *
	 * Enforcing on the way in rather than here also keeps a legitimate peer
	 * holding a valid token from being delayed by another peer's failures:
	 * the delay is keyed to the failing address.
	 *
	 * @return void
	 */
	public function registerFailedAttempt(): void {
		try {
			$this->throttler->registerAttempt(
				action: self::ACTION,
				ip: $this->request->getRemoteAddress()
			);
		} catch (Throwable $e) {
			// Never let throttler bookkeeping turn a 404 into a 500.
			$this->logger->warning('[Federation] throttler registerAttempt failed: ' . $e->getMessage());
		}
	}//end registerFailedAttempt()
}//end class
