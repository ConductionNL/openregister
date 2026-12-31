<?php

/**
 * FederatedWriteTargets: what a federated write may touch, judged before the write runs.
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
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\Federation\PlainQueryMatch;
use OCA\OpenRegister\Service\Federation\RecipientAct;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Decides whether a read-write share may create a new object, and which existing object an
 * update or delete through a share may write, answering a refusal as the response to send.
 *
 * FederatedShareReach keeps no state of its own (its serve context is set on the shared object
 * service), so this class may hold its own instance, as FederatedObjectChanges does.
 *
 * @spec openspec/specs/federation-scope-enforcement/spec.md
 */
final class FederatedWriteTargets {
	/**
	 * Finds a share by token.
	 *
	 * @var FederatedShareLookup
	 */
	private readonly FederatedShareLookup $lookup;

	/**
	 * What a share reaches.
	 *
	 * @var FederatedShareReach
	 */
	private readonly FederatedShareReach $reach;

	/**
	 * A share's scope config.
	 *
	 * @var FederatedShareScope
	 */
	private readonly FederatedShareScope $scope;

	/**
	 * Constructor.
	 *
	 * @param FederationControllerServices $services The federation controller services.
	 * @param LoggerInterface              $logger   Logger for a failed target lookup.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly FederationControllerServices $services,
		private readonly LoggerInterface $logger,
	) {
		$this->lookup = new FederatedShareLookup(services: $services, logger: $logger);
		$this->reach = new FederatedShareReach(services: $services);
		$this->scope = new FederatedShareScope(services: $services);
	}//end __construct()

	/**
	 * Whether a share's scope covers an object about to be created.
	 *
	 * A schema or register share covers any new object in its table. An object share
	 * grants one existing object, so it covers none. A query share covers a new object
	 * only when each of its conditions is a plain value (or list of values) on a property
	 * the payload sets to that value; a condition this check cannot read, such as an
	 * operator, `_ids` or a search, covers nothing.
	 *
	 * @param FederatedShare       $share The share being served.
	 * @param array<string, mixed> $data  The payload to create.
	 *
	 * @return bool Whether the create falls inside the share.
	 *
	 * @spec openspec/specs/federation-scope-enforcement/spec.md
	 */
	public function admitsNewObject(FederatedShare $share, array $data): bool {
		if ($share->getScope() === 'object') {
			return false;
		}

		if ($share->getScope() !== 'query') {
			return true;
		}

		if (is_array($share->getQueryFilter()) === false) {
			return false;
		}

		return (new PlainQueryMatch())->admits(filters: $this->scope->scopeConfig(share: $share)['filters'], data: $data);
	}//end admitsNewObject()

	/**
	 * The writable share when it may write the object, else the response that refuses the write.
	 *
	 * @param string $shareToken The scoped bearer share token.
	 * @param string $ip         The caller's address, for the brute-force throttle.
	 * @param string $id         The object id/uuid taken from the URL.
	 * @param string $verb       The write verb, judged against the recipient's deny rules.
	 *
	 * @return array{share: FederatedShare, uuid: string}|JSONResponse The share and the uuid of the
	 *                                                                 object it may write, or a 403, 404 or 500 response.
	 *
	 * @spec openspec/specs/federation-scope-enforcement/spec.md
	 */
	public function writableTarget(string $shareToken, string $ip, string $id, string $verb): array|JSONResponse {
		$share = $this->lookup->resolveWritableShare(shareToken: $shareToken, ip: $ip);
		if ($share === null) {
			return new JSONResponse(data: ['error' => 'Invalid share or read-only'], statusCode: Http::STATUS_FORBIDDEN);
		}

		$target = $this->lookedUpWriteTarget(share: $share, id: $id);
		if ($target instanceof JSONResponse) {
			return $target;
		}

		// The recipient is a principal: a deny on the write verb refuses it, as it would refuse a local caller.
		if ($this->services->remoteRecipients->refuses(share: $share, act: new RecipientAct(object: $target, verb: $verb)) === true) {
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
}//end class
