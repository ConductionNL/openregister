<?php

/**
 * DbRegistrar: container registrations of the Db component.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Db
 * @package  OCA\OpenRegister\Db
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

namespace OCA\OpenRegister\Db;

use OCA\OpenRegister\Db\MagicMapper\MagicAccessPredicateInterface;
use OCA\OpenRegister\Db\MagicMapper\MagicRbacPredicateInterface;
use OCA\OpenRegister\Db\MagicMapper\MagicOrganisationBoundaryInterface;
use OCA\OpenRegister\Db\MagicMapper\MagicColumnDriftInterface;
use OCA\OpenRegister\Db\MagicMapper\MagicDecimalWideningInterface;
use OCA\OpenRegister\Db\MagicMapper\MagicCrossTableReaderInterface;
use OCA\OpenRegister\Db\MagicMapper\MagicFolderLookupInterface;
use OCA\OpenRegister\Db\MagicMapper\MagicIdentifierLookupInterface;
use OCA\OpenRegister\Db\MagicMapper\MagicMultiTableSearchInterface;
use OCA\OpenRegister\Db\MagicMapper\MagicTrashListingInterface;
use OCA\OpenRegister\Db\MagicMapper\MagicTrashPageInterface;
use OCA\OpenRegister\Db\MagicMapper\MagicUuidReaderInterface;
use OCA\OpenRegister\Db\MagicMapper\MagicObjectDeletionInterface;
use OCA\OpenRegister\Db\MagicMapper\MagicEntityDeletionInterface;
use OCA\OpenRegister\Db\MagicMapper\MagicBulkDeletionInterface;
use OCA\OpenRegister\Db\MagicMapper\MagicObjectFinderInterface;
use OCA\OpenRegister\Db\MagicMapper\MagicObjectLockInterface;
use OCA\OpenRegister\Db\MagicMapper\MagicEntityLockInterface;
use OCA\OpenRegister\Db\MagicMapper\MagicLockClaimInterface;
use OCA\OpenRegister\Db\MagicMapper\MagicObjectSearchInterface;
use OCA\OpenRegister\Db\MagicMapper\MagicFacetsInterface;
use OCA\OpenRegister\Db\MagicMapper\MagicSearchCountsInterface;
use OCA\OpenRegister\Db\MagicMapper\MagicSearchListingInterface;
use OCA\OpenRegister\Db\MagicMapper\MagicObjectWriterInterface;
use OCA\OpenRegister\Db\MagicMapper\MagicBulkWriterInterface;
use OCA\OpenRegister\Db\MagicMapper\MagicEntityWriterInterface;
use OCA\OpenRegister\Db\MagicMapper\MagicObjectEntityWriterInterface;
use OCA\OpenRegister\Db\MagicMapper\MagicTableRowWriterInterface;
use OCA\OpenRegister\Db\MagicMapper\MagicOrganizationHandler;
use OCA\OpenRegister\Db\MagicMapper\MagicRbacHandler;
use OCA\OpenRegister\Db\MagicMapper\MagicRelationReaderInterface;
use OCA\OpenRegister\Db\MagicMapper\MagicSlugStoreInterface;
use OCA\OpenRegister\Db\MagicMapper\MagicSlugLookupInterface;
use OCA\OpenRegister\Db\MagicMapper\MagicSlugScanInterface;
use OCA\OpenRegister\Db\MagicMapper\MagicStatisticsInterface;
use OCA\OpenRegister\Db\MagicMapper\MagicTableHandler;
use OCA\OpenRegister\Db\MagicMapper\MagicTableHandlerInterface;
use OCA\OpenRegister\Db\MagicMapper\MagicTableLocatorInterface;
use OCA\OpenRegister\Db\MagicMapper\MagicTableMappingInterface;
use OCA\OpenRegister\Db\MagicMapper\MagicTablePresenceInterface;
use OCA\OpenRegister\Db\MagicMapper\MagicTableMaintenanceInterface;
use OCA\OpenRegister\Db\MagicMapper\MagicMetadataColumnRepairInterface;
use OCA\OpenRegister\Db\MagicMapper\MagicQueryAccessInterface;
use OCA\OpenRegister\Db\MagicMapper\MagicTableCacheInterface;
use OCA\OpenRegister\Db\MagicMapper\MagicTableIndexesInterface;
use OCA\OpenRegister\Db\MagicMapper\MagicTableLifecycleInterface;
use OCA\OpenRegister\Db\MagicMapper\MagicTableRowReaderInterface;
use OCA\OpenRegister\Db\MagicMapper\OrganisationScopeResolverInterface;
use OCA\OpenRegister\Db\MagicMapper\RelatedRowRbacInterface;
use OCP\AppFramework\Bootstrap\IRegistrationContext;

/**
 * Binds the interfaces other components type against to the Db classes
 * that implement them.
 *
 * An alias resolves to the class's own shared instance, so a caller that
 * injects the interface and one that injects the class by name get the
 * same object.
 *
 * @spec exclude Container wiring; no behaviour of its own.
 */
