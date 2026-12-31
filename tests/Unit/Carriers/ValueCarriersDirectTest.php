<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Direct construction of twenty value carriers that tests only reached through
 * their callers (cache/or-indirect-only-remaining-2026-12-06T1040): each hands
 * back what it was given, the optional ones default as declared
 * (ExampleSetResolveScope::planned, the nullable calendar and archival fields),
 * the working lists start empty (FileActionRun::result, ListingGather::ids), and
 * the inputs refuse a write.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Carriers;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use Error;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Repair\Support\ColumnMove;
use OCA\OpenRegister\Search\Service\Aggregation\GroupByMember;
use OCA\OpenRegister\Search\Service\Aggregation\JoinClause;
use OCA\OpenRegister\Service\Archival\DestructionApproval;
use OCA\OpenRegister\Service\BookmarkSearch;
use OCA\OpenRegister\Service\Calculation\BandPosition;
use OCA\OpenRegister\Service\Calculation\ReferencedChange;
use OCA\OpenRegister\Service\Calendar\ObjectDateExtent;
use OCA\OpenRegister\Service\Calendar\ObjectDateLayout;
use OCA\OpenRegister\Service\Calendar\ObjectDateTerm;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetKeptObject;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetMadeEntry;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetResolvedObject;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetResolveScope;
use OCA\OpenRegister\Service\JsonLd\JsonLdContextSource;
use OCA\OpenRegister\Service\JsonLd\JsonLdTarget;
use OCA\OpenRegister\Service\Object\FileActionRun;
use OCA\OpenRegister\Service\Object\ObjectFindScope;
use OCA\OpenRegister\Service\Object\RelationSource;
use OCA\OpenRegister\Service\Object\SearchQueryParts;
use OCA\OpenRegister\Service\SharedSchema\RowRestamp;
use OCA\OpenRegister\Service\Sync\ListingGather;
use PHPUnit\Framework\TestCase;

class ValueCarriersDirectTest extends TestCase
{
    public function testExampleSetCarriers(): void
    {
        $made = new ExampleSetMadeEntry('people', 'Fenna Roelofs', ['uuid' => 'u-1']);
        $this->assertSame(['people', 'Fenna Roelofs', ['uuid' => 'u-1']], [$made->part, $made->name, $made->made]);

        $kept = new ExampleSetKeptObject(['id' => 1], ['row' => 2], ['set' => 'kvk']);
        $this->assertSame([['id' => 1], ['row' => 2], ['set' => 'kvk']], [$kept->object, $kept->row, $kept->context]);

        $resolved = new ExampleSetResolvedObject(['ref' => '@a'], ['ref' => 'u-1']);
        $this->assertSame([['ref' => '@a'], ['ref' => 'u-1']], [$resolved->object, $resolved->resolved]);

        $scope = new ExampleSetResolveScope(['set' => 'kvk']);
        $this->assertSame(['set' => 'kvk'], $scope->context);
        $this->assertSame([], $scope->planned);
        $this->assertSame(['@a' => 'u-1'], (new ExampleSetResolveScope([], ['@a' => 'u-1']))->planned);

        $this->expectException(Error::class);
        $scope->planned = [];
    }

    public function testCalculationCarriers(): void
    {
        $change = new ReferencedChange('u-9', ['status' => ['old', 'new']]);
        $this->assertSame('u-9', $change->uuid);
        $this->assertSame(['status' => ['old', 'new']], $change->changed);

        $last = new BandPosition(4, true);
        $this->assertSame(4, $last->number);
        $this->assertTrue($last->isLast);
        $this->assertFalse((new BandPosition(1, false))->isLast);
    }

