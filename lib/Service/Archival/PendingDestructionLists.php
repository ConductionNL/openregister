<?php

/**
 * OpenRegister PendingDestructionLists
 *
 * The records already on a destruction list that is still under review or
 * awaiting approval, read from the register and schema the archival settings
 * keep destruction lists in.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Archival
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/retention-management/spec.md#requirement-the-system-must-generate-destruction-lists-via-a-background-job
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Archival;

use OCA\OpenRegister\Db\MagicMapper\MagicListRequest;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\RegisterSchema;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCA\OpenRegister\Service\RetentionRules;
use OCA\OpenRegister\Service\RetentionStores;

/**
 * Reads the destruction lists still pending and the records on them.
 *
 * @spec openspec/specs/retention-management/spec.md#requirement-the-system-must-generate-destruction-lists-via-a-background-job
 */
final class PendingDestructionLists {
	/**
	 * Bundle the collaborators.
	 *
	 * @param RetentionStores $stores The object, schema and register mappers.
	 * @param RetentionRules  $rules  The archival settings.
	 */
	public function __construct(
		private readonly RetentionStores $stores,
		private readonly RetentionRules $rules,
	) {
	}//end __construct()

	/**
	 * The UUIDs of the records on a pending destruction list, each once.
	 *
	 * @param array{register: mixed, schema: mixed} $ids The destruction-list register and schema, from {@see ids()}.
	 *
	 * @return string[]
	 *
	 * @throws \Exception When the lists cannot be read.
	 *
	 * @spec openspec/specs/retention-management/spec.md#requirement-the-system-must-generate-destruction-lists-via-a-background-job
	 */
	public function listedUuids(array $ids): array {
		return array_unique($this->uuidsOn(lists: $this->pending(ids: $ids)));
	}//end listedUuids()

	/**
	 * The register and schema the archival settings keep destruction lists in.
	 *
	 * @return array{register: mixed, schema: mixed}|null Null when either is not configured.
	 *
	 * @spec openspec/specs/retention-management/spec.md#requirement-the-system-must-generate-destruction-lists-via-a-background-job
	 */
	public function ids(): ?array {
		$settings = $this->rules->settingsHandler->getArchivalSettingsOnly();

		$registerId = $settings['destructionListRegister'] ?? null;
		$schemaId = $settings['destructionListSchema'] ?? null;

		if ($registerId === null || $schemaId === null) {
			return null;
		}

		return ['register' => $registerId, 'schema' => $schemaId];
	}//end ids()

	/**
	 * The destruction lists still under review or awaiting approval.
	 *
	 * @param array{register: mixed, schema: mixed} $ids The destruction-list register and schema.
	 *
	 * @return array The lists.
	 */
	private function pending(array $ids): array {
		// Plumbing read: serves another operation, not returned to the reader (register-schema-read-rbac).
		$register = $this->stores->registerMapper->find((int)$ids['register'], _rbac: false);
		// Plumbing read: serves another operation, not returned to the reader (register-schema-read-rbac).
		$schema = $this->stores->schemaMapper->find((int)$ids['schema'], _rbac: false);

		// `status`, NOT `object->status`. MagicSearchHandler compares the
		// filter key against the schema's OWN property names, and anything
		// it does not recognise becomes `1 = 0` rather than an error, so
		// this query returned an empty list on every run. The exclusion it
		// feeds is "objects already on a pending destruction list", which
		// means every sweep re-listed objects that were already awaiting
		// approval, and nothing said so.
		return $this->stores->objectMapper->findAllListed(
			request: new MagicListRequest(
				table: new RegisterSchema(register: $register, schema: $schema),
				query: ListQuery::unbounded(filters: ['status' => ['in_review', 'approved', 'awaiting_second_approval']])
			)
		);
	}//end pending()

	/**
	 * The UUIDs of every object entry on the given destruction lists, in list order.
	 *
	 * @param ObjectEntity[] $lists The destruction lists
	 *
	 * @return string[] The UUIDs, duplicates included
	 */
	private function uuidsOn(array $lists): array {
		$uuids = [];
		foreach ($lists as $list) {
			foreach (($list->getObject()['objects'] ?? []) as $obj) {
				if (($obj['uuid'] ?? null) !== null) {
					$uuids[] = $obj['uuid'];
				}
			}
		}

		return $uuids;
	}//end uuidsOn()
}//end class
