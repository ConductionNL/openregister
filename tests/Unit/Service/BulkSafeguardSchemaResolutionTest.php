<?php

/**
 * A bulk row whose schema could not be loaded must not be written unchecked.
 *
 * `applyBulkSafeguards()` enforces per-row RBAC against the row's schema. When
 * no schema resolves it has nothing to enforce against, and it used to let the
 * row through — the same branch that legitimately passes a malformed row on to
 * the downstream prep so it can produce a proper "invalid" error.
 *
 * Those two cases were indistinguishable because the resolver swallowed every
 * `\Throwable` into a bare `null`. A transient failure loading the schema the
 * caller NAMED therefore silently disabled the RBAC gate for the whole batch,
 * while the write still went ahead: the single-schema fast path re-resolves
 * `$schema` downstream and never consults the safeguard's opinion. That is the
 * fail-open shape gate-8 (unsafe-auth-resolver) exists to catch — the caller
 * reading "could not resolve" as "nothing to check".
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

use OCA\OpenRegister\Db\AuditTrailMapper;
use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Service\Object\BulkRowChecks;
use OCA\OpenRegister\Service\Object\BulkSaveReporting;
use OCA\OpenRegister\Service\Object\BulkSaveSession;
use OCA\OpenRegister\Service\Object\BulkSaveStores;
use OCA\OpenRegister\Service\Object\PermissionHandler;
use OCA\OpenRegister\Service\Object\SaveObject;
use OCA\OpenRegister\Service\Object\SafeguardBatchRun;
use OCA\OpenRegister\Service\Object\SaveObjects;
use OCA\OpenRegister\Kernel\Contracts\Value\BulkBatchDefaults;
use OCA\OpenRegister\Service\Object\ValidateObject;
use OCA\OpenRegister\Service\OrganisationService;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IGroupManager;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionMethod;

/**
 * The bulk safeguard's behaviour when the default schema cannot be resolved.
 */
#[CoversClass(\OCA\OpenRegister\Service\Object\SaveObjects::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\BulkSafeguardRun::class)]
#[UsesClass(\OCA\OpenRegister\Service\AnonymousEvaluationContext::class)]
#[UsesClass(\OCA\OpenRegister\Service\SystemOperationContext::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaCatalog::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\PropertyAuthorization::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\BulkBatchDefaults::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\BulkRowChecks::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\BulkSaveReporting::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\BulkSaveSession::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\BulkSaveStores::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SafeguardBatchRun::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SafeguardRejection::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\PermissionAsk::class)]
#[UsesClass(\OCA\OpenRegister\Contract\BulkBatchDefaults::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\StatisticsScope::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\ListQuery::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\ObjectUpdateOptions::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\PermissionCheckOptions::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
class BulkSafeguardSchemaResolutionTest extends TestCase {

	/**
	 * The schema store, mocked.
	 *
	 * @var SchemaMapper&MockObject
	 */
	private SchemaMapper&MockObject $schemaMapper;

	/**
	 * The per-row RBAC gate, mocked.
	 *
	 * @var PermissionHandler&MockObject
	 */
	private PermissionHandler&MockObject $permissionHandler;

	/**
	 * The service under test.
	 *
	 * @var SaveObjects
	 */
	private SaveObjects $service;

	/**
	 * Build the service over mocked collaborators.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		// The schema cache is STATIC, so a schema cached by an earlier test in
		// the same process would resolve here and the throw would never happen.
		SaveObjects::clearSchemaCache();

		$this->schemaMapper = $this->createMock(SchemaMapper::class);
		$this->permissionHandler = $this->createMock(PermissionHandler::class);

		$this->service = new SaveObjects(
			stores: new BulkSaveStores(catalog: new \OCA\OpenRegister\Db\SchemaCatalog(registers: $this->createMock(RegisterMapper::class), schemas: $this->schemaMapper, tables: $this->createMock(MagicMapper::class)), saveHandler: $this->createMock(SaveObject::class)),
			session: new BulkSaveSession(userSession: $this->createMock(IUserSession::class), organisationService: $this->createMock(OrganisationService::class), groupManager: $this->createMock(IGroupManager::class)),
			reporting: new BulkSaveReporting(logger: $this->createMock(LoggerInterface::class), eventDispatcher: $this->createMock(IEventDispatcher::class), auditTrailMapper: $this->createMock(AuditTrailMapper::class)),
			checks: new BulkRowChecks(permissionHandler: $this->permissionHandler, validateHandler: $this->createMock(ValidateObject::class))
		);

	}//end setUp()

	/**
	 * Invoke the private safeguard and return `[passedRows, result]`.
	 *
	 * @param array $objects The raw rows.
	 * @param Schema|string|int|null $schema The call-level schema argument.
	 *
	 * @return array{0: array, 1: array} The rows that passed, and the accumulator.
	 */
	private function runSafeguards(array $objects, Schema|string|int|null $schema): array {
		$result = [
			'invalid' => [],
			'errors' => [],
			'statistics' => ['invalid' => 0, 'errors' => 0],
		];

		$method = new ReflectionMethod(SaveObjects::class, 'applyBulkSafeguards');
		$method->setAccessible(true);

		$batch  = new SafeguardBatchRun(objects: $objects, defaults: new BulkBatchDefaults(null, $schema), flags: ['rbac' => true, 'validation' => false], result: $result);
		$passed = $method->invokeArgs($this->service, [$batch]);
		$result = $batch->result;

		return [$passed, $result];
	}//end runSafeguards()

