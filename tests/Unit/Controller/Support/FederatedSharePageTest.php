<?php

/**
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Controller\Support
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
 * @spec openspec/specs/federation-scope-enforcement/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use OCA\OpenRegister\Controller\Support\FederatedSharePage;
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
 * One page of a share's objects: its serve context, its scope, the paging and the search.
 */
class FederatedSharePageTest extends TestCase {

	private ObjectOperationsInterface&MockObject $objects;

	private FederatedSharePage $page;

	protected function setUp(): void {
		$this->objects = $this->createMock(ObjectOperationsInterface::class);
		$this->page    = new FederatedSharePage(
			services: new FederationControllerServices(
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

	private function share(string $scope, ?array $queryFilter=null): FederatedShare {
		$share = new FederatedShare();
		$share->setOrganisation('org-1');
		$share->setRegister('r');
		$share->setSchema('s');
		$share->setScope($scope);
		$share->setQueryFilter($queryFilter);
		return $share;
	}

	public function testAPageIsReadInTheSharesContextWithoutRbacOrTenancy(): void {
		$this->objects->expects($this->once())->method('setRegister')->with('r');
		$this->objects->expects($this->once())->method('setSchema')->with('s');
		$this->objects->expects($this->once())->method('findAll')
			->with(['filters' => ['status' => 'open'], 'limit' => 20, 'offset' => 40, 'search' => 'tax'], false, false)
			->willReturn(['a', 'b']);

		$found = $this->page->served(share: $this->share(scope: 'query', queryFilter: ['status' => 'open']), page: ['limit' => 20, 'offset' => 40, 'search' => 'tax']);
		$this->assertSame(['a', 'b'], $found);
	}

	public function testAnEmptyOrMissingSearchSearchesNothing(): void {
		$configs = [];
		$this->objects->method('findAll')->willReturnCallback(
			function (array $config) use (&$configs): array {
				$configs[] = $config;
				return [];
			}
		);

		$this->page->served(share: $this->share(scope: 'schema'), page: ['limit' => 50, 'offset' => 0, 'search' => null]);
		$this->page->served(share: $this->share(scope: 'schema'), page: ['limit' => 50, 'offset' => 0, 'search' => '']);
		$this->page->served(share: $this->share(scope: 'schema'), page: ['limit' => 50, 'offset' => 0, 'search' => 7]);

		$this->assertArrayNotHasKey('search', $configs[0]);
		$this->assertArrayNotHasKey('search', $configs[1]);
		$this->assertSame('7', $configs[2]['search']);
		$this->assertSame([50, 0], [$configs[0]['limit'], $configs[0]['offset']]);
	}
}
