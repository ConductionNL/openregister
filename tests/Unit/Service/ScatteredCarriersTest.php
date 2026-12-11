<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Direct tests for carriers no test named under Service/Rbac, ShippedBaseline,
 * Search, Rules, Quality, Party, Notification and Audit: a rule replay asks
 * the bulk job to apply its rule to the schema by slug (by id when it has
 * none), a quality statistics run starts with empty buckets, an upstream
 * decision accepts the shipped value by default, and the rest keep what they
 * are given.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use DateTime;
use OCA\OpenRegister\BulkAction\ApplyRuleActionInterface;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Service\Audit\ReportRemoval;
use OCA\OpenRegister\Service\Audit\SettingChange;
use OCA\OpenRegister\Service\Notification\ClearedMailing;
use OCA\OpenRegister\Service\Notification\ReferenceProperty;
use OCA\OpenRegister\Service\Party\PartyAddressLookup;
use OCA\OpenRegister\Service\Party\PartyDefinition;
use OCA\OpenRegister\Service\Party\PartyQueryRun;
use OCA\OpenRegister\Service\Quality\QualityScoreReading;
use OCA\OpenRegister\Service\Quality\QualityStatisticsRun;
use OCA\OpenRegister\Service\Rbac\DerivedGrantStore;
use OCA\OpenRegister\Service\Rbac\DerivedGrantStoreInterface;
use OCA\OpenRegister\Service\Rbac\MemberOfLookup;
use OCA\OpenRegister\Service\Rbac\PersonMatch;
use OCA\OpenRegister\Service\Rules\RuleDescriptor;
use OCA\OpenRegister\Service\Rules\RuleOrigin;
use OCA\OpenRegister\Service\Rules\RuleReplayRun;
use OCA\OpenRegister\Service\Rules\RuleReplaySelection;
use OCA\OpenRegister\Service\Rules\RuleTrialRun;
use OCA\OpenRegister\Service\Search\SearchDictionaryMappers;
use OCA\OpenRegister\Service\Search\SearchFieldTermsResult;
use OCA\OpenRegister\Service\ShippedBaseline\SchemaUpgrade;
use OCA\OpenRegister\Service\ShippedBaseline\SchemaUpgradeOptions;
use OCA\OpenRegister\Service\ShippedBaseline\SchemaUpgradeRun;
use OCA\OpenRegister\Service\ShippedBaseline\ShippedDefinition;
use OCA\OpenRegister\Service\ShippedBaseline\UpstreamDecision;
use PHPUnit\Framework\TestCase;

class ScatteredCarriersTest extends TestCase
{
    private function rule(): RuleDescriptor
    {
        return new RuleDescriptor(
            origin: new RuleOrigin(kind: 'validation', schemaSlug: 'case', key: 'deadline', source: 'x-rules.deadline'),
            label: 'deadline'
        );
    }

    public function testARuleReplayAppliesItsRuleToTheSchemaBySlug(): void
    {
        $rule   = $this->rule();
        $schema = new Schema();
        $schema->setId(12);
        $schema->setSlug('case');
        $replay = new RuleReplayRun($rule, new RuleReplaySelection($schema, 3, []), 'alice', 'catch-up');

        $call = $replay->actionCall();
        self::assertSame(ApplyRuleActionInterface::ID, $call->actionId);
        self::assertSame(['schema' => 'case', 'ruleId' => $rule->getId()], $call->parameters);
        self::assertSame(['alice', 'catch-up'], [$replay->actorUid, $replay->justification]);
    }

    public function testARuleReplayFallsBackToTheSchemaIdWithoutASlug(): void
    {
        $schema = new Schema();
        $schema->setId(12);
        $replay = new RuleReplayRun($this->rule(), new RuleReplaySelection($schema, null, []), 'alice', null);

        self::assertSame('12', $replay->actionCall()->parameters['schema']);
        self::assertNull($replay->justification);
    }

    public function testARuleTrialKeepsItsPayloadAndOptionalObject(): void
    {
        $rule  = $this->rule();
        $trial = new RuleTrialRun($rule, ['deadline' => '2026-12-31']);
        self::assertSame($rule, $trial->rule);
        self::assertSame(['deadline' => '2026-12-31'], $trial->payload);
        self::assertNull($trial->objectUuid);
        self::assertSame('o-1', (new RuleTrialRun($rule, [], 'o-1'))->objectUuid);
    }

