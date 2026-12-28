<?php

/**
 * RemoteContentConsent: a reader's per-message allowance is kept and recorded.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Files\Service\InboundMessage
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Files\Service\InboundMessage;

use OCA\OpenRegister\Files\Service\InboundMessage\HeldReferences;
use OCA\OpenRegister\Files\Service\InboundMessage\RemoteContentConsent;
use OCA\OpenRegister\Kernel\Contracts\OperatorActionAuditInterface;
use OCP\IConfig;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * @covers \OCA\OpenRegister\Files\Service\InboundMessage\RemoteContentConsent
 */
class RemoteContentConsentTest extends TestCase {

	/**
	 * The stored preference value, as IConfig would keep it.
	 *
	 * @var string
	 */
	private string $stored = '[]';

	/**
	 * A config that keeps one user value in memory.
	 *
	 * @return IConfig
	 */
	private function config(): IConfig {
		$config = $this->createMock(IConfig::class);
		$config->method('getUserValue')->willReturnCallback(fn (): string => $this->stored);
		$config->method('setUserValue')->willReturnCallback(function (string $uid, string $app, string $key, string $value): void {
			$this->assertSame('pieter', $uid);
			$this->assertSame(RemoteContentConsent::PREFERENCE, $key);
			$this->stored = $value;
		});

		return $config;
	}//end config()

	/**
	 * Allowing one message records it, for that message only.
	 *
	 * @return void
	 */
	public function testAnAllowanceIsPerMessageAndRecorded(): void {
		$audit = $this->createMock(OperatorActionAuditInterface::class);
		$audit->expects($this->once())->method('record')->with(
			RemoteContentConsent::AUDIT_ACTION,
			['fileId' => 42, 'heldReferences' => 3]
		);
		$consent = new RemoteContentConsent($this->config(), $audit, $this->createMock(LoggerInterface::class));

		$this->assertFalse($consent->isAllowed(uid: 'pieter', fileId: 42));
		$consent->allow(uid: 'pieter', message: new HeldReferences(fileId: 42, held: 3));

		$this->assertTrue($consent->isAllowed(uid: 'pieter', fileId: 42));
		$this->assertFalse($consent->isAllowed(uid: 'pieter', fileId: 43));
	}//end testAnAllowanceIsPerMessageAndRecorded()

	/**
	 * A trail that cannot be written is logged; the reader's choice still holds.
	 *
	 * @return void
	 */
	public function testAFailedAuditIsLogged(): void {
		$audit = $this->createMock(OperatorActionAuditInterface::class);
		$audit->method('record')->willThrowException(new RuntimeException('down'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('error');
		$consent = new RemoteContentConsent($this->config(), $audit, $logger);

		$consent->allow(uid: 'pieter', message: new HeldReferences(fileId: 7, held: 1));

		$this->assertTrue($consent->isAllowed(uid: 'pieter', fileId: 7));
	}//end testAFailedAuditIsLogged()

	/**
	 * A damaged preference reads as nothing allowed.
	 *
	 * @return void
	 */
	public function testADamagedPreferenceAllowsNothing(): void {
		$this->stored = 'not json';
		$consent      = new RemoteContentConsent($this->config(), $this->createMock(OperatorActionAuditInterface::class), $this->createMock(LoggerInterface::class));

		$this->assertFalse($consent->isAllowed(uid: 'pieter', fileId: 1));
	}//end testADamagedPreferenceAllowsNothing()
}//end class
