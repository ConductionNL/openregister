<?php

/**
 * NestedPathTargetTest
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db\MagicMapper
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.
// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.

use OCA\OpenRegister\Db\MagicMapper\NestedPathTarget;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * A nested path target binds values through its binder and compares numbers in the dialect's own way.
 */
#[CoversClass(\OCA\OpenRegister\Db\MagicMapper\NestedPathTarget::class)]
class NestedPathTargetTest extends TestCase {

	public function testAValueIsBoundThroughTheBinder(): void {
		$bound  = [];
		$target = new NestedPathTarget(
			expression: "data->>'amount'",
			bind: static function (string $value) use (&$bound): string {
				$bound[] = $value;
				return ':p' . count($bound);
			},
			isPostgres: true
		);

		$this->assertSame(':p1', $target->bind('100'));
		$this->assertSame(':p2', $target->bind('abc'));
		$this->assertSame(['100', 'abc'], $bound);
	}//end testAValueIsBoundThroughTheBinder()

	public function testPostgresCastsOnlyNumericText(): void {
		$target = new NestedPathTarget(expression: "data->>'amount'", bind: static fn (string $v): string => $v, isPostgres: true);

		$this->assertSame(
			"(CASE WHEN data->>'amount' ~ '^-?[0-9]+(\\.[0-9]+)?$' THEN CAST(data->>'amount' AS NUMERIC) END)",
			$target->numeric()
		);
	}//end testPostgresCastsOnlyNumericText()

	public function testOtherDialectsCastToADecimal(): void {
		$target = new NestedPathTarget(expression: 'JSON_UNQUOTE(x)', bind: static fn (string $v): string => $v, isPostgres: false);

		$this->assertSame('CAST(JSON_UNQUOTE(x) AS DECIMAL(30,10))', $target->numeric());
		$this->assertSame('JSON_UNQUOTE(x)', $target->expression);
		$this->assertFalse($target->isPostgres);
	}//end testOtherDialectsCastToADecimal()
}//end class
