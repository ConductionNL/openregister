<?php

/**
 * FEEL literals and lists of them, as the DMN import reads them.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Dmn\Interchange
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/decision-table-dmn-interchange/spec.md#requirement-dmn-import-takes-the-subset-the-evaluator-runs-and-refuses-the-rest-by-name-req-dmnx-002
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Dmn\Interchange;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\Dmn\Interchange\FeelLiterals;
use PHPUnit\Framework\TestCase;

final class FeelLiteralsTest extends TestCase {

	public function testParseReadsEachKindOfLiteral(): void {
		$feel = new FeelLiterals();

		$this->assertSame(['ok' => true, 'value' => null], $feel->parse('null'));
		$this->assertSame(['ok' => true, 'value' => true], $feel->parse('true'));
		$this->assertSame(['ok' => true, 'value' => -12], $feel->parse('-12'));
		$this->assertSame(['ok' => true, 'value' => -0.5], $feel->parse('-.5'));
		$this->assertSame(['ok' => true, 'value' => 'a "b"'], $feel->parse('"a \"b\""'));
	}

	public function testParseRefusesWhatIsNoLiteral(): void {
		$feel = new FeelLiterals();

		$this->assertSame(['ok' => false, 'value' => null], $feel->parse('date("2026-01-01")'));
		$this->assertSame(['ok' => false, 'value' => null], $feel->parse('a.b'));
		$this->assertSame(['ok' => false, 'value' => null], $feel->parse('1 + 2'));
		$this->assertSame(['ok' => false, 'value' => null], $feel->parse('"open'));
	}

	public function testSplitTopLevelSplitsOnlyOnCommasOutsideQuotesAndBrackets(): void {
		$feel = new FeelLiterals();

		$this->assertSame(['"NL"', '"BE"'], $feel->splitTopLevel('"NL", "BE"'));
		$this->assertSame(['"a,b"', '3'], $feel->splitTopLevel('"a,b",3'));
		$this->assertSame(['[1..5]', '(2, 3)'], $feel->splitTopLevel('[1..5], (2, 3)'));
		$this->assertSame(['"x\",y"', 'z'], $feel->splitTopLevel('"x\",y", z'));
		$this->assertSame(['solo'], $feel->splitTopLevel(' solo '));
	}

	public function testAllValuesIsTrueOnlyWhenEveryMemberIsANonNullLiteral(): void {
		$feel = new FeelLiterals();

		$this->assertTrue($feel->allValues(['"NL"', '7', 'false']));
		$this->assertFalse($feel->allValues(['"NL"', '< 2']));
		$this->assertFalse($feel->allValues(['"NL"', 'null']));
		$this->assertFalse($feel->allValues(['"NL"', '']));
	}
}
