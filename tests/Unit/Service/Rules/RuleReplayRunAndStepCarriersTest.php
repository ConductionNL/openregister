<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Direct tests for RuleReplayRun::actionCall() and the Flow, Case-node,
 * Rules and ShippedBaseline carriers no test named. A replay becomes one
 * apply-rule bulk action naming the schema by slug, by id when it has no
 * slug, and the rule by its id; a rule trial defaults to no object; an
 * upstream decision defaults to accepting the shipped definition; the other
 * carriers keep what they were built with, read-only.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Rules;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use DateTime;
use Error;
use OCA\OpenRegister\BulkAction\ApplyRuleActionInterface;
use OCA\OpenRegister\Db\FlowRun;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Case\CaseAnchor;
use OCA\OpenRegister\Service\Case\Nodes\CaseStepCall;
use OCA\OpenRegister\Service\Case\Nodes\CaseStepRun;
use OCA\OpenRegister\Service\Flow\ConsentWait;
use OCA\OpenRegister\Service\Flow\FlowNodeCallRun;
use OCA\OpenRegister\Service\Flow\FlowNodeHop;
use OCA\OpenRegister\Service\Flow\FlowPruningRun;
use OCA\OpenRegister\Service\Flow\FlowResumeState;
use OCA\OpenRegister\Service\Flow\FlowTaskRequest;
use OCA\OpenRegister\Service\Flow\FlowTriggerValidationRun;
use OCA\OpenRegister\Service\Rules\RuleDescriptor;
use OCA\OpenRegister\Service\Rules\RuleOrigin;
use OCA\OpenRegister\Service\Rules\RuleReplayRun;
use OCA\OpenRegister\Service\Rules\RuleReplaySelection;
use OCA\OpenRegister\Service\Rules\RuleTrialRun;
use OCA\OpenRegister\Service\ShippedBaseline\SchemaUpgrade;
use OCA\OpenRegister\Service\ShippedBaseline\SchemaUpgradeOptions;
use OCA\OpenRegister\Service\ShippedBaseline\SchemaUpgradeRun;
use OCA\OpenRegister\Service\ShippedBaseline\ShippedDefinition;
use OCA\OpenRegister\Service\ShippedBaseline\UpstreamDecision;
use PHPUnit\Framework\TestCase;
use stdClass;

class RuleReplayRunAndStepCarriersTest extends TestCase
{
    private function rule(): RuleDescriptor
    {
        return new RuleDescriptor(
            origin: new RuleOrigin(kind: 'validation', schemaSlug: 'zaak', key: 'einddatum', source: 'schema'),
            label: 'Einddatum na startdatum'
        );
    }

    private function schema(?string $slug, int $id): Schema
    {
        $schema = new Schema();
        $schema->setId($id);
        if ($slug !== null) {
            $schema->setSlug($slug);
        }

        return $schema;
    }

    public function testAReplayBecomesOneApplyRuleActionNamingTheSchemaBySlug(): void
    {
        $selection = new RuleReplaySelection(schema: $this->schema('zaak', 9), registerId: 2, criteria: []);
        $run       = new RuleReplayRun(rule: $this->rule(), selection: $selection, actorUid: 'anouk', justification: null);

        $call = $run->actionCall();

        $this->assertSame(ApplyRuleActionInterface::ID, $call->actionId);
        $this->assertSame(['schema' => 'zaak', 'ruleId' => 'validation:zaak:einddatum'], $call->parameters);
        $this->assertSame('anouk', $run->actorUid);
        $this->assertNull($run->justification);
    }

    public function testAReplayOnASchemaWithoutASlugNamesItById(): void
    {
        $selection = new RuleReplaySelection(schema: $this->schema(null, 9), registerId: null, criteria: []);
        $run       = new RuleReplayRun(rule: $this->rule(), selection: $selection, actorUid: 'anouk', justification: 'audit');

        $this->assertSame('9', $run->actionCall()->parameters['schema']);
        $this->assertSame('audit', $run->justification);
    }

