<?php

/**
 * KvkMockRegisterTest
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Test
 * @package   OCA\OpenRegister\Tests\Unit\Service\Integration\Providers
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/openregister
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Integration\Providers;

use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\Integration\Providers\KvkMockRegister;
use OCA\OpenRegister\Service\Integration\Providers\MockRegisterPage;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use RuntimeException;

/**
 * The mock KvK register reaches the register mapper and the object service through
 * their interfaces, never through the concrete hub classes.
 */
class KvkMockRegisterTest extends TestCase {

	/**
	 * A container that only answers the two interfaces.
	 *
	 * @param RegisterMapperInterface   $registers The register mapper.
	 * @param ObjectOperationsInterface $objects   The object service.
	 *
	 * @return ContainerInterface
	 */
	private function container(RegisterMapperInterface $registers, ObjectOperationsInterface $objects): ContainerInterface {
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			static function (string $id) use ($registers, $objects): object {
				return match ($id) {
					RegisterMapperInterface::class   => $registers,
					ObjectOperationsInterface::class => $objects,
					default                          => throw new RuntimeException('unexpected container id '.$id),
				};
			}
		);

		return $container;
	}//end container()

	public function testAMockTypedRegisterIsInstalled(): void {
		$register = new Register();
		$register->setType('mock');
		$registers = $this->createMock(RegisterMapperInterface::class);
		$registers->expects($this->once())->method('find')
			->with(KvkMockRegister::REGISTER, false, false)
			->willReturn($register);

		$mock = new KvkMockRegister(container: $this->container($registers, $this->createMock(ObjectOperationsInterface::class)));

		$this->assertTrue($mock->isInstalled());
	}//end testAMockTypedRegisterIsInstalled()

	public function testAMissingRegisterIsNotInstalled(): void {
		$registers = $this->createMock(RegisterMapperInterface::class);
		$registers->method('find')->willThrowException(new RuntimeException('not found'));

		$mock = new KvkMockRegister(container: $this->container($registers, $this->createMock(ObjectOperationsInterface::class)));

		$this->assertFalse($mock->isInstalled());
	}//end testAMissingRegisterIsNotInstalled()

	public function testByNumberReadsTheCompanyThroughTheObjectInterface(): void {
		$objects = $this->createMock(ObjectOperationsInterface::class);
		$objects->method('findAll')->willReturnCallback(
			static function (array $config): array {
				if ($config['filters']['schema'] === KvkMockRegister::SCHEMA) {
					return [['kvkNummer' => '12345678', 'naam' => 'Groenwerk BV']];
				}

				return [];
			}
		);

		$mock = new KvkMockRegister(container: $this->container($this->createMock(RegisterMapperInterface::class), $objects));
		$rows = $mock->byNumber(kvkNumber: '12345678');

		$this->assertCount(1, $rows);
		$this->assertSame('12345678', $rows[0]['kvkNummer']);
		$this->assertSame('Groenwerk BV', $rows[0]['naam']);
		$this->assertSame('Ja', $rows[0]['actief']);
	}//end testByNumberReadsTheCompanyThroughTheObjectInterface()

	/**
	 * A search pages the companies with limit 1 to 100 and page 1 or more, trims the text, and reads each company's main branch.
	 *
	 * @return void
	 */
	public function testSearchPagesTheCompaniesAndAddsTheMainBranch(): void {
		$configs = [];
		$objects = $this->createMock(ObjectOperationsInterface::class);
		$objects->method('findAll')->willReturnCallback(
			static function (array $config) use (&$configs): array {
				if ($config['filters']['schema'] === KvkMockRegister::SCHEMA) {
					$configs[] = $config;
					return [
						['kvkNummer' => '12345678', 'naam' => 'Groenwerk BV', 'actief' => false, 'rechtsvorm' => 'BV', 'extra' => 'x'],
						['naam' => 'Zonder nummer'],
					];
				}

				return [
					['kvkNummer' => '12345678', 'indHoofdvestiging' => 'Nee', 'vestigingsnummer' => '1'],
					['kvkNummer' => '12345678', 'indHoofdvestiging' => 'Ja', 'vestigingsnummer' => '2', 'adressen' => [['plaats' => 'Zuiddrecht']]],
				];
			}
		);
		$mock = new KvkMockRegister(container: $this->container($this->createMock(RegisterMapperInterface::class), $objects));

		$rows = $mock->search(text: '  groen ', asked: new MockRegisterPage(limit: 500, page: 3));
		$mock->search(text: ' ', asked: new MockRegisterPage(limit: 0, page: 0));

		$this->assertSame(
			['filters' => ['register' => 'kvk', 'schema' => KvkMockRegister::SCHEMA], 'limit' => 100, 'offset' => 200, 'search' => 'groen'],
			$configs[0]
		);
		$this->assertSame(['filters' => ['register' => 'kvk', 'schema' => KvkMockRegister::SCHEMA], 'limit' => 1, 'offset' => 0], $configs[1]);
		$this->assertSame(
			[
				'kvkNummer' => '12345678',
				'naam' => 'Groenwerk BV',
				'type' => 'rechtspersoon',
				'actief' => 'Nee',
				'rechtsvorm' => 'BV',
				'vestigingsnummer' => '2',
				'adres' => ['binnenlandsAdres' => ['plaats' => 'Zuiddrecht']],
			],
			$rows[0]
		);
		$this->assertSame(['kvkNummer' => '', 'naam' => 'Zonder nummer', 'type' => 'rechtspersoon', 'actief' => 'Ja'], $rows[1]);
	}//end testSearchPagesTheCompaniesAndAddsTheMainBranch()
}//end class
