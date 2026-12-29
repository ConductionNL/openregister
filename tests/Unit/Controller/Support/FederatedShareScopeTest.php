<?php

/**
 * FederatedShareScope: the findAll scope and serve context of a federated share.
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
 * @spec exclude Unit test of the federated share scope config.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use OCA\OpenRegister\Controller\Support\FederatedShareScope;
use OCA\OpenRegister\Controller\Support\FederationControllerServices;
use OCA\OpenRegister\Controller\Support\FederationShareLimits;
use OCA\OpenRegister\Controller\Support\FederationSharePrincipals;
use OCA\OpenRegister\Controller\Support\FederationShareStore;
use OCA\OpenRegister\Controller\Support\FederationShares;
use OCA\OpenRegister\Db\FederatedShare;
use OCA\OpenRegister\Db\FederatedShareMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\SharedObjectPropertiesInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\Federation\RemoteRecipientGate;
use OCA\OpenRegister\Service\FederationShareServiceInterface;
use OCP\Security\Bruteforce\IThrottler;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Tests for FederatedShareScope.
 */
class FederatedShareScopeTest extends TestCase {

	/**
	 * The object service.
	 *
	 * @var ObjectOperationsInterface&MockObject
	 */
	private ObjectOperationsInterface&MockObject $objects;

	/**
	 * The unit under test.
	 *
	 * @var FederatedShareScope
	 */
	private FederatedShareScope $scope;

	/**
	 * Wire the scope over a mocked object service.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->objects = $this->createMock(ObjectOperationsInterface::class);
		$this->scope   = new FederatedShareScope(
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
	 * The scope config narrows an object share to its uuid and has no filters otherwise.
	 *
	 * @return void
	 */
	public function testScopeConfig(): void {
		$this->assertSame(['filters' => ['uuid' => 'u-1']], $this->scope->scopeConfig($this->share('object', 'https://remote/objects/u-1')));
		$this->assertSame(['filters' => []], $this->scope->scopeConfig($this->share('object')));
		$this->assertSame(['filters' => []], $this->scope->scopeConfig($this->share('schema')));
		$this->assertSame(['filters' => []], $this->scope->scopeConfig($this->share('query')));
	}

	/**
	 * A query share adds its query filter, without the register and schema its context already sets.
	 *
	 * @return void
	 */
	public function testAQueryShareAddsItsFilterWithoutRegisterAndSchema(): void {
		$share = $this->share('query', null, ['status' => 'open', 'register' => 'other', 'schema' => 'other']);

		$this->assertSame(['filters' => ['status' => 'open']], $this->scope->scopeConfig($share));
	}

	/**
	 * The serve context sets the share's register and schema.
	 *
	 * @return void
	 */
	public function testServeContextSetsRegisterAndSchema(): void {
		$this->objects->expects($this->once())->method('setRegister')->with('r');
		$this->objects->expects($this->once())->method('setSchema')->with('s');
		$this->scope->setServeContext($this->share('schema'));
	}

	/**
	 * A share that leaves its schema empty sets only the register.
	 *
	 * @return void
	 */
	public function testServeContextSkipsAnEmptySchema(): void {
		$share = $this->share('schema');
		$share->setSchema('');
		$this->objects->expects($this->once())->method('setRegister')->with('r');
		$this->objects->expects($this->never())->method('setSchema');
		$this->scope->setServeContext($share);
	}

	/**
	 * The uuid is the last segment of an object URI, trailing slash or not, or the value itself.
	 *
	 * @return void
	 */
	public function testUuidFromUri(): void {
		$this->assertSame('u-9', FederatedShareScope::uuidFromUri(uri: 'https://remote/objects/u-9/'));
		$this->assertSame('u-9', FederatedShareScope::uuidFromUri(uri: 'u-9'));
	}
}
