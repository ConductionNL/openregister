<?php

/**
 * FederatedShareReach: whether one object lies within a federated share.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec exclude Unit test of the federated share reach check.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use OCA\OpenRegister\Controller\Support\FederatedShareReach;
use OCA\OpenRegister\Controller\Support\FederationControllerServices;
use OCA\OpenRegister\Controller\Support\FederationShareLimits;
use OCA\OpenRegister\Controller\Support\FederationSharePrincipals;
use OCA\OpenRegister\Controller\Support\FederationShareStore;
use OCA\OpenRegister\Controller\Support\FederationShares;
use OCA\OpenRegister\Db\FederatedShare;
use OCA\OpenRegister\Db\FederatedShareMapperInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Core\SharedObjectPropertiesInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Service\Federation\RemoteRecipientGate;
use OCA\OpenRegister\Service\FederationShareServiceInterface;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\Security\Bruteforce\IThrottler;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Tests for FederatedShareReach.
 */
class FederatedShareReachTest extends TestCase {

	/**
	 * The object service.
	 *
	 * @var ObjectOperationsInterface&MockObject
	 */
	private ObjectOperationsInterface&MockObject $objects;

	/**
	 * The unit under test.
	 *
	 * @var FederatedShareReach
	 */
	private FederatedShareReach $reach;

	/**
	 * Wire the reach check; the recipient gate refuses nothing.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->objects = $this->createMock(ObjectOperationsInterface::class);
		$this->reach   = new FederatedShareReach(
			new FederationControllerServices(
				shares: new FederationShares(
					store: new FederationShareStore(
						shareMapper: $this->createMock(FederatedShareMapperInterface::class),
						shareService: $this->createMock(FederationShareServiceInterface::class)
					),
					objectService: $this->objects
				),
				limits: new FederationShareLimits(
					throttler: $this->createMock(IThrottler::class),
					principals: new FederationSharePrincipals(
						creatorProperties: $this->createMock(SharedObjectPropertiesInterface::class),
						remoteRecipients: $this->createMock(RemoteRecipientGate::class)
					)
				)
			)
		);
	}

	/**
	 * A share of org-1 on register r, schema s, with this scope.
	 *
	 * @param string      $scope       The scope.
	 * @param string|null $objectUri   The granted object URI.
	 * @param array|null  $queryFilter The query filter.
	 *
	 * @return FederatedShare
	 */
	private function share(string $scope, ?string $objectUri=null, ?array $queryFilter=null): FederatedShare {
		$share = new FederatedShare();
		$share->setOrganisation('org-1');
		$share->setRegister('r');
		$share->setSchema('s');
		$share->setScope($scope);
		$share->setObjectUri($objectUri);
		$share->setQueryFilter($queryFilter);
		return $share;
	}

	/**
	 * A public object of org-1.
	 *
	 * @param string $uuid The uuid.
	 * @param string $slug The slug.
	 *
	 * @return ObjectEntity
	 */
	private function object(string $uuid, string $slug=''): ObjectEntity {
		$object = new ObjectEntity();
		$object->setUuid($uuid);
		$object->setSlug($slug);
		$object->setOrganisation('org-1');
		$object->setObject(['title' => 'x']);
		return $object;
	}

	/**
	 * An object share reaches only the granted uuid, found without RBAC in the share's register and schema.
	 *
	 * @return void
	 */
	public function testAnObjectShareReachesOnlyItsObject(): void {
		$object = $this->object('u-1');
		$this->objects->expects($this->once())->method('find')->willReturnCallback(
			function (int|string $id, ?ObjectFindOptions $options, bool $rbac, bool $tenancy) use ($object): ObjectEntity {
				$this->assertSame(['u-1', 'r', 's', false, false], [$id, $options->register, $options->schema, $rbac, $tenancy]);
				return $object;
			}
		);
		$share = $this->share('object', 'https://remote/api/objects/u-1/');
		$this->assertNull($this->reach->reachableEntity($share, 'u-2'));
		$this->assertSame($object, $this->reach->reachableEntity($share, 'u-1'));
	}

