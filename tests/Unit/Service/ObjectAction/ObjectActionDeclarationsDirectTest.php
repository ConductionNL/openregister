<?php

/**
 * ObjectActionDeclarations::declarations and ::parse called directly.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\ObjectAction
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\ObjectAction;

use OCA\OpenRegister\Service\ObjectAction\ObjectActionDeclarations;
use OCA\OpenRegister\Service\ObjectAction\ObjectActionDefinition;
use PHPUnit\Framework\TestCase;

/**
 * The declarations a schema's action block holds, and the ones that parse into definitions.
 *
 * @spec openspec/changes/archive/2026-12-06-object-actions-declared-and-run/specs/declared-actions/spec.md
 */
class ObjectActionDeclarationsDirectTest extends TestCase {
	private const LIFECYCLE = ['field' => 'status', 'transitions' => ['finish' => ['from' => ['open'], 'to' => 'done']]];

	/**
	 * @return array<string, mixed>
	 */
	private function configuration(): array {
		return [
			'x-openregister-lifecycle' => self::LIFECYCLE,
			ObjectActionDefinition::ACTION_BLOCK => [
				'finish-it' => ['name' => 'Finish', 'description' => 'Close the case.', 'transition' => 'finish'],
				'broken'    => ['name' => 'Broken', 'description' => 'Steps that are no list.', 'steps' => 'x'],
				''          => ['name' => 'No key'],
				'not-a-map' => 'Finish',
				7           => ['name' => 'Numbered'],
			],
		];
	}

	public function testDeclarationsKeepOnlyNamedDeclarationsThatAreMaps(): void {
		$declarations = ObjectActionDeclarations::declarations($this->configuration());

		$this->assertSame(['finish-it', 'broken'], array_keys($declarations));
		$this->assertSame('Finish', $declarations['finish-it']['name']);
	}

	public function testDeclarationsOfASchemaWithoutAnActionBlockAreNone(): void {
		$this->assertSame([], ObjectActionDeclarations::declarations([]));
		$this->assertSame([], ObjectActionDeclarations::declarations([ObjectActionDefinition::ACTION_BLOCK => 'finish']));
	}

	public function testParseLeavesOutADeclarationThatIsRefused(): void {
		$definitions = ObjectActionDeclarations::parse($this->configuration(), self::LIFECYCLE);

		$this->assertSame(['finish-it'], array_keys($definitions));
		$this->assertEquals(ObjectActionDefinition::parse($this->configuration(), self::LIFECYCLE), $definitions);
	}
}
