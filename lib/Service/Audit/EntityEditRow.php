<?php

/**
 * EntityEditRow: the audit row of one schema, register or organisation edit.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Audit
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Audit;

use DateTime;
use OCA\OpenRegister\Db\AuditTrail;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Kernel\Contracts\AuditCategory;
use OCA\OpenRegister\Kernel\Contracts\OrganisationInterface;
use OCA\OpenRegister\Service\WriteCause;
use OCP\IUserSession;
use Symfony\Component\Uid\Uuid;

/**
 * Builds the administrative audit row of one entity edit: the action, the
 * entity it names, the organisation, the actor and the write cause.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Audit
 *
 * @spec openspec/changes/archive/2026-12-05-history-schema-and-settings-edits-audited/design.md
 */
final class EntityEditRow {
	/**
	 * Constructor.
	 *
	 * @param IUserSession $userSession Names the actor: the signed-in user, or the system.
	 */
	public function __construct(
		private readonly IUserSession $userSession,
	) {
	}//end __construct()

	/**
	 * The row: action, entity, organisation, actor and cause.
	 *
	 * The edit carries the verb (created, updated or deleted), the changed block and the organisation id.
	 *
	 * @param Schema|Register|OrganisationInterface $entity The entity.
	 * @param array<string, mixed>                  $edit   The edit: verb, changed and organisation.
	 *
	 * @return AuditTrail
	 *
	 * @spec openspec/changes/archive/2026-12-05-history-schema-and-settings-edits-audited/design.md
	 *
	 * @psalm-param array{verb: string, changed: array<string, mixed>, organisation: string|null} $edit
	 */
	public function of(Schema|Register|OrganisationInterface $entity, array $edit): AuditTrail {
		$cause = (new WriteCause())->current();

		$row = new AuditTrail();
		$row->setUuid(Uuid::v4()->toRfc4122());
		// REQ-HSA-011: configuration history, read apart from record history.
		$row->setCategory(AuditCategory::ADMINISTRATIVE);
		$this->setActor(row: $row);
		$row->setOrganisationId($edit['organisation']);
		$row->setChanged($edit['changed']);
		$row->setCause($cause['cause']);
		$row->setCauseRun($cause['run']);
		$row->setCreated(new DateTime());
		self::nameEntity(row: $row, entity: $entity, verb: $edit['verb']);

		return $row;
	}//end of()

	/**
	 * Set who made the edit: the signed-in user, or the system.
	 *
	 * @param AuditTrail $row The row.
	 *
	 * @return void
	 */
	private function setActor(AuditTrail $row): void {
		$user = $this->userSession->getUser();
		$row->setUser($user?->getUID() ?? 'system');
		$row->setUserName($user?->getDisplayName() ?? 'System');
	}//end setActor()

	/**
	 * Set the row's action, and the schema or register it names, by the kind of entity edited.
	 *
	 * @param AuditTrail                             $row    The row.
	 * @param Schema|Register|OrganisationInterface $entity The entity edited.
	 * @param string                                 $verb   created, updated or deleted.
	 *
	 * @return void
	 */
	private static function nameEntity(AuditTrail $row, Schema|Register|OrganisationInterface $entity, string $verb): void {
		if ($entity instanceof Schema) {
			$row->setAction('schema.' . $verb);
			$row->setSchema($entity->getId());
			$row->setSchemaUuid($entity->getUuid());
			return;
		}

		if ($entity instanceof OrganisationInterface) {
			$row->setAction('organisation.' . $verb);
			return;
		}

		$row->setAction('register.' . $verb);
		$row->setRegister($entity->getId());
		$row->setRegisterUuid($entity->getUuid());
	}//end nameEntity()
}//end class
