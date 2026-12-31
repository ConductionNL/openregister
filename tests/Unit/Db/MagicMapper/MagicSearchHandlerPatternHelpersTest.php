<?php

/**
 * MagicSearchHandler: the LIKE pattern for an element of a list property, and
 * the SQL a group of no conditions joins to.
 *
 * @category  Test
 * @package   OCA\OpenRegister\Tests\Unit\Db\MagicMapper
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

use OCA\OpenRegister\Db\MagicMapper\MagicSearchHandler;
use OCA\OpenRegister\Kernel\Contracts\PropertySearchProfileInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;

#[CoversClass(\OCA\OpenRegister\Db\MagicMapper\MagicSearchHandler::class)]
#[UsesClass(\OCA\OpenRegister\Service\Search\SearchGrammar::class)]
#[UsesClass(\OCA\OpenRegister\Service\Search\SearchTermNode::class)]
class MagicSearchHandlerPatternHelpersTest extends TestCase {

	/**
	 * Exact and prefix matches bound the lower-cased, escaped term by the JSON quotes; other match types keep the term's own pattern.
	 *
	 * @return void
	 */
	public function testAListElementPatternFollowsTheMatchType(): void {
		$pattern = new ReflectionMethod(MagicSearchHandler::class, 'listElementPattern');

		$this->assertSame('%"utrecht"%', $pattern->invoke(null, PropertySearchProfileInterface::MATCH_EXACT, 'Utrecht'));
		$this->assertSame('%"utr%', $pattern->invoke(null, PropertySearchProfileInterface::MATCH_PREFIX, 'Utr'));
		$this->assertSame('%"50\\%%', $pattern->invoke(null, PropertySearchProfileInterface::MATCH_PREFIX, '50%'));
		$this->assertNull($pattern->invoke(null, PropertySearchProfileInterface::MATCH_FUZZY, 'Utrecht'));
	}//end testAListElementPatternFollowsTheMatchType()

	/**
	 * No conditions join to an always-true clause; others are parenthesised with the glue.
	 *
	 * @return void
	 */
	public function testJoinedSqlOfNoConditionsIsAlwaysTrue(): void {
		$handler = (new ReflectionClass(MagicSearchHandler::class))->newInstanceWithoutConstructor();
		$joined = new ReflectionMethod(MagicSearchHandler::class, 'joinedSql');

		$this->assertSame('1=1', $joined->invoke($handler, [], ' AND '));
		$this->assertSame('(a = 1 OR b = 2)', $joined->invoke($handler, ['a = 1', 'b = 2'], ' OR '));
	}//end testJoinedSqlOfNoConditionsIsAlwaysTrue()
}//end class
