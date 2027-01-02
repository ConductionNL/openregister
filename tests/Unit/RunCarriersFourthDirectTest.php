<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Direct tests for a fourth set of run, request and value carriers that were
 * only reached through the services building them: each keeps what it is
 * given, the mutable ones start empty and take what a step writes, and the
 * deletion-graph step derives its chain from the node it extends.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use DateTimeImmutable;
use OCA\OpenRegister\Command\MetadataReconcileRun;
use OCA\OpenRegister\Db\MagicMapper\DraftListRequest;
use OCA\OpenRegister\Db\MagicMapper\ReadPosture;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\AlbumLinkRun;
use OCA\OpenRegister\Service\Archival\ReviewAnswer;
use OCA\OpenRegister\Service\Calendar\DateDeclarationRun;
use OCA\OpenRegister\Kernel\Contracts\Core\ConsentEvidenceSource;
use OCA\OpenRegister\Service\Consent\ConsentEvidenceStamp;
use OCA\OpenRegister\Service\Credential\OAuth2Tokens;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetFillRun;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetInstallRequest;
use OCA\OpenRegister\Service\Gdpr\DpiaDetectionRun;
use OCA\OpenRegister\Service\Import\ImportDestination;
use OCA\OpenRegister\Service\Object\ConflictRun;
use OCA\OpenRegister\Service\Object\Correction;
use OCA\OpenRegister\Service\Object\CorrectionTarget;
use OCA\OpenRegister\Service\Object\DeletionGraph\DeletionGraphNode;
use OCA\OpenRegister\Service\Object\DeletionGraph\DeletionGraphStep;
use OCA\OpenRegister\Service\Object\DeletionGraph\DeletionGraphWalk;
use OCA\OpenRegister\Service\Object\ExpiredDraftTally;
use OCA\OpenRegister\Service\Object\SaveAccessRequest;
use OCA\OpenRegister\Kernel\Contracts\Compliance\ProcessingRead;
use OCA\OpenRegister\Service\ProtectedPropertyRead;
use OCA\OpenRegister\Service\Quality\UniqueHintLookup;
use OCA\OpenRegister\Service\ReadCaptureRun;
use OCA\OpenRegister\Service\Relation\DescribeRun;
use OCA\OpenRegister\Service\SchemaCascade;
use OCA\OpenRegister\Service\SchemaTeardownOverride;
use OCA\OpenRegister\Service\TableDeletionRun;
use OCA\OpenRegister\Service\TimeTracker\EntryRowLookup;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Output\BufferedOutput;

class RunCarriersFourthDirectTest extends TestCase
{
    private function objectWithUuid(string $uuid): ObjectEntity
    {
        $object = new ObjectEntity();
        $object->setUuid($uuid);

        return $object;
    }

    public function testADeletionGraphStepExtendsTheChainOfItsNodeWithTheReferencingLink(): void
    {
        $root    = $this->objectWithUuid('uuid-root');
        $walk    = new DeletionGraphWalk();
        $node    = new DeletionGraphNode($root, $walk, ['start → uuid-root (CASCADE)'], 1);
        $child   = $this->objectWithUuid('uuid-child');
        $dep     = ['onDelete' => 'SET_NULL', 'property' => 'parent'];
        $step    = new DeletionGraphStep($node, $dep, $child);

        self::assertSame($node, $step->node);
        self::assertSame($dep, $step->dep);
        self::assertSame($child, $step->referencing);
        self::assertSame(
            ['start → uuid-root (CASCADE)', 'uuid-root → uuid-child (SET_NULL)'],
            $step->chain
        );
        self::assertSame(['start → uuid-root (CASCADE)'], $node->chain, 'the node keeps its own chain');
    }

    public function testADeletionGraphNodeStartsWithAnEmptyChainAtDepthZero(): void
    {
        $root = $this->objectWithUuid('uuid-root');
        $walk = new DeletionGraphWalk();
        $node = new DeletionGraphNode($root, $walk);

        self::assertSame([$root, $walk, [], 0], [$node->object, $node->walk, $node->chain, $node->depth]);
    }

    public function testAProtectedPropertyReadKeepsItsSchemaPropertyAuthorizationAndObject(): void
    {
        $schema = new Schema();
        $read   = new ProtectedPropertyRead($schema, 'bsn', ['read' => ['group' => 'kcc']], ['bsn' => '999993653']);

        self::assertSame($schema, $read->schema);
        self::assertSame('bsn', $read->property);
        self::assertSame(['read' => ['group' => 'kcc']], $read->authorization);
        self::assertSame(['bsn' => '999993653'], $read->object);
    }

    public function testAnExpiredDraftTallyKeepsItsPagesAndStartsWithNothingExpiredOrUnread(): void
    {
        $tally = new ExpiredDraftTally(3);

        self::assertSame([3, [], 0], [$tally->pages, $tally->expired, $tally->unread]);

        $tally->expired[] = 'uuid-1';
        $tally->unread    = 2;
        $tally->pages     = 4;

        self::assertSame([4, ['uuid-1'], 2], [$tally->pages, $tally->expired, $tally->unread]);
    }

