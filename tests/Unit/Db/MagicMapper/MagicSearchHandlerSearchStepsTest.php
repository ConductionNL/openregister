<?php

/**
 * MagicSearchHandler search steps: the page offset, the search term, the
 * fuzzy switch, the parent a record hangs under, the metadata column an
 * order field names, and the direction of an order field.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

use OCA\OpenRegister\Db\MagicMapper\FieldOrder;
use OCA\OpenRegister\Db\MagicMapper\MagicSearchHandler;
use OCA\OpenRegister\Db\MagicMapper\TableSearch;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterSchema;
use OCA\OpenRegister\Db\Schema;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Db\MagicMapper\MagicSearchHandler::class)]
#[CoversClass(\OCA\OpenRegister\Db\MagicMapper\FieldOrder::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\TableSearch::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register::class)]
#[UsesClass(\OCA\OpenRegister\Db\RegisterSchema::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\AccessDeclarationValidators::class)]
final class MagicSearchHandlerSearchStepsTest extends TestCase {

	/**
	 * Invoke a private step on a handler built without collaborators.
	 *
	 * @param string $method  The step
	 * @param mixed  ...$args The arguments
	 *
	 * @return mixed
	 */
	private function step(string $method, mixed ...$args): mixed {
		$handler = (new \ReflectionClass(MagicSearchHandler::class))->newInstanceWithoutConstructor();
		return (new \ReflectionMethod(MagicSearchHandler::class, $method))->invoke($handler, ...$args);
	}//end step()

	/**
	 * Offsets a query asks for.
	 *
	 * @return array<string, array{0: array<string, mixed>, 1: int|null, 2: mixed}>
	 */
	public static function offsets(): array {
		return [
			'nothing'                  => [[], 20, null],
			'offset only'              => [['_offset' => 40], 20, 40],
			'page 1'                   => [['_page' => 1], 20, 0],
			'page 3'                   => [['_page' => '3'], 20, 40],
			'offset wins over page'    => [['_page' => 3, '_offset' => 5], 20, 5],
			'page without limit'       => [['_page' => 3], null, null],
		];
	}//end offsets()

	/**
	 * `_offset` as given, else the start of the 1-indexed `_page` when there is a limit.
	 *
	 * @param array<string, mixed> $query    The query
	 * @param int|null             $limit    The normalised limit
	 * @param mixed                $expected The offset
	 *
	 * @return void
	 */
	#[DataProvider('offsets')]
	public function testThePageOffset(array $query, ?int $limit, mixed $expected): void {
		$this->assertSame($expected, $this->step('pageOffset', $query, $limit));
	}//end testThePageOffset()

	/**
	 * The search term is trimmed; absent or blank is none.
	 *
	 * @return void
	 */
	public function testTheSearchTerm(): void {
		$this->assertNull($this->step('searchTermOf', []));
		$this->assertNull($this->step('searchTermOf', ['_search' => '   ']));
		$this->assertSame('foo bar', $this->step('searchTermOf', ['_search' => '  foo bar ']));
	}//end testTheSearchTerm()

	/**
	 * Without `_fuzzy` on, fuzzy is off without asking the database.
	 *
	 * @return void
	 */
	public function testFuzzyOffNeedsNoDatabase(): void {
		foreach ([[], ['_fuzzy' => false], ['_fuzzy' => 'false'], ['_fuzzy' => '0'], ['_fuzzy' => 0], ['_fuzzy' => 'yes']] as $query) {
			$this->assertFalse($this->step('fuzzyEnabled', $query));
		}
	}//end testFuzzyOffNeedsNoDatabase()

	/**
	 * Fuzzy stays off without an explicit `_fuzzy`, even where pg_trgm is installed.
	 *
	 * @return void
	 */
	public function testFuzzyIsOffByDefaultEvenWithPgTrgmInstalled(): void {
		$handler = (new \ReflectionClass(MagicSearchHandler::class))->newInstanceWithoutConstructor();
		$probe   = (new \ReflectionClass(\OCA\OpenRegister\Db\MagicMapper\MagicPgTrgmProbe::class))->newInstanceWithoutConstructor();
		(new \ReflectionProperty($probe, 'available'))->setValue($probe, true);
		(new \ReflectionProperty(MagicSearchHandler::class, 'trgmProbe'))->setValue($handler, $probe);
		$fuzzy = new \ReflectionMethod(MagicSearchHandler::class, 'fuzzyEnabled');

		$this->assertFalse($fuzzy->invoke($handler, []));
		$this->assertFalse($fuzzy->invoke($handler, ['_fuzzy' => 'false']));
		$this->assertTrue($fuzzy->invoke($handler, ['_fuzzy' => true]));
	}//end testFuzzyIsOffByDefaultEvenWithPgTrgmInstalled()

	/**
	 * A table search over a schema whose hierarchy hangs records under `parent`.
	 *
	 * @param bool $hierarchy Whether the schema declares a hierarchy
	 *
	 * @return TableSearch
	 */
	private function tableSearch(bool $hierarchy): TableSearch {
		$schema = new Schema();
		if ($hierarchy === true) {
			$schema->setConfiguration([Schema::HIERARCHY_ANNOTATION => ['parent' => 'parent']]);
		}

		return new TableSearch(table: new RegisterSchema(register: new Register(), schema: $schema), tableName: 't');
	}//end tableSearch()

	/**
	 * An object whose `parent` property holds the given value.
	 *
	 * @param mixed $parent The value
	 *
	 * @return ObjectEntity
	 */
	private function objectUnder(mixed $parent): ObjectEntity {
		$object = new ObjectEntity();
		$object->setObject(['parent' => $parent]);
		return $object;
	}//end objectUnder()

	/**
	 * The parent-hidden mark of an object.
	 *
	 * @param ObjectEntity $object The object
	 *
	 * @return bool|null
	 */
	private function parentHidden(ObjectEntity $object): ?bool {
		return (new \ReflectionProperty(ObjectEntity::class, 'parentHidden'))->getValue($object);
	}//end parentHidden()

	/**
	 * A record under a hidden parent, named by id or by reference, is marked; nothing else is.
	 *
	 * @return void
	 */
	public function testRecordsUnderAHiddenParentAreMarked(): void {
		$objects = [
			'plain'     => $this->objectUnder('p-1'),
			'value'     => $this->objectUnder(['value' => 'p-2']),
			'id'        => $this->objectUnder(['id' => 'p-1']),
			'readable'  => $this->objectUnder('p-9'),
			'number'    => $this->objectUnder(7),
			'none'      => $this->objectUnder(null),
		];

		$this->step('markHiddenParents', array_values($objects), ['p-1', 'p-2', '7'], $this->tableSearch(hierarchy: true));

		$marks = array_map(fn (ObjectEntity $object): ?bool => $this->parentHidden($object), $objects);
		$this->assertSame(
			['plain' => true, 'value' => true, 'id' => true, 'readable' => null, 'number' => null, 'none' => null],
			$marks
		);
	}//end testRecordsUnderAHiddenParentAreMarked()

	/**
	 * No root read, no hidden parents, or no hierarchy: nothing is marked.
	 *
	 * @return void
	 */
	public function testNothingIsMarkedOutsideAHiddenRootRead(): void {
		foreach ([[null, true], [[], true], [['p-1'], false]] as [$hidden, $hierarchy]) {
			$object = $this->objectUnder('p-1');
			$this->step('markHiddenParents', [$object], $hidden, $this->tableSearch(hierarchy: $hierarchy));
			$this->assertNull($this->parentHidden($object));
		}
	}//end testNothingIsMarkedOutsideAHiddenRootRead()

	/**
	 * `@self.<field>` and a sortable metadata column name a column; a property does not.
	 *
	 * @return void
	 */
	public function testTheMetadataColumnOfAnOrderField(): void {
		$this->assertSame('_created', $this->step('metadataSortColumn', '@self.created'));
		$this->assertSame('_created', $this->step('metadataSortColumn', '_created'));
		$this->assertNull($this->step('metadataSortColumn', 'title'));
	}//end testTheMetadataColumnOfAnOrderField()

	/**
	 * ASC or DESC in any case is kept upper-cased; anything else orders ascending.
	 *
	 * @return void
	 */
	public function testTheDirectionOfAnOrderField(): void {
		$this->assertSame('DESC', FieldOrder::direction(requested: 'desc'));
		$this->assertSame('ASC', FieldOrder::direction(requested: 'Asc'));
		$this->assertSame('ASC', FieldOrder::direction(requested: 'sideways'));
	}//end testTheDirectionOfAnOrderField()
}//end class
