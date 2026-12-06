<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Direct calls of PublishedDigestService::digestOf and ::sealOf, which no
 * test called by name: the digest is the streamed sha256 and byte count of the
 * file's content; a file that cannot be opened refuses publication with the
 * reason; the seal of a record is the trail's.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\File;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use Exception;
use OCA\OpenRegister\Db\FileDigest;
use OCA\OpenRegister\Db\FileDigestMapper;
use OCA\OpenRegister\Service\File\PublishedDigestService;
use OCA\OpenRegister\Service\File\PublishedDigestTrail;
use OCP\Files\File;
use OCP\IDBConnection;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use RuntimeException;

class PublishedDigestServiceDirectTest extends TestCase
{
    private function service(?PublishedDigestTrail $trail=null): PublishedDigestService
    {
        return new PublishedDigestService(
            $this->createStub(FileDigestMapper::class),
            $trail ?? $this->createStub(PublishedDigestTrail::class),
            $this->createStub(IDBConnection::class),
            new NullLogger()
        );
    }

    private function fileWith(mixed $handle): File
    {
        $file = $this->createStub(File::class);
        $file->method('fopen')->willReturn($handle);
        return $file;
    }

    public function testDigestOfStreamsTheContent(): void
    {
        $content = str_repeat('besluit ', 20000);
        $handle  = fopen('php://memory', 'r+');
        fwrite($handle, $content);
        rewind($handle);

        $this->assertSame(['sha256' => hash('sha256', $content), 'size' => strlen($content)], $this->service()->digestOf($this->fileWith($handle)));
        $this->assertFalse(is_resource($handle), 'the handle is closed after reading');
    }

    public function testDigestOfAnEmptyFile(): void
    {
        $handle = fopen('php://memory', 'r+');

        $this->assertSame(['sha256' => hash('sha256', ''), 'size' => 0], $this->service()->digestOf($this->fileWith($handle)));
    }

    public function testUnreadableFilesAreRefused(): void
    {
        $this->expectException(Exception::class);
        $this->expectExceptionMessage('its digest could not be computed: the file cannot be opened for reading');
        $this->service()->digestOf($this->fileWith(false));
    }

    public function testAThrowingOpenIsRefusedWithItsReason(): void
    {
        $file = $this->createStub(File::class);
        $file->method('fopen')->willThrowException(new RuntimeException('locked'));

        $this->expectExceptionMessage('its digest could not be computed: locked');
        $this->service()->digestOf($file);
    }

    public function testSealOfIsTheTrails(): void
    {
        $record = new FileDigest();
        $trail  = $this->createMock(PublishedDigestTrail::class);
        $trail->expects($this->once())->method('sealOf')->with($this->identicalTo($record))->willReturn(['sealed' => true]);

        $this->assertSame(['sealed' => true], $this->service($trail)->sealOf($record));
    }
}
