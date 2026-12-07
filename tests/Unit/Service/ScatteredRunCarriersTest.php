<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Direct tests for the last carriers no test named outside Service/Object:
 * the run-state bags (graph walk, decision-table batch, schema persist,
 * broker call, group provisioning, retention sweep) start empty with their
 * documented defaults, an erasure preview asks for the subject it names,
 * an address query looks five items wide across all sources by default,
 * and the plain carriers keep what they are given.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use DateTimeImmutable;
use OCA\OpenRegister\Kernel\Contracts\Value\GitHubIssueSubmission;
use OCA\OpenRegister\Service\Authorization\GroupProvisionRun;
use OCA\OpenRegister\Service\Calendar\EventSpan;
use OCA\OpenRegister\Service\Configuration\ConfigurationComponentSections;
use OCA\OpenRegister\Service\Configuration\GitHubIssueDelivery;
use OCA\OpenRegister\Service\Credential\BrokerCallRun;
use OCA\OpenRegister\Service\Dbal\SchemaPersistRun;
use OCA\OpenRegister\Service\Delegation\ConsentRequest;
use OCA\OpenRegister\Service\Deletion\ScopeMember;
use OCA\OpenRegister\Service\Dmn\DecisionTableBatchRun;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetFragmentRun;
use OCA\OpenRegister\Service\Exchange\JobKeyRequest;
use OCA\OpenRegister\Service\Gdpr\Erasure\ErasurePreviewRun;
use OCA\OpenRegister\Service\Gdpr\Evidence\EvidenceHarvestRun;
use OCA\OpenRegister\Service\Gdpr\Evidence\EvidenceMerge;
use OCA\OpenRegister\Service\Gdpr\ProcessingMarker;
use OCA\OpenRegister\Service\Gdpr\Retention\RetentionSweepRun;
use OCA\OpenRegister\Service\Geo\AddressQuery;
use OCA\OpenRegister\Service\Merge\MergeDecision;
use OCA\OpenRegister\Service\Relation\GraphWalk;
use OCA\OpenRegister\Service\Survivorship\ReverseFkQuery;
use OCA\OpenRegister\Service\User\AccountPropertyChange;
use PHPUnit\Framework\TestCase;

class ScatteredRunCarriersTest extends TestCase
{
    public function testAGraphWalkStartsAtDepthOneInDutchWithNothingSeen(): void
    {
        $walk = new GraphWalk();
        self::assertSame([[], [], [], [], [], []], [$walk->nodes, $walk->edges, $walk->seenEdges, $walk->visited, $walk->next, $walk->frontier]);
        self::assertSame('', $walk->root);
        self::assertSame('nl', $walk->language);
        self::assertSame([1, 1, 1], [$walk->maxDepth, $walk->requestedDepth, $walk->depth]);
        self::assertSame([0, 0], [$walk->maxNodes, $walk->level]);
        self::assertNull($walk->truncatedBy);
    }

    public function testTheBatchAndPersistRunsStartEmpty(): void
    {
        $batch = new DecisionTableBatchRun();
        self::assertSame([null, null, null, null], [$batch->defaultSchema, $batch->defaultRegister, $batch->schema, $batch->register]);
        self::assertSame([[], [], ''], [$batch->isTable, $batch->claimed, $batch->uuid]);

        $persist = new SchemaPersistRun();
        self::assertSame(
            [[], [], [], [], []],
            [$persist->existingSchemas, $persist->created, $persist->updated, $persist->drift, $persist->schemaIds]
        );

        $groups = new GroupProvisionRun();
        self::assertSame(['', '', [], [], []], [$groups->declaredBy, $groups->group, $groups->created, $groups->existing, $groups->failed]);
    }

    public function testABrokerCallStartsWithoutABodyOrActingUser(): void
    {
        $call = new BrokerCallRun();
        self::assertSame(['', '', '', '', '', ''], [$call->credentialId, $call->appId, $call->method, $call->path, $call->matchPath, $call->scope]);
        self::assertSame([[], [], []], [$call->headers, $call->data, $call->provider]);
        self::assertNull($call->body);
        self::assertNull($call->actingUserId);
    }

