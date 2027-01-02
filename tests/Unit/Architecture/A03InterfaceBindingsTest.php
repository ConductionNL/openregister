<?php

/**
 * MagicMapperInterface is the union of small role interfaces, each bound to MagicMapper.
 *
 * A caller that needs one role of the mapper types against that role. Each role
 * is aliased to MagicMapper in DbRegistrar, so every role resolves to the one
 * shared mapper instance; a missing alias is a runtime 500 that no other unit
 * test sees, so this test pins the binding, the split and the callers.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Architecture
 *
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Architecture;

use OCA\OpenRegister\Db\DbRegistrar;
use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\MagicMapper\MagicRbacPredicateInterface;
use OCA\OpenRegister\Db\MagicMapper\MagicOrganisationBoundaryInterface;
use OCA\OpenRegister\Db\MagicMapper\MagicColumnDriftInterface;
use OCA\OpenRegister\Db\MagicMapper\MagicDecimalWideningInterface;
use OCA\OpenRegister\Db\MagicMapper\MagicFolderLookupInterface;
use OCA\OpenRegister\Db\MagicMapper\MagicMultiTableSearchInterface;
use OCA\OpenRegister\Db\MagicMapper\MagicTrashListingInterface;
use OCA\OpenRegister\Db\MagicMapper\MagicTrashPageInterface;
use OCA\OpenRegister\Db\MagicMapper\MagicUuidReaderInterface;
use OCA\OpenRegister\Db\MagicMapper\MagicEntityDeletionInterface;
use OCA\OpenRegister\Db\MagicMapper\MagicBulkDeletionInterface;
use OCA\OpenRegister\Db\MagicMapper\MagicObjectFinderInterface;
use OCA\OpenRegister\Db\MagicMapper\MagicEntityLockInterface;
use OCA\OpenRegister\Db\MagicMapper\MagicLockClaimInterface;
use OCA\OpenRegister\Db\MagicMapper\MagicObjectSearchInterface;
use OCA\OpenRegister\Db\MagicMapper\MagicFacetsInterface;
use OCA\OpenRegister\Db\MagicMapper\MagicSearchCountsInterface;
use OCA\OpenRegister\Db\MagicMapper\MagicSearchListingInterface;
use OCA\OpenRegister\Db\MagicMapper\MagicBulkWriterInterface;
use OCA\OpenRegister\Db\MagicMapper\MagicEntityWriterInterface;
use OCA\OpenRegister\Db\MagicMapper\MagicObjectEntityWriterInterface;
use OCA\OpenRegister\Db\MagicMapper\MagicTableRowWriterInterface;
use OCA\OpenRegister\Db\MagicMapper\MagicRelationReaderInterface;
use OCA\OpenRegister\Db\MagicMapper\MagicSlugStoreInterface;
use OCA\OpenRegister\Db\MagicMapper\MagicSlugLookupInterface;
use OCA\OpenRegister\Db\MagicMapper\MagicSlugScanInterface;
use OCA\OpenRegister\Db\MagicMapper\MagicStatisticsInterface;
use OCA\OpenRegister\Db\MagicMapper\MagicTableLocatorInterface;
use OCA\OpenRegister\Db\MagicMapper\MagicTableMappingInterface;
use OCA\OpenRegister\Db\MagicMapper\MagicTablePresenceInterface;
use OCA\OpenRegister\Db\MagicMapper\MagicMetadataColumnRepairInterface;
use OCA\OpenRegister\Db\MagicMapper\MagicQueryAccessInterface;
use OCA\OpenRegister\Db\MagicMapper\MagicTableCacheInterface;
use OCA\OpenRegister\Db\MagicMapper\MagicTableIndexesInterface;
use OCA\OpenRegister\Db\MagicMapper\MagicTableLifecycleInterface;
use OCA\OpenRegister\Db\MagicMapper\MagicTableRowReaderInterface;
use OCA\OpenRegister\Db\MagicMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectReaderInterface;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;

#[CoversNothing]
final class A03InterfaceBindingsTest extends TestCase {

	/**
	 * The app's lib directory.
	 *
	 * @var string
	 */
	private const LIB = __DIR__ . '/../../../lib';

	/**
	 * The role interfaces MagicMapperInterface extends.
	 *
	 * @var list<class-string>
	 */
	private const ROLES = [
		MagicRbacPredicateInterface::class,
		MagicOrganisationBoundaryInterface::class,
		MagicColumnDriftInterface::class,
		MagicDecimalWideningInterface::class,
		MagicFolderLookupInterface::class,
		MagicMultiTableSearchInterface::class,
		MagicTrashListingInterface::class,
		MagicTrashPageInterface::class,
		MagicUuidReaderInterface::class,
		MagicEntityDeletionInterface::class,
		MagicBulkDeletionInterface::class,
		MagicObjectFinderInterface::class,
		MagicEntityLockInterface::class,
		MagicLockClaimInterface::class,
		MagicFacetsInterface::class,
		MagicSearchCountsInterface::class,
		MagicSearchListingInterface::class,
		MagicBulkWriterInterface::class,
		MagicEntityWriterInterface::class,
		MagicObjectEntityWriterInterface::class,
		MagicTableRowWriterInterface::class,
		MagicRelationReaderInterface::class,
		MagicSlugLookupInterface::class,
		MagicSlugScanInterface::class,
		MagicStatisticsInterface::class,
		MagicTablePresenceInterface::class,
		MagicTableMappingInterface::class,
		MagicMetadataColumnRepairInterface::class,
		MagicQueryAccessInterface::class,
		MagicTableCacheInterface::class,
		MagicTableIndexesInterface::class,
		MagicTableLifecycleInterface::class,
		MagicTableRowReaderInterface::class,
	];

	/**
	 * Callers under lib/ that type against one role instead of MagicMapperInterface.
	 *
	 * @var array<string, class-string>
	 */
	private const CALLERS = [
		'Command/MagicTableSelection.php' => MagicTableLocatorInterface::class,
		'Controller/Support/CalculationsControllerServices.php' => MagicTableRowReaderInterface::class,
		'Controller/ContentReportController.php' => MagicObjectFinderInterface::class,
		'Controller/Support/RelationObjectResolver.php' => MagicObjectFinderInterface::class,
		'Controller/TranslationController.php' => MagicObjectFinderInterface::class,
		'Files/Service/TextExtraction/ObjectHandler.php' => MagicObjectFinderInterface::class,
		'Listener/UniqueConstraintListener.php' => MagicObjectSearchInterface::class,
		'Notifications/BackgroundJob/ScheduledRuleRun.php' => MagicObjectFinderInterface::class,
		'Notifications/Service/EmailService.php' => ObjectReaderInterface::class,
		'Search/BackgroundJob/ReportRenderJob.php' => MagicTableRowReaderInterface::class,
		'Search/Controller/ReportsController.php' => MagicObjectFinderInterface::class,
		'Service/Calculation/TemporalCalculationSweepService.php' => MagicTableRowReaderInterface::class,
		'Service/Configuration/ObjectChangePreview.php' => MagicObjectFinderInterface::class,
		'Service/File/FilePublishingHandler.php' => MagicObjectFinderInterface::class,
		'Service/File/ManagedFileOwnerLookup.php' => MagicObjectFinderInterface::class,
		'Service/File/ReadFileHandler.php' => MagicObjectFinderInterface::class,
		'Service/Hinge/InheritedGeoCollector.php' => MagicObjectFinderInterface::class,
		'Service/Hinge/LensResolver.php' => MagicObjectFinderInterface::class,
		'Service/Lifecycle/LifecycleFinalStateResolver.php' => MagicObjectFinderInterface::class,
		'Service/Object/FacetCalculation.php' => MagicObjectSearchInterface::class,
		'Service/Object/GetObject.php' => MagicObjectFinderInterface::class,
		'Service/Object/ObjectSlugBackfillService.php' => MagicSlugStoreInterface::class,
		'Service/Object/ObjectSlugBackfillWriter.php' => MagicSlugStoreInterface::class,
		'Service/Object/SaveObject/ComputedFieldHandler.php' => MagicObjectFinderInterface::class,
		'Service/Object/SaveObject/InverseWriteBack.php' => MagicObjectFinderInterface::class,
		'Service/Object/SaveObject/LifecycleSeed.php' => MagicObjectFinderInterface::class,
		'Service/Object/SaveObject/ObjectSlugStore.php' => MagicSlugStoreInterface::class,
		'Service/Object/SaveObject/ReferenceExistence.php' => MagicObjectFinderInterface::class,
		'Service/Object/ValidateObject.php' => MagicObjectSearchInterface::class,
		'Service/ObjectSource/ViewObjectSourceProvider.php' => MagicTableRowReaderInterface::class,
		'Service/Relation/RelationGraphService.php' => MagicObjectFinderInterface::class,
		'Service/Rules/RuleTrialService.php' => MagicTableRowReaderInterface::class,
		'Service/Search/SearchDictionaryProvider.php' => MagicObjectSearchInterface::class,
		'Service/Vocabulary/ConceptRepository.php' => MagicObjectSearchInterface::class,
	];

	/**
	 * One case per role interface.
	 *
	 * @return array<string, array{class-string}>
	 */
	public static function roles(): array {
		$cases = [];
		foreach (self::ROLES as $role) {
			$cases[$role] = [$role];
		}

		return $cases;
	}//end roles()

	/**
	 * One case per caller that moved to a role.
	 *
	 * @return array<string, array{string, class-string}>
	 */
	public static function callers(): array {
		$cases = [];
		foreach (self::CALLERS as $file => $role) {
			$cases[$file] = [$file, $role];
		}

		return $cases;
	}//end callers()

	/**
	 * The role is an interface MagicMapperInterface extends and MagicMapper implements.
	 *
	 * @param class-string $role The role interface.
	 *
	 * @return void
	 */
	#[DataProvider('roles')]
	public function testTheRoleIsPartOfTheMapper(string $role): void {
		$this->assertTrue(interface_exists($role), $role . ' exists');
		$this->assertContains($role, class_implements(MagicMapperInterface::class));
		$this->assertContains($role, class_implements(MagicMapper::class));
	}//end testTheRoleIsPartOfTheMapper()

	/**
	 * The role is bound to MagicMapper in DbRegistrar, so it resolves to the shared mapper.
	 *
	 * @param class-string $role The role interface.
	 *
	 * @return void
	 */
	#[DataProvider('roles')]
	public function testTheRoleIsBound(string $role): void {
		$this->assertArrayHasKey($role, DbRegistrar::bindings());
		$this->assertSame(MagicMapper::class, DbRegistrar::bindings()[$role]);
	}//end testTheRoleIsBound()

	/**
	 * Every method of MagicMapperInterface is declared by exactly one role, and by none of its own;
	 * methods only a Core contract under Kernel\Contracts declares are left out.
	 *
	 * @return void
	 */
	public function testTheRolesPartitionTheInterface(): void {
		$declared = [];
		foreach (self::ROLES as $role) {
			foreach ((new ReflectionClass($role))->getMethods() as $method) {
				$this->assertSame($role, $method->getDeclaringClass()->getName(), $method->getName() . ' is declared once');
				$declared[] = $method->getName();
			}
		}

		$all = array_map(
			static fn (ReflectionMethod $method): string => $method->getName(),
			(new ReflectionClass(MagicMapperInterface::class))->getMethods()
		);

		// The Core contracts under Kernel\Contracts (ObjectReaderFindInterface and its kin)
		// are not mapper roles: a method only they declare is not part of the partition.
		$contractOnly = [];
		foreach ((new ReflectionClass(MagicMapperInterface::class))->getInterfaceNames() as $interface) {
			if (str_starts_with($interface, 'OCA\\OpenRegister\\Kernel\\Contracts\\') === false) {
				continue;
			}

			foreach ((new ReflectionClass($interface))->getMethods() as $method) {
				if (in_array($method->getName(), $declared, true) === false) {
					$contractOnly[] = $method->getName();
				}
			}
		}

		$all = array_values(array_diff($all, $contractOnly));
		sort($declared);
		sort($all);
		$this->assertSame($all, $declared);
		$this->assertCount(count($all), array_unique($declared));
	}//end testTheRolesPartitionTheInterface()

	/**
	 * A caller that moved to a role names that role and no longer names MagicMapperInterface.
	 *
	 * @param string       $file The caller, relative to lib/.
	 * @param class-string $role The role it types against.
	 *
	 * @return void
	 */
	#[DataProvider('callers')]
	public function testTheCallerTypesAgainstItsRole(string $file, string $role): void {
		$source = (string) file_get_contents(self::LIB . '/' . $file);
		$this->assertStringContainsString('use ' . $role . ';', $source);
		$this->assertStringNotContainsString('MagicMapperInterface', $source);
	}//end testTheCallerTypesAgainstItsRole()
}//end class
