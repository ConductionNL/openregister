<?php

/**
 * The Files component binds its interfaces to their classes.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Files
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Files;

use OCA\OpenRegister\Files\Db\EntityRelationMapperInterface;
use OCA\OpenRegister\Files\Db\RegisterFolderRecorder;
use OCA\OpenRegister\Files\Service\File\CallerFileAccess;
use OCA\OpenRegister\Files\Service\File\ManagedFiles;
use OCA\OpenRegister\Files\Service\File\Pdf\Fallback\NcOfficeConverterInterface;
use OCA\OpenRegister\Files\Service\File\RegisterFolderProvisionerInterface;
use OCA\OpenRegister\Files\Service\FileSettingRules;
use OCA\OpenRegister\Kernel\Contracts\Files\CallerFileRightsInterface;
use OCA\OpenRegister\Kernel\Contracts\Files\EntityMentionDecisionsInterface;
use OCA\OpenRegister\Kernel\Contracts\Files\FileSettingRulesInterface;
use OCA\OpenRegister\Kernel\Contracts\Files\ManagedFilesInterface;
use OCA\OpenRegister\Kernel\Contracts\Files\OfficeDocumentConversionInterface;
use OCA\OpenRegister\Kernel\Contracts\Files\RegisterFolderProvisioningInterface;
use OCA\OpenRegister\Files\FilesRegistrar;
use OCA\OpenRegister\Files\Service\NoteService;
use OCA\OpenRegister\Files\Service\File\ObjectFileAccess;
use OCA\OpenRegister\Files\Service\File\ObjectFileAccessInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectFileRightsInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\FileTagCatalogueInterface;
use OCA\OpenRegister\Service\FileServiceInterface;
use OCA\OpenRegister\Service\FilesServiceBindings;
use OCA\OpenRegister\Files\Service\File\FileOwnershipHandler;
use OCA\OpenRegister\Files\Service\File\FileOwnershipHandlerInterface;
use OCA\OpenRegister\Files\Service\File\FileRestrictionGuard;
use OCA\OpenRegister\Files\Service\File\FileRestrictionGuardInterface;
use OCA\OpenRegister\Files\Service\File\PreviewSize;
use OCA\OpenRegister\Files\Service\File\ShareUrlBuilder;
use OCA\OpenRegister\Files\Service\File\ShareUrlBuilderInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\FileAccountInterface;
use OCA\OpenRegister\Kernel\Contracts\Files\ImageBurnerInterface;
use OCA\OpenRegister\Service\FileWriterInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\StoredFileWriterInterface;
use OCA\OpenRegister\Kernel\Contracts\Files\ObjectFilesArchiveInterface;
use OCA\OpenRegister\Service\File\ObjectFilesArchive;
use OCA\OpenRegister\Kernel\Contracts\Core\FileReadRestrictionInterface;
use OCA\OpenRegister\Kernel\Contracts\Files\PreviewDimensionsInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\RegisterFolderRecordsInterface;
use OCA\OpenRegister\Kernel\Contracts\Files\ShareLinkUrlInterface;
use OCA\OpenRegister\Tests\Unit\AppHost\RecordingRegistrationContext;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use OCA\OpenRegister\Kernel\Contracts\PdfPageImagesInterface;
use OCA\OpenRegister\Service\File\PdfImageBurner;
use OCA\OpenRegister\Service\File\ImageBurner;
use OCA\OpenRegister\Files\Service\NoteVersionService;
use OCA\OpenRegister\Kernel\Contracts\AudienceGroupCheckInterface;
use OCA\OpenRegister\Kernel\Contracts\EntryClosureCheckInterface;
use OCA\OpenRegister\Kernel\Contracts\Notifications\ObjectTimelineInterface;
use Psr\Container\ContainerInterface;
use OCA\OpenRegister\Kernel\Contracts\FileOwnerLookupInterface;
use OCA\OpenRegister\Files\Db\FileMapper;
use OCA\OpenRegister\Files\Db\FileMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\TextEntityDetectorInterface;
use OCA\OpenRegister\Files\Service\TextExtraction\EntityRecognitionHandler;

#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Kernel\Compat\DirectServiceAliases::class)]
#[CoversClass(\OCA\OpenRegister\Files\FilesRegistrar::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\NoteService::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\NoteAccounts::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\NoteLockService::class)]
#[UsesClass(\OCA\OpenRegister\Service\FilesServiceBindings::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\NoteTimeline::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\FilesMapperRegistrar::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Files\Service\NoteCommentView::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Files\Service\NoteMetadata::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Files\Service\NotePoster::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Files\Service\NoteReplies::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Files\Service\NoteServiceFactory::class)]
class FilesRegistrarTest extends TestCase
{
    public function testEveryInterfaceIsBoundToItsImplementation(): void
    {
        $context = new RecordingRegistrationContext();
        FilesRegistrar::register(context: $context);

        $expected = [];
        foreach (FilesRegistrar::bindings() as $contract => $service) {
            $this->assertTrue(is_subclass_of($service, $contract), $service.' implements '.$contract);
            $expected[] = ['alias' => $contract, 'target' => $service];
        }

        $this->assertCount(61, $expected);
        $this->assertSame(\OCA\OpenRegister\Files\Service\TextExtractionService::class, FilesRegistrar::bindings()[\OCA\OpenRegister\Files\Service\TextExtractionRunsInterface::class]);
        $this->assertSame(\OCA\OpenRegister\Files\Service\TextExtraction\ObjectTextReextractor::class, FilesRegistrar::bindings()[\OCA\OpenRegister\Kernel\Contracts\ObjectTextReextractorInterface::class]);
        $this->assertSame(ObjectFileAccess::class, FilesRegistrar::bindings()[ObjectFileRightsInterface::class]);
        $this->assertSame(ObjectFileAccess::class, FilesRegistrar::bindings()[ObjectFileAccessInterface::class]);
        // The image burners count to Files, so Files binds the Kernel page-images port (X94).
        $this->assertSame(PdfImageBurner::class, FilesRegistrar::bindings()[PdfPageImagesInterface::class]);
        $this->assertSame(ImageBurner::class, FilesRegistrar::bindings()[ImageBurnerInterface::class]);

        // FileService's own contracts follow, from the Files map next to the service.
        foreach (FilesServiceBindings::BINDINGS as $contract => $service) {
            $this->assertTrue(is_subclass_of($service, $contract), $service.' implements '.$contract);
            $expected[] = ['alias' => $contract, 'target' => $service];
        }

        // Then the Files mappers, which FilesRegistrar wires through FilesMapperRegistrar.
        foreach (\OCA\OpenRegister\Db\FilesMapperRegistrar::BINDINGS as $contract => $service) {
            $this->assertTrue(is_subclass_of($service, $contract), $service.' implements '.$contract);
            $expected[] = ['alias' => $contract, 'target' => $service];
        }

        $this->assertSame($expected, $context->aliases);
    }//end testEveryInterfaceIsBoundToItsImplementation()

    /**
     * The tags API's tag catalogue port resolves to the file service contract, which extends it.
     *
     * @return void
     */
    public function testTheTagCatalogueIsAnsweredByTheFileService(): void
    {
        $context = new RecordingRegistrationContext();
        FilesRegistrar::register(context: $context);

        $this->assertContains(['alias' => FileTagCatalogueInterface::class, 'target' => FileServiceInterface::class], $context->aliases);
        $this->assertTrue(is_subclass_of(FileServiceInterface::class, FileTagCatalogueInterface::class));
    }//end testTheTagCatalogueIsAnsweredByTheFileService()

    /**
     * The Core stored-file writer port resolves to the file service contract, the same shared file service the
     * Files-area FileWriterInterface resolves to.
     *
     * @return void
     */
    public function testTheStoredFileWriterIsAnsweredByTheFileService(): void
    {
        $context = new RecordingRegistrationContext();
        FilesRegistrar::register(context: $context);

        $this->assertContains(['alias' => StoredFileWriterInterface::class, 'target' => FileServiceInterface::class], $context->aliases);
        $this->assertTrue(is_subclass_of(FileServiceInterface::class, StoredFileWriterInterface::class));
        $this->assertTrue(is_subclass_of(FileServiceInterface::class, FileWriterInterface::class));
    }//end testTheStoredFileWriterIsAnsweredByTheFileService()

    public function testTheCorePortsTheFileHandlersAskAreAnsweredHere(): void
    {
        $this->assertSame(FileRestrictionGuard::class, FilesRegistrar::bindings()[FileReadRestrictionInterface::class]);
        $this->assertSame(ShareUrlBuilder::class, FilesRegistrar::bindings()[ShareLinkUrlInterface::class]);
        $this->assertSame(RegisterFolderRecorder::class, FilesRegistrar::bindings()[RegisterFolderRecordsInterface::class]);
        $this->assertSame(FileOwnershipHandler::class, FilesRegistrar::bindings()[FileAccountInterface::class]);
        $this->assertSame(ObjectFilesArchive::class, FilesRegistrar::bindings()[ObjectFilesArchiveInterface::class]);
        $this->assertSame(\OCA\OpenRegister\Service\Anonymisation\RedactionVerdictStore::class, FilesRegistrar::bindings()[\OCA\OpenRegister\Kernel\Contracts\RedactionVerdictReaderInterface::class]);
        $this->assertSame(\OCA\OpenRegister\Files\Service\TextExtraction\FileTextReader::class, FilesRegistrar::bindings()[\OCA\OpenRegister\Contract\FileTextReaderInterface::class]);
        $this->assertSame(\OCA\OpenRegister\Service\Object\CopyFiles::class, FilesRegistrar::bindings()[\OCA\OpenRegister\Kernel\Contracts\ObjectFileCopierInterface::class]);
        $this->assertTrue(is_subclass_of(FileOwnershipHandlerInterface::class, FileAccountInterface::class));
        $this->assertSame(FileMapper::class, FilesRegistrar::bindings()[FileOwnerLookupInterface::class]);
        $this->assertTrue(is_subclass_of(FileMapperInterface::class, FileOwnerLookupInterface::class));
        $this->assertSame(EntityRecognitionHandler::class, FilesRegistrar::bindings()[TextEntityDetectorInterface::class]);
        $this->assertSame(\OCA\OpenRegister\Service\File\UploadMalwareCheck::class, FilesRegistrar::bindings()[\OCA\OpenRegister\Kernel\Contracts\UploadMalwareCheckInterface::class]);
        $this->assertTrue(is_subclass_of(FileRestrictionGuardInterface::class, FileReadRestrictionInterface::class));
        $this->assertTrue(is_subclass_of(ShareUrlBuilderInterface::class, ShareLinkUrlInterface::class));
        $this->assertTrue(is_subclass_of(PreviewSize::class, PreviewDimensionsInterface::class));
    }//end testTheCorePortsTheFileHandlersAskAreAnsweredHere()

    /**
     * Each Files-owned port is answered by the Files class or interface that already does the work.
     *
     * @return void
     */
    public function testTheFilesPortsAreAnsweredByTheirFilesImplementations(): void
    {
        $this->assertSame(EntityRelationMapperInterface::class, FilesRegistrar::bindings()[EntityMentionDecisionsInterface::class]);
        $this->assertSame(CallerFileAccess::class, FilesRegistrar::bindings()[CallerFileRightsInterface::class]);
        $this->assertSame(ManagedFiles::class, FilesRegistrar::bindings()[ManagedFilesInterface::class]);
        $this->assertSame(FileSettingRules::class, FilesRegistrar::bindings()[FileSettingRulesInterface::class]);
        $this->assertSame(FilesRegistrar::bindings()[RegisterFolderProvisionerInterface::class], FilesRegistrar::bindings()[RegisterFolderProvisioningInterface::class]);
        $this->assertSame(FilesRegistrar::bindings()[NcOfficeConverterInterface::class], FilesRegistrar::bindings()[OfficeDocumentConversionInterface::class]);
        $this->assertTrue(is_subclass_of(EntityRelationMapperInterface::class, EntityMentionDecisionsInterface::class));
        $this->assertTrue(is_subclass_of(RegisterFolderProvisionerInterface::class, RegisterFolderProvisioningInterface::class));
        $this->assertTrue(is_subclass_of(NcOfficeConverterInterface::class, OfficeDocumentConversionInterface::class));
        $this->assertTrue(is_subclass_of(CallerFileAccess::class, CallerFileRightsInterface::class));
    }//end testTheFilesPortsAreAnsweredByTheirFilesImplementations()

    public function testNoteServiceHasAFactory(): void
    {
        $context = new RecordingRegistrationContext();
        FilesRegistrar::register(context: $context);

        $this->assertContains(NoteService::class, $context->services);
    }//end testNoteServiceHasAFactory()

    /**
     * The NoteService factory builds the service from the container's comments, accounts, timeline and version services.
     *
     * @return void
     */
    public function testTheNoteServiceFactoryBuildsItFromTheContainer(): void
    {
        $context = new RecordingRegistrationContext();
        FilesRegistrar::register(context: $context);

        $wanted = [];
        foreach ([
            'OCP\\Comments\\ICommentsManager',
            'OCP\\IUserSession',
            'OCP\\IUserManager',
            ObjectTimelineInterface::class,
            NoteVersionService::class,
            'OCP\\EventDispatcher\\IEventDispatcher',
            EntryClosureCheckInterface::class,
            AudienceGroupCheckInterface::class,
        ] as $id) {
            $wanted[$id] = $this->createMock(type: $id);
        }

        $asked = [];
        $container = $this->createMock(type: ContainerInterface::class);
        $container->method('get')->willReturnCallback(
            static function (string $id) use ($wanted, &$asked): object {
                $asked[] = $id;
                return $wanted[$id];
            }
        );

        $service = ($context->factories[NoteService::class])($container);

        $this->assertInstanceOf(expected: NoteService::class, actual: $service);
        $this->assertEqualsCanonicalizing(expected: array_keys($wanted), actual: $asked);
    }//end testTheNoteServiceFactoryBuildsItFromTheContainer()
}//end class
