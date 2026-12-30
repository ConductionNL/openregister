<?php

/**
 * Behaviour tests for CaseBusinessStateWriter::mirrorResult(): the result and its optional timestamp field.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Case
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Case;

use DateTime;
use OCA\OpenRegister\Db\CaseItem;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\Case\CaseBusinessStateWriter;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectPatch;

/**
 * The timestamp is checked by shape and range, never pinned.
 */
#[CoversClass(\OCA\OpenRegister\Service\Case\CaseBusinessStateWriter::class)]
#[UsesClass(\OCA\OpenRegister\Db\CaseItem::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\ObjectPatch::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\BulkBatchDefaults::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\BulkSaveOptions::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\SaveActor::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\SavePolicy::class)]
#[UsesClass(\OCA\OpenRegister\Contract\ObjectFindTarget::class)]
#[UsesClass(\OCA\OpenRegister\Contract\ObjectPatch::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[UsesClass(\OCA\OpenRegister\Contract\BulkBatchDefaults::class)]
#[UsesClass(\OCA\OpenRegister\Contract\BulkSaveOptions::class)]
#[UsesClass(\OCA\OpenRegister\Contract\ObjectSaveOptions::class)]
#[UsesClass(\OCA\OpenRegister\Contract\ObjectSelection::class)]
#[UsesClass(\OCA\OpenRegister\Contract\SaveActor::class)]
#[UsesClass(\OCA\OpenRegister\Contract\SavePolicy::class)]
#[UsesClass(\OCA\OpenRegister\Contract\SearchOptions::class)]
class CaseBusinessStateWriterResultTest extends TestCase
{
    private static function row(array $writeThrough): CaseItem
    {
        $row = new CaseItem();
        $row->setObjectUuid('case-1');
        $row->setRegisterId(3);
        $row->setSchemaId(8);
        $row->setPlanSettings(['writeThrough' => $writeThrough]);
        return $row;
    }//end row()

    public function testAResultWithATimestampFieldWritesBothThroughToTheCaseObject(): void
    {
        $written = [];
        $objects = $this->createMock(ObjectOperationsInterface::class);
        $objects->expects($this->once())
            ->method('patchObject')
            ->willReturnCallback(
                static function (ObjectPatch $patch, bool $_rbac = true, bool $_multitenancy = true) use (&$written): ObjectEntity {
                    $objectId = $patch->objectId;
                    $data = $patch->data;
                    $register = $patch->target->register;
                    $schema = $patch->target->schema;
                    $written = [$objectId, $data, $register, $schema, $_rbac];
                    return new ObjectEntity();
                }
            );
        $before = time();

        $wrote = (new CaseBusinessStateWriter($objects))->mirrorResult(
            self::row(['resultField' => ' outcome ', 'resultAtField' => ' decidedAt ']),
            'granted'
        );

        $this->assertTrue($wrote);
        $this->assertSame(['case-1', 3, 8, false], [$written[0], $written[2], $written[3], $written[4]]);
        $this->assertSame(['outcome', 'decidedAt'], array_keys($written[1]));
        $this->assertSame('granted', $written[1]['outcome']);
        $stamp = DateTime::createFromFormat(DATE_ATOM, $written[1]['decidedAt']);
        $this->assertNotFalse($stamp);
        $this->assertGreaterThanOrEqual($before, $stamp->getTimestamp());
    }//end testAResultWithATimestampFieldWritesBothThroughToTheCaseObject()

    public function testAPlanWithoutAResultFieldWritesNothing(): void
    {
        $objects = $this->createMock(ObjectOperationsInterface::class);
        $objects->expects($this->never())->method('patchObject');

        $this->assertFalse((new CaseBusinessStateWriter($objects))->mirrorResult(self::row(['resultAtField' => 'at']), 'granted'));
    }//end testAPlanWithoutAResultFieldWritesNothing()
}//end class
