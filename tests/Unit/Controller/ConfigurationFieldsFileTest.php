<?php

/**
 * The field tables ConfigurationController reads from configuration-fields.json.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller;

use OCA\OpenRegister\Controller\ConfigurationController;
use OCA\OpenRegister\Db\Configuration;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * Pins configuration-fields.json: the create defaults, and update setters
 * that each write a real Configuration field.
 */
class ConfigurationFieldsFileTest extends TestCase {

	/**
	 * The decoded file.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private function fields(): array {
		$file = dirname((new ReflectionClass(ConfigurationController::class))->getFileName()) . '/configuration-fields.json';

		return json_decode((string) file_get_contents($file), true, 4, JSON_THROW_ON_ERROR);
	}//end fields()

	/**
	 * A create reads sixteen fields, in order, with the defaults the constant had.
	 *
	 * @return void
	 */
	public function testCreateDefaults(): void {
		$this->assertSame(
			expected: [
				'title'              => 'New Configuration',
				'description'        => '',
				'type'               => 'manual',
				'sourceType'         => 'local',
				'sourceUrl'          => null,
				'app'                => null,
				'version'            => '1.0.0',
				'localVersion'       => null,
				'registers'          => [],
				'schemas'            => [],
				'objects'            => [],
				'autoUpdate'         => false,
				'notificationGroups' => [],
				'githubRepo'         => null,
				'githubBranch'       => null,
				'githubPath'         => null,
			],
			actual: $this->fields()['createDefaults']
		);
	}//end testCreateDefaults()

	/**
	 * Every create field and every update setter writes a declared Configuration property.
	 *
	 * @return void
	 */
	public function testEveryFieldIsAConfigurationProperty(): void {
		foreach (array_keys($this->fields()['createDefaults']) as $field) {
			$this->assertTrue(condition: property_exists(Configuration::class, $field), message: $field . ' is no Configuration field');
		}

		foreach ($this->fields()['updateSetters'] as $field => $setter) {
			$this->assertSame(expected: 'set' . ucfirst($field), actual: $setter);
			$this->assertTrue(condition: property_exists(Configuration::class, $field), message: $field . ' is no Configuration field');
		}
	}//end testEveryFieldIsAConfigurationProperty()

	/**
	 * An update may change every create field except version, which it mirrors from localVersion.
	 *
	 * @return void
	 */
	public function testUpdateLeavesOnlyVersion(): void {
		$fields = $this->fields();

		$this->assertSame(
			expected: ['version'],
			actual: array_values(array_diff(array_keys($fields['createDefaults']), array_keys($fields['updateSetters'])))
		);
	}//end testUpdateLeavesOnlyVersion()
}//end class
