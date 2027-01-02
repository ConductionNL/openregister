<?php

/**
 * SubjectDraftTextIndex tests: only drafts are read, scoped, in every table;
 * the subject is matched as a whole word (exact) or a substring (ilike); the
 * values that hold it are handed back; a failure finds nothing.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Gdpr\Subject
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Gdpr\Subject;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Service\Gdpr\Subject\SubjectDeclaredFieldIndex;
use OCA\OpenRegister\Service\Gdpr\Subject\SubjectDraftTextIndex;
use OCA\OpenRegister\Service\Gdpr\Subject\SubjectReadScope;
use OCA\OpenRegister\Service\Gdpr\SubjectQuery;
use OCA\OpenRegister\Service\Object\DraftListLens;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Tests for SubjectDraftTextIndex.
 */
#[CoversClass(\OCA\OpenRegister\Service\Gdpr\Subject\SubjectDraftTextIndex::class)]
#[UsesClass(\OCA\OpenRegister\Service\Gdpr\SubjectQuery::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\DraftListLens::class)]
#[UsesClass(\OCA\OpenRegister\Service\Gdpr\Subject\SubjectReadScope::class)]
class SubjectDraftTextIndexTest extends TestCase {

	/**
	 * Every search the index ran: query, rbac, multitenancy.
	 *
	 * @var list<array{0: array, 1: bool, 2: bool}>
	 */
	private array $searches = [];

	/**
	 * The index over two schemas, schema 7 in registers 1 and 2, schema 8 in register 3.
	 *
	 * @param array<string, list<ObjectEntity>|RuntimeException> $answers The drafts per "register/schema".
	 *
	 * @return SubjectDraftTextIndex
	 */
	private function index(array $answers): SubjectDraftTextIndex {
		$schemas = $this->createMock(SchemaMapperInterface::class);
		$seven = new Schema();
		$seven->setId(7);
		$eight = new Schema();
		$eight->setId(8);
		$schemas->method('findAll')->willReturn([$seven, $eight]);
		$registers = $this->createMock(RegisterMapperInterface::class);
		$registers->method('getAllRegisterIdsWithSchema')->willReturnMap([[7, [1, 2]], [8, [3]]]);
		$objects = $this->createMock(SubjectDeclaredFieldIndex::class);
		$objects->method('searchObjects')->willReturnCallback(
			function (array $query, bool $rbac, bool $multitenancy) use ($answers) {
				$this->searches[] = [$query, $rbac, $multitenancy];
				$answer = ($answers[$query['@self']['register'] . '/' . $query['@self']['schema']] ?? []);
				if ($answer instanceof RuntimeException) {
					throw $answer;
				}

				return $answer;
			}
		);

		return new SubjectDraftTextIndex($schemas, $registers, $objects, $this->createMock(LoggerInterface::class));
	}//end index()

	/**
	 * A draft with this uuid and payload.
	 *
	 * @param string               $uuid    The uuid.
	 * @param array<string, mixed> $payload The payload.
	 *
	 * @return ObjectEntity
	 */
	private function draft(string $uuid, array $payload): ObjectEntity {
		$draft = new ObjectEntity();
		$draft->setUuid($uuid);
		$draft->setObject($payload);
		return $draft;
	}//end draft()

