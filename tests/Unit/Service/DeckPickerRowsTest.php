<?php

/**
 * DeckPickerRowsTest
 *
 * The id/title rows the Deck picker shows for boards, stacks and cards, and what it skips.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\DeckPickerRows;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[CoversClass(\OCA\OpenRegister\Service\DeckPickerRows::class)]
class DeckPickerRowsTest extends TestCase
{
    private function item(mixed $id, mixed $title): object
    {
        return new class($id, $title) {
            public function __construct(private mixed $id, private mixed $title)
            {
            }

            public function getId(): mixed
            {
                return $this->id;
            }

            public function getTitle(): mixed
            {
                if ($this->title instanceof RuntimeException) {
                    throw $this->title;
                }
                return $this->title;
            }
        };
    }

    private function stack(int $id, string $title, mixed $cards): object
    {
        return new class($id, $title, $cards) {
            public function __construct(private int $id, private string $title, private mixed $cards)
            {
            }

            public function getId(): int
            {
                return $this->id;
            }

            public function getTitle(): string
            {
                return $this->title;
            }

            public function getCards(): mixed
            {
                if ($this->cards instanceof RuntimeException) {
                    throw $this->cards;
                }
                return $this->cards;
            }
        };
    }

    public function testItemsBecomeIdTitleRows(): void
    {
        $rows = (new DeckPickerRows())->idTitleRows([$this->item(1, 'Intake'), $this->item('2', 'Review')]);

        $this->assertSame([['id' => 1, 'title' => 'Intake'], ['id' => 2, 'title' => 'Review']], $rows);
    }

    public function testAnItemWithoutAnIdIsSkipped(): void
    {
        $rows = (new DeckPickerRows())->idTitleRows([$this->item(0, 'Zero'), $this->item(null, 'None'), $this->item(3, 'Kept')]);

        $this->assertSame([['id' => 3, 'title' => 'Kept']], $rows);
    }

    public function testSomethingThatIsNotAnItemIsSkipped(): void
    {
        $rows = (new DeckPickerRows())->idTitleRows([['id' => 4, 'title' => 'An array'], 'text', new \stdClass(), $this->item(5, 'Kept')]);

        $this->assertSame([['id' => 5, 'title' => 'Kept']], $rows);
    }

    public function testATitleThatCannotBeReadIsEmpty(): void
    {
        $rows = (new DeckPickerRows())->idTitleRows([$this->item(6, new RuntimeException('gone')), $this->item(7, null)]);

        $this->assertSame([['id' => 6, 'title' => ''], ['id' => 7, 'title' => '']], $rows);
    }

    public function testStacksCarryTheBoardAndTheirCards(): void
    {
        $stacks = [
            $this->stack(10, 'To do', [$this->item(100, 'Call applicant'), $this->item(0, 'Broken')]),
            $this->stack(11, 'Done', []),
        ];

        $this->assertSame(
            [
                ['id' => 10, 'title' => 'To do', 'boardId' => 5, 'cards' => [['id' => 100, 'title' => 'Call applicant']]],
                ['id' => 11, 'title' => 'Done', 'boardId' => 5, 'cards' => []],
            ],
            (new DeckPickerRows())->stackRows($stacks, 5)
        );
    }

    public function testAStackWhoseCardsCannotBeReadHasNoCards(): void
    {
        $stacks = [
            $this->stack(12, 'Failing', new RuntimeException('deck down')),
            $this->stack(13, 'Null cards', null),
        ];

        $rows = (new DeckPickerRows())->stackRows($stacks, 5);

        $this->assertSame([], $rows[0]['cards']);
        $this->assertSame([], $rows[1]['cards']);
    }

    public function testAStackWithoutAnIdIsSkipped(): void
    {
        $this->assertSame([], (new DeckPickerRows())->stackRows([$this->stack(0, 'No id', [])], 5));
    }
}
