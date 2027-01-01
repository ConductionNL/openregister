<?php

/**
 * ContentReportService: an app config that throws falls back to the defaults.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Audit
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/enhanced-audit-trail/spec.md
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Audit;

use OCA\OpenRegister\Db\ContentReportMapperInterface;
use OCA\OpenRegister\Service\Audit\ContentReportService;
use OCP\IAppConfig;
use OCP\IGroupManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

#[CoversClass(\OCA\OpenRegister\Service\Audit\ContentReportService::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
class ContentReportServiceConfigFallbackTest extends TestCase {

	/**
	 * With the app config unavailable the reviewer group and retention are the defaults.
	 *
	 * @return void
	 */
	public function testAThrowingConfigGivesTheDefaults(): void {
		$config = $this->createMock(IAppConfig::class);
		$config->expects($this->once())->method('getValueString')->willThrowException(new RuntimeException('config down'));
		$config->expects($this->once())->method('getValueInt')->willThrowException(new RuntimeException('config down'));

		$service = new ContentReportService(
			$this->createMock(ContentReportMapperInterface::class),
			$config,
			$this->createMock(IGroupManager::class),
			$this->createMock(LoggerInterface::class)
		);

		$this->assertSame(ContentReportService::DEFAULT_REVIEWER_GROUP, $service->reviewerGroup());
		$this->assertSame(ContentReportService::DEFAULT_RETENTION_DAYS, $service->retentionDays());
	}//end testAThrowingConfigGivesTheDefaults()
}//end class
