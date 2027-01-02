<?php

/**
 * The metric expression's cursor: what it takes, what it refuses and where it stops.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V.
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-custom-calculated-metrics
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Reporting;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use InvalidArgumentException;
use OCA\OpenRegister\Search\Service\Reporting\ReportMetricCursor;
use OCA\OpenRegister\Search\Service\Reporting\ReportMetricTokens;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ReportMetricCursor::class)]
final class ReportMetricCursorTest extends TestCase {

	private static function cursor(string $expression): ReportMetricCursor {
		return new ReportMetricCursor(tokens: ReportMetricTokens::of(expression: $expression));
	}

	public function testItTakesAnOperatorOnlyWhenItIsNext(): void {
		$cursor = self::cursor('( x');

		$this->assertFalse($cursor->accept(operator: ')'));
		$this->assertTrue($cursor->accept(operator: '('));
		$this->assertSame(['name', 'x'], $cursor->peek());
	}

	public function testItTakesATokenOfTheAskedKind(): void {
		$cursor = self::cursor("status 'open'");

		$this->assertNull($cursor->acceptKind(kinds: ['string']));
		$this->assertSame('status', $cursor->acceptKind(kinds: ['name']));
		$this->assertSame('open', $cursor->take(kinds: ['string', 'number'], message: 'unused'));
		$this->assertNull($cursor->peek());
	}

	public function testTakeRefusesAnotherKindWithTheGivenMessage(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('COUNT needs a field');

		self::cursor('42')->take(kinds: ['name'], message: 'COUNT needs a field');
	}

	public function testExpectRefusesAnotherOperator(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('The metric expression expects ")"');

		self::cursor(',')->expect(operator: ')');
	}

	public function testTakeBracketedStopsAtTheMatchingBracket(): void {
		$cursor = self::cursor('x * (y + 1)) + 2');

		$inner = $cursor->takeBracketed();

		$this->assertSame(['x', '*', '(', 'y', '+', '1', ')'], array_column($inner, 1));
		$this->assertSame(['op', ')'], $cursor->peek());
	}

	public function testAssertEndRefusesALeftoverToken(): void {
		$cursor = self::cursor('x y');
		$cursor->acceptKind(kinds: ['name']);

		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('Unexpected "y" in the metric expression');

		$cursor->assertEnd();
	}

	public function testAssertEndAcceptsTheEnd(): void {
		$cursor = self::cursor('x');
		$cursor->acceptKind(kinds: ['name']);

		$cursor->assertEnd();

		$this->assertNull($cursor->peek());
	}
}
