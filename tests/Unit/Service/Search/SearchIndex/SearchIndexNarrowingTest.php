<?php

/**
 * SearchIndexNarrowing drops only the schemas the index proves hold no match.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Search\SearchIndex
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Search\SearchIndex;

use OCA\OpenRegister\Service\Search\SearchDictionary;
use OCA\OpenRegister\Service\Search\SearchDictionaryProvider;
use OCA\OpenRegister\Service\Search\SearchIndex\SearchIndexNarrowing;
use OCA\OpenRegister\Service\Search\SearchIndex\SearchIndexState;
use OCA\OpenRegister\Service\Search\SearchIndex\SearchIndexStore;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * The index narrows; every doubt keeps the schema.
 *
 * @spec openspec/specs/unified-search-provider/spec.md#requirement-unified-search-must-ask-a-per-object-index-which-schemas-can-hold-a-hit-when-it-is-enabled
 */
class SearchIndexNarrowingTest extends TestCase {

	private SearchIndexStore&MockObject $store;

	private SearchIndexState&MockObject $state;

	private LoggerInterface&MockObject $logger;

	protected function setUp(): void {
		$this->store  = $this->createMock(SearchIndexStore::class);
		$this->state  = $this->createMock(SearchIndexState::class);
		$this->logger = $this->createMock(LoggerInterface::class);

		$this->store->method('supported')->willReturn(true);
		$this->state->method('enabled')->willReturn(true);
		$this->state->method('coveredSchemas')->willReturn([1, 2, 3]);
		$this->state->method('cutSchemas')->willReturn([]);
	}

	private function narrowing(?SearchDictionaryProvider $dictionary = null): SearchIndexNarrowing {
		return new SearchIndexNarrowing(store: $this->store, state: $this->state, logger: $this->logger, dictionary: $dictionary);
	}

	/**
	 * Covered schemas without a candidate row are dropped; an uncovered schema is kept; the order stays.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/unified-search-provider/spec.md#requirement-unified-search-must-ask-a-per-object-index-which-schemas-can-hold-a-hit-when-it-is-enabled
	 */
	public function testKeepsCandidatesAndUncoveredSchemasInOrder(): void {
		$this->store->expects($this->once())->method('candidateSchemas')
			->with([3, 1, 2], 'klacht')
			->willReturn([2]);

		$this->assertSame([4, 2], $this->narrowing()->narrow(schemaIds: [4, 3, 1, 2], term: ' klacht '));
	}

	/**
	 * A term no covered schema holds leaves only the uncovered ones, or nothing.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/unified-search-provider/spec.md#requirement-unified-search-must-ask-a-per-object-index-which-schemas-can-hold-a-hit-when-it-is-enabled
	 */
	public function testANoMatchTermOpensNoCoveredSchema(): void {
		$this->store->method('candidateSchemas')->willReturn([]);

		$this->assertSame([], $this->narrowing()->narrow(schemaIds: [1, 2, 3], term: 'zzzqqq'));
	}

	/**
	 * A schema with a cut text is never narrowed away.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/unified-search-provider/spec.md#requirement-unified-search-must-ask-a-per-object-index-which-schemas-can-hold-a-hit-when-it-is-enabled
	 */
	public function testASchemaWithACutTextIsKept(): void {
		$state = $this->createMock(SearchIndexState::class);
		$state->method('enabled')->willReturn(true);
		$state->method('coveredSchemas')->willReturn([1, 2]);
		$state->method('cutSchemas')->willReturn([2]);
		$this->store->expects($this->once())->method('candidateSchemas')->with([1], 'x')->willReturn([]);

		$narrowing = new SearchIndexNarrowing(store: $this->store, state: $state, logger: $this->logger);

		$this->assertSame([2], $narrowing->narrow(schemaIds: [1, 2], term: 'x'));
	}

