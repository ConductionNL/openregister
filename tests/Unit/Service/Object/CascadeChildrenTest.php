<?php

/**
 * Unit tests for CascadeChildren.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Object
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\AuditTrailMapperInterface;
use OCA\OpenRegister\Db\MagicMapperInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\OrganisationMapperInterface;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterSchema;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Dto\DeletionAnalysis;
use OCA\OpenRegister\Exception\ReferentialIntegrityException;
use OCA\OpenRegister\Service\Object\AuditRecording;
use OCA\OpenRegister\Service\Object\CacheHandlerInterface;
use OCA\OpenRegister\Service\Object\CascadeChild;
use OCA\OpenRegister\Service\Object\CascadeChildren;
use OCA\OpenRegister\Service\Object\CascadeScope;
use OCA\OpenRegister\Service\Object\DeleteCaller;
use OCA\OpenRegister\Service\Object\DeleteRowRules;
use OCA\OpenRegister\Service\Object\DeletionAttribution;
use OCA\OpenRegister\Service\Object\DeletionChecks;
use OCA\OpenRegister\Service\Object\DeletionIntegrity;
use OCA\OpenRegister\Service\Object\DeletionRecording;
use OCA\OpenRegister\Service\Object\DeletionRun;
use OCA\OpenRegister\Service\Object\DeletionStore;
use OCA\OpenRegister\Service\Object\PermissionHandlerInterface;
use OCA\OpenRegister\Service\Object\ReferentialIntegrityService;
use OCA\OpenRegister\Service\Object\RefusedDeletion;
use OCA\OpenRegister\Kernel\Contracts\Core\SettingsServiceInterface;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\IDBConnection;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * The children a cascade delete takes along: every id under a cascade property, found in its own table,
 * soft-deleted ones skipped, each one deletable, and a child that cannot be found refuses the whole delete.
 */
final class CascadeChildrenTest extends TestCase {

	/**
	 * The object mapper.
	 *
	 * @var MagicMapperInterface&MockObject
	 */
	private MagicMapperInterface&MockObject $mapper;

	/**
	 * The integrity service.
	 *
	 * @var ReferentialIntegrityService&MockObject
	 */
	private ReferentialIntegrityService&MockObject $integrity;

	/**
	 * The permission handler behind the row rules.
	 *
	 * @var PermissionHandlerInterface&MockObject
	 */
	private PermissionHandlerInterface&MockObject $permissions;

	/**
	 * The table the children live in.
	 *
	 * @var RegisterSchema
	 */
	private RegisterSchema $childTable;

	/**
	 * Make the mocks and the child table.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->mapper      = $this->createMock(MagicMapperInterface::class);
		$this->integrity   = $this->createMock(ReferentialIntegrityService::class);
		$this->permissions = $this->createMock(PermissionHandlerInterface::class);
		$childSchema       = new Schema();
		$childSchema->setSlug('bijlage');
		$this->childTable = new RegisterSchema(register: new Register(), schema: $childSchema);
		$this->integrity->method('cascadePropertyTable')->willReturn($this->childTable);
	}//end setUp()

	/**
	 * The children finder, with or without row rules.
	 *
	 * @param bool $rowRules Whether row rules are wired.
	 *
	 * @return CascadeChildren
	 */
	private function children(bool $rowRules=true): CascadeChildren {
		$rules  = null;
		if ($rowRules === true) {
			$rules = new DeleteRowRules(permissionHandler: $this->permissions, container: $this->createMock(ContainerInterface::class));
		}

		$checks = new DeletionChecks(
			integrity: new DeletionIntegrity(integrity: $this->integrity, db: $this->createMock(IDBConnection::class)),
			rowRules: $rules
		);
		$logger = $this->createMock(LoggerInterface::class);
		$scope  = new CascadeScope(
			checks: $checks,
			recording: new DeletionRecording(
				audit: new AuditRecording(trail: $this->createMock(AuditTrailMapperInterface::class), logger: $logger),
				settingsService: $this->createMock(SettingsServiceInterface::class),
				attribution: new DeletionAttribution(
					userSession: $this->createMock(IUserSession::class),
					organisationMapper: $this->createMock(OrganisationMapperInterface::class),
					logger: $logger
				)
			)
		);

		return new CascadeChildren(
			store: new DeletionStore(objectEntityMapper: $this->mapper, cacheHandler: $this->createMock(CacheHandlerInterface::class)),
			checks: $checks,
			scope: $scope
		);
	}//end children()

