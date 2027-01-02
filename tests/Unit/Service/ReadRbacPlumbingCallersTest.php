<?php

/**
 * Plumbing callers read register and schema definitions without the reader's role.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/authorization-rbac/spec.md#requirement-no-dormant-solr-era-rbac-bypass-on-the-read-path
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Once the mappers check the read role in find(), a service that reads a definition only to serve
 * another operation must say so with `_rbac: false`. This reads the source of those services and
 * fails when one of their find() calls goes back to the default.
 */
final class ReadRbacPlumbingCallersTest extends TestCase {

	/**
	 * The services whose definition reads are plumbing, relative to the app root.
	 *
	 * @spec openspec/specs/authorization-rbac/spec.md#requirement-no-dormant-solr-era-rbac-bypass-on-the-read-path
	 *
	 * @return array<string, array{0: string}>
	 */
	public static function plumbingFiles(): array {
		$files = [
			"lib/Db/MagicMapper.php" => ["lib/Db/MagicMapper.php"],
			"lib/Files/Service/FileSidebarService.php" => ["lib/Files/Service/FileSidebarService.php"],
			"lib/Files/Service/TextExtraction/ObjectHandler.php" => ["lib/Files/Service/TextExtraction/ObjectHandler.php"],
			"lib/Notifications/Service/GraphQL/SubscriptionService.php" => ["lib/Notifications/Service/GraphQL/SubscriptionService.php"],
			"lib/Notifications/Service/Notification/AnnotationNotificationDispatcher.php" => [
				"lib/Notifications/Service/Notification/AnnotationNotificationDispatcher.php",
			],
			"lib/Search/Service/Geo/GeoFenceLocator.php" => ["lib/Search/Service/Geo/GeoFenceLocator.php"],
			"lib/Search/Service/RegisterSchemaLookup.php" => ["lib/Search/Service/RegisterSchemaLookup.php"],
			"lib/Service/Archival/DestructionListRepository.php" => ["lib/Service/Archival/DestructionListRepository.php"],
			"lib/Service/Archival/MdtoMappingResolver.php" => ["lib/Service/Archival/MdtoMappingResolver.php"],
			"lib/Service/Archival/ObjectArchivalAnnotation.php" => ["lib/Service/Archival/ObjectArchivalAnnotation.php"],
			"lib/Service/Archival/PendingDestructionLists.php" => ["lib/Service/Archival/PendingDestructionLists.php"],
			"lib/Service/Archival/RecordWithSchemaReader.php" => ["lib/Service/Archival/RecordWithSchemaReader.php"],
			"lib/Service/AuthorizationAuditService.php" => ["lib/Service/AuthorizationAuditService.php"],
			"lib/Service/BulkJob/BulkJobExecutor.php" => ["lib/Service/BulkJob/BulkJobExecutor.php"],
			"lib/Service/Calculation/CalculationRematerialiser.php" => ["lib/Service/Calculation/CalculationRematerialiser.php"],
			"lib/Service/ContactMatchFormatter.php" => ["lib/Service/ContactMatchFormatter.php"],
			"lib/Service/Deletion/DeletedObjectAuthorizer.php" => ["lib/Service/Deletion/DeletedObjectAuthorizer.php"],
			"lib/Service/File/FolderManagementHandler.php" => ["lib/Service/File/FolderManagementHandler.php"],
			"lib/Service/Flow/Nodes/TriggerCalendarNode.php" => ["lib/Service/Flow/Nodes/TriggerCalendarNode.php"],
			"lib/Service/Gdpr/Erasure/ErasureSchemaResolver.php" => ["lib/Service/Gdpr/Erasure/ErasureSchemaResolver.php"],
			"lib/Service/Handoff/HandoffAuditWriter.php" => ["lib/Service/Handoff/HandoffAuditWriter.php"],
			"lib/Service/Handoff/HandoffAvailability.php" => ["lib/Service/Handoff/HandoffAvailability.php"],
			"lib/Service/Handoff/HandoffService.php" => ["lib/Service/Handoff/HandoffService.php"],
			"lib/Service/Integration/BuiltinProviders/LinkedTaskCreator.php" => ["lib/Service/Integration/BuiltinProviders/LinkedTaskCreator.php"],
			"lib/Service/Interaction/SubstantiveChangeEvaluator.php" => ["lib/Service/Interaction/SubstantiveChangeEvaluator.php"],
			"lib/Service/Lifecycle/AutoTransitionDecider.php" => ["lib/Service/Lifecycle/AutoTransitionDecider.php"],
			"lib/Service/Lifecycle/LifecycleActionListing.php" => ["lib/Service/Lifecycle/LifecycleActionListing.php"],
			"lib/Service/Lifecycle/SchemaReading.php" => ["lib/Service/Lifecycle/SchemaReading.php"],
			"lib/Service/Lifecycle/TransitionEventScope.php" => ["lib/Service/Lifecycle/TransitionEventScope.php"],
			"lib/Service/Merge/MergeSchemaConfig.php" => ["lib/Service/Merge/MergeSchemaConfig.php"],
			"lib/Service/Query/RelatedRowNames.php" => ["lib/Service/Query/RelatedRowNames.php"],
			"lib/Service/RegisterScopedSchemaResolver.php" => ["lib/Service/RegisterScopedSchemaResolver.php"],
			"lib/Service/Registry/RegistryUpdateTargetGuard.php" => ["lib/Service/Registry/RegistryUpdateTargetGuard.php"],
			"lib/Service/Rules/AdministeredValidationEnforcer.php" => ["lib/Service/Rules/AdministeredValidationEnforcer.php"],
			"lib/Service/Schema/SchemaRevalidationService.php" => ["lib/Service/Schema/SchemaRevalidationService.php"],
			"lib/Service/SchemaMagicTables.php" => ["lib/Service/SchemaMagicTables.php"],
			"lib/Service/Schemas/ReferenceFilterOperandGuard.php" => ["lib/Service/Schemas/ReferenceFilterOperandGuard.php"],
		];

		return $files;
	}//end plumbingFiles()

	/**
	 * Every register or schema find() in a plumbing service passes the flag, in the call or on the lines after it.
	 *
	 * @param string $file The service file.
	 *
	 * @spec openspec/specs/authorization-rbac/spec.md#requirement-no-dormant-solr-era-rbac-bypass-on-the-read-path
	 *
	 * @return void
	 */
	#[DataProvider('plumbingFiles')]
	public function testEveryDefinitionReadPassesTheFlag(string $file): void {
		$source = (string) file_get_contents(dirname(__DIR__, 3) . '/' . $file);
		$this->assertNotSame(expected: "", actual: $source);

		$calls = preg_match_all('/(registerMapper|schemaMapper)->find\(/', $source, $matches, PREG_OFFSET_CAPTURE);
		$this->assertGreaterThan(minimum: 0, actual: $calls);

		foreach ($matches[0] as [$text, $offset]) {
			$window = substr($source, $offset, 260);
			$this->assertStringContainsString(
				needle: '_rbac: false',
				haystack: $window,
				message: 'A find() in ' . $file . ' reads with the default role check.'
			);
		}
	}//end testEveryDefinitionReadPassesTheFlag()
}//end class
