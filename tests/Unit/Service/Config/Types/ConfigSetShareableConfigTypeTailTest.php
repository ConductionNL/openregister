<?php

/**
 * Tail tests for ConfigSetShareableConfigType: a configuration id that names no set.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

namespace OCA\OpenRegister\Tests\Unit\Service\Config\Types;

use OCA\OpenRegister\Db\ConfigurationMapper;
use OCA\OpenRegister\Service\Config\BundleCrossingGuard;
use OCA\OpenRegister\Service\Config\BundleManageGuard;
use OCA\OpenRegister\Service\Config\ConfigurationRecords;
use OCA\OpenRegister\Service\Config\Types\ConfigSetShareableConfigType;
use OCA\OpenRegister\Service\ConfigurationService;
use OCP\AppFramework\Db\DoesNotExistException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use UnexpectedValueException;

/**
 * A numeric id the mapper cannot find is refused as an unknown set.
 */
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[CoversClass(ConfigSetShareableConfigType::class)]
#[UsesClass(ConfigurationRecords::class)]
final class ConfigSetShareableConfigTypeTailTest extends TestCase {

	/**
	 * The mapper's failure becomes "No configuration set" and nothing is exported.
	 *
	 * @return void
	 */
	public function testAnUnknownNumericIdIsRefused(): void {
		$mapper = $this->createMock(ConfigurationMapper::class);
		$mapper->expects($this->once())->method('find')->with(42)->willThrowException(new DoesNotExistException('gone'));
		$configService = $this->createMock(ConfigurationService::class);
		$configService->expects($this->never())->method('exportConfig');
		$type = new ConfigSetShareableConfigType(
			new ConfigurationRecords($mapper, $configService),
			$this->createMock(BundleCrossingGuard::class),
			$this->createMock(BundleManageGuard::class)
		);

		$this->expectException(UnexpectedValueException::class);
		$this->expectExceptionMessage('No configuration set "42".');
		$type->serialise(['configuration' => ' 42 ']);
	}//end testAnUnknownNumericIdIsRefused()
}//end class
