<?php

/**
 * OpenRegister FederationShareService.
 *
 * Manages cross-instance federated shares: minting scoped share tokens,
 * creating OUTGOING grants (a register / schema / object / query shared with an
 * organisation on another instance), listing and revoking them, and recording
 * INCOMING grants when a remote instance shares with an organisation here.
 * The OCM trust/transport layer (ICloudFederationProvider) sits on top of this
 * service; the scoped token it mints is what the federation serving endpoint
 * (FederationController) and the remote FederatedObjectSourceProvider use.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service;

use InvalidArgumentException;
use OCA\OpenRegister\Db\FederatedShare;
use OCA\OpenRegister\Db\FederatedShareMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\FederationShareGrantorInterface;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCA\OpenRegister\Exception\FederatedShareNotDeliveredException;
use OCA\OpenRegister\Exception\NotAuthorizedException;
use OCA\OpenRegister\Service\Federation\FederationShareRules;
use OCA\OpenRegister\Service\Federation\FederationShareRuntime;
use OCA\OpenRegister\Service\Federation\OcmShareSender;
use OCA\OpenRegister\Service\Federation\ShareCrosses;
use OCA\OpenRegister\Service\Federation\ShareFields;
use OCP\Security\ISecureRandom;

/**
 * Create, list, renew and revoke federated shares.
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects) Each collaborator is one share concern: storage, grant, creator, lifetime.
 */
class FederationShareService implements FederationShareServiceInterface {

	/**
	 * Recognised share scopes.
	 *
	 * @var string[]
	 */
	private const SCOPES = ['register', 'schema', 'object', 'query'];

	/**
	 * Recognised permission grants.
	 *
	 * @var string[]
	 */
	private const PERMISSIONS = ['read', 'read-write'];

	/**
	 * Query filter keys that would move the search to another register or schema.
	 *
	 * @var string[]
	 */
	private const RETARGETING_FILTER_KEYS = ['register', 'schema'];

	/**
	 * Constructor.
	 *
	 * @param FederatedShareMapperInterface   $shareMapper Federated-share persistence.
	 * @param FederationShareGrantorInterface $grantor     The signed-in user granting or managing a share.
	 * @param FederationShareRules            $rules       The creator check and the lifetime a share is served for.
	 * @param FederationShareRuntime          $runtime     Token generator, logger and the optional OCM sender.
	 */
	public function __construct(
		private readonly FederatedShareMapperInterface $shareMapper,
		private readonly FederationShareGrantorInterface $grantor,
		private readonly FederationShareRules $rules,
		private readonly FederationShareRuntime $runtime,
	) {
	}//end __construct()

	/**
	 * Why a share may not be served now, or null when its creator still holds what it hands out.
	 *
	 * Asked on every use of a share token, so a creator who loses a right, or is
	 * removed, stops the share at once. A share without a recorded creator is refused,
	 * and so is a share past its expiry.
	 *
	 * @param FederatedShare $share The share about to be served.
	 *
	 * @return string|null The refusal.
	 *
	 * @spec openspec/specs/federation-scope-enforcement/spec.md#requirement-a-share-never-grants-more-than-its-creator-holds-req-fse-005
	 */
	#[\Override]
	public function servingRefusal(FederatedShare $share): ?string {
		if ($this->rules->lifetime->hasExpired(share: $share) === true) {
			return 'the share has expired';
		}

		return $this->rules->creatorCheck->refusal(share: $share);
	}//end servingRefusal()

	/**
	 * Give a share a new lifetime from now; only its creator may, while they hold what it grants.
	 *
	 * @param int $id The share id.
	 *
	 * @return FederatedShare The renewed share.
	 *
	 * @throws \OCP\AppFramework\Db\DoesNotExistException When the share is not one of the active organisation's.
	 * @throws NotAuthorizedException When the caller did not create the share, it is no longer live,
	 *                                or the caller no longer holds the rights it grants.
	 *
	 * @spec openspec/specs/federation-scope-enforcement/spec.md
	 */
	#[\Override]
	public function renewShare(int $id): FederatedShare {
		$share  = $this->shareMapper->find(id: $id);
		$caller = $this->grantor->userId();
		self::assertRenewableBy(share: $share, caller: $caller);

		$refusal = $this->grantor->refusal(share: $share);
		if ($refusal !== null) {
			throw new NotAuthorizedException(message: $refusal);
		}

		$renewed = $this->shareMapper->updateFromArray(id: $id, data: ['expiresAt' => $this->rules->lifetime->newExpiry()]);
		$this->runtime->logger->info('[Federation] Renewed an outgoing share', ['actor' => $caller, 'share' => $id]);

		return $renewed;
	}//end renewShare()

