<?php

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Controller;

use OCA\OpenRegister\Controller\ObjectsController;
use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * A magic-table listing counts its grand total only when the page cannot tell it.
 *
 * @spec openspec/specs/magic-table-reads/spec.md
 */
class ObjectsControllerListingTotalTest extends TestCase {

	private function paginate(array $query, array $params, int $rowsOnPage, ?int $countAnswer): array {
		$mapper = $this->createMock(MagicMapper::class);
		if ($countAnswer === null) {
			$mapper->expects($this->never())->method('countObjectsInRegisterSchemaTable');
		} else {
			$mapper->expects($this->once())->method('countObjectsInRegisterSchemaTable')->willReturn($countAnswer);
		}

		$listing = [
			'query' => $query,
			'params' => $params,
			'magicMapper' => $mapper,
			'resolved' => ['registerEntity' => new Register(), 'schemaEntity' => new Schema()],
		];

		$reflection = new ReflectionClass(ObjectsController::class);
		$controller = $reflection->newInstanceWithoutConstructor();
		$method = $reflection->getMethod('paginateMagicResults');

		return $method->invoke($controller, $listing, $rowsOnPage);
	}

	public function testAShortFirstPageIsItsOwnTotalWithoutACount(): void {
		$page = $this->paginate(['_limit' => 20], [], 7, null);

		$this->assertSame(7, $page['total']);
		$this->assertSame(1, $page['pages']);
	}

	public function testAShortLaterPageAddsItsOffset(): void {
		$page = $this->paginate(['_limit' => 20, '_page' => 3], [], 5, null);

		$this->assertSame(45, $page['total']);
		$this->assertSame(3, $page['pages']);
		$this->assertSame(3, $page['page']);
	}

	public function testAShortPageByOffsetAddsTheOffset(): void {
		$page = $this->paginate(['_limit' => 10, '_offset' => 30], [], 4, null);

		$this->assertSame(34, $page['total']);
	}

	public function testAnEmptyFirstPageIsZeroWithoutACount(): void {
		$page = $this->paginate(['_limit' => 20], [], 0, null);

		$this->assertSame(0, $page['total']);
	}

	public function testAFullPageIsCounted(): void {
		$page = $this->paginate(['_limit' => 20], [], 20, 95);

		$this->assertSame(95, $page['total']);
		$this->assertSame(5, $page['pages']);
	}

	public function testAnEmptyPagePastTheEndIsCounted(): void {
		$page = $this->paginate(['_limit' => 20, '_page' => 9], [], 0, 41);

		$this->assertSame(41, $page['total']);
	}

	public function testNoTotalFromAUrlSkipsTheCount(): void {
		$page = $this->paginate(['_limit' => 20], ['_noTotal' => 'true'], 20, null);

		$this->assertNull($page['total']);
	}

	public function testCountFalseStillReportsNoTotalOnAShortPage(): void {
		$page = $this->paginate(['_limit' => 20], ['_count' => 'false'], 3, null);

		$this->assertNull($page['total']);
	}
}
