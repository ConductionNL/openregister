<?php

/**
 * OpenRegister ManualEntityCatalogueEntry.
 *
 * Finds or creates the catalogue entry of a manual entity.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\File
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
use OCA\OpenRegister\Files\Service\TextExtraction\EntityCategory;
use Symfony\Component\Uid\Uuid;

/**
 * The catalogue entry of a manual entity: the existing one for its value and type, or a new one.
 */
final class ManualEntityCatalogueEntry {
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
	 * The catalogue entry for the request's value and type in the organisation, created when missing.
	 *
	 * @param ManualEntityRequest $request      The manual-entity input.
	 * @param string|null         $organisation The organisation of the entry.
	 *
	 * @return array{0: GdprEntity, 1: bool} The entry, and whether it was created.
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
	 * A new, unsaved catalogue entry for the request.
	 *
	 * @param ManualEntityRequest $request      The manual-entity input.
	 * @param string|null         $organisation The organisation of the entry.
	 *
	 * @return GdprEntity The new entry.
	 */
	private static function newEntity(ManualEntityRequest $request, ?string $organisation): GdprEntity {
		$now    = new DateTime();
		$entity = new GdprEntity();
		$entity->setUuid(Uuid::v4()->toRfc4122());
		$entity->setOrganisation($organisation);
		$entity->setValue($request->value);
		$entity->setType($request->type);
		$entity->setCategory(EntityCategory::forType(type: $request->type));
		$entity->setDetectedAt($now);
		$entity->setUpdatedAt($now);

		return $entity;
	}//end newEntity()
}//end class
