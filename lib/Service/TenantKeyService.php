<?php

/**
 * Tenant HMAC Key Service
 *
 * Manages per-tenant HMAC keys, kept for audit-trail evidence signing.
 * The audit-trail hash chain itself (AuditHashService) is not keyed with
 * them: it is a plain SHA-256 chain.
 * Each tenant has exactly one active 256-bit key at a time. On first
 * access a fresh key is generated, encrypted at rest via ICrypto, and
 * persisted. Annual rotation is driven by admin action or cron; this
 * method always returns the CURRENT active key.
 *
 * Security design:
 * - Keys are NEVER exposed through any REST endpoint.
 * - Storage is encrypted via OCP\Security\ICrypto (AES-CBC with an
 *   HMAC-SHA512, keyed off the instance secret).
 * - This service is an internal server-side API only; it is not wired
 *   into any HTTP controller.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/saas-multi-tenant/spec.md#tenantkeyservice-must-be-di-registered-as-a-server-side-internal-api
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service;

use DateTime;
use OCA\OpenRegister\Kernel\Contracts\Core\TenantKeyRotationInterface;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use OCP\Security\ICrypto;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Provides per-tenant HMAC keys for audit-trail evidence signing.
 *
 * @package OCA\OpenRegister\Service
 *
 * @psalm-suppress UnusedClass
 */
class TenantKeyService implements TenantKeyRotationInterface {
	/**
	 * Table that stores encrypted tenant keys.
	 *
	 * @var string
	 */
	private const TABLE = 'openregister_tenant_keys';

	/**
	 * Length of the random key material in bytes (256 bits).
	 *
	 * @var int
	 */
	private const KEY_BYTES = 32;

