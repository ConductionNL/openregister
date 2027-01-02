<?php

/**
 * The schemas a reader's notification preferences are enumerated from.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Notification
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Notifications\Service\Notification;

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\ActiveOrganisationReaderInterface;

/**
 * Reads the schemas a reader's notifications come from: the active organisation's, and those
 * of the reader's other organisations.
 *
 * @spec openspec/specs/notificatie-engine/spec.md#requirement-the-effective-preference-merges-schema-group-and-user-and-names-the-layer-req-nrg-002
 */
final class ReadableNotificationSchemas {

	/**
	 * Constructor.
	 *
	 * @param SchemaMapperInterface                  $schemaMapper  Mapper used to enumerate accessible schemas.
	 * @param ActiveOrganisationReaderInterface|null $organisations The reader's memberships; null lists the active organisation's schemas only.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly SchemaMapperInterface $schemaMapper,
		private readonly ?ActiveOrganisationReaderInterface $organisations = null,
	) {
	}//end __construct()

	/**
	 * The schemas a reader's notifications come from.
	 *
	 * The active organisation's schemas (multitenancy on), plus those of the
	 * reader's other organisations: an app's schemas belong to the
	 * organisation that imported them, and a member acting in another of
	 * their organisations still gets those notifications. Never another
	 * organisation's rows.
	 *
	 * @return array{schemas: array<int, Schema>, activeIds: array<int, true>} The schemas, and the ids of the active organisation's.
	 *
	 * @throws \Throwable When the schemas cannot be read; the caller decides what that means.
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md#requirement-the-effective-preference-merges-schema-group-and-user-and-names-the-layer-req-nrg-002
	 */
	public function read(): array {
		$schemas   = $this->schemaMapper->findAll();
		$activeIds = [];
		foreach ($schemas as $schema) {
			$activeIds[(int)$schema->getId()] = true;
		}

		return ['schemas' => array_merge($schemas, $this->memberOrganisationSchemas()), 'activeIds' => $activeIds];
	}//end read()

	/**
	 * The schemas the reader's other organisations hold, beyond the active one's.
	 *
	 * An app's schemas belong to the organisation that imported them, so a
	 * reader acting in another of their organisations would otherwise see an
	 * empty list. Only organisations the reader is a member of count (and rows
	 * held by no organisation); never another organisation's rows.
	 *
	 * @return array<int, Schema> The extra schemas.
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md#requirement-the-effective-preference-merges-schema-group-and-user-and-names-the-layer-req-nrg-002
	 */
	private function memberOrganisationSchemas(): array {
		if ($this->organisations === null) {
			return [];
		}

		$members = array_fill_keys($this->organisations->memberOrganisationUuids(), true);
		if ($members === []) {
			return [];
		}

		return $this->schemasOwnedBy(members: $members);
	}//end memberOrganisationSchemas()

	/**
	 * Every schema, across tenants, that has no organisation or belongs to one of these.
	 *
	 * @param array<string, true> $members The member organisation uuids, as keys.
	 *
	 * @return array<int, Schema>
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md#requirement-the-effective-preference-merges-schema-group-and-user-and-names-the-layer-req-nrg-002
	 */
	private function schemasOwnedBy(array $members): array {
		$extra = [];
		foreach ($this->schemaMapper->findAll(_multitenancy: false) as $schema) {
			$organisation = trim((string)($schema->getOrganisation() ?? ''));
			if ($organisation === '' || isset($members[$organisation]) === true) {
				$extra[] = $schema;
			}
		}

		return $extra;
	}//end schemasOwnedBy()
}//end class
