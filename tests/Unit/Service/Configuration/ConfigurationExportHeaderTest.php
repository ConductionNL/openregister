<?php
/**
 * ConfigurationExportHeaderTest: the info and x-openregister header for each kind of export input.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Configuration
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Configuration;

use OCA\OpenRegister\Db\Configuration;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Service\Configuration\ConfigurationExportHeader;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * The info and x-openregister header for each kind of export input.
 */
#[CoversClass(ConfigurationExportHeader::class)]
#[UsesClass(Configuration::class)]
#[UsesClass(Register::class)]
final class ConfigurationExportHeaderTest extends TestCase {

	/**
	 * A configuration's header carries its info, its metadata and its GitHub location.
	 *
	 * @return void
	 */
	public function testAConfigurationHeaderCarriesItsMetadataAndGithubSource(): void {
		$configuration = new Configuration();
		$configuration->setTitle('Woo');
		$configuration->setDescription('Publications');
		$configuration->setVersion('2.1.0');
		$configuration->setType('app');
		$configuration->setApp('opencatalogi');
		$configuration->setSourceType('github');
		$configuration->setGithubRepo('ConductionNL/opencatalogi');

		$header = (new ConfigurationExportHeader())->of(input: $configuration);

		$this->assertSame(
			expected: ['title' => 'Woo', 'description' => 'Publications', 'version' => '2.1.0'],
			actual: $header['info']
		);
		$this->assertSame(expected: 'app', actual: $header['x-openregister']['type']);
		$this->assertSame(expected: 'opencatalogi', actual: $header['x-openregister']['app']);
		$this->assertSame(expected: 'github', actual: $header['x-openregister']['sourceType']);
		$this->assertSame(expected: 'ConductionNL/opencatalogi', actual: $header['x-openregister']['github']['repo']);
		$this->assertArrayHasKey(key: 'branch', array: $header['x-openregister']['github']);
		$this->assertArrayHasKey(key: 'path', array: $header['x-openregister']['github']);
	}//end testAConfigurationHeaderCarriesItsMetadataAndGithubSource()

	/**
	 * A register's header carries its info and says it is a register.
	 *
	 * @return void
	 */
	public function testARegisterHeaderSaysItIsARegister(): void {
		$register = new Register();
		$register->setTitle('Zaken');
		$register->setDescription('Cases');
		$register->setVersion('1.4.0');

		$header = (new ConfigurationExportHeader())->of(input: $register);

		$this->assertSame(
			expected: [
				'info' => ['title' => 'Zaken', 'description' => 'Cases', 'version' => '1.4.0'],
				'x-openregister' => ['type' => 'register'],
			],
			actual: $header
		);
	}//end testARegisterHeaderSaysItIsARegister()

	/**
	 * An array without values gets the defaults, and its own x-openregister block when it declares none.
	 *
	 * @return void
	 */
	public function testAnEmptyArrayGetsTheDefaults(): void {
		$header = (new ConfigurationExportHeader())->of(input: []);

		$this->assertSame(
			expected: ['title' => 'Default Title', 'description' => 'Default Description', 'version' => '1.0.0'],
			actual: $header['info']
		);
		$this->assertSame(
			expected: ['title' => null, 'description' => null, 'type' => null, 'app' => null, 'version' => '1.0.0'],
			actual: $header['x-openregister']
		);
	}//end testAnEmptyArrayGetsTheDefaults()

	/**
	 * An array that declares its own x-openregister block keeps it.
	 *
	 * @return void
	 */
	public function testAnArrayKeepsItsOwnExtension(): void {
		$header = (new ConfigurationExportHeader())->of(
			input: ['title' => 'Mine', 'version' => '3.0.0', 'x-openregister' => ['type' => 'custom']]
		);

		$this->assertSame(expected: ['title' => 'Mine', 'description' => 'Default Description', 'version' => '3.0.0'], actual: $header['info']);
		$this->assertSame(expected: ['type' => 'custom'], actual: $header['x-openregister']);
	}//end testAnArrayKeepsItsOwnExtension()
}//end class
