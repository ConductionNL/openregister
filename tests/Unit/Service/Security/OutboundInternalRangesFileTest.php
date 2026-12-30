<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Security;

use OCA\OpenRegister\Service\Security\OutboundAddressGuard;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * The internal ranges OutboundAddressGuard reads from outbound-internal-ranges.json:
 * the twenty ranges in order, each a valid CIDR block.
 */
#[CoversClass(\OCA\OpenRegister\Service\Security\OutboundAddressGuard::class)]
class OutboundInternalRangesFileTest extends TestCase {

	/**
	 * @return array<string>
	 */
	private static function ranges(): array {
		return (new ReflectionMethod(OutboundAddressGuard::class, 'internalRanges'))->invoke(null);
	}

	public function testTheInternalRangesAreTheTwentyNonRoutableBlocks(): void {
		$this->assertSame(
			[
				'0.0.0.0/8', '10.0.0.0/8', '100.64.0.0/10', '127.0.0.0/8', '169.254.0.0/16',
				'172.16.0.0/12', '192.0.0.0/24', '192.168.0.0/16', '198.18.0.0/15', '224.0.0.0/4',
				'240.0.0.0/4', '::/128', '::1/128', '2001:db8::/32', '64:ff9b:1::/48',
				'100::/64', 'fc00::/7', 'fe80::/10', 'fec0::/10', 'ff00::/8',
			],
			self::ranges()
		);
	}

	public function testEveryRangeIsAnAddressWithAPrefixLength(): void {
		foreach (self::ranges() as $range) {
			[$address, $bits] = explode('/', $range);
			$this->assertNotFalse(inet_pton($address), $range);
			$this->assertLessThanOrEqual(strlen((string) inet_pton($address)) * 8, (int) $bits, $range);
		}
	}
}
