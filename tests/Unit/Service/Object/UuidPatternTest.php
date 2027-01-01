<?php

/**
 * UuidPattern is the one regular expression for a UUID as object data carries it.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Object
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use OCA\OpenRegister\Service\Object\UuidPattern;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Which strings the pattern takes as a UUID, and which it refuses.
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */
#[CoversClass(UuidPattern::class)]
final class UuidPatternTest extends TestCase
{

    /**
     * Strings the pattern accepts.
     *
     * @return array<string, array{string}>
     */
    public static function accepted(): array
    {
        return [
            'dashed'                   => ['123e4567-e89b-12d3-a456-426614174000'],
            'dashed in upper case'     => ['123E4567-E89B-12D3-A456-426614174000'],
            '32 hex characters'        => ['123e4567e89b12d3a456426614174000'],
            'one word prefix, dashed'  => ['id-123e4567-e89b-12d3-a456-426614174000'],
            'one word prefix, 32 hex'  => ['id-123e4567e89b12d3a456426614174000'],
            'a prefix in upper case'   => ['ID-123e4567e89b12d3a456426614174000'],
        ];
    }//end accepted()

    /**
     * Strings the pattern refuses.
     *
     * @return array<string, array{string}>
     */
    public static function refused(): array
    {
        return [
            'empty'                        => [''],
            'a number'                     => ['42'],
            'one character too short'      => ['123e4567-e89b-12d3-a456-42661417400'],
            'one character too long'       => ['123e4567-e89b-12d3-a456-4266141740000'],
            'a non hex character'          => ['123e4567-e89b-12d3-a456-42661417400g'],
            '31 hex characters'            => ['123e4567e89b12d3a45642661417400'],
            'two word prefixes'            => ['a-b-123e4567e89b12d3a456426614174000'],
            'a prefix with digits'         => ['id2-123e4567e89b12d3a456426614174000'],
            'a trailing newline'           => ["123e4567e89b12d3a456426614174000\n"],
            'dashes in a 32 hex position'  => ['123e4567e89b-12d3a456426614174000'],
        ];
    }//end refused()

    /**
     * A UUID, with or without dashes and with at most one word prefix, matches.
     *
     * @param string $value The candidate.
     *
     * @return void
     */
    #[DataProvider('accepted')]
    public function testAcceptsAUuid(string $value): void
    {
        $matches = preg_match(pattern: UuidPattern::ANY, subject: $value);
        $this->assertSame(1, $matches);
    }//end testAcceptsAUuid()

    /**
     * Anything else does not, a trailing newline included.
     *
     * @param string $value The candidate.
     *
     * @return void
     */
    #[DataProvider('refused')]
    public function testRefusesAnythingElse(string $value): void
    {
        $matches = preg_match(pattern: UuidPattern::ANY, subject: $value);
        $this->assertSame(0, $matches);
    }//end testRefusesAnythingElse()
}//end class
