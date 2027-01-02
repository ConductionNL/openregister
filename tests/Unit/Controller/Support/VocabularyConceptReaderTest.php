<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use OCA\OpenRegister\Controller\Support\VocabularyConceptReader;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Concept and scheme lookups in the vocabulary register: by uri, by notation, by label.
 */
final class VocabularyConceptReaderTest extends TestCase {
	private ObjectOperationsInterface&MockObject $objects;

	protected function setUp(): void {
		$this->objects = $this->createMock(ObjectOperationsInterface::class);
	}

	private function reader(): VocabularyConceptReader {
		return new VocabularyConceptReader(objectService: $this->objects);
	}

	private static function entity(string $uuid, array $data = []): ObjectEntity {
		$entity = new ObjectEntity();
		$entity->setUuid($uuid);
		$entity->setObject($data);
		return $entity;
	}

	public function testByUriLooksUpOneConceptInTheVocabularyRegister(): void {
		$this->objects->expects($this->once())->method('findAll')
			->with(['filters' => ['uri' => 'https://ex.org/c/1', 'register' => 'vocabulary', 'schema' => 'concept'], 'limit' => 1])
			->willReturn([self::entity(uuid: 'c-1')]);

		$this->assertSame('c-1', $this->reader()->byUri(uri: 'https://ex.org/c/1')['id']);
	}

	public function testByUriAnswersNullWhenNothingMatchesOrTheReadFails(): void {
		$this->objects->method('findAll')->willReturnOnConsecutiveCalls([], $this->throwException(new RuntimeException('db')));

		$this->assertNull($this->reader()->byUri(uri: 'https://ex.org/none'));
		$this->assertNull($this->reader()->byUri(uri: 'https://ex.org/broken'));
	}

	public function testSchemeUuidResolvesAUriFirst(): void {
		$this->objects->method('findAll')->willReturn([self::entity(uuid: 'scheme-1')]);
		$this->objects->expects($this->never())->method('find');

		$this->assertSame('scheme-1', $this->reader()->schemeUuid(schemeUriOrUuid: 'https://ex.org/scheme'));
	}

	public function testSchemeUuidFallsBackToTheIdAndThenToNull(): void {
		$this->objects->method('findAll')->willReturn([]);
		$this->objects->method('find')->willReturnOnConsecutiveCalls(
			self::entity(uuid: 'scheme-2'),
			$this->throwException(new RuntimeException('not found'))
		);

		$this->assertSame('scheme-2', $this->reader()->schemeUuid(schemeUriOrUuid: 'scheme-2'));
		$this->assertNull($this->reader()->schemeUuid(schemeUriOrUuid: 'missing'));
	}

	public function testByNotationSearchesWithinTheResolvedScheme(): void {
		$filters = [];
		$this->objects->method('findAll')->willReturnCallback(
			function (array $config) use (&$filters): array {
				$filters[] = $config['filters'];
				if ($config['filters']['schema'] === 'conceptScheme') {
					return [self::entity(uuid: 'scheme-1')];
				}
				return [self::entity(uuid: 'c-7')];
			}
		);

		$concept = $this->reader()->byNotation(scheme: 'https://ex.org/scheme', notation: 'A7');

		$this->assertSame('c-7', $concept['id']);
		$this->assertSame(
			['inScheme' => 'scheme-1', 'notation' => 'A7', 'register' => 'vocabulary', 'schema' => 'concept'],
			$filters[1]
		);
	}

	public function testByNotationAnswersNullForAnUnknownScheme(): void {
		$this->objects->method('findAll')->willReturn([]);
		$this->objects->method('find')->willThrowException(new RuntimeException('not found'));

		$this->assertNull($this->reader()->byNotation(scheme: 'nope', notation: 'A7'));
	}

	public function testMatchingKeepsConceptsWhosePreferredOrAlternativeLabelContainsTheQuery(): void {
		$this->objects->method('findAll')->willReturn([
			self::entity(uuid: 'c-1', data: ['prefLabel' => ['nl' => 'Rood']]),
			self::entity(uuid: 'c-2', data: ['prefLabel' => ['nl' => 'Groen'], 'altLabel' => ['nl' => 'Lichtrood']]),
			self::entity(uuid: 'c-3', data: ['prefLabel' => ['nl' => 'Blauw']]),
			self::entity(uuid: 'c-4', data: ['prefLabel' => 'Rood als tekst']),
		]);

		$matches = $this->reader()->matching(schemeUuid: 'scheme-1', query: 'ROOD');

		$this->assertSame(['c-1', 'c-2'], array_column($matches, 'id'));
	}

	public function testAnEmptyQueryMatchesEveryConcept(): void {
		$this->objects->expects($this->once())->method('findAll')
			->with(['filters' => ['register' => 'vocabulary', 'schema' => 'concept', 'inScheme' => 'scheme-1'], 'limit' => 2000])
			->willReturn([self::entity(uuid: 'c-1'), self::entity(uuid: 'c-2')]);

		$this->assertSame(['c-1', 'c-2'], array_column($this->reader()->matching(schemeUuid: 'scheme-1', query: ''), 'id'));
	}

	public function testMatchingAnswersNullWhenTheSchemeCannotBeRead(): void {
		$this->objects->method('findAll')->willThrowException(new RuntimeException('db'));

		$this->assertNull($this->reader()->matching(schemeUuid: 'scheme-1', query: 'x'));
	}
}
