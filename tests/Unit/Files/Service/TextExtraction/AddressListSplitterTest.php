<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The address-list walk of a mail header, directly: a comma splits only
 * outside a quoted display name and outside angle brackets.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Files\Service\TextExtraction;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Files\Service\TextExtraction\AddressListSplitter;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class AddressListSplitterTest extends TestCase
{
    /**
     * @return array<string, array{string, list<string>}>
     */
    public static function lists(): array
    {
        return [
            'empty'                       => ['', []],
            'one bare address'            => ['ines@example.org', ['ines@example.org']],
            'two, trimmed'                => [' a@example.org ,  b@example.org ', ['a@example.org', 'b@example.org']],
            'comma in a quoted name'      => [
                '"Jansen, Ines" <ines@example.org>, b@example.org',
                ['"Jansen, Ines" <ines@example.org>', 'b@example.org'],
            ],
            'escaped quote in a name'     => [
                '"Ines \"IJ\", jr" <i@example.org>, b@example.org',
                ['"Ines \"IJ\", jr" <i@example.org>', 'b@example.org'],
            ],
            'comma inside angle brackets' => ['Odd <a,b@example.org>, c@example.org', ['Odd <a,b@example.org>', 'c@example.org']],
            'quote inside angle brackets' => ['X <a"b@example.org>, c@example.org', ['X <a"b@example.org>', 'c@example.org']],
            'empty parts dropped'         => ['a@example.org,, ,b@example.org,', ['a@example.org', 'b@example.org']],
            'trailing backslash in quote' => ['"open\\', ['"open\\']],
        ];
    }

    /**
     * Split one header value.
     *
     * @param string       $raw      The header value.
     * @param list<string> $expected The addresses.
     *
     * @return void
     */
    #[DataProvider('lists')]
    public function testItSplitsOnlyOnTopLevelCommas(string $raw, array $expected): void
    {
        self::assertSame($expected, (new AddressListSplitter())->split($raw));
    }

    public function testTheResultIsAList(): void
    {
        self::assertSame([0, 1], array_keys((new AddressListSplitter())->split(',a@example.org,,b@example.org')));
    }
}
