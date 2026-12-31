<?php

/**
 * Direct tests for ReportMetricTokens: the tokens of a custom metric expression.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Search\Service\Reporting
 * @author   Conduction <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://github.com/ConductionNL/openregister
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-custom-calculated-metrics
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Reporting;

use InvalidArgumentException;
use OCA\OpenRegister\Search\Service\Reporting\ReportMetricTokens;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Each token kind, the whitespace between tokens, and the two refusals.
 */
#[CoversClass(\OCA\OpenRegister\Search\Service\Reporting\ReportMetricTokens::class)]
final class ReportMetricTokensCasesTest extends TestCase {

	/**
	 * Numbers, quoted strings in either quote, names (dotted, underscored, @-prefixed) and every operator are
	 * read in order, with the whitespace between them skipped.
	 *
	 * @return void
	 */
	public function testEveryTokenKindIsReadInOrder(): void {
		$tokens = ReportMetricTokens::of(expression: "  SUM(bedrag.netto) / COUNT(@self.id) * 1.5 - 2 + IF(status != 'open', \"ja\", _x)=3 ");

		$this->assertSame(
			[
				['name', 'SUM'], ['op', '('], ['name', 'bedrag.netto'], ['op', ')'],
				['op', '/'],
				['name', 'COUNT'], ['op', '('], ['name', '@self.id'], ['op', ')'],
				['op', '*'], ['number', '1.5'], ['op', '-'], ['number', '2'], ['op', '+'],
				['name', 'IF'], ['op', '('], ['name', 'status'], ['op', '!='], ['string', 'open'], ['op', ','],
				['string', 'ja'], ['op', ','], ['name', '_x'], ['op', ')'], ['op', '='], ['number', '3'],
			],
			$tokens
		);
	}//end testEveryTokenKindIsReadInOrder()

	/**
	 * An empty quoted string is a string token with an empty value, not a gap.
	 *
	 * @return void
	 */
	public function testAnEmptyQuotedStringIsAToken(): void {
		$this->assertSame([['string', ''], ['op', '='], ['string', '']], ReportMetricTokens::of(expression: "'' = \"\""));
	}//end testAnEmptyQuotedStringIsAToken()

	/**
	 * An expression of only whitespace, or nothing, is refused as empty.
	 *
	 * @return void
	 */
	public function testAnEmptyExpressionIsRefused(): void {
		foreach (['', "  \t "] as $expression) {
			try {
				ReportMetricTokens::of(expression: $expression);
				$this->fail('An empty expression was read.');
			} catch (InvalidArgumentException $refused) {
				$this->assertSame('The metric expression is empty', $refused->getMessage());
			}
		}
	}//end testAnEmptyExpressionIsRefused()

	/**
	 * A character no token starts with is refused, naming up to ten characters from where reading stopped.
	 *
	 * @return void
	 */
	public function testAnUnreadableCharacterIsRefusedWhereItStands(): void {
		try {
			ReportMetricTokens::of(expression: 'SUM(bedrag) % 100 + aantal_extra');
			$this->fail('An unreadable expression was read.');
		} catch (InvalidArgumentException $refused) {
			$this->assertSame('The metric expression cannot be read at " % 100 + a"', $refused->getMessage());
		}
	}//end testAnUnreadableCharacterIsRefusedWhereItStands()

	/**
	 * A lone exclamation mark is no operator: only `!=` is.
	 *
	 * @return void
	 */
	public function testALoneExclamationMarkIsRefused(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('cannot be read at "!status"');

		ReportMetricTokens::of(expression: '!status');
	}//end testALoneExclamationMarkIsRefused()
}//end class
