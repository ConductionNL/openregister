<?php

/**
 * Unit tests for FilterPlacement.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Sparql\Parser
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Sparql\Parser;

use OCA\OpenRegister\Service\Sparql\Parser\FilterPlacement;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * FilterPlacement pushes each `&&` part of a filter over a join onto the first BGP that binds its variables.
 *
 * @spec openspec/changes/sparql-endpoint/tasks.md#task-A.3
 */
#[CoversClass(FilterPlacement::class)]
final class FilterPlacementTest extends TestCase
{

    /**
     * A variable term.
     *
     * @param string $name The variable name.
     *
     * @return array<string,string>
     */
    private static function v(string $name): array
    {
        return ['type' => 'var', 'value' => $name];
    }//end v()

    /**
     * A BGP of one triple over the given subject and object variables.
     *
     * @param string $subject The subject variable.
     * @param string $object  The object variable.
     *
     * @return array<string,mixed>
     */
    private static function bgp(string $subject, string $object): array
    {
        return ['op' => 'bgp', 'triples' => [[self::v(name: $subject), ['type' => 'iri', 'value' => 'ex:p'], self::v(name: $object)]]];
    }//end bgp()

    /**
     * A comparison over one or two variables.
     *
     * @param string      $left  The left variable.
     * @param string|null $right The right variable, or null to compare with a literal.
     *
     * @return array<string,mixed>
     */
    private static function cmp(string $left, ?string $right=null): array
    {
        $other = ['type' => 'literal', 'value' => '5'];
        if ($right !== null) {
            $other = self::v(name: $right);
        }

        return ['op' => '>', 'args' => [self::v(name: $left), $other]];
    }//end cmp()

    /**
     * `a && b`.
     *
     * @param array<string,mixed> $left  The left part.
     * @param array<string,mixed> $right The right part.
     *
     * @return array<string,mixed>
     */
    private static function and(array $left, array $right): array
    {
        return ['op' => '&&', 'args' => [$left, $right]];
    }//end and()

    /**
     * A filter over anything but a join is left exactly as it is.
     *
     * @return void
     */
    public function testAFilterOverANonJoinIsUnchanged(): void
    {
        $node = ['op' => 'filter', 'expr' => self::cmp(left: 'o'), 'pattern' => self::bgp(subject: 's', object: 'o')];

        $this->assertSame($node, (new FilterPlacement())->place(node: $node));
    }//end testAFilterOverANonJoinIsUnchanged()

    /**
     * A filter whose every part is placed disappears; each part wraps the first BGP that binds its variables.
     *
     * @return void
     */
    public function testEveryPartPlacedLeavesTheJoin(): void
    {
        $left  = self::bgp(subject: 's', object: 'a');
        $right = self::bgp(subject: 's', object: 'b');
        $node  = [
            'op'      => 'filter',
            'expr'    => self::and(left: self::cmp(left: 'b'), right: self::cmp(left: 'a')),
            'pattern' => ['op' => 'join', 'args' => [$left, $right]],
        ];

        $placed = (new FilterPlacement())->place(node: $node);

        $this->assertSame(
            [
                'op'   => 'join',
                'args' => [
                    ['op' => 'filter', 'expr' => self::cmp(left: 'a'), 'pattern' => $left],
                    ['op' => 'filter', 'expr' => self::cmp(left: 'b'), 'pattern' => $right],
                ],
            ],
            $placed
        );
    }//end testEveryPartPlacedLeavesTheJoin()

    /**
     * A part goes to the first BGP that binds all its variables, nesting on a BGP that already has a filter.
     *
     * @return void
     */
    public function testAPartGoesToTheFirstBgpBindingAllItsVariables(): void
    {
        $first  = self::bgp(subject: 's', object: 'a');
        $second = ['op' => 'filter', 'expr' => self::cmp(left: 'b'), 'pattern' => self::bgp(subject: 's', object: 'b')];
        $node   = ['op' => 'filter', 'expr' => self::cmp(left: 's', right: 'b'), 'pattern' => ['op' => 'join', 'args' => [$first, $second]]];

        $placed = (new FilterPlacement())->place(node: $node);

        $this->assertSame($first, $placed['args'][0]);
        $this->assertSame(['op' => 'filter', 'expr' => self::cmp(left: 's', right: 'b'), 'pattern' => $second], $placed['args'][1]);
    }//end testAPartGoesToTheFirstBgpBindingAllItsVariables()

    /**
     * Parts no single BGP binds, parts without variables and EXISTS parts stay on the filter, joined by `&&` in order.
     *
     * @return void
     */
    public function testUnplaceablePartsStayOnTheFilter(): void
    {
        $join      = ['op' => 'join', 'args' => [self::bgp(subject: 's', object: 'a'), self::bgp(subject: 't', object: 'b')]];
        $across    = self::cmp(left: 'a', right: 'b');
        $constant  = ['op' => '=', 'args' => [['type' => 'literal', 'value' => '1'], ['type' => 'literal', 'value' => '1']]];
        $exists    = ['op' => 'exists', 'args' => [self::bgp(subject: 's', object: 'a')]];
        $notExists = ['op' => 'notexists', 'args' => [self::bgp(subject: 's', object: 'a')]];
        $placeable = self::cmp(left: 'a');
        $node      = [
            'op'      => 'filter',
            'expr'    => self::and(left: self::and(left: self::and(left: $across, right: $constant), right: self::and(left: $exists, right: $notExists)), right: $placeable),
            'pattern' => $join,
        ];

        $placed = (new FilterPlacement())->place(node: $node);

        $this->assertSame('filter', $placed['op']);
        $this->assertSame(
            self::and(left: self::and(left: self::and(left: $across, right: $constant), right: $exists), right: $notExists),
            $placed['expr']
        );
        $this->assertSame(['op' => 'filter', 'expr' => $placeable, 'pattern' => $join['args'][0]], $placed['pattern']['args'][0]);
        $this->assertSame($join['args'][1], $placed['pattern']['args'][1]);
    }//end testUnplaceablePartsStayOnTheFilter()

    /**
     * A single part that cannot be placed leaves the node as it was.
     *
     * @return void
     */
    public function testASingleUnplaceablePartKeepsTheNode(): void
    {
        $node = [
            'op'      => 'filter',
            'expr'    => self::cmp(left: 'a', right: 'b'),
            'pattern' => ['op' => 'join', 'args' => [self::bgp(subject: 's', object: 'a'), ['op' => 'optional', 'args' => [self::bgp(subject: 's', object: 'b')]]]],
        ];

        $this->assertSame($node, (new FilterPlacement())->place(node: $node));
    }//end testASingleUnplaceablePartKeepsTheNode()
}//end class
