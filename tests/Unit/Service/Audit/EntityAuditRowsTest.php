<?php

/**
 * Unit tests for EntityAuditRows.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Audit
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Audit;

use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Kernel\Contracts\AuditCategory;
use OCA\OpenRegister\Kernel\Contracts\OrganisationInterface;
use OCA\OpenRegister\Service\Audit\AuditedEdit;
use OCA\OpenRegister\Service\Audit\EntityAuditRows;
use OCA\OpenRegister\Service\WriteCause;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;

/**
 * Tests for EntityAuditRows: the identity of an audited entity and the audit row of an edit.
 */
class EntityAuditRowsTest extends TestCase {

	/**
	 * The rows over a session with this user, or none.
	 *
	 * @param IUser|null $user The signed-in user.
	 *
	 * @return EntityAuditRows
	 */
	private function rows(?IUser $user=null): EntityAuditRows {
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);
		return new EntityAuditRows(userSession: $session);
	}

	/**
	 * An organisation whose serialised form is $json.
	 *
	 * @param mixed $json The serialised form.
	 *
	 * @return OrganisationInterface
	 */
	private function organisation(mixed $json): OrganisationInterface {
		$organisation = $this->createMock(OrganisationInterface::class);
		$organisation->method('jsonSerialize')->willReturn($json);
		return $organisation;
	}

	/**
	 * A schema with an id, uuid, slug, title, version and organisation.
	 *
	 * @return Schema
	 */
	private function schema(): Schema {
		$schema = new Schema();
		$schema->setId(5);
		$schema->setUuid('schema-uuid');
		$schema->setSlug('person');
		$schema->setTitle('Person');
		$schema->setVersion('1.2.0');
		$schema->setOrganisation('org-1');
		return $schema;
	}

	/**
	 * A schema's and a register's identity is their slug, title and version.
	 *
	 * @return void
	 */
	public function testIdentityOfASchemaOrRegister(): void {
		$this->assertSame(['slug' => 'person', 'title' => 'Person', 'version' => '1.2.0'], $this->rows()->identity($this->schema()));

		$register = new Register();
		$register->setSlug('crm');
		$register->setTitle('CRM');
		$register->setVersion('0.1.0');
		$this->assertSame(['slug' => 'crm', 'title' => 'CRM', 'version' => '0.1.0'], $this->rows()->identity($register));
	}

	/**
	 * An organisation's identity is its slug and name, without a version; non-strings read as null.
	 *
	 * @return void
	 */
	public function testIdentityOfAnOrganisation(): void {
		$this->assertSame(
			['slug' => 'acme', 'title' => 'Acme', 'version' => null],
			$this->rows()->identity($this->organisation(['slug' => 'acme', 'name' => 'Acme']))
		);
		$this->assertSame(
			['slug' => null, 'title' => null, 'version' => null],
			$this->rows()->identity($this->organisation(['slug' => 3, 'name' => ['x']]))
		);
		$this->assertSame(
			['slug' => null, 'title' => null, 'version' => null],
			$this->rows()->identity($this->organisation('not an array'))
		);
	}

	/**
	 * A schema edit makes an administrative row naming the schema, the actor and the changes.
	 *
	 * @return void
	 */
	public function testASchemaEditRow(): void {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('alice');
		$user->method('getDisplayName')->willReturn('Alice A.');

		$row = $this->rows($user)->row(new AuditedEdit(entity: $this->schema(), verb: 'updated'), ['title' => ['old' => 'P', 'new' => 'Person']]);

		$this->assertSame('schema.updated', $row->getAction());
		$this->assertSame(AuditCategory::ADMINISTRATIVE, $row->getCategory());
		$this->assertSame(5, $row->getSchema());
		$this->assertSame('schema-uuid', $row->getSchemaUuid());
		$this->assertNull($row->getRegister());
		$this->assertSame('org-1', $row->getOrganisationId());
		$this->assertSame('alice', $row->getUser());
		$this->assertSame('Alice A.', $row->getUserName());
		$this->assertSame(['title' => ['old' => 'P', 'new' => 'Person']], $row->getChanged());
		$this->assertSame(WriteCause::PERSON, $row->getCause());
		$this->assertNull($row->getCauseRun());
		$this->assertMatchesRegularExpression('/^[0-9a-f-]{36}$/', (string) $row->getUuid());
		$this->assertNotNull($row->getCreated());
	}

	/**
	 * A register edit without a signed-in user names the register and the system as actor.
	 *
	 * @return void
	 */
	public function testARegisterEditRowBySystem(): void {
		$register = new Register();
		$register->setId(9);
		$register->setUuid('register-uuid');
		$register->setOrganisation('org-2');

		$row = $this->rows()->row(new AuditedEdit(entity: $register, verb: 'created'), []);

		$this->assertSame('register.created', $row->getAction());
		$this->assertSame(9, $row->getRegister());
		$this->assertSame('register-uuid', $row->getRegisterUuid());
		$this->assertNull($row->getSchema());
		$this->assertSame('org-2', $row->getOrganisationId());
		$this->assertSame('system', $row->getUser());
		$this->assertSame('System', $row->getUserName());
	}

	/**
	 * An organisation edit is owned by the organisation itself.
	 *
	 * @return void
	 */
	public function testAnOrganisationEditRow(): void {
		$row = $this->rows()->row(new AuditedEdit(entity: $this->organisation(['uuid' => 'org-9']), verb: 'deleted'), []);

		$this->assertSame('organisation.deleted', $row->getAction());
		$this->assertSame('org-9', $row->getOrganisationId());
		$this->assertNull($row->getRegister());
		$this->assertNull($row->getSchema());
	}
}
