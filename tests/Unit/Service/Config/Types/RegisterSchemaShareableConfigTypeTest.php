<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Config\Types;

use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Tests\Support\AppImportArgs;
use OCA\OpenRegister\Exception\NotAuthorizedException;
use OCA\OpenRegister\Service\Config\BundleCrossingGuard;
use OCA\OpenRegister\Service\Config\BundleManageGuard;
use OCA\OpenRegister\Service\Config\Types\RegisterSchemaShareableConfigType;
use OCA\OpenRegister\Service\ConfigurationService;
use OCA\OpenRegister\Kernel\Contracts\Core\RegisterServiceInterface;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use UnexpectedValueException;

class RegisterSchemaShareableConfigTypeTest extends TestCase {
	private RegisterServiceInterface&MockObject $registers;

	private ConfigurationService&MockObject $config;

	private RegisterSchemaShareableConfigType $type;

	private BundleCrossingGuard $guard;

	private BundleManageGuard&MockObject $manageGuard;

	protected function setUp(): void {
		$this->guard = $this->createMock(BundleCrossingGuard::class);
		$this->manageGuard = $this->createMock(BundleManageGuard::class);
		$this->registers = $this->createMock(RegisterServiceInterface::class);
		$this->config = $this->createMock(ConfigurationService::class);
		$this->type = new RegisterSchemaShareableConfigType($this->registers, $this->config, $this->guard, $this->manageGuard);
	}

	public function testIdentity(): void {
		$this->assertSame('openregister.registers', $this->type->getId());
		$this->assertSame('openregister-register', $this->type->getTopic());
	}

	public function testSerialiseExportsTheNamedRegister(): void {
		$this->registers->method('find')->with('flows')->willReturn(new Register());
		$this->config->expects($this->once())->method('exportConfig')
			->willReturn(['openapi' => '3.0.0', 'components' => ['registers' => ['flows' => []]]]);

		$bundle = $this->type->serialise(['register' => 'flows']);
		$this->assertArrayHasKey('registers', $bundle['components']);
	}

	public function testSerialiseNeedsARegister(): void {
		$this->expectException(UnexpectedValueException::class);
		$this->type->serialise([]);
	}

	public function testSerialiseUnknownRegisterIsRefused(): void {
		$this->registers->method('find')->willThrowException(new \RuntimeException('nope'));
		$this->expectException(UnexpectedValueException::class);
		$this->type->serialise(['register' => 'ghost']);
	}

	public function testDeserialiseAsksTheGuardBeforeItImports(): void {
		$this->guard->method('assertAllowed')->willThrowException(new \RuntimeException('refused'));
		$this->config->expects($this->never())->method('importApp');

		$this->expectExceptionMessage('refused');
		$this->type->deserialise(['info' => ['version' => '2.3.0']]);
	}

	public function testDeserialiseAsksTheManageGuardBeforeItImports(): void {
		$bundle = ['info' => ['version' => '2.3.0'], 'components' => ['schemas' => ['publication' => []]]];
		$this->manageGuard->expects($this->once())->method('assertAllowed')->with($bundle)
			->willThrowException(new NotAuthorizedException('This bundle would change a schema you may not manage'));
		$this->config->expects($this->never())->method('importApp');

		$this->expectException(NotAuthorizedException::class);
		$this->type->deserialise($bundle);
	}

	public function testDeserialiseImportsWithTheBundleVersion(): void {
		$this->config->expects($this->once())->method('importApp')
			->with(AppImportArgs::matching('openregister', $this->anything(), '2.3.0', false))
			->willReturn(['registers' => ['flows'], 'schemas' => ['flow']]);

		$result = $this->type->deserialise([
			'info' => ['version' => '2.3.0'],
			'components' => ['registers' => ['flows' => []]],
		]);
		$this->assertContains('flows', $result['registers']);
	}
}
