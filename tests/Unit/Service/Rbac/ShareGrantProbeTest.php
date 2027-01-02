<?php

/**
 * Tests for the share grant probe and the resolver's use of it.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Rbac
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/object-level-sharing-and-private-scope/specs/object-level-sharing/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Rbac;

use OCA\OpenRegister\Service\Rbac\ObjectGrantResolver;
use OCA\OpenRegister\Service\Rbac\ShareGrantProbe;
use OCP\DB\IResult;
use OCP\DB\QueryBuilder\ICompositeExpression;
use OCP\DB\QueryBuilder\IExpressionBuilder;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserManager;
use OCP\Share\IManager;
use OCP\Share\IShare;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\NullLogger;
use RuntimeException;

/**
 * The probe only ever answers "certainly none"; every doubt sends the caller through the walk.
 */
final class ShareGrantProbeTest extends TestCase {

	private const TYPES = [IShare::TYPE_USER, IShare::TYPE_GROUP, IShare::TYPE_REMOTE, IShare::TYPE_REMOTE_GROUP];

	/**
	 * Named parameters the query was built with, in order.
	 *
	 * @var list<mixed>
	 */
	private array $params = [];

	/**
	 * Conditions the query was built with, as "<op> <column> <value>".
	 *
	 * @var list<string>
	 */
	private array $columns = [];

	/**
	 * A container serving a user with the given groups and a database answering $row.
	 *
	 * @param array<string,mixed>|false|RuntimeException $row    What the query fetches, or throws.
	 * @param string[]                                   $groups The caller's groups.
	 * @param bool                                       $known  Whether the user exists.
	 * @param IManager|null                              $shares A share manager to serve as well.
	 *
	 * @return ContainerInterface The container.
	 */
	private function container(array|false|RuntimeException $row, array $groups = [], bool $known = true, ?IManager $shares = null): ContainerInterface {
		$user  = $this->createMock(type: IUser::class);
		$users = $this->createMock(type: IUserManager::class);
		$users->method('get')->willReturn($known === true ? $user : null);
		$groupManager = $this->createMock(type: IGroupManager::class);
		$groupManager->method('getUserGroupIds')->willReturn($groups);

		$result = $this->createMock(type: IResult::class);
		$result->method('fetch')->willReturn($row instanceof RuntimeException ? false : $row);

		$columns = &$this->columns;
		$expr    = $this->createMock(type: IExpressionBuilder::class);
		foreach (['eq', 'in', 'like'] as $method) {
			$expr->method($method)->willReturnCallback(
				static function ($column, $value) use ($method, &$columns): string {
					$columns[] = $method.' '.$column.' '.$value;
					return 'cond';
				}
			);
		}

		$expr->method('orX')->willReturn($this->createMock(type: ICompositeExpression::class));

		$params = &$this->params;
		$qb     = $this->createMock(type: IQueryBuilder::class);
		foreach (['select', 'from', 'innerJoin', 'where', 'andWhere', 'setMaxResults'] as $method) {
			$qb->method($method)->willReturnSelf();
		}

		$qb->method('expr')->willReturn($expr);
		$qb->method('createNamedParameter')->willReturnCallback(
			static function ($value) use (&$params): string {
				$params[] = $value;
				return ':p'.count($params);
			}
		);
		if ($row instanceof RuntimeException) {
			$qb->method('executeQuery')->willThrowException($row);
		} else {
			$qb->method('executeQuery')->willReturn($result);
		}

		$db = $this->createMock(type: IDBConnection::class);
		$db->method('getQueryBuilder')->willReturn($qb);

		$container = $this->createMock(type: ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			static fn (string $id) => match ($id) {
				IUserManager::class => $users,
				IGroupManager::class => $groupManager,
				IDBConnection::class => $db,
				IManager::class => $shares,
				default => new \stdClass(),
			}
		);

		return $container;
	}//end container()

	/**
	 * No candidate row: the caller certainly holds no grant.
	 *
	 * @return void
	 */
	public function testNoCandidateRowMeansNone(): void {
		$probe = new ShareGrantProbe(container: $this->container(row: false, groups: ['staff']));
		$this->assertFalse(condition: $probe->mayHoldGrants(userId: 'alice', shareTypes: self::TYPES));
		$this->assertContains(needle: ['alice', 'staff'], haystack: $this->params);
		$this->assertContains(needle: self::TYPES, haystack: $this->params);
		$this->assertContains(needle: '________-____-____-____-____________', haystack: $this->params);
		$this->assertContains(needle: 'folder', haystack: $this->params);
	}//end testNoCandidateRowMeansNone()

