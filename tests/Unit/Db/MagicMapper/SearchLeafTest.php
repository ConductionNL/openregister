<?php

/**
 * SearchLeaf builds the per-column SQL of one search term: ILIKE on
 * PostgreSQL, LOWER/CAST LIKE elsewhere, COALESCE on the null-safe path, and
 * the folding's own SQL when accent folding is in play.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Tests
 * @package   OCA\OpenRegister\Tests\Unit\Db\MagicMapper
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/openregister
 *
 * @spec openspec/specs/zoeken-filteren/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

use OCA\OpenRegister\Db\MagicMapper\SearchFolding;
use OCA\OpenRegister\Db\MagicMapper\SearchLeaf;
use OCA\OpenRegister\Db\MagicMapper\SearchLeafScope;
use OCA\OpenRegister\Db\Schema;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Tests for the per-column SQL of a search term.
 */
#[CoversClass(SearchLeaf::class)]
#[UsesClass(SearchLeafScope::class)]
#[UsesClass(SearchFolding::class)]
class SearchLeafTest extends TestCase {

	/**
	 * A scope on the given platform whose connection quotes with single quotes.
	 *
	 * @param bool $isPostgres Whether the platform is PostgreSQL.
	 *
	 * @return SearchLeafScope
	 */
	private function scope(bool $isPostgres): SearchLeafScope {
		$scope = new SearchLeafScope(schema: new Schema(), isPostgres: $isPostgres);
		$scope->connection = new class {
			/**
			 * Quote a value.
			 *
			 * @param string $value The value.
			 *
			 * @return string
			 */
			public function quote(string $value): string {
				return "'" . $value . "'";
			}//end quote()
		};

		return $scope;
	}//end scope()

	/**
	 * PostgreSQL matches with ILIKE on the text cast; the null-safe path wraps it in COALESCE.
	 *
	 * @return void
	 */
	public function testPostgresUsesIlikeAndCoalescesOnTheNullSafePath(): void {
		$scope = $this->scope(isPostgres: true);

		self::assertSame(
			expected: "\"title\"::text ILIKE '%ab%'",
			actual: $scope->term(pattern: '%ab%', literal: 'ab')->columnMatch(column: '"title"', likePattern: "'%ab%'")
		);
		self::assertSame(
			expected: "COALESCE(\"title\"::text, '') ILIKE '%ab%'",
			actual: $scope->nullSafeTerm(pattern: '%ab%', literal: 'ab')->columnMatch(column: '"title"', likePattern: "'%ab%'")
		);
	}//end testPostgresUsesIlikeAndCoalescesOnTheNullSafePath()

	/**
	 * Other platforms lower both sides of a LIKE; the null-safe path wraps the column in COALESCE.
	 *
	 * @return void
	 */
	public function testOtherPlatformsLowerBothSidesAndCoalesceOnTheNullSafePath(): void {
		$scope = $this->scope(isPostgres: false);

		self::assertSame(
			expected: "LOWER(CAST(`title` AS CHAR)) LIKE LOWER('%Ab%')",
			actual: $scope->term(pattern: '%Ab%', literal: 'Ab')->columnMatch(column: '`title`', likePattern: "'%Ab%'")
		);
		self::assertSame(
			expected: "LOWER(CAST(COALESCE(`title`, '') AS CHAR)) LIKE LOWER('%Ab%')",
			actual: $scope->nullSafeTerm(pattern: '%Ab%', literal: 'Ab')->columnMatch(column: '`title`', likePattern: "'%Ab%'")
		);
	}//end testOtherPlatformsLowerBothSidesAndCoalesceOnTheNullSafePath()

	/**
	 * With a folding set, the column match is the folding's own match, null-safe flag passed on.
	 *
	 * @return void
	 */
	public function testFoldingDecidesTheColumnMatch(): void {
		$scope = $this->scope(isPostgres: true);
		$scope->folding = new SearchFolding(platform: SearchFolding::PLATFORM_POSTGRES, folded: true);

		self::assertSame(
			expected: $scope->folding->match(quotedColumn: '"title"', quotedPattern: "'%ab%'", nullSafe: true),
			actual: $scope->nullSafeTerm(pattern: '%ab%', literal: 'ab')->columnMatch(column: '"title"', likePattern: "'%ab%'")
		);
		self::assertNotSame(
			expected: $scope->folding->match(quotedColumn: '"title"', quotedPattern: "'%ab%'", nullSafe: true),
			actual: $scope->term(pattern: '%ab%', literal: 'ab')->columnMatch(column: '"title"', likePattern: "'%ab%'"),
			message: 'The plain term asks the folding for its non-null-safe form.'
		);
	}//end testFoldingDecidesTheColumnMatch()

	/**
	 * Similarity compares the plain column, or the COALESCEd text on the null-safe path, to the quoted literal.
	 *
	 * @return void
	 */
	public function testSimilarityUsesThePlainColumnOrTheCoalescedText(): void {
		$scope = $this->scope(isPostgres: true);

		self::assertSame(
			expected: "similarity(\"title\"::text, 'ab') > 0.1",
			actual: $scope->term(pattern: '%ab%', literal: 'ab')->similarity(plain: '"title"::text', text: '"title"')
		);
		self::assertSame(
			expected: "similarity(COALESCE(\"title\", ''), 'ab') > 0.1",
			actual: $scope->nullSafeTerm(pattern: '%ab%', literal: 'ab')->similarity(plain: '"title"::text', text: '"title"')
		);
	}//end testSimilarityUsesThePlainColumnOrTheCoalescedText()

	/**
	 * With a folding set, similarity is the folding's similarity over the same column and quoted literal.
	 *
	 * @return void
	 */
	public function testFoldingDecidesTheSimilarity(): void {
		$scope = $this->scope(isPostgres: true);
		$scope->folding = new SearchFolding(platform: SearchFolding::PLATFORM_POSTGRES, folded: true);

		self::assertSame(
			expected: $scope->folding->similarity(textExpression: '"title"::text', quotedLiteral: "'ab'"),
			actual: $scope->term(pattern: '%ab%', literal: 'ab')->similarity(plain: '"title"::text', text: '"title"')
		);
	}//end testFoldingDecidesTheSimilarity()

	/**
	 * quote() goes through the scope's connection.
	 *
	 * @return void
	 */
	public function testQuoteUsesTheScopesConnection(): void {
		self::assertSame(expected: "'x'", actual: $this->scope(isPostgres: false)->term(pattern: '%x%', literal: 'x')->quote(value: 'x'));
	}//end testQuoteUsesTheScopesConnection()
}//end class
