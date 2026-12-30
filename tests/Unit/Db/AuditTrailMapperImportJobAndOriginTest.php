<?php

/**
 * An audit row names the import job that made the change and an automatic transition, and the table takes audit rows only.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Db
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db;

use InvalidArgumentException;
use OCA\OpenRegister\Db\AuditTrail\AuditTrailMapperServices;
use OCA\OpenRegister\Db\AuditTrailMapper;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Kernel\Contracts\Compliance\AuditProcessContextInterface;
use OCA\OpenRegister\Tests\Support\MigratedSqliteDatabase;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\NullLogger;

/**
 * AuditTrailMapper::createAuditTrail() on the migrated audit table.
 */
#[CoversClass(\OCA\OpenRegister\Db\AuditTrailMapper::class)]
#[UsesClass(\OCA\OpenRegister\Db\AuditTrailPayloadHelper::class)]
#[UsesClass(\OCA\OpenRegister\Db\AuditTrail\AuditTrailMapperServices::class)]
#[UsesClass(\OCA\OpenRegister\Db\AuditTrail\AuditedChange::class)]
#[UsesClass(\OCA\OpenRegister\Service\AnonymousEvaluationContext::class)]
#[UsesClass(\OCA\OpenRegister\Service\Audit\ActingAgentAttribution::class)]
#[UsesClass(\OCA\OpenRegister\Service\Audit\ActingAgentContext::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\AuditCategory::class)]
#[UsesClass(\OCA\OpenRegister\Service\Audit\AuditRowAttribution::class)]
#[UsesClass(\OCA\OpenRegister\Service\Audit\AuditTrailCollaborators::class)]
#[UsesClass(\OCA\OpenRegister\Service\Audit\AuditTrailAttributionFactories::class)]
#[UsesClass(\OCA\OpenRegister\Service\Audit\AuditTrailContainerReads::class)]
#[UsesClass(\OCA\OpenRegister\Service\Audit\OrganisationContextAttribution::class)]
#[UsesClass(\OCA\OpenRegister\Service\Audit\PurposeAttribution::class)]
#[UsesClass(\OCA\OpenRegister\Service\Audit\TokenAttribution::class)]
#[UsesClass(\OCA\OpenRegister\Service\OrganisationContext::class)]
#[UsesClass(\OCA\OpenRegister\Service\SystemOperationContext::class)]
#[UsesClass(\OCA\OpenRegister\Service\WriteCause::class)]
#[UsesClass(\OCA\OpenRegister\Db\AuditTrail::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register::class)]
#[UsesClass(\OCA\OpenRegister\Tests\Support\MigratedSqliteDatabase::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[UsesClass(\OCA\OpenRegister\Db\AuditTrail\AuditedChangeDetails::class)]
final class AuditTrailMapperImportJobAndOriginTest extends TestCase {

	private const IMPORT_JOB = '3f9b2c1e-8d4a-4b6e-9c0f-1a2b3c4d5e6f';

	private const OWN_JOB = '7c1d2e3f-4a5b-4c6d-8e9f-0a1b2c3d4e5f';

	/**
	 * The migrated database the mapper writes to.
	 *
	 * @var MigratedSqliteDatabase
	 */
	private MigratedSqliteDatabase $database;

