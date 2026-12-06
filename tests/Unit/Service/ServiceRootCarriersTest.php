<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Direct tests for the carriers directly under lib/Service that no test
 * named: each keeps what it is given, a register search defaults to no
 * conditions, params or extends, and the walk carriers start empty.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use DateTime;
use OCA\OpenRegister\Db\Mapping;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCA\OpenRegister\Kernel\Contracts\TaskLocation;
use OCA\OpenRegister\Service\CollectivePageDraft;
use OCA\OpenRegister\Service\MappingRun;
use OCA\OpenRegister\Service\PropertyDiscoveryRun;
use OCA\OpenRegister\Service\RegisterSearch;
use OCA\OpenRegister\Service\RetentionPass;
use OCA\OpenRegister\Service\SharedSchemaPlanRun;
use OCA\OpenRegister\Service\SharedSchemaUse;
use OCA\OpenRegister\Service\ShareListingRun;
use OCA\OpenRegister\Service\StoredTask;
use OCP\Share\IManager;
use PHPUnit\Framework\TestCase;

class ServiceRootCarriersTest extends TestCase
{
    public function testARegisterSearchDefaultsToNothingButItsQuery(): void
    {
        $query  = new ListQuery(limit: 10, search: 'aanvraag');
        $search = new RegisterSearch($query);
        self::assertSame($query, $search->query);
        self::assertSame([[], [], []], [$search->searchConditions, $search->searchParams, $search->extend]);

        $full = new RegisterSearch($query, ['r.id = :id'], ['id' => 3], ['schemas']);
        self::assertSame(['r.id = :id'], $full->searchConditions);
        self::assertSame(['id' => 3], $full->searchParams);
        self::assertSame(['schemas'], $full->extend);
    }

    public function testAPropertyDiscoveryStartsEmpty(): void
    {
        $run = new PropertyDiscoveryRun();
        self::assertSame([], $run->discovered);
        self::assertSame([], $run->usageStats);
        self::assertSame('', $run->property);

        $run->property     = 0;
        $run->discovered[] = 'naam';
        self::assertSame([0, ['naam']], [$run->property, $run->discovered]);
    }

    public function testAShareListingStartsWithNothingSeen(): void
    {
        $manager = $this->createMock(IManager::class);
        $run     = new ShareListingRun($manager, ['alice', 'bob']);
        self::assertSame($manager, $run->manager);
        self::assertSame(['alice', 'bob'], $run->sharers);
        self::assertSame([], $run->seen);
    }

    public function testThePlainCarriersKeepWhatTheyAreGiven(): void
    {
        $draft = new CollectivePageDraft(4, 'Werkafspraken');
        self::assertSame([4, 'Werkafspraken'], [$draft->collectiveId, $draft->title]);

        $mapping = new Mapping();
        $run     = new MappingRun($mapping, ['naam' => 'Jan']);
        self::assertSame([$mapping, ['naam' => 'Jan']], [$run->mapping, $run->input]);

        $now  = new DateTime('2026-12-06T10:00:00Z');
        $pass = new RetentionPass($now, true);
        self::assertSame([$now, true], [$pass->now, $pass->dryRun]);

        $register = new Register();
        $plan     = new SharedSchemaPlanRun([$register], [7 => true]);
        self::assertSame([[$register], [7 => true]], [$plan->registers, $plan->keep]);

        $use = new SharedSchemaUse(7, [1, 2]);
        self::assertSame([7, [1, 2]], [$use->schemaId, $use->registerIds]);

        $at   = new TaskLocation('personal', 'task-1.ics');
        $task = new StoredTask($at, "BEGIN:VCALENDAR\nEND:VCALENDAR");
        self::assertSame($at, $task->at);
        self::assertSame("BEGIN:VCALENDAR\nEND:VCALENDAR", $task->calendarData);
    }
}
