<?php

/**
 * The hash chain across the switch from raw session ids to hashed ones.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/audit-session-hash/specs/audit-trail-immutable/spec.md#requirement-an-audit-entry-stores-a-keyed-hash-of-the-session-id
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

use OCA\OpenRegister\Db\AuditTrail;
use OCA\OpenRegister\Service\AuditHashService;
use OCA\OpenRegister\Service\AuditSessionDigest;
use OCP\IAppConfig;
use OCP\IConfig;
use OCP\IDBConnection;
use OCP\Lock\ILockingProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * An old row with a raw id and a new row with a hash verify under one canonical form.
 */
class AuditSessionHashChainTest extends TestCase {
	/**
	 * The hash service under test.
	 *
	 * @var AuditHashService
	 */
	private AuditHashService $service;

	/**
	 * Set up the hash service with mocked collaborators.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->service = new AuditHashService(
			db: $this->createMock(originalClassName: IDBConnection::class),
			seal: new \OCA\OpenRegister\Service\AuditSealStore(locks: $this->createMock(originalClassName: ILockingProvider::class), appConfig: $this->createMock(originalClassName: IAppConfig::class)),
			logger: $this->createMock(originalClassName: LoggerInterface::class)
		);
	}//end setUp()

	/**
	 * A row with the given id and stored session value.
	 *
	 * @param int    $id      The row id.
	 * @param string $session The stored session value.
	 *
	 * @return AuditTrail The row.
	 */
	private function row(int $id, string $session): AuditTrail {
		$row = new AuditTrail();
		$row->setId($id);
		$row->setUuid('uuid-'.$id);
		$row->setAction('update');
		$row->setUser('alice');
		$row->setSession($session);

		return $row;
	}//end row()

	/**
	 * Scenario: the hash chain stays verifiable across the change.
	 *
	 * @return void
	 */
	public function testARawRowFollowedByAHashedRowVerifiesUnbroken(): void {
		$config = $this->createMock(originalClassName: IConfig::class);
		$config->method('getSystemValueString')->willReturnMap([['secret', '', 'instance-secret']]);
		$hashed = (new AuditSessionDigest(config: $config))->of(sessionId: 'raw-session-id');

		$old = $this->row(id: 1, session: 'raw-session-id');
		$new = $this->row(id: 2, session: $hashed);

		$genesis = $this->service->getGenesisHash();
		$oldHash = $this->service->computeHash(entry: $old, previousHash: $genesis);
		$newHash = $this->service->computeHash(entry: $new, previousHash: $oldHash);

		// Verifying re-derives each hash from the stored row and its predecessor.
		$oldAgain = $this->service->computeHash(entry: $this->row(id: 1, session: 'raw-session-id'), previousHash: $genesis);
		$newAgain = $this->service->computeHash(entry: $this->row(id: 2, session: $hashed), previousHash: $oldHash);
		$this->assertSame(expected: $oldHash, actual: $oldAgain);
		$this->assertSame(expected: $newHash, actual: $newAgain);

		// The session value is sealed: storing the raw id in the new row breaks it.
		$tampered = $this->service->computeHash(entry: $this->row(id: 2, session: 'raw-session-id'), previousHash: $oldHash);
		$this->assertNotSame(expected: $newHash, actual: $tampered);
		$this->assertStringContainsString(needle: $hashed, haystack: $this->service->getCanonicalJson(entry: $new));
	}//end testARawRowFollowedByAHashedRowVerifiesUnbroken()
}//end class