	/**
	 * Refuse a renewal by anyone but the share's creator, or of a share that is not a live outgoing one.
	 *
	 * @param FederatedShare $share  The share.
	 * @param string|null    $caller The calling user id, null when nobody is signed in.
	 *
	 * @return void
	 *
	 * @throws NotAuthorizedException When the caller did not create the share or it is no longer live.
	 */
	private static function assertRenewableBy(FederatedShare $share, string|null $caller): void {
		if ($caller === null || $caller !== $share->getOwner()) {
			throw new NotAuthorizedException(message: 'Only the creator of a share may renew it.');
		}

		if ($share->getDirection() !== 'outgoing' || in_array($share->getStatus(), ['revoked', 'declined'], true) === true) {
			throw new NotAuthorizedException(message: 'Only a live outgoing share can be renewed.');
		}
	}//end assertRenewableBy()

	/**
	 * Create an outgoing federated share and mint its scoped token.
	 *
	 * @param array<string, mixed> $params Share parameters: scope, register,
	 *                                     schema, objectUri, queryFilter,
	 *                                     sharedWith (slug@host), permissions,
	 *                                     remoteInstanceUrl.
	 *
	 * @return FederatedShare The persisted share (carrying the minted token).
	 *
	 * @throws \InvalidArgumentException When scope, permissions or query filter are invalid.
	 * @throws NotAuthorizedException When the caller does not hold the rights the share grants.
	 * @throws FederatedShareNotDeliveredException When the recipient's instance could not take the share.
	 *
	 * @spec openspec/specs/federation-scope-enforcement/spec.md#requirement-a-share-serves-exactly-what-its-scope-grants-req-fse-001
	 * @spec openspec/specs/federation-scope-enforcement/spec.md#requirement-a-share-never-grants-more-than-its-creator-holds-req-fse-005
	 * @spec openspec/specs/federation/spec.md#requirement-a-federated-share-declares-what-crosses-req-pcf-002
	 */
	#[\Override]
	public function createOutgoingShare(array $params): FederatedShare {
		$data  = $this->outgoingShareData(params: $params);
		$share = (new FederatedShare())->hydrate(object: $data);
		// Who minted which grant is logged; the share token itself never is.
		$context = $this->grantContext(data: $data);
		$refusal = ($this->grantor->refusal(share: $share) ?? $this->grantor->federationRefusal(share: $share));
		if ($refusal !== null) {
			$this->runtime->logger->warning('[Federation] Refused to create a share: ' . $refusal, $context);
			throw new NotAuthorizedException(message: $refusal);
		}

		$created = $this->shareMapper->createFromArray(data: $data);
		$this->runtime->logger->info('[Federation] Created an outgoing share', $context + ['share' => $created->getId()]);

		return $this->sendToRemote(share: $created);
	}//end createOutgoingShare()

	/**
	 * Send a just-created share to the recipient's instance, when it names one.
	 *
	 * A share sent over OCM waits for the recipient's answer as `pending`
	 * (still served: the local grant stands). A share the other instance could
	 * not take is revoked at once, so no live token is left behind for a share
	 * nobody received, and the caller is told.
	 *
	 * @param FederatedShare $share The stored outgoing share.
	 *
	 * @return FederatedShare The share as it now stands.
	 *
	 * @throws FederatedShareNotDeliveredException When the other instance could not take the share.
	 *
	 * @spec openspec/specs/federation/spec.md#requirement-an-object-is-shared-with-a-principal-at-another-instance-with-a-two-sided-lifecycle-req-pcf-001
	 */
	private function sendToRemote(FederatedShare $share): FederatedShare {
		if ($this->runtime->sender === null) {
			return $share;
		}

		$outcome = $this->runtime->sender->send(share: $share);
		if ($outcome === OcmShareSender::SENT) {
			return $this->shareMapper->updateFromArray(id: (int)$share->getId(), data: ['status' => 'pending']);
		}

		if ($outcome === OcmShareSender::FAILED) {
			$this->shareMapper->updateFromArray(id: (int)$share->getId(), data: ['status' => 'revoked']);
			throw new FederatedShareNotDeliveredException(message: 'The share could not be delivered to the other instance');
		}

		return $share;
	}//end sendToRemote()

