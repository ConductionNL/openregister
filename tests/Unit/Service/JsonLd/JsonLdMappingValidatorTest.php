<?php

/**
 * JsonLdMappingValidator: the errors of a jsonld mapping block.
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

use OCA\OpenRegister\Service\JsonLd\JsonLdMappingValidator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * A valid block has no errors; each bad part gives its own error, in a fixed order.
 */
#[CoversClass(\OCA\OpenRegister\Service\JsonLd\JsonLdMappingValidator::class)]
#[UsesClass(\OCA\OpenRegister\Service\JsonLd\AbsoluteIri::class)]
final class JsonLdMappingValidatorTest extends TestCase {

	/**
	 * Absolute IRIs, and bare terms under a declared @vocab, are valid.
	 *
	 * @return void
	 */
	public function testValidBlocksHaveNoErrors(): void {
		$this->assertSame([], JsonLdMappingValidator::errors(jsonld: []));
		$this->assertSame([], JsonLdMappingValidator::errors(jsonld: ['type' => 'https://schema.org/Person', 'properties' => ['name' => 'https://schema.org/name']]));
		$this->assertSame([], JsonLdMappingValidator::errors(jsonld: ['@vocab' => 'https://schema.org/', 'type' => 'Person', 'properties' => ['name' => 'name']]));
	}//end testValidBlocksHaveNoErrors()

	/**
	 * A relative @vocab is refused, and then no bare term resolves against it.
	 *
	 * @return void
	 */
	public function testRelativeVocabIsRefused(): void {
		$errors = JsonLdMappingValidator::errors(jsonld: ['@vocab' => 'schema/', 'type' => 'Person']);

		$this->assertSame(['@vocab must be an absolute IRI'], array_slice($errors, 0, 1));
		$this->assertCount(1, $errors);
	}//end testRelativeVocabIsRefused()

	/**
	 * Without @vocab a bare type does not resolve; neither does a term with whitespace, or a non-string.
	 *
	 * @return void
	 */
	public function testUnresolvableTypeAndProperties(): void {
		$errors = JsonLdMappingValidator::errors(jsonld: ['type' => 'Person', 'properties' => ['name' => 'name', 'age' => 12]]);

		$this->assertSame(
			[
				'type must be an absolute IRI or a term resolvable against @vocab',
				'properties.name must be an absolute IRI or a term resolvable against @vocab',
				'properties.age must be an absolute IRI or a term resolvable against @vocab',
			],
			$errors
		);

		$withVocab = JsonLdMappingValidator::errors(jsonld: ['@vocab' => 'https://schema.org/', 'properties' => ['name' => 'given name', 'blank' => '']]);
		$this->assertCount(2, $withVocab);
	}//end testUnresolvableTypeAndProperties()

	/**
	 * A properties block that is not an object is one error.
	 *
	 * @return void
	 */
	public function testPropertiesMustBeAnObject(): void {
		$this->assertSame(
			['properties must be an object mapping property names to IRIs'],
			JsonLdMappingValidator::errors(jsonld: ['properties' => 'https://schema.org/name'])
		);
	}//end testPropertiesMustBeAnObject()

	/**
	 * An empty @vocab is refused, and a bare term does not resolve against it.
	 *
	 * @return void
	 */
	public function testEmptyVocabResolvesNoBareTerm(): void {
		$this->assertSame(
			[
				'@vocab must be an absolute IRI',
				'type must be an absolute IRI or a term resolvable against @vocab',
				'properties.name must be an absolute IRI or a term resolvable against @vocab',
			],
			JsonLdMappingValidator::errors(jsonld: ['@vocab' => '', 'type' => 'Person', 'properties' => ['name' => 'name', 'id' => 'https://schema.org/identifier']])
		);
	}//end testEmptyVocabResolvesNoBareTerm()
}//end class
