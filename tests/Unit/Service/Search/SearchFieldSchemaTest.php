<?php

/**
 * A typed field name resolves to properties by technical name or by label in the active language.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/zoeken-filteren/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Search;

use OCA\OpenRegister\Service\Schemas\PropertyTitles;
use OCA\OpenRegister\Service\Search\SearchFieldSchema;
use PHPUnit\Framework\TestCase;

final class SearchFieldSchemaTest extends TestCase {

	private const PROPERTIES = [
		'assignee' => ['type' => 'string', PropertyTitles::KEY => ['NL' => 'Behandelaar']],
		'Status' => ['type' => 'string'],
	];

	public function testTheTechnicalNameMatchesCaseInsensitively(): void {
		$schema = new SearchFieldSchema(properties: self::PROPERTIES, language: null);

		$this->assertSame(['Status'], $schema->propertiesNamed(wanted: 'status'));
	}

	public function testTheLabelMatchesInTheLanguageOrItsBase(): void {
		$this->assertSame(['assignee'], (new SearchFieldSchema(properties: self::PROPERTIES, language: 'nl'))->propertiesNamed(wanted: 'behandelaar'));
		$this->assertSame(['assignee'], (new SearchFieldSchema(properties: self::PROPERTIES, language: 'nl-BE'))->propertiesNamed(wanted: 'behandelaar'));
	}

	public function testNoLabelMatchesWithoutALanguageOrInAnotherOne(): void {
		$this->assertSame([], (new SearchFieldSchema(properties: self::PROPERTIES, language: null))->propertiesNamed(wanted: 'behandelaar'));
		$this->assertSame([], (new SearchFieldSchema(properties: self::PROPERTIES, language: 'de'))->propertiesNamed(wanted: 'behandelaar'));
	}
}
