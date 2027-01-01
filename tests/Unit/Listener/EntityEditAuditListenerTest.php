<?php

/**
 * Each schema and register event reaches the auditor with the right action.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/audit-trail-immutable/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Listener;

use OCA\OpenRegister\Db\AuditTrail;
use OCA\OpenRegister\Db\AuditTrailMapperInterface;
use OCA\OpenRegister\Db\Organisation;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Event\OrganisationCreatedEvent;
use OCA\OpenRegister\Kernel\Contracts\OrganisationInterface;
use OCA\OpenRegister\Event\OrganisationDeletedEvent;
use OCA\OpenRegister\Event\OrganisationUpdatedEvent;
use OCA\OpenRegister\Event\RegisterCreatedEvent;
use OCA\OpenRegister\Event\RegisterDeletedEvent;
use OCA\OpenRegister\Event\RegisterUpdatedEvent;
use OCA\OpenRegister\Event\SchemaCreatedEvent;
use OCA\OpenRegister\Event\SchemaDeletedEvent;
use OCA\OpenRegister\Event\SchemaUpdatedEvent;
use OCA\OpenRegister\Listener\EntityEditAuditListener;
use OCA\OpenRegister\Service\Audit\EntityEditAuditor;
use OCA\OpenRegister\Service\WriteCause;
use OCA\OpenRegister\Service\CauseFrame;
use OCP\EventDispatcher\Event;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

#[CoversClass(\OCA\OpenRegister\Listener\EntityEditAuditListener::class)]
#[UsesClass(\OCA\OpenRegister\Service\Audit\EntityEditAuditor::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\AuditRowWriter::class)]
#[UsesClass(\OCA\OpenRegister\Service\WriteCause::class)]
#[UsesClass(\OCA\OpenRegister\Service\CauseFrame::class)]
#[UsesClass(\OCA\OpenRegister\Db\AuditTrail::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register::class)]
#[UsesClass(\OCA\OpenRegister\Event\AbstractSchemaEvent::class)]
#[UsesClass(\OCA\OpenRegister\Event\AbstractRegisterEvent::class)]
#[UsesClass(\OCA\OpenRegister\Event\SchemaUpdatedEvent::class)]
#[UsesClass(\OCA\OpenRegister\Event\RegisterUpdatedEvent::class)]
#[UsesClass(\OCA\OpenRegister\Db\Organisation::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register\RegisterJson::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register\RegisterSchemaIds::class)]
#[UsesClass(\OCA\OpenRegister\Event\AbstractOrganisationEvent::class)]
#[UsesClass(\OCA\OpenRegister\Event\OrganisationUpdatedEvent::class)]
#[UsesClass(\OCA\OpenRegister\Search\Db\View::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\PropertySourceConfigShape::class)]
#[UsesClass(\OCA\OpenRegister\Event\OrganisationCreatedEvent::class)]
#[UsesClass(\OCA\OpenRegister\Event\OrganisationDeletedEvent::class)]
#[UsesClass(\OCA\OpenRegister\Event\RegisterCreatedEvent::class)]
#[UsesClass(\OCA\OpenRegister\Event\RegisterDeletedEvent::class)]
#[UsesClass(\OCA\OpenRegister\Event\SchemaCreatedEvent::class)]
#[UsesClass(\OCA\OpenRegister\Event\SchemaDeletedEvent::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\Organisation\OrganisationJson::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\Schema\SchemaJson::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Audit\AuditedEdit::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Audit\AuditedValue::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Audit\EditedValue::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Audit\EntityAuditRows::class)]
final class EntityEditAuditListenerTest extends TestCase {

	/**
	 * The rows the audit trail received.
	 *
	 * @var array<int, AuditTrail>
	 */
	private array $written = [];

	protected function tearDown(): void {
		(new WriteCause())->reset();
	}

	/**
	 * The listener over a recording trail, with no session user.
	 *
	 * @return EntityEditAuditListener
	 */
	private function listener(): EntityEditAuditListener {
		$mapper = $this->createMock(AuditTrailMapperInterface::class);
		$mapper->method('insertAuditTrails')->willReturnCallback(
			function (array $entries): array {
				array_push($this->written, ...$entries);
				return $entries;
			}
		);

		return new EntityEditAuditListener(
			new EntityEditAuditor($mapper, $this->createMock(IUserSession::class), $this->createMock(LoggerInterface::class))
		);
	}

	private static function schema(string $title): Schema {
		$schema = new Schema();
		$schema->setId(7);
		$schema->setSlug('meldingen');
		$schema->setTitle($title);
		return $schema;
	}

	private static function register(string $title): Register {
		$register = new Register();
		$register->setId(4);
		$register->setSlug('zaken');
		$register->setTitle($title);
		return $register;
	}

	public function testEachEventWritesOneRowWithItsAction(): void {
		$listener = $this->listener();
		$listener->handle(new SchemaCreatedEvent(self::schema('A')));
		$listener->handle(new SchemaUpdatedEvent(self::schema('B'), self::schema('A')));
		$listener->handle(new SchemaDeletedEvent(self::schema('B')));
		$listener->handle(new RegisterCreatedEvent(self::register('A')));
		$listener->handle(new RegisterUpdatedEvent(self::register('B'), self::register('A')));
		$listener->handle(new RegisterDeletedEvent(self::register('B')));
		$listener->handle(new Event());
		$this->assertSame(
			['schema.created', 'schema.updated', 'schema.deleted', 'register.created', 'register.updated', 'register.deleted'],
			array_map(fn (AuditTrail $row): ?string => $row->getAction(), $this->written)
		);
		$this->assertSame([['path' => 'title', 'old' => 'A', 'new' => 'B']], $this->written[1]->getChanged()['fields']);
		$this->assertSame('system', $this->written[0]->getUser());
	}

	/**
	 * A DELETED RECORD TYPE IS TRACEABLE: an administrator deleting a schema
	 * leaves one schema.deleted row that names the administrator and the
	 * schema's slug and title.
	 *
	 * @return void
	 * @spec openspec/specs/enhanced-audit-trail/spec.md#scenario-a-deleted-record-type-is-traceable
	 */
	public function testAnAdministratorDeletingASchemaIsNamedWithTheSchema(): void {
		$admin = $this->createMock(IUser::class);
		$admin->method('getUID')->willReturn('beheerder');
		$admin->method('getDisplayName')->willReturn('Beheerder Gemeente');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($admin);
		$mapper = $this->createMock(AuditTrailMapperInterface::class);
		$mapper->method('insertAuditTrails')->willReturnCallback(
			function (array $entries): array {
				array_push($this->written, ...$entries);
				return $entries;
			}
		);
		$listener = new EntityEditAuditListener(new EntityEditAuditor($mapper, $session, $this->createMock(LoggerInterface::class)));

		$schema = new Schema();
		$schema->setId(12);
		$schema->setUuid('uuid-oude-meldingen');
		$schema->setSlug('oude-meldingen');
		$schema->setTitle('Oude meldingen');
		$listener->handle(new SchemaDeletedEvent($schema));

		$this->assertCount(1, $this->written);
		$row = $this->written[0];
		$this->assertSame('schema.deleted', $row->getAction());
		$this->assertSame('beheerder', $row->getUser());
		$this->assertSame('Beheerder Gemeente', $row->getUserName());
		$this->assertSame(12, $row->getSchema());
		$this->assertSame('oude-meldingen', $row->getChanged()['slug']);
		$this->assertSame('Oude meldingen', $row->getChanged()['title']);
	}

	public function testTheRowNamesTheCauseOfTheWrite(): void {
		$listener = $this->listener();
		(new WriteCause())->runAs(
			new CauseFrame(cause: WriteCause::IMPORT, run: 'run-42'),
			fn () => $listener->handle(new RegisterDeletedEvent(self::register('A')))
		);
		$this->assertSame('import', $this->written[0]->getCause());
		$this->assertSame('run-42', $this->written[0]->getCauseRun());
	}

	/**
	 * A configuration import that changes a schema's `required` list writes schema.updated naming the import and its run.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/audit-trail-immutable/spec.md#scenario-an-import-names-itself-as-the-cause
	 */
	public function testAnImportThatChangesRequiredNamesItselfAsTheCause(): void {
		$before = self::schema('Zaak');
		$before->setRequired(['omschrijving']);
		$after = self::schema('Zaak');
		$after->setRequired(['omschrijving', 'zaaktype']);

		$listener = $this->listener();
		(new WriteCause())->runAs(
			new CauseFrame(cause: WriteCause::IMPORT, run: 'import-run-7'),
			fn () => $listener->handle(new SchemaUpdatedEvent($after, $before))
		);

		$this->assertCount(1, $this->written);
		$row = $this->written[0];
		$this->assertSame('schema.updated', $row->getAction());
		$this->assertSame('import', $row->getCause());
		$this->assertSame('import-run-7', $row->getCauseRun());
		$this->assertContains('required', array_column($row->getChanged()['fields'], 'path'));
	}

	/**
	 * A real organisation entity.
	 *
	 * @param string $name The organisation's name.
	 *
	 * @return Organisation
	 */
	private static function organisation(string $name): Organisation {
		$organisation = new Organisation();
		$organisation->setId(3);
		$organisation->setUuid('9f1c2d3e-0000-4000-8000-000000000003');
		$organisation->setSlug('gemeente-noord');
		$organisation->setName($name);
		return $organisation;
	}

	/**
	 * Renaming an organisation writes one row, organisation.updated, with the old and new name.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/audit-trail-immutable/spec.md
	 */
	public function testAnOrganisationRenameWritesOneRow(): void {
		$this->listener()->handle(new OrganisationUpdatedEvent(self::organisation('Gemeente Noordstad'), self::organisation('Gemeente Noord')));

		$this->assertCount(1, $this->written);
		$row = $this->written[0];
		$this->assertSame('organisation.updated', $row->getAction());
		$this->assertSame('9f1c2d3e-0000-4000-8000-000000000003', $row->getOrganisationId());
		$this->assertSame('gemeente-noord', $row->getChanged()['slug']);
		$this->assertSame([['path' => 'name', 'old' => 'Gemeente Noord', 'new' => 'Gemeente Noordstad']], $row->getChanged()['fields']);
		$this->assertArrayNotHasKey('versionBefore', $row->getChanged());
	}

	/**
	 * An organisation created by a repair step names that cause; an unchanged save writes nothing; a delete writes one row.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/audit-trail-immutable/spec.md
	 */
	public function testAnOrganisationCreatedByRepairNamesItsCause(): void {
		$listener = $this->listener();
		(new WriteCause())->runAs(
			new CauseFrame(cause: WriteCause::MIGRATION, run: 'repair-7'),
			fn () => $listener->handle(new OrganisationCreatedEvent(self::organisation('Gemeente Noord')))
		);
		$listener->handle(new OrganisationUpdatedEvent(self::organisation('Gemeente Noord'), self::organisation('Gemeente Noord')));
		$listener->handle(new OrganisationDeletedEvent(self::organisation('Gemeente Noord')));

		$this->assertSame(['organisation.created', 'organisation.deleted'], array_map(fn (AuditTrail $row): ?string => $row->getAction(), $this->written));
		$this->assertSame('migration', $this->written[0]->getCause());
		$this->assertSame('repair-7', $this->written[0]->getCauseRun());
		$this->assertSame(['slug' => 'gemeente-noord', 'title' => 'Gemeente Noord', 'version' => null, 'properties' => []], $this->written[0]->getChanged());
		$this->assertSame(64, strlen($this->written[1]->getChanged()['sha256']));
	}

	/**
	 * The organisation events carry the Core interface; an implementation that is not the
	 * stored entity has no audit identity, so it writes nothing rather than failing.
	 *
	 * @return void
	 */
	public function testAnOrganisationThatIsNotTheEntityWritesNothing(): void {
		$other    = $this->createMock(OrganisationInterface::class);
		$listener = $this->listener();
		$listener->handle(new OrganisationCreatedEvent($other));
		$listener->handle(new OrganisationUpdatedEvent($other, self::organisation('Gemeente Noord')));
		$listener->handle(new OrganisationDeletedEvent($other));

		$this->assertSame([], $this->written);
	}
}
