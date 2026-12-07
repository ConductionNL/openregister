<?php

/**
 * Unit tests for FolderAccessDeniedAuditListener.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Listener
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/self-folder-access-control/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Listener;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use Exception;
use OCA\OpenRegister\Db\AuditTrail;
use OCA\OpenRegister\Db\AuditTrailMapperInterface;
use OCA\OpenRegister\Event\FolderAccessDeniedEvent;
use OCA\OpenRegister\Listener\FolderAccessDeniedAuditListener;
use OCA\OpenRegister\Service\File\FolderAccessDenial;
use OCA\OpenRegister\Service\File\FolderBindRun;
use OCP\EventDispatcher\Event;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * The Compliance side of a refused folder bind: one audit row, best-effort.
 */
final class FolderAccessDeniedAuditListenerTest extends TestCase {
	public function testARefusedBindIsStoredAsOneFolderAccessDeniedRow(): void {
		$mapper = $this->createMock(AuditTrailMapperInterface::class);
		$logger = $this->createMock(LoggerInterface::class);
		$stored = null;
		$mapper->expects($this->once())->method('insert')->willReturnCallback(
			static function (AuditTrail $entry) use (&$stored): AuditTrail {
				$stored = $entry;
				return $entry;
			}
		);
		$logger->expects($this->never())->method('warning');

		$denial = new FolderAccessDenial(new FolderBindRun('42', null, null), 'not found');
		(new FolderAccessDeniedAuditListener($mapper, $logger))->handle(new FolderAccessDeniedEvent($denial));

		$this->assertInstanceOf(AuditTrail::class, $stored);
		$this->assertSame('folder_access_denied', $stored->getAction());
		$this->assertSame(['system', 'system', '', 0], [$stored->getUser(), $stored->getUserName(), $stored->getSession(), $stored->getObject()]);
		$this->assertSame(['folder' => '42', 'reason' => 'not found'], $stored->getChanged());
	}

	public function testAFailedInsertIsAWarningAndNotAnError(): void {
		$mapper = $this->createMock(AuditTrailMapperInterface::class);
		$logger = $this->createMock(LoggerInterface::class);
		$mapper->method('insert')->willThrowException(new Exception('db down'));
		$logger->expects($this->once())->method('warning')->with(
			$this->stringContains('Failed to write folder_access_denied audit entry: db down'),
			$this->callback(static fn (array $context): bool => $context['folder'] === '7' && $context['actor'] === 'system' && $context['reason'] === 'r')
		);

		$denial = new FolderAccessDenial(new FolderBindRun('7', null, null), 'r');
		(new FolderAccessDeniedAuditListener($mapper, $logger))->handle(new FolderAccessDeniedEvent($denial));
	}

	public function testAnotherEventIsIgnored(): void {
		$mapper = $this->createMock(AuditTrailMapperInterface::class);
		$mapper->expects($this->never())->method('insert');

		(new FolderAccessDeniedAuditListener($mapper, $this->createMock(LoggerInterface::class)))->handle(new Event());
	}
}//end class