    public function testAQualityStatisticsRunStartsEmpty(): void
    {
        $reading = new QualityScoreReading('score', ['good' => 80, 'fair' => 50]);
        $run     = new QualityStatisticsRun($reading);
        self::assertSame($reading, $run->reading);
        self::assertSame(['good' => 0, 'fair' => 0, 'poor' => 0], $run->buckets);
        self::assertSame([], $run->histogram);
        self::assertSame(0.0, $run->sum);
        self::assertSame(0, $run->total);
        self::assertSame(['score', ['good' => 80, 'fair' => 50]], [$reading->field, $reading->thresholds]);
    }

    public function testAnUpstreamDecisionAcceptsTheShippedValueByDefault(): void
    {
        $decision = new UpstreamDecision('properties.status');
        self::assertSame(['properties.status', 'accept-shipped', ''], [$decision->path, $decision->kind, $decision->via]);

        $kept = new UpstreamDecision('properties.status', 'keep-local', 'admin');
        self::assertSame(['keep-local', 'admin'], [$kept->kind, $kept->via]);

        $upgrade = new SchemaUpgrade(slug: 'zaak', live: [], incoming: new ShippedDefinition(definition: [], app: 'dossiq', appVersion: '1.3.0'));
        $options = new SchemaUpgradeOptions(record: false);
        $run     = new SchemaUpgradeRun($upgrade, $options);
        self::assertSame([$upgrade, $options], [$run->upgrade, $run->options]);
    }

    public function testTheRbacCarriersKeepTheirPartsAndTheStoreHasItsInterface(): void
    {
        $lookup = new MemberOfLookup(['group' => 'behandelaars'], 'alice');
        self::assertSame([['group' => 'behandelaars'], 'alice'], [$lookup->spec, $lookup->userId]);

        $match = new PersonMatch('behandelaar', 'alice');
        self::assertSame(['behandelaar', 'alice'], [$match->field, $match->userId]);

        self::assertContains(DerivedGrantStoreInterface::class, class_implements(DerivedGrantStore::class));
    }

    public function testTheSearchAndPartyCarriersKeepTheirParts(): void
    {
        $registers = $this->createMock(RegisterMapperInterface::class);
        $schemas   = $this->createMock(SchemaMapperInterface::class);
        $mappers   = new SearchDictionaryMappers($registers, $schemas);
        self::assertSame([$registers, $schemas], [$mappers->registers, $mappers->schemas]);

        $terms = new SearchFieldTermsResult(['status' => 'open'], 'vergunning');
        self::assertSame([['status' => 'open'], 'vergunning'], [$terms->filters, $terms->remaining]);

        $definition = new PartyDefinition();
        $address    = new PartyAddressLookup('Dorpsstraat 1', $definition);
        self::assertSame(['Dorpsstraat 1', $definition], [$address->needle, $address->definition]);

        $query = new PartyQueryRun('jansen', [4, 5], 20);
        self::assertSame(['jansen', [4, 5], 20], [$query->term, $query->schemaIds, $query->cap]);
    }

    public function testTheNotificationAndAuditCarriersKeepTheirParts(): void
    {
        $mailing = new ClearedMailing('Besluit', 'Uw aanvraag is toegekend.', ['d-1' => 'sent']);
        self::assertSame(['Besluit', 'Uw aanvraag is toegekend.', ['d-1' => 'sent']], [$mailing->subject, $mailing->body, $mailing->decisions]);

        $reference = new ReferenceProperty('aanvrager', '#/components/schemas/persoon');
        self::assertSame(['aanvrager', '#/components/schemas/persoon'], [$reference->name, $reference->ref]);

        $at      = new DateTime('2026-12-06T10:00:00Z');
        $removal = new ReportRemoval($at, null);
        self::assertSame($at, $removal->at);
        self::assertNull($removal->auditUuid);

        $change = new SettingChange('retention.days', 30, null);
        self::assertSame(['retention.days', 30, null], [$change->path, $change->old, $change->new]);
    }
}
