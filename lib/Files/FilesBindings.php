<?php

/**
 * FilesBindings: the map of the Files component's interfaces.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Files
 * @package  OCA\OpenRegister\Files
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Files;

use OCA\OpenRegister\Contract\FileTextReaderInterface;
use OCA\OpenRegister\Files\Db\ChunkIndexOverviewInterface;
use OCA\OpenRegister\Files\Db\ChunkMapper;
use OCA\OpenRegister\Files\Db\ChunkSourceReaderInterface;
use OCA\OpenRegister\Files\Db\ChunkStoreInterface;
use OCA\OpenRegister\Files\Db\EntityRelationMapperInterface;
use OCA\OpenRegister\Files\Db\FileMapper;
use OCA\OpenRegister\Files\Db\FileMapperInterface;
use OCA\OpenRegister\Files\Db\RegisterFolderRecorder;
use OCA\OpenRegister\Files\Service\FileSettingRules;
use OCA\OpenRegister\Files\Service\File\CallerFileAccess;
use OCA\OpenRegister\Files\Service\File\DocumentProcessingHandler;
use OCA\OpenRegister\Files\Service\File\FileAuditHandler;
use OCA\OpenRegister\Files\Service\File\FileAuditHandlerInterface;
use OCA\OpenRegister\Files\Service\File\FileOwnershipHandler;
use OCA\OpenRegister\Files\Service\File\FileOwnershipHandlerInterface;
use OCA\OpenRegister\Files\Service\File\FileReadScope;
use OCA\OpenRegister\Files\Service\File\FileRestrictionGuard;
use OCA\OpenRegister\Files\Service\File\FileRestrictionGuardInterface;
use OCA\OpenRegister\Files\Service\File\FileScopeReader;
use OCA\OpenRegister\Files\Service\File\FileSharingHandler;
use OCA\OpenRegister\Files\Service\File\FileSharingHandlerInterface;
use OCA\OpenRegister\Files\Service\File\ManagedFiles;
use OCA\OpenRegister\Files\Service\File\ObjectFileAccess;
use OCA\OpenRegister\Files\Service\File\ObjectFileWriter;
use OCA\OpenRegister\Files\Service\File\Office\ConversionManagerConverter;
use OCA\OpenRegister\Files\Service\File\Pdf\Fallback\NcOfficeConverterInterface;
use OCA\OpenRegister\Files\Service\File\RegisterFolderProvisioner;
use OCA\OpenRegister\Files\Service\File\RegisterFolderProvisionerInterface;
use OCA\OpenRegister\Files\Service\File\ShareUrlBuilder;
use OCA\OpenRegister\Files\Service\File\ShareUrlBuilderInterface;
use OCA\OpenRegister\Files\Service\File\TaggingHandler;
use OCA\OpenRegister\Files\Service\NoteService;
use OCA\OpenRegister\Files\Service\RiskLevelService;
use OCA\OpenRegister\Files\Service\RiskLevelServiceInterface;
use OCA\OpenRegister\Files\Service\Sharing\AccessLinkReader;
use OCA\OpenRegister\Files\Service\TextExtractionService;
use OCA\OpenRegister\Files\Service\TextExtraction\EntityRecognitionHandler;
use OCA\OpenRegister\Files\Service\TextExtraction\FileTextReader;
use OCA\OpenRegister\Files\Service\TextExtraction\PatternSet\PatternSetVersion;
use OCA\OpenRegister\Files\Service\UploadService;
use OCA\OpenRegister\Kernel\Contracts\AccessLinkReaderInterface;
use OCA\OpenRegister\Kernel\Contracts\BasePatternSetInterface;
use OCA\OpenRegister\Kernel\Contracts\ChunkMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\Compliance\DetectionPatternsVersionInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\EntityFolderInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\FileAccountInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\FileNodeLookupInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\FileReadRestrictionInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\FileSizeTotalsInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\FileTagCatalogueInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectFileRecordsInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectFileRightsInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectFilesArchiveInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectFolderAccessInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectFolderLookupInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ReadableFileHitsInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\RegisterFolderRecordsInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ShareLinkUrlInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\StoredFileWriterInterface;
use OCA\OpenRegister\Kernel\Contracts\DocumentProcessingHandlerInterface;
use OCA\OpenRegister\Kernel\Contracts\FileOwnerLookupInterface;
use OCA\OpenRegister\Kernel\Contracts\Files\CallerFileRightsInterface;
use OCA\OpenRegister\Kernel\Contracts\Files\EntityMentionDecisionsInterface;
use OCA\OpenRegister\Kernel\Contracts\Files\FileSettingRulesInterface;
use OCA\OpenRegister\Kernel\Contracts\Files\ManagedFilesInterface;
use OCA\OpenRegister\Kernel\Contracts\Files\OfficeDocumentConversionInterface;
use OCA\OpenRegister\Kernel\Contracts\Files\RegisterFolderProvisioningInterface;
use OCA\OpenRegister\Kernel\Contracts\NoteServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectFileCopierInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectFileWriterInterface;
use OCA\OpenRegister\Kernel\Contracts\PdfPageImagesInterface;
use OCA\OpenRegister\Kernel\Contracts\RedactionVerdictReaderInterface;
use OCA\OpenRegister\Kernel\Contracts\Search\FileScopeInterface;
use OCA\OpenRegister\Kernel\Contracts\TaggingHandlerInterface;
use OCA\OpenRegister\Kernel\Contracts\TextEntityDetectorInterface;
use OCA\OpenRegister\Kernel\Contracts\TextExtractionServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\UploadMalwareCheckInterface;
use OCA\OpenRegister\Kernel\Contracts\UploadServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\UrlFileFetchInterface;
use OCA\OpenRegister\Service\Anonymisation\RedactionVerdictStore;
use OCA\OpenRegister\Service\FileFolderServiceInterface;
use OCA\OpenRegister\Service\FileHandlerSupportInterface;
use OCA\OpenRegister\Service\FileReaderInterface;
use OCA\OpenRegister\Service\FileService;
use OCA\OpenRegister\Service\FileServiceInterface;
use OCA\OpenRegister\Service\FileWriterInterface;
use OCA\OpenRegister\Service\File\AntivirusScannerAdapter;
use OCA\OpenRegister\Service\File\AntivirusScannerInterface;
use OCA\OpenRegister\Service\File\ObjectFilesArchive;
use OCA\OpenRegister\Service\File\PdfImageBurner;
use OCA\OpenRegister\Service\File\UploadMalwareCheck;
use OCA\OpenRegister\Service\File\UrlFileFetcher;
use OCA\OpenRegister\Service\Object\CopyFiles;

/**
 * Interface => class map of the Files component, behind FilesRegistrar.
 *
 * An alias resolves to the class's own shared instance, so a caller that
 * injects the interface and one that injects the class by name get the same
 * object. Office conversion goes through Nextcloud's conversion API, so
 * whichever office server registered a provider does the work.
 *
 * @spec exclude Container wiring; no behaviour of its own.
 */
