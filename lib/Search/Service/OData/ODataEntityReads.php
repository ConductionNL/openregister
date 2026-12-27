<?php

/**
 * ODataEntityReads — the read rules behind the OData documents and pages.
 *
 * Decides whether a schema may be read and whether its declared purpose
 * (doelbinding) is accepted, and passes every row through the property-level
 * read rules and the explicit-reveal mask before `$select` picks its columns.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Search\Service\OData
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-provide-an-odata-v4-endpoint-for-external-bi-tool-integration
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Service\OData;

use DateTimeInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Kernel\Contracts\ReadPurposeRefusalReaderInterface;
use Throwable;

/**
 * The read rules of {@see ODataService} and the row shaping they feed.
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-provide-an-odata-v4-endpoint-for-external-bi-tool-integration
 */
final class ODataEntityReads {

	/**
	 * Maps a schema onto its CSDL entity type.
	 *
	 * @var ODataEntityTypes
	 */
	private readonly ODataEntityTypes $types;

	/**
	 * Constructor.
	 *
	 * @param ODataReadRules $rules The schema and property read rules, the mask and the purpose guard.
	 */
	public function __construct(
		private readonly ODataReadRules $rules,
	) {
		$this->types = new ODataEntityTypes();
	}//end __construct()

	/**
	 * The CSDL entity type of one entity set, for the `$metadata` document.
	 *
	 * @param string $name   The entity set name.
	 * @param Schema $schema The schema of the entity set.
	 *
	 * @return string The `EntityType` element.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-provide-an-odata-v4-endpoint-for-external-bi-tool-integration
	 */
	public function entityType(string $name, Schema $schema): string {
		return $this->types->entityType(name: $name, schema: $schema);
	}//end entityType()

	/**
	 * Whether the caller may read the schema's objects.
	 *
	 * @param Schema $schema The schema.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-provide-an-odata-v4-endpoint-for-external-bi-tool-integration
	 */
	public function mayRead(Schema $schema): bool {
		try {
			$this->rules->permissions->checkPermission($schema, 'read');
		} catch (Throwable $e) {
			return false;
		}

		return true;
	}//end mayRead()

	/**
	 * Refuse the read when the schema needs a declared purpose (doelbinding) the request does not carry.
	 *
	 * @param Register $register The register.
	 * @param Schema   $schema   The schema.
	 *
	 * @return void
	 *
	 * @throws ODataRefusal When the purpose is refused.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-provide-an-odata-v4-endpoint-for-external-bi-tool-integration
	 */
	public function enforcePurpose(Register $register, Schema $schema): void {
		if ($this->rules->purposeGuard === null) {
			return;
		}

		try {
			$this->rules->purposeGuard->enforce(register: $register, schema: $schema);
		} catch (ReadPurposeRefusalReaderInterface $refusal) {
			throw ODataRefusal::purpose(refusal: $refusal);
		}
	}//end enforcePurpose()

	/**
	 * Whether the schema's declared purpose (doelbinding), if any, is accepted for this request.
	 *
	 * @param Register $register The register.
	 * @param Schema   $schema   The schema.
	 *
	 * @return bool True when no purpose guard applies or the guard allows the pair.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-provide-an-odata-v4-endpoint-for-external-bi-tool-integration
	 */
	public function allowsPurpose(Register $register, Schema $schema): bool {
		return $this->rules->purposeGuard === null || $this->rules->purposeGuard->allows(register: $register, schema: $schema) === true;
	}//end allowsPurpose()

	/**
	 * One row's readable record, masked, and its metadata.
	 *
	 * @param Schema $schema The schema of the entity set.
	 * @param mixed  $item   A search result: an ObjectEntity or a serialised row.
	 *
	 * @return array{0: array<string, mixed>, 1: array<string, mixed>} The record and its metadata.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-provide-an-odata-v4-endpoint-for-external-bi-tool-integration
	 */
	public function record(Schema $schema, mixed $item): array {
		$readable = fn (array $probe): array => $this->rules->propertyRbac->filterReadableProperties($schema, $probe);
		[$data, $meta] = $this->recordAndMeta(item: $item, readable: $readable);

		return [$this->rules->masks->masked(schema: $schema, object: $data), $meta];
	}//end record()

