<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Direct calls of public lib/Service methods no test called by name:
 * RedactionVerdictStore::record (the public form kept as file metadata, no
 * file id or a failing store answers false) and ::read (nothing kept,
 * unreadable kept value as unverifiable, the public form), and
 * FormUploadClaims::record (the claim and its expiry written beside the
 * token), with ::isClaimedBy and ::purgeIfExpired reading it back.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Anonymisation;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\Anonymisation\RedactionIrreversibilityVerifier;
use OCA\OpenRegister\Service\Anonymisation\RedactionVerdictStore;
use OCA\OpenRegister\Service\Form\FormUploadClaim;
use OCA\OpenRegister\Service\Form\FormUploadClaims;
use OCA\OpenRegister\Service\Form\FormUploadStore;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\Files\SimpleFS\ISimpleFile;
use OCP\Files\SimpleFS\ISimpleFolder;
use OCP\FilesMetadata\IFilesMetadataManager;
use OCP\FilesMetadata\Model\IFilesMetadata;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use RuntimeException;

class RedactionVerdictAndUploadClaimsDirectTest extends TestCase
{
    /** @var array<string, string> Metadata kept per key. */
    private array $kept = [];

    private function store(bool $failing = false): RedactionVerdictStore
    {
        $metadata = $this->createMock(IFilesMetadata::class);
        $metadata->method('setString')->willReturnCallback(
            function (string $key, string $value) use ($metadata): IFilesMetadata {
                $this->kept[$key] = $value;
                return $metadata;
            }
        );
        $metadata->method('hasKey')->willReturnCallback(fn (string $key): bool => isset($this->kept[$key]));
        $metadata->method('getString')->willReturnCallback(fn (string $key): string => $this->kept[$key]);

        $manager = $this->createMock(IFilesMetadataManager::class);
        if ($failing === true) {
            $manager->method('getMetadata')->willThrowException(new RuntimeException('no metadata'));
        } else {
            $manager->method('getMetadata')->willReturn($metadata);
        }

        return new RedactionVerdictStore($manager, new NullLogger());
    }

    public function testRecordKeepsThePublicFormAndReadReturnsIt(): void
    {
        $store = $this->store();

        $this->assertNull($store->read(12));
        $this->assertTrue(
            $store->record(
                12,
                [
                    'verdict'        => RedactionIrreversibilityVerifier::LEAKING,
                    'mayBePublished' => true,
                    'outputMode'     => 'pdf',
                    'routesChecked'  => ['text', 'ocr'],
                    'findings'       => [['route' => 'text', 'count' => '2', 'snippet' => 'Jan'], 'kapot'],
                    'internal'       => 'geheim',
                ]
            )
        );

        $this->assertStringNotContainsString('geheim', $this->kept[RedactionVerdictStore::METADATA_KEY]);
        $this->assertStringNotContainsString('Jan', $this->kept[RedactionVerdictStore::METADATA_KEY]);
        $this->assertSame(
            [
                'verdict'        => 'leaking',
                'mayBePublished' => false,
                'outputMode'     => 'pdf',
                'routesChecked'  => ['text', 'ocr'],
                'findings'       => [['route' => 'text', 'count' => 2]],
            ],
            $store->read(12)
        );
        $this->assertSame('leaking', $store->verdictOf(12));
    }

    public function testRecordRefusesNoFileOrAFailingStore(): void
    {
        $this->assertFalse($this->store()->record(0, ['verdict' => 'clean']));
        $this->assertSame([], $this->kept);
        $this->assertFalse($this->store(true)->record(12, ['verdict' => 'clean']));
        $this->assertNull($this->store(true)->verdictOf(12));
    }

    public function testAnUnreadableKeptValueReadsAsUnverifiable(): void
    {
        $this->kept[RedactionVerdictStore::METADATA_KEY] = '{kapot';

        $read = $this->store()->read(12);

        $this->assertSame(RedactionIrreversibilityVerifier::UNVERIFIABLE, $read['verdict']);
        $this->assertFalse($read['mayBePublished']);
    }

    public function testUploadClaimIsRecordedAndReadBack(): void
    {
        $token  = str_repeat('a', 32);
        $files  = [];
        $folder = $this->createMock(ISimpleFolder::class);
        $folder->method('newFile')->willReturnCallback(
            function (string $name, string $content) use (&$files): ISimpleFile {
                $files[$name] = $content;
                return $this->createMock(ISimpleFile::class);
            }
        );
        $folder->method('fileExists')->willReturnCallback(
            static function (string $name) use (&$files): bool {
                return isset($files[$name]);
            }
        );
        $folder->method('getFile')->willReturnCallback(
            function (string $name) use (&$files): ISimpleFile {
                $file = $this->createMock(ISimpleFile::class);
                $file->method('getContent')->willReturn($files[$name]);
                return $file;
            }
        );
        $now  = 1000;
        $time = $this->createMock(ITimeFactory::class);
        $time->method('getTime')->willReturnCallback(static function () use (&$now): int {
            return $now;
        });

        $claims = new FormUploadClaims($time, $folder);
        $claim  = new FormUploadClaim('form-1', 'bijlage', 'draft-1');
        $claims->record($token, $claim);

        $this->assertSame(
            ['formId' => 'form-1', 'property' => 'bijlage', 'draftId' => 'draft-1', 'expiresAt' => 1000 + FormUploadStore::TTL],
            json_decode($files[$token.FormUploadClaims::SUFFIX], true)
        );
        $this->assertTrue($claims->isClaimedBy($token, $claim));
        $this->assertFalse($claims->isClaimedBy($token, new FormUploadClaim('form-1', 'bijlage', 'draft-2')));
        $this->assertFalse($claims->isClaimedBy($token, new FormUploadClaim('form-1', 'bijlage', null)));
        $this->assertFalse($claims->isClaimedBy('NIET-HEX', $claim));

        $now = 1000 + FormUploadStore::TTL;
        $this->assertFalse($claims->isClaimedBy($token, $claim), 'expired');

        $live = $this->createMock(ISimpleFile::class);
        $live->method('getContent')->willReturn(json_encode(['expiresAt' => $now + 1]));
        $live->expects($this->never())->method('delete');
        $this->assertSame(0, $claims->purgeIfExpired($live));

        $stale = $this->createMock(ISimpleFile::class);
        $stale->method('getContent')->willReturn('kapot');
        $stale->expects($this->once())->method('delete');
        $this->assertSame(1, $claims->purgeIfExpired($stale));
    }

    public function testRecordWithoutAFolderWritesNothing(): void
    {
        $claims = new FormUploadClaims($this->createMock(ITimeFactory::class));
        $claim  = new FormUploadClaim('f', 'p', 'd');

        $claims->record(str_repeat('b', 32), $claim);
        $this->assertFalse($claims->isClaimedBy(str_repeat('b', 32), $claim));
    }
}
