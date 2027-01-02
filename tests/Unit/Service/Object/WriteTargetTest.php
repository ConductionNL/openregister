<?php

/**
 * Tests for WriteTarget.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Object
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec exclude Value object of the ObjectService facade.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\Object\WriteTarget;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * A write target carries the uuid and the row the permission check found, and nothing else.
 */
#[CoversClass(WriteTarget::class)]
class WriteTargetTest extends TestCase
{

    /**
     * An update names its uuid and hands over the row it found.
     *
     * @return void
     */
    public function testAnUpdateCarriesItsUuidAndStoredRow(): void
    {
        $stored = new ObjectEntity();
        $target = new WriteTarget(uuid: 'u-1', stored: $stored);

        self::assertSame(expected: 'u-1', actual: $target->uuid);
        self::assertSame(expected: $stored, actual: $target->stored);
    }//end testAnUpdateCarriesItsUuidAndStoredRow()

    /**
     * A create has no uuid and no stored row.
     *
     * @return void
     */
    public function testACreateHasNeitherUuidNorStoredRow(): void
    {
        $target = new WriteTarget(uuid: null);

        self::assertNull(actual: $target->uuid);
        self::assertNull(actual: $target->stored);
    }//end testACreateHasNeitherUuidNorStoredRow()
}//end class
