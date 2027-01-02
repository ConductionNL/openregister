<?php

/**
 * SearchDictionaryProvider: an instance without a vocabulary register, and entity-shaped search rows.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Search;

use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\SchemaCatalog;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Service\Search\SearchDictionaryProvider;
use OCA\OpenRegister\Service\Search\SynonymCaps;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

#[CoversClass(\OCA\OpenRegister\Service\Search\SearchDictionaryProvider::class)]
#[UsesClass(\OCA\OpenRegister\Service\Search\DictionaryStopwords::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaCatalog::class)]
#[UsesClass(\OCA\OpenRegister\Service\Search\SearchDictionary::class)]
#[UsesClass(\OCA\OpenRegister\Service\Search\SynonymCaps::class)]
#[UsesClass(\OCA\OpenRegister\Service\Search\DictionaryExpansion::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\RegisterSchemaRef::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\StatisticsScope::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\ListQuery::class)]
#[UsesClass(\OCA\OpenRegister\Service\Search\SearchResultRows::class)]
class SearchDictionaryProviderCoverageTest extends TestCase {

	/**
	 * A provider whose register and schema slug maps are as given.
	 *
	 * @param array           $registerIds The register slug map
	 * @param array           $schemaIds   The schema slug map
	 * @param MagicMapper     $objects     The object storage
	 * @param LoggerInterface $logger      The logger
	 *
	 * @return SearchDictionaryProvider
	 */
	private function provider(array $registerIds, array $schemaIds, MagicMapper $objects, LoggerInterface $logger): SearchDictionaryProvider {
		$registers = $this->createMock(RegisterMapper::class);
		$registers->method('findIdsBySlugs')->willReturn($registerIds);
		$schemas = $this->createMock(SchemaMapper::class);
		$schemas->method('findIdsBySlugs')->willReturnCallback(
			static function (array $slugs) use ($schemaIds): array {
				$key = strtolower($slugs[0]);
				return isset($schemaIds[$key]) === true ? [$key => $schemaIds[$key]] : [];
			}
		);

		return new SearchDictionaryProvider(
			new SchemaCatalog(registers: $registers, schemas: $schemas, tables: $objects),
			$this->createMock(IAppConfig::class),
			$logger
		);
	}//end provider()

	/**
	 * Without a vocabulary register nothing is searched and the dictionary is empty, said out loud.
	 *
	 * @return void
	 */
	public function testNoVocabularyRegisterAnswersAnEmptyDictionary(): void {
		$objects = $this->createMock(MagicMapper::class);
		$objects->expects($this->never())->method('searchObjects');

		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->exactly(2))->method('info')
			->with('[SearchDictionaryProvider] No vocabulary register on this instance, searching without a dictionary');

		$provider = $this->provider(
			registerIds: ['vocabulary' => []],
			schemaIds: ['concept' => [11], 'conceptscheme' => [12]],
			objects: $objects,
			logger: $logger
		);

		$this->assertTrue($provider->forLanguage('nl')->isEmpty());
	}//end testNoVocabularyRegisterAnswersAnEmptyDictionary()

	/**
	 * Concept rows that are entities are read through getObject().
	 *
	 * @return void
	 */
	public function testEntityRowsAreReadThroughGetObject(): void {
		$entity = new class {
			public function getObject(): array {
				return ['prefLabel' => ['nl' => 'fiets'], 'altLabel' => ['nl' => ['rijwiel']]];
			}
		};

		$objects = $this->createMock(MagicMapper::class);
		$objects->method('searchObjects')->willReturnCallback(
			static function (array $query) use ($entity): array {
				if (isset($query['uri']) === true) {
					return [['@self' => ['id' => 'uuid-of-' . $query['uri']]]];
				}

				if ($query['inScheme'] === 'uuid-of-' . SearchDictionaryProvider::SYNONYM_SCHEME) {
					return [$entity, 'not-a-row'];
				}

				return [];
			}
		);

		$provider = $this->provider(
			registerIds: ['vocabulary' => [7]],
			schemaIds: ['concept' => [11], 'conceptscheme' => [12]],
			objects: $objects,
			logger: $this->createMock(LoggerInterface::class)
		);

		$this->assertSame('(fiets OR rijwiel)', $provider->forLanguage('nl')->expand('fiets', new SynonymCaps(5, 20))->term());
	}//end testEntityRowsAreReadThroughGetObject()
}//end class
