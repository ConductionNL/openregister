<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Direct test of AuditChainKey: the stored keyed-from boundary is only intact
 * when its id is written canonically and carries its own HMAC, isKeyed is
 * inclusive from that id, and startAt writes a boundary that reads back intact.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\AuditChainKey;
use OCA\OpenRegister\Service\TenantKeyService;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\AuditChainKey::class)]
final class AuditChainKeyBoundaryTest extends TestCase {

	private const KEY = 'tenant-key-for-tests';

	/**
	 * @var array<string, string>
	 */
	private array $stored = [];

	private function chain(): AuditChainKey {
		$keys = $this->createStub(TenantKeyService::class);
		$keys->method('getCurrentTenantKey')->willReturn(self::KEY);

		$config = $this->createStub(IAppConfig::class);
		$config->method('getValueString')->willReturnCallback(
			fn (string $app, string $key, string $default = ''): string => ($this->stored[$key] ?? $default)
		);
		$config->method('setValueString')->willReturnCallback(
			function (string $app, string $key, string $value): bool {
				$this->stored[$key] = $value;
				return true;
			}
		);

		return new AuditChainKey($keys, $config);
	}//end chain()

	private static function mac(int $id): string {
		return hash_hmac('sha256', 'openregister-audit-chain-keyed-from:' . $id, self::KEY);
	}//end mac()

	public function testHmacUsesTheTenantKey(): void {
		$this->assertSame(hash_hmac('sha256', 'row', self::KEY), $this->chain()->hmac('row'));
	}//end testHmacUsesTheTenantKey()

	public function testWithoutABoundaryNothingIsKeyed(): void {
		$chain = $this->chain();

		$this->assertNull($chain->keyedFrom());
		$this->assertTrue($chain->boundaryIntact());
		$this->assertFalse($chain->isKeyed(1));
	}//end testWithoutABoundaryNothingIsKeyed()

	/**
	 * @return array<string, array{0: string, 1: int, 2: bool}>
	 */
	public static function storedBoundaries(): array {
		return [
			'canonical with its mac'    => ['7:' . self::mac(7), 7, true],
			'mac of another id'         => ['7:' . self::mac(8), 7, false],
			'no mac'                    => ['7', 7, false],
			'empty mac'                 => ['7:', 7, false],
			'leading zero'              => ['07:' . self::mac(7), 7, false],
			'zero is floored to one'    => ['0:' . self::mac(1), 1, false],
			'not a number'              => ['abc:' . self::mac(1), 1, false],
			'negative'                  => ['-3:' . self::mac(1), 1, false],
			'trailing newline on id'    => ["7\n:" . self::mac(7), 1, false],
			'mac with a trailing space' => ['7:' . self::mac(7) . ' ', 7, false],
		];
	}//end storedBoundaries()

	#[DataProvider('storedBoundaries')]
	public function testStoredBoundary(string $stored, int $from, bool $intact): void {
		$this->stored[AuditChainKey::KEYED_FROM_KEY] = $stored;
		$chain = $this->chain();

		$this->assertSame($from, $chain->keyedFrom());
		$this->assertSame($intact, $chain->boundaryIntact());
	}//end testStoredBoundary()

	public function testIsKeyedIsInclusiveFromTheBoundary(): void {
		$this->stored[AuditChainKey::KEYED_FROM_KEY] = '5:' . self::mac(5);
		$chain = $this->chain();

		$this->assertFalse($chain->isKeyed(4));
		$this->assertTrue($chain->isKeyed(5));
		$this->assertTrue($chain->isKeyed(6));
		$this->assertFalse($chain->isKeyed(null));
	}//end testIsKeyedIsInclusiveFromTheBoundary()

	public function testStartAtWritesABoundaryThatReadsBackIntact(): void {
		$chain = $this->chain();
		$chain->startAt(12);

		$this->assertSame('12:' . self::mac(12), $this->stored[AuditChainKey::KEYED_FROM_KEY]);
		$this->assertSame(12, $chain->keyedFrom());
		$this->assertTrue($chain->boundaryIntact());

		$fresh = $this->chain();
		$this->assertSame(12, $fresh->keyedFrom());
		$this->assertTrue($fresh->boundaryIntact());
	}//end testStartAtWritesABoundaryThatReadsBackIntact()

	public function testStartAtReplacesABoundaryAlreadyRead(): void {
		$chain = $this->chain();
		$this->assertNull($chain->keyedFrom());

		$chain->startAt(3);

		$this->assertSame(3, $chain->keyedFrom());
		$this->assertTrue($chain->isKeyed(3));
	}//end testStartAtReplacesABoundaryAlreadyRead()

	public function testTheBoundaryIsReadOnce(): void {
		$this->stored[AuditChainKey::KEYED_FROM_KEY] = '5:' . self::mac(5);
		$chain = $this->chain();
		$this->assertSame(5, $chain->keyedFrom());

		$this->stored[AuditChainKey::KEYED_FROM_KEY] = '9:' . self::mac(9);
		$this->assertSame(5, $chain->keyedFrom());
	}//end testTheBoundaryIsReadOnce()
}//end class