	/**
	 * Constructor.
	 *
	 * Note on randomness: this service uses PHP's `random_bytes()` directly
	 * (see generateKey()). It does NOT inject `ISecureRandom`. Both back
	 * the same OS CSPRNG; `random_bytes()` is preferable here because it
	 * raises a typed exception on entropy failure rather than returning a
	 * short string, and the resulting bytes can be hex-encoded without an
	 * extra alphabet round-trip. Don't reintroduce ISecureRandom as a
	 * constructor parameter unless an actual call site needs it — it is
	 * misleading dead-code if it isn't called.
	 *
	 * @param IDBConnection $db Database connection
	 * @param ICrypto $crypto Nextcloud crypto service (encrypt/decrypt at rest)
	 * @param LoggerInterface $logger PSR logger
	 */
	public function __construct(
		private readonly IDBConnection $db,
		private readonly ICrypto $crypto,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Return the current active HMAC key for the given tenant.
	 *
	 * On the very first call for a tenant a fresh 256-bit key is generated,
	 * encrypted, stored, and returned.  Subsequent calls return the same
	 * plaintext key until a rotation is performed.
	 *
	 * @param string $tenantId Tenant identifier (e.g. organisation UUID)
	 *
	 * @return string Raw binary key material (32 bytes / 256 bit)
	 *
	 * @throws RuntimeException When key decryption fails
	 *
	 * @spec openspec/specs/saas-multi-tenant/spec.md#per-tenant-active-hmac-key-must-be-a-single-most-recent-row
	 */
	public function getCurrentTenantKey(string $tenantId): string {
		$row = $this->fetchActiveRow(tenantId: $tenantId);

		if ($row === null) {
			return $this->bootstrapKey(tenantId: $tenantId);
		}

		return $this->decrypt(ciphertext: $row['encrypted_key'], tenantId: $tenantId);
	}//end getCurrentTenantKey()

	/**
	 * Rotate the HMAC key for the given tenant.
	 *
	 * The old key is retained in the table (status = 'retired') so that
	 * verifiers can still re-check evidence records signed under it.
	 * A fresh key is inserted with status = 'active'. Both happen in one
	 * transaction, so a failed insert never leaves the tenant without an
	 * active key.
	 *
	 * Returns metadata ONLY — never the plaintext key material. Callers that
	 * legitimately need the new active key after rotation must call
	 * getCurrentTenantKey() in the same request. This keeps the public API
	 * surface free of audit signing material so a future REST/CLI wiring
	 * cannot accidentally leak it. (See file-level docblock: "Keys are
	 * NEVER exposed through any REST endpoint.")
	 *
	 * @param string $tenantId Tenant identifier
	 *
	 * @return array{
	 *     tenant_id: string,
	 *     rotated_at: string,
	 *     retired_key_id: int|null
	 * } Rotation metadata: the tenant, the ISO-8601 rotation timestamp, and
	 *   the primary-key id of the row that was retired (or null when there
	 *   was no prior active key for this tenant).
	 *
	 * @throws RuntimeException When key encryption fails
	 *
	 * @spec openspec/specs/saas-multi-tenant/spec.md#new-active-keys-must-be-stored-encrypted-with-status-active
	 */
	#[\Override]
	public function rotateTenantKey(string $tenantId): array {
		$rotatedAt    = (new DateTime())->format('c');
		$retiredKeyId = $this->swapActiveKey(tenantId: $tenantId, rotatedAt: $rotatedAt);

		$this->logger->info('Rotated tenant HMAC key', ['tenant_id' => $tenantId, 'rotated_at' => $rotatedAt]);

		return [
			'tenant_id' => $tenantId,
			'rotated_at' => $rotatedAt,
			'retired_key_id' => $retiredKeyId,
		];
	}//end rotateTenantKey()

	/**
	 * Retire the tenant's active key and insert its successor in one transaction;
	 * a failure in either step rolls both back.
	 *
	 * @param string $tenantId  The tenant identifier.
	 * @param string $rotatedAt The ISO-8601 rotation timestamp, the new key's creation time.
	 *
	 * @return int|null The id of the retired row, or null when the tenant had no active key.
	 *
	 * @throws \Throwable Whatever either step throws, after the rollback.
	 *
	 * @spec openspec/specs/saas-multi-tenant/spec.md#new-active-keys-must-be-stored-encrypted-with-status-active
	 */
	private function swapActiveKey(string $tenantId, string $rotatedAt): ?int {
		$this->db->beginTransaction();
		try {
			$retiredKeyId = $this->retireActiveKey(tenantId: $tenantId);
			$this->insertKey(tenantId: $tenantId, createdAt: $rotatedAt);
			$this->db->commit();
		} catch (\Throwable $e) {
			$this->db->rollBack();
			throw $e;
		}

		return $retiredKeyId;
	}//end swapActiveKey()

	/**
	 * Retire the tenant's active key row, if there is one.
	 *
	 * @param string $tenantId Tenant identifier
	 *
	 * @return int|null The retired row id, or null when there was no active key.
	 */
	private function retireActiveKey(string $tenantId): ?int {
		$oldRow = $this->fetchActiveRow(tenantId: $tenantId);
		if ($oldRow === null) {
			return null;
		}

		$retiredKeyId = (int)$oldRow['id'];
		$this->retireRow(id: $retiredKeyId);
		return $retiredKeyId;
	}//end retireActiveKey()

	/**
	 * Whether a tenant has an active key, without creating one.
	 *
	 * @param string $tenantId Tenant identifier
	 *
	 * @return bool True when an active key row exists.
	 *
	 * @spec openspec/specs/saas-multi-tenant/spec.md
	 */
	#[\Override]
	public function hasActiveKey(string $tenantId): bool {
		return $this->fetchActiveRow(tenantId: $tenantId) !== null;
	}//end hasActiveKey()

	/**
	 * Fetch the active key row for a tenant, or null if none exists.
	 *
	 * @param string $tenantId Tenant identifier
	 *
	 * @return array<string,mixed>|null Database row or null
	 *
	 * @spec openspec/specs/saas-multi-tenant/spec.md
	 */
	private function fetchActiveRow(string $tenantId): ?array {
		$qb = $this->db->getQueryBuilder();

		$qb->select('id', 'encrypted_key')
			->from(self::TABLE)
			->where($qb->expr()->eq('tenant_id', $qb->createNamedParameter($tenantId, IQueryBuilder::PARAM_STR)))
			->andWhere($qb->expr()->eq('status', $qb->createNamedParameter('active', IQueryBuilder::PARAM_STR)))
			->orderBy('id', 'DESC')
			->setMaxResults(1);

		return $this->firstRow(qb: $qb);
	}//end fetchActiveRow()

	/**
	 * Run a select and return its first row, or null when it has none.
	 *
	 * @param IQueryBuilder $qb The prepared select.
	 *
	 * @return array<string,mixed>|null Database row or null
	 */
	private function firstRow(IQueryBuilder $qb): ?array {
		$result = $qb->executeQuery();
		$row = $result->fetch();
		$result->closeCursor();

		if ($row === false) {
			return null;
		}

		return $row;
	}//end firstRow()

	/**
	 * Generate a fresh key, persist it, and return the plaintext key.
	 *
	 * @param string $tenantId Tenant identifier
	 *
	 * @return string Raw plaintext key material
	 */
	private function bootstrapKey(string $tenantId): string {
		$issuedAt = (new DateTime())->format('c');
		$rawKey = $this->insertKey(tenantId: $tenantId, createdAt: $issuedAt);

		$this->logger->info(
			'Bootstrapped new tenant HMAC key',
			['tenant_id' => $tenantId, 'issued_at' => $issuedAt]
		);

		return $rawKey;
	}//end bootstrapKey()

	/**
	 * Generate 256 bits of cryptographically secure random key material.
	 *
	 * Returns the raw bytes encoded as a 64-character lowercase hex string
	 * so the value is safely stored / transported as a string.
	 *
	 * @return string 64-character hex string (32 raw bytes)
	 */
	private function generateKey(): string {
		// ISecureRandom::generate produces URL-safe chars; we need raw bytes.
		// Use random_bytes (CSPRNG) and encode as hex for safe string storage.
		return bin2hex(random_bytes(self::KEY_BYTES));
	}//end generateKey()

	/**
	 * Generate a fresh key, encrypt it and insert it as the new active key row.
	 *
	 * @param string $tenantId  Tenant identifier
	 * @param string $createdAt ISO-8601 timestamp
	 *
	 * @return string The plaintext key (64-char hex)
	 *
	 * @spec openspec/specs/saas-multi-tenant/spec.md
	 */
	private function insertKey(string $tenantId, string $createdAt): string {
		$rawKey = $this->generateKey();
		$this->insertActiveRow(tenantId: $tenantId, encrypted: $this->crypto->encrypt($rawKey), createdAt: $createdAt);

		return $rawKey;
	}//end insertKey()

	/**
	 * Insert an encrypted key as the tenant's active key row.
	 *
	 * @param string $tenantId  Tenant identifier
	 * @param string $encrypted The encrypted key
	 * @param string $createdAt ISO-8601 timestamp
	 *
	 * @return void
	 */
	private function insertActiveRow(string $tenantId, string $encrypted, string $createdAt): void {
		$qb = $this->db->getQueryBuilder();
		$qb->insert(self::TABLE)
			->values(
				[
					'tenant_id' => $qb->createNamedParameter($tenantId, IQueryBuilder::PARAM_STR),
					'encrypted_key' => $qb->createNamedParameter($encrypted, IQueryBuilder::PARAM_STR),
					'status' => $qb->createNamedParameter('active', IQueryBuilder::PARAM_STR),
					'created_at' => $qb->createNamedParameter($createdAt, IQueryBuilder::PARAM_STR),
				]
			)
			->executeStatement();
	}//end insertActiveRow()

	/**
	 * Mark a key row as retired.
	 *
	 * @param int $id Primary key of the row to retire
	 *
	 * @return void
	 */
	private function retireRow(int $id): void {
		$qb = $this->db->getQueryBuilder();
		$qb->update(self::TABLE)
			->set('status', $qb->createNamedParameter('retired', IQueryBuilder::PARAM_STR))
			->where(
				$qb->expr()->eq('id', $qb->createNamedParameter($id, IQueryBuilder::PARAM_INT))
			)
			->executeStatement();
	}//end retireRow()

	/**
	 * Decrypt a ciphertext produced by ICrypto::encrypt.
	 *
	 * @param string $ciphertext Encrypted key material
	 * @param string $tenantId Tenant identifier (used only for log context)
	 *
	 * @return string Plaintext key material
	 *
	 * @throws RuntimeException When decryption produces an empty result
	 */
	private function decrypt(string $ciphertext, string $tenantId): string {
		$plaintext = $this->crypto->decrypt($ciphertext);

		if ($plaintext === '') {
			throw new RuntimeException(
				"TenantKeyService: decryption returned empty string for tenant '{$tenantId}'"
			);
		}

		return $plaintext;
	}//end decrypt()
}//end class