	/**
	 * The validated record of an outgoing share, owned by the current user and active organisation.
	 *
	 * Outgoing token shares are immediately usable; an OCM share moves to
	 * 'accepted' once the remote confirms, but the local grant stands.
	 *
	 * @param array<string, mixed> $params The share parameters.
	 *
	 * @return array<string, mixed>
	 *
	 * @throws InvalidArgumentException When the scope, permissions or query filter are invalid.
	 *
	 * @spec openspec/specs/federation-scope-enforcement/spec.md#requirement-a-share-never-grants-more-than-its-creator-holds-req-fse-005
	 */
	private function outgoingShareData(array $params): array {
		$grant = $this->outgoingGrant(params: $params);
		return ['direction' => 'outgoing', 'shareToken' => $this->mintToken()] + $grant + [
			'organisation' => $this->activeOrganisationUuid(),
			'owner' => $this->grantor->userId(),
			'sharedWith' => ($params['sharedWith'] ?? null),
			'remoteInstanceUrl' => ($params['remoteInstanceUrl'] ?? null),
			'status' => 'accepted',
			'expiresAt' => $this->rules->lifetime->newExpiry(),
		];
	}//end outgoingShareData()

	/**
	 * What an outgoing share grants, validated: its scope, target and permissions.
	 *
	 * @param array<string, mixed> $params The share parameters.
	 *
	 * @return array<string, mixed>
	 *
	 * @throws InvalidArgumentException When the scope, permissions, query filter or field list are invalid.
	 *
	 * @spec openspec/specs/federation-scope-enforcement/spec.md#requirement-a-share-never-grants-more-than-its-creator-holds-req-fse-005
	 * @spec openspec/changes/federated-share-field-projection/specs/federation-scope-enforcement/spec.md#requirement-a-share-may-name-the-fields-it-serves-req-fse-006
	 */
	private function outgoingGrant(array $params): array {
		$scope = (string)($params['scope'] ?? 'schema');
		if (in_array($scope, self::SCOPES, true) === false) {
			throw new InvalidArgumentException('Invalid share scope: ' . $scope);
		}

		$permissions = (string)($params['permissions'] ?? 'read');
		if (in_array($permissions, self::PERMISSIONS, true) === false) {
			throw new InvalidArgumentException('Invalid permissions: ' . $permissions);
		}

		$queryFilter = ($params['queryFilter'] ?? null);
		$this->assertQueryFilterKeepsItsTarget(queryFilter: $queryFilter);
		$grant = ['queryFilter' => $queryFilter, 'permissions' => $permissions] + $this->sentParts(params: $params, permissions: $permissions);

		return ['scope' => $scope] + $this->shareTarget(params: $params) + $grant;
	}//end outgoingGrant()

	/**
	 * What of each object a share sends: the declared parts and, for a read-only share, the named fields.
	 *
	 * @param array<string, mixed> $params      The share parameters.
	 * @param string               $permissions The share's validated permissions.
	 *
	 * @return array{crosses: list<string>, fields: list<string>|null}
	 *
	 * @throws InvalidArgumentException When the parts or the field list are invalid.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) ShareFields is a stateless helper over its arguments; there is nothing to inject.
	 *
	 * @spec openspec/specs/federation/spec.md#requirement-a-federated-share-declares-what-crosses-req-pcf-002
	 * @spec openspec/changes/federated-share-field-projection/specs/federation-scope-enforcement/spec.md#requirement-a-share-may-name-the-fields-it-serves-req-fse-006
	 */
	private function sentParts(array $params, string $permissions): array {
		return [
			'crosses' => ShareCrosses::declared(requested: ($params['crosses'] ?? null)),
			'fields' => ShareFields::declared(requested: ($params['fields'] ?? null), permissions: $permissions),
		];
	}//end sentParts()

	/**
	 * What a share points at.
	 *
	 * @param array<string, mixed> $params The share parameters.
	 *
	 * @return array{register: mixed, schema: mixed, objectUri: mixed}
	 *
	 * @spec openspec/specs/federation-scope-enforcement/spec.md#requirement-a-share-never-grants-more-than-its-creator-holds-req-fse-005
	 */
	private function shareTarget(array $params): array {
		return ['register' => ($params['register'] ?? null), 'schema' => ($params['schema'] ?? null), 'objectUri' => ($params['objectUri'] ?? null)];
	}//end shareTarget()

