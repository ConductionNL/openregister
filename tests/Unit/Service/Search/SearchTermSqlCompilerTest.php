<?php

/**
 * Unit tests for SearchTermSqlCompiler.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Search
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Search;

use OCA\OpenRegister\Service\Search\SearchTermLiteral;
use OCA\OpenRegister\Service\Search\SearchTermNode;
use OCA\OpenRegister\Service\Search\SearchTermSqlCompiler;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * SearchTermSqlCompiler composes the caller's leaf fragments with AND, OR and NOT.
 *
 * @spec openspec/specs/zoeken-filteren/spec.md
 */
#[CoversClass(SearchTermSqlCompiler::class)]
#[UsesClass(SearchTermLiteral::class)]
#[UsesClass(SearchTermNode::class)]
final class SearchTermSqlCompilerTest extends TestCase
{

    /**
     * Compile a tree with a leaf builder that writes `pattern|literal`.
     *
     * @param SearchTermNode $node The tree.
     *
     * @return string
     */
    private static function compiled(SearchTermNode $node): string
    {
        return (new SearchTermSqlCompiler())->compile(
            node: $node,
            leafBuilder: static fn (string $pattern, string $literal): string => $pattern.'|'.$literal
        );
    }//end compiled()

    /**
     * One term is the leaf fragment, parenthesised, with the term's LIKE pattern and raw value.
     *
     * @return void
     */
    public function testATermIsTheLeafFragment(): void
    {
        $this->assertSame('(%waag%|Waag)', self::compiled(node: SearchTermNode::term(value: 'Waag')));
    }//end testATermIsTheLeafFragment()

    /**
     * The leaf gets the escaped, wildcard-shaped pattern of the term.
     *
     * @return void
     */
    public function testTheLeafGetsTheTermsLikePattern(): void
    {
        $prefix = SearchTermNode::literal(literal: new SearchTermLiteral(value: '50%_a', trailingWildcard: true));

        $this->assertSame('(50\\%\\_a%|50%_a)', self::compiled(node: $prefix));
    }//end testTheLeafGetsTheTermsLikePattern()

    /**
     * AND and OR join their children in order; NOT wraps its child.
     *
     * @return void
     */
    public function testAndOrAndNotCompose(): void
    {
        $tree = SearchTermNode::all(
            children: [
                SearchTermNode::term(value: 'a'),
                SearchTermNode::any(children: [SearchTermNode::term(value: 'b'), SearchTermNode::term(value: 'c')]),
                SearchTermNode::not(child: SearchTermNode::term(value: 'd')),
            ]
        );

        $this->assertSame('((%a%|a) AND ((%b%|b) OR (%c%|c)) AND (NOT (%d%|d)))', self::compiled(node: $tree));
    }//end testAndOrAndNotCompose()

    /**
     * NOT over a group keeps the group's parentheses inside the negation.
     *
     * @return void
     */
    public function testNotOverAGroup(): void
    {
        $tree = SearchTermNode::not(child: SearchTermNode::any(children: [SearchTermNode::term(value: 'x'), SearchTermNode::term(value: 'y')]));

        $this->assertSame('(NOT ((%x%|x) OR (%y%|y)))', self::compiled(node: $tree));
    }//end testNotOverAGroup()

    /**
     * The leaf builder is called once per term, in reading order.
     *
     * @return void
     */
    public function testTheLeafBuilderIsCalledOncePerTermInOrder(): void
    {
        $seen = [];
        $tree = SearchTermNode::any(
            children: [
                SearchTermNode::all(children: [SearchTermNode::term(value: 'p'), SearchTermNode::term(value: 'q')]),
                SearchTermNode::term(value: 'r'),
            ]
        );

        (new SearchTermSqlCompiler())->compile(
            node: $tree,
            leafBuilder: static function (string $pattern, string $literal) use (&$seen): string {
                $seen[] = $literal;
                return '1=1';
            }
        );

        $this->assertSame(['p', 'q', 'r'], $seen);
    }//end testTheLeafBuilderIsCalledOncePerTermInOrder()
}//end class
