<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * ReadableAuditTrailEntries: every readable entry, page by page through the scoped list.
 *
 * @spec openspec/changes/report-audit-trail-source/specs/rapportage-bi-export/spec.md#requirement-a-report-template-can-count-the-audit-trail
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Audit;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use LengthException;
use OCA\OpenRegister\Service\Audit\AuditTrailQuery;
use OCA\OpenRegister\Service\Audit\ReadableAuditTrailEntries;
use OCA\OpenRegister\Service\Audit\ReadableAuditTrailLister;
use OCA\OpenRegister\Service\Audit\ReadableAuditTrailListerInterface;
use OCA\OpenRegister\Service\Audit\TrailPageOptions;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Audit\ReadableAuditTrailEntries::class)]
#[UsesClass(\OCA\OpenRegister\Service\Audit\AuditTrailQuery::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Audit\TrailPageOptions::class)]
#[UsesClass(\OCA\OpenRegister\Service\Audit\AuditTrailQuery::class)]
class ReadableAuditTrailEntriesTest extends TestCase
{
    public function testEveryPageIsWalkedUnderTheSameUserAndFiltersUntilTheCursorEnds(): void
    {
        $lister = $this->createMock(ReadableAuditTrailListerInterface::class);
        $query  = new AuditTrailQuery(filters: ['action' => 'update']);
        $lister->expects($this->once())->method('query')->with(['action' => 'update'])->willReturn($query);
        $seen = [];
        $lister->expects($this->exactly(3))->method('page')->willReturnCallback(
            function (?string $userId, TrailPageOptions $options) use ($query, &$seen): array {
                $this->assertSame('ann', $userId);
                $this->assertSame($query, $options->query);
                $this->assertSame(ReadableAuditTrailLister::MAX_LIMIT, $options->limit);
                $seen[] = $options->cursor;
                return match ($options->cursor) {
                    null    => ['results' => [['id' => 1], ['id' => 2]], 'nextCursor' => 'c1'],
                    'c1'    => ['results' => [], 'nextCursor' => 'c2'],
                    default => ['results' => [['id' => 3]], 'nextCursor' => null],
                };
            }
        );

        $ids = [];
        foreach ((new ReadableAuditTrailEntries($lister))->readable('ann', ['action' => 'update']) as $entry) {
            $ids[] = $entry['id'];
        }

        $this->assertSame([1, 2, 3], $ids);
        $this->assertSame([null, 'c1', 'c2'], $seen);
    }

    public function testAWalkThatDoesNotEndIsRefusedRatherThanCutShort(): void
    {
        $lister = $this->createMock(ReadableAuditTrailListerInterface::class);
        $lister->method('query')->willReturn(new AuditTrailQuery());
        $lister->expects($this->exactly(ReadableAuditTrailEntries::MAX_PAGES))->method('page')
            ->willReturn(['results' => [], 'nextCursor' => 'more']);

        $this->expectException(LengthException::class);
        foreach ((new ReadableAuditTrailEntries($lister))->readable('ann', []) as $entry) {
            $this->fail('No page holds an entry.');
        }
    }
}
