<?php

/**
 * ComplianceServiceBindings: the map of the Compliance area's service interfaces.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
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

namespace OCA\OpenRegister\Service;

use OCA\OpenRegister\Contract\ActingAgentContextInterface;
use OCA\OpenRegister\Kernel\Contracts\AddressAllowlistsInterface;
use OCA\OpenRegister\Kernel\Contracts\Compliance\AnonymisationInterface;
use OCA\OpenRegister\Kernel\Contracts\Compliance\ArchiveTransferConnectionsInterface;
use OCA\OpenRegister\Kernel\Contracts\Compliance\AuditSettingsInterface;
use OCA\OpenRegister\Kernel\Contracts\Compliance\ObjectAuditLineInterface;
use OCA\OpenRegister\Kernel\Contracts\Compliance\ProcessingReadLogInterface;
use OCA\OpenRegister\Kernel\Contracts\Compliance\SelectionListSeedingInterface;
use OCA\OpenRegister\Kernel\Contracts\Compliance\TokenAttributionContextInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\AuthRateLimitCeilingInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\CascadeRetentionCheckInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectArchivalMetadataInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ReadableObjectHistoryInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ReadPurposeGuardInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\RecordArchivalReadingInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\RecordRetentionStampsInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\RegisterAccessChangeLogInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\SearchTrailRecorderInterface;
use OCA\OpenRegister\Kernel\Contracts\DetectorRecordInterface;
use OCA\OpenRegister\Kernel\Contracts\GrantHoldInterface;
use OCA\OpenRegister\Kernel\Contracts\PrincipalBarReaderInterface;
use OCA\OpenRegister\Kernel\Contracts\ProcessingCatalogueSeederInterface;
use OCA\OpenRegister\Kernel\Contracts\ReadableAuditTrailInterface;
use OCA\OpenRegister\Kernel\Contracts\ReferencedAuditTrailInterface;
use OCA\OpenRegister\Kernel\Contracts\SchemaEditHistoryInterface;
use OCA\OpenRegister\Kernel\Contracts\SystemAuditLineInterface;
use OCA\OpenRegister\Service\Anonymisation\AnonymisationBackendService;
use OCA\OpenRegister\Service\Anonymisation\AnonymisationBackendServiceInterface;
use OCA\OpenRegister\Service\Anonymisation\AnonymiserRequestInterface;
use OCA\OpenRegister\Service\Anonymisation\DetectorRecord;
use OCA\OpenRegister\Service\Archival\ArchivalAnnotationValidator;
use OCA\OpenRegister\Service\Archival\ArchivalAnnotationValidatorInterface;
use OCA\OpenRegister\Service\Archival\ArchivalNominationService;
use OCA\OpenRegister\Service\Archival\ArchivalNominationServiceInterface;
use OCA\OpenRegister\Service\Archival\ArchivalNominationTriggerInterface;
use OCA\OpenRegister\Service\Archival\ArchivalRetentionGuard;
use OCA\OpenRegister\Service\Archival\ArchiveActionDateCalculator;
use OCA\OpenRegister\Service\Archival\ArchiveReferenceReaderInterface;
use OCA\OpenRegister\Service\Archival\DependantRetentionIndex;
use OCA\OpenRegister\Service\Archival\DependantRetentionIndexInterface;
use OCA\OpenRegister\Service\Archival\DestructionListCreator;
use OCA\OpenRegister\Service\Archival\DestructionListCreatorInterface;
use OCA\OpenRegister\Service\Archival\DestructionListRepository;
use OCA\OpenRegister\Service\Archival\DestructionListRepositoryInterface;
use OCA\OpenRegister\Service\Archival\DestructionReviewEntriesInterface;
use OCA\OpenRegister\Service\Archival\DestructionReviewRecordingInterface;
use OCA\OpenRegister\Service\Archival\DestructionReviewReminderInterface;
use OCA\OpenRegister\Service\Archival\DestructionReviewService;
use OCA\OpenRegister\Service\Archival\DestructionReviewServiceInterface;
use OCA\OpenRegister\Service\Archival\DestructionService;
use OCA\OpenRegister\Service\Archival\DestructionServiceInterface;
use OCA\OpenRegister\Service\Archival\ElementMappingValidator;
use OCA\OpenRegister\Service\Archival\ElementMappingValidatorInterface;
use OCA\OpenRegister\Service\Archival\LegalHoldService;
use OCA\OpenRegister\Service\Archival\LegalHoldServiceInterface;
use OCA\OpenRegister\Service\Archival\RecordArchivalReading;
use OCA\OpenRegister\Service\Archival\RetentionEvaluator;
use OCA\OpenRegister\Service\Archival\RetentionEvaluatorInterface;
use OCA\OpenRegister\Service\Archival\ReviewOutcomeService;
use OCA\OpenRegister\Service\Archival\ReviewOutcomeServiceInterface;
use OCA\OpenRegister\Service\Archival\SelectielijstImportService;
use OCA\OpenRegister\Service\Archival\SelectielijstImportServiceInterface;
use OCA\OpenRegister\Service\Archival\SelectielijstReferenceResolver;
use OCA\OpenRegister\Service\Archival\SelectielijstReferenceResolverInterface;
use OCA\OpenRegister\Service\Archival\SelectionListSeeder;
use OCA\OpenRegister\Service\Audit\ActingAgentContext;
use OCA\OpenRegister\Service\Audit\AuditAggregationService;
use OCA\OpenRegister\Service\Audit\AuditAggregationServiceInterface;
use OCA\OpenRegister\Service\Audit\AuditEntryWriter;
use OCA\OpenRegister\Service\Audit\AuditResealInterface;
use OCA\OpenRegister\Service\Audit\AuditSealBacklogCursor;
use OCA\OpenRegister\Service\Audit\AuditSealBacklogCursorInterface;
use OCA\OpenRegister\Service\Audit\AuditSealBacklogInterface;
use OCA\OpenRegister\Service\Audit\AuditSealBacklogService;
use OCA\OpenRegister\Service\Audit\AuditSealWindowInterface;
use OCA\OpenRegister\Service\Audit\AuditSettings;
use OCA\OpenRegister\Service\Audit\AuditSink;
use OCA\OpenRegister\Service\Audit\AuditSinkInterface;
use OCA\OpenRegister\Service\Audit\AuditSinkShipperInterface;
use OCA\OpenRegister\Service\Audit\AuditSinkStatus;
use OCA\OpenRegister\Service\Audit\AuditSinkStatusInterface;
use OCA\OpenRegister\Service\Audit\AuditTombstoneLedger;
use OCA\OpenRegister\Service\Audit\AuditTombstoneLedgerInterface;
use OCA\OpenRegister\Service\Audit\AuditTrailPageService;
use OCA\OpenRegister\Service\Audit\AuditTrailPageServiceInterface;
use OCA\OpenRegister\Service\Audit\ContentReportService;
use OCA\OpenRegister\Service\Audit\ContentReportServiceInterface;
use OCA\OpenRegister\Service\Audit\ObjectHistoryForReaders;
use OCA\OpenRegister\Service\Audit\ObjectHistoryForReadersInterface;
use OCA\OpenRegister\Service\Audit\OrganisationContextAttribution;
use OCA\OpenRegister\Service\Audit\OrganisationContextAttributionInterface;
use OCA\OpenRegister\Service\Audit\PurposeAttribution;
use OCA\OpenRegister\Service\Audit\PurposeAttributionInterface;
use OCA\OpenRegister\Service\Audit\PurposeGuard;
use OCA\OpenRegister\Service\Audit\PurposeGuardInterface;
use OCA\OpenRegister\Service\Audit\PurposeRegistry;
use OCA\OpenRegister\Service\Audit\PurposeRegistryInterface;
use OCA\OpenRegister\Service\Audit\ReadableAuditTrailEntries;
use OCA\OpenRegister\Service\Audit\ReadableAuditTrailLister;
use OCA\OpenRegister\Service\Audit\ReadableAuditTrailListerInterface;
use OCA\OpenRegister\Service\Audit\ReferencedAuditTrailEntries;
use OCA\OpenRegister\Service\Audit\SchemaEditHistory;
use OCA\OpenRegister\Service\Audit\TokenAttribution;
use OCA\OpenRegister\Service\Audit\TokenAttributionInterface;
use OCA\OpenRegister\Service\Audit\TokenContext;
use OCA\OpenRegister\Service\Edepot\EdepotTransferAttemptInterface;
use OCA\OpenRegister\Service\Edepot\EdepotTransferService;
use OCA\OpenRegister\Service\Edepot\EdepotTransferServiceInterface;
use OCA\OpenRegister\Service\Edepot\TransferConnections;
use OCA\OpenRegister\Service\Edepot\TransferListRunInterface;
use OCA\OpenRegister\Service\Edepot\TransferListService;
use OCA\OpenRegister\Service\Edepot\TransferListServiceInterface;
use OCA\OpenRegister\Service\Edepot\TransferRecordService;
use OCA\OpenRegister\Service\Edepot\TransferRecordServiceInterface;
use OCA\OpenRegister\Service\Edepot\TransferRecordStoreInterface;
use OCA\OpenRegister\Service\Edepot\Transport\OpenConnectorTransport;
use OCA\OpenRegister\Service\Edepot\Transport\OpenConnectorTransportInterface;
use OCA\OpenRegister\Service\Edepot\Transport\RestApiTransport;
use OCA\OpenRegister\Service\Edepot\Transport\RestApiTransportInterface;
use OCA\OpenRegister\Service\Edepot\Transport\SftpTransport;
use OCA\OpenRegister\Service\Edepot\Transport\SftpTransportInterface;
use OCA\OpenRegister\Service\Gdpr\Case\CaseAccessControl;
use OCA\OpenRegister\Service\Gdpr\Case\CaseAccessControlInterface;
use OCA\OpenRegister\Service\Gdpr\Case\CaseObjectAccessor;
use OCA\OpenRegister\Service\Gdpr\Case\CaseObjectAccessorInterface;
use OCA\OpenRegister\Service\Gdpr\DataSubjectRequestService;
use OCA\OpenRegister\Service\Gdpr\DataSubjectRequestServiceInterface;
use OCA\OpenRegister\Service\Gdpr\DpiaPatternDetectionService;
use OCA\OpenRegister\Service\Gdpr\DpiaPatternDetectorInterface;
use OCA\OpenRegister\Service\Gdpr\Erasure\ErasurePreviewService;
use OCA\OpenRegister\Service\Gdpr\Erasure\ErasurePreviewServiceInterface;
use OCA\OpenRegister\Service\Gdpr\Erasure\ErasurePreviewStore;
use OCA\OpenRegister\Service\Gdpr\Erasure\ErasurePreviewStoreInterface;
use OCA\OpenRegister\Service\Gdpr\Erasure\ErasureRunner;
use OCA\OpenRegister\Service\Gdpr\Erasure\ErasureRunnerInterface;
use OCA\OpenRegister\Service\Gdpr\Evidence\EvidenceHarvestService;
use OCA\OpenRegister\Service\Gdpr\Evidence\EvidenceHarvestServiceInterface;
use OCA\OpenRegister\Service\Gdpr\Export\ExportBundleService;
use OCA\OpenRegister\Service\Gdpr\Export\ExportBundleServiceInterface;
use OCA\OpenRegister\Service\Gdpr\Export\SubjectExportAssemblerInterface;
use OCA\OpenRegister\Service\Gdpr\Export\SubjectExportService;
use OCA\OpenRegister\Service\Gdpr\Export\SubjectExportServiceInterface;
use OCA\OpenRegister\Service\Gdpr\Identity\IdentityVerifyRegistry;
use OCA\OpenRegister\Service\Gdpr\Identity\IdentityVerifyRegistryInterface;
use OCA\OpenRegister\Service\Gdpr\Policy\DsarPolicyPackResolver;
use OCA\OpenRegister\Service\Gdpr\Policy\DsarPolicyPackResolverInterface;
use OCA\OpenRegister\Service\Gdpr\ProcessingCatalogueSeeder;
use OCA\OpenRegister\Service\Gdpr\Redaction\RedactionWriteService;
use OCA\OpenRegister\Service\Gdpr\Redaction\RedactionWriteServiceInterface;
use OCA\OpenRegister\Service\Gdpr\Regulator\RegulatorEscalateRegistry;
use OCA\OpenRegister\Service\Gdpr\Regulator\RegulatorEscalateRegistryInterface;
use OCA\OpenRegister\Service\Gdpr\Retention\RetentionSweepInterface;
use OCA\OpenRegister\Service\Gdpr\Retention\RetentionSweepService;
use OCA\OpenRegister\Service\Hardening\AllowedOriginsInterface;
use OCA\OpenRegister\Service\Hardening\ElevationService;
use OCA\OpenRegister\Service\Hardening\ElevationServiceInterface;
use OCA\OpenRegister\Service\Hardening\GrantHold;
use OCA\OpenRegister\Service\Hardening\HardeningFloorsInterface;
use OCA\OpenRegister\Service\Hardening\HardeningPolicy;
use OCA\OpenRegister\Service\Hardening\HardeningReportService;
use OCA\OpenRegister\Service\Hardening\HardeningReportServiceInterface;
use OCA\OpenRegister\Service\Hardening\HardeningSettingsService;
use OCA\OpenRegister\Service\Hardening\HardeningSettingsServiceInterface;
use OCA\OpenRegister\Service\Hardening\PrincipalBars;
use OCA\OpenRegister\Service\Hardening\StatementService;
use OCA\OpenRegister\Service\Hardening\StatementServiceInterface;
use OCA\OpenRegister\Service\Object\CorrectionService;
use OCA\OpenRegister\Service\Object\CorrectionServiceInterface;

/**
 * Interface => service map of the Compliance area, behind ComplianceServiceRegistrar.
 *
 * An alias resolves to the class's own shared instance, so a caller that
 * injects the interface and one that injects the class by name get the
 * same object.
 *
 * @spec exclude Container wiring; no behaviour of its own.
 */
