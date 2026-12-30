<?php

/**
 * OpenRegister ManualEntityCatalogueEntry.
 *
 * Finds the catalogue entry an operator marks in a file by value and type within
 * its organisation, or inserts a new one with the server-derived category.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Files\Service\File
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/entity-relation-grondslagen/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Files\Service\File;

use DateTime;
use OCA\OpenRegister\Db\GdprEntity;
use OCA\OpenRegister\Db\GdprEntityMapperInterface;
use OCA\OpenRegister\Files\Service\TextExtraction\EntityRecognitionHandler;
use Symfony\Component\Uid\Uuid;

/**
 * The catalogue entry of a manual-entity call, split from ManualEntityService.
 *
 * @spec openspec/specs/entity-relation-grondslagen/spec.md
 */
class ManualEntityCatalogueEntry {

	/**
	 * Constructor.
	 *
	 * @param GdprEntityMapperInterface $gdprEntityMapper The entity catalogue.
	 */
	public function __construct(
		private readonly GdprEntityMapperInterface $gdprEntityMapper,
	) {
	}//end __construct()

	/**
	 * Find an existing catalogue row by (value, type) or create a new one.
	 *
	 * Category is always derived server-side from `$type` via
	 * `EntityRecognitionHandler::getCategoryForType()` so the catalogue
	 * stays consistent with detector-produced rows. The
	 * `oc_openregister_entities.category` column is NOT NULL with no
	 * default — every insert path MUST set it. Operator override on
	 * category is intentionally not exposed in v1 of this endpoint;
	 * future work can add a `?string $category` parameter back if a
	 * concrete use case emerges.
	 *
	 * @param ManualEntityRequest $request      The manual-entity input: the entity value and type tag.
	 * @param string|null         $organisation The organisation the entity is looked up in and stamped with.
	 *
	 * @return array{0: GdprEntity, 1: bool} Tuple of (entity, wasNewlyInserted).
	 *
	 * @spec openspec/specs/entity-relation-grondslagen/spec.md
	 */
	public function lookupOrCreate(ManualEntityRequest $request, ?string $organisation=null): array {
		$existing = $this->gdprEntityMapper->findOneInOrganisation(
			value: $request->value,
			type: $request->type,
			organisation: $organisation
		);
		if ($existing !== null) {
			return [$existing, false];
		}

		$entity = $this->gdprEntityMapper->insert(self::newEntity(request: $request, organisation: $organisation));
		return [$entity, true];
	}//end lookupOrCreate()

	/**
	 * A new, not yet inserted catalogue row.
	 *
	 * Mirrors the detector flow's column population
	 * (see `EntityRecognitionHandler::findOrCreateEntity`) — the
	 * `category`, `detected_at`, and `updated_at` columns are all
	 * NOT NULL without defaults; every insert path must set them.
	 *
	 * @param ManualEntityRequest $request      The manual-entity input: the entity value and type tag.
	 * @param string|null         $organisation The organisation the entity is stamped with.
	 *
	 * @return GdprEntity The new row.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) EntityRecognitionHandler is a stateless helper over its arguments; there is nothing to inject.
	 */
	private static function newEntity(ManualEntityRequest $request, ?string $organisation): GdprEntity {
		$now = new DateTime();
		$entity = new GdprEntity();
		$entity->setUuid(Uuid::v4()->toRfc4122());
		$entity->setOrganisation($organisation);
		$entity->setValue($request->value);
		$entity->setType($request->type);
		$entity->setCategory(EntityRecognitionHandler::getCategoryForType(type: $request->type));
		$entity->setDetectedAt($now);
		$entity->setUpdatedAt($now);

		return $entity;
	}//end newEntity()
}//end class
