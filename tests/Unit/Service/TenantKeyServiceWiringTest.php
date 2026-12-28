<?php

/**
 * TenantKeyService is built by the container itself, with no factory in Configuration.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec exclude Container wiring of a Compliance service, no functional requirement of its own.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

use OCA\OpenRegister\Service\Configuration\ConfigurationServiceFactories;
use OCA\OpenRegister\Service\TenantKeyService;
use OCP\IDBConnection;
use OCP\Security\ICrypto;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionClass;
use ReflectionNamedType;

/**
 * The container autowires TenantKeyService, so Configuration does not name it.
 */
final class TenantKeyServiceWiringTest extends TestCase {

	/**
	 * Every constructor parameter is a Nextcloud or PSR service the container can resolve by type.
	 *
	 * @return void
	 */
	public function testTheConstructorAsksOnlyForPlatformServices(): void {
		$params = (new ReflectionClass(objectOrClass: TenantKeyService::class))->getConstructor()->getParameters();
		$types  = [];
		foreach ($params as $param) {
			$type = $param->getType();
			$this->assertInstanceOf(expected: ReflectionNamedType::class, actual: $type);
			$types[] = $type->getName();
		}

		$this->assertSame(expected: [IDBConnection::class, ICrypto::class, LoggerInterface::class], actual: $types);
	}//end testTheConstructorAsksOnlyForPlatformServices()

	/**
	 * The Configuration factories no longer build or name the Compliance service.
	 *
	 * @return void
	 */
	public function testConfigurationNoLongerNamesTheService(): void {
		$file   = (string) (new ReflectionClass(objectOrClass: ConfigurationServiceFactories::class))->getFileName();
		$source = (string) file_get_contents(filename: $file);

		$this->assertStringNotContainsString(needle: 'TenantKeyService', haystack: $source);
	}//end testConfigurationNoLongerNamesTheService()
}//end class