	/**
	 * THE SECURITY PROPERTY. A schema the caller named but that cannot be
	 * loaded means the RBAC gate could not run — so the row is REFUSED, not
	 * waved through.
	 *
	 * Both halves are asserted: the row must not reach the writer, and the
	 * permission check must not have silently been skipped-and-forgotten.
	 *
	 * @return void
	 */
	public function testARowIsRefusedWhenItsNamedSchemaCannotBeResolved(): void {
		$this->schemaMapper->method('find')
			->willThrowException(new \RuntimeException('transient database failure'));

		// The gate never gets the chance to run — that is exactly the problem
		// being fixed, so the refusal must come from the safeguard itself.
		$this->permissionHandler->expects($this->never())->method('hasPermission');

		[$passed, $result] = $this->runSafeguards([['title' => 'smuggled']], 'zaak');

		$this->assertSame([], $passed, 'a row whose permissions could not be checked must not be written');
		$this->assertSame(1, $result['statistics']['invalid']);
		$this->assertStringContainsString(
			'Schema could not be resolved',
			$result['invalid'][0]['error']
		);

	}//end testARowIsRefusedWhenItsNamedSchemaCannotBeResolved()

	/**
	 * The positive control on the OTHER side of the same branch: a genuine
	 * mixed-schema batch (the caller named no schema at all) still passes its
	 * rows through to the downstream prep, which is where a malformed row gets
	 * its proper "invalid" shape. Without this, the refusal above is equally
	 * satisfied by rejecting everything schema-less.
	 *
	 * @return void
	 */
	public function testAMixedSchemaBatchIsStillPassedThrough(): void {
		$this->schemaMapper->expects($this->never())->method('find');

		[$passed, $result] = $this->runSafeguards([['title' => 'mixed']], null);

		$this->assertCount(1, $passed);
		$this->assertSame(0, $result['statistics']['invalid']);

	}//end testAMixedSchemaBatchIsStillPassedThrough()

	/**
	 * And the ordinary path is untouched: a schema that DOES resolve reaches
	 * the per-row RBAC gate, and a row the gate allows is written.
	 *
	 * @return void
	 */
	public function testAResolvableSchemaStillReachesTheRbacGate(): void {
		$schema = new Schema();
		$schema->setId(7);
		$schema->setSlug('zaak');

		$this->schemaMapper->method('find')->willReturn($schema);
		$this->permissionHandler->expects($this->once())
			->method('hasPermission')
			->willReturn(true);

		[$passed, $result] = $this->runSafeguards([['title' => 'legitimate']], 'zaak');

		$this->assertCount(1, $passed);
		$this->assertSame(0, $result['statistics']['invalid']);

	}//end testAResolvableSchemaStillReachesTheRbacGate()

	/**
	 * The gate is still the gate: a resolvable schema whose permission check
	 * says no rejects the row.
	 *
	 * @return void
	 */
	public function testAResolvableSchemaStillRefusesADeniedRow(): void {
		$schema = new Schema();
		$schema->setId(8);
		$schema->setSlug('zaak');

		$this->schemaMapper->method('find')->willReturn($schema);
		$this->permissionHandler->method('hasPermission')->willReturn(false);

		[$passed, $result] = $this->runSafeguards([['title' => 'denied']], 'zaak');

		$this->assertSame([], $passed);
		$this->assertSame(1, $result['statistics']['invalid']);

	}//end testAResolvableSchemaStillRefusesADeniedRow()

	/**
	 * #5144: in a mixed-schema batch (no call-level schema) a row whose own
	 * `@self.schema` names a schema that cannot be loaded is refused while
	 * RBAC applies, instead of passing without the permission gate.
	 *
	 * @return void
	 */
	public function testAMixedBatchRowNamingAnUnloadableSchemaIsRefused(): void {
		$this->schemaMapper->method('find')
			->willThrowException(new \RuntimeException('transient database failure'));
		$this->permissionHandler->expects($this->never())->method('hasPermission');

		[$passed, $result] = $this->runSafeguards([['@self' => ['schema' => 'zaak'], 'title' => 'smuggled'], ['title' => 'no schema named']], null);

		$this->assertCount(1, $passed, 'only the row that names no schema passes on to the downstream prep');
		$this->assertSame('no schema named', $passed[0]['title']);
		$this->assertSame(1, $result['statistics']['invalid']);
		$this->assertStringContainsString('could not be loaded', $result['invalid'][0]['error']);

	}//end testAMixedBatchRowNamingAnUnloadableSchemaIsRefused()
}//end class
