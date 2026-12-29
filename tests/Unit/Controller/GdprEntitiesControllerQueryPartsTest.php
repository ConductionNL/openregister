<?php

/**
 * The query parts of the GDPR entity list: its filters, its row shape and its relation scope.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller;

use OCA\OpenRegister\Controller\GdprEntitiesController;
use OCA\OpenRegister\Tests\Unit\Controller\Support\GdprEntitiesControllerFactory;
use OCA\OpenRegister\Db\GdprEntityMapper;
use OCA\OpenRegister\Kernel\Contracts\Files\EntityMentionDecisionsInterface;
use OCA\OpenRegister\Service\Decision\DecisionVisibility;
use OCA\OpenRegister\Service\OrganisationService;
use OCP\DB\QueryBuilder\IExpressionBuilder;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionMethod;

/**
 * Each part is read on its own, through the private method the list and its count share.
 */
class GdprEntitiesControllerQueryPartsTest extends TestCase {

	/**
	 * The expressions the query builder was asked for, in order.
	 *
	 * @var array<int, string>
	 */
	private array $calls = [];

	/**
	 * Run one private method of the controller.
	 *
	 * @param string $method The method name.
	 * @param array  $args   Its named arguments.
	 *
	 * @return mixed What it returns.
	 */
	private function call(string $method, array $args): mixed {
		$controller = GdprEntitiesControllerFactory::create(
			$this->createMock(IRequest::class),
			$this->createMock(GdprEntityMapper::class),
			$this->createMock(EntityMentionDecisionsInterface::class),
			$this->createMock(IDBConnection::class),
			$this->createMock(LoggerInterface::class),
			$this->createMock(IUserSession::class),
			$this->createMock(IGroupManager::class),
			$this->createMock(OrganisationService::class),
			$this->createMock(DecisionVisibility::class)
		);

		return (new ReflectionMethod(GdprEntitiesController::class, $method))->invoke($controller, ...$args);
	}

	/**
	 * A query builder that records every expression, join and condition it is given.
	 *
	 * @return IQueryBuilder The recording builder.
	 */
	private function recordingQuery(): IQueryBuilder {
		$expr = $this->createMock(IExpressionBuilder::class);
		$expr->method('eq')->willReturnCallback(function (string $column, mixed $value): string {
			$this->calls[] = "eq $column ".(is_string($value) ? $value : 'param');
			return "eq:$column";
		});
		$expr->method('iLike')->willReturnCallback(function (string $column, mixed $value): string {
			$this->calls[] = "ilike $column $value";
			return "ilike:$column";
		});
		$expr->method('in')->willReturnCallback(function (string $column, mixed $value): string {
			$this->calls[] = "in $column $value";
			return "in:$column";
		});

		$qb = $this->createMock(IQueryBuilder::class);
		$qb->method('expr')->willReturn($expr);
		$qb->method('createNamedParameter')->willReturnCallback(
			static fn (mixed $value): string => ':'.(is_array($value) ? implode(',', $value) : $value)
		);
		$qb->method('andWhere')->willReturnCallback(function (mixed $condition) use ($qb): IQueryBuilder {
			$this->calls[] = "where $condition";
			return $qb;
		});
		$qb->method('innerJoin')->willReturnCallback(function (string $from, string $table, string $alias) use ($qb): IQueryBuilder {
			$this->calls[] = "join $from $table $alias";
			return $qb;
		});

		return $qb;
	}

	/**
	 * Every filter given narrows the query: the search as a substring, type and category exactly.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/avg-verwerkingsregister/spec.md
	 */
	public function testEveryGivenFilterNarrowsTheQuery(): void {
		$this->call(method: 'applySearchFilters', args: ['qb' => $this->recordingQuery(), 'filters' => ['search' => 'jan', 'type' => 'NAME', 'category' => 'identity']]);

		$this->assertSame(
			expected: [
				'ilike e.value :%jan%',
				'where ilike:e.value',
				'eq e.type :NAME',
				'where eq:e.type',
				'eq e.category :identity',
				'where eq:e.category',
			],
			actual: $this->calls
		);
	}

	/**
	 * An empty filter adds no condition; the others still apply.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/avg-verwerkingsregister/spec.md
	 */
	public function testAnEmptyFilterAddsNoCondition(): void {
		$this->call(method: 'applySearchFilters', args: ['qb' => $this->recordingQuery(), 'filters' => ['search' => '', 'type' => '', 'category' => 'contact']]);

		$this->assertSame(expected: ['eq e.category :contact', 'where eq:e.category'], actual: $this->calls);
	}

	/**
	 * A list row answers with typed ids and counts under the API's own keys.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/avg-verwerkingsregister/spec.md
	 */
	public function testAListRowIsMappedToTheResponseShape(): void {
		$row = [
			'id'             => '7',
			'uuid'           => 'u-7',
			'type'           => 'EMAIL',
			'value'          => 'a@b.nl',
			'category'       => 'contact',
			'detected_at'    => '2026-01-01',
			'updated_at'     => '2026-01-02',
			'relation_count' => '3',
		];

		$this->assertSame(
			expected: [
				'id'            => 7,
				'uuid'          => 'u-7',
				'type'          => 'EMAIL',
				'value'         => 'a@b.nl',
				'category'      => 'contact',
				'detectedAt'    => '2026-01-01',
				'updatedAt'     => '2026-01-02',
				'relationCount' => 3,
			],
			actual: $this->call(method: 'entityRow', args: ['row' => $row])
		);
	}

	/**
	 * Relations are scoped through their entity's organisation.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/avg-verwerkingsregister/spec.md
	 */
	public function testRelationsAreScopedThroughTheirEntitysOrganisation(): void {
		$this->call(method: 'narrowRelationsToOrganisations', args: ['qb' => $this->recordingQuery(), 'orgUuids' => ['org-1', 'org-2']]);

		$this->assertSame(
			expected: [
				'eq r.entity_id e.id',
				'join r openregister_entities e',
				'in e.organisation :org-1,org-2',
				'where in:e.organisation',
			],
			actual: $this->calls
		);
	}
}
