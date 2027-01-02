<?php

declare(strict_types=1);

/**
 * The flow store ships with OpenRegister: the repair step imports a `flows`
 * register holding a `flow` schema with the fields a flow needs.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Repair
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

namespace OCA\OpenRegister\Tests\Unit\Repair;

use OCA\OpenRegister\Repair\ImportFlowRegister;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use ReflectionClassConstant;

#[CoversClass(\OCA\OpenRegister\Repair\ImportFlowRegister::class)]
class FlowStoreShippedTest extends TestCase {

	/**
	 * The components of the descriptor the repair step imports.
	 *
	 * @return array<string, mixed> The registers and schemas.
	 */
	private static function importedComponents(): array {
		$path = (string)(new ReflectionClassConstant(ImportFlowRegister::class, 'REGISTER_PATH'))->getValue();
		$file = dirname(__DIR__, 3) . $path;
		self::assertFileExists($file, 'the repair step imports a descriptor that ships with the app');

		$descriptor = json_decode((string)file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
		return $descriptor['components'];
	}//end importedComponents()

	/**
	 * The step imports a `flows` register that holds the `flow` schema, and the schema carries the flow fields.
	 *
	 * @spec openspec/specs/flow-store/spec.md#scenario-the-flow-store-exists-after-install
	 *
	 * @return void
	 */
	public function testTheFlowStoreExistsAfterInstall(): void {
		$components = self::importedComponents();

		$this->assertSame('flows', $components['registers']['flows']['slug'] ?? null);
		$this->assertContains('flow', $components['registers']['flows']['schemas'] ?? []);
		$this->assertSame('flow', $components['schemas']['flow']['slug'] ?? null);

		$properties = array_keys($components['schemas']['flow']['properties'] ?? []);
		foreach (['name', 'enabled', 'trigger', 'triggerRegister', 'triggerSchema', 'nodes', 'edges'] as $field) {
			$this->assertContains($field, $properties, sprintf('the flow schema carries %s', $field));
		}
	}//end testTheFlowStoreExistsAfterInstall()
}//end class