	/**
	 * The query keeps every condition the superset depends on.
	 *
	 * A probe that dropped one of these would answer "none" for a caller the
	 * walk admits: received grants match share_with, issued grants (design D-3)
	 * match uid_initiator, and the name and folder conditions must sit on the
	 * joined file-cache row and the share's item type.
	 *
	 * @return void
	 */
	public function testTheQueryKeepsEveryConditionTheSupersetNeeds(): void {
		(new ShareGrantProbe(container: $this->container(row: false, groups: ['staff'])))->mayHoldGrants(userId: 'alice', shareTypes: self::TYPES);

		$joined = implode("\n", $this->columns);
		$this->assertStringContainsString(needle: 'eq f.fileid s.file_source', haystack: $joined);
		$this->assertMatchesRegularExpression(pattern: '/^eq s\.item_type :p\d+$/m', string: $joined);
		$this->assertMatchesRegularExpression(pattern: '/^in s\.share_type :p\d+$/m', string: $joined);
		$this->assertMatchesRegularExpression(pattern: '/^like f\.name :p\d+$/m', string: $joined);
		$this->assertMatchesRegularExpression(pattern: '/^in s\.share_with :p\d+$/m', string: $joined);
		$this->assertMatchesRegularExpression(pattern: '/^eq s\.uid_initiator :p\d+$/m', string: $joined);
		$this->assertMatchesRegularExpression(pattern: '/^eq s\.uid_owner :p\d+$/m', string: $joined);
	}//end testTheQueryKeepsEveryConditionTheSupersetNeeds()

	/**
	 * The issued side binds the caller's own id, not one of their groups.
	 *
	 * The principals list puts the caller first; the initiator and owner
	 * conditions read that first entry, so a group id there would widen or
	 * narrow the probe to the wrong rows.
	 *
	 * @return void
	 */
	public function testTheIssuedSideBindsTheCallerNotAGroup(): void {
		$probe = new ShareGrantProbe(container: $this->container(row: false, groups: ['staff', 'admin']));
		$probe->mayHoldGrants(userId: 'alice', shareTypes: self::TYPES);

		$this->assertSame(expected: ['alice', 'staff', 'admin'], actual: $this->params[3]);
		$this->assertSame(expected: ['alice', 'alice'], actual: array_slice($this->params, 4));
	}//end testTheIssuedSideBindsTheCallerNotAGroup()

	/**
	 * A candidate row: the caller may hold a grant.
	 *
	 * @return void
	 */
	public function testACandidateRowMeansMaybe(): void {
		$probe = new ShareGrantProbe(container: $this->container(row: ['id' => 7]));
		$this->assertTrue(condition: $probe->mayHoldGrants(userId: 'alice', shareTypes: self::TYPES));
	}//end testACandidateRowMeansMaybe()

	/**
	 * Every doubt answers "maybe", never "none".
	 *
	 * @return void
	 */
	public function testEveryDoubtMeansMaybe(): void {
		$this->assertTrue(
			condition: (new ShareGrantProbe(container: $this->container(row: false, groups: [], known: false)))->mayHoldGrants(userId: 'ghost', shareTypes: self::TYPES),
			message: 'unknown user'
		);
		$this->assertTrue(
			condition: (new ShareGrantProbe(container: $this->container(row: new RuntimeException('db'))))->mayHoldGrants(userId: 'alice', shareTypes: self::TYPES),
			message: 'query fails'
		);
		$this->assertTrue(
			condition: (new ShareGrantProbe(container: $this->container(row: false, groups: array_map('strval', range(1, 1000)))))->mayHoldGrants(userId: 'alice', shareTypes: self::TYPES),
			message: 'too many groups'
		);

		$bare = $this->createMock(type: ContainerInterface::class);
		$bare->method('get')->willReturn(new \stdClass());
		$this->assertTrue(
			condition: (new ShareGrantProbe(container: $bare))->mayHoldGrants(userId: 'alice', shareTypes: self::TYPES),
			message: 'no services'
		);

		$throws = $this->createMock(type: ContainerInterface::class);
		$throws->method('get')->willThrowException(new RuntimeException('x'));
		$this->assertTrue(
			condition: (new ShareGrantProbe(container: $throws))->mayHoldGrants(userId: 'alice', shareTypes: self::TYPES),
			message: 'container throws'
		);
	}//end testEveryDoubtMeansMaybe()

	/**
	 * When the probe says none, the resolver grants nothing without reading a share.
	 *
	 * @return void
	 */
	public function testResolverSkipsTheWalkWhenTheProbeSaysNone(): void {
		$manager = $this->createMock(type: IManager::class);
		$manager->expects($this->never())->method('getSharedWith');
		$manager->expects($this->never())->method('getSharesBy');

		$resolver = new ObjectGrantResolver(logger: new NullLogger(), container: $this->container(row: false, groups: [], known: true, shares: $manager));
		$this->assertSame(expected: [], actual: $resolver->grantedObjectUuids(userId: 'alice'));
		$this->assertFalse(condition: $resolver->hasAnyGrant(userId: 'alice'));
	}//end testResolverSkipsTheWalkWhenTheProbeSaysNone()

	/**
	 * When the probe says maybe, the resolver takes the full walk.
	 *
	 * @return void
	 */
	public function testResolverWalksWhenTheProbeSaysMaybe(): void {
		$manager = $this->createMock(type: IManager::class);
		$manager->expects($this->exactly(count: 4))->method('getSharedWith')->willReturn([]);
		$manager->expects($this->exactly(count: 4))->method('getSharesBy')->willReturn([]);

		$resolver = new ObjectGrantResolver(logger: new NullLogger(), container: $this->container(row: ['id' => 1], groups: [], known: true, shares: $manager));
		$this->assertSame(expected: [], actual: $resolver->grantedObjectUuids(userId: 'alice'));
	}//end testResolverWalksWhenTheProbeSaysMaybe()
}//end class
