<?php

/**
 * RefPass: the references and warnings a schema import pass collects, tagged with the property it is on.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\SchemaImport\Ref
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\SchemaImport\Ref;

use OCA\OpenRegister\Service\SchemaImport\Provider\SchemaProvider;
use OCA\OpenRegister\Service\SchemaImport\Ref\BoundSchemaLookup;
use OCA\OpenRegister\Service\SchemaImport\Ref\RefContext;
use OCA\OpenRegister\Service\SchemaImport\Ref\RefDocument;
use OCA\OpenRegister\Service\SchemaImport\Ref\RefPass;
use OCA\OpenRegister\Service\SchemaImport\Ref\RefResolution;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-003
 */
#[CoversClass(\OCA\OpenRegister\Service\SchemaImport\Ref\RefPass::class)]
#[UsesClass(\OCA\OpenRegister\Service\SchemaImport\Ref\RefDocument::class)]
#[UsesClass(\OCA\OpenRegister\Service\SchemaImport\Ref\RefContext::class)]
#[UsesClass(\OCA\OpenRegister\Service\SchemaImport\Ref\RefResolution::class)]
class RefPassTest extends TestCase {

	private function pass(): RefPass {
		$provider = (new ReflectionClass(SchemaProvider::class))->newInstanceWithoutConstructor();
		$context  = new RefContext($provider, $this->createMock(BoundSchemaLookup::class));

		return new RefPass(new RefDocument(['openapi' => '3.0.0'], 'https://example.org/spec.json'), $context);
	}

	public function testAPassStartsEmptyOnAFreshResolution(): void {
		$pass = $this->pass();

		$this->assertInstanceOf(RefResolution::class, $pass->result);
		$this->assertSame([], $pass->result->references);
		$this->assertSame([], $pass->result->warnings);
		$this->assertSame('', $pass->property);
		$this->assertFalse($pass->inItems);
		$this->assertSame('https://example.org/spec.json', $pass->document->fetchUrl);
	}

	public function testAReferenceIsTaggedWithTheCurrentPropertyAndWhetherItIsInAnArray(): void {
		$pass           = $this->pass();
		$pass->property = 'owner';
		$pass->inItems  = true;

		$pass->reference(['ref' => '#/components/schemas/Person', 'schema' => 'person']);

		$this->assertSame(
			[['property' => 'owner', 'array' => true, 'ref' => '#/components/schemas/Person', 'schema' => 'person']],
			$pass->result->references
		);
	}

	public function testReferencesAccumulateInOrder(): void {
		$pass           = $this->pass();
		$pass->property = 'a';
		$pass->reference(['ref' => 'one']);
		$pass->property = 'b';
		$pass->reference(['ref' => 'two']);

		$this->assertSame(['a', 'b'], array_column($pass->result->references, 'property'));
	}

	public function testAnUnresolvableReferenceBecomesAWarningNamingTheProperty(): void {
		$pass           = $this->pass();
		$pass->property = 'owner';
		$pass->url      = 'https://example.org/other.json';

		$pass->unresolvable('other.json#/Person');

		$this->assertSame(
			[['code' => 'ref_unresolvable', 'path' => 'properties.owner', 'ref' => 'other.json#/Person', 'resolvedUrl' => 'https://example.org/other.json']],
			$pass->result->warnings
		);
	}
}
