<?php

/**
 * Moves the legacy Nextcloud-vault credential secrets into Doriath without waiting for a read.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Credential
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/credential-broker/spec.md#requirement-lazy-migration-of-vault-secrets-to-doriath
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Credential;

use OCA\OpenRegister\Db\ObjectEntity;
use OCP\DB\QueryBuilder\IQueryBuilder;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * The eager half of the vault to Doriath migration (#4010).
 *
 * The lazy migration only moves a personal secret when its owner reads it in a
 * session, so a credential nobody opened kept failing every background call.
 * This sweep reads the vault rows by their stored owner instead of the session
 * user, and moves a row only when the credential object agrees on who owns it:
 * a personal row must sit under the credential's owner, an organisation row
 * under the system identity. A secret Doriath already holds is never
 * overwritten; the vault row is then residue and is cleared, as the lazy path
 * would. Every other doubt keeps the vault row. Secrets are never logged.
 *
 * @spec openspec/specs/credential-broker/spec.md#requirement-lazy-migration-of-vault-secrets-to-doriath
 */
class VaultBacklogMigrator {

	/**
	 * The vault key prefix of a credential secret ({@see NextcloudVaultCredentialStore}).
	 *
	 * @var string
	 */
	public const KEY_PREFIX = 'openregister/credential/';

	/**
	 * The most vault rows one sweep looks at.
	 *
	 * @var integer
	 */
	public const BATCH = 500;

	/**
	 * The organisation scope; its vault rows sit under the system identity ''.
	 *
	 * @var string
	 */
	private const SCOPE_ORGANISATION = 'organisation';

