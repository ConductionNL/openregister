<?php

/**
 * MachineCredentialAudit: a machine credential change is written to the audit trail
 * as the signed-in administrator, and a failing write never undoes the change.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Controller\Support\MachineCredentialAudit;
use OCA\OpenRegister\Controller\Support\MachineCredentialPlatformServices;
use OCA\OpenRegister\Kernel\Contracts\Core\AuditEntry;
use OCA\OpenRegister\Kernel\Contracts\Core\AuditEntryWriterInterface;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserManager;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * @spec openspec/specs/auth-system/spec.md#requirement-an-administrator-provisions-lists-and-revokes-machine-credentials-with-a-named-owner-req-sat-007
 */
class MachineCredentialAuditTest extends TestCase {

	/**
	 * The audit writer, mocked.
	 *
	 * @var AuditEntryWriterInterface&MockObject
	 */
	private AuditEntryWriterInterface&MockObject $trail;

	/**
	 * The logger, mocked.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	protected function setUp(): void {
		$this->trail = $this->createMock(AuditEntryWriterInterface::class);
		$this->logger = $this->createMock(LoggerInterface::class);
	}

	private function audit(?IUser $user): MachineCredentialAudit {
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);
		return new MachineCredentialAudit(
			userSession: $session,
			platform: new MachineCredentialPlatformServices(
				groups: $this->createMock(IGroupManager::class),
				users: $this->createMock(IUserManager::class),
				trail: $this->trail,
				logger: $this->logger
			)
		);
	}

	private function admin(): IUser {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('admin');
		$user->method('getDisplayName')->willReturn('Ada Admin');
		return $user;
	}

	public function testRecordsOneEntryWithTheActionTheChangeAndTheSignedInActor(): void {
		$written = [];
		$this->trail->expects($this->once())->method('writeAuditEntries')
			->willReturnCallback(static function (array $entries) use (&$written): void {
				$written = $entries;
			});
		$this->logger->expects($this->never())->method('error');

		$this->audit(user: $this->admin())->record('machine_credential.revoked', ['client' => 'zgw-sync']);

		$this->assertCount(1, $written);
		$entry = $written[0];
		$this->assertInstanceOf(AuditEntry::class, $entry);
		$this->assertSame('machine_credential.revoked', $entry->change->action);
		$this->assertSame(['client' => 'zgw-sync'], $entry->change->changed);
		$this->assertSame('admin', $entry->actor->user);
		$this->assertSame('Ada Admin', $entry->actor->userName);
		$this->assertMatchesRegularExpression('/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/', $entry->uuid);
	}

	public function testWithoutASessionTheActorIsEmpty(): void {
		$written = [];
		$this->trail->method('writeAuditEntries')->willReturnCallback(static function (array $entries) use (&$written): void {
			$written = $entries;
		});

		$this->audit(user: null)->record('machine_credential.created', []);

		$this->assertSame('', $written[0]->actor->user);
		$this->assertSame('', $written[0]->actor->userName);
	}

	public function testAFailingWriteIsLoggedAndDoesNotThrow(): void {
		$this->trail->method('writeAuditEntries')->willThrowException(new RuntimeException('trail down'));
		$this->logger->expects($this->once())->method('error')->with(
			$this->stringContains('the change itself was made'),
			$this->callback(static fn (array $context): bool => $context['exception'] === 'trail down')
		);

		$this->audit(user: $this->admin())->record('machine_credential.created', ['client' => 'x']);
	}
}
