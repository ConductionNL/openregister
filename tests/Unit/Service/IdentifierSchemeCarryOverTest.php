<?php

/**
 * IdentifierSchemeCarryOver: the issuer a carried-over identifier scheme names for this instance.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;


use OCA\OpenRegister\Kernel\Contracts\Core\RunningNumbersInterface;
use OCA\OpenRegister\Service\ForeignIdentifierRegistry;
use OCA\OpenRegister\Service\IdentifierSchemeCarryOver;
use OCP\IConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * @spec openspec/changes/generated-identifier/specs/computed-fields/spec.md#requirement-a-generated-identifier-is-frozen-after-creation
 */
#[CoversClass(\OCA\OpenRegister\Service\IdentifierSchemeCarryOver::class)]
class IdentifierSchemeCarryOverTest extends TestCase {

	private function carryOver(string $instanceId): IdentifierSchemeCarryOver {
		$config = $this->createMock(IConfig::class);
		$config->method('getSystemValueString')->with('instanceid', '')->willReturn($instanceId);
		return new IdentifierSchemeCarryOver(
			$this->createMock(ForeignIdentifierRegistry::class),
			$this->createMock(RunningNumbersInterface::class),
			$config
		);
	}

	public function testIssuerNamesTheInstance(): void {
		$this->assertSame('openregister:oc1234', $this->carryOver('oc1234')->previousIssuer());
	}

	public function testIssuerIsTrimmed(): void {
		$this->assertSame('openregister:oc1234', $this->carryOver("  oc1234 \n")->previousIssuer());
	}

	public function testMissingInstanceIdFallsBackToLocal(): void {
		$this->assertSame('openregister:local', $this->carryOver('')->previousIssuer());
		$this->assertSame('openregister:local', $this->carryOver('   ')->previousIssuer());
	}
}
