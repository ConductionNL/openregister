<?php

/**
 * The cases panel of one contact, read for the current user.
 *
 * Joins the pieces the contacts leaf's detail surface needs: the contact's
 * links, scoped to the caller's own address books by
 * `ContactService::getObjectsForContact()`; the schema's title as the group
 * heading; and every linked object read with the caller's rights. Grouping,
 * the unreadable count and the read bound are `ContactCasesResolver`'s.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Integration
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/archive/2026-12-06-contacts-leaf-cases-panel/specs/integration-contacts/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Integration;

use OCA\OpenRegister\Db\MagicMapper\MagicObjectFinderInterface;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Service\ContactService;
use Throwable;

/**
 * Reads the cases panel of one contact.
 *
 * @spec openspec/changes/archive/2026-12-06-contacts-leaf-cases-panel/specs/integration-contacts/spec.md
 */
class ContactCasesReader {
	/**
	 * Schema titles by id, so a panel of forty links reads each schema once.
	 *
	 * @var array<string, string>
	 */
	private array $schemaLabels = [];

	/**
	 * Constructor.
	 *
	 * @param ContactService             $contacts The contact's links, scoped to the caller's address books.
	 * @param ContactCasesResolver       $resolver Groups, counts and bounds the rows.
	 * @param MagicObjectFinderInterface $objects  Reads a linked object with the caller's rights.
	 * @param SchemaMapperInterface      $schemas  Names a group by its schema's title.
	 *
	 * @spec openspec/changes/archive/2026-12-06-contacts-leaf-cases-panel/specs/integration-contacts/spec.md
	 */
	public function __construct(
		private readonly ContactService $contacts,
		private readonly ContactCasesResolver $resolver,
		private readonly MagicObjectFinderInterface $objects,
		private readonly SchemaMapperInterface $schemas,
	) {
	}//end __construct()

	/**
	 * The panel for one contact.
	 *
	 * @param string $contactUid The contact's vCard UID.
	 *
	 * @return array{groups:array<int,array<string,mixed>>,unreadable:int,total:int,truncated:bool}
	 *
	 * @spec openspec/changes/archive/2026-12-06-contacts-leaf-cases-panel/specs/integration-contacts/spec.md
	 */
	public function forContact(string $contactUid): array {
		$links = array_map(
			fn (array $link): array => $this->withSchemaLabel(link: $link),
			$this->contacts->getObjectsForContact($contactUid)
		);

		return $this->resolver->panelFor(
			links: $links,
			resolve: fn (string $register, string $schema, string $uuid): ?array => $this->read(uuid: $uuid, linked: ['register' => $register, 'schema' => $schema])
		);
	}//end forContact()

	/**
	 * Name a link's group after its schema's title.
	 *
	 * @param array<string,mixed> $link The link.
	 *
	 * @return array<string,mixed> The link with `schemaLabel` when the schema could be named.
	 */
	private function withSchemaLabel(array $link): array {
		$schemaId = (string)($link['schemaId'] ?? ($link['schema'] ?? ''));
		if ($schemaId === '') {
			return $link;
		}

		if (array_key_exists($schemaId, $this->schemaLabels) === false) {
			$this->schemaLabels[$schemaId] = $this->schemaTitle(schemaId: $schemaId);
		}

		$link['schemaLabel'] = $this->schemaLabels[$schemaId];

		return $link;
	}//end withSchemaLabel()

	/**
	 * The title of a schema, or its id when it has none or cannot be read.
	 *
	 * @param string $schemaId The schema id.
	 *
	 * @return string The heading to group by.
	 */
	private function schemaTitle(string $schemaId): string {
		try {
			$schema = $this->schemas->find($schemaId, _rbac: false, _multitenancy: false);
			$title  = trim((string)($schema->getTitle() ?? ''));
		} catch (Throwable) {
			// A schema that cannot be named keeps its id as the heading.
			return $schemaId;
		}

		if ($title !== '') {
			return $title;
		}

		return $schemaId;
	}//end schemaTitle()

	/**
	 * Read one linked object with the caller's rights.
	 *
	 * A refusal throws, and the resolver counts the row as unreadable.
	 *
	 * @param string                                $uuid   The object's uuid.
	 * @param array{register: string, schema: string} $linked The register and schema ids the link names, for a deep link the object does not fill.
	 *
	 * @return array<string,mixed>|null The object's data with its deep link, or null when it is gone.
	 */
	private function read(string $uuid, array $linked): ?array {
		$object = $this->objects->find($uuid, _rbac: true, _multitenancy: true);
		$data = $object->getObject();
		if ($data === []) {
			return null;
		}

		$data['url'] = sprintf(
			'/apps/openregister/objects/%s/%s/%s',
			(string)($object->getRegister() ?? $linked['register']),
			(string)($object->getSchema() ?? $linked['schema']),
			(string)$object->getUuid()
		);

		return $data;
	}//end read()
}//end class
