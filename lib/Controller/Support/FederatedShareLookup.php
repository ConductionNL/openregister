<?php

/**
 * FederatedShareLookup: how the federation controller finds a share by its token.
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

use OCA\OpenRegister\Controller\FederationController;
use OCA\OpenRegister\Db\FederatedShare;
use OCP\AppFramework\Db\DoesNotExistException;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Finds a share by token, serves it only when live and accepted, and counts a failed attempt against the throttle.
 *
 * @spec openspec/specs/federation-scope-enforcement/spec.md
 */
final class FederatedShareLookup {
	/**
	 * Constructor.
	 *
	 * @param FederationControllerServices $services The federation controller services.
	 * @param LoggerInterface              $logger   Logger.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly FederationControllerServices $services,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Resolve an outgoing, accepted share by token, or null.
	 *
	 * @param string $shareToken The scoped bearer share token.
	 * @param string $ip         The caller's address, for the throttle.
	 *
	 * @return FederatedShare|null The share when valid + accepted, else null.
	 *
	 * @spec openspec/specs/federation-scope-enforcement/spec.md
	 */
	public function resolveAcceptedShare(string $shareToken, string $ip): ?FederatedShare {
		$share = $this->findShareByToken(shareToken: $shareToken);

		// Only outgoing shares are served here, and only once accepted.
		if ($share === null || $this->isLiveOutgoing(share: $share) === false) {
			$this->registerFailedTokenAttempt(ip: $ip);
			return null;
		}

		return $this->servableShare(share: $share);
	}//end resolveAcceptedShare()

	/**
	 * Resolve a share that grants write access (accepted, read-write, bound to an organisation), or null.
	 *
	 * @param string $shareToken The scoped bearer share token.
	 * @param string $ip         The caller's address, for the throttle.
	 *
	 * @return FederatedShare|null The writable share, else null.
	 *
	 * @spec openspec/specs/federation-scope-enforcement/spec.md
	 */
	public function resolveWritableShare(string $shareToken, string $ip): ?FederatedShare {
		$share = $this->resolveAcceptedShare(shareToken: $shareToken, ip: $ip);
		if ($share === null || $share->getPermissions() !== 'read-write' || (string)$share->getOrganisation() === '') {
			return null;
		}

		return $share;
	}//end resolveWritableShare()

	/**
	 * The share when its creator still holds what it hands out, else null (logged).
	 *
	 * Judged on every use, so a share stops serving the moment its creator loses access.
	 *
	 * @param FederatedShare $share A live outgoing share.
	 *
	 * @return FederatedShare|null The share, or null when it may not be served.
	 */
	private function servableShare(FederatedShare $share): ?FederatedShare {
		$refusal = $this->services->shareService->servingRefusal(share: $share);
		if ($refusal !== null) {
			$this->logger->warning(
				'[Federation] share not served: '.$refusal,
				['shareId' => $share->getId(), 'owner' => (string)$share->getOwner()]
			);
			return null;
		}

		return $share;
	}//end servableShare()

	/**
	 * The share a token names, or null when the token is empty, unknown or the lookup fails.
	 *
	 * @param string $shareToken The scoped bearer share token.
	 *
	 * @return FederatedShare|null The share, whatever its direction or status.
	 */
	private function findShareByToken(string $shareToken): ?FederatedShare {
		if ($shareToken === '') {
			return null;
		}

		try {
			return $this->services->shareMapper->findByToken(shareToken: $shareToken);
		} catch (DoesNotExistException $e) {
			return null;
		} catch (Throwable $e) {
			$this->logger->warning('[Federation] token lookup failed: ' . $e->getMessage());
			return null;
		}
	}//end findShareByToken()

	/**
	 * Whether a share is outgoing and neither revoked nor declined.
	 *
	 * @param FederatedShare $share The share a token named.
	 *
	 * @return bool True when the share may be served from this side.
	 */
	private function isLiveOutgoing(FederatedShare $share): bool {
		return $share->getDirection() === 'outgoing' && $share->getStatus() !== 'revoked' && $share->getStatus() !== 'declined';
	}//end isLiveOutgoing()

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
	 * @param string $ip The caller's address.
	 *
	 * @return void
	 */
	private function registerFailedTokenAttempt(string $ip): void {
		try {
			$this->services->throttler->registerAttempt(
				action: FederationController::THROTTLE_ACTION,
				ip: $ip
			);
		} catch (Throwable $e) {
			// Never let throttler bookkeeping turn a 404 into a 500.
			$this->logger->warning('[Federation] throttler registerAttempt failed: ' . $e->getMessage());
		}
	}//end registerFailedTokenAttempt()
}//end class
