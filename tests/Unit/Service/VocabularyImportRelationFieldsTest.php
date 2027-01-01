<?php

/**
 * Unit tests for the relation pass of {@see \OCA\OpenRegister\Service\VocabularyImportService}:
 * a concept that cannot be read back is skipped, and stored relation fields
 * that are not lists read as empty, so a concept without edges is not rewritten.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/skos-concept-registers/spec.md#requirement-idempotent-skos-import-keyed-on-uri-skos-002
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Service\VocabularyImportService;
use OCA\OpenRegister\Service\CauseFrame;
use OCA\OpenRegister\Service\SkosNodeReader;
use OCA\OpenRegister\Service\VocabularyConceptEdges;
use OCA\OpenRegister\Service\VocabularyImportTally;
use OCA\OpenRegister\Service\VocabularyObjectStore;
use OCA\OpenRegister\Service\WriteCause;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

#[CoversClass(VocabularyImportService::class)]
#[UsesClass(WriteCause::class)]
#[UsesClass(VocabularyObjectStore::class)]
#[UsesClass(VocabularyImportTally::class)]
#[UsesClass(VocabularyConceptEdges::class)]
#[UsesClass(SkosNodeReader::class)]
#[UsesClass(CauseFrame::class)]
#[UsesClass(ObjectEntity::class)]
final class VocabularyImportRelationFieldsTest extends TestCase {

	private const JSONLD = [
		'@graph' => [
			['@id' => 'https://example.org/vocab/s', '@type' => 'skos:ConceptScheme', 'dct:title' => 'S'],
			[
				'@id' => 'https://example.org/vocab/s/a',
				'@type' => 'skos:Concept',
				'skos:inScheme' => ['@id' => 'https://example.org/vocab/s'],
				'skos:notation' => 'A',
				'skos:prefLabel' => [['@value' => 'Concept A', '@language' => 'nl']],
			],
		],
	];

	/**
	 * What the read-back of a concept answers.
	 *
	 * @return array<string, array{0: bool}>
	 */
	public static function readBacks(): array {
		return [
			'gone' => [false],
			'non-list relation fields' => [true],
		];
	}//end readBacks()

	#[DataProvider('readBacks')]
	public function testAConceptWithoutEdgesIsNotRewritten(bool $readable): void {
		$saves   = [];
		$objects = $this->createMock(ObjectOperationsInterface::class);
		$objects->method('findAll')->willReturn([]);
		$objects->method('find')->willReturnCallback(
			static function () use ($readable): ?ObjectEntity {
				if ($readable === false) {
					return null;
				}

				$stored = new ObjectEntity();
				$stored->setObject(['broader' => 'none', 'narrower' => null, 'related' => 7]);
				return $stored;
			}
		);
		$objects->method('saveObject')->willReturnCallback(
			static function (array|ObjectEntity $object, ObjectSaveOptions $options) use (&$saves): ObjectEntity {
				$saves[] = $options->target->schema;
				$saved = new ObjectEntity();
				$saved->setUuid($options->uuid ?? ('u-' . count($saves)));
				$saved->setObject(is_array($object) ? $object : []);
				return $saved;
			}
		);

		$report = (new VocabularyImportService(objectService: $objects, logger: new NullLogger()))->importJsonLd(jsonLd: self::JSONLD);

		$this->assertSame(1, $report['created']);
		$this->assertSame([VocabularyImportService::SCHEMA_SCHEME, VocabularyImportService::SCHEMA_CONCEPT], $saves);
	}//end testAConceptWithoutEdgesIsNotRewritten()
}//end class
