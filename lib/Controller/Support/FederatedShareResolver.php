<?php

/**
 * FederatedShareResolver — finds the share a token names and decides whether it may be served.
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

use OCA\OpenRegister\Db\FederatedShare;
use OCA\OpenRegister\Db\FederatedShareMapperInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\FederationShareServiceInterface;
use OCA\OpenRegister\Service\Federation\RemoteRecipientGate;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Resolves the accepted or writable share a presented token names, throttling bad tokens.
 *
 * @spec openspec/specs/federation-scope-enforcement/spec.md
 */
final class FederatedShareResolver {
	/**
	 * Constructor.
	 *
	 * @param FederatedShareMapperInterface   $shareMapper       Federated-share persistence.
	 * @param FederationShareServiceInterface $shareService      Share management.
	 * @param FederatedShareThrottle          $throttle          Registers failed token presentations.
	 * @param FederatedShareReach             $reach             What a share reaches.
	 * @param RemoteRecipientGate             $remoteRecipients  Judges the share's recipient by the deny rules.
	 * @param LoggerInterface                 $logger            Logger.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly FederatedShareMapperInterface $shareMapper,
		private readonly FederationShareServiceInterface $shareService,
		private readonly FederatedShareThrottle $throttle,
		private readonly FederatedShareReach $reach,
		private readonly RemoteRecipientGate $remoteRecipients,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Resolve a share that grants write access (accepted, read-write, bound to an organisation), or null.
	 *
	 * @param string $shareToken The scoped bearer share token.
	 *
	 * @return FederatedShare|null The writable share, else null.
	 */
	public function resolveWritableShare(string $shareToken): ?FederatedShare {
		$share = $this->resolveAcceptedShare(shareToken: $shareToken);
		if ($share === null || $share->getPermissions() !== 'read-write' || (string)$share->getOrganisation() === '') {
			return null;
		}

		return $share;
	}//end resolveWritableShare()

	/**
	 * The writable share when it may write the object, else the response that refuses the write.
	 *
	 * @param string $shareToken The scoped bearer share token.
	 * @param string $id         The object id/uuid taken from the URL.
	 * @param string $verb       The write verb, judged against the recipient's deny rules.
	 *
	 * @return array{share: FederatedShare, uuid: string}|JSONResponse The share and the uuid of the
	 *                                                                 object it may write, or a 403, 404 or 500 response.
	 */
	public function writableTarget(string $shareToken, string $id, string $verb): array|JSONResponse {
		$share = $this->resolveWritableShare(shareToken: $shareToken);
		if ($share === null) {
			return new JSONResponse(data: ['error' => 'Invalid share or read-only'], statusCode: Http::STATUS_FORBIDDEN);
		}

		$target = $this->lookedUpWriteTarget(share: $share, id: $id);
		if ($target instanceof JSONResponse) {
			return $target;
		}

		// The recipient is a principal: a deny on the write verb refuses it, as it would refuse a local caller.
		if ($this->remoteRecipients->refuses(share: $share, object: $target, verb: $verb) === true) {
			return new JSONResponse(data: ['error' => 'Not permitted for this recipient'], statusCode: Http::STATUS_FORBIDDEN);
		}

		return ['share' => $share, 'uuid' => (string) $target->getUuid()];
	}//end writableTarget()

	/**
	 * The object a write addresses when the share reaches it, else a 404 (not reached, or no uuid) or a 500 (lookup failed).
	 *
	 * @param FederatedShare $share The writable share being served.
	 * @param string         $id    The object id/uuid taken from the URL.
	 *
	 * @return ObjectEntity|JSONResponse The object, or the 404 or 500 response.
	 */
	private function lookedUpWriteTarget(FederatedShare $share, string $id): ObjectEntity|JSONResponse {
		try {
			$target = $this->reach->reachableEntity(share: $share, id: $id);
		} catch (Throwable $e) {
			$this->logger->error('[Federation] write target lookup failed: ' . $e->getMessage());
			return new JSONResponse(data: ['error' => 'Could not read shared object'], statusCode: Http::STATUS_INTERNAL_SERVER_ERROR);
		}

		// The write names the object the guard checked by its uuid; one without a uuid is not written.
		if ($target === null || (string) ($target->getUuid() ?? '') === '') {
			return new JSONResponse(data: ['error' => 'Not found'], statusCode: Http::STATUS_NOT_FOUND);
		}

		return $target;
	}//end lookedUpWriteTarget()

	/**
	 * Resolve an outgoing, accepted share by token, or null.
	 *
	 * @param string $shareToken The scoped bearer share token.
	 *
	 * @return FederatedShare|null The share when valid + accepted, else null.
	 */
	public function resolveAcceptedShare(string $shareToken): ?FederatedShare {
		$share = $this->findShareByToken(shareToken: $shareToken);

		// Only outgoing shares are served here, and only once accepted.
		if ($share === null || self::isLiveOutgoing(share: $share) === false) {
			$this->throttle->registerFailedAttempt();
			return null;
		}

		return $this->servableShare(share: $share);
	}//end resolveAcceptedShare()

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
		$refusal = $this->shareService->servingRefusal(share: $share);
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
			return $this->shareMapper->findByToken(shareToken: $shareToken);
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
	private static function isLiveOutgoing(FederatedShare $share): bool {
		return $share->getDirection() === 'outgoing' && $share->getStatus() !== 'revoked' && $share->getStatus() !== 'declined';
	}//end isLiveOutgoing()
}//end class
