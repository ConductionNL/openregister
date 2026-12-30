<?php

/**
 * SearchFolding::column: the text expression a search compares, per platform, folded or not, null-safe or not.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

use OCA\OpenRegister\Db\MagicMapper\SearchFolding;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Db\MagicMapper\SearchFolding::class)]
final class SearchFoldingColumnTest extends TestCase {

	/**
	 * The expression for every platform and switch.
	 *
	 * @param string $platform The platform.
	 * @param bool   $folded   Whether folding is installed.
	 * @param bool   $nullSafe Whether null reads as the empty string.
	 * @param string $expected The expression.
	 *
	 * @return void
	 */
	#[DataProvider('columns')]
	public function testTheColumnExpression(string $platform, bool $folded, bool $nullSafe, string $expected): void {
		self::assertSame($expected, (new SearchFolding($platform, $folded))->column('"t"', $nullSafe));
	}//end testTheColumnExpression()

	/**
	 * Platform, folded, null-safe and the expression they give.
	 *
	 * @return array<string, array{string, bool, bool, string}>
	 */
	public static function columns(): array {
		return [
			'postgres plain'           => [SearchFolding::PLATFORM_POSTGRES, false, false, '"t"::text'],
			'postgres null-safe'       => [SearchFolding::PLATFORM_POSTGRES, false, true, "COALESCE(\"t\"::text, '')"],
			'postgres folded'          => [SearchFolding::PLATFORM_POSTGRES, true, false, 'openregister_fold("t"::text)'],
			'postgres folded nullsafe' => [SearchFolding::PLATFORM_POSTGRES, true, true, "openregister_fold(COALESCE(\"t\"::text, ''))"],
			'mysql folded nullsafe'    => [SearchFolding::PLATFORM_MYSQL, true, true, "CAST(COALESCE(\"t\", '') AS CHAR) COLLATE utf8mb4_unicode_ci"],
			'mysql plain'              => [SearchFolding::PLATFORM_MYSQL, false, false, 'LOWER(CAST("t" AS CHAR))'],
			'other never folds'        => [SearchFolding::PLATFORM_OTHER, true, false, 'LOWER(CAST("t" AS CHAR))'],
		];
	}//end columns()
}//end class
