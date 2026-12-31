<?php

/**
 * The page of edit rows for one schema or register: the kind check, the page and limit bounds and the has-more probe.
 *
 * @category  Test
 * @package   OCA\OpenRegister\Tests\Unit\Controller\Support
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://www.OpenRegister.app
 *
 * @spec openspec/specs/audit-trail-immutable/spec.md#requirement-administrators-read-an-entitys-change-history
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use InvalidArgumentException;
use JsonSerializable;
use OCA\OpenRegister\Controller\Support\EntityChangesPage;
use OCA\OpenRegister\Db\AuditTrailMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(EntityChangesPage::class)]
class EntityChangesPageTest extends TestCase {

	/**
	 * A reader whose audit mapper records the query it got and answers the given number of rows.
	 *
	 * @param int $rowCount Rows to answer.
	 *
	 * @return array{0: EntityChangesPage, 1: \stdClass} The reader and the box holding the seen query.
	 */
	private function pageWith(int $rowCount): array {
		$seen = new \stdClass();
		$seen->query = null;
		$rows = [];
		for ($i = 1; $i <= $rowCount; $i++) {
			$row = $this->createMock(JsonSerializable::class);
			$row->method('jsonSerialize')->willReturn(['id' => $i]);
			$rows[] = $row;
		}

		$mapper = $this->createMock(AuditTrailMapperInterface::class);
		$mapper->method('findTrail')->willReturnCallback(
			static function (ListQuery $query) use ($seen, $rows): array {
				$seen->query = $query;
				return $rows;
			}
		);

		return [new EntityChangesPage(auditTrails: $mapper), $seen];
	}

	public function testAKindWithoutEditHistoryIsRefused(): void {
		[$reader] = $this->pageWith(0);

		$this->expectException(InvalidArgumentException::class);
		$reader->read('object', 3, []);
	}

	public function testTheDefaultPageAsksOneRowMoreThanTheLimitFilteredOnTheEntity(): void {
		[$reader, $seen] = $this->pageWith(0);

		$result = $reader->read('schema', 7, []);

		$this->assertSame(21, $seen->query->limit);
		$this->assertSame(0, $seen->query->offset);
		$this->assertSame(
			['schema' => 7, 'action' => ['schema.created', 'schema.updated', 'schema.deleted']],
			$seen->query->filters
		);
		$this->assertSame(['created' => 'DESC', 'id' => 'DESC'], $seen->query->sort);
		$this->assertSame(['results' => [], 'page' => 1, 'limit' => 20, 'hasMore' => false], $result);
	}

	public function testARegisterIsFilteredOnItsOwnActions(): void {
		[$reader, $seen] = $this->pageWith(0);

		$reader->read('register', 2, []);

		$this->assertSame(
			['register' => 2, 'action' => ['register.created', 'register.updated', 'register.deleted']],
			$seen->query->filters
		);
	}

	public function testALaterPageOffsetsByWholePages(): void {
		[$reader, $seen] = $this->pageWith(0);

		$result = $reader->read('schema', 1, ['_page' => '3', '_limit' => '10']);

		$this->assertSame(20, $seen->query->offset);
		$this->assertSame(11, $seen->query->limit);
		$this->assertSame(3, $result['page']);
		$this->assertSame(10, $result['limit']);
	}

	public function testTheLimitIsClampedBetweenOneAndTheMaximum(): void {
		[$reader] = $this->pageWith(0);

		$this->assertSame(100, $reader->read('schema', 1, ['_limit' => 5000])['limit']);
		$this->assertSame(1, $reader->read('schema', 1, ['_limit' => 0])['limit']);
		$this->assertSame(1, $reader->read('schema', 1, ['_limit' => -4])['limit']);
	}

	public function testAPageBelowOneReadsPageOne(): void {
		[$reader, $seen] = $this->pageWith(0);

		$result = $reader->read('schema', 1, ['_page' => 0]);

		$this->assertSame(1, $result['page']);
		$this->assertSame(0, $seen->query->offset);
	}

	public function testTheExtraRowOnlySignalsAnotherPageAndIsNotReturned(): void {
		[$reader] = $this->pageWith(3);

		$result = $reader->read('schema', 1, ['_limit' => 2]);

		$this->assertTrue($result['hasMore']);
		$this->assertSame([['id' => 1], ['id' => 2]], $result['results']);
	}

	public function testAFullPageWithoutTheExtraRowHasNoMore(): void {
		[$reader] = $this->pageWith(2);

		$result = $reader->read('schema', 1, ['_limit' => 2]);

		$this->assertFalse($result['hasMore']);
		$this->assertSame([['id' => 1], ['id' => 2]], $result['results']);
	}
}