	/**
	 * The metadata columns of a row that OData exposes, dates as ISO 8601; `id` is the entity key, not metadata.
	 *
	 * @param array<string, mixed> $meta       The row's metadata.
	 * @param ODataQueryTranslator $translator Knows which names are metadata.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-provide-an-odata-v4-endpoint-for-external-bi-tool-integration
	 */
	public function metadataOf(array $meta, ODataQueryTranslator $translator): array {
		$columns = [];
		foreach ($meta as $key => $value) {
			if ($key === 'id' || $translator->isMetadata(name: $key) === false) {
				continue;
			}

			if ($value instanceof DateTimeInterface) {
				$value = $value->format(DateTimeInterface::ATOM);
			}

			$columns[$key] = $value;
		}

		return $columns;
	}//end metadataOf()

	/**
	 * The entity with only its id and the `$select`ed names it has; the whole entity without a `$select`.
	 *
	 * @param array<string, mixed> $entity The entity.
	 * @param list<string>|null    $select The selected names, null for all.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-provide-an-odata-v4-endpoint-for-external-bi-tool-integration
	 */
	public function selected(array $entity, ?array $select): array {
		if ($select === null) {
			return $entity;
		}

		$picked = ['id' => $entity['id']];
		foreach ($select as $name) {
			if (array_key_exists($name, $entity) === true) {
				$picked[$name] = $entity[$name];
			}
		}

		return $picked;
	}//end selected()

	/**
	 * The readable record and the metadata of one search result row.
	 *
	 * @param mixed    $item     An ObjectEntity, or a row array with an `@self` block.
	 * @param callable $readable Filters a record to the properties the caller may read.
	 *
	 * @return array{0: array<string, mixed>, 1: array<string, mixed>} The record and its metadata.
	 */
	private function recordAndMeta(mixed $item, callable $readable): array {
		if ($item instanceof ObjectEntity === true) {
			return self::entityRecord(item: $item, readable: $readable);
		}

		$row = [];
		if (is_array($item) === true) {
			$row = $item;
		}

		$data = $readable($row);
		unset($data['@self']);
		return [$data, self::rowMeta(row: $row)];
	}//end recordAndMeta()

	/**
	 * The readable record and the metadata of an ObjectEntity search result.
	 *
	 * @param ObjectEntity $item     The object.
	 * @param callable     $readable Filters a record to the properties the caller may read.
	 *
	 * @return array{0: array<string, mixed>, 1: array<string, mixed>} The record and its metadata.
	 */
	private static function entityRecord(ObjectEntity $item, callable $readable): array {
		$meta = [
			'id' => $item->getUuid(),
			'created' => $item->getCreated(),
			'updated' => $item->getUpdated(),
			'owner' => $item->getOwner(),
			'organisation' => $item->getOrganisation(),
		];

		return [$item->filterAsRecord(data: $item->getObject(), filter: $readable), $meta];
	}//end entityRecord()

	/**
	 * The metadata of a serialised row, read from its `@self` block.
	 *
	 * @param array<string, mixed> $row The serialised row.
	 *
	 * @return array<string, mixed> id, created, updated, owner and organisation.
	 */
	private static function rowMeta(array $row): array {
		$self = [];
		if (is_array(($row['@self'] ?? null)) === true) {
			$self = $row['@self'];
		}

		return [
			'id' => ($self['id'] ?? $self['uuid'] ?? $row['id'] ?? null),
			'created' => ($self['created'] ?? null),
			'updated' => ($self['updated'] ?? null),
			'owner' => ($self['owner'] ?? null),
			'organisation' => ($self['organisation'] ?? null),
		];
	}//end rowMeta()
}//end class