final class FilesBindings
{
    /**
     * The interfaces callers type against, bound to their class.
     *
     * @var array<class-string, class-string>
     */
    public const BINDINGS = [
        AccessLinkReaderInterface::class           => AccessLinkReader::class,
        AntivirusScannerInterface::class           => AntivirusScannerAdapter::class,
        BasePatternSetInterface::class             => PatternSetVersion::class,
        CallerFileRightsInterface::class           => CallerFileAccess::class,
        ChunkIndexOverviewInterface::class         => ChunkMapper::class,
        ChunkMapperInterface::class                => ChunkMapper::class,
        ChunkSourceReaderInterface::class          => ChunkMapper::class,
        ChunkStoreInterface::class                 => ChunkMapper::class,
        DetectionPatternsVersionInterface::class   => PatternSetVersion::class,
        DocumentProcessingHandlerInterface::class  => DocumentProcessingHandler::class,
        EntityFolderInterface::class               => FileService::class,
        EntityMentionDecisionsInterface::class     => EntityRelationMapperInterface::class,
        FileAccountInterface::class                => FileOwnershipHandler::class,
        FileAuditHandlerInterface::class           => FileAuditHandler::class,
        FileFolderServiceInterface::class          => FileService::class,
        FileHandlerSupportInterface::class         => FileService::class,
        FileMapperInterface::class                 => FileMapper::class,
        FileNodeLookupInterface::class             => FileService::class,
        FileOwnerLookupInterface::class            => FileMapper::class,
        FileOwnershipHandlerInterface::class       => FileOwnershipHandler::class,
        FileReaderInterface::class                 => FileService::class,
        FileReadRestrictionInterface::class        => FileRestrictionGuard::class,
        FileRestrictionGuardInterface::class       => FileRestrictionGuard::class,
        FileScopeInterface::class                  => FileScopeReader::class,
        FileServiceInterface::class                => FileService::class,
        FileSettingRulesInterface::class           => FileSettingRules::class,
        FileSharingHandlerInterface::class         => FileSharingHandler::class,
        FileSizeTotalsInterface::class             => FileMapper::class,
        FileTagCatalogueInterface::class           => FileServiceInterface::class,
        FileTextReaderInterface::class             => FileTextReader::class,
        FileWriterInterface::class                 => FileService::class,
        ManagedFilesInterface::class               => ManagedFiles::class,
        NcOfficeConverterInterface::class          => ConversionManagerConverter::class,
        NoteServiceInterface::class                => NoteService::class,
        ObjectFileCopierInterface::class           => CopyFiles::class,
        ObjectFileRecordsInterface::class          => FileMapper::class,
        ObjectFileRightsInterface::class           => ObjectFileAccess::class,
        ObjectFilesArchiveInterface::class         => ObjectFilesArchive::class,
        ObjectFileWriterInterface::class           => ObjectFileWriter::class,
        ObjectFolderAccessInterface::class         => FileService::class,
        ObjectFolderLookupInterface::class         => FileService::class,
        OfficeDocumentConversionInterface::class   => ConversionManagerConverter::class,
        PdfPageImagesInterface::class              => PdfImageBurner::class,
        ReadableFileHitsInterface::class           => FileReadScope::class,
        RedactionVerdictReaderInterface::class     => RedactionVerdictStore::class,
        RegisterFolderProvisionerInterface::class  => RegisterFolderProvisioner::class,
        RegisterFolderProvisioningInterface::class => RegisterFolderProvisioner::class,
        RegisterFolderRecordsInterface::class      => RegisterFolderRecorder::class,
        RiskLevelServiceInterface::class           => RiskLevelService::class,
        ShareLinkUrlInterface::class               => ShareUrlBuilder::class,
        ShareUrlBuilderInterface::class            => ShareUrlBuilder::class,
        StoredFileWriterInterface::class           => FileServiceInterface::class,
        TaggingHandlerInterface::class             => TaggingHandler::class,
        TextEntityDetectorInterface::class         => EntityRecognitionHandler::class,
        TextExtractionServiceInterface::class      => TextExtractionService::class,
        UploadMalwareCheckInterface::class         => UploadMalwareCheck::class,
        UploadServiceInterface::class              => UploadService::class,
        UrlFileFetchInterface::class               => UrlFileFetcher::class,
    ];
}//end class