	/**
	 * Set up the migrated audit table.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->database = new MigratedSqliteDatabase($this, ['openregister_audit_trails']);
	}//end setUp()

	/**
	 * A mapper signed in as `beheerder`, whose container answers only the given process context.
	 *
	 * @param AuditProcessContextInterface|null $context The process context, null for none registered.
	 *
	 * @return AuditTrailMapper
	 */
	private function mapper(?AuditProcessContextInterface $context = null): AuditTrailMapper {
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			static function (string $id) use ($context): mixed {
				if ($id === AuditProcessContextInterface::class && $context !== null) {
					return $context;
				}

				throw new \RuntimeException('not registered: ' . $id);
			}
		);

		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('beheerder');
		$user->method('getDisplayName')->willReturn('Beheerder');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);
		$request = $this->createMock(IRequest::class);
		$request->method('getId')->willReturn('req-1');
		$request->method('getRemoteAddress')->willReturn('127.0.0.1');

		return new AuditTrailMapper($this->database->idbConnection(), new AuditTrailMapperServices($container, new NullLogger(), $session, $request));
	}//end mapper()

	/**
	 * A zaak object with the given status, optionally carrying its own import job.
	 *
	 * @param string      $status    The status.
	 * @param string|null $importJob The import job it carries.
	 *
	 * @return ObjectEntity
	 */
	private static function zaak(string $status, ?string $importJob = null): ObjectEntity {
		$object = new ObjectEntity();
		$object->setId(7);
		$object->setUuid('a1b2c3d4-0000-4000-8000-000000000007');
		$object->setRegister('1');
		$object->setSchema('2');
		$object->setObject(['status' => $status]);
		$object->setImportJobId($importJob);

		return $object;
	}//end zaak()

	/**
	 * The stored rows, oldest first.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function rows(): array {
		return $this->database->connection()->fetchAllAssociative('SELECT * FROM openregister_audit_trails ORDER BY id');
	}//end rows()

	/**
	 * A change made while an import runs names that import job; the object's own job wins; a cleared job names none.
	 *
	 * @return void
	 */
	public function testARowNamesTheImportJobThatMadeTheChange(): void {
		$mapper = $this->mapper();
		$this->assertNull($mapper->getRequestImportJobId());

		$mapper->setRequestImportJobId(self::IMPORT_JOB);
		$this->assertSame(self::IMPORT_JOB, $mapper->getRequestImportJobId());
		$mapper->createAuditTrail(old: self::zaak('nieuw'), new: self::zaak('in behandeling'));
		$mapper->createAuditTrail(old: self::zaak('in behandeling'), new: self::zaak('afgerond', self::OWN_JOB));

		$mapper->setRequestImportJobId(null);
		$this->assertNull($mapper->getRequestImportJobId());
		$mapper->createAuditTrail(old: self::zaak('afgerond'), new: self::zaak('heropend'));

		$this->assertSame([self::IMPORT_JOB, self::OWN_JOB, null], array_column($this->rows(), 'import_job_id'));
	}//end testARowNamesTheImportJobThatMadeTheChange()

	/**
	 * A transition the process made on its own is marked as automatic in the row's changes.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function testAnAutomaticTransitionIsMarkedInTheChanges(): void {
		$context = $this->createMock(AuditProcessContextInterface::class);
		$context->method('automaticTransition')->willReturn('termijn-verstreken');

		$this->mapper($context)->createAuditTrail(old: self::zaak('in behandeling'), new: self::zaak('verlopen'));
		$this->mapper()->createAuditTrail(old: self::zaak('verlopen'), new: self::zaak('heropend'));

		$rows = $this->rows();
		$this->assertSame('termijn-verstreken', json_decode((string) $rows[0]['changed'], true)['automaticTransition'] ?? null);
		$this->assertArrayNotHasKey('automaticTransition', json_decode((string) $rows[1]['changed'], true), 'a person\'s change carries no marker');
	}//end testAnAutomaticTransitionIsMarkedInTheChanges()

	/**
	 * The audit table takes audit rows only: any other entity is refused before anything is written.
	 *
	 * @return void
	 */
	public function testTheTableRefusesAnyOtherEntity(): void {
		try {
			$this->mapper()->insert(new Register());
			$this->fail('a register was written to the audit table');
		} catch (InvalidArgumentException $e) {
			$this->assertSame('The audit trail table holds AuditTrail rows only, got ' . Register::class . '.', $e->getMessage());
		}

		$this->assertSame([], $this->rows());
	}//end testTheTableRefusesAnyOtherEntity()
}//end class