final class ComplianceServiceBindings {

	/**
	 * The interfaces callers type against, bound to their class.
	 *
	 * @var array<class-string, class-string>
	 */
	public const BINDINGS = [
		ActingAgentContextInterface::class => ActingAgentContext::class,
		\OCA\OpenRegister\Service\AvgComplianceServiceInterface::class => \OCA\OpenRegister\Service\AvgComplianceService::class,
		\OCA\OpenRegister\Service\AvgRetentionPassInterface::class => \OCA\OpenRegister\Service\AvgRetentionService::class,
		\OCA\OpenRegister\Service\LogServiceInterface::class => \OCA\OpenRegister\Service\LogService::class,
		\OCA\OpenRegister\Kernel\Contracts\AuditorGroupInterface::class => \OCA\OpenRegister\Service\Audit\AuditorGroup::class,
		\OCA\OpenRegister\Kernel\Contracts\Search\ObjectAuditChainInterface::class => \OCA\OpenRegister\Service\Audit\ObjectAuditChain::class,
		AuthRateLimitCeilingInterface::class           => HardeningPolicy::class,
		CascadeRetentionCheckInterface::class          => ArchivalRetentionGuard::class,
		DetectorRecordInterface::class                 => DetectorRecord::class,
		ProcessingCatalogueSeederInterface::class      => ProcessingCatalogueSeeder::class,
		ProcessingReadLogInterface::class              => ProcessingLogService::class,
		ObjectArchivalMetadataInterface::class         => TmloService::class,
		ReadPurposeGuardInterface::class               => PurposeGuard::class,
		ReadableObjectHistoryInterface::class          => ObjectHistoryForReaders::class,
		RecordArchivalReadingInterface::class          => RecordArchivalReading::class,
		RegisterAccessChangeLogInterface::class        => AuthorizationAuditService::class,
		SearchTrailRecorderInterface::class            => SearchTrailService::class,
		SystemAuditLineInterface::class                => AuditEntryWriter::class,
		ObjectAuditLineInterface::class                => AuditEntryWriter::class,
		\OCA\OpenRegister\Kernel\Contracts\Core\AuditEntryWriterInterface::class => AuditEntryWriter::class,
		SchemaEditHistoryInterface::class              => SchemaEditHistory::class,
		AnonymisationBackendServiceInterface::class    => AnonymisationBackendService::class,
		AnonymiserRequestInterface::class              => AnonymisationBackendService::class,
		ArchivalNominationServiceInterface::class      => ArchivalNominationService::class,
		ArchivalNominationTriggerInterface::class      => ArchivalNominationService::class,
		AuditSinkInterface::class                      => AuditSink::class,
		AuditSinkShipperInterface::class               => AuditSink::class,
		AuditSinkStatusInterface::class                => AuditSinkStatus::class,
		AuditTrailPageServiceInterface::class          => AuditTrailPageService::class,
		AuditHashServiceInterface::class               => AuditHashService::class,
		AuditResealInterface::class                    => AuditHashService::class,
		AuditQueryServiceInterface::class              => AuditQueryService::class,
		DestructionListCreatorInterface::class         => DestructionListCreator::class,
		DestructionServiceInterface::class             => DestructionService::class,
		DependantRetentionIndexInterface::class        => DependantRetentionIndex::class,
		RetentionEvaluatorInterface::class             => RetentionEvaluator::class,
		ContentReportServiceInterface::class           => ContentReportService::class,
		DsarServiceInterface::class                    => DsarService::class,
		EdepotTransferServiceInterface::class          => EdepotTransferService::class,
		EdepotTransferAttemptInterface::class          => EdepotTransferService::class,
		DataSubjectRequestServiceInterface::class      => DataSubjectRequestService::class,
		ErasurePreviewServiceInterface::class          => ErasurePreviewService::class,
		ErasurePreviewStoreInterface::class            => ErasurePreviewStore::class,
		ErasureRunnerInterface::class                  => ErasureRunner::class,
		CorrectionServiceInterface::class              => CorrectionService::class,
		DestructionListRepositoryInterface::class      => DestructionListRepository::class,
		DestructionReviewEntriesInterface::class       => DestructionReviewService::class,
		DestructionReviewRecordingInterface::class     => DestructionReviewService::class,
		DestructionReviewServiceInterface::class       => DestructionReviewService::class,
		DestructionReviewReminderInterface::class      => DestructionReviewService::class,
		LegalHoldServiceInterface::class               => LegalHoldService::class,
		ReviewOutcomeServiceInterface::class           => ReviewOutcomeService::class,
		ObjectHistoryForReadersInterface::class        => ObjectHistoryForReaders::class,
		ReadableAuditTrailListerInterface::class       => ReadableAuditTrailLister::class,
		ReadableAuditTrailInterface::class             => ReadableAuditTrailEntries::class,
		ReferencedAuditTrailInterface::class           => ReferencedAuditTrailEntries::class,
		PurposeGuardInterface::class                   => PurposeGuard::class,
		PurposeRegistryInterface::class                => PurposeRegistry::class,
		OpenConnectorTransportInterface::class         => OpenConnectorTransport::class,
		RestApiTransportInterface::class               => RestApiTransport::class,
		SelectielijstImportServiceInterface::class     => SelectielijstImportService::class,
		SelectielijstReferenceResolverInterface::class => SelectielijstReferenceResolver::class,
		TransferListServiceInterface::class => TransferListService::class,
		TransferRecordServiceInterface::class => TransferRecordService::class,
		TransferListRunInterface::class => TransferListService::class,
		TransferRecordStoreInterface::class => TransferRecordService::class,
		ArchiveTransferConnectionsInterface::class => TransferConnections::class,
		SelectionListSeedingInterface::class => SelectionListSeeder::class,
		// Compliance services behind Core and Compliance ports, bound by their own area (wave 6 Y05).
		\OCA\OpenRegister\Kernel\Contracts\Core\AccessLinkUseRecorderInterface::class => \OCA\OpenRegister\Service\Audit\AccessLinkUseRecorder::class,
		\OCA\OpenRegister\Kernel\Contracts\Core\SchemaAccessChangeLogInterface::class => \OCA\OpenRegister\Service\AuthorizationAuditService::class,
		\OCA\OpenRegister\Kernel\Contracts\Core\ObjectTrailReaderInterface::class => \OCA\OpenRegister\Service\Audit\ObjectTrailReader::class,
		\OCA\OpenRegister\Kernel\Contracts\Core\TenantKeyRotationInterface::class => \OCA\OpenRegister\Service\TenantKeyService::class,
		\OCA\OpenRegister\Kernel\Contracts\Core\TmloServiceInterface::class => \OCA\OpenRegister\Service\TmloService::class,
		\OCA\OpenRegister\Kernel\Contracts\Core\SchemaTeardownInterface::class => \OCA\OpenRegister\Service\SchemaDeletionService::class,
		\OCA\OpenRegister\Kernel\Contracts\Core\ExpiryRequestInterface::class => \OCA\OpenRegister\Service\Retention\ExpiryRequest::class,
		AnonymisationInterface::class                  => AnonymisationBackendService::class,
		SftpTransportInterface::class                  => SftpTransport::class,
		SubjectExportServiceInterface::class           => SubjectExportService::class,
		CaseAccessControlInterface::class              => CaseAccessControl::class,
		CaseObjectAccessorInterface::class             => CaseObjectAccessor::class,
		DsarPolicyPackResolverInterface::class         => DsarPolicyPackResolver::class,
		EvidenceHarvestServiceInterface::class         => EvidenceHarvestService::class,
		ExportBundleServiceInterface::class            => ExportBundleService::class,
		IdentityVerifyRegistryInterface::class         => IdentityVerifyRegistry::class,
		\OCA\OpenRegister\Kernel\Contracts\Compliance\IdentityVerifyProviderIdsInterface::class => IdentityVerifyRegistry::class,
		RedactionWriteServiceInterface::class => RedactionWriteService::class,
		RegulatorEscalateRegistryInterface::class => RegulatorEscalateRegistry::class,
		\OCA\OpenRegister\Kernel\Contracts\Compliance\RegulatorEscalateProviderIdsInterface::class => RegulatorEscalateRegistry::class,
		SubjectExportAssemblerInterface::class => SubjectExportService::class,
		ArchivalAnnotationValidatorInterface::class => ArchivalAnnotationValidator::class,
		ElementMappingValidatorInterface::class => ElementMappingValidator::class,
		ElevationServiceInterface::class => ElevationService::class,
		AddressAllowlistsInterface::class => HardeningPolicy::class,
		AllowedOriginsInterface::class => HardeningPolicy::class,
		HardeningFloorsInterface::class => HardeningPolicy::class,
		HardeningReportServiceInterface::class => HardeningReportService::class,
		HardeningSettingsServiceInterface::class => HardeningSettingsService::class,
		StatementServiceInterface::class => StatementService::class,
		GrantHoldInterface::class => GrantHold::class,
		PrincipalBarReaderInterface::class => PrincipalBars::class,
		AuditAggregationServiceInterface::class => AuditAggregationService::class,
		OrganisationContextAttributionInterface::class => OrganisationContextAttribution::class,
		PurposeAttributionInterface::class => PurposeAttribution::class,
		TokenAttributionInterface::class => TokenAttribution::class,
		\OCA\OpenRegister\Kernel\Contracts\CallingTokenInterface::class => TokenContext::class,
		TokenAttributionContextInterface::class => TokenContext::class,
		AuditSettingsInterface::class => AuditSettings::class,
		AuditRetentionResolverInterface::class => AuditRetentionResolver::class,
		SearchTrailServiceInterface::class => SearchTrailService::class,
		RetentionServiceInterface::class => RetentionService::class,
		RecordRetentionStampsInterface::class => RetentionService::class,
		ArchiveReferenceReaderInterface::class => ArchiveActionDateCalculator::class,
		AuditSealInterface::class => AuditHashService::class,
		AuditRechainInterface::class => AuditHashService::class,
		AuditSealWindowInterface::class => AuditHashService::class,
		AuditSealBacklogCursorInterface::class => AuditSealBacklogCursor::class,
		AuditTombstoneLedgerInterface::class => AuditTombstoneLedger::class,
		AuditSealBacklogInterface::class => AuditSealBacklogService::class,
		DpiaPatternDetectorInterface::class => DpiaPatternDetectionService::class,
		RetentionSweepInterface::class => RetentionSweepService::class,
	];
}//end class
