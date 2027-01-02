<?php

/**
 * Unit tests for the interface to mapper map of the Compliance area.
 *
 * Every binding names an existing interface and a class that implements it,
 * so the container never hands a caller an object of the wrong type.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db
 *
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec exclude Container wiring; no behaviour of its own.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\AuditTrailMapper;
use OCA\OpenRegister\Db\AuditTrailMapperInterface;
use OCA\OpenRegister\Db\ComplianceMapperBindings;
use OCA\OpenRegister\Db\SearchTrailMapper;
use OCA\OpenRegister\Db\SearchTrailMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\Compliance\AuditEventsInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[CoversClass(ComplianceMapperBindings::class)]
final class ComplianceMapperBindingsTest extends TestCase {

	public function testEveryBindingNamesAnInterfaceItsClassImplements(): void {
		$this->assertNotSame([], ComplianceMapperBindings::BINDINGS);

		foreach (ComplianceMapperBindings::BINDINGS as $interface => $class) {
			$this->assertTrue(interface_exists($interface), $interface.' is not an interface');
			$this->assertTrue(class_exists($class), $class.' is not a class');
			$this->assertTrue(is_a($class, $interface, true), $class.' does not implement '.$interface);
		}
	}//end testEveryBindingNamesAnInterfaceItsClassImplements()

	public function testTheAuditAndSearchTrailContractsShareOneMapperEach(): void {
		$bindings = ComplianceMapperBindings::BINDINGS;

		$this->assertSame(AuditTrailMapper::class, $bindings[AuditTrailMapperInterface::class]);
		$this->assertSame(AuditTrailMapper::class, $bindings[AuditEventsInterface::class]);
		$this->assertSame(SearchTrailMapper::class, $bindings[SearchTrailMapperInterface::class]);
	}//end testTheAuditAndSearchTrailContractsShareOneMapperEach()
}//end class
