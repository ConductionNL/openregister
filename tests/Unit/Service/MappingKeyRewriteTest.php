<?php

/**
 * MappingKeyRewriteTest
 *
 * The two dot rewrites a mapping applies to the keys of a document.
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

use OCA\OpenRegister\Service\MappingKeyRewrite;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\MappingKeyRewrite::class)]
class MappingKeyRewriteTest extends TestCase
{
    public function testEncodeDotsReplacesADotByItsEncodedForm(): void
    {
        $rewrite = MappingKeyRewrite::encodeDots();

        $this->assertSame('.', $rewrite->search);
        $this->assertSame('&#46;', $rewrite->replacement);
        $this->assertSame(MappingKeyRewrite::ENCODED_DOT, $rewrite->replacement);
    }

    public function testDecodeDotsReplacesTheEncodedFormByADot(): void
    {
        $rewrite = MappingKeyRewrite::decodeDots();

        $this->assertSame('&#46;', $rewrite->search);
        $this->assertSame('.', $rewrite->replacement);
    }

    public function testDecodeIsTheInverseOfEncode(): void
    {
        $encode = MappingKeyRewrite::encodeDots();
        $decode = MappingKeyRewrite::decodeDots();

        $this->assertSame($encode->search, $decode->replacement);
        $this->assertSame($encode->replacement, $decode->search);

        $key     = 'person.address.street';
        $encoded = str_replace($encode->search, $encode->replacement, $key);
        $this->assertSame('person&#46;address&#46;street', $encoded);
        $this->assertSame($key, str_replace($decode->search, $decode->replacement, $encoded));
    }

    public function testAnyPairCanBeBuiltAndIsReadOnly(): void
    {
        $rewrite = new MappingKeyRewrite(search: 'a', replacement: 'b');

        $this->assertSame('a', $rewrite->search);
        $this->assertSame('b', $rewrite->replacement);

        $this->expectException(\Error::class);
        $rewrite->search = 'c';
    }
}
