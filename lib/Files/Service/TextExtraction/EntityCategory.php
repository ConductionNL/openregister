<?php

/**
 * OpenRegister EntityCategory
 *
 * The category a recognised entity type belongs to.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Files\Service\TextExtraction
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/text-extraction/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Files\Service\TextExtraction;

/**
 * The category a recognised entity type belongs to.
 *
 * A pure function with no state and no collaborators, reached by name from the
 * image redaction service (listed in phpmd.xml StaticAccess). Split out of
 * EntityRecognitionHandler, whose getCategoryForType() delegates here and which
 * keeps the type and category constants this map reads.
 *
 * @category Service
 * @package  OCA\OpenRegister\Files\Service\TextExtraction
 *
 * @spec openspec/specs/text-extraction/spec.md
 * @spec openspec/changes/openregister-legacy-quality-cleanup/tasks.md
 */
final class EntityCategory {

	/**
	 * Get category for entity type.
	 *
	 * Lifted to `public static` so flows that produce GdprEntity rows
	 * outside the detector pipeline (notably the manual-entity endpoint
	 * in `ManualEntityService`) can derive the same category mapping
	 * without taking on this handler's DI graph. The `oc_openregister_entities.category`
	 * column is NOT NULL with no default — every insert path MUST set it,
	 * and consistency with detector-produced rows is desirable so the
	 * catalogue stays homogeneous.
	 *
	 * @param string $type Entity type tag (e.g. `PERSON`, `IBAN`).
	 *
	 * @return string One of the `CATEGORY_*` constants on this class.
	 * @spec openspec/changes/openregister-legacy-quality-cleanup/tasks.md
	 */
	public static function forType(string $type): string {
		return match ($type) {
			EntityRecognitionHandler::ENTITY_TYPE_PERSON,
			EntityRecognitionHandler::ENTITY_TYPE_EMAIL,
			EntityRecognitionHandler::ENTITY_TYPE_PHONE,
			EntityRecognitionHandler::ENTITY_TYPE_ADDRESS,
			EntityRecognitionHandler::ENTITY_TYPE_LICENSE_PLATE => EntityRecognitionHandler::CATEGORY_PERSONAL_DATA,
			EntityRecognitionHandler::ENTITY_TYPE_IBAN, EntityRecognitionHandler::ENTITY_TYPE_SSN => EntityRecognitionHandler::CATEGORY_SENSITIVE_PII,
			EntityRecognitionHandler::ENTITY_TYPE_ORGANIZATION => EntityRecognitionHandler::CATEGORY_BUSINESS_DATA,
			EntityRecognitionHandler::ENTITY_TYPE_LOCATION => EntityRecognitionHandler::CATEGORY_CONTEXTUAL_DATA,
			EntityRecognitionHandler::ENTITY_TYPE_DATE => EntityRecognitionHandler::CATEGORY_TEMPORAL_DATA,
			default => EntityRecognitionHandler::CATEGORY_CONTEXTUAL_DATA
		};
	}//end forType()
}//end class
