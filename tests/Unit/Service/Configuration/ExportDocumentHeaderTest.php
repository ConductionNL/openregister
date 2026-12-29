<?php

/**
 * @category  Test
 * @package   OCA\OpenRegister\Tests\Unit\Service\Configuration
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git-id>
 * @link      https://www.OpenRegister.app
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/data-import-export/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Configuration;

use OCA\OpenRegister\Db\Configuration;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Service\Configuration\ExportDocumentHeader;
use PHPUnit\Framework\TestCase;

/**
 * The info and x-openregister blocks of an export, per kind of input.
 */
class ExportDocumentHeaderTest extends TestCase {
	/**
	 * A configuration carries its info, type, app, source and GitHub location.
	 *
	 * @return void
	 */
	public function testConfigurationHeaderCarriesSourceAndGithub(): void {
		$configuration = new Configuration();
		$configuration->setTitle('Zaken');
		$configuration->setDescription('Case registers');
		$configuration->setVersion('2.1.0');
		$configuration->setType('app');
		$configuration->setApp('dossiq');
		$configuration->setSourceType('github');
		$configuration->setSourceUrl('https://github.com/acme/config');
		$configuration->setGithubRepo('acme/config');
		$configuration->setGithubBranch('main');
		$configuration->setGithubPath('lib/Settings/zaken.json');

		$header = (new ExportDocumentHeader())->forInput(input: $configuration);

		$this->assertSame(
			expected: ['title' => 'Zaken', 'description' => 'Case registers', 'version' => '2.1.0'],
			actual: $header['info']
		);
		$this->assertSame(expected: 'app', actual: $header['x-openregister']['type']);
		$this->assertSame(expected: 'dossiq', actual: $header['x-openregister']['app']);
		$this->assertSame(expected: 'github', actual: $header['x-openregister']['sourceType']);
		$this->assertSame(expected: 'https://github.com/acme/config', actual: $header['x-openregister']['sourceUrl']);
		$this->assertSame(
			expected: ['repo' => 'acme/config', 'branch' => 'main', 'path' => 'lib/Settings/zaken.json'],
			actual: $header['x-openregister']['github']
		);
	}//end testConfigurationHeaderCarriesSourceAndGithub()

	/**
	 * A register is typed as a register and carries its own info.
	 *
	 * @return void
	 */
	public function testRegisterHeaderIsTypedRegister(): void {
		$register = new Register();
		$register->setTitle('Producten');
		$register->setDescription('Product catalogue');
		$register->setVersion('0.3.0');

		$header = (new ExportDocumentHeader())->forInput(input: $register);

		$this->assertSame(
			expected: [
				'info' => ['title' => 'Producten', 'description' => 'Product catalogue', 'version' => '0.3.0'],
				'x-openregister' => ['type' => 'register'],
			],
			actual: $header
		);
	}//end testRegisterHeaderIsTypedRegister()

	/**
	 * An array without its own extension gets defaults and a built extension.
	 *
	 * @return void
	 */
	public function testArrayWithoutExtensionGetsDefaults(): void {
		$header = (new ExportDocumentHeader())->forInput(input: ['type' => 'app', 'app' => 'pipelinq']);

		$this->assertSame(
			expected: ['title' => 'Default Title', 'description' => 'Default Description', 'version' => '1.0.0'],
			actual: $header['info']
		);
		$this->assertSame(
			expected: ['title' => null, 'description' => null, 'type' => 'app', 'app' => 'pipelinq', 'version' => '1.0.0'],
			actual: $header['x-openregister']
		);
	}//end testArrayWithoutExtensionGetsDefaults()

	/**
	 * An array's own extension is kept as it is.
	 *
	 * @return void
	 */
	public function testArrayKeepsItsOwnExtension(): void {
		$header = (new ExportDocumentHeader())->forInput(
			input: ['title' => 'Mine', 'version' => '4.0.0', 'x-openregister' => ['type' => 'custom']]
		);

		$this->assertSame(expected: 'Mine', actual: $header['info']['title']);
		$this->assertSame(expected: '4.0.0', actual: $header['info']['version']);
		$this->assertSame(expected: ['type' => 'custom'], actual: $header['x-openregister']);
	}//end testArrayKeepsItsOwnExtension()
}//end class
