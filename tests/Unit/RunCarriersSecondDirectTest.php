<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Direct tests for twelve run carriers that were only reached through the
 * services building them: each keeps what it is given, the mutable ones
 * start empty and take what a step writes, and the ones that derive
 * something in their constructor (a tree descent's first frontier, a flow
 * item's json and binary halves) derive it from their input.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\Configuration;
use OCA\OpenRegister\Db\Flow;
use OCA\OpenRegister\Db\FlowRun;
use OCA\OpenRegister\Db\FlowRunStep;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Mcp\Service\Chat\ResponseRun;
use OCA\OpenRegister\Service\Case\CaseAnchor;
use OCA\OpenRegister\Service\Case\CaseEnsuredHistory;
use OCA\OpenRegister\Service\Case\CaseEnsureRun;
use OCA\OpenRegister\Service\Case\CasePlanInsertion;
use OCA\OpenRegister\Service\CardDraft;
use OCA\OpenRegister\Service\Configuration\ConfigurationExportRun;
use OCA\OpenRegister\Service\DeckCardRun;
use OCA\OpenRegister\Service\ExampleSet\RecordLedger;
use OCA\OpenRegister\Service\ExampleSet\RewriteRun;
use OCA\OpenRegister\Service\ExampleSet\RewriteTally;
use OCA\OpenRegister\Service\ExampleSet\RowInstallRun;
use OCA\OpenRegister\Service\Flow\FlowFiring;
use OCA\OpenRegister\Service\Flow\FlowFiringCommitRun;
use OCA\OpenRegister\Service\Flow\FlowItems;
use OCA\OpenRegister\Service\Flow\FlowPublishOptions;
use OCA\OpenRegister\Service\Flow\FlowPublishRun;
use OCA\OpenRegister\Service\Flow\FlowStreamRelease;
use OCA\OpenRegister\Service\Flow\Nodes\ObjectWriteBulkPage;
use OCA\OpenRegister\Service\Flow\Nodes\ObjectWriteItem;
use OCA\OpenRegister\Service\Flow\Nodes\ObjectWritePlan;
use OCA\OpenRegister\Service\LinkTarget;
use OCA\OpenRegister\Service\Object\ObjectSaveRun;
use OCA\OpenRegister\Service\Relation\TreeDescentRun;
use OCP\IUser;
use PHPUnit\Framework\TestCase;
use stdClass;

class RunCarriersSecondDirectTest extends TestCase
{
    public function testAChatResponseRunKeepsItsTurnAndHistoryAndStartsUntimedWithoutToolsOrProvider(): void
    {
        $turn    = ['role' => 'user', 'content' => 'Welke facturen staan open?'];
        $history = [['role' => 'assistant', 'content' => 'Goedemorgen']];
        $run     = new ResponseRun($turn, $history);

        self::assertSame($turn, $run->turn);
        self::assertSame($history, $run->messageHistory);
        self::assertSame([0.0, [], 0.0, []], [$run->startTime, $run->tools, $run->toolsTime, $run->llmConfig]);
        self::assertNull($run->provider);

        $provider        = new stdClass();
        $run->startTime  = 12.5;
        $run->tools      = ['openregister.objects'];
        $run->toolsTime  = 0.25;
        $run->llmConfig  = ['model' => 'qwen'];
        $run->provider   = $provider;

        self::assertSame(
            [12.5, ['openregister.objects'], 0.25, ['model' => 'qwen']],
            [$run->startTime, $run->tools, $run->toolsTime, $run->llmConfig]
        );
        self::assertSame($provider, $run->provider);
    }

    public function testATreeDescentStartsAtLevelZeroWithOnlyTheRootSeenAndOnTheFrontier(): void
    {
        $walk = ['property' => 'parent', 'depth' => 3];
        $run  = new TreeDescentRun($walk, 'root-uuid');

        self::assertSame($walk, $run->walk);
        self::assertSame(['root-uuid' => true], $run->seen);
        self::assertSame(['root-uuid'], $run->frontier);
        self::assertSame([], $run->nodes);
        self::assertSame(0, $run->level);

        $run->seen['child-uuid'] = true;
        $run->frontier           = ['child-uuid'];
        $run->nodes[]            = ['uuid' => 'child-uuid'];
        $run->level++;

        self::assertSame(['root-uuid' => true, 'child-uuid' => true], $run->seen);
        self::assertSame(['child-uuid'], $run->frontier);
        self::assertSame(1, $run->level);
    }

    public function testAFlowWriteItemSplitsItsJsonAndBinaryHalvesAndStartsWithoutPayloadOrMatch(): void
    {
        $item = new ObjectWriteItem([FlowItems::JSON => ['title' => 'Melding'], FlowItems::BINARY => ['file' => ['name' => 'a.pdf']]], 4);

        self::assertSame(['title' => 'Melding'], $item->json);
        self::assertSame(['file' => ['name' => 'a.pdf']], $item->binary);
        self::assertSame(4, $item->index);
        self::assertSame([], $item->payload);
        self::assertNull($item->matched);

        $matched        = new ObjectEntity();
        $item->payload  = ['title' => 'Melding', 'status' => 'open'];
        $item->matched  = $matched;

        self::assertSame(['title' => 'Melding', 'status' => 'open'], $item->payload);
        self::assertSame($matched, $item->matched);
    }

    public function testAFlowWriteItemWithoutJsonOrBinaryHasEmptyHalves(): void
    {
        $item = new ObjectWriteItem([], 0);

        self::assertSame([], $item->json);
        self::assertSame([], $item->binary);
        self::assertSame(0, $item->index);
    }

    public function testAnExampleSetRowInstallKeepsItsFragmentContextRefreshFlagAndLedger(): void
    {
        $report = ['installed' => 0];
        $record = [];
        $ledger = new RecordLedger($report, $record);
        $run    = new RowInstallRun(['schema' => 'melding'], ['register' => 'zaken'], true, $ledger);

        self::assertSame(['schema' => 'melding'], $run->fragment);
        self::assertSame(['register' => 'zaken'], $run->context);
        self::assertTrue($run->refresh);
        self::assertSame($ledger, $run->ledger);

        $quiet = new RowInstallRun([], [], false, $ledger);
        self::assertFalse($quiet->refresh);
    }

    public function testAnExampleSetRewriteKeepsItsRunResolvedMapAndTally(): void
    {
        $report  = [];
        $written = [];
        $tally   = new RewriteTally($report, $written);
        $run     = new RewriteRun(['set' => 'zuiddrecht'], ['@case-1' => 'uuid-1'], $tally);

        self::assertSame(['set' => 'zuiddrecht'], $run->run);
        self::assertSame(['@case-1' => 'uuid-1'], $run->resolved);
        self::assertSame($tally, $run->tally);
    }

    public function testAConfigurationExportKeepsItsObjectsFlagAndConnectorAndStartsWithoutSpecOrConfiguration(): void
    {
        $connector = new stdClass();
        $run       = new ConfigurationExportRun(true, $connector);

        self::assertTrue($run->includeObjects);
        self::assertSame($connector, $run->openConnectorService);
        self::assertSame([], $run->openApiSpec);
        self::assertNull($run->configuration);

        $configuration      = new Configuration();
        $run->openApiSpec   = ['openapi' => '3.0.0'];
        $run->configuration = $configuration;

        self::assertSame(['openapi' => '3.0.0'], $run->openApiSpec);
        self::assertSame($configuration, $run->configuration);

        $bare = new ConfigurationExportRun(false, null);
        self::assertFalse($bare->includeObjects);
        self::assertNull($bare->openConnectorService);
    }

    public function testAFlowPublishKeepsItsFlowAndOptionsAndStartsWithoutGraphHashOrVersion(): void
    {
        $flow    = new Flow();
        $options = new FlowPublishOptions('admin', 'minor');
        $run     = new FlowPublishRun($flow, $options);

        self::assertSame($flow, $run->flow);
        self::assertSame($options, $run->options);
        self::assertSame([[], '', ''], [$run->graph, $run->hash, $run->semver]);

        $run->graph  = ['nodes' => []];
        $run->hash   = 'abc123';
        $run->semver = '1.1.0';

        self::assertSame([['nodes' => []], 'abc123', '1.1.0'], [$run->graph, $run->hash, $run->semver]);
    }

    public function testAFlowFiringCommitKeepsItsFiringAndReleaseAndStartsWithoutLockedRunOrStep(): void
    {
        $firing  = new FlowFiring('stream-1', 'approve', ['p1'], ['t1']);
        $release = new FlowStreamRelease(['p1'], 'worker-1', true);
        $run     = new FlowFiringCommitRun($firing, $release);

        self::assertSame($firing, $run->firing);
        self::assertSame($release, $run->release);
        self::assertNull($run->locked);
        self::assertNull($run->step);

        $locked      = new FlowRun();
        $step        = new FlowRunStep();
        $run->locked = $locked;
        $run->step   = $step;

        self::assertSame($locked, $run->locked);
        self::assertSame($step, $run->step);
    }

    public function testAFlowBulkWritePageKeepsItsItemsAndPlanAndStartsWithEmptyRowsWrittenAndResult(): void
    {
        $plan  = new ObjectWritePlan(['mode' => 'upsert'], $this->createMock(IUser::class), new Register(), new Schema());
        $items = [[FlowItems::JSON => ['title' => 'a']], [FlowItems::JSON => ['title' => 'b']]];
        $page  = new ObjectWriteBulkPage($items, $plan);

        self::assertSame($items, $page->items);
        self::assertSame($plan, $page->plan);
        self::assertSame([[], [], []], [$page->rows, $page->written, $page->result]);

        $page->rows    = [['title' => 'a']];
        $page->written = ['uuid-a'];
        $page->result  = [[FlowItems::JSON => ['uuid' => 'uuid-a']]];

        self::assertSame([['title' => 'a']], $page->rows);
        self::assertSame(['uuid-a'], $page->written);
        self::assertSame([[FlowItems::JSON => ['uuid' => 'uuid-a']]], $page->result);
    }

    public function testACaseEnsureKeepsItsInsertionHistoryAndExistingItemsAndStartsWithNothingCreatedOrKept(): void
    {
        $insertion = new CasePlanInsertion(new CaseAnchor('case-uuid', 2, 5), ['plan' => 'standard'], 'behandelaar');
        $history   = new CaseEnsuredHistory([], []);
        $run       = new CaseEnsureRun($insertion, $history, ['intake' => 'item-1']);

        self::assertSame($insertion, $run->insertion);
        self::assertSame($history, $run->history);
        self::assertSame(['intake' => 'item-1'], $run->existing);
        self::assertSame([[], []], [$run->created, $run->kept]);

        $run->created[] = 'besluit';
        $run->kept[]    = 'intake';

        self::assertSame(['besluit'], $run->created);
        self::assertSame(['intake'], $run->kept);
    }

    public function testADeckCardRunKeepsItsTargetAndCardAndStartsWithoutServiceOrOwner(): void
    {
        $target = new LinkTarget('object-uuid', 7);
        $card   = new CardDraft('Bel de melder terug', 12);
        $run    = new DeckCardRun($target, $card);

        self::assertSame($target, $run->target);
        self::assertSame($card, $run->card);
        self::assertNull($run->cardService);
        self::assertSame('', $run->ownerUid);

        $service          = new stdClass();
        $run->cardService = $service;
        $run->ownerUid    = 'lars';

        self::assertSame($service, $run->cardService);
        self::assertSame('lars', $run->ownerUid);
    }

    public function testAnObjectSaveRunKeepsItsObjectUuidAndOptionsAndStartsAsAnUpdate(): void
    {
        $run = new ObjectSaveRun(['title' => 'Melding'], 'uuid-1', ['silent' => true]);

        self::assertSame(['title' => 'Melding'], $run->object);
        self::assertSame('uuid-1', $run->uuid);
        self::assertSame(['silent' => true], $run->options);
        self::assertFalse($run->isCreate);

        $run->object['status'] = 'open';
        $run->uuid             = null;
        $run->isCreate         = true;

        self::assertSame(['title' => 'Melding', 'status' => 'open'], $run->object);
        self::assertNull($run->uuid);
        self::assertTrue($run->isCreate);
    }
}
