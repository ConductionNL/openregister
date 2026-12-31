<?php

/**
 * Object grant ceiling check test
 *
 * @category Test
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
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Controller\Support\ObjectGrantCeilingCheck;
use OCA\OpenRegister\Controller\Support\ObjectSharingControllerServices;
use OCA\OpenRegister\Controller\Support\ObjectSharingGranter;
use OCA\OpenRegister\Controller\Support\ObjectSharingReads;
use OCA\OpenRegister\Controller\Support\ObjectSharingStores;
use OCA\OpenRegister\Controller\Support\ObjectSharingTargets;
use OCA\OpenRegister\Controller\Support\ObjectSharingWrites;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\SchemaCatalogInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\Authorization\GrantCeiling;
use OCA\OpenRegister\Service\Rbac\ObjectSharingServiceInterface;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Psr\Log\LoggerInterface;

final class ObjectGrantCeilingCheckTest extends TestCase {
	public function testWithoutACeilingTheGrantGoesOnToItsOwnerCheck(): void {
		$check = new ObjectGrantCeilingCheck(services: $this->services(ceiling: null));

		$this->assertNull($check->refusal(object: new ObjectEntity(), permissions: 15));
	}//end testWithoutACeilingTheGrantGoesOnToItsOwnerCheck()

	public function testNobodySignedInIsRefusedWithTheExcessRights(): void {
		$check = new ObjectGrantCeilingCheck(services: $this->services(ceiling: $this->createMock(GrantCeiling::class)));

		$response = $check->refusal(object: new ObjectEntity(), permissions: 1);

		$this->assertSame(403, $response?->getStatus());
		$this->assertSame('grant-exceeds-granter', $response->getData()['error']);
		$this->assertSame('read', $response->getData()['excess'][0]['action']);
	}//end testNobodySignedInIsRefusedWithTheExcessRights()

	public function testAGrantThatCannotBeJudgedIsRefusedAndLogged(): void {
		$ceiling = $this->createMock(GrantCeiling::class);
		$ceiling->method('assertWithin')->willThrowException(new RuntimeException('schema unreadable'));
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($this->createMock(IUser::class));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning');
		$check = new ObjectGrantCeilingCheck(services: $this->services(ceiling: $ceiling, logger: $logger, session: $session));

		$response = $check->refusal(object: new ObjectEntity(), permissions: 1);

		$this->assertSame(403, $response?->getStatus());
		$this->assertSame(['error' => 'The grant could not be checked against your own rights'], $response->getData());
	}//end testAGrantThatCannotBeJudgedIsRefusedAndLogged()

	private function services(?GrantCeiling $ceiling, ?LoggerInterface $logger = null, ?IUserSession $session = null): ObjectSharingControllerServices {
		return new ObjectSharingControllerServices(
			reads: new ObjectSharingReads(
				targets: new ObjectSharingTargets(
					objectService: $this->createMock(ObjectOperationsInterface::class),
					catalog: $this->createMock(SchemaCatalogInterface::class)
				),
				logger: ($logger ?? $this->createMock(LoggerInterface::class))
			),
			writes: new ObjectSharingWrites(
				stores: new ObjectSharingStores(
					sharing: $this->createMock(ObjectSharingServiceInterface::class)
				),
				granter: new ObjectSharingGranter(
					ceiling: $ceiling,
					userSession: $session
				)
			)
		);
	}//end services()
}//end class
