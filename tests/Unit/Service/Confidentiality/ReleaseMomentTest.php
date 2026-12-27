<?php

/**
 * A classified object's stored release moment, read as a date.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Confidentiality
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/confidentiality-classification/spec.md#requirement-read-access-to-a-classified-object-must-require-tier-clearance-or-a-met-release-condition
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <dev@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Confidentiality;

use OCA\OpenRegister\Service\Confidentiality\ReleaseMoment;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * A readable date gives its moment; anything else gives none.
 */
#[CoversClass(ReleaseMoment::class)]
final class ReleaseMomentTest extends TestCase
{
    /**
     * A stored date is read as that moment.
     *
     * @return void
     */
    public function testAStoredDateIsReadAsThatMoment(): void
    {
        $moment = (new ReleaseMoment())->of(value: '2030-01-02T03:04:05+00:00');

        self::assertNotNull($moment);
        self::assertSame('2030-01-02T03:04:05+00:00', $moment->format(DATE_ATOM));
    }//end testAStoredDateIsReadAsThatMoment()

    /**
     * Values that are no moment.
     *
     * @return array<string, array{mixed}>
     */
    public static function noMoment(): array
    {
        return [
            'missing'     => [null],
            'blank'       => ['   '],
            'empty'       => [''],
            'not a date'  => ['not a date'],
            'a number'    => [1735689600],
            'a list'      => [['2030-01-01']],
        ];
    }//end noMoment()

    /**
     * A missing, blank or unreadable value gives no moment.
     *
     * @param mixed $value The stored value.
     *
     * @return void
     */
    #[DataProvider('noMoment')]
    public function testAnythingElseGivesNoMoment(mixed $value): void
    {
        self::assertNull((new ReleaseMoment())->of(value: $value));
    }//end testAnythingElseGivesNoMoment()
}//end class