    public function testARuleTrialDefaultsToNoObject(): void
    {
        $rule  = $this->rule();
        $trial = new RuleTrialRun(rule: $rule, payload: ['einddatum' => '2026-12-31']);

        $this->assertSame($rule, $trial->rule);
        $this->assertSame(['einddatum' => '2026-12-31'], $trial->payload);
        $this->assertNull($trial->objectUuid);
        $this->assertSame('uuid-1', (new RuleTrialRun(rule: $rule, payload: [], objectUuid: 'uuid-1'))->objectUuid);
    }

    public function testAnUpstreamDecisionDefaultsToAcceptingTheShippedDefinition(): void
    {
        $decision = new UpstreamDecision(path: 'properties.title');

        $this->assertSame('properties.title', $decision->path);
        $this->assertSame('accept-shipped', $decision->kind);
        $this->assertSame('', $decision->via);

        $kept = new UpstreamDecision(path: 'required', kind: 'keep-local', via: 'admin');
        $this->assertSame('keep-local', $kept->kind);
        $this->assertSame('admin', $kept->via);
    }

    public function testASchemaUpgradeRunKeepsItsUpgradeAndOptions(): void
    {
        $upgrade = new SchemaUpgrade(slug: 'zaak', live: [], incoming: new ShippedDefinition([], 'openregister', '1.0.0'));
        $options = new SchemaUpgradeOptions();
        $run     = new SchemaUpgradeRun(upgrade: $upgrade, options: $options);

        $this->assertSame($upgrade, $run->upgrade);
        $this->assertSame($options, $run->options);

        $this->expectException(Error::class);
        $run->options = new SchemaUpgradeOptions(record: false);
    }

    public function testTheFlowCarriersKeepWhatTheyWereBuiltWith(): void
    {
        $now  = new DateTime('2026-12-06 05:00:00');
        $wait = new ConsentWait(now: $now, hours: 48);
        $this->assertSame($now, $wait->now);
        $this->assertSame(48, $wait->hours);

        $state   = new FlowResumeState();
        $pruning = new FlowPruningRun(state: $state, runUuid: 'run-1', byTransition: 'approve');
        $this->assertSame($state, $pruning->state);
        $this->assertSame('run-1', $pruning->runUuid);
        $this->assertSame('approve', $pruning->byTransition);

        $task = new FlowTaskRequest(data: ['title' => 'Beoordeel'], runUuid: 'run-1', nodeId: 'review', actor: null);
        $this->assertSame(['title' => 'Beoordeel'], $task->data);
        $this->assertSame('review', $task->nodeId);
        $this->assertNull($task->actor);

        $registry   = new stdClass();
        $validation = new FlowTriggerValidationRun(registry: $registry, savedBy: 'anouk', enabled: false);
        $this->assertSame($registry, $validation->registry);
        $this->assertSame('anouk', $validation->savedBy);
        $this->assertFalse($validation->enabled);

        $run  = new FlowRun();
        $hop  = new FlowNodeHop(nodeId: 'review', stepType: 'user-task', startedAt: 1.0);
        $call = new FlowNodeCallRun(run: $run, hop: $hop, context: ['a' => 1], itemsIn: 3);
        $this->assertSame($run, $call->run);
        $this->assertSame($hop, $call->hop);
        $this->assertSame(['a' => 1], $call->context);
        $this->assertSame(3, $call->itemsIn);

        $this->expectException(Error::class);
        $wait->hours = 1;
    }

    public function testTheCaseStepCarriersKeepWhatTheyWereBuiltWith(): void
    {
        $anchor = new CaseAnchor(objectUuid: 'case-1', registerId: 2, schemaId: 9);
        $call   = new CaseStepCall(target: $anchor, uid: 'anouk');
        $this->assertSame($anchor, $call->target);
        $this->assertSame('anouk', $call->uid);

        $run = new CaseStepRun(items: [['id' => 1]], config: ['status' => 'open'], context: ['runUuid' => 'run-1']);
        $this->assertSame([['id' => 1]], $run->items);
        $this->assertSame(['status' => 'open'], $run->config);
        $this->assertSame(['runUuid' => 'run-1'], $run->context);

        $this->expectException(Error::class);
        $run->items = [];
    }
}