	/**
	 * An object share without a granted URI reaches nothing.
	 *
	 * @return void
	 */
	public function testAnObjectShareWithoutAUriReachesNothing(): void {
		$this->objects->expects($this->never())->method('find');
		$this->assertNull($this->reach->reachableEntity($this->share('object', ''), 'u-1'));
		$this->assertNull($this->reach->reachableEntity($this->share('object', ''), ''));
	}

	/**
	 * A missing object, or one of another organisation, is not reachable.
	 *
	 * @return void
	 */
	public function testMissingOrForeignObjectsAreNotReachable(): void {
		$foreign = $this->object('u-2');
		$foreign->setOrganisation('org-2');
		$this->objects->method('find')->willReturnOnConsecutiveCalls(
			$this->throwException(new DoesNotExistException('gone')),
			$foreign
		);
		$share = $this->share('schema');
		$this->assertNull($this->reach->reachableEntity($share, 'u-1'));
		$this->assertNull($this->reach->reachableEntity($share, 'u-2'));
	}

	/**
	 * A reachable object is returned rendered.
	 *
	 * @return void
	 */
	public function testReachableObjectIsRendered(): void {
		$this->objects->method('find')->willReturn($this->object('u-1'));
		$this->assertSame('x', $this->reach->reachableObject($this->share('schema'), 'u-1')['title']);
	}

	/**
	 * A query share reaches an object only when its own _ids list allows it and the query finds it.
	 *
	 * @return void
	 */
	public function testAQueryShareRunsItsQuery(): void {
		$object = $this->object('u-1', 'slug-1');
		$this->objects->method('find')->willReturn($object);
		$this->objects->expects($this->once())->method('setRegister')->with('r');
		$this->objects->expects($this->once())->method('setSchema')->with('s');
		$configs = [];
		$this->objects->method('findAll')->willReturnCallback(
			static function (array $config, bool $rbac, bool $tenancy) use (&$configs, $object): array {
				$configs[] = [$config, $rbac, $tenancy];
				return [$object];
			}
		);
		$share = $this->share('query', null, ['status' => 'open', '_ids' => ['slug-1'], 'register' => 'x', 'schema' => 'y']);
		$this->assertSame($object, $this->reach->reachableEntity($share, 'u-1'));
		$this->assertSame(
			[[['filters' => ['status' => 'open', '_ids' => ['slug-1']], 'ids' => ['u-1'], 'limit' => 10], false, false]],
			$configs
		);
	}

	/**
	 * A query share whose _ids list leaves the object out, or whose query misses it, does not reach it.
	 *
	 * @return void
	 */
	public function testAQueryShareThatMissesTheObject(): void {
		$this->objects->method('find')->willReturn($this->object('u-1'));
		$this->objects->method('findAll')->willReturnOnConsecutiveCalls([$this->object('u-9')], []);
		$this->assertNull($this->reach->reachableEntity($this->share('query', null, ['_ids' => ['other']]), 'u-1'));
		$this->assertNull($this->reach->reachableEntity($this->share('query', null, ['_ids' => 'u-1']), 'u-1'));
		$this->assertNull($this->reach->reachableEntity($this->share('query', null, ['status' => 'open']), 'u-1'));
		$this->assertNull($this->reach->reachableEntity($this->share('query', null, []), 'u-1'));
	}

	/**
	 * The scope config narrows an object share to its uuid and has no filters otherwise.
	 *
	 * @return void
	 */
	public function testScopeConfig(): void {
		$this->assertSame(['filters' => ['uuid' => 'u-1']], $this->reach->scopeConfig($this->share('object', 'https://remote/objects/u-1')));
		$this->assertSame(['filters' => []], $this->reach->scopeConfig($this->share('schema')));
		$this->assertSame(['filters' => []], $this->reach->scopeConfig($this->share('query')));
	}
}
