<?php

/**
 * Direct tests for FeatureToggleService::undeclaredKeyIn(): the first override key no declaration names is
 * returned; null when every key is declared.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\AppHost\Service;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\AppHost\Service\FeatureToggleService;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

#[CoversClass(\OCA\OpenRegister\AppHost\Service\FeatureToggleService::class)]
final class FeatureToggleUndeclaredKeyTest extends TestCase {

	private const DECLARATIONS = [
		['key' => 'beta', 'default' => true],
		['key' => 'mail', 'default' => false],
		['key' => ''],
		'not-a-declaration',
		['default' => true],
	];

	/**
	 * A service that touches no collaborator.
	 *
	 * @return FeatureToggleService
	 */
	private function service(): FeatureToggleService {
		return new FeatureToggleService(
			$this->createStub(IAppConfig::class),
			$this->createStub(ContainerInterface::class),
			$this->createStub(LoggerInterface::class)
		);
	}

	/**
	 * Every key declared: nothing is undeclared.
	 *
	 * @return void
	 */
	public function testDeclaredKeysAreAccepted(): void {
		$this->assertNull($this->service()->undeclaredKeyIn(['beta' => false, 'mail' => true], self::DECLARATIONS));
		$this->assertNull($this->service()->undeclaredKeyIn([], self::DECLARATIONS));
	}

	/**
	 * The first undeclared key is named, in the order the overrides came in.
	 *
	 * @return void
	 */
	public function testTheFirstUndeclaredKeyIsNamed(): void {
		$this->assertSame('chat', $this->service()->undeclaredKeyIn(['beta' => true, 'chat' => true, 'zoom' => false], self::DECLARATIONS));
		$this->assertSame('Beta', $this->service()->undeclaredKeyIn(['Beta' => true], self::DECLARATIONS));
	}

	/**
	 * A key a malformed declaration would carry is not declared, and a numeric key comes back as a string.
	 *
	 * @return void
	 */
	public function testMalformedDeclarationsDeclareNothing(): void {
		$this->assertSame('', $this->service()->undeclaredKeyIn(['' => true], self::DECLARATIONS));
		$this->assertSame('0', $this->service()->undeclaredKeyIn([true], self::DECLARATIONS));
		$this->assertSame('beta', $this->service()->undeclaredKeyIn(['beta' => true], []));
	}
}//end class
