<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Direct tests for the ListPicking trait (the calculation's `pick`)
 * through a host whose evaluator reads `{var: key}` from the object. A pick
 * answers the first list item whose `where` key loosely equals `equals`,
 * whole or just its `take` key; items that are no object or lack the key
 * are skipped; no match or a null list answers null; a list that is no
 * list, and every malformed argument shape, is refused with the key named.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Calculation;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\Calculation\EvaluationException;
use OCA\OpenRegister\Service\Calculation\ListPicking;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ListPickingDirectTest extends TestCase
{
    private const OBJECT = [
        'tarieven' => [
            'not-an-item',
            ['code' => 'B', 'bedrag' => 20],
            ['naam' => 'zonder code'],
            ['code' => '1', 'bedrag' => 10],
            ['code' => 'B', 'bedrag' => 99],
        ],
        'gekozen'  => 'B',
        'leeg'     => null,
        'tekst'    => 'geen lijst',
        'map'      => ['a' => ['code' => 'B']],
    ];

    private function pick(mixed $args): mixed
    {
        $host = new class {
            use ListPicking;

            private function evaluateNode(array $object, mixed $expression): mixed
            {
                if (is_array($expression) === true && array_key_exists('var', $expression) === true) {
                    return ($object[$expression['var']] ?? null);
                }

                return $expression;
            }

            private function normaliseForCompare(mixed $v): mixed
            {
                return $v;
            }

            public function run(array $object, mixed $args): mixed
            {
                return $this->pick(object: $object, args: $args);
            }
        };

        return $host->run(self::OBJECT, $args);
    }

    public function testAPickAnswersTheFirstMatchingItemWhole(): void
    {
        $this->assertSame(
            ['code' => 'B', 'bedrag' => 20],
            $this->pick(['from' => ['var' => 'tarieven'], 'where' => 'code', 'equals' => ['var' => 'gekozen']])
        );
    }

    public function testAPickWithTakeAnswersThatKeyOrNull(): void
    {
        $this->assertSame(20, $this->pick(['from' => ['var' => 'tarieven'], 'where' => 'code', 'equals' => 'B', 'take' => 'bedrag']));
        $this->assertNull($this->pick(['from' => ['var' => 'tarieven'], 'where' => 'code', 'equals' => 'B', 'take' => 'btw']));
    }

    public function testAPickComparesLoosely(): void
    {
        $this->assertSame(10, $this->pick(['from' => ['var' => 'tarieven'], 'where' => 'code', 'equals' => 1, 'take' => 'bedrag']));
    }

    public function testNoMatchOrANullListAnswersNull(): void
    {
        $this->assertNull($this->pick(['from' => ['var' => 'tarieven'], 'where' => 'code', 'equals' => 'Z']));
        $this->assertNull($this->pick(['from' => ['var' => 'leeg'], 'where' => 'code', 'equals' => 'B']));
    }

    public function testAFromThatIsNoListIsRefused(): void
    {
        foreach (['tekst', 'map'] as $key) {
            try {
                $this->pick(['from' => ['var' => $key], 'where' => 'code', 'equals' => 'B']);
                $this->fail('pick accepted "' . $key . '" as a list');
            } catch (EvaluationException $refused) {
                $this->assertSame('pick: "from" must resolve to a list.', $refused->getMessage());
            }
        }
    }

    /**
     * @return array<string, array{mixed, string}>
     */
    public static function malformed(): array
    {
        return [
            'not an object'   => ['tarieven', 'pick requires an object {from, where, equals, take?}.'],
            'a list'          => [[['var' => 'tarieven'], 'code', 'B'], 'pick requires an object {from, where, equals, take?}.'],
            'unknown key'     => [['from' => [], 'where' => 'code', 'equals' => 'B', 'limit' => 1], 'pick: unknown key "limit".'],
            'no from'         => [['where' => 'code', 'equals' => 'B'], 'pick requires "from" and "equals".'],
            'no equals'       => [['from' => [], 'where' => 'code'], 'pick requires "from" and "equals".'],
            'no where'        => [['from' => [], 'equals' => 'B'], 'pick: "where" must be a non-empty key name.'],
            'empty where'     => [['from' => [], 'where' => '', 'equals' => 'B'], 'pick: "where" must be a non-empty key name.'],
            'where no string' => [['from' => [], 'where' => 3, 'equals' => 'B'], 'pick: "where" must be a non-empty key name.'],
            'empty take'      => [['from' => [], 'where' => 'code', 'equals' => 'B', 'take' => ''], 'pick: "take" must be a non-empty key name.'],
            'take no string'  => [['from' => [], 'where' => 'code', 'equals' => 'B', 'take' => null], 'pick: "take" must be a non-empty key name.'],
        ];
    }

    /**
     * @param mixed  $args    The pick arguments.
     * @param string $message The refusal.
     *
     * @return void
     */
    #[DataProvider('malformed')]
    public function testAMalformedPickIsRefusedWithTheKeyNamed(mixed $args, string $message): void
    {
        $this->expectException(EvaluationException::class);
        $this->expectExceptionMessage($message);
        $this->pick($args);
    }
}