    public function testARetentionSweepStartsWithAnEmptySummary(): void
    {
        $sweep = new RetentionSweepRun(1765015200, true);
        self::assertSame([1765015200, true], [$sweep->now, $sweep->dryRun]);
        self::assertSame([], $sweep->summary);
    }

    public function testAnErasurePreviewAsksForTheSubjectItNames(): void
    {
        $preview = new ErasurePreviewRun('999993653', 'bsn', 'anonymise');
        $query   = $preview->query();
        self::assertSame(['999993653', 'bsn'], [$query->subjectId, $query->type]);
        self::assertSame('anonymise', $preview->eraseMode);
        self::assertNull((new ErasurePreviewRun('s-1', null, 'delete'))->query()->type);
    }

    public function testAnAddressQueryLooksFiveWideAcrossAllSourcesByDefault(): void
    {
        $query = new AddressQuery('Dorpsstraat 1');
        self::assertSame(['Dorpsstraat 1', 5, false], [$query->query, $query->maxItems, $query->bagOnly]);
        $bag = new AddressQuery('Dorpsstraat 1', 10, true);
        self::assertSame([10, true], [$bag->maxItems, $bag->bagOnly]);
    }

    public function testTheConnectorSectionsAreTheSixEmptyLists(): void
    {
        self::assertSame(
            ['endpoints' => [], 'sources' => [], 'mappings' => [], 'jobs' => [], 'synchronizations' => [], 'rules' => []],
            ConfigurationComponentSections::CONNECTOR_SECTIONS
        );
    }

    public function testThePlainCarriersKeepWhatTheyAreGiven(): void
    {
        $change = new AccountPropertyChange('phone', '+31600000000');
        self::assertSame(['phone', '+31600000000'], [$change->property, $change->value]);

        $fk = new ReverseFkQuery('m-1', 'contact', 'organisatie', 'crm');
        self::assertSame(['m-1', 'contact', 'organisatie', 'crm'], [$fk->masterUuid, $fk->sourceSchema, $fk->referenceField, $fk->sourceRegister]);

        $merge = new MergeDecision(['naam' => 'left'], 'alice', 'duplicate');
        self::assertSame([['naam' => 'left'], 'alice', 'duplicate'], [$merge->decisions, $merge->decidedBy, $merge->reason]);

        $marker = new ProcessingMarker('restrict', true, 'bezwaar');
        self::assertSame(['restrict', true, 'bezwaar'], [$marker->op, $marker->active, $marker->reason]);

        $evidenceMerge = new EvidenceMerge([]);
        $harvest       = new EvidenceHarvestRun('c-1', ['evidence' => []], $evidenceMerge);
        self::assertSame(['c-1', ['evidence' => []], $evidenceMerge], [$harvest->caseUuid, $harvest->data, $harvest->merge]);

        $job = new JobKeyRequest('export', 'alice', 'org-1');
        self::assertSame(['export', 'alice', 'org-1'], [$job->jobName, $job->uid, $job->organisation]);

        $fragment = new ExampleSetFragmentRun(['a'], ['b'], ['c']);
        self::assertSame([['a'], ['b'], ['c']], [$fragment->plan, $fragment->fragment, $fragment->base]);

        $member = new ScopeMember('notes', 3);
        self::assertSame(['notes', 3], [$member->name, $member->expected]);

        $consent = new ConsentRequest('alice', 'bob', ['read'], 'vakantie');
        self::assertSame(['alice', 'bob', ['read'], 'vakantie'], [$consent->principal, $consent->actingAs, $consent->scope, $consent->reason]);

        $start = new DateTimeImmutable('2026-12-07');
        $end   = new DateTimeImmutable('2026-12-08');
        $span  = new EventSpan($start, $end, true);
        self::assertSame([$start, $end, true], [$span->start, $span->end, $span->allDay]);

        $submission = new GitHubIssueSubmission(owner: 'ConductionNL', repo: 'openregister', userId: 'alice', specRef: null);
        $delivery   = new GitHubIssueDelivery($submission, '', true);
        self::assertSame([$submission, '', true], [$delivery->submission, $delivery->token, $delivery->useServerPat]);
    }
}