	/**
	 * A delete run on root object `root` whose schema has the given properties and whose data is $data.
	 *
	 * @param array<string, mixed> $properties The schema's properties.
	 * @param array<string, mixed> $data       The object's data.
	 * @param bool                 $withTable  Whether the run knows its register and schema.
	 *
	 * @return DeletionRun
	 */
	private static function deletionRun(array $properties, array $data, bool $withTable=true): DeletionRun {
		$object = new ObjectEntity();
		$object->setUuid('root');
		$object->setSchema('5');
		$object->setObject($data);
		$schema = new Schema();
		$schema->setProperties($properties);
		$context = ['object' => $object];
		if ($withTable === true) {
			$context['register'] = new Register();
			$context['schema']   = $schema;
		}

		return new DeletionRun(context: $context, uuid: 'root', caller: new DeleteCaller(userId: 'anna', rbac: false, multitenancy: false));
	}//end run()

	/**
	 * A child object with the given uuid.
	 *
	 * @param string $uuid    The uuid.
	 * @param bool   $deleted Whether it is soft-deleted.
	 *
	 * @return ObjectEntity
	 */
	private static function child(string $uuid, bool $deleted=false): ObjectEntity {
		$child = new ObjectEntity();
		$child->setUuid($uuid);
		if ($deleted === true) {
			$child->setDeleted(['deleted' => '2026-01-01T00:00:00+00:00']);
		}

		return $child;
	}//end child()

	/**
	 * A run without a register and schema has no children to take along.
	 *
	 * @return void
	 */
	public function testARunWithoutATableHasNoChildren(): void {
		$this->mapper->expects($this->never())->method('find');

		$run = self::deletionRun(properties: ['docs' => ['cascade' => true]], data: ['docs' => ['c1']], withTable: false);

		$this->assertSame([], $this->children()->permittedCascadeChildren(run: $run));
	}//end testARunWithoutATableHasNoChildren()

	/**
	 * Only cascade properties count, and blank or non-scalar ids are skipped.
	 *
	 * @return void
	 */
	public function testOnlyUsableIdsUnderCascadePropertiesAreLookedUp(): void {
		$found = [];
		$this->mapper->method('find')->willReturnCallback(
			function (string|int $identifier, ?Register $register, ?Schema $schema, bool $deleted, bool $rbac, bool $tenancy) use (&$found): ObjectEntity {
				$found[] = [$identifier, $schema, $deleted, $rbac, $tenancy];
				return self::child(uuid: 'uuid-' . $identifier);
			}
		);
		$run = self::deletionRun(
			properties: ['docs' => ['cascade' => true], 'owner' => ['cascade' => false], 'tags' => ['type' => 'array'], 'note' => ['cascade' => true]],
			data: ['docs' => ['c1', '', ['nested'], 7], 'owner' => 'o1', 'tags' => ['t1'], 'note' => 'n1']
		);

		$children = $this->children()->permittedCascadeChildren(run: $run);

		$this->assertSame(['uuid-c1', 'uuid-7', 'uuid-n1'], array_keys($children));
		$this->assertContainsOnlyInstancesOf(CascadeChild::class, $children);
		$this->assertSame('docs', $children['uuid-7']->property);
		$this->assertSame('note', $children['uuid-n1']->property);
		$this->assertSame('c1', $found[0][0]);
		$this->assertSame($this->childTable->schema, $found[0][1]);
		$this->assertSame([true, false, false], array_slice($found[0], 2));
	}//end testOnlyUsableIdsUnderCascadePropertiesAreLookedUp()