	/**
	 * Refuse a query filter that is not a list of conditions, or that names its own register or schema.
	 *
	 * @param mixed $queryFilter The requested filter.
	 *
	 * @return void
	 *
	 * @throws \InvalidArgumentException When the filter is malformed or re-targets the search.
	 */
	private function assertQueryFilterKeepsItsTarget(mixed $queryFilter): void {
		if ($queryFilter === null) {
			return;
		}

		if (is_array($queryFilter) === false) {
			throw new InvalidArgumentException('The query filter must be a set of conditions');
		}

		$retargeting = array_intersect(array_map('strval', array_keys($queryFilter)), self::RETARGETING_FILTER_KEYS);
		if ($retargeting !== []) {
			throw new InvalidArgumentException('The query filter cannot name a register or schema; the share names them');
		}
	}//end assertQueryFilterKeepsItsTarget()

	/**
	 * Record an incoming federated share (a remote shared with an org here).
	 *
	 * @param array<string, mixed> $params Share parameters: remoteInstanceUrl,
	 *                                     shareToken, scope, register, schema,
	 *                                     objectUri, permissions, sharedWith,
	 *                                     remoteProviderId.
	 *
	 * @return FederatedShare The persisted incoming share (status 'pending').
	 */
	public function recordIncomingShare(array $params): FederatedShare {
		$remote = ['remoteInstanceUrl' => ($params['remoteInstanceUrl'] ?? null), 'remoteProviderId' => ($params['remoteProviderId'] ?? null)];
		$origin = ['direction' => 'incoming'] + $remote + ['shareToken' => (string)($params['shareToken'] ?? $this->mintToken())];
		$grant = ['scope' => (string)($params['scope'] ?? 'schema')] + $this->shareTarget(params: $params);
		return $this->shareMapper->createFromArray(
			data: $origin + $grant + [
				'permissions' => (string)($params['permissions'] ?? 'read'),
				'organisation' => $this->activeOrganisationUuid(),
				'sharedWith' => ($params['sharedWith'] ?? null),
				'status' => 'pending',
			]
		);
	}//end recordIncomingShare()

	/**
	 * List federated shares, optionally by direction.
	 *
	 * @param string|null $direction 'outgoing' | 'incoming' | null for all.
	 *
	 * The token of a share is a credential that is served without access control,
	 * so it is listed only to a caller who holds every right that share grants.
	 *
	 * @return list<array<string, mixed>> The shares for the active organisation, serialised.
	 *
	 * @spec openspec/specs/federation-scope-enforcement/spec.md#requirement-a-share-never-grants-more-than-its-creator-holds-req-fse-005
	 */
	#[\Override]
	public function listShares(?string $direction = null): array {
		$filters = [];
		if ($direction !== null && $direction !== '') {
			$filters['direction'] = $direction;
		}

		return array_map(
			fn (FederatedShare $share): array => $this->listedRow(share: $share),
			$this->shareMapper->findAll(query: ListQuery::unbounded(filters: $filters))
		);
	}//end listShares()

	/**
	 * One listed share; its token is withheld from a caller who does not hold every right it grants.
	 *
	 * @param FederatedShare $share The share.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/federation-scope-enforcement/spec.md#requirement-a-share-never-grants-more-than-its-creator-holds-req-fse-005
	 */
	private function listedRow(FederatedShare $share): array {
		$row = $share->jsonSerialize();
		if ($this->grantor->refusal(share: $share) !== null) {
			$row['shareToken'] = null;
		}

		return $row;
	}//end listedRow()

