<?php

/**
 * ODataEntityShaper — one search result row as an OData entity.
 *
 * Only the properties the caller may read, masked, keyed by `id`, with the
 * metadata columns OData exposes and narrowed to a `$select`. Split out of
 * ODataService, which runs the search and builds the entity set page.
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
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-provide-an-odata-v4-endpoint-for-external-bi-tool-integration
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Service\OData;

use DateTimeInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;

/**
 * Shapes search result rows into OData entities.
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-provide-an-odata-v4-endpoint-for-external-bi-tool-integration
 */
class ODataEntityShaper {

	/**
	 * Constructor.
	 *
	 * @param ODataReadRules $rules The property read rules and the mask applied to each entity.
	 */
	public function __construct(
		private readonly ODataReadRules $rules,
	) {
	}//end __construct()

	/**
	 * One row as an OData entity, after the read rules, with `$select` applied.
	 *
	 * @param Schema                    $schema     The schema.
	 * @param mixed                     $item       The search result row.
	 * @param ODataQueryTranslator      $translator Knows which names are metadata.
	 * @param list<string>|null         $select     The selected names, null for all.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-provide-an-odata-v4-endpoint-for-external-bi-tool-integration
	 */
	public function entity(Schema $schema, mixed $item, ODataQueryTranslator $translator, ?array $select): array {
		$readable = fn (array $probe): array => $this->rules->propertyRbac->filterReadableProperties($schema, $probe);
		[$data, $meta] = $this->recordAndMeta(item: $item, readable: $readable);

		$data = $this->rules->masks->masked(schema: $schema, object: $data);

		$entity = ['id' => (string)($meta['id'] ?? '')];
		foreach ($data as $key => $value) {
			if ($key !== 'id') {
				$entity[(string)$key] = $value;
			}
		}

		$entity = array_replace($entity, self::metadataOf(meta: $meta, translator: $translator));

		return self::selected(entity: $entity, select: $select);
	}//end entity()

	/**
	 * The metadata columns of a row that OData exposes, dates as ISO 8601; `id` is the entity key, not metadata.
	 *
	 * @param array<string, mixed> $meta       The row's metadata.
	 * @param ODataQueryTranslator $translator Knows which names are metadata.
	 *
	 * @return array<string, mixed>
	 */
	private static function metadataOf(array $meta, ODataQueryTranslator $translator): array {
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
	 */
	private static function selected(array $entity, ?array $select): array {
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
			$data = $item->filterAsRecord(data: $item->getObject(), filter: $readable);
			$meta = [
				'id' => $item->getUuid(),
				'created' => $item->getCreated(),
				'updated' => $item->getUpdated(),
				'owner' => $item->getOwner(),
				'organisation' => $item->getOrganisation(),
			];
			return [$data, $meta];
		}

		$row = [];
		if (is_array($item) === true) {
			$row = $item;
		}

		$self = [];
		if (is_array(($row['@self'] ?? null)) === true) {
			$self = $row['@self'];
		}

		$data = $readable($row);
		unset($data['@self']);
		$meta = [
			'id' => ($self['id'] ?? $self['uuid'] ?? $row['id'] ?? null),
			'created' => ($self['created'] ?? null),
			'updated' => ($self['updated'] ?? null),
			'owner' => ($self['owner'] ?? null),
			'organisation' => ($self['organisation'] ?? null),
		];
		return [$data, $meta];
	}//end recordAndMeta()
}//end class
