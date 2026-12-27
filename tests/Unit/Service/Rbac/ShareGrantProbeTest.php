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
		$user  = $this->createMock(IUser::class);
		$users = $this->createMock(IUserManager::class);
		$users->method('get')->willReturn($known === true ? $user : null);
		$groupManager = $this->createMock(IGroupManager::class);
		$groupManager->method('getUserGroupIds')->willReturn($groups);

		$result = $this->createMock(IResult::class);
		$result->method('fetch')->willReturn($row instanceof RuntimeException ? false : $row);

		$columns = &$this->columns;
		$expr    = $this->createMock(IExpressionBuilder::class);
		foreach (['eq', 'in', 'like'] as $method) {
			$expr->method($method)->willReturnCallback(
				static function ($column, $value) use ($method, &$columns): string {
					$columns[] = $method.' '.$column.' '.$value;
					return 'cond';
				}
			);
		}

		$expr->method('orX')->willReturn($this->createMock(ICompositeExpression::class));

		$params = &$this->params;
		$qb     = $this->createMock(IQueryBuilder::class);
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

		$db = $this->createMock(IDBConnection::class);
		$db->method('getQueryBuilder')->willReturn($qb);

		$container = $this->createMock(ContainerInterface::class);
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
		$probe = new ShareGrantProbe($this->container(false, ['staff']));
		$this->assertFalse($probe->mayHoldGrants('alice', self::TYPES));
		$this->assertContains(['alice', 'staff'], $this->params);
		$this->assertContains(self::TYPES, $this->params);
		$this->assertContains('________-____-____-____-____________', $this->params);
		$this->assertContains('folder', $this->params);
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
		(new ShareGrantProbe($this->container(false, ['staff'])))->mayHoldGrants('alice', self::TYPES);

		$joined = implode("\n", $this->columns);
		$this->assertStringContainsString('eq f.fileid s.file_source', $joined);
		$this->assertMatchesRegularExpression('/^eq s\.item_type :p\d+$/m', $joined);
		$this->assertMatchesRegularExpression('/^in s\.share_type :p\d+$/m', $joined);
		$this->assertMatchesRegularExpression('/^like f\.name :p\d+$/m', $joined);
		$this->assertMatchesRegularExpression('/^in s\.share_with :p\d+$/m', $joined);
		$this->assertMatchesRegularExpression('/^eq s\.uid_initiator :p\d+$/m', $joined);
		$this->assertMatchesRegularExpression('/^eq s\.uid_owner :p\d+$/m', $joined);
	}//end testTheQueryKeepsEveryConditionTheSupersetNeeds()

	/**
	 * A candidate row: the caller may hold a grant.
	 *
	 * @return void
	 */
	public function testACandidateRowMeansMaybe(): void {
		$probe = new ShareGrantProbe($this->container(['id' => 7]));
		$this->assertTrue($probe->mayHoldGrants('alice', self::TYPES));
	}//end testACandidateRowMeansMaybe()

	/**
	 * Every doubt answers "maybe", never "none".
	 *
	 * @return void
	 */
	public function testEveryDoubtMeansMaybe(): void {
		$this->assertTrue((new ShareGrantProbe($this->container(false, [], false)))->mayHoldGrants('ghost', self::TYPES), 'unknown user');
		$this->assertTrue((new ShareGrantProbe($this->container(new RuntimeException('db'))))->mayHoldGrants('alice', self::TYPES), 'query fails');
		$this->assertTrue(
			(new ShareGrantProbe($this->container(false, array_map('strval', range(1, 1000)))))->mayHoldGrants('alice', self::TYPES),
			'too many groups'
		);

		$bare = $this->createMock(ContainerInterface::class);
		$bare->method('get')->willReturn(new \stdClass());
		$this->assertTrue((new ShareGrantProbe($bare))->mayHoldGrants('alice', self::TYPES), 'no services');

		$throws = $this->createMock(ContainerInterface::class);
		$throws->method('get')->willThrowException(new RuntimeException('x'));
		$this->assertTrue((new ShareGrantProbe($throws))->mayHoldGrants('alice', self::TYPES), 'container throws');
	}//end testEveryDoubtMeansMaybe()

	/**
	 * When the probe says none, the resolver grants nothing without reading a share.
	 *
	 * @return void
	 */
	public function testResolverSkipsTheWalkWhenTheProbeSaysNone(): void {
		$manager = $this->createMock(IManager::class);
		$manager->expects($this->never())->method('getSharedWith');
		$manager->expects($this->never())->method('getSharesBy');

		$resolver = new ObjectGrantResolver(new NullLogger(), $this->container(false, [], true, $manager));
		$this->assertSame([], $resolver->grantedObjectUuids('alice'));
		$this->assertFalse($resolver->hasAnyGrant('alice'));
	}//end testResolverSkipsTheWalkWhenTheProbeSaysNone()

	/**
	 * When the probe says maybe, the resolver takes the full walk.
	 *
	 * @return void
	 */
	public function testResolverWalksWhenTheProbeSaysMaybe(): void {
		$manager = $this->createMock(IManager::class);
		$manager->expects($this->exactly(4))->method('getSharedWith')->willReturn([]);
		$manager->expects($this->exactly(4))->method('getSharesBy')->willReturn([]);

		$resolver = new ObjectGrantResolver(new NullLogger(), $this->container(['id' => 1], [], true, $manager));
		$this->assertSame([], $resolver->grantedObjectUuids('alice'));
	}//end testResolverWalksWhenTheProbeSaysMaybe()
}//end class
