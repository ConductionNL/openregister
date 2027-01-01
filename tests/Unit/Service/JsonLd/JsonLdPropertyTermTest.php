<?php

/**
 * JsonLdPropertyTerm: one property's context term.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\JsonLd
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/json-ld-output/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\JsonLd;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use OCA\OpenRegister\Service\JsonLd\JsonLdPropertyTerm;
use PHPUnit\Framework\TestCase;

/**
 * The mapped IRI wins over the fragment term; relations and URIs coerce to @id, dates to xsd.
 */
#[CoversClass(\OCA\OpenRegister\Service\JsonLd\JsonLdPropertyTerm::class)]
final class JsonLdPropertyTermTest extends TestCase {

	/**
	 * A plain property is a plain IRI: the mapping when there is one, else the fragment term.
	 *
	 * @return void
	 */
	public function testPlainPropertyIsAPlainIri(): void {
		$this->assertSame('https://schema.org/name', JsonLdPropertyTerm::build(mappedIri: 'https://schema.org/name', fallback: 'ctx#name', definition: ['type' => 'string']));
		$this->assertSame('ctx#name', JsonLdPropertyTerm::build(mappedIri: null, fallback: 'ctx#name', definition: ['type' => 'string']));
		$this->assertSame('ctx#name', JsonLdPropertyTerm::build(mappedIri: '', fallback: 'ctx#name', definition: []));
	}//end testPlainPropertyIsAPlainIri()

	/**
	 * Each definition shape and the coercion it gets.
	 *
	 * @return array<string, array{0: array<string, mixed>, 1: string}> The definition and its coercion.
	 */
	public static function coercions(): array {
		return [
			'ref'                  => [['$ref' => '#/components/schemas/Person'], '@id'],
			'object configuration' => [['type' => 'object', 'objectConfiguration' => ['handling' => 'related-object']], '@id'],
			'array of refs'        => [['type' => 'array', 'items' => ['$ref' => 'person']], '@id'],
			'uri'                  => [['type' => 'string', 'format' => 'uri'], '@id'],
			'uri reference'        => [['type' => 'string', 'format' => 'uri-reference'], '@id'],
			'date'                 => [['type' => 'string', 'format' => 'date'], 'xsd:date'],
			'date-time'            => [['type' => 'string', 'format' => 'date-time'], 'xsd:dateTime'],
			'relation beats date'  => [['$ref' => 'x', 'format' => 'date'], '@id'],
		];
	}//end coercions()

	/**
	 * A coerced property is an expanded term with its @id and @type.
	 *
	 * @param array<string, mixed> $definition The property definition.
	 * @param string               $coercion   The expected @type.
	 *
	 *
	 * @return void
	 */
	#[DataProvider('coercions')]
	public function testCoercedPropertyIsAnExpandedTerm(array $definition, string $coercion): void {
		$this->assertSame(
			['@id' => 'ctx#p', '@type' => $coercion],
			JsonLdPropertyTerm::build(mappedIri: null, fallback: 'ctx#p', definition: $definition)
		);
	}//end testCoercedPropertyIsAnExpandedTerm()

	/**
	 * Items that are not an object, or an email format, do not coerce.
	 *
	 * @return void
	 */
	public function testOtherShapesDoNotCoerce(): void {
		$this->assertSame('ctx#p', JsonLdPropertyTerm::build(mappedIri: null, fallback: 'ctx#p', definition: ['type' => 'array', 'items' => 'string']));
		$this->assertSame('ctx#p', JsonLdPropertyTerm::build(mappedIri: null, fallback: 'ctx#p', definition: ['type' => 'string', 'format' => 'email']));
	}//end testOtherShapesDoNotCoerce()
}//end class
