<?php

/**
 * FederatedShareVisibility: which objects a federated share serves, and how.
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
 * @spec exclude Unit test of the federated share visibility filter.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use OCA\OpenRegister\Controller\Support\FederatedShareVisibility;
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
use OCA\OpenRegister\Service\Federation\RecipientAct;
use OCA\OpenRegister\Service\Federation\RemoteRecipientGate;
use OCA\OpenRegister\Service\FederationShareServiceInterface;
use OCP\Security\Bruteforce\IThrottler;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Tests for FederatedShareVisibility.
 */
class FederatedShareVisibilityTest extends TestCase {

	/**
	 * The remote recipient gate.
	 *
	 * @var RemoteRecipientGate&MockObject
	 */
	private RemoteRecipientGate&MockObject $gate;

	/**
	 * The creator property filter.
	 *
	 * @var SharedObjectPropertiesInterface&MockObject
	 */
	private SharedObjectPropertiesInterface&MockObject $creatorProperties;

	/**
	 * The unit under test.
	 *
	 * @var FederatedShareVisibility
	 */
	private FederatedShareVisibility $visibility;

	/**
	 * Wire the filter; the gate refuses nothing unless a test says so.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->gate              = $this->createMock(RemoteRecipientGate::class);
		$this->creatorProperties = $this->createMock(SharedObjectPropertiesInterface::class);
		$this->visibility        = new FederatedShareVisibility(
			new FederationControllerServices(
				shares: new FederationShares(
					store: new FederationShareStore(
						shareMapper: $this->createMock(FederatedShareMapperInterface::class),
						shareService: $this->createMock(FederationShareServiceInterface::class)
					),
					objectService: $this->createMock(ObjectOperationsInterface::class)
				),
				limits: new FederationShareLimits(
					throttler: $this->createMock(IThrottler::class),
					principals: new FederationSharePrincipals(
						creatorProperties: $this->creatorProperties,
						remoteRecipients: $this->gate
					)
				)
			)
		);
	}

	/**
	 * A share of org-1 with this scope.
	 *
	 * @param string $scope The share scope.
	 *
	 * @return FederatedShare
	 */
	private function share(string $scope='schema'): FederatedShare {
		$share = new FederatedShare();
		$share->setOrganisation('org-1');
		$share->setScope($scope);
		return $share;
	}

	/**
	 * An object of this organisation with this data.
	 *
	 * @param string $uuid         The uuid.
	 * @param string $organisation The owning organisation.
	 * @param array  $data         The object data.
	 *
	 * @return ObjectEntity
	 */
	private function object(string $uuid, string $organisation, array $data=[]): ObjectEntity {
		$object = new ObjectEntity();
		$object->setUuid($uuid);
		$object->setOrganisation($organisation);
		$object->setObject($data);
		return $object;
	}

	/**
	 * Uuids of the rendered objects.
	 *
	 * @param array $rendered The rendered objects.
	 *
	 * @return array
	 */
	private static function uuids(array $rendered): array {
		return array_map(static fn (array $row): ?string => ($row['@self']['id'] ?? $row['id'] ?? null), $rendered);
	}

	/**
	 * Only the share's own organisation's public objects are served; non-objects are skipped.
	 *
	 * @return void
	 */
	public function testOnlyOwnPublicObjectsAreServed(): void {
		$objects = [
			$this->object('a', 'org-1', ['title' => 'open']),
			$this->object('b', 'org-2', ['title' => 'other org']),
			$this->object('c', 'org-1', ['vertrouwelijkheidaanduiding' => ' Geheim ']),
			$this->object('d', 'org-1', ['confidentiality' => 'PUBLIC']),
			$this->object('e', 'org-1', ['confidentialityLevel' => 'openbaar']),
			['not' => 'an entity'],
		];
		$this->assertSame(['a', 'd', 'e'], self::uuids($this->visibility->visible($objects, $this->share())));
	}

	/**
	 * The first non-empty confidentiality key decides.
	 *
	 * @return void
	 */
	public function testTheFirstConfidentialityKeyDecides(): void {
		$objects = [
			$this->object('a', 'org-1', ['confidentiality' => 'open', 'vertrouwelijkheidaanduiding' => 'geheim']),
			$this->object('b', 'org-1', ['confidentiality' => '  ', 'confidentialityLevel' => 'intern']),
		];
		$this->assertSame(['a'], self::uuids($this->visibility->visible($objects, $this->share())));
	}

	/**
	 * An object-scoped share serves its objects whatever their confidentiality, through the creator filter.
	 *
	 * @return void
	 */
	public function testAnObjectShareServesConfidentialObjects(): void {
		$share  = $this->share('object');
		$secret = $this->object('c', 'org-1', ['vertrouwelijkheidaanduiding' => 'geheim', 'internal' => 'x']);
		$this->creatorProperties->expects($this->once())->method('readable')
			->with($share, $secret, $this->isType('array'))
			->willReturnCallback(static function ($share, $object, array $rendered): array {
				unset($rendered['internal']);
				return $rendered;
			});
		$visible = $this->visibility->visible([$secret], $share);
		$this->assertSame(['c'], self::uuids($visible));
		$this->assertArrayNotHasKey('internal', $visible[0]);
	}

	/**
	 * An object the recipient gate refuses for read is not served.
	 *
	 * @return void
	 */
	public function testTheRecipientGateIsAsked(): void {
		$share = $this->share();
		$a     = $this->object('a', 'org-1');
		$b     = $this->object('b', 'org-1');
		$this->gate->method('refuses')->willReturnCallback(
			static fn (FederatedShare $s, RecipientAct $act): bool => $act->verb === 'read' && $act->object->getUuid() === 'b'
		);
		$this->assertSame(['a'], self::uuids($this->visibility->visible([$a, $b], $share)));
	}

	/**
	 * A schema-scoped share renders without the creator filter.
	 *
	 * @return void
	 */
	public function testASchemaShareSkipsTheCreatorFilter(): void {
		$this->creatorProperties->expects($this->never())->method('readable');
		$rendered = $this->visibility->rendered($this->share(), $this->object('a', 'org-1', ['title' => 'x']));
		$this->assertSame('x', $rendered['title']);
	}

	/**
	 * A share that names its fields serves only those and the object's identity (REQ-FSE-006).
	 *
	 * @return void
	 */
	public function testAShareThatNamesItsFieldsServesOnlyThose(): void {
		$share = $this->share();
		$share->setFields(['title']);

		$rendered = $this->visibility->rendered($share, $this->object('a', 'org-1', ['title' => 'x', 'internalNote' => 'y']));

		$this->assertSame('x', $rendered['title']);
		$this->assertArrayNotHasKey('internalNote', $rendered);
		$this->assertSame('a', $rendered['@self']['id']);
	}
}
