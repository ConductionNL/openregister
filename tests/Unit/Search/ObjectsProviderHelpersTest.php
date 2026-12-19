<?php

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search;

use OCA\OpenRegister\Search\ObjectsChunkSearch;
use OCA\OpenRegister\Search\ObjectsFileArm;
use OCA\OpenRegister\Search\ObjectsProvider;
use OCA\OpenRegister\Search\ObjectsSearchWindow;
use OCP\Search\IFilter;
use OCP\Search\ISearchQuery;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;

/**
 * Characterisation tests for the small helpers of ObjectsProvider: the
 * created-date range, the register reference, a file hit's title and a
 * rendered row's schema id.
 */
class ObjectsProviderHelpersTest extends TestCase {

	/**
	 * Call a private method of a provider built without its constructor.
	 *
	 * @param string $method The method.
	 * @param array  $args   Named arguments.
	 *
	 * @return mixed The result.
	 */
	private function call(string $method, array $args): mixed {
		$provider = (new ReflectionClass(ObjectsProvider::class))->newInstanceWithoutConstructor();
		$reflected = new ReflectionMethod(ObjectsProvider::class, $method);

		return $reflected->invokeArgs($provider, $args);
	}//end call()

	/**
	 * Call a private static method of a helper class.
	 *
	 * @param string $class  The class.
	 * @param string $method The method.
	 * @param array  $args   Named arguments.
	 *
	 * @return mixed The result.
	 */
	private function callStatic(string $class, string $method, array $args): mixed {
		return (new ReflectionMethod($class, $method))->invokeArgs(null, $args);
	}//end callStatic()

	/**
	 * Call a method of a helper instance with named arguments.
	 *
	 * @param object $helper The helper.
	 * @param string $method The method.
	 * @param array  $args   Named arguments.
	 *
	 * @return mixed The result.
	 */
	private function callOn(object $helper, string $method, array $args): mixed {
		return (new ReflectionMethod($helper, $method))->invokeArgs($helper, $args);
	}//end callOn()

	/**
	 * A query answering the given filters.
	 *
	 * @param array<string, mixed> $filters Filter name => value.
	 *
	 * @return ISearchQuery The query.
	 */
	private function query(array $filters): ISearchQuery {
		$query = $this->createMock(ISearchQuery::class);
		$query->method('getFilter')->willReturnCallback(function (string $name) use ($filters) {
			if (array_key_exists($name, $filters) === false) {
				return null;
			}

			$filter = $this->createMock(IFilter::class);
			$filter->method('get')->willReturn($filters[$name]);
			return $filter;
		});

		return $query;
	}//end query()

	public function testNoRangeLeavesTheQueryAlone(): void {
		$this->assertSame(['_search' => 'x'], $this->callOn(new ObjectsSearchWindow(), 'withCreatedRange', ['searchQuery' => ['_search' => 'x'], 'query' => $this->query([])]));
	}

	public function testSinceAloneIsALowerBound(): void {
		$out = $this->callOn(new ObjectsSearchWindow(), 'withCreatedRange', ['searchQuery' => [], 'query' => $this->query(['since' => '2026-01-01'])]);
		$this->assertSame(['@self' => ['created' => ['$gte' => '2026-01-01']]], $out);
	}

	public function testUntilAloneIsAnUpperBound(): void {
		$out = $this->callOn(new ObjectsSearchWindow(), 'withCreatedRange', ['searchQuery' => [], 'query' => $this->query(['until' => '2026-02-01'])]);
		$this->assertSame(['@self' => ['created' => ['$lte' => '2026-02-01']]], $out);
	}

	public function testSinceAndUntilAreOneRange(): void {
		$out = $this->callOn(new ObjectsSearchWindow(), 'withCreatedRange', ['searchQuery' => [], 'query' => $this->query(['since' => 'a', 'until' => 'b'])]);
		$this->assertSame(['@self' => ['created' => ['$gte' => 'a', '$lte' => 'b']]], $out);
	}

	public function testUntilJoinsARangeAlreadyInTheQuery(): void {
		$in = ['@self' => ['created' => ['$gt' => 'z']]];
		$out = $this->callOn(new ObjectsSearchWindow(), 'withCreatedRange', ['searchQuery' => $in, 'query' => $this->query(['until' => 'b'])]);
		$this->assertSame(['@self' => ['created' => ['$gt' => 'z', '$lte' => 'b']]], $out);
	}

	public function testANumericRegisterReferenceIsAnInt(): void {
		$this->assertSame(7, $this->call('registerReference', ['register' => ' 7 ']));
	}

	public function testASlugRegisterReferenceTravelsAsWritten(): void {
		$this->assertSame('zaken', $this->call('registerReference', ['register' => ' zaken ']));
	}

	public function testAFileTitleIsTheFileNameWithItsMember(): void {
		$title = $this->callStatic(ObjectsFileArm::class, 'fileTitle', ['hit' => ['fileName' => 'a.zip', 'member' => 'b.txt'], 'owner' => ['title' => 'Owner']]);
		$this->assertSame('a.zip › b.txt', $title);
	}

	public function testANamelessFileIsTitledByItsOwner(): void {
		$this->assertSame('Owner', $this->callStatic(ObjectsFileArm::class, 'fileTitle', ['hit' => ['fileName' => ''], 'owner' => ['title' => 'Owner']]));
	}

	public function testARowSchemaIdIsReadFromSelf(): void {
		$this->assertSame(12, $this->callStatic(ObjectsChunkSearch::class, 'rowSchemaId', ['row' => ['@self' => ['schema' => '12']]]));
	}

	public function testARowWithoutANumericSchemaHasNone(): void {
		$this->assertNull($this->callStatic(ObjectsChunkSearch::class, 'rowSchemaId', ['row' => 'not-a-row']));
		$this->assertNull($this->callStatic(ObjectsChunkSearch::class, 'rowSchemaId', ['row' => ['@self' => 'x']]));
		$this->assertNull($this->callStatic(ObjectsChunkSearch::class, 'rowSchemaId', ['row' => ['@self' => ['schema' => 'slug']]]));
	}
}//end class
