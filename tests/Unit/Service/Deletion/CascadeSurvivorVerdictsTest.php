<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * What a cascade restore does with an object that survived the delete but
 * lost its reference: relink it while the field still holds what the delete
 * wrote, skip it when the reference is back or the field changed since, and
 * call it gone when the audit entry does not record the reference.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Deletion;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\AuditTrail;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\Deletion\CascadeRestoreService;
use OCA\OpenRegister\Service\Deletion\CascadeSurvivorVerdicts;
use OCA\OpenRegister\Service\Deletion\CascadeVerdict;
use PHPUnit\Framework\TestCase;

class CascadeSurvivorVerdictsTest extends TestCase
{
    private function row(string $action, ?array $changed): AuditTrail
    {
        $row = new AuditTrail();
        $row->setAction($action);
        $row->setChanged($changed);

        return $row;
    }

    private function survivor(array $data, bool $deleted = false): ObjectEntity
    {
        $object = new ObjectEntity();
        $object->setObject($data);
        if ($deleted === true) {
            $object->setDeleted(['deletedBy' => 'alice']);
        }

        return $object;
    }

    private function verdict(AuditTrail $row, ObjectEntity $object): CascadeVerdict
    {
        return (new CascadeSurvivorVerdicts())->survivorVerdict($row, $object);
    }

    public function testAFieldTheDeleteNulledIsRelinkedToThePreviousValue(): void
    {
        $verdict = $this->verdict(
            $this->row(CascadeRestoreService::ACTION_SET_NULL, ['property' => 'zaak', 'previousValue' => 'zaak-1']),
            $this->survivor(['zaak' => null])
        );

        self::assertSame(CascadeRestoreService::CLASS_RELINK, $verdict->class);
        self::assertSame('zaak', $verdict->property);
        self::assertSame('zaak-1', $verdict->relinkTo);
    }

    public function testAFieldTheDeleteSetToItsDefaultIsRelinkedWhileItStillHoldsTheDefault(): void
    {
        $changed = ['property' => 'owner', 'previousValue' => 'org-1', 'defaultValue' => 'org-default'];

        $relinked = $this->verdict($this->row(CascadeRestoreService::ACTION_SET_DEFAULT, $changed), $this->survivor(['owner' => 'org-default']));
        $changedSince = $this->verdict($this->row(CascadeRestoreService::ACTION_SET_DEFAULT, $changed), $this->survivor(['owner' => null]));

        self::assertSame(CascadeRestoreService::CLASS_RELINK, $relinked->class);
        self::assertSame('org-1', $relinked->relinkTo);
        self::assertSame(CascadeRestoreService::CLASS_CHANGED, $changedSince->class, 'a set-null of a set-default field is a change since');
    }

    public function testAListGetsThePreviousReferenceAppended(): void
    {
        $verdict = $this->verdict(
            $this->row(CascadeRestoreService::ACTION_SET_NULL, ['property' => 'tags', 'previousValue' => 'b']),
            $this->survivor(['tags' => [3 => 'a', 7 => 'c']])
        );

        self::assertSame(CascadeRestoreService::CLASS_RELINK, $verdict->class);
        self::assertSame(['a', 'c', 'b'], $verdict->relinkTo);
    }

    public function testAReferenceThatIsBackAlreadyIsSkipped(): void
    {
        $inList = $this->verdict(
            $this->row(CascadeRestoreService::ACTION_SET_NULL, ['property' => 'tags', 'previousValue' => 'b']),
            $this->survivor(['tags' => ['a', 'b']])
        );
        $inField = $this->verdict(
            $this->row(CascadeRestoreService::ACTION_SET_NULL, ['property' => 'zaak', 'previousValue' => 'zaak-1']),
            $this->survivor(['zaak' => 'zaak-1'])
        );

        self::assertSame(CascadeRestoreService::CLASS_ALREADY, $inList->class);
        self::assertSame(CascadeRestoreService::CLASS_ALREADY, $inField->class);
        self::assertSame('the reference is back already', $inField->reason);
        self::assertNull($inField->relinkTo);
    }

    public function testAFieldChangedSinceTheDeleteIsSkipped(): void
    {
        $verdict = $this->verdict(
            $this->row(CascadeRestoreService::ACTION_SET_NULL, ['property' => 'zaak', 'previousValue' => 'zaak-1']),
            $this->survivor(['zaak' => 'zaak-2'])
        );

        self::assertSame(CascadeRestoreService::CLASS_CHANGED, $verdict->class);
        self::assertSame('the field was changed since the delete', $verdict->reason);
        self::assertSame('zaak', $verdict->property);
    }

    public function testASurvivorDeletedSinceIsAChange(): void
    {
        $verdict = $this->verdict(
            $this->row(CascadeRestoreService::ACTION_SET_NULL, ['property' => 'zaak', 'previousValue' => 'zaak-1']),
            $this->survivor(['zaak' => null], deleted: true)
        );

        self::assertSame(CascadeRestoreService::CLASS_CHANGED, $verdict->class);
        self::assertSame('deleted since', $verdict->reason);
    }

    public function testAnEntryWithoutTheReferenceIsGone(): void
    {
        $object = $this->survivor(['zaak' => null]);

        $noProperty = $this->verdict($this->row(CascadeRestoreService::ACTION_SET_NULL, ['previousValue' => 'zaak-1']), $object);
        $noPrevious = $this->verdict($this->row(CascadeRestoreService::ACTION_SET_NULL, ['property' => 'zaak']), $object);
        $nothing    = $this->verdict($this->row(CascadeRestoreService::ACTION_SET_NULL, null), $object);

        self::assertSame(CascadeRestoreService::CLASS_GONE, $noProperty->class);
        self::assertSame(CascadeRestoreService::CLASS_GONE, $noPrevious->class);
        self::assertSame('zaak', $noPrevious->property);
        self::assertSame(CascadeRestoreService::CLASS_GONE, $nothing->class);
    }
}
