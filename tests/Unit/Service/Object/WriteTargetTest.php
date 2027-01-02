<?php

/**
 * Unit tests for the write target of one save.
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
use PHPUnit\Framework\TestCase;

/**
 * A write target carries the uuid and the stored row together.
 */
final class WriteTargetTest extends TestCase
{
    /**
     * Without a uuid the save is a create and carries no stored row.
     *
     * @return void
     */
    public function testWithoutAUuidItIsACreate(): void
    {
        $target = new WriteTarget();

        $this->assertTrue($target->isCreate());
        $this->assertNull($target->uuid);
        $this->assertNull($target->stored);
    }//end testWithoutAUuidItIsACreate()

    /**
     * With a uuid the save is an update and keeps the row it was given.
     *
     * @return void
     */
    public function testWithAUuidItIsAnUpdateAndKeepsTheStoredRow(): void
    {
        $stored = new ObjectEntity();
        $target = new WriteTarget(uuid: 'a1b2', stored: $stored);

        $this->assertFalse($target->isCreate());
        $this->assertSame('a1b2', $target->uuid);
        $this->assertSame($stored, $target->stored);
    }//end testWithAUuidItIsAnUpdateAndKeepsTheStoredRow()
}//end class
