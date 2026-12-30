<?php

/**
 * Correction is one checked correction: a reason, the correctable values and their changes.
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

use OCA\OpenRegister\Exception\CorrectionRefusedException;
use OCA\OpenRegister\Service\Object\Correction;
use OCA\OpenRegister\Service\Object\CorrectionTarget;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * A correction is never empty and never unexplained.
 *
 * @spec openspec/specs/enhanced-audit-trail/spec.md
 */
#[CoversClass(Correction::class)]
#[UsesClass(CorrectionTarget::class)]
#[UsesClass(CorrectionRefusedException::class)]
final class CorrectionTest extends TestCase
{

    /**
     * The target every case corrects.
     *
     * @return CorrectionTarget
     */
    private static function target(): CorrectionTarget
    {
        return new CorrectionTarget(register: 'r1', schema: 's1', id: 'o1');
    }//end target()

    /**
     * A correction keeps its target, trims its reason and keeps its values.
     *
     * @return void
     */
    public function testAValidCorrectionKeepsWhatItWasGiven(): void
    {
        $target     = self::target();
        $correction = new Correction(target: $target, reason: '  typo in the name  ', values: ['name' => 'Anna']);

        $this->assertSame($target, $correction->target);
        $this->assertSame('typo in the name', $correction->reason);
        $this->assertSame(['name' => 'Anna'], $correction->values);
    }//end testAValidCorrectionKeepsWhatItWasGiven()

    /**
     * Reasons that are no reason.
     *
     * @return array<string, array{string|null}>
     */
    public static function missingReasons(): array
    {
        return [
            'null'       => [null],
            'empty'      => [''],
            'whitespace' => ["  \t\n "],
        ];
    }//end missingReasons()

    /**
     * A correction without a reason is refused.
     *
     * @param string|null $reason The missing reason.
     *
     * @return void
     */
    #[DataProvider('missingReasons')]
    public function testARequiredReasonIsEnforced(?string $reason): void
    {
        $this->expectException(CorrectionRefusedException::class);
        $this->expectExceptionMessage('A correction needs a reason. Say why the recorded value is wrong.');

        new Correction(target: self::target(), reason: $reason, values: ['name' => 'Anna']);
    }//end testARequiredReasonIsEnforced()

    /**
     * Metadata, internal and identity keys are dropped, and the rest is kept in order.
     *
     * @return void
     */
    public function testMetadataInternalAndIdentityKeysAreDropped(): void
    {
        $correction = new Correction(
            target: self::target(),
            reason: 'wrong',
            values: [
                '@self'    => ['x'],
                '_hidden'  => 1,
                'id'       => 5,
                'uuid'     => 'u',
                'register' => 'r',
                'schema'   => 's',
                'name'     => 'Anna',
                'age'      => 0,
                'note'     => null,
            ]
        );

        $this->assertSame(['name' => 'Anna', 'age' => 0, 'note' => null], $correction->values);
    }//end testMetadataInternalAndIdentityKeysAreDropped()

    /**
     * Value sets with nothing correctable in them.
     *
     * @return array<string, array{array}>
     */
    public static function nothingCorrectable(): array
    {
        return [
            'no values'           => [[]],
            'only metadata'       => [['@self' => ['x'], '_x' => 1]],
            'only identity keys'  => [['id' => 1, 'uuid' => 'u', 'register' => 'r', 'schema' => 's']],
        ];
    }//end nothingCorrectable()

    /**
     * A correction with nothing left to correct is refused.
     *
     * @param array $values The values sent.
     *
     * @return void
     */
    #[DataProvider('nothingCorrectable')]
    public function testNothingToCorrectIsRefused(array $values): void
    {
        $this->expectException(CorrectionRefusedException::class);
        $this->expectExceptionMessage('A correction needs at least one value to correct.');

        new Correction(target: self::target(), reason: 'wrong', values: $values);
    }//end testNothingToCorrectIsRefused()

    /**
     * Each corrected property pairs its stored value, or null when it had none, with the corrected one.
     *
     * @return void
     */
    public function testFieldChangesPairTheStoredAndTheCorrectedValue(): void
    {
        $correction = new Correction(target: self::target(), reason: 'wrong', values: ['name' => 'Anna', 'phone' => '06', 'age' => 0]);

        $this->assertSame(
            [
                'name'  => ['old' => 'Ann', 'new' => 'Anna'],
                'phone' => ['old' => null, 'new' => '06'],
                'age'   => ['old' => 41, 'new' => 0],
            ],
            $correction->fieldChanges(before: ['name' => 'Ann', 'age' => 41, 'untouched' => 'x'])
        );
    }//end testFieldChangesPairTheStoredAndTheCorrectedValue()
}//end class
