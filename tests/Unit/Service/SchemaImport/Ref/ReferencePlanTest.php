<?php

/**
 * Unit test for the reference plan and the bound-schema lookup (L1.5).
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
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\SchemaImport\Ref;

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Service\SchemaImport\Fetch\SchemaFetchException;
use OCA\OpenRegister\Service\SchemaImport\Ref\ReferencePlan;
use OCA\OpenRegister\Service\SchemaImport\Ref\SchemaBoundLookup;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * REQ-SIE-003: an undecided reference blocks the import; bound and imported references become
 * relation properties; a schema imported earlier is found by its upstream URL or its source.
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-003
 */
#[CoversClass(\OCA\OpenRegister\Service\SchemaImport\Ref\ReferencePlan::class)]
#[CoversClass(\OCA\OpenRegister\Service\SchemaImport\Ref\SchemaBoundLookup::class)]
#[UsesClass(\OCA\OpenRegister\Service\SchemaImport\Fetch\SchemaFetchException::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
class ReferencePlanTest extends TestCase {

	private const ORG = 'https://static.developer.overheid.nl/schemas/don/organisation';

	/**
	 * @return array<int, array<string, mixed>>
	 */
	private function references(): array {
		return [
			['property' => 'organisation', 'array' => false, 'resolvedUrl' => self::ORG, 'title' => 'organisation', 'suggested' => 'imported'],
			['property' => 'contacts', 'array' => true, 'resolvedUrl' => 'https://static.developer.overheid.nl/schemas/don/contact', 'title' => 'Contact', 'suggested' => 'imported'],
		];
	}

	public function testAnUndecidedReferenceBlocksTheImport(): void {
		try {
			(new ReferencePlan(['organisation' => ['mode' => 'imported']]))->assertDecided($this->references());
			$this->fail('An undecided reference must refuse the import');
		} catch (SchemaFetchException $e) {
			$this->assertSame('reference_plan_required', $e->errorCode);
			$this->assertSame(409, $e->httpStatus);
			$this->assertSame(['contacts'], array_column($e->detail['references'], 'property'));
		}
	}

	public function testAPlanByPropertyOrUrlDecidesEveryReference(): void {
		$plan = new ReferencePlan([
			'organisation' => ['mode' => 'bound', 'schema' => 'don-organisation'],
			'https://static.developer.overheid.nl/schemas/don/contact' => ['mode' => 'inline'],
		]);

		$plan->assertDecided($this->references());
		$this->assertSame(['mode' => 'inline'], $plan->decision($this->references()[1]));
	}

	public function testABoundDecisionWithoutASchemaIsUndecided(): void {
		$plan = new ReferencePlan(['organisation' => ['mode' => 'bound'], 'contacts' => ['mode' => 'teleport']]);

		$this->assertNull($plan->decision($this->references()[0]));
		$this->assertNull($plan->decision($this->references()[1]));
	}

	public function testABoundReferenceBecomesARelationProperty(): void {
		$relation = (new ReferencePlan([]))->relation($this->references()[0], 'don-organisation');

		$this->assertSame('don-organisation', $relation['$ref']);
		$this->assertSame('uuid', $relation['format']);
		$this->assertSame('related-object', $relation['objectConfiguration']['handling']);
	}

	public function testAnArrayReferenceBecomesUuidItems(): void {
		$relation = (new ReferencePlan([]))->relation($this->references()[1], 'don-contact');

		$this->assertSame('array', $relation['type']);
		$this->assertSame(['type' => 'string', 'format' => 'uuid', '$ref' => 'don-contact', 'objectConfiguration' => ['handling' => 'related-object']], $relation['items']);
	}

	public function testAnImportedSchemaIsFoundByItsUpstreamUrl(): void {
		$schema = new Schema();
		$schema->setSlug('don-organisation');
		$schema->setConfiguration(['importSource' => ['upstream' => ['url' => self::ORG]]]);
		$schemas = $this->createMock(SchemaMapperInterface::class);
		$schemas->expects($this->once())->method('findAllWithConfigurationKey')->with('importSource')->willReturn([$schema]);
		$schemas->expects($this->never())->method('findAll');
		$lookup = new SchemaBoundLookup($schemas);

		$this->assertSame('don-organisation', $lookup->slugForUpstreamUrl(self::ORG));
		$this->assertSame('don-organisation', $lookup->slugForUpstreamUrl(self::ORG));
	}

	public function testAnUploadedSchemaIsFoundByItsSource(): void {
		$schema = new Schema();
		$schema->setSlug('uploaded');
		$schemas = $this->createMock(SchemaMapperInterface::class);
		$schemas->method('findAllWithConfigurationKey')->willReturn([]);
		$schemas->method('findAll')->willReturnCallback(
			static fn (...$args): array => ($args['filters']['source'] ?? ($args[2]['source'] ?? null)) === self::ORG ? [$schema] : []
		);
		$lookup = new SchemaBoundLookup($schemas);

		$this->assertSame('uploaded', $lookup->slugForUpstreamUrl(self::ORG));
		$this->assertNull($lookup->slugForUpstreamUrl('https://example.org/none'));
	}
}
