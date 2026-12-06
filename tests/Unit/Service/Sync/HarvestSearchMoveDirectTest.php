<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Direct calls of six public lib/Service methods no test called by name:
 * SourceHarvestFlow::wanted (a schedule and a run-as user, both non-blank)
 * and ::definition (default app, trimmed cron, enabled unless sync is off),
 * CompanySearch::text and ::run (limit clamped to 1..100, page at least 1),
 * ObjectMove::before (a copy of the stored object, else the given one) and
 * ::answer.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Sync;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\Source;
use OCA\OpenRegister\Service\Integration\Providers\CompanySearch;
use OCA\OpenRegister\Service\Object\MoveAddress;
use OCA\OpenRegister\Service\Object\ObjectMove;
use OCA\OpenRegister\Service\Sync\SourceHarvestFlow;
use PHPUnit\Framework\TestCase;

class HarvestSearchMoveDirectTest extends TestCase
{
    private function source(?string $schedule, ?string $runAs): Source
    {
        $source = new Source();
        $source->setUuid('s-1');
        $source->setTitle('KvK');
        $source->setSchedule($schedule);
        $source->setRunAs($runAs);
        return $source;
    }

    public function testWantedNeedsScheduleAndRunAs(): void
    {
        $this->assertTrue(SourceHarvestFlow::wanted($this->source('0 * * * *', 'harvester')));
        $this->assertFalse(SourceHarvestFlow::wanted($this->source('  ', 'harvester')));
        $this->assertFalse(SourceHarvestFlow::wanted($this->source('0 * * * *', null)));
    }

    public function testDefinitionDefaultsTheApp(): void
    {
        $source = $this->source(' 0 * * * * ', 'harvester');
        $source->setApplication('  ');
        $source->setOrganisation('org-1');

        $definition = SourceHarvestFlow::definition($source);

        $this->assertSame('Harvest: KvK', $definition['name']);
        $this->assertSame(SourceHarvestFlow::DEFAULT_APP, $definition['app']);
        $this->assertSame('0 * * * *', $definition['cron']);
        $this->assertTrue($definition['enabled']);
        $this->assertSame('org-1', $definition['organisation']);
        $this->assertSame(SourceHarvestFlow::edges(), $definition['edges']);
        $this->assertCount(4, $definition['nodes']);

        $source->setApplication('pipelinq');
        $source->setSyncEnabled(false);
        $this->assertSame('pipelinq', SourceHarvestFlow::definition($source)['app']);
        $this->assertFalse(SourceHarvestFlow::definition($source)['enabled']);
    }

    public function testCompanySearchClampsTheRun(): void
    {
        $search = new CompanySearch('  Conduction  ', 500, 0);

        $this->assertSame('Conduction', $search->text());
        $run = $search->run('search');
        $this->assertSame('search', $run->operation);
        $this->assertSame(100, $run->limit);
        $this->assertSame(1, $run->page);
        $this->assertSame(1, (new CompanySearch('x', 0, 3))->run('search')->limit);
        $this->assertSame(3, (new CompanySearch('x', 0, 3))->run('search')->page);
    }

    public function testObjectMoveBeforeAndAnswer(): void
    {
        $register = new Register();
        $register->setId(1);
        $schema = new Schema();
        $schema->setId(2);
        $target = new Register();
        $target->setId(3);
        $object = new ObjectEntity();
        $object->setUuid('o-1');
        $move = new ObjectMove($object, new MoveAddress($register, $schema), new MoveAddress($target, $schema), 'jan');

        $before = $move->before();
        $this->assertNotSame($object, $before);
        $this->assertSame('o-1', $before->getUuid());

        $stored = new ObjectEntity();
        $stored->setUuid('stored');
        $this->assertSame('stored', $move->storedAs($stored)->before()->getUuid());

        $this->assertSame(
            ['moved' => true, 'uuid' => 'o-1', 'from' => ['register' => 1, 'schema' => 2], 'to' => ['register' => 3, 'schema' => 2], 'errors' => []],
            $move->answer(true, [])
        );
    }
}
