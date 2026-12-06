<?php

/**
 * The shape a declared self-assign action must have.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\ObjectAction
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\ObjectAction;

use OCA\OpenRegister\Service\ObjectAction\ObjectActionSelfAssignShape;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Unit tests for ObjectActionSelfAssignShape.
 */
class ObjectActionSelfAssignShapeTest extends TestCase {

	/**
	 * A named action that sets one field passes, in sync mode or without a mode.
	 *
	 * @return void
	 */
	public function testAWellFormedSelfAssignPasses(): void {
		$body = ['selfAssign' => ['field' => 'behandelaar']];

		$this->assertSame(expected: [], actual: ObjectActionSelfAssignShape::refusals(key: 'oppakken', definition: $body));
		$synced = $body + ['mode' => 'sync', 'label' => 'Oppakken'];
		$this->assertSame(expected: [], actual: ObjectActionSelfAssignShape::refusals(key: 'oppakken', definition: $synced));
	}//end testAWellFormedSelfAssignPasses()

	/**
	 * Each malformed declaration is refused with one sentence naming the action.
	 *
	 * @param string               $key        The action key.
	 * @param array<string, mixed> $definition The declaration.
	 * @param string               $refusal    The refusal.
	 *
	 * @return void
	 */
	#[DataProvider('malformed')]
	public function testAMalformedSelfAssignIsRefused(string $key, array $definition, string $refusal): void {
		$this->assertSame(expected: [$refusal], actual: ObjectActionSelfAssignShape::refusals(key: $key, definition: $definition));
	}//end testAMalformedSelfAssignIsRefused()

	/**
	 * The malformed declarations.
	 *
	 * @return array<string, array{0: string, 1: array<string, mixed>, 2: string}>
	 */
	public static function malformed(): array {
		$body  = ['selfAssign' => ['field' => 'behandelaar']];
		$named = 'a self-assign action needs its own name, not a verb or a control key.';
		$shape = '"selfAssign" must be {"field": "<property>"} and nothing else.';

		return [
			'a verb as name' => ['assign', $body, 'Action "assign": '.$named],
			'a control key as name' => ['roles', $body, 'Action "roles": '.$named],
			'body not an object' => ['oppakken', ['selfAssign' => 'behandelaar'], 'Action "oppakken": '.$shape],
			'blank field' => ['oppakken', ['selfAssign' => ['field' => ' ']], 'Action "oppakken": '.$shape],
			'extra body key' => [
				'oppakken',
				['selfAssign' => ['field' => 'behandelaar', 'value' => 'jan']],
				'Action "oppakken": '.$shape,
			],
			'inputs' => ['oppakken', $body + ['inputs' => []], 'Action "oppakken": a self-assign action takes no inputs.'],
			'inputs and elevate' => [
				'oppakken',
				$body + ['elevate' => true, 'inputs' => []],
				'Action "oppakken": a self-assign action takes no inputs or elevate.',
			],
			'async mode' => ['oppakken', $body + ['mode' => 'async'], 'Action "oppakken": a self-assign action takes no mode.'],
		];
	}//end malformed()

	/**
	 * The field is read only when it is non-blank text.
	 *
	 * @return void
	 */
	public function testTheFieldIsNonBlankText(): void {
		$this->assertSame(expected: 'behandelaar', actual: ObjectActionSelfAssignShape::fieldOf(body: ['field' => 'behandelaar']));
		$this->assertNull(actual: ObjectActionSelfAssignShape::fieldOf(body: ['field' => '']));
		$this->assertNull(actual: ObjectActionSelfAssignShape::fieldOf(body: ['field' => 12]));
		$this->assertNull(actual: ObjectActionSelfAssignShape::fieldOf(body: []));
	}//end testTheFieldIsNonBlankText()
}//end class
