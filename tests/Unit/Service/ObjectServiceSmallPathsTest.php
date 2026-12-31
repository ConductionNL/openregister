<?php

/**
 * ObjectService small paths: a non-uuid in upper case, a view-scoped search without a view,
 * a schema without system-owned properties, and the content snippet finder from the container.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

use Exception;
use OCA\OpenRegister\Service\Object\WriteTarget;
use OCA\OpenRegister\Contract\SearchOptions;
use OCA\OpenRegister\Db\MagicMapperInterface;
use OCA\OpenRegister\Dto\DeletionAnalysis;
use OCA\OpenRegister\Kernel\Contracts\ObjectMigration;
use OCA\OpenRegister\Service\Search\SnippetCopyRecords;
use OCA\OpenRegister\Service\Search\SnippetCopyText;
use OCP\AppFramework\Db\DoesNotExistException;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Kernel\Contracts\ChunkMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\FileReadRestrictionInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectFileRecordsInterface;
use OCA\OpenRegister\Kernel\Contracts\RedactionVerdictReaderInterface;
use OCA\OpenRegister\Kernel\Contracts\RegisterSchemaRef;
use OCA\OpenRegister\Service\Object\UtilityHandler;
use OCA\OpenRegister\Exception\ValidationException;
use OCA\OpenRegister\Service\Object\CascadingHandler;
use OCA\OpenRegister\Service\Object\ClientWrite;
use OCA\OpenRegister\Service\Object\DeleteObject;
use OCA\OpenRegister\Service\Object\MergeHandler;
use OCA\OpenRegister\Service\Object\MigrationHandler;
use OCA\OpenRegister\Service\Object\Collaborators\ObjectRemovalServices;
use OCA\OpenRegister\Service\Object\NotSuppliedHandler;
use OCA\OpenRegister\Service\Object\RepeatingGroupValidator;
use OCA\OpenRegister\Service\ObjectService;
use OCA\OpenRegister\Service\Search\ContentSnippetFinder;
use OCP\AppFramework\IAppContainer;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionClass;
use ReflectionMethod;

#[CoversClass(\OCA\OpenRegister\Service\ObjectService::class)]
#[UsesClass(WriteTarget::class)]
#[UsesClass(\OCA\OpenRegister\Contract\SearchOptions::class)]
#[UsesClass(\OCA\OpenRegister\Contract\ObjectSelection::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\ClientWrite::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SystemOwnedProperties::class)]
#[UsesClass(\OCA\OpenRegister\Service\Search\ContentSnippetFinder::class)]
#[UsesClass(\OCA\OpenRegister\Service\Search\SnippetBuilder::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\Collaborators\ObjectRemovalServices::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SampleValidationErrors::class)]
#[UsesClass(\OCA\OpenRegister\Contract\ObjectValidationVerdict::class)]
#[UsesClass(\OCA\OpenRegister\Dto\DeletionAnalysis::class)]
#[UsesClass(\OCA\OpenRegister\Dto\DeletionEffects::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\DeletionGraph\ReadableDeletionAnalysis::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\ObjectMigration::class)]
#[UsesClass(\OCA\OpenRegister\Exception\ValidationException::class)]
#[UsesClass(\OCA\OpenRegister\Service\Geo\GeoJsonGeometryValidator::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\ExplicitRevealRules::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\RegisterSchemaRef::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\StatisticsScope::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\ListQuery::class)]
#[UsesClass(\OCA\OpenRegister\Service\Search\SnippetCopyRecords::class)]
#[UsesClass(\OCA\OpenRegister\Service\Search\SnippetCopyText::class)]
final class ObjectServiceSmallPathsTest extends TestCase {

	/**
	 * An ObjectService without collaborators; the given properties are set.
	 *
	 * @param array<string, mixed> $properties Property values by name
	 *
	 * @return ObjectService
	 */
	private function service(array $properties=[]): ObjectService {
		$service = (new ReflectionClass(ObjectService::class))->newInstanceWithoutConstructor();
		(function (array $properties): void {
			foreach ($properties as $name => $value) {
				$this->{$name} = $value;
			}
		})->call($service, $properties);

		return $service;
	}//end service()

	/**
	 * Invoke a private method.
	 *
	 * @param ObjectService $service The service
	 * @param string        $method  The method
	 * @param array         $args    The arguments
	 *
	 * @return mixed
	 */
	private function call(ObjectService $service, string $method, array $args): mixed {
		return (new ReflectionMethod(ObjectService::class, $method))->invokeArgs($service, $args);
	}//end call()

	/**
	 * An upper-case value that is no uuid is not refused as an upper-case uuid.
	 *
	 * @return void
	 */
	public function testAnUpperCaseNonUuidIsNotRefused(): void {
		$this->assertNull($this->call($this->service(), 'refuseAnUpperCaseUuidForANewObject', ['ZAAK-2026-001', true]));
	}//end testAnUpperCaseNonUuidIsNotRefused()

	/**
	 * A search that must be scoped by a view, naming none, is refused.
	 *
	 * @return void
	 */
	public function testAViewScopedSearchWithoutAViewIsRefused(): void {
		$this->expectException(Exception::class);
		$this->expectExceptionMessage('Refusing a view-scoped search without a view to scope it by.');
		$this->call($this->service(), 'scopeSearchQuery', [['_search' => 'x'], new SearchOptions(viewScopeRequired: true)]);
	}//end testAViewScopedSearchWithoutAViewIsRefused()

	/**
	 * A client save on a schema without system-owned properties has nothing to enforce.
	 *
	 * @return void
	 */
	public function testASchemaWithoutSystemOwnedPropertiesEnforcesNothing(): void {
		$schema = new Schema();
		$schema->setProperties(['title' => ['type' => 'string']]);
		$service = $this->service(['currentSchema' => $schema]);

		$result = (new ClientWrite())->run(
			fn (): mixed => $this->call($service, 'enforceSystemOwned', [['title' => 'a'], ['uuid' => null, 'isCreate' => false]])
		);

		$this->assertNull($result);
	}//end testASchemaWithoutSystemOwnedPropertiesEnforcesNothing()

	/**
	 * The content snippet finder the container builds is used.
	 *
	 * @return void
	 */
	public function testTheContainersSnippetFinderIsUsed(): void {
		$finder = new ContentSnippetFinder(
			new SnippetCopyRecords($this->createMock(ObjectFileRecordsInterface::class), $this->createMock(RedactionVerdictReaderInterface::class)),
			new SnippetCopyText($this->createMock(ChunkMapperInterface::class), $this->createMock(FileReadRestrictionInterface::class)),
			$this->createMock(LoggerInterface::class)
		);
		$container = $this->createMock(IAppContainer::class);
		$container->expects($this->once())->method('get')->with(ContentSnippetFinder::class)->willReturn($finder);

		$this->assertSame($finder, $this->call($this->service(['container' => $container]), 'contentSnippetFinder', []));
	}//end testTheContainersSnippetFinderIsUsed()

	/**
	 * When no stored row matches, an explicit-reveal write keeps the incoming data as it is.
	 *
	 * @return void
	 */
	public function testAMissingStoredRowKeepsTheIncomingData(): void {
		$schema = new Schema();
		$schema->setProperties(['bsn' => ['type' => 'string', 'authorization' => ['reveal' => 'explicit']]]);

		$mapper = $this->createMock(MagicMapperInterface::class);
		$mapper->expects($this->once())->method('find')->willThrowException(new \OCP\AppFramework\Db\DoesNotExistException('gone'));

		$service = $this->service(['currentSchema' => $schema, 'objectMapper' => $mapper]);

		$this->assertSame(['bsn' => '*****6789'], $this->call($service, 'restoreMaskedReveals', [['bsn' => '*****6789'], new WriteTarget(uuid: 'u-1')]));
	}//end testAMissingStoredRowKeepsTheIncomingData()

	/**
	 * When the stored row cannot be read for another reason, the write stops instead of skipping the rules that compare against it.
	 *
	 * @return void
	 */
	public function testAnUnreadableStoredRowStopsTheWrite(): void {
		$schema = new Schema();
		$schema->setProperties(['bsn' => ['type' => 'string', 'authorization' => ['reveal' => 'explicit']]]);

		$mapper = $this->createMock(MagicMapperInterface::class);
		$mapper->expects($this->once())->method('find')->willThrowException(new \RuntimeException('database unavailable'));

		$service = $this->service(['currentSchema' => $schema, 'objectMapper' => $mapper]);

		$this->expectException(\RuntimeException::class);
		$this->call($service, 'restoreMaskedReveals', [['bsn' => '*****6789'], new WriteTarget(uuid: 'u-1')]);
	}//end testAnUnreadableStoredRowStopsTheWrite()

	/**
	 * A migration side whose register or schema does not resolve has no table.
	 *
	 * @return void
	 */
	public function testAnUnresolvedMigrationSideHasNoTable(): void {
		$utility = $this->createMock(UtilityHandler::class);
		$utility->method('normalizeEntity')->willReturn(null);

		$source = $this->call($this->service(['utilityHandler' => $utility]), 'migrationSource', [new RegisterSchemaRef(register: 1, schema: 2)]);

		$this->assertNull($source);
	}//end testAnUnresolvedMigrationSideHasNoTable()

	/**
	 * Not-supplied and repeating-group violations are refused together, in that order.
	 *
	 * @return void
	 */
	public function testDeclaredShapeViolationsAreRefusedTogether(): void {
		$schema = new Schema();
		$schema->setId(3);

		$notSupplied = $this->createMock(NotSuppliedHandler::class);
		$notSupplied->method('validate')->willReturn([['message' => 'Reason missing for "bsn".']]);
		$groups = $this->createMock(RepeatingGroupValidator::class);
		$groups->method('validate')->willReturn([['message' => 'Group "adres" needs a street.']]);

		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('info');

		$service = $this->service(
			['currentSchema' => $schema, 'notSuppliedHandler' => $notSupplied, 'repeatingGroupValidator' => $groups, 'logger' => $logger]
		);

		$this->expectException(ValidationException::class);
		$this->expectExceptionMessage('Reason missing for "bsn". Group "adres" needs a street.');
		$this->call($service, 'enforceDeclaredShapes', [['title' => 'a']]);
	}//end testDeclaredShapeViolationsAreRefusedTogether()

	/**
	 * A deletion analysis without entries reads back as the same verdict, with nothing to redact.
	 *
	 * @return void
	 */
	public function testAnEmptyDeletionAnalysisStaysDeletable(): void {
		$mapper = $this->createMock(MagicMapperInterface::class);
		$mapper->expects($this->never())->method('find');

		$readable = $this->service(['objectMapper' => $mapper])->readableDeletionAnalysis(new DeletionAnalysis(deletable: true));

		$this->assertTrue($readable->deletable);
		$this->assertSame([], $readable->blockers);
		$this->assertSame([], $readable->cascadeTargets);
	}//end testAnEmptyDeletionAnalysisStaysDeletable()

	/**
	 * A migration whose register or schema does not resolve is refused as not found.
	 *
	 * @return void
	 */
	public function testAMigrationBetweenUnresolvedTablesIsRefused(): void {
		$utility = $this->createMock(UtilityHandler::class);
		$utility->method('normalizeEntity')->willReturn(null);

		$this->expectException(DoesNotExistException::class);
		$this->expectExceptionMessage('One or more registers/schemas not found');
		$this->service(['utilityHandler' => $utility])->migrate(
			new ObjectMigration(source: new RegisterSchemaRef(register: 1, schema: 2), target: new RegisterSchemaRef(register: 1, schema: 3), objectIds: ['u-1'], mapping: [])
		);
	}//end testAMigrationBetweenUnresolvedTablesIsRefused()

	/**
	 * A sample that cannot be prepared without a schema is an invalid verdict, not an exception.
	 *
	 * @return void
	 */
	public function testASampleWithoutASchemaIsAnInvalidVerdict(): void {
		$verdict = $this->call($this->service(), 'sampleVerdict', [['title' => 'a'], null]);

		$this->assertFalse($verdict->isValid());
		$this->assertSame(
			[['property' => null, 'message' => 'Schema could not be resolved for this object; provide a valid register/schema.', 'rule' => 'write-rule']],
			$verdict->errors
		);
	}//end testASampleWithoutASchemaIsAnInvalidVerdict()

	/**
	 * A bulk-deleted row without a schema is counted, with its cascade, but names no table pair.
	 *
	 * @return void
	 */
	public function testABulkDeletedRowWithoutSchemaNamesNoPair(): void {
		$delete = $this->createMock(DeleteObject::class);
		$delete->method('getLastCascadeCount')->willReturn(2);

		$service = $this->service(
			[
				'removal' => new ObjectRemovalServices(
					$delete,
					$this->createMock(CascadingHandler::class),
					$this->createMock(MergeHandler::class),
					$this->createMock(MigrationHandler::class)
				),
			]
		);

		$run = ['deleted' => [], 'cascadeCount' => 1, 'pairs' => []];
		(new ReflectionMethod(ObjectService::class, 'recordBulkDeleted'))->invokeArgs($service, [['uuid' => 'u-1', 'schemaId' => '', 'registerId' => '3'], &$run]);

		$this->assertSame(['deleted' => ['u-1'], 'cascadeCount' => 3, 'pairs' => []], $run);
	}//end testABulkDeletedRowWithoutSchemaNamesNoPair()
}//end class
