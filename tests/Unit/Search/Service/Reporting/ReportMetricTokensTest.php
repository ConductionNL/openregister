<?php

/**
 * ReportMetricTokens unit tests
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Search\Service\Reporting
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Reporting;

use InvalidArgumentException;
use OCA\OpenRegister\Search\Service\Reporting\ReportMetricTokens;
use PHPUnit\Framework\TestCase;

/**
 * A metric expression is read into number, string, name and operator tokens; anything else is refused.
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-custom-calculated-metrics
 */
class ReportMetricTokensTest extends TestCase {

	/**
	 * Every token kind comes out with its text, in order, whitespace skipped.
	 *
	 * @return void
	 */
	public function testEveryTokenKindIsReadInOrder(): void {
		$this->assertSame(
			[
				['name', 'SUM'],
				['op', '('],
				['name', 'amount.net'],
				['op', ')'],
				['op', '*'],
				['number', '1.21'],
				['op', '-'],
				['number', '3'],
				['op', '!='],
				['string', 'open'],
				['op', ','],
				['string', 'say "hi"'],
				['op', '='],
				['name', '@today'],
				['op', '/'],
				['op', '+'],
			],
			ReportMetricTokens::of(" SUM( amount.net ) * 1.21 - 3 != 'open', 'say \"hi\"' = @today / + ")
		);
	}//end testEveryTokenKindIsReadInOrder()

	/**
	 * A double-quoted string is a string token, and an empty quoted string keeps its empty text.
	 *
	 * @return void
	 */
	public function testDoubleQuotedAndEmptyStrings(): void {
		$this->assertSame([['string', 'a b'], ['op', '='], ['string', '']], ReportMetricTokens::of('"a b" = \'\''));
	}//end testDoubleQuotedAndEmptyStrings()

	/**
	 * A name may hold digits and underscores after its first letter, but a number before a name splits.
	 *
	 * @return void
	 */
	public function testNamesAndNumbersSplitWhereTheGrammarSays(): void {
		$this->assertSame([['name', '_a1_b']], ReportMetricTokens::of('_a1_b'));
		$this->assertSame([['number', '12'], ['name', 'x']], ReportMetricTokens::of('12x'));
	}//end testNamesAndNumbersSplitWhereTheGrammarSays()

	/**
	 * An expression of only whitespace is refused as empty.
	 *
	 * @return void
	 */
	public function testAnEmptyExpressionIsRefused(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('The metric expression is empty');
		ReportMetricTokens::of("  \t ");
	}//end testAnEmptyExpressionIsRefused()

	/**
	 * A character outside the grammar is refused, naming where reading stopped.
	 *
	 * @return void
	 */
	public function testACharacterOutsideTheGrammarIsRefusedWithItsPlace(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('The metric expression cannot be read at " # 2"');
		ReportMetricTokens::of('a + # 2');
	}//end testACharacterOutsideTheGrammarIsRefusedWithItsPlace()
}//end class
