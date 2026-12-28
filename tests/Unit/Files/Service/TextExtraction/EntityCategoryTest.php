<?php

/**
 * Direct test of the category a recognised entity type belongs to.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Files\Service\TextExtraction
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Files\Service\TextExtraction;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Files\Service\TextExtraction\EntityCategory;
use OCA\OpenRegister\Files\Service\TextExtraction\EntityRecognitionHandler as Handler;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Pins EntityCategory::forType and that EntityRecognitionHandler::getCategoryForType delegates.
 *
 */
#[CoversClass(\OCA\OpenRegister\Files\Service\TextExtraction\EntityCategory::class)]
#[CoversClass(\OCA\OpenRegister\Files\Service\TextExtraction\EntityRecognitionHandler::class)]
final class EntityCategoryTest extends TestCase {

	/**
	 * Entity types and their category.
	 *
	 * @return array<string, array{0: string, 1: string}>
	 */
	public static function types(): array {
		return [
			'person' => [Handler::ENTITY_TYPE_PERSON, Handler::CATEGORY_PERSONAL_DATA],
			'email' => [Handler::ENTITY_TYPE_EMAIL, Handler::CATEGORY_PERSONAL_DATA],
			'phone' => [Handler::ENTITY_TYPE_PHONE, Handler::CATEGORY_PERSONAL_DATA],
			'address' => [Handler::ENTITY_TYPE_ADDRESS, Handler::CATEGORY_PERSONAL_DATA],
			'license plate' => [Handler::ENTITY_TYPE_LICENSE_PLATE, Handler::CATEGORY_PERSONAL_DATA],
			'iban' => [Handler::ENTITY_TYPE_IBAN, Handler::CATEGORY_SENSITIVE_PII],
			'ssn' => [Handler::ENTITY_TYPE_SSN, Handler::CATEGORY_SENSITIVE_PII],
			'organisation' => [Handler::ENTITY_TYPE_ORGANIZATION, Handler::CATEGORY_BUSINESS_DATA],
			'location' => [Handler::ENTITY_TYPE_LOCATION, Handler::CATEGORY_CONTEXTUAL_DATA],
			'date' => [Handler::ENTITY_TYPE_DATE, Handler::CATEGORY_TEMPORAL_DATA],
			'unknown' => ['SOMETHING_ELSE', Handler::CATEGORY_CONTEXTUAL_DATA],
		];
	}//end types()

	/**
	 * Each type maps to its category, and the handler answers the same.
	 *
	 * @param string $type     The entity type.
	 * @param string $category The expected category.
	 *
	 * @return void
	 */
	#[DataProvider('types')]
	public function testMapsTheType(string $type, string $category): void {
		$this->assertSame($category, EntityCategory::forType(type: $type));
		$this->assertSame($category, Handler::getCategoryForType(type: $type));
	}//end testMapsTheType()
}//end class
