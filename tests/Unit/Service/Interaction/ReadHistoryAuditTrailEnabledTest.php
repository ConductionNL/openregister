<?php

/**
 * Direct tests for ReadHistoryService::isAuditTrailEnabled(): only an explicit false switches the audit trail off,
 * and settings that cannot be read leave it on.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Interaction;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\AuditTrailMapperInterface;
use OCA\OpenRegister\Service\Interaction\ReadHistoryService;
use OCA\OpenRegister\Kernel\Contracts\AppSettingsInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;

#[CoversClass(\OCA\OpenRegister\Service\Interaction\ReadHistoryService::class)]
final class ReadHistoryAuditTrailEnabledTest extends TestCase {

	/**
	 * The service over a settings stub.
	 *
	 * @param AppSettingsInterface $settings The settings.
	 *
	 * @return ReadHistoryService
	 */
	private function service(AppSettingsInterface $settings): ReadHistoryService {
		return new ReadHistoryService(
			$this->createStub(AuditTrailMapperInterface::class),
			$settings,
			$this->createStub(ContainerInterface::class),
			$this->createStub(LoggerInterface::class)
		);
	}

	/**
	 * Only a literal false switches the trail off.
	 *
	 * @param array $retention The retention settings.
	 * @param bool  $enabled   Whether the trail is on.
	 *
	 * @return void
	 */
	#[DataProvider('retentions')]
	public function testOnlyALiteralFalseSwitchesTheTrailOff(array $retention, bool $enabled): void {
		$settings = $this->createStub(AppSettingsInterface::class);
		$settings->method('getRetentionSettingsOnly')->willReturn($retention);

		$this->assertSame($enabled, $this->service($settings)->isAuditTrailEnabled());
	}

	/**
	 * @return array<string, array{0: array, 1: bool}>
	 */
	public static function retentions(): array {
		return [
			'false'      => [['auditTrailsEnabled' => false], false],
			'true'       => [['auditTrailsEnabled' => true], true],
			'absent'     => [['objectArchiveRetention' => 1], true],
			'empty'      => [[], true],
			'null'       => [['auditTrailsEnabled' => null], true],
			'zero'       => [['auditTrailsEnabled' => 0], true],
			'string'     => [['auditTrailsEnabled' => 'false'], true],
		];
	}

	/**
	 * Settings that throw leave the trail on.
	 *
	 * @return void
	 */
	public function testUnreadableSettingsLeaveTheTrailOn(): void {
		$settings = $this->createStub(AppSettingsInterface::class);
		$settings->method('getRetentionSettingsOnly')->willThrowException(new RuntimeException('no config'));

		$this->assertTrue($this->service($settings)->isAuditTrailEnabled());
	}
}//end class
