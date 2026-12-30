<?php

/**
 * Unit tests for ObjectActionElevator.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\ObjectAction;

use OCA\OpenRegister\Service\ObjectAction\ElevatedWrite;
use OCA\OpenRegister\Service\ObjectAction\ObjectActionDefinition;
use OCA\OpenRegister\Service\ObjectAction\ObjectActionElevationEntries;
use OCA\OpenRegister\Service\ObjectAction\ObjectActionElevationScope;
use OCA\OpenRegister\Service\ObjectAction\ObjectActionElevator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * The operation runs inside the action's elevation, with the resolved entries, and the elevation ends with it.
 */
#[CoversClass(\OCA\OpenRegister\Service\ObjectAction\ObjectActionElevator::class)]
#[UsesClass(\OCA\OpenRegister\Service\ObjectAction\ObjectActionElevationScope::class)]
#[UsesClass(\OCA\OpenRegister\Service\ObjectAction\ActionElevation::class)]
#[UsesClass(\OCA\OpenRegister\Service\ObjectAction\ElevatedWrite::class)]
#[UsesClass(\OCA\OpenRegister\Service\ObjectAction\ObjectActionDefinition::class)]
class ObjectActionElevatorTest extends TestCase {

	/**
	 * Entries that resolve the action's declared elevation to register 1, schema 2, update only.
	 *
	 * @param ObjectActionDefinition $definition The action.
	 *
	 * @return ObjectActionElevationEntries
	 */
	private function entries(ObjectActionDefinition $definition): ObjectActionElevationEntries {
		$entries = $this->createMock(ObjectActionElevationEntries::class);
		$entries->expects($this->once())->method('resolve')->with($definition->elevate)->willReturn(
			[['register' => '1', 'schema' => '2', 'verbs' => ['update']]]
		);

		return $entries;
	}

	public function testTheOperationRunsInsideTheActionsElevation(): void {
		$definition = ObjectActionDefinition::fromDeclaration('approve', ['steps' => []]);
		$seen       = [];

		$result = (new ObjectActionElevator())->run(
			definition: $definition,
			person: 'alice',
			entries: $this->entries(definition: $definition),
			operation: static function () use (&$seen): string {
				$seen['update'] = ObjectActionElevationScope::permits(new ElevatedWrite(schemaId: 2, registerId: 1, verb: 'update'));
				$seen['delete'] = ObjectActionElevationScope::permits(new ElevatedWrite(schemaId: 2, registerId: 1, verb: 'delete'));
				$seen['by']     = ObjectActionElevationScope::attributionFor(write: new ElevatedWrite(schemaId: 2, registerId: 1, verb: 'update'));
				return 'done';
			}
		);

		$this->assertSame('done', $result);
		$this->assertTrue($seen['update']);
		$this->assertFalse($seen['delete']);
		$this->assertSame(['elevatedBy' => 'approve', 'triggeredBy' => 'alice', 'runAs' => 'system'], $seen['by']);
		$this->assertFalse(ObjectActionElevationScope::permits(new ElevatedWrite(schemaId: 2, registerId: 1, verb: 'update')));
	}

	public function testTheElevationEndsWhenTheOperationThrows(): void {
		$definition = ObjectActionDefinition::fromDeclaration('approve', ['steps' => []]);

		try {
			(new ObjectActionElevator())->run(
				definition: $definition,
				person: null,
				entries: $this->entries(definition: $definition),
				operation: static function (): never {
					throw new RuntimeException('step failed');
				}
			);
			$this->fail('The operation\'s exception was swallowed.');
		} catch (RuntimeException $exception) {
			$this->assertSame('step failed', $exception->getMessage());
		}

		$this->assertFalse(ObjectActionElevationScope::permits(new ElevatedWrite(schemaId: 2, registerId: 1, verb: 'update')));
	}
}//end class
