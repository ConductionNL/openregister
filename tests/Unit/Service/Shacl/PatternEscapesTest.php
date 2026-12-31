<?php

/**
 * PatternEscapes: one XPath escape as its PCRE text.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Shacl
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Shacl;

use OCA\OpenRegister\Service\Shacl\PatternEscapes;
use OCA\OpenRegister\Service\Shacl\UnsupportedPatternException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Each kind of escape becomes its PCRE form, and the position returned is the
 * last character the escape used.
 *
 * @spec openspec/changes/shacl-validation/specs/shacl-validation/spec.md
 */
#[CoversClass(PatternEscapes::class)]
class PatternEscapesTest extends TestCase
{
    /**
     * Escapes with a PCRE form, outside and inside a character class.
     *
     * @return array<string, array{0: string, 1: bool, 2: string}>
     */
    public static function translatedEscapes(): array
    {
        return [
            'a back-reference'            => ['\1', false, '\g{1}'],
            'the last back-reference'     => ['\9', false, '\g{9}'],
            'a digit class'               => ['\d', false, '[\p{Nd}]'],
            'a digit class inside a class' => ['\d', true, '\p{Nd}'],
            'a newline'                   => ['\n', false, '\n'],
            'an escaped metacharacter'    => ['\.', false, '\.'],
            'a category'                  => ['\p{Lu}', false, '\p{Lu}'],
        ];
    }//end translatedEscapes()

    /**
     * An escape becomes its PCRE text and the position of its last character.
     *
     * @param string $escape   The escape as written in the XPath pattern.
     * @param bool   $inClass  Whether the escape stands inside a character class.
     * @param string $expected The PCRE text.
     *
     * @return void
     */
    #[DataProvider('translatedEscapes')]
    public function testEscapeBecomesItsPcreForm(string $escape, bool $inClass, string $expected): void
    {
        $chars = mb_str_split($escape);

        [$pcre, $last] = (new PatternEscapes())->escape(cursor: ['chars' => $chars, 'at' => 0], state: ['inClass' => $inClass, 'pattern' => $escape]);

        $this->assertSame($expected, $pcre);
        $this->assertSame(count($chars) - 1, $last);
    }//end testEscapeBecomesItsPcreForm()

    /**
     * Escapes without a PCRE form, including a back-reference inside a class.
     *
     * @return array<string, array{0: string, 1: bool}>
     */
    public static function refusedEscapes(): array
    {
        return [
            'a back-reference inside a class' => ['\1', true],
            'an escape XPath does not define' => ['\q', false],
            'a negated name class inside a class' => ['\I', true],
        ];
    }//end refusedEscapes()

    /**
     * An escape without a PCRE form is refused.
     *
     * @param string $escape  The escape as written in the XPath pattern.
     * @param bool   $inClass Whether the escape stands inside a character class.
     *
     * @return void
     */
    #[DataProvider('refusedEscapes')]
    public function testEscapeWithoutPcreFormIsRefused(string $escape, bool $inClass): void
    {
        $this->expectException(UnsupportedPatternException::class);

        (new PatternEscapes())->escape(cursor: ['chars' => mb_str_split($escape), 'at' => 0], state: ['inClass' => $inClass, 'pattern' => $escape]);
    }//end testEscapeWithoutPcreFormIsRefused()
}//end class