	/**
	 * Off, unsupported, an empty term or an operator term: the list comes back unchanged and the index is not asked.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/unified-search-provider/spec.md#requirement-unified-search-must-ask-a-per-object-index-which-schemas-can-hold-a-hit-when-it-is-enabled
	 */
	public function testFallsBackWithoutAskingTheIndex(): void {
		$this->store->expects($this->never())->method('candidateSchemas');

		$this->assertSame([1, 2], $this->narrowing()->narrow(schemaIds: [1, 2], term: ''));
		$this->assertSame([1, 2], $this->narrowing()->narrow(schemaIds: [1, 2], term: null));
		$this->assertSame([1, 2], $this->narrowing()->narrow(schemaIds: [1, 2], term: 'klacht OR melding'));
		$this->assertSame([1, 2], $this->narrowing()->narrow(schemaIds: [1, 2], term: '"een zin"'));
		$this->assertSame([7, 8], $this->narrowing()->narrow(schemaIds: [7, 8], term: 'x'), 'nothing covered');

		$off = $this->createMock(SearchIndexState::class);
		$off->method('enabled')->willReturn(false);
		$this->assertSame([1, 2], (new SearchIndexNarrowing($this->store, $off, $this->logger))->narrow(schemaIds: [1, 2], term: 'x'));

		$sqlite = $this->createMock(SearchIndexStore::class);
		$sqlite->method('supported')->willReturn(false);
		$sqlite->expects($this->never())->method('candidateSchemas');
		$this->assertSame([1, 2], (new SearchIndexNarrowing($sqlite, $this->state, $this->logger))->narrow(schemaIds: [1, 2], term: 'x'));
	}

	/**
	 * A failing index query is logged and every schema is searched.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/unified-search-provider/spec.md#requirement-unified-search-must-ask-a-per-object-index-which-schemas-can-hold-a-hit-when-it-is-enabled
	 */
	public function testAFailingIndexQueryKeepsEverySchema(): void {
		$this->store->method('candidateSchemas')->willThrowException(new RuntimeException('relation does not exist'));
		$this->logger->expects($this->once())->method('error');

		$this->assertSame([1, 2, 3], $this->narrowing()->narrow(schemaIds: [1, 2, 3], term: 'x'));
	}

	/**
	 * A term the dictionary widens with a synonym is not narrowed; one it leaves alone is.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/unified-search-provider/spec.md#requirement-unified-search-must-ask-a-per-object-index-which-schemas-can-hold-a-hit-when-it-is-enabled
	 */
	public function testASynonymTermIsNotNarrowed(): void {
		$dictionary = $this->createMock(SearchDictionaryProvider::class);
		$dictionary->method('forLanguage')->willReturn(
			SearchDictionary::fromDeclarations(
				concepts: [['prefLabel' => 'klacht', 'altLabel' => ['bezwaar']]],
				stopwords: []
			)
		);
		$dictionary->method('perGroupCap')->willReturn(5);
		$dictionary->method('perQueryCap')->willReturn(20);
		$this->store->expects($this->once())->method('candidateSchemas')->with([1, 2], 'vergunning')->willReturn([1]);

		$narrowing = $this->narrowing(dictionary: $dictionary);

		$this->assertSame([1, 2], $narrowing->narrow(schemaIds: [1, 2], term: 'bezwaar'), 'synonym: every schema');
		$this->assertSame([1], $narrowing->narrow(schemaIds: [1, 2], term: 'vergunning'), 'no synonym: narrowed');
	}

	/**
	 * An empty dictionary narrows as without one; an unreadable one keeps every schema.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/unified-search-provider/spec.md#requirement-unified-search-must-ask-a-per-object-index-which-schemas-can-hold-a-hit-when-it-is-enabled
	 */
	public function testAnEmptyOrUnreadableDictionary(): void {
		$empty = $this->createMock(SearchDictionaryProvider::class);
		$empty->method('forLanguage')->willReturn(SearchDictionary::empty());
		$this->store->method('candidateSchemas')->willReturn([1]);
		$this->assertSame([1], $this->narrowing(dictionary: $empty)->narrow(schemaIds: [1, 2], term: 'x'));

		$broken = $this->createMock(SearchDictionaryProvider::class);
		$broken->method('forLanguage')->willThrowException(new RuntimeException('no vocabulary register'));
		$this->assertSame([1, 2], $this->narrowing(dictionary: $broken)->narrow(schemaIds: [1, 2], term: 'x'));
	}
}
