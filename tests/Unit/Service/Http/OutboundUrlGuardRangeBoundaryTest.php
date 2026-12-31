<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Range boundaries of OutboundUrlGuard::blockedIpv4Reason (first and last
 * address of every blocked block, and the neighbours just outside), the IPv6
 * prefixes just outside unique-local and link-local, and that an address the
 * named ranges miss still falls to the reserved check.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Http;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\Http\OutboundUrlGuard;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Http\OutboundUrlGuard::class)]
#[UsesClass(\OCA\OpenRegister\Service\Security\OutboundAddressGuard::class)]
#[UsesClass(\OCA\OpenRegister\Service\Security\SafeFetchUrl::class)]
final class OutboundUrlGuardRangeBoundaryTest extends TestCase {

	/**
	 * @return array<string, array{0: string, 1: string|null}>
	 */
	public static function ipv4Boundaries(): array {
		return [
			'loopback first'   => ['127.0.0.0', 'loopback'],
			'loopback last'    => ['127.255.255.255', 'loopback'],
			'below loopback'   => ['126.255.255.255', null],
			'above loopback'   => ['128.0.0.0', null],
			'10/8 first'       => ['10.0.0.0', 'RFC-1918'],
			'10/8 last'        => ['10.255.255.255', 'RFC-1918'],
			'below 10/8'       => ['9.255.255.255', null],
			'above 10/8'       => ['11.0.0.0', null],
			'172.16/12 first'  => ['172.16.0.0', 'RFC-1918'],
			'172.16/12 last'   => ['172.31.255.255', 'RFC-1918'],
			'below 172.16/12'  => ['172.15.255.255', null],
			'above 172.16/12'  => ['172.32.0.0', null],
			'192.168/16 first' => ['192.168.0.0', 'RFC-1918'],
			'192.168/16 last'  => ['192.168.255.255', 'RFC-1918'],
			'below 192.168/16' => ['192.167.255.255', null],
			'above 192.168/16' => ['192.169.0.0', null],
			'169.254/16 first' => ['169.254.0.0', 'link-local/metadata'],
			'169.254/16 last'  => ['169.254.255.255', 'link-local/metadata'],
			'above 169.254/16' => ['169.255.0.0', null],
			'public'           => ['93.184.216.34', null],
			'not an address'   => ['example.org', null],
			'ipv6'             => ['::1', null],
		];
	}//end ipv4Boundaries()

	#[DataProvider('ipv4Boundaries')]
	public function testIpv4RangeBoundaries(string $ip, ?string $reason): void {
		$this->assertSame($reason, (new OutboundUrlGuard())->blockedIpv4Reason($ip));
	}//end testIpv4RangeBoundaries()

	public function testIpv6PrefixesJustOutsideTheBlockedOnes(): void {
		$guard = new OutboundUrlGuard();

		$this->assertSame('unique-local', $guard->blockedIpv6Reason('fc00::1'));
		$this->assertSame('unique-local', $guard->blockedIpv6Reason('fdff::1'));
		$this->assertNull($guard->blockedIpv6Reason('fe00::1'));
		$this->assertNull($guard->blockedIpv6Reason('fb00::1'));
		$this->assertSame('link-local', $guard->blockedIpv6Reason('febf::1'));
		$this->assertNull($guard->blockedIpv6Reason('fec0::1'));
		$this->assertNull($guard->blockedIpv6Reason('2001:db9::1'));
		$this->assertSame('IPv4-mapped loopback', $guard->blockedIpv6Reason('::ffff:127.0.0.1'));
		$this->assertNull($guard->blockedIpv6Reason('::2'));
		$this->assertNull($guard->blockedIpv6Reason('::fffe:7f00:1'));
	}//end testIpv6PrefixesJustOutsideTheBlockedOnes()

	public function testNamedRangesWinOverTheReservedFallback(): void {
		$guard = new OutboundUrlGuard();

		$this->assertSame('loopback', $guard->blockedAddressReason('127.0.0.1'));
		$this->assertSame('loopback', $guard->blockedAddressReason('::1'));
		$this->assertSame('reserved', $guard->blockedAddressReason('0.0.0.0'));
		$this->assertSame('reserved', $guard->blockedAddressReason('100.64.0.1'));
		$this->assertNull($guard->blockedAddressReason('93.184.216.34'));
		$this->assertNull($guard->blockedAddressReason('2606:4700::1111'));
	}//end testNamedRangesWinOverTheReservedFallback()
}//end class
