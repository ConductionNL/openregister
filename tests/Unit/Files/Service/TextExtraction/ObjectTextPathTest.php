<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The dotted path of a value while an object is flattened to text, directly.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Files\Service\TextExtraction;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Files\Service\TextExtraction\ObjectTextPath;
use PHPUnit\Framework\TestCase;

class ObjectTextPathTest extends TestCase
{
    public function testAtTheTopAKeyIsItsOwnPath(): void
    {
        $path = new ObjectTextPath('', 0);

        self::assertSame('naam', $path->key('naam'));
        self::assertSame('0', $path->key(0));
        self::assertSame(0, $path->depth);
    }

    public function testBelowTheTopKeysJoinWithADot(): void
    {
        $path = new ObjectTextPath('adres.0', 2);

        self::assertSame('adres.0.straat', $path->key('straat'));
        self::assertSame('adres.0.1', $path->key(1));
        self::assertSame(['adres.0', 2], [$path->prefix, $path->depth]);
    }
}