	/**
	 * A cascade property without a value adds no children.
	 *
	 * @return void
	 */
	public function testAnEmptyCascadePropertyAddsNothing(): void {
		$integrity = $this->createMock(ReferentialIntegrityService::class);
		$integrity->expects($this->never())->method('cascadePropertyTable');
		$this->integrity = $integrity;
		$this->mapper->expects($this->never())->method('find');

		$this->assertSame([], $this->children()->permittedCascadeChildren(run: self::deletionRun(properties: ['docs' => ['cascade' => true]], data: [])));
	}//end testAnEmptyCascadePropertyAddsNothing()

	/**
	 * A soft-deleted child stays where it is.
	 *
	 * @return void
	 */
	public function testASoftDeletedChildIsSkipped(): void {
		$this->mapper->method('find')->willReturnCallback(
			static fn (string|int $identifier): ObjectEntity => self::child(uuid: (string)$identifier, deleted: $identifier === 'gone')
		);
		$this->permissions->expects($this->once())->method('checkPermission');

		$run      = self::deletionRun(properties: ['docs' => ['cascade' => true]], data: ['docs' => ['gone', 'kept']]);
		$children = $this->children()->permittedCascadeChildren(run: $run);

		$this->assertSame(['kept'], array_keys($children));
	}//end testASoftDeletedChildIsSkipped()

	/**
	 * Each child must be deletable by the caller; a refusal stops the delete.
	 *
	 * @return void
	 */
	public function testAChildTheCallerMayNotDeleteRefuses(): void {
		$this->mapper->method('find')->willReturn(self::child(uuid: 'c1'));
		$this->permissions->method('checkPermission')->willThrowException(new RuntimeException('no delete right'));

		$this->expectExceptionMessage('no delete right');
		$this->children()->permittedCascadeChildren(run: self::deletionRun(properties: ['docs' => ['cascade' => true]], data: ['docs' => 'c1']));
	}//end testAChildTheCallerMayNotDeleteRefuses()

	/**
	 * A child that cannot be found refuses the delete as a blocked dependent, and the refusal is logged.
	 *
	 * @return void
	 */
	public function testAMissingChildRefusesTheDelete(): void {
		$this->mapper->method('find')->willThrowException(new DoesNotExistException('gone'));
		$this->integrity->expects($this->once())->method('logRestrictBlock')->with(
			$this->callback(static fn (RefusedDeletion $refused): bool => $refused->objectUuid === 'root' && $refused->schemaId === '5'),
			$this->callback(
				static fn (DeletionAnalysis $analysis): bool => $analysis->deletable === false
					&& $analysis->blockers[0]['property'] === 'docs'
					&& $analysis->blockers[0]['reason'] === 'out_of_scope'
			)
		);

		$this->expectException(ReferentialIntegrityException::class);
		$this->children()->permittedCascadeChildren(run: self::deletionRun(properties: ['docs' => ['cascade' => true]], data: ['docs' => ['c1']]));
	}//end testAMissingChildRefusesTheDelete()

	/**
	 * Without row rules no child can be checked, so the delete is refused rather than cascading unchecked.
	 *
	 * @return void
	 */
	public function testWithoutRowRulesTheDeleteIsRefused(): void {
		$this->mapper->expects($this->never())->method('find');

		$this->expectException(ReferentialIntegrityException::class);
		$run = self::deletionRun(properties: ['docs' => ['cascade' => true]], data: ['docs' => ['c1']]);
		$this->children(rowRules: false)->permittedCascadeChildren(run: $run);
	}//end testWithoutRowRulesTheDeleteIsRefused()

	/**
	 * Without a table for the cascade property the delete is refused.
	 *
	 * @return void
	 */
	public function testWithoutAChildTableTheDeleteIsRefused(): void {
		$integrity = $this->createMock(ReferentialIntegrityService::class);
		$integrity->method('cascadePropertyTable')->willReturn(null);
		$this->integrity = $integrity;
		$this->mapper->expects($this->never())->method('find');

		$this->expectException(ReferentialIntegrityException::class);
		$this->children()->permittedCascadeChildren(run: self::deletionRun(properties: ['docs' => ['cascade' => true]], data: ['docs' => ['c1']]));
	}//end testWithoutAChildTableTheDeleteIsRefused()
}//end class
