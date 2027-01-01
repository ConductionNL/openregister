<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\Flow\FlowPassOwnerToken;
use OCA\OpenRegister\Tests\Support\FunctionShadow;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Every flow pass gets its own owner token: host, pid and a random part.
 *
 * @spec openspec/specs/flow-parallel-streams/spec.md#requirement-a-firing-must-exclusively-claim-every-place-it-touches
 */
#[CoversClass(FlowPassOwnerToken::class)]
class FlowPassOwnerTokenTest extends TestCase {

	public function testTwoTokensNeverMatchAndStayWithin128Characters(): void {
		$tokens = new FlowPassOwnerToken();
		$first  = $tokens->mint();
		$this->assertNotSame($first, $tokens->mint());
		$this->assertLessThanOrEqual(128, strlen($first));
		$this->assertMatchesRegularExpression('/^.+:\d+:[0-9a-f]{16}$/', $first);
	}//end testTwoTokensNeverMatchAndStayWithin128Characters()

	public function testAHostAndProcessItCannotReadAreStoodInFor(): void {
		FunctionShadow::override('gethostname', static fn (): bool => false);
		FunctionShadow::override('getmypid', static fn (): bool => false);
		try {
			$this->assertMatchesRegularExpression('/^host:0:[0-9a-f]{16}$/', (new FlowPassOwnerToken())->mint());
			FunctionShadow::override('gethostname', static fn (): string => '');
			$this->assertMatchesRegularExpression('/^host:0:[0-9a-f]{16}$/', (new FlowPassOwnerToken())->mint());
		} finally {
			FunctionShadow::reset();
		}
	}//end testAHostAndProcessItCannotReadAreStoodInFor()

	public function testALongHostIsCutAt128Characters(): void {
		FunctionShadow::override('gethostname', static fn (): string => str_repeat('h', 200));
		try {
			$this->assertSame(str_repeat('h', 128), (new FlowPassOwnerToken())->mint());
		} finally {
			FunctionShadow::reset();
		}
	}//end testALongHostIsCutAt128Characters()
}//end class
