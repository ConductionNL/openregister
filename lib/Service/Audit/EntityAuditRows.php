<?php

/**
 * Builds the audit rows of an edit to a schema, register or organisation.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Audit
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/archive/2026-12-05-history-schema-and-settings-edits-audited/design.md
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
 * Names the entity, the actor, the organisation and the cause on one audit row.
 *
 * @spec openspec/changes/archive/2026-12-05-history-schema-and-settings-edits-audited/design.md
 */
class EntityAuditRows {

	/**
	 * Constructor.
	 *
	 * @param IUserSession $userSession Who made the edit.
	 */
	public function __construct(
		private readonly IUserSession $userSession,
	) {
	}//end __construct()

	/**
	 * Slug, title and version.
	 *
	 * @param Schema|Register|OrganisationInterface $entity The entity.
	 *
	 * @return array{slug: string|null, title: string|null, version: string|null}
	 */
	public function identity(Schema|Register|OrganisationInterface $entity): array {
		if ($entity instanceof OrganisationInterface) {
			$json = self::organisationJson(organisation: $entity);
			return [
				'slug' => self::stringOrNull(value: ($json['slug'] ?? null)),
				'title' => self::stringOrNull(value: ($json['name'] ?? null)),
				'version' => null,
			];
		}

		return ['slug' => $entity->getSlug(), 'title' => $entity->getTitle(), 'version' => $entity->getVersion()];
	}//end identity()

	/**
	 * The row: action, entity, organisation, actor and cause.
	 *
	 * @param AuditedEdit          $edit    The entity and what was done to it.
	 * @param array<string, mixed> $changed The changed block.
	 *
	 * @return AuditTrail
	 */
	public function row(AuditedEdit $edit, array $changed): AuditTrail {
		$cause = (new WriteCause())->current();

		$row = new AuditTrail();
		$row->setUuid(Uuid::v4()->toRfc4122());
		// REQ-HSA-011: configuration history, read apart from record history.
		$row->setCategory(AuditCategory::ADMINISTRATIVE);
		$this->setActor(row: $row);
		$row->setOrganisationId($this->organisationOf(entity: $edit->entity));
		$row->setChanged($changed);
		$row->setCause($cause['cause']);
		$row->setCauseRun($cause['run']);
		$row->setCreated(new DateTime());
		self::nameEntity(row: $row, edit: $edit);

		return $row;
	}//end row()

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
	 * @param AuditTrail $row  The row.
	 * @param AuditedEdit $edit The entity edited and the verb: created, updated or deleted.
	 *
	 * @return void
	 */
	private static function nameEntity(AuditTrail $row, AuditedEdit $edit): void {
		$entity = $edit->entity;
		if ($entity instanceof OrganisationInterface) {
			$row->setAction('organisation.' . $edit->verb);
			return;
		}

		if ($entity instanceof Schema) {
			$row->setAction('schema.' . $edit->verb);
			self::nameSchema(row: $row, schema: $entity);
			return;
		}

		$row->setAction('register.' . $edit->verb);
		$row->setRegister($entity->getId());
		$row->setRegisterUuid($entity->getUuid());
	}//end nameEntity()

	/**
	 * Set the schema the row names.
	 *
	 * @param AuditTrail $row    The row.
	 * @param Schema     $schema The schema edited.
	 *
	 * @return void
	 */
	private static function nameSchema(AuditTrail $row, Schema $schema): void {
		$row->setSchema($schema->getId());
		$row->setSchemaUuid($schema->getUuid());
	}//end nameSchema()

	/**
	 * The organisation a row belongs to: the entity's own, or the organisation itself.
	 *
	 * @param Schema|Register|OrganisationInterface $entity The entity.
	 *
	 * @return string|null
	 */
	private function organisationOf(Schema|Register|OrganisationInterface $entity): ?string {
		if ($entity instanceof OrganisationInterface) {
			return self::stringOrNull(value: (self::organisationJson(organisation: $entity)['uuid'] ?? null));
		}

		return $entity->getOrganisation();
	}//end organisationOf()

	/**
	 * An organisation as it serialises; the Kernel interface exposes nothing else.
	 *
	 * @param OrganisationInterface $organisation The organisation.
	 *
	 * @return array<string, mixed>
	 */
	private static function organisationJson(OrganisationInterface $organisation): array {
		$json = $organisation->jsonSerialize();
		if (is_array($json) === false) {
			return [];
		}

		return $json;
	}//end organisationJson()

	/**
	 * A string, or null for anything else.
	 *
	 * @param mixed $value The value.
	 *
	 * @return string|null
	 */
	private static function stringOrNull(mixed $value): ?string {
		if (is_string($value) === false) {
			return null;
		}

		return $value;
	}//end stringOrNull()
}//end class
