<?php

/**
 * ObjectRetentionHandler wraps an app-config failure on the archival settings in a RuntimeException.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Settings;

use Exception;
use OCA\OpenRegister\Service\Settings\ObjectRetentionHandler;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[CoversClass(\OCA\OpenRegister\Service\Settings\ObjectRetentionHandler::class)]
final class ObjectRetentionHandlerArchivalFailureTest extends TestCase {

	/**
	 * A read failure is reported as a failed retrieval.
	 *
	 * @return void
	 */
	public function testAFailedReadIsWrapped(): void {
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willThrowException(new Exception('config locked'));

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('Failed to retrieve archival settings: config locked');
		(new ObjectRetentionHandler($appConfig))->getArchivalSettingsOnly();
	}//end testAFailedReadIsWrapped()

	/**
	 * A write failure is reported as a failed update.
	 *
	 * @return void
	 */
	public function testAFailedWriteIsWrapped(): void {
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->expects($this->once())->method('setValueString')->willThrowException(new Exception('read-only'));

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('Failed to update archival settings: read-only');
		(new ObjectRetentionHandler($appConfig))->updateArchivalSettingsOnly(['enabled' => true]);
	}//end testAFailedWriteIsWrapped()
}//end class