	/**
	 * Every table's drafts are read, drafts only, scoped as asked; matched values come back.
	 *
	 * @return void
	 */
	public function testEveryTablesDraftsAreReadScopedAndTheHoldingValuesReturned(): void {
		$found = $this->index(
			[
				'1/7' => [$this->draft('d-1', ['note' => 'Bel JAN@example.nl terug', 'contact' => ['email' => 'jan@example.nl'], 'other' => 'x'])],
				'3/8' => [$this->draft('d-2', ['note' => 'niets'])],
			]
		)->discover(query: new SubjectQuery(subjectId: ' jan@example.nl '), scope: new SubjectReadScope(rbac: false, multitenancy: true));

		$this->assertSame(['uuid:d-1'], array_keys($found));
		$this->assertSame(['Bel JAN@example.nl terug', 'jan@example.nl'], array_column($found['uuid:d-1']['gdprEntities'], 'value'));
		$this->assertSame([SubjectDraftTextIndex::CATEGORY], array_values(array_unique(array_column($found['uuid:d-1']['gdprEntities'], 'category'))));
		$this->assertCount(3, $this->searches);
		foreach ($this->searches as [$query, $rbac, $multitenancy]) {
			$this->assertSame('true', $query['_drafts']);
			$this->assertSame(1000, $query['_limit']);
			$this->assertFalse($rbac);
			$this->assertTrue($multitenancy);
		}
	}//end testEveryTablesDraftsAreReadScopedAndTheHoldingValuesReturned()

	/**
	 * Exact asks for a whole word; ilike for any substring.
	 *
	 * @return void
	 */
	public function testExactIsAWholeWordAndIlikeASubstring(): void {
		$answers = ['1/7' => [$this->draft('d-1', ['name' => 'Janssen']), $this->draft('d-2', ['name' => 'Jan de Vries'])]];

		$this->assertSame(['uuid:d-2'], array_keys($this->index($answers)->discover(query: new SubjectQuery(subjectId: 'jan'))));
		$this->assertSame(['uuid:d-1', 'uuid:d-2'], array_keys($this->index($answers)->discover(query: new SubjectQuery(subjectId: 'jan', mode: 'ilike'))));
	}//end testExactIsAWholeWordAndIlikeASubstring()

	/**
	 * An empty subject searches nothing; a failing table finds nothing there and the rest still runs.
	 *
	 * @return void
	 */
	public function testAnEmptySubjectSearchesNothingAndAFailingTableIsSkipped(): void {
		$this->assertSame([], $this->index([])->discover(query: new SubjectQuery(subjectId: '  ')));
		$this->assertSame([], $this->searches);

		$found = $this->index(['1/7' => new RuntimeException('down'), '2/7' => [$this->draft('d-3', ['name' => 'Jan'])]])
			->discover(query: new SubjectQuery(subjectId: 'Jan'));

		$this->assertSame(['uuid:d-3'], array_keys($found));
	}//end testAnEmptySubjectSearchesNothingAndAFailingTableIsSkipped()

	/**
	 * The draft pass asks the list lens for drafts alone.
	 *
	 * `_drafts=only` is not a value the lens knows, so it read as the work list:
	 * for an owner or an admin every published row, which the pass then
	 * text-scanned and reported as the subject's (cov-newman-5, 10 Dec).
	 *
	 * @spec openspec/specs/gdpr-data-subject-rights/spec.md#scenario-a-published-record-that-mentions-the-subject-is-not-a-draft-hit
	 *
	 * @return void
	 */
	public function testTheSearchAsksTheLensForDraftsAlone(): void {
		$this->index([])->discover(query: new SubjectQuery(subjectId: 'jan@example.nl'));

		$this->assertNotSame([], $this->searches);
		foreach ($this->searches as [$query]) {
			$this->assertSame(DraftListLens::ONLY, (new DraftListLens())->modeFor(query: $query));
		}
	}//end testTheSearchAsksTheLensForDraftsAlone()

	/**
	 * Without a scope the drafts are searched RBAC and tenant scoped.
	 *
	 * @return void
	 */
	public function testWithoutAScopeTheSearchIsFullyScoped(): void {
		$this->index([])->discover(query: new SubjectQuery(subjectId: 'jan@example.nl'));

		$this->assertNotSame([], $this->searches);
		foreach ($this->searches as [, $rbac, $multitenancy]) {
			$this->assertTrue($rbac);
			$this->assertTrue($multitenancy);
		}
	}//end testWithoutAScopeTheSearchIsFullyScoped()
}//end class
