<?php

/**
 * SearchLeafTest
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

use OCA\OpenRegister\Db\MagicMapper\SearchFolding;
use OCA\OpenRegister\Db\MagicMapper\SearchLeafScope;
use OCA\OpenRegister\Db\Schema;
use PHPUnit\Framework\TestCase;

/**
 * A search leaf matches a column case-insensitively in the dialect's own way, null-safe when asked, and scores fuzzy
 * similarity against its quoted literal; with accent folding on, both are left to the folding.
 *
 * @covers \OCA\OpenRegister\Db\MagicMapper\SearchLeaf
 * @covers \OCA\OpenRegister\Db\MagicMapper\SearchLeafScope
 * @uses \OCA\OpenRegister\Db\Schema
 * @uses \OCA\OpenRegister\Db\MagicMapper\SearchFolding
 */
class SearchLeafTest extends TestCase {

	/**
	 * A scope for this dialect with a connection that quotes in single quotes.
	 *
	 * @param bool               $isPostgres Whether the dialect is PostgreSQL.
	 * @param SearchFolding|null $folding    The accent folding, if on.
	 *
	 * @return SearchLeafScope
	 */
	private static function scope(bool $isPostgres, ?SearchFolding $folding=null): SearchLeafScope {
		$scope             = new SearchLeafScope(schema: new Schema(), isPostgres: $isPostgres);
		$scope->connection = new class {

			/**
			 * Quote a value.
			 *
			 * @param string $value The value.
			 *
			 * @return string
			 */
			public function quote(string $value): string {
				return "'" . str_replace("'", "''", $value) . "'";
			}//end quote()
		};
		$scope->folding    = $folding;

		return $scope;
	}//end scope()

	public function testPostgresMatchesWithIlikeOnTheTextValue(): void {
		$scope = self::scope(isPostgres: true);

		$this->assertSame('"title"::text ILIKE :p', $scope->term(pattern: '%a%', literal: 'a')->columnMatch(column: '"title"', likePattern: ':p'));
		$this->assertSame(
			"COALESCE(\"title\"::text, '') ILIKE :p",
			$scope->nullSafeTerm(pattern: '%a%', literal: 'a')->columnMatch(column: '"title"', likePattern: ':p')
		);
	}//end testPostgresMatchesWithIlikeOnTheTextValue()

	public function testOtherDialectsLowerBothSidesOfLike(): void {
		$scope = self::scope(isPostgres: false);

		$this->assertSame(
			'LOWER(CAST(`title` AS CHAR)) LIKE LOWER(:p)',
			$scope->term(pattern: '%a%', literal: 'a')->columnMatch(column: '`title`', likePattern: ':p')
		);
		$this->assertSame(
			"LOWER(CAST(COALESCE(`title`, '') AS CHAR)) LIKE LOWER(:p)",
			$scope->nullSafeTerm(pattern: '%a%', literal: 'a')->columnMatch(column: '`title`', likePattern: ':p')
		);
	}//end testOtherDialectsLowerBothSidesOfLike()

	public function testSimilarityQuotesTheLiteralAndIsNullSafeWhenAsked(): void {
		$scope = self::scope(isPostgres: true);

		$this->assertSame(
			"similarity(title, 'o''brien') > 0.1",
			$scope->term(pattern: '%', literal: "o'brien")->similarity(plain: 'title', text: 'title::text')
		);
		$this->assertSame(
			"similarity(COALESCE(title::text, ''), 'smit') > 0.1",
			$scope->nullSafeTerm(pattern: '%', literal: 'smit')->similarity(plain: 'title', text: 'title::text')
		);
	}//end testSimilarityQuotesTheLiteralAndIsNullSafeWhenAsked()

	public function testAccentFoldingTakesOverMatchAndSimilarity(): void {
		$folding = new SearchFolding(platform: SearchFolding::PLATFORM_POSTGRES, folded: true);
		$leaf    = self::scope(isPostgres: true, folding: $folding)->nullSafeTerm(pattern: '%e%', literal: 'café');

		$this->assertSame(
			$folding->match(quotedColumn: '"title"', quotedPattern: ':p', nullSafe: true),
			$leaf->columnMatch(column: '"title"', likePattern: ':p')
		);
		$this->assertSame(
			$folding->similarity(textExpression: "COALESCE(title::text, '')", quotedLiteral: "'café'"),
			$leaf->similarity(plain: 'title', text: 'title::text')
		);
	}//end testAccentFoldingTakesOverMatchAndSimilarity()

	public function testTheScopeKnowsItsColumnsOnlyWhenTheyWereRead(): void {
		$scope = self::scope(isPostgres: true);
		$this->assertTrue($scope->hasColumn('anything'));

		$scope->existingColumns = ['title'];
		$this->assertTrue($scope->hasColumn('title'));
		$this->assertFalse($scope->hasColumn('summary'));
	}//end testTheScopeKnowsItsColumnsOnlyWhenTheyWereRead()

	public function testAPlainTermAsksTheFoldingForItsNonNullSafeMatch(): void {
		$folding = new SearchFolding(platform: SearchFolding::PLATFORM_POSTGRES, folded: true);
		$scope   = self::scope(isPostgres: true, folding: $folding);

		$this->assertSame(
			$folding->match(quotedColumn: '"title"', quotedPattern: ':p', nullSafe: false),
			$scope->term(pattern: '%e%', literal: 'e')->columnMatch(column: '"title"', likePattern: ':p')
		);
		$this->assertNotSame(
			$folding->match(quotedColumn: '"title"', quotedPattern: ':p', nullSafe: true),
			$scope->term(pattern: '%e%', literal: 'e')->columnMatch(column: '"title"', likePattern: ':p')
		);
	}//end testAPlainTermAsksTheFoldingForItsNonNullSafeMatch()

	public function testAPlainTermsFoldedSimilarityUsesThePlainColumn(): void {
		$folding = new SearchFolding(platform: SearchFolding::PLATFORM_POSTGRES, folded: true);
		$leaf    = self::scope(isPostgres: true, folding: $folding)->term(pattern: '%e%', literal: 'e');

		$this->assertSame(
			$folding->similarity(textExpression: 'title', quotedLiteral: "'e'"),
			$leaf->similarity(plain: 'title', text: 'title::text')
		);
	}//end testAPlainTermsFoldedSimilarityUsesThePlainColumn()

	public function testQuoteGoesThroughTheScopesConnection(): void {
		$this->assertSame("'o''brien'", self::scope(isPostgres: false)->term(pattern: '%', literal: 'x')->quote(value: "o'brien"));
	}//end testQuoteGoesThroughTheScopesConnection()
}//end class
