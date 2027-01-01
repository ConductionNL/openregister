<?php

/**
 * OpenRegister EntityVocabulary
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Files\Service\TextExtraction
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Files\Service\TextExtraction;

/**
 * The words entity detection speaks in: entity types, detection methods and
 * categories. EntityRecognitionHandler implements it, so its own constants
 * keep working; code that needs only the words names this interface instead
 * of the handler.
 *
 * @spec openspec/specs/text-extraction/spec.md
 */
interface EntityVocabulary {

	/**
	 * Entity type constants.
	 */
	public const ENTITY_TYPE_PERSON = 'PERSON';
	public const ENTITY_TYPE_ORGANIZATION = 'ORGANIZATION';
	public const ENTITY_TYPE_LOCATION = 'LOCATION';
	public const ENTITY_TYPE_EMAIL = 'EMAIL';
	public const ENTITY_TYPE_PHONE = 'PHONE';
	public const ENTITY_TYPE_ADDRESS = 'ADDRESS';
	public const ENTITY_TYPE_DATE = 'DATE';
	public const ENTITY_TYPE_IBAN = 'IBAN';
	public const ENTITY_TYPE_SSN = 'SSN';
	public const ENTITY_TYPE_IP_ADDRESS = 'IP_ADDRESS';
	public const ENTITY_TYPE_LICENSE_PLATE = 'LICENSE_PLATE';

	/**
	 * Detection method constants.
	 */
	public const METHOD_REGEX = 'regex';
	public const METHOD_PRESIDIO = 'presidio';
	public const METHOD_OPENANONYMISER = 'openanonymiser';
	public const METHOD_LLM = 'llm';
	public const METHOD_HYBRID = 'hybrid';
	public const METHOD_MANUAL = 'manual';

	/**
	 * Category constants.
	 */
	public const CATEGORY_PERSONAL_DATA = 'personal_data';
	public const CATEGORY_SENSITIVE_PII = 'sensitive_pii';
	public const CATEGORY_BUSINESS_DATA = 'business_data';
	public const CATEGORY_CONTEXTUAL_DATA = 'contextual_data';
	public const CATEGORY_TEMPORAL_DATA = 'temporal_data';
}//end interface