	/**
	 * Set the status of a share (e.g. accept, decline, revoke).
	 *
	 * @param int $id The share id.
	 * @param string $status The new status.
	 *
	 * @return FederatedShare The updated share.
	 *
	 * @throws \OCP\AppFramework\Db\DoesNotExistException When the share is not one of the active organisation's.
	 * @throws NotAuthorizedException When the caller does not hold the rights the share grants.
	 *
	 * @spec openspec/specs/federation-scope-enforcement/spec.md#requirement-a-share-never-grants-more-than-its-creator-holds-req-fse-005
	 */
	#[\Override]
	public function setStatus(int $id, string $status): FederatedShare {
		$current = $this->shareMapper->find(id: $id);
		$context = ['actor' => $this->actor(), 'share' => $id, 'status' => $status];
		$this->assertMayChange(share: $current, context: $context);

		$previous = $current->getStatus();
		$updated  = $this->shareMapper->updateFromArray(id: $id, data: ['status' => $status]);
		$this->runtime->logger->info('[Federation] Changed a share status', $context + ['previous' => $previous]);
		if ($this->runtime->sender !== null && $previous !== $status) {
			// REQ-PCF-001: the other side learns of a revoke, accept or decline made here.
			$this->runtime->sender->notify(share: $updated, status: $status);
		}

		return $updated;
	}//end setStatus()

	/**
	 * Refuse a change to a share whose rights the caller does not hold, logging the refusal.
	 *
	 * @param FederatedShare       $share   The share about to change.
	 * @param array<string, mixed> $context The log context: actor, share and requested status.
	 *
	 * @return void
	 *
	 * @throws NotAuthorizedException When the caller does not hold the rights the share grants.
	 */
	private function assertMayChange(FederatedShare $share, array $context): void {
		$refusal = $this->grantor->changeRefusal(share: $share);
		if ($refusal === null) {
			return;
		}

		$this->runtime->logger->warning('[Federation] Refused to change a share: ' . $refusal, $context);
		throw new NotAuthorizedException(message: $refusal);
	}//end assertMayChange()

	/**
	 * Accept or decline a share another instance sent here, and answer its sender.
	 *
	 * Only a pending incoming share can be answered; the same rights as any
	 * other change to a share apply.
	 *
	 * @param int  $id     The share id.
	 * @param bool $accept True to accept, false to decline.
	 *
	 * @return FederatedShare The answered share.
	 *
	 * @throws \OCP\AppFramework\Db\DoesNotExistException When the share is not one of the active organisation's.
	 * @throws NotAuthorizedException When the caller may not change the share.
	 * @throws InvalidArgumentException When the share is not a pending incoming share.
	 *
	 * @spec openspec/specs/federation/spec.md#requirement-an-object-is-shared-with-a-principal-at-another-instance-with-a-two-sided-lifecycle-req-pcf-001
	 */
	#[\Override]
	public function answerIncomingShare(int $id, bool $accept): FederatedShare {
		$share = $this->shareMapper->find(id: $id);
		if ($share->getDirection() !== 'incoming' || $share->getStatus() !== 'pending') {
			throw new InvalidArgumentException('Only a pending share received from another instance can be accepted or declined');
		}

		$status = 'declined';
		if ($accept === true) {
			$status = 'accepted';
		}

		return $this->setStatus(id: $id, status: $status);
	}//end answerIncomingShare()

	/**
	 * The log context of an outgoing grant: who grants what to whom, never the token.
	 *
	 * @param array<string, mixed> $data The validated share record.
	 *
	 * @return array<string, mixed>
	 */
	private function grantContext(array $data): array {
		return [
			'actor' => $this->actor(),
			'scope' => $data['scope'],
			'register' => $data['register'],
			'schema' => $data['schema'],
			'permissions' => $data['permissions'],
			'organisation' => $data['organisation'],
			'sharedWith' => $data['sharedWith'],
		];
	}//end grantContext()

	/**
	 * The signed-in user's id for a log line.
	 *
	 * @return string The uid, or "(no user)".
	 */
	private function actor(): string {
		return ($this->grantor->userId() ?? '(no user)');
	}//end actor()

	/**
	 * Resolve the active organisation UUID (null when none).
	 *
	 * @return string|null The active organisation UUID.
	 */
	private function activeOrganisationUuid(): ?string {
		try {
			return $this->grantor->organisation();
		} catch (\Throwable $e) {
			$this->runtime->logger->warning('[Federation] could not resolve active organisation: ' . $e->getMessage());
		}

		return null;
	}//end activeOrganisationUuid()

	/**
	 * Mint a scoped bearer share token.
	 *
	 * @return string A 48-char alphanumeric token.
	 */
	private function mintToken(): string {
		return $this->runtime->secureRandom->generate(48, ISecureRandom::CHAR_ALPHANUMERIC);
	}//end mintToken()
}//end class
