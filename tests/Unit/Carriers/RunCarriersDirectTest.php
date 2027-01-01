<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Direct construction of eight run carriers that tests only reached through
 * their callers (cache/or-indirect-only-remaining-2026-12-06T1040): the ones
 * with a working list (TransferAttemptRun, FormUploadPurgeRun, RowMappingRun)
 * start it empty and keep it writable while their inputs stay read-only;
 * OAuth2Issuance keeps its raw token answer out of stack traces
 * (#[SensitiveParameter]); the rest hand back what they were given.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Carriers;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use DateTimeImmutable;
use Error;
use OCA\OpenRegister\BackgroundJob\TransferAttemptRun;
use OCA\OpenRegister\Command\MigrateStorageRun;
use OCA\OpenRegister\Db\ExportProfile;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\Credential\OAuth2Issuance;
use OCA\OpenRegister\Service\Export\ProfileExportRun;
use OCA\OpenRegister\Service\Form\FormUploadPurgeRun;
use OCA\OpenRegister\Service\MigrationPack\RowMappingRun;
use OCA\OpenRegister\Service\Object\ObjectStateTransition;
use OCA\OpenRegister\Service\Search\TokenizeRun;
use OCP\Files\SimpleFS\ISimpleFolder;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;
use SensitiveParameter;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

class RunCarriersDirectTest extends TestCase
{
    public function testTransferAttemptRunStartsWithAnEmptyWritableList(): void
    {
        $run = new TransferAttemptRun('list-7', 3);
        $this->assertSame('list-7', $run->transferListId);
        $this->assertSame(3, $run->attempt);
        $this->assertSame([], $run->list);

        $run->list = ['state' => 'sent'];
        $this->assertSame(['state' => 'sent'], $run->list);

        $this->expectException(Error::class);
        $run->attempt = 4;
    }

    public function testFormUploadPurgeRunCollectsWhatIsGone(): void
    {
        $folder = $this->createMock(ISimpleFolder::class);
        $run    = new FormUploadPurgeRun($folder, 1796650000);

        $this->assertSame($folder, $run->folder);
        $this->assertSame(1796650000, $run->now);
        $this->assertSame([], $run->gone);

        $run->gone[] = 'upload-1';
        $this->assertSame(['upload-1'], $run->gone);
    }

    public function testRowMappingRunStartsWithEmptyDataAndErrors(): void
    {
        $run = new RowMappingRun(['naam' => 'Fenna'], 12);
        $this->assertSame(['naam' => 'Fenna'], $run->sourceRow);
        $this->assertSame(12, $run->rowNumber);
        $this->assertSame(['data' => [], 'errors' => []], $run->mapped);

        $run->mapped['errors'][] = 'row 12: missing id';
        $this->assertSame(['row 12: missing id'], $run->mapped['errors']);

        $this->expectException(Error::class);
        $run->rowNumber = 13;
    }

    public function testOAuth2IssuanceKeepsTheRawAnswerOutOfTraces(): void
    {
        $at       = new DateTimeImmutable('2026-12-07T12:00:00Z');
        $issuance = new OAuth2Issuance(['read'], ['sub' => 'svc'], ['access_token' => 'secret'], $at);

        $this->assertSame(['read'], $issuance->scopes);
        $this->assertSame(['sub' => 'svc'], $issuance->account);
        $this->assertSame(['access_token' => 'secret'], $issuance->raw);
        $this->assertSame($at, $issuance->obtainedAt);

        $sensitive = [];
        foreach ((new ReflectionMethod(OAuth2Issuance::class, '__construct'))->getParameters() as $parameter) {
            if ($parameter->getAttributes(SensitiveParameter::class) !== []) {
                $sensitive[] = $parameter->getName();
            }
        }

        $this->assertSame(['raw'], $sensitive);
    }

    public function testObjectStateTransitionHasNoReasonByDefault(): void
    {
        $before     = new ObjectEntity();
        $transition = new ObjectStateTransition('lock', $before);

        $this->assertSame('lock', $transition->action);
        $this->assertSame($before, $transition->before);
        $this->assertNull($transition->reason);
        $this->assertSame('review', (new ObjectStateTransition('unlock', $before, 'review'))->reason);
    }

    public function testTokenizeRunProfileExportRunAndMigrateStorageRunHandBackTheirInputs(): void
    {
        $tokenize = new TokenizeRun('vergunning', 3);
        $this->assertSame('vergunning', $tokenize->term);
        $this->assertSame(3, $tokenize->length);

        $profile = new ExportProfile();
        $export  = new ProfileExportRun($profile, 'admin');
        $this->assertSame($profile, $export->profile);
        $this->assertSame('admin', $export->actorUid);

        $input   = $this->createMock(InputInterface::class);
        $output  = $this->createMock(OutputInterface::class);
        $migrate = new MigrateStorageRun($input, $output);
        $this->assertSame($input, $migrate->input);
        $this->assertSame($output, $migrate->output);
    }
}
