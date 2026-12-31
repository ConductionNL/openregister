<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Config\Types;

use OCA\OpenRegister\Db\Configuration;
use OCA\OpenRegister\Db\ConfigurationMapper;
use OCA\OpenRegister\Exception\NotAuthorizedException;
use OCA\OpenRegister\Service\Config\BundleCrossingGuard;
use OCA\OpenRegister\Service\Config\BundleManageGuard;
use OCA\OpenRegister\Service\Config\ConfigurationRecords;
use OCA\OpenRegister\Service\Config\Types\ConfigSetShareableConfigType;
use OCA\OpenRegister\Service\ConfigurationService;
use PHPUnit\Framework\TestCase;
use UnexpectedValueException;

class ConfigSetShareableConfigTypeTest extends TestCase {
	private ConfigurationMapper $mapper;

	private ConfigurationService $configService;

	private ConfigSetShareableConfigType $type;

	private BundleCrossingGuard $guard;

	private BundleManageGuard $manageGuard;

	protected function setUp(): void {
		$this->guard = $this->createMock(BundleCrossingGuard::class);
		$this->manageGuard = $this->createMock(BundleManageGuard::class);
		$this->mapper = $this->createMock(ConfigurationMapper::class);
		$this->configService = $this->createMock(ConfigurationService::class);
		$this->type = new ConfigSetShareableConfigType(new ConfigurationRecords($this->mapper, $this->configService), $this->guard, $this->manageGuard);
	}

	public function testDeserialiseAsksTheGuardBeforeItImports(): void {
		$this->guard->method('assertAllowed')->willThrowException(new \RuntimeException('refused'));
		$this->configService->expects($this->never())->method('importFromJson');

		$this->expectExceptionMessage('refused');
		$this->type->deserialise([]);
	}

	public function testDeserialiseAsksTheManageGuardBeforeItTracksOrImportsAnything(): void {
		$bundle = ['info' => ['title' => 'Set', 'version' => '1.0.0'], 'components' => ['registers' => ['publicatie' => []]]];
		$this->manageGuard->expects($this->once())->method('assertAllowed')->with($bundle)
			->willThrowException(new NotAuthorizedException('This bundle would change a register you may not manage'));
		$this->mapper->expects($this->never())->method('createFromArray');
		$this->mapper->expects($this->never())->method('updateFromArray');
		$this->configService->expects($this->never())->method('importFromJson');

		$this->expectException(NotAuthorizedException::class);
		$this->type->deserialise($bundle);
	}

	public function testIdentity(): void {
		$this->assertSame('openregister.configset', $this->type->getId());
		$this->assertSame('openregister-configset', $this->type->getTopic());
		$this->assertSame('Configuration set', $this->type->getDisplayName());
	}

	public function testSerialiseByConfigurationIdExportsTheSet(): void {
		$config = new Configuration();
		$this->mapper->expects($this->once())->method('find')->with(5)->willReturn($config);
		$this->configService->expects($this->once())->method('exportConfig')
			->with($config, false)
			->willReturn(['openapi' => '3.0.0', 'components' => ['registers' => ['a' => []]]]);

		$bundle = $this->type->serialise(['configuration' => '5']);
		$this->assertSame('3.0.0', $bundle['openapi']);
	}

	public function testSerialiseByAppUsesTheFirstMatch(): void {
		$config = new Configuration();
		$this->mapper->expects($this->once())->method('findByAppInOrganisation')->with('openbuild', new \OCA\OpenRegister\Kernel\Contracts\ListQuery(limit: 50, offset: 0))->willReturn([$config]);
		$this->configService->expects($this->once())->method('exportConfig')
			->with($config, true)
			->willReturn(['openapi' => '3.0.0']);

		$bundle = $this->type->serialise(['app' => 'openbuild', 'includeObjects' => true]);
		$this->assertSame('3.0.0', $bundle['openapi']);
	}

	public function testSerialiseWithoutASelectionThrows(): void {
		$this->expectException(UnexpectedValueException::class);
		$this->type->serialise([]);
	}

	public function testSerialiseForAnUnknownAppThrows(): void {
		$this->mapper->method('findByAppInOrganisation')->willReturn([]);
		$this->expectException(UnexpectedValueException::class);
		$this->type->serialise(['app' => 'nope']);
	}

	/**
	 * An install creates the Configuration it is tracked on and imports into it.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/federated-config-sharing/spec.md#scenario-a-skill-set-from-the-store-is-installed
	 */
	public function testDeserialiseImportsTheSetIntoANewConfiguration(): void {
		$bundle = [
			'info' => ['title' => 'Fantasy basisregels', 'version' => '2.1.0', 'description' => 'Skills'],
			'x-openregister' => ['app' => 'larpinq'],
			'components' => ['registers' => []],
		];
		$config = new Configuration();
		$this->mapper->expects($this->once())->method('createFromArray')
			->with($this->callback(fn (array $data): bool => $data['title'] === 'Fantasy basisregels'
				&& $data['version'] === '2.1.0'
				&& $data['sourceType'] === 'store'
				&& $data['app'] === 'larpinq'))
			->willReturn($config);
		$this->configService->expects($this->once())->method('importFromJson')
			->with($bundle, $config, null, null, '2.1.0', false)
			->willReturn(['registers' => 1, 'schemas' => 3]);

		$result = $this->type->deserialise($bundle);
		$this->assertSame(3, $result['schemas']);
	}

	/**
	 * A bundle without info or app still gets a configuration, with defaults.
	 *
	 * @return void
	 */
	public function testDeserialiseWithoutInfoUsesDefaults(): void {
		$config = new Configuration();
		$this->mapper->expects($this->once())->method('createFromArray')
			->with($this->callback(fn (array $data): bool => $data['title'] === 'Installed configuration set'
				&& $data['version'] === '1.0.0'
				&& $data['app'] === 'openregister'))
			->willReturn($config);
		$this->configService->expects($this->once())->method('importFromJson')
			->with([], $config, null, null, '1.0.0', false)
			->willReturn([]);

		$this->assertSame([], $this->type->deserialise([]));
	}

	public function testInstallingTheSameSetAgainReusesItsConfiguration(): void {
		$bundle = [
			'info' => ['title' => 'Decidiq example set: Municipality', 'version' => '1.1.0'],
			'x-openregister' => ['app' => 'decidiq'],
		];
		$other = new Configuration();
		$other->setTitle('Decidiq Register');
		$other->setSourceType('manual');
		$earlier = new Configuration();
		$earlier->setId(15);
		$earlier->setTitle('Decidiq example set: Municipality');
		$earlier->setSourceType('store');
		$updated = new Configuration();
		$this->mapper->method('findByAppInOrganisation')->willReturn([$other, $earlier]);
		$this->mapper->expects($this->never())->method('createFromArray');
		$this->mapper->expects($this->once())->method('updateFromArray')->with(15, ['version' => '1.1.0'])->willReturn($updated);
		$this->configService->expects($this->once())->method('importFromJson')
			->with($bundle, $updated, null, null, '1.1.0', false)
			->willReturn(['objects' => 305]);

		$this->assertSame(305, $this->type->deserialise($bundle)['objects']);
	}
}