final class DbRegistrar {

	/**
	 * The interfaces callers outside the component type against, bound to their class.
	 *
	 * @var array<class-string, class-string>
	 */
	public const BINDINGS = [
		AccessLinkMapperInterface::class => AccessLinkMapper::class,
		// The stored text signatures near-duplicate grouping (Search) compares.
		\OCA\OpenRegister\Kernel\Contracts\Core\TextSignatureRowsInterface::class => TextSignatureMapper::class,
		// The tenancy checks mappers outside Core call (Y51): MultiTenancyTrait as a service.
		\OCA\OpenRegister\Kernel\Contracts\Core\MapperTenancyInterface::class => \OCA\OpenRegister\Db\Tenancy\MapperTenancy::class,
		// Core's audit ports: the history is the audit trail mapper itself (its Core interface extends
		// the port), the recorder a Core adapter over that interface. The mapper is bound by Compliance.
		\OCA\OpenRegister\Kernel\Contracts\Core\AuditHistoryInterface::class => AuditTrailMapperInterface::class,
		\OCA\OpenRegister\Kernel\Contracts\Core\AuditRecorderInterface::class => \OCA\OpenRegister\Db\AuditRecording\AuditTrailRecorder::class,
		// A caller-built row stamped with its retention expiry and inserted (file audit, entity-relation
		// decisions), the same shared mapper (its Core interface extends the port).
		\OCA\OpenRegister\Kernel\Contracts\Core\RetainedAuditRowInterface::class => AuditTrailMapperInterface::class,
		// The one-object audit write, the same shared mapper (its Core interface extends the port).
		\OCA\OpenRegister\Kernel\Contracts\Core\ObjectAuditRecorderInterface::class => AuditTrailMapperInterface::class,
		// The MCP tool-call write (a refused call included), the same shared mapper.
		\OCA\OpenRegister\Kernel\Contracts\Core\ToolCallAuditInterface::class => AuditTrailMapperInterface::class,
		// The insert of one row a caller built itself (manual-entity recording), the same shared mapper.
		\OCA\OpenRegister\Kernel\Contracts\Core\AuditRowInsertInterface::class => AuditTrailMapperInterface::class,
		// The dashboard size recalculation's listing and re-save, the same shared mapper.
		\OCA\OpenRegister\Kernel\Contracts\Core\AuditTrailResaveInterface::class => AuditTrailMapperInterface::class,
		// The audit trail's read roles together (dashboard statistics, GraphQL), the same shared mapper.
		\OCA\OpenRegister\Kernel\Contracts\Core\Audit\AuditReaderInterface::class => AuditTrailMapperInterface::class,
		// The one-event writes (a duplicate-block override), the same shared mapper.
		\OCA\OpenRegister\Kernel\Contracts\Core\Audit\EventRecorderInterface::class => AuditTrailMapperInterface::class,
		// One object's trail by uuid (the RBAC object-trail reader), the same shared mapper.
		\OCA\OpenRegister\Kernel\Contracts\Core\Audit\ObjectActionsInterface::class => AuditTrailMapperInterface::class,
		// The batch insert of caller-built rows (the shipped-configuration guard), the same shared mapper.
		\OCA\OpenRegister\Kernel\Contracts\Core\Audit\RowStoreInterface::class => AuditTrailMapperInterface::class,
		DelegationGrantMapperInterface::class => DelegationGrantMapper::class,
		OrganisationScopeResolverInterface::class => MagicOrganizationHandler::class,
		SchemaRunMapperInterface::class => SchemaRunMapper::class,
		SchemaRunStoreInterface::class => SchemaRunMapper::class,
		MagicAccessPredicateInterface::class => MagicMapper::class,
		MagicRbacPredicateInterface::class => MagicMapper::class,
		MagicOrganisationBoundaryInterface::class => MagicMapper::class,
		MagicColumnDriftInterface::class => MagicMapper::class,
		MagicDecimalWideningInterface::class => MagicMapper::class,
		MagicCrossTableReaderInterface::class => MagicMapper::class,
		MagicFolderLookupInterface::class => MagicMapper::class,
		MagicIdentifierLookupInterface::class => MagicMapper::class,
		MagicMultiTableSearchInterface::class => MagicMapper::class,
		MagicTrashListingInterface::class => MagicMapper::class,
		MagicTrashPageInterface::class => MagicMapper::class,
		MagicUuidReaderInterface::class => MagicMapper::class,
		MagicMapperInterface::class => MagicMapper::class,
		MagicObjectDeletionInterface::class => MagicMapper::class,
		MagicEntityDeletionInterface::class => MagicMapper::class,
		MagicBulkDeletionInterface::class => MagicMapper::class,
		MagicObjectFinderInterface::class => MagicMapper::class,
		MagicObjectLockInterface::class => MagicMapper::class,
		MagicEntityLockInterface::class => MagicMapper::class,
		MagicLockClaimInterface::class => MagicMapper::class,
		MagicObjectSearchInterface::class => MagicMapper::class,
		MagicFacetsInterface::class => MagicMapper::class,
		MagicSearchCountsInterface::class => MagicMapper::class,
		MagicSearchListingInterface::class => MagicMapper::class,
		MagicObjectWriterInterface::class => MagicMapper::class,
		MagicBulkWriterInterface::class => MagicMapper::class,
		MagicEntityWriterInterface::class => MagicMapper::class,
		MagicObjectEntityWriterInterface::class => MagicMapper::class,
		MagicTableRowWriterInterface::class => MagicMapper::class,
		MagicRelationReaderInterface::class => MagicMapper::class,
		MagicSlugStoreInterface::class => MagicMapper::class,
		MagicSlugLookupInterface::class => MagicMapper::class,
		MagicSlugScanInterface::class => MagicMapper::class,
		MagicStatisticsInterface::class => MagicMapper::class,
		MagicTableHandlerInterface::class => MagicTableHandler::class,
		MagicTableLocatorInterface::class => MagicMapper::class,
		MagicTablePresenceInterface::class => MagicMapper::class,
		MagicTableMappingInterface::class => MagicMapper::class,
		\OCA\OpenRegister\Kernel\Contracts\RegisterSchemaPairsInterface::class => MagicMapper::class,
		MagicTableMaintenanceInterface::class => MagicMapper::class,
		MagicMetadataColumnRepairInterface::class => MagicMapper::class,
		MagicQueryAccessInterface::class => MagicMapper::class,
		MagicTableCacheInterface::class => MagicMapper::class,
		MagicTableIndexesInterface::class => MagicMapper::class,
		MagicTableLifecycleInterface::class => MagicMapper::class,
		MagicTableRowReaderInterface::class => MagicMapper::class,
		\OCA\OpenRegister\Kernel\Contracts\Core\ObjectReaderInterface::class => MagicMapper::class,
		\OCA\OpenRegister\Kernel\Contracts\Core\ObjectReaderBatchInterface::class => MagicMapper::class,
		\OCA\OpenRegister\Kernel\Contracts\Core\ObjectReaderCountInterface::class => MagicMapper::class,
		\OCA\OpenRegister\Kernel\Contracts\Core\ObjectReaderFindInterface::class => MagicMapper::class,
		\OCA\OpenRegister\Kernel\Contracts\Core\ObjectReaderListingInterface::class => MagicMapper::class,
		\OCA\OpenRegister\Kernel\Contracts\Core\ObjectReaderSeenInterface::class => MagicMapper::class,
		\OCA\OpenRegister\Kernel\Contracts\Core\ObjectReaderTableFindInterface::class => MagicMapper::class,
		\OCA\OpenRegister\Kernel\Contracts\Core\ObjectReaderTranslatableInterface::class => MagicMapper::class,
		\OCA\OpenRegister\Kernel\Contracts\Core\ObjectTablesInterface::class => MagicMapper::class,
		\OCA\OpenRegister\Kernel\Contracts\Core\ObjectTableReconcileInterface::class => MagicMapper::class,
		\OCA\OpenRegister\Kernel\Contracts\Core\ObjectTableScanInterface::class => MagicMapper::class,
		\OCA\OpenRegister\Kernel\Contracts\Core\MagicTableResaveInterface::class => MagicMapper::class,
		\OCA\OpenRegister\Kernel\Contracts\Core\ObjectRowStoreInterface::class => MagicMapper::class,
		\OCA\OpenRegister\Kernel\Contracts\Core\LinkedObjectRowsInterface::class => MagicMapper::class,
		ObjectReadStateMapperInterface::class => ObjectReadStateMapper::class,
		ObjectRelationMapperInterface::class => ObjectRelationMapper::class,
		ObjectRelationReaderInterface::class => ObjectRelationMapper::class,
		OrganisationMapperInterface::class => OrganisationMapper::class,
		\OCA\OpenRegister\Kernel\Contracts\Core\OrganisationListInterface::class => OrganisationMapper::class,
		RegisterMapperInterface::class => RegisterMapper::class,
		RegistrySubscriptionMapperInterface::class => RegistrySubscriptionMapper::class,
		RelatedRowRbacInterface::class => MagicRbacHandler::class,
		\OCA\OpenRegister\Db\SchemaChangelogMapperInterface::class => \OCA\OpenRegister\Db\SchemaChangelogMapper::class,
		// Lazy: a consumer that never reaches a mapper does not build it (the
		// MagicMapper and its handlers above all). SchemaCatalog stays for code
		// that holds the three mappers already.
		SchemaCatalogInterface::class => LazySchemaCatalog::class,
		\OCA\OpenRegister\Kernel\Contracts\Core\RegisterSchemaCatalogInterface::class => LazySchemaCatalog::class,
		SchemaMapperInterface::class => SchemaMapper::class,
		\OCA\OpenRegister\Db\SchemaRunEntryMapperInterface::class => \OCA\OpenRegister\Db\SchemaRunEntryMapper::class,
		StateHistoryMapperInterface::class => StateHistoryMapper::class,
		\OCA\OpenRegister\Kernel\Contracts\Core\StateHistoryPruningInterface::class => StateHistoryMapper::class,
		\OCA\OpenRegister\Kernel\Contracts\ObjectPropertyHistoryInterface::class => StateHistoryMapper::class,
		TenantUsageMapperInterface::class => TenantUsageMapper::class,
		TranslationMapperInterface::class => TranslationMapper::class,
		\OCA\OpenRegister\Kernel\Contracts\Core\TranslationRowStatusInterface::class => TranslationMapper::class,
		TranslationSourceLanguageBackfillInterface::class => TranslationSourceLanguageBackfill::class,
	];

	/**
	 * Register every binding with the app container.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 *
	 * @spec exclude Container wiring; no behaviour of its own.
	 */
	public static function register(IRegistrationContext $context): void {
		self::bind(context: $context, bindings: self::BINDINGS);
	}//end register()

	/**
	 * Alias each interface of a map to its class; the area mapper registrars bind through this too.
	 *
	 * @param IRegistrationContext              $context  The registration context.
	 * @param array<class-string, class-string> $bindings Interface => class.
	 *
	 * @return void
	 *
	 * @spec exclude Container wiring; no behaviour of its own.
	 */
	public static function bind(IRegistrationContext $context, array $bindings): void {
		ServiceAliases::bind(context: $context, bindings: $bindings);
	}//end bind()
}//end class
