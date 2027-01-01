<?php

/**
 * EntityChangesEndpointsDirectTest
 *
 * RegistersController::changes and SchemasController::changes, the only
 * public controller methods pcov saw no test execute (9,858 tests naming a
 * lib/Controller class): each answers the entity's own edit history through
 * EntityChangesPage, with the request's paging.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/audit-trail-immutable/spec.md#requirement-administrators-read-an-entitys-change-history
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

use OCA\OpenRegister\Controller\RegistersController;
use OCA\OpenRegister\Controller\SchemasController;
use OCA\OpenRegister\Db\AuditTrail;
use OCA\OpenRegister\Db\AuditTrailMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * The two edit-history endpoints, on controllers carrying only what they read.
 */
#[CoversClass(\OCA\OpenRegister\Controller\RegistersController::class)]
#[CoversClass(\OCA\OpenRegister\Controller\SchemasController::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\EntityChangesPage::class)]
#[UsesClass(\OCA\OpenRegister\Db\AuditTrail::class)]
#[UsesClass(\OCA\OpenRegister\Db\AuditTrail\AuditTrailSealedForm::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\ListQuery::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
class EntityChangesEndpointsDirectTest extends TestCase {

	/**
	 * The query the mapper was asked.
	 *
	 * @var ListQuery|null
	 */
	private ?ListQuery $asked = null;

	/**
	 * A controller built without its constructor, holding the request and audit mapper.
	 *
	 * @param class-string $class  The controller class.
	 * @param array        $params The request parameters.
	 * @param array        $rows   The audit rows the mapper answers.
	 *
	 * @return object The controller.
	 */
	private function controller(string $class, array $params, array $rows): object {
		$request = $this->createMock(IRequest::class);
		$request->method('getParams')->willReturn($params);

		$trails = $this->createMock(AuditTrailMapperInterface::class);
		$trails->expects($this->once())->method('findTrail')->willReturnCallback(
			function (ListQuery $query) use ($rows): array {
				$this->asked = $query;

				return $rows;
			}
		);

		$controller = (new ReflectionClass($class))->newInstanceWithoutConstructor();
		(function () use ($request, $trails): void {
			$this->request = $request;
			$this->auditTrailMapper = $trails;
		})->call($controller);

		return $controller;
	}//end controller()

	/**
	 * Audit rows with ids.
	 *
	 * @param int ...$ids The ids.
	 *
	 * @return array<int, AuditTrail> The rows.
	 */
	private function rows(int ...$ids): array {
		$rows = [];
		foreach ($ids as $id) {
			$row = new AuditTrail();
			$row->setId($id);
			$rows[] = $row;
		}

		return $rows;
	}//end rows()

	/**
	 * A register's history reads its own register.* rows, with the request's page and limit.
	 *
	 * @return void
	 */
	public function testARegistersChangesReadItsOwnRowsWithTheRequestsPaging(): void {
		$controller = $this->controller(
			class: RegistersController::class,
			params: ['_page' => '2', '_limit' => '2'],
			rows: $this->rows(5, 4, 3)
		);

		$this->assertInstanceOf(RegistersController::class, $controller);
		$data = $controller->changes(id: 7)->getData();

		$this->assertSame(
			['register' => 7, 'action' => ['register.created', 'register.updated', 'register.deleted']],
			$this->asked?->filters
		);
		$this->assertSame(3, $this->asked->limit);
		$this->assertSame(2, $this->asked->offset);
		$this->assertSame(2, $data['page']);
		$this->assertSame(2, $data['limit']);
		$this->assertTrue($data['hasMore']);
		$this->assertSame([5, 4], array_column($data['results'], 'id'));
	}//end testARegistersChangesReadItsOwnRowsWithTheRequestsPaging()

	/**
	 * A schema's history reads its own schema.* rows; without paging it is the first page of 20.
	 *
	 * @return void
	 */
	public function testASchemasChangesReadItsOwnRowsOnTheDefaultPage(): void {
		$controller = $this->controller(class: SchemasController::class, params: [], rows: $this->rows(9));

		$this->assertInstanceOf(SchemasController::class, $controller);
		$data = $controller->changes(id: 12)->getData();

		$this->assertSame(
			['schema' => 12, 'action' => ['schema.created', 'schema.updated', 'schema.deleted']],
			$this->asked?->filters
		);
		$this->assertSame(['page' => 1, 'limit' => 20, 'hasMore' => false], array_diff_key($data, ['results' => true]));
		$this->assertSame([9], array_column($data['results'], 'id'));
	}//end testASchemasChangesReadItsOwnRowsOnTheDefaultPage()
}//end class