    public function testADpiaDetectionKeepsItsThresholdGroupingAndWindowAndStartsWithNoGroups(): void
    {
        $start = new DateTimeImmutable('2026-11-01T00:00:00Z');
        $now   = new DateTimeImmutable('2026-12-01T00:00:00Z');
        $run   = new DpiaDetectionRun(50, ['schema', 'purpose'], $start, $now);

        self::assertSame([50, ['schema', 'purpose'], $start, $now], [$run->threshold, $run->groupBy, $run->windowStart, $run->now]);
        self::assertSame([], $run->groups);

        $run->groups['contact|kcc'] = 51;

        self::assertSame(['contact|kcc' => 51], $run->groups);
    }

    public function testAReadPostureKeepsEachSwitchApart(): void
    {
        $posture = new ReadPosture(true, false, true);

        self::assertSame([true, false, true], [$posture->rbac, $posture->multitenancy, $posture->multitenancyExplicit]);
    }

    public function testADraftListRequestKeepsItsQueryAndMayHaveNoSchemaOrOwner(): void
    {
        $schema  = new Schema();
        $scoped  = new DraftListRequest(['_limit' => 20], $schema, 'lars');
        $open    = new DraftListRequest([], null, null);

        self::assertSame([['_limit' => 20], $schema, 'lars'], [$scoped->query, $scoped->schema, $scoped->owner]);
        self::assertSame([[], null, null], [$open->query, $open->schema, $open->owner]);
    }

    public function testATableDeletionKeepsItsRegisterModeAndTrigger(): void
    {
        $register = new Register();
        $run      = new TableDeletionRun($register, true, 'admin');

        self::assertSame([$register, true, 'admin'], [$run->register, $run->hardDelete, $run->triggeredBy]);
    }

    public function testASchemaCascadeKeepsItsSchemaOverrideAndTables(): void
    {
        $schema   = new Schema();
        $override = new SchemaTeardownOverride(archivalSchema: true);
        $cascade  = new SchemaCascade($schema, $override, ['oc_openregister_table_1_2']);

        self::assertSame($schema, $cascade->schema);
        self::assertSame($override, $cascade->override);
        self::assertSame(['oc_openregister_table_1_2'], $cascade->tables);
        self::assertSame([true, false], [$override->archivalSchema, $override->keptRows]);
    }

    public function testASchemaTeardownOverrideOverridesNothingByDefault(): void
    {
        $override = new SchemaTeardownOverride();

        self::assertSame([false, false], [$override->archivalSchema, $override->keptRows]);
    }

    public function testADescribeRunKeepsItsNamePropertyAndLanguageAndStartsWithNothingMerged(): void
    {
        $run = new DescribeRun('parent', ['type' => 'string'], 'nl');

        self::assertSame(['parent', ['type' => 'string'], 'nl'], [$run->name, $run->property, $run->language]);
        self::assertSame([], $run->merged);

        $run->merged['title'] = 'Ouder';

        self::assertSame(['title' => 'Ouder'], $run->merged);
    }

    public function testAnImportDestinationKeepsItsRegisterAndSchema(): void
    {
        $register    = new Register();
        $schema      = new Schema();
        $destination = new ImportDestination($register, $schema);

        self::assertSame([$register, $schema], [$destination->register, $destination->schema]);
    }

    public function testAnExampleSetInstallRequestKeepsItsPlanAdoptionsPasswordAndDay(): void
    {
        $today   = new DateTimeImmutable('2026-12-07');
        $request = new ExampleSetInstallRequest(['people' => 3], ['lars'], 'secret', $today);

        self::assertSame([['people' => 3], ['lars'], 'secret', $today], [$request->plan, $request->adopt, $request->password, $request->today]);
    }

    public function testAnExampleSetFillKeepsItsContextAndStartsWithNoGaps(): void
    {
        $run = new ExampleSetFillRun(['set' => 'zuiddrecht']);

        self::assertSame([['set' => 'zuiddrecht'], []], [$run->context, $run->gaps]);

        $run->gaps[] = 'deck';

        self::assertSame(['deck'], $run->gaps);
    }

    public function testAUniqueHintLookupKeepsItsPropertyValueAndScope(): void
    {
        $lookup = new UniqueHintLookup('email', 'a@example.org', 3, 'contact');

        self::assertSame(['email', 'a@example.org', 3, 'contact'], [$lookup->property, $lookup->value, $lookup->register, $lookup->schema]);
    }

    public function testOAuth2TokensKeepTheirTokensTypeAndExpiryAndMayLackARefreshTokenAndExpiry(): void
    {
        $expires = new DateTimeImmutable('2026-12-07T12:00:00Z');
        $full    = new OAuth2Tokens('access', 'refresh', 'Bearer', $expires);
        $bare    = new OAuth2Tokens('access', null, 'Bearer', null);

        self::assertSame(['access', 'refresh', 'Bearer', $expires], [$full->accessToken, $full->refreshToken, $full->tokenType, $full->expiresAt]);
        self::assertSame([null, null], [$bare->refreshToken, $bare->expiresAt]);
    }

