<?php

/**
 * V1ChainVerifier: the v1 walk over the audit rows, window by window.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Repair
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Repair;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions and mock builders.

use OCA\OpenRegister\Db\AuditTrail;
use OCA\OpenRegister\Repair\V1ChainVerifier;
use OCA\OpenRegister\Service\AuditCanonicalV1;
use OCP\DB\IResult;
use OCP\DB\QueryBuilder\IExpressionBuilder;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(V1ChainVerifier::class)]
#[UsesClass(\OCA\OpenRegister\Db\Application::class)]
#[UsesClass(\OCA\OpenRegister\Db\AuditTrail::class)]
#[UsesClass(\OCA\OpenRegister\Db\AuditTrail\AuditTrailSealedForm::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Repair\V1ChainVerificationRun::class)]
#[UsesClass(\OCA\OpenRegister\Service\AuditCanonicalV1::class)]
#[UsesClass(\OCA\OpenRegister\Db\HydrationKey::class)]
class V1ChainVerifierTest extends TestCase {

	/**
	 * A verifier whose database returns the given windows, then an empty one.
	 *
	 * @param array<int, array<int, array<string, mixed>>> $windows The row windows.
	 *
	 * @return V1ChainVerifier
	 */
	private function verifier(array $windows): V1ChainVerifier {
		$windows[] = [];
		$result    = $this->createMock(IResult::class);
		$result->method('fetchAll')->willReturnOnConsecutiveCalls(...$windows);

		$qb = $this->createMock(IQueryBuilder::class);
		foreach (['select', 'from', 'where', 'orderBy', 'setMaxResults'] as $fluent) {
			$qb->method($fluent)->willReturnSelf();
		}

		$qb->method('expr')->willReturn($this->createMock(IExpressionBuilder::class));
		$qb->method('createNamedParameter')->willReturn(':p');
		$qb->method('executeQuery')->willReturn($result);

		$db = $this->createMock(IDBConnection::class);
		$db->method('getQueryBuilder')->willReturn($qb);

		return new V1ChainVerifier(db: $db);
	}//end verifier()

	/**
	 * A row sealed under v1 after the given link.
	 *
	 * @param int    $id           The row id.
	 * @param string $previousHash The previous link.
	 *
	 * @return array<string, mixed> The row with its hash.
	 */
	private function sealed(int $id, string $previousHash): array {
		$row    = ['id' => $id, 'uuid' => 'a-' . $id, 'action' => 'update'];
		$entity = new AuditTrail();
		$entity->hydrate(object: $row);
		$row['hash'] = AuditCanonicalV1::computeHash(entry: $entity, previousHash: $previousHash);

		return $row;
	}//end sealed()

	/**
	 * Two sealed rows in two windows, with an unsealed row between them, are a valid chain.
	 *
	 * @return void
	 */
	public function testAChainAcrossWindowsIsValid(): void {
		$first  = $this->sealed(1, AuditCanonicalV1::genesisHash());
		$second = $this->sealed(3, $first['hash']);

		$this->assertSame(
			['valid' => true, 'entriesVerified' => 2, 'brokenAt' => null, 'skippedNullHashes' => 1, 'purgedTombstones' => 0],
			$this->verifier([[$first, ['id' => 2, 'uuid' => 'a-2', 'action' => 'read', 'hash' => null]], [$second]])->verify()
		);
	}//end testAChainAcrossWindowsIsValid()

	/**
	 * A row whose hash does not follow from its content is the break.
	 *
	 * @return void
	 */
	public function testAWrongHashIsTheBreak(): void {
		$first  = $this->sealed(1, AuditCanonicalV1::genesisHash());
		$second = $this->sealed(2, $first['hash']);
		$second['action'] = 'delete';

		$this->assertSame(
			['valid' => false, 'entriesVerified' => 1, 'brokenAt' => 2, 'skippedNullHashes' => 0, 'purgedTombstones' => 0],
			$this->verifier([[$first, $second]])->verify()
		);
	}//end testAWrongHashIsTheBreak()

	/**
	 * No rows is a valid, empty chain.
	 *
	 * @return void
	 */
	public function testNoRowsIsValid(): void {
		$this->assertSame(
			['valid' => true, 'entriesVerified' => 0, 'brokenAt' => null, 'skippedNullHashes' => 0, 'purgedTombstones' => 0],
			$this->verifier([])->verify()
		);
	}//end testNoRowsIsValid()
}//end class