	/**
	 * Constructor.
	 *
	 * @param VaultBacklogStores      $stores      The vault and its row list, Doriath and whether it is active.
	 * @param OAuth2CredentialObjects $credentials Loads the credential object to check its owner and scope.
	 * @param LoggerInterface         $logger      Secret-free counts and reasons.
	 */
	public function __construct(
		private readonly VaultBacklogStores $stores,
		private readonly OAuth2CredentialObjects $credentials,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Move one batch of vault rows into Doriath.
	 *
	 * @param integer $limit The most rows to look at.
	 *
	 * @return array{migrated: int, cleared: int, kept: int} Rows moved, residue rows cleared, rows left in the vault.
	 *
	 * @spec openspec/specs/credential-broker/spec.md#requirement-lazy-migration-of-vault-secrets-to-doriath
	 */
	public function migrate(int $limit=self::BATCH): array {
		$tally = ['migrated' => 0, 'cleared' => 0, 'kept' => 0];
		if ($this->stores->resolver->isDoriathEligible() === false) {
			return $tally;
		}

		foreach ($this->vaultRows(limit: $limit) as $row) {
			$outcome = $this->migrateRow(owner: $row['owner'], identifier: $row['identifier']);
			$tally[$outcome]++;
		}

		return $tally;
	}//end migrate()

	/**
	 * Move one vault row, or say why it stays.
	 *
	 * @param string $owner      The vault row's user ('' is the system identity).
	 * @param string $identifier The vault key, `openregister/credential/<uuid>`.
	 *
	 * @return string One of `migrated`, `cleared` or `kept`.
	 */
	private function migrateRow(string $owner, string $identifier): string {
		$uuid  = substr($identifier, strlen(self::KEY_PREFIX));
		$scope = $this->scopeIfOwnerMatches(uuid: $uuid, owner: $owner);
		$held  = ($scope === null) ? null : $this->stores->doriath->holds(uuid: $uuid);
		if ($held === null) {
			return 'kept';
		}

		if ($held === false) {
			return $this->moveSecret(row: ['owner' => $owner, 'identifier' => $identifier], scope: (string)$scope);
		}

		return $this->clearResidue(owner: $owner, identifier: $identifier);
	}//end migrateRow()

	/**
	 * Clear a vault row whose secret Doriath already holds.
	 *
	 * @param string $owner      The vault row's user ('' is the system identity).
	 * @param string $identifier The vault key, `openregister/credential/<uuid>`.
	 *
	 * @return string Always `cleared`.
	 */
	private function clearResidue(string $owner, string $identifier): string {
		$this->stores->vault->delete($owner, $identifier);

		return 'cleared';
	}//end clearResidue()

	/**
	 * Copy a vault secret Doriath does not hold yet into Doriath, then clear the vault row.
	 *
	 * @param array{owner: string, identifier: string} $row   The vault row.
	 * @param string                                   $scope The credential's scope.
	 *
	 * @return string `migrated`, or `kept` when the vault value is empty or the write failed.
	 */
	private function moveSecret(array $row, string $scope): string {
		$uuid   = substr($row['identifier'], strlen(self::KEY_PREFIX));
		$secret = $this->stores->vault->retrieve($row['owner'], $row['identifier']);
		if (is_string($secret) === false || $secret === '') {
			return 'kept';
		}

		if ($this->putSecret(uuid: $uuid, secret: $secret, scope: $scope) === false) {
			return 'kept';
		}

		$this->stores->vault->delete($row['owner'], $row['identifier']);

		return 'migrated';
	}//end moveSecret()

	/**
	 * Write a secret into Doriath, logging the failure without the secret.
	 *
	 * @param string $uuid   The credential UUID.
	 * @param string $secret The vault value.
	 * @param string $scope  The credential's scope.
	 *
	 * @return boolean True when Doriath took the secret.
	 */
	private function putSecret(string $uuid, string $secret, string $scope): bool {
		try {
			$this->stores->doriath->put(uuid: $uuid, secret: $secret, scope: $scope);
		} catch (Throwable $e) {
			$this->logger->warning(
				'[VaultBacklogMigrator] moving a vault secret failed; vault row kept',
				['credential' => $uuid, 'error' => $e->getMessage()]
			);
			return false;
		}

		return true;
	}//end putSecret()

	/**
	 * The credential's scope when the vault row sits under the right owner, else null.
	 *
	 * @param string $uuid  The credential UUID.
	 * @param string $owner The vault row's user ('' is the system identity).
	 *
	 * @return string|null The scope, or null when the credential is gone or the owners differ.
	 */
	private function scopeIfOwnerMatches(string $uuid, string $owner): ?string {
		$credential = $this->findCredential(uuid: $uuid);
		if ($credential === null) {
			return null;
		}

		return $this->scopeFor(credential: $credential, owner: $owner);
	}//end scopeIfOwnerMatches()

	/**
	 * Load the credential object, or null when it is gone or the lookup threw.
	 *
	 * @param string $uuid The credential UUID.
	 *
	 * @return ObjectEntity|null The credential object, or null.
	 */
	private function findCredential(string $uuid): ?ObjectEntity {
		try {
			return $this->credentials->find(credentialId: $uuid);
		} catch (Throwable $e) {
			$this->logger->warning(
				'[VaultBacklogMigrator] the credential lookup threw; vault row kept',
				['credential' => $uuid, 'error' => $e->getMessage()]
			);
			return null;
		}
	}//end findCredential()

	/**
	 * The credential's scope when the vault row's owner is the one that scope requires, else null.
	 *
	 * An organisation secret sits under the system identity ''; any other scope is a personal
	 * secret under the credential's own owner.
	 *
	 * @param ObjectEntity $credential The credential object.
	 * @param string       $owner      The vault row's user ('' is the system identity).
	 *
	 * @return string|null `organisation` or `personal`, or null when the owners differ.
	 */
	private function scopeFor(ObjectEntity $credential, string $owner): ?string {
		$scope = (string)($credential->getObject()['scope'] ?? 'personal');
		if ($scope === self::SCOPE_ORGANISATION) {
			return self::organisationScope(owner: $owner);
		}

		return self::personalScope(credential: $credential, owner: $owner);
	}//end scopeFor()

	/**
	 * `organisation` when the vault row sits under the system identity, else null.
	 *
	 * @param string $owner The vault row's user ('' is the system identity).
	 *
	 * @return string|null The scope, or null when a user holds the row.
	 */
	private static function organisationScope(string $owner): ?string {
		if ($owner !== '') {
			return null;
		}

		return self::SCOPE_ORGANISATION;
	}//end organisationScope()

	/**
	 * `personal` when the vault row sits under the credential's own owner, else null.
	 *
	 * @param ObjectEntity $credential The credential object.
	 * @param string       $owner      The vault row's user ('' is the system identity).
	 *
	 * @return string|null The scope, or null when the owners differ.
	 */
	private static function personalScope(ObjectEntity $credential, string $owner): ?string {
		if ($owner !== '' && $credential->getOwner() === $owner) {
			return 'personal';
		}

		return null;
	}//end personalScope()

	/**
	 * The vault rows that hold a credential secret, oldest first.
	 *
	 * @param integer $limit The most rows to return.
	 *
	 * @return list<array{owner: string, identifier: string}> The rows, without their secrets.
	 */
	protected function vaultRows(int $limit): array {
		$rows   = [];
		$result = $this->vaultRowsQuery(limit: $limit)->executeQuery();
		while (($row = $result->fetch()) !== false) {
			$rows[] = [
				'owner'      => (string)($row['user'] ?? ''),
				'identifier' => (string)$row['identifier'],
			];
		}

		$result->closeCursor();

		return $rows;
	}//end vaultRows()

	/**
	 * The query for the vault rows that hold a credential secret.
	 *
	 * @param integer $limit The most rows to return.
	 *
	 * @return IQueryBuilder The query, oldest row first.
	 */
	private function vaultRowsQuery(int $limit): IQueryBuilder {
		$qb      = $this->stores->db->getQueryBuilder();
		$pattern = $this->stores->db->escapeLikeParameter(self::KEY_PREFIX).'%';
		$qb->select('user', 'identifier')
			->from('credentials')
			->where($qb->expr()->like('identifier', $qb->createNamedParameter($pattern, IQueryBuilder::PARAM_STR)))
			->orderBy('id', 'ASC')
			->setMaxResults($limit);

		return $qb;
	}//end vaultRowsQuery()
}//end class