    public function testAnEntryRowLookupKeepsItsTableUuidAndUser(): void
    {
        $lookup = new EntryRowLookup('oc_openregister_table_4_9', 'uuid-1', 'lars');

        self::assertSame(['oc_openregister_table_4_9', 'uuid-1', 'lars'], [$lookup->table, $lookup->uuid, $lookup->uid]);
    }

    public function testAReadCaptureKeepsItsReadAnchorObjectsAndConfig(): void
    {
        $read   = new ProcessingRead(channel: 'api', actor: 'lars');
        $anchor = $this->objectWithUuid('uuid-anchor');
        $run    = new ReadCaptureRun($read, $anchor, [$anchor], ['purpose' => 'kcc']);

        self::assertSame([$read, $anchor, [$anchor], ['purpose' => 'kcc']], [$run->read, $run->anchor, $run->objects, $run->config]);
        self::assertSame(['read', 'api', 'lars', []], [$read->action, $read->channel, $read->actor, $read->query]);
    }

    public function testAProcessingReadIsAPlainReadWithNoChannelActorOrQueryByDefault(): void
    {
        $read = new ProcessingRead();

        self::assertSame(['read', null, null, []], [$read->action, $read->channel, $read->actor, $read->query]);
    }

    public function testADateDeclarationKeepsItsPropertyKindAndConfig(): void
    {
        $run = new DateDeclarationRun('deadline', 'due', ['calendar' => 'zaken']);

        self::assertSame(['deadline', 'due', ['calendar' => 'zaken']], [$run->property, $run->kind, $run->config]);
    }

    public function testAReviewAnswerKeepsItsAnswerReasonAndOptionalDateAndTransfer(): void
    {
        $extend   = new ReviewAnswer('extend', 'still in use', '2030-01-01', null);
        $transfer = new ReviewAnswer('transfer', 'permanent value', null, 'edepot-12');

        self::assertSame(['extend', 'still in use', '2030-01-01', null], [$extend->answer, $extend->reason, $extend->newDate, $extend->transferRef]);
        self::assertSame([null, 'edepot-12'], [$transfer->newDate, $transfer->transferRef]);
    }

    public function testAMetadataReconcileKeepsItsOutputAndModeAndStartsWithZeroCounts(): void
    {
        $output = new BufferedOutput();
        $run    = new MetadataReconcileRun($output, false);

        self::assertSame([$output, false], [$run->output, $run->apply]);
        self::assertSame(['tables' => 0, 'columns' => 0, 'repaired' => 0, 'failed' => 0], $run->counts);

        $run->counts['repaired']++;

        self::assertSame(1, $run->counts['repaired']);
    }

    public function testASaveAccessRequestKeepsItsUuidSwitchesAndIncomingObject(): void
    {
        $incoming = $this->objectWithUuid('uuid-1');
        $update   = new SaveAccessRequest('uuid-1', true, $incoming, false);
        $create   = new SaveAccessRequest(null, false, $incoming, true);

        self::assertSame(['uuid-1', true, $incoming, false], [$update->uuid, $update->rbac, $update->incoming, $update->multitenancy]);
        self::assertSame([null, false, true], [$create->uuid, $create->rbac, $create->multitenancy]);
    }

    public function testAConsentEvidenceStampKeepsItsPurposeAndSource(): void
    {
        $source = new ConsentEvidenceSource('lars', '192.0.2.1', 'Firefox');
        $stamp  = new ConsentEvidenceStamp('newsletter', $source);

        self::assertSame(['newsletter', $source], [$stamp->purpose, $stamp->source]);
        self::assertSame(['lars', '192.0.2.1', 'Firefox'], [$source->actingIdentity, $source->ipAddress, $source->userAgent]);
    }

    public function testAnAlbumLinkKeepsItsUserAndAlbumAndStartsWithNoInfo(): void
    {
        $run = new AlbumLinkRun('lars', 7);

        self::assertSame(['lars', 7, null], [$run->uid, $run->albumId, $run->info]);

        $run->info = ['title' => 'Bouwplaats'];

        self::assertSame(['title' => 'Bouwplaats'], $run->info);
    }

    public function testACorrectionKeepsItsTargetReasonAndValues(): void
    {
        $target     = new CorrectionTarget('crm', 'contact', 'uuid-1');
        $correction = new Correction($target, 'typo in name', ['name' => 'Jansen']);

        self::assertSame([$target, 'typo in name', ['name' => 'Jansen']], [$correction->target, $correction->reason, $correction->values]);
        self::assertSame(['crm', 'contact', 'uuid-1'], [$target->register, $target->schema, $target->id]);
    }

    public function testAConflictRunKeepsItsSchemaAndTheThreeVersions(): void
    {
        $schema = new Schema();
        $run    = new ConflictRun($schema, ['name' => 'A'], ['name' => 'B'], ['name']);

        self::assertSame([$schema, ['name' => 'A'], ['name' => 'B'], ['name']], [$run->schema, $run->current, $run->sent, $run->changedByOthers]);
    }
}//end class
