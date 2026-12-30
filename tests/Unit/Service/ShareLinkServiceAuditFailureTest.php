<?php

/**
 * ShareLinkService: a share change the audit trail refuses is logged, not thrown.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\Rbac\GrantChangeAuditor;
use OCA\OpenRegister\Service\ShareLinkService;
use OCP\Share\IShare;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Container\NotFoundExceptionInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;

#[CoversClass(\OCA\OpenRegister\Service\ShareLinkService::class)]
#[UsesClass(\OCA\OpenRegister\Service\Sharing\ObjectShareLookup::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
class ShareLinkServiceAuditFailureTest extends TestCase {

	/**
	 * A container that serves only the given auditor.
	 *
	 * @param GrantChangeAuditor $auditor The auditor
	 *
	 * @return ContainerInterface
	 */
	private function container(GrantChangeAuditor $auditor): ContainerInterface {
		return new class($auditor) implements ContainerInterface {
			public function __construct(private GrantChangeAuditor $auditor) {
			}

			public function get(string $id): object {
				if ($id === 'OCA\\OpenRegister\\Service\\Rbac\\GrantChangeAuditor') {
					return $this->auditor;
				}

				throw new class extends RuntimeException implements NotFoundExceptionInterface {
				};
			}

			public function has(string $id): bool {
				return $id === 'OCA\\OpenRegister\\Service\\Rbac\\GrantChangeAuditor';
			}
		};
	}//end container()

	/**
	 * A share with fixed fields.
	 *
	 * @return IShare
	 */
	private function share(): IShare {
		$share = $this->createMock(IShare::class);
		$share->method('getId')->willReturn('42');
		$share->method('getShareType')->willReturn(IShare::TYPE_USER);
		$share->method('getSharedWith')->willReturn('bob');
		$share->method('getPermissions')->willReturn(1);
		return $share;
	}//end share()

	/**
	 * Invoke a private audit method.
	 *
	 * @param ShareLinkService $service The service
	 * @param string           $method  auditGrant or auditRevoke
	 * @param ObjectEntity     $entity  The object
	 * @param IShare           $share   The share
	 *
	 * @return void
	 */
	private function invoke(ShareLinkService $service, string $method, ObjectEntity $entity, IShare $share): void {
		(new \ReflectionMethod(ShareLinkService::class, $method))->invoke($service, $entity, $share);
	}//end invoke()

	/**
	 * A failing grant entry is logged with its reason and the call returns normally.
	 *
	 * @return void
	 */
	public function testFailedGrantAuditIsLogged(): void {
		$entity  = new ObjectEntity();
		$auditor = $this->createMock(GrantChangeAuditor::class);
		$auditor->expects($this->once())->method('recordGrant')
			->with(
				$this->identicalTo($entity),
				['id' => '42', 'type' => (string)IShare::TYPE_USER, 'sharedWith' => 'bob', 'permissions' => 1],
				'update'
			)
			->willThrowException(new RuntimeException('trail locked'));

		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('error')
			->with('ShareLinkService: a share change was not audited: trail locked', ['app' => 'openregister']);

		$this->invoke(new ShareLinkService($logger, $this->container($auditor)), 'auditGrant', $entity, $this->share());
	}//end testFailedGrantAuditIsLogged()

	/**
	 * A failing revoke entry is logged with its reason and the call returns normally.
	 *
	 * @return void
	 */
	public function testFailedRevokeAuditIsLogged(): void {
		$entity  = new ObjectEntity();
		$auditor = $this->createMock(GrantChangeAuditor::class);
		$auditor->expects($this->once())->method('recordRevoke')
			->with($this->identicalTo($entity), $this->isType('array'), 'update')
			->willThrowException(new \Error('broken'));

		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('error')
			->with('ShareLinkService: a share change was not audited: broken', ['app' => 'openregister']);

		$this->invoke(new ShareLinkService($logger, $this->container($auditor)), 'auditRevoke', $entity, $this->share());
	}//end testFailedRevokeAuditIsLogged()
}//end class
