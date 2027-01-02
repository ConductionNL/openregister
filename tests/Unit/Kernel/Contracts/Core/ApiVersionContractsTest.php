<?php

/**
 * Tests that the API version contracts live in the Core kernel contracts and keep their former names.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Kernel\Contracts\Core;

use OCA\OpenRegister\Kernel\Contracts\Core\ApiVersionInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ApiVersionNegotiationInterface;
use OCA\OpenRegister\Service\ApiVersion\ApiVersion;
use OCA\OpenRegister\Service\ApiVersion\ApiVersionNegotiation;
use PHPUnit\Framework\TestCase;

/**
 * The middleware names these two contracts; the Core classes implement them under both names.
 *
 * @coversNothing
 */
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
final class ApiVersionContractsTest extends TestCase {

	/**
	 * The Core classes implement the moved contracts.
	 *
	 * @return void
	 */
	public function testTheCoreClassesImplementTheContracts(): void {
		$this->assertTrue(is_subclass_of(ApiVersion::class, ApiVersionInterface::class));
		$this->assertTrue(is_subclass_of(ApiVersionNegotiation::class, ApiVersionNegotiationInterface::class));
	}//end testTheCoreClassesImplementTheContracts()

	/**
	 * Code written against the former names still sees the same contracts.
	 *
	 * @return void
	 */
	public function testTheFormerNamesStillNameTheContracts(): void {
		$this->assertTrue(interface_exists('OCA\\OpenRegister\\Service\\ApiVersion\\ApiVersionInterface'));
		$this->assertTrue(interface_exists('OCA\\OpenRegister\\Service\\ApiVersion\\ApiVersionNegotiationInterface'));
		$this->assertTrue(is_subclass_of(ApiVersion::class, 'OCA\\OpenRegister\\Service\\ApiVersion\\ApiVersionInterface'));
		$this->assertTrue(is_subclass_of(ApiVersionNegotiation::class, 'OCA\\OpenRegister\\Service\\ApiVersion\\ApiVersionNegotiationInterface'));
	}//end testTheFormerNamesStillNameTheContracts()
}//end class