    public function testCalendarCarriersAcceptNothingForEveryField(): void
    {
        $layout = new ObjectDateLayout('{title}', new ObjectDateExtent('endDate', 30), 'attendees');
        $this->assertSame(
            ['{title}', 'endDate', 30, 'attendees'],
            [$layout->summaryTemplate, $layout->extent->endProperty, $layout->extent->durationMinutes, $layout->attendeesProperty]
        );
        $empty = new ObjectDateLayout(null, new ObjectDateExtent(), null);
        $this->assertSame(
            [null, null, null, null],
            [$empty->summaryTemplate, $empty->extent->endProperty, $empty->extent->durationMinutes, $empty->attendeesProperty]
        );

        $term = new ObjectDateTerm(-2, 'reminder', 'deadlines');
        $this->assertSame([-2, 'reminder', 'deadlines'], [$term->alarmOffsetDays, $term->timerPurpose, $term->calendarSlug]);
        $none = new ObjectDateTerm(null, null, null);
        $this->assertSame([null, null, null], [$none->alarmOffsetDays, $none->timerPurpose, $none->calendarSlug]);
    }

    public function testSearchAndAggregationCarriers(): void
    {
        $bookmarks = new BookmarkSearch('admin', 'vergunning', ['urgent']);
        $this->assertSame(['admin', 'vergunning', ['urgent']], [$bookmarks->userId, $bookmarks->text, $bookmarks->tags]);

        $join = new JoinClause('owner', ['schema' => 'person'], ['on' => 'ownerId'], ['naam']);
        $this->assertSame(['owner', ['schema' => 'person'], ['on' => 'ownerId'], ['naam']], [$join->name, $join->join, $join->spec, $join->propKeys]);

        $group = new GroupByMember('status', null, ['type'], ['status']);
        $this->assertSame('status', $group->name);
        $this->assertNull($group->field);
        $this->assertSame([['type'], ['status']], [$group->earlier, $group->propKeys]);

        $parts = new SearchQueryParts(['register' => 1], ['_limit' => 5], ['status' => 'open']);
        $this->assertSame([['register' => 1], ['_limit' => 5], ['status' => 'open']], [$parts->self, $parts->special, $parts->objectFilters]);
    }

    public function testWorkingListsStartEmpty(): void
    {
        $apply = static fn (): bool => true;
        $run   = new FileActionRun(['a', 'b'], $apply);
        $this->assertSame(['a', 'b'], $run->labels);
        $this->assertSame($apply, $run->apply);
        $this->assertSame(['files' => [], 'count' => 0, 'errors' => []], $run->result);
        $run->result['count'] = 2;
        $this->assertSame(2, $run->result['count']);

        $gather = new ListingGather(['Accept' => 'application/json']);
        $this->assertSame(['Accept' => 'application/json'], $gather->headers);
        $this->assertSame([], $gather->ids);
        $gather->ids[] = 'remote-1';
        $this->assertSame(['remote-1'], $gather->ids);
    }

    public function testRegisterAndSchemaCarriers(): void
    {
        $register = new Register();
        $schema   = new Schema();

        $scope = new ObjectFindScope($register, null);
        $this->assertSame($register, $scope->register);
        $this->assertNull($scope->schema);
        $this->assertNull((new ObjectFindScope(null, $schema))->register);

        $relations = new RelationSource(['parent' => 'u-1'], null);
        $this->assertSame(['parent' => 'u-1'], $relations->relations);
        $this->assertNull($relations->schema);

        $target = new JsonLdTarget($register, $schema);
        $this->assertSame([$register, $schema], [$target->register, $target->schema]);

        $context = new JsonLdContextSource($schema, ['@vocab' => 'https://schema.org/'], 'https://example.org/ctx');
        $this->assertSame($schema, $context->schema);
        $this->assertSame(['@vocab' => 'https://schema.org/'], $context->jsonld);
        $this->assertSame('https://example.org/ctx', $context->contextUrl);
    }

    public function testRepairAndArchivalCarriersAreReadOnly(): void
    {
        $move = new ColumnMove('oc_openregister_objects', 'uuid', '_uuid');
        $this->assertSame(['oc_openregister_objects', 'uuid', '_uuid'], [$move->table, $move->old, $move->new]);

        $restamp = new RowRestamp(3, 17, 42);
        $this->assertSame([3, 17, 42], [$restamp->registerId, $restamp->oldId, $restamp->newId]);

        $approval = new DestructionApproval('archivist', 'approve', null);
        $this->assertSame(['archivist', 'approve', null], [$approval->userId, $approval->action, $approval->listUuid]);

        $this->expectException(Error::class);
        $restamp->newId = 43;
    }
}
