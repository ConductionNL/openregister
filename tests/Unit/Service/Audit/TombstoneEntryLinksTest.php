<?php

/**
 * Unit tests for TombstoneEntryLinks.
 *
 * Pins how a tombstone ledger entry links to the one before it: the canonical
 * JSON hashed with the previous hash, plain SHA-256 or keyed HMAC, the entry
 * read from a database row, and when a row or the ledger is keyed.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Audit
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Audit;

use DateTimeImmutable;
use OCA\OpenRegister\Service\Audit\TombstoneEntryLinks;
use OCA\OpenRegister\Service\AuditChainKey;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Pins the links of the tombstone ledger.
 */
final class TombstoneEntryLinksTest extends TestCase {

	private const ENTRY = ['reason' => 'retention/ä', 'purgedAt' => '2026-12-29 06:00:00', 'auditId' => '42', 'auditHash' => 'abc'];

	private const CANONICAL = '{"auditHash":"abc","auditId":42,"purgedAt":"2026-12-29 06:00:00","reason":"retention/ä"}';

	/**
	 * Without a key the link is SHA-256 of the previous hash and the canonical entry.
	 *
	 * @return void
	 */
	public function testAnUnkeyedLinkIsSha256OfTheCanonicalEntry(): void {
		$links    = new TombstoneEntryLinks();
		$expected = hash(algo: 'sha256', data: 'prev' . self::CANONICAL);

		$this->assertSame(expected: $expected, actual: $links->link(previousHash: 'prev', entry: self::ENTRY, keyed: false));
		$this->assertSame(expected: $expected, actual: $links->link(previousHash: 'prev', entry: self::ENTRY, keyed: true));
	}//end testAnUnkeyedLinkIsSha256OfTheCanonicalEntry()

	/**
	 * A keyed link with a key is the key's HMAC of the same data; an unkeyed one ignores the key.
	 *
	 * @return void
	 */
	public function testAKeyedLinkUsesTheChainKey(): void {
		$key = $this->createMock(type: AuditChainKey::class);
		$key->expects($this->once())->method('hmac')->with('prev' . self::CANONICAL)->willReturn('hmac-value');
		$links = new TombstoneEntryLinks(chainKey: $key);

		$this->assertSame(expected: 'hmac-value', actual: $links->link(previousHash: 'prev', entry: self::ENTRY, keyed: true));
		$this->assertSame(
			expected: hash(algo: 'sha256', data: 'prev' . self::CANONICAL),
			actual: $links->link(previousHash: 'prev', entry: self::ENTRY, keyed: false)
		);
	}//end testAKeyedLinkUsesTheChainKey()

	/**
	 * A different previous hash or entry gives a different link.
	 *
	 * @return void
	 */
	public function testTheLinkDependsOnThePreviousHashAndTheEntry(): void {
		$links = new TombstoneEntryLinks();
		$base  = $links->link(previousHash: 'prev', entry: self::ENTRY, keyed: false);

		$this->assertNotSame(expected: $base, actual: $links->link(previousHash: 'other', entry: self::ENTRY, keyed: false));
		$this->assertNotSame(expected: $base, actual: $links->link(previousHash: 'prev', entry: ['reason' => 'manual'] + self::ENTRY, keyed: false));
	}//end testTheLinkDependsOnThePreviousHashAndTheEntry()

	/**
	 * A row becomes an entry; a date object and a longer date text both give seconds precision.
	 *
	 * @return void
	 */
	public function testEntryOfReadsARow(): void {
		$links = new TombstoneEntryLinks();
		$row   = ['audit_hash' => 'abc', 'audit_id' => 42, 'purged_at' => '2026-12-29 06:00:00.123456', 'reason' => 'retention', 'keyed' => 0];

		$this->assertSame(
			expected: ['auditHash' => 'abc', 'auditId' => 42, 'purgedAt' => '2026-12-29 06:00:00', 'reason' => 'retention'],
			actual: $links->entryOf(row: $row)
		);
		$this->assertSame(
			expected: '2026-12-29 06:00:00',
			actual: $links->entryOf(row: ['purged_at' => new DateTimeImmutable('2026-12-29T06:00:00.5')] + $row)['purgedAt']
		);
	}//end testEntryOfReadsARow()

	/**
	 * Which stored keyed flags count as keyed.
	 *
	 * @param mixed $flag     The stored flag.
	 * @param bool  $expected Whether the row is keyed.
	 *
	 * @return void
	 */
	#[DataProvider('keyedFlags')]
	public function testWhichStoredFlagsCountAsKeyed(mixed $flag, bool $expected): void {
		$this->assertSame(expected: $expected, actual: (new TombstoneEntryLinks())->isKeyed(row: ['keyed' => $flag]));
	}//end testWhichStoredFlagsCountAsKeyed()

	/**
	 * Stored flags and whether they mean keyed.
	 *
	 * @return array<string,array{mixed,bool}>
	 */
	public static function keyedFlags(): array {
		return [
			'true'          => [true, true],
			'one'           => [1, true],
			'one as text'   => ['1', true],
			'postgres t'    => ['t', true],
			'true as text'  => ['true', true],
			'false'         => [false, false],
			'zero'          => [0, false],
			'f'             => ['f', false],
			'null'          => [null, false],
			'TRUE in caps'  => ['TRUE', false],
		];
	}//end keyedFlags()

	/**
	 * A row without a keyed flag is not keyed.
	 *
	 * @return void
	 */
	public function testARowWithoutAFlagIsNotKeyed(): void {
		$this->assertFalse(condition: (new TombstoneEntryLinks())->isKeyed(row: []));
	}//end testARowWithoutAFlagIsNotKeyed()

	/**
	 * The ledger can key only with a key that is keyed from some point.
	 *
	 * @return void
	 */
	public function testTheLedgerKeysOnlyWithAKeyedKey(): void {
		$this->assertFalse(condition: (new TombstoneEntryLinks())->canKey());

		$unset = $this->createMock(type: AuditChainKey::class);
		$unset->method('keyedFrom')->willReturn(null);
		$this->assertFalse(condition: (new TombstoneEntryLinks(chainKey: $unset))->canKey());

		$set = $this->createMock(type: AuditChainKey::class);
		$set->method('keyedFrom')->willReturn(17);
		$this->assertTrue(condition: (new TombstoneEntryLinks(chainKey: $set))->canKey());
	}//end testTheLedgerKeysOnlyWithAKeyedKey()
}//end class
