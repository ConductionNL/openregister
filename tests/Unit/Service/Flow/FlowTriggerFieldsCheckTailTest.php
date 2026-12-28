<?php

/**
 * A register schema that cannot be read is passed over when the watched schema is looked up.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Service\Flow\FlowLifecycleRefused;
use OCA\OpenRegister\Service\Flow\FlowTriggerFieldsCheck;
use OCP\AppFramework\Db\DoesNotExistException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * FlowTriggerFieldsCheck with an unreadable schema in the register.
 */
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[CoversClass(FlowTriggerFieldsCheck::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register\RegisterSchemaIds::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowLifecycleRefused::class)]
final class FlowTriggerFieldsCheckTailTest extends TestCase {

	/**
	 * An unreadable schema is skipped and the next one is still checked, so an unknown field is refused.
	 *
	 * @return void
	 */
	public function testAnUnreadableSchemaIsSkippedAndTheNextIsChecked(): void {
		$register = new Register();
		$register->setSchemas([7, 8]);
		$registers = $this->createMock(RegisterMapperInterface::class);
		$registers->method('find')->willReturn($register);

		$schemas = $this->createMock(SchemaMapperInterface::class);
		$schemas->method('find')->willReturnCallback(
			static function (string|int $id): Schema {
				if ((int)$id === 7) {
					throw new DoesNotExistException('gone');
				}

				$schema = new Schema();
				$schema->setId(8);
				$schema->setSlug('melding');
				$schema->setProperties(['omschrijving' => ['type' => 'string']]);

				return $schema;
			}
		);

		$this->expectException(FlowLifecycleRefused::class);
		$this->expectExceptionMessage('watches "beschrijving", which schema "melding" does not have');
		(new FlowTriggerFieldsCheck($registers, $schemas))->refuseUnknownChangedFields(
			flowId: 'f1',
			graph: ['nodes' => [['id' => 'start', 'type' => 'openregister.trigger-object', 'config' => ['register' => 'zaken', 'schema' => 'melding', 'changedFields' => ['beschrijving']]]]]
		);
	}//end testAnUnreadableSchemaIsSkippedAndTheNextIsChecked()

	/**
	 * The refusal names the step, every unknown field in order, and the schema; known fields and other nodes are left out.
	 *
	 * @return void
	 */
	public function testTheRefusalNamesTheStepTheUnknownFieldsAndTheSchema(): void {
		$register = new Register();
		$register->setSchemas([8]);
		$registers = $this->createMock(RegisterMapperInterface::class);
		$registers->method('find')->willReturn($register);

		$schema = new Schema();
		$schema->setId(8);
		$schema->setSlug('melding');
		$schema->setProperties(['omschrijving' => ['type' => 'string']]);
		$schemas = $this->createMock(SchemaMapperInterface::class);
		$schemas->method('find')->willReturn($schema);

		$this->expectException(FlowLifecycleRefused::class);
		$this->expectExceptionMessage('Step "watch" watches "status", "titel", which schema "melding" does not have.');
		(new FlowTriggerFieldsCheck($registers, $schemas))->refuseUnknownChangedFields(
			flowId: 'f1',
			graph: [
				'nodes' => [
					'not a node',
					['id' => 'other', 'type' => 'openregister.trigger-object', 'config' => ['register' => 'zaken', 'schema' => 'melding']],
					['id' => 'watch', 'type' => 'openregister.trigger-object', 'config' => ['register' => 'zaken', 'schema' => 'melding', 'changedFields' => ['status', 'omschrijving', 'titel']]],
				],
			]
		);
	}//end testTheRefusalNamesTheStepTheUnknownFieldsAndTheSchema()
}//end class
