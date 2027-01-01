<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Direct calls of public lib/Service methods no test called by name:
 * ArchiveMemberReader::each on real zip files (only listed members visited,
 * a listed nested zip opened and its listed members visited under its
 * path, an unreadable archive visits nothing), DeleteRowRules
 * ::assertDeletable (a transferred record reads as gone, an append-only
 * schema refuses, otherwise the delete permission is asked for the row's
 * owner) and ObjectFileCarrier::filesOf (folders left out).
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\File;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterSchema;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Exception\AppendOnlyException;
use OCA\OpenRegister\Service\File\ArchiveMemberReader;
use OCA\OpenRegister\Service\File\ObjectFileCarrier;
use OCA\OpenRegister\Service\Object\DeletableRow;
use OCA\OpenRegister\Service\Object\DeleteCaller;
use OCA\OpenRegister\Service\Object\DeleteRowRules;
use OCA\OpenRegister\Service\Object\PermissionCheckOptions;
use OCA\OpenRegister\Service\Object\PermissionHandlerInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectFilesInterface;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\ITempManager;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use ZipArchive;

class ArchiveMembersAndDeleteRulesDirectTest extends TestCase
{
    /** @var list<string> Scratch files to remove. */
    private array $scratch = [];

    protected function tearDown(): void
    {
        foreach ($this->scratch as $file) {
            @unlink($file);
        }
    }

    private function tempFile(): string
    {
        $file            = tempnam(sys_get_temp_dir(), 'or-zip');
        $this->scratch[] = $file;
        return $file;
    }

    private function zip(array $members): string
    {
        $path = $this->tempFile();
        $zip  = new ZipArchive();
        $zip->open($path, ZipArchive::OVERWRITE);
        foreach ($members as $name => $content) {
            $zip->addFromString($name, $content);
        }
        $zip->close();
        return (string) file_get_contents($path);
    }

    public function testEachVisitsListedMembersAndListedNestedArchives(): void
    {
        $outer = $this->tempFile();
        file_put_contents(
            $outer,
            $this->zip(
                [
                    'besluit.pdf'   => 'PDF',
                    'geheim.txt'    => 'niet gelijst',
                    'bijlagen.zip'  => $this->zip(['a.txt' => 'A', 'b.txt' => 'B']),
                    'overslaan.zip' => $this->zip(['c.txt' => 'C']),
                ]
            )
        );
        $temp = $this->createMock(ITempManager::class);
        $temp->method('getTemporaryFile')->willReturnCallback(fn (): string => $this->tempFile());

        $seen  = [];
        $count = (new ArchiveMemberReader($temp))->each(
            $outer,
            [
                'besluit.pdf'          => 'application/pdf',
                'bijlagen.zip'         => 'application/zip',
                'bijlagen.zip/a.txt'   => 'text/plain',
                'overslaan.zip'        => 'application/octet-stream',
                'overslaan.zip/c.txt'  => 'text/plain',
            ],
            static function (string $path, string $bytes) use (&$seen): void {
                $seen[$path] = $bytes;
            }
        );

        $this->assertSame(4, $count);
        $this->assertSame(['besluit.pdf', 'bijlagen.zip', 'bijlagen.zip/a.txt', 'overslaan.zip'], array_keys($seen));
        $this->assertSame('A', $seen['bijlagen.zip/a.txt']);
    }

    public function testAnUnreadableArchiveVisitsNothing(): void
    {
        $path = $this->tempFile();
        file_put_contents($path, 'geen zip');

        $reader = new ArchiveMemberReader($this->createMock(ITempManager::class));
        $this->assertSame(0, $reader->each($path, ['x' => 'text/plain'], static fn () => null));
    }

    private function table(bool $appendOnly): RegisterSchema
    {
        $schema = new Schema();
        $schema->setSlug('besluit');
        $schema->setAppendOnly($appendOnly);
        return new RegisterSchema(new Register(), $schema);
    }

    private function row(string $archiefstatus): ObjectEntity
    {
        $row = new ObjectEntity();
        $row->setOwner('anna');
        $row->setRetention(['archiefstatus' => $archiefstatus]);
        return $row;
    }

    public function testATransferredRecordReadsAsGone(): void
    {
        $permissions = $this->createMock(PermissionHandlerInterface::class);
        $permissions->expects($this->never())->method('checkPermission');
        $rules = new DeleteRowRules($permissions, $this->createMock(ContainerInterface::class));

        $this->expectException(DoesNotExistException::class);
        $this->expectExceptionMessage('OBJECT_TRANSFERRED');
        $rules->assertDeletable(new DeletableRow($this->row('overgebracht'), $this->table(false)), new DeleteCaller('anna', false, false));
    }

    /**
     * @spec openspec/specs/flow-object-write-node/spec.md#requirement-deletion-is-offered-and-guarded-req-own-012
     */
    public function testAnAppendOnlySchemaRefusesTheDelete(): void
    {
        $permissions = $this->createMock(PermissionHandlerInterface::class);
        $permissions->expects($this->never())->method('checkPermission');
        $rules = new DeleteRowRules($permissions, $this->createMock(ContainerInterface::class));

        $this->expectException(AppendOnlyException::class);
        $rules->assertDeletable(new DeletableRow($this->row('nog_te_archiveren'), $this->table(true)), new DeleteCaller('anna', false, false));
    }

    public function testOtherwiseTheDeletePermissionIsAsked(): void
    {
        $row         = $this->row('');
        $table       = $this->table(false);
        $permissions = $this->createMock(PermissionHandlerInterface::class);
        $permissions->expects($this->once())->method('checkPermission')->willReturnCallback(
            function (Schema $schema, string $action, PermissionCheckOptions $options, bool $_rbac) use ($table, $row): void {
                $this->assertSame(
                    [$table->schema, 'delete', 'piet', 'anna', $row, false],
                    [$schema, $action, $options->userId, $options->objectOwner, $options->object, $_rbac]
                );
            }
        );

        (new DeleteRowRules($permissions, $this->createMock(ContainerInterface::class)))
            ->assertDeletable(new DeletableRow($row, $table), new DeleteCaller('piet', false, false));
    }

    public function testFilesOfLeavesFoldersOut(): void
    {
        $file  = $this->createMock(File::class);
        $files = $this->createMock(ObjectFilesInterface::class);
        $files->method('getFiles')->with('obj-1')->willReturn([$file, $this->createMock(Folder::class)]);

        $this->assertSame([$file], (new ObjectFileCarrier($files))->filesOf('obj-1'));
    }
}
