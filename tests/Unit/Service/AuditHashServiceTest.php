<?php

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

use OCA\OpenRegister\Db\AuditTrail;
use OCA\OpenRegister\Service\AuditHashService;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use OCP\Lock\ILockingProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Unit tests for AuditHashService.
 */
class AuditHashServiceTest extends TestCase {
	private AuditHashService $service;
	private IDBConnection&MockObject $db;
	private ILockingProvider&MockObject $lockingProvider;
	private LoggerInterface&MockObject $logger;

	protected function setUp(): void {
		parent::setUp();

		$this->db = $this->createMock(IDBConnection::class);
		$this->lockingProvider = $this->createMock(ILockingProvider::class);
		$this->logger = $this->createMock(LoggerInterface::class);
		$this->service = new AuditHashService(
			$this->db,
			new \OCA\OpenRegister\Service\AuditSealStore($this->lockingProvider, $this->createMock(\OCP\IAppConfig::class)),
			$this->logger
		);
	}

	/**
	 * The chain's seed is v2.
	 *
	 * Moved from v1 when the flow-attribution fields joined the canonical JSON
	 * (ADR-003 Rule 4: the seed and the canonical form are one identity and are
	 * versioned together). The v1 value is asserted to be DIFFERENT rather than
	 * simply dropped, so a revert of the seed — which would silently make every
	 * re-sealed row unverifiable — fails here instead of in production.
	 */
	public function testGetGenesisHash(): void {
		$expected = hash('sha256', 'openregister-genesis-v2');
		$result = $this->service->getGenesisHash();

		$this->assertSame($expected, $result);
		$this->assertSame(64, strlen($result));
		$this->assertNotSame(
			hash('sha256', 'openregister-genesis-v1'),
			$result,
			'The seed must not fall back to v1: rows re-sealed under v2 would stop verifying.'
		);
	}

	public function testGetGenesisHashIsConsistent(): void {
		$first = $this->service->getGenesisHash();
		$second = $this->service->getGenesisHash();

		$this->assertSame($first, $second);
	}

	/**
	 * @spec openspec/specs/audit-hash-chain/spec.md#scenario-canonical-json-excludes-hash-fields
	 */
	public function testGetCanonicalJsonExcludesHashFields(): void {
		$entry = new AuditTrail();
		$entry->setUuid('test-uuid');
		$entry->setAction('create');
		$entry->setHash('somehash');
		$entry->setPreviousHash('prevhash');

		$json = $this->service->getCanonicalJson($entry);
		$data = json_decode($json, true);

		$this->assertArrayNotHasKey('hash', $data);
		$this->assertArrayNotHasKey('previousHash', $data);
		$this->assertArrayHasKey('uuid', $data);
		$this->assertArrayHasKey('action', $data);
	}

	public function testGetCanonicalJsonHasSortedKeys(): void {
		$entry = new AuditTrail();
		$entry->setUuid('test-uuid');
		$entry->setAction('create');
		$entry->setUser('admin');

		$json = $this->service->getCanonicalJson($entry);
		$data = json_decode($json, true);
		$keys = array_keys($data);

		$sorted = $keys;
		sort($sorted);

		$this->assertSame($sorted, $keys);
	}

	public function testComputeHashReturns64CharHex(): void {
		$entry = new AuditTrail();
		$entry->setUuid('test-uuid');
		$entry->setAction('create');

		$previousHash = $this->service->getGenesisHash();
		$hash = $this->service->computeHash($entry, $previousHash);

		$this->assertSame(64, strlen($hash));
		$this->assertMatchesRegularExpression('/^[a-f0-9]{64}$/', $hash);
	}

	public function testComputeHashIsDeterministic(): void {
		$entry = new AuditTrail();
		$entry->setUuid('test-uuid');
		$entry->setAction('create');

		$previousHash = $this->service->getGenesisHash();
		$hash1 = $this->service->computeHash($entry, $previousHash);
		$hash2 = $this->service->computeHash($entry, $previousHash);

		$this->assertSame($hash1, $hash2);
	}

	public function testComputeHashDiffersWithDifferentPreviousHash(): void {
		$entry = new AuditTrail();
		$entry->setUuid('test-uuid');
		$entry->setAction('create');

		$hash1 = $this->service->computeHash($entry, 'aaaa');
		$hash2 = $this->service->computeHash($entry, 'bbbb');

		$this->assertNotSame($hash1, $hash2);
	}

	public function testComputeHashDiffersWithDifferentEntryData(): void {
		$previousHash = $this->service->getGenesisHash();

		$entry1 = new AuditTrail();
		$entry1->setUuid('uuid-1');
		$entry1->setAction('create');

		$entry2 = new AuditTrail();
		$entry2->setUuid('uuid-2');
		$entry2->setAction('update');

		$hash1 = $this->service->computeHash($entry1, $previousHash);
		$hash2 = $this->service->computeHash($entry2, $previousHash);

		$this->assertNotSame($hash1, $hash2);
	}
}
