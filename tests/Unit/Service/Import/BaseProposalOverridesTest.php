<?php

/**
 * BaseProposalOverridesTest: the administrator's changes to a base proposal.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Import
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Import;

use OCA\OpenRegister\Service\Import\BaseProposalOverrides;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * @spec openspec/specs/data-import-export/spec.md#requirement-the-whole-base-import-screen-follows-its-board-req-wbb-001
 */
#[CoversClass(BaseProposalOverrides::class)]
final class BaseProposalOverridesTest extends TestCase {
	/**
	 * Build a two-schema proposal where one schema links to the other.
	 *
	 * @return array<string, mixed>
	 */
	private function proposal(): array {
		return [
			'register' => ['title' => 'Base', 'slug' => 'base'],
			'schemas'  => [
				'people' => ['title' => 'People', 'slug' => 'people', 'properties' => ['name' => ['type' => 'string']]],
				'tasks'  => [
					'title'      => 'Tasks',
					'slug'       => 'tasks',
					'properties' => [
						'owner' => ['$ref' => 'people'],
						'team'  => ['type' => 'array', 'items' => ['$ref' => 'people']],
					],
				],
			],
		];
	}//end proposal()

	public function testNoChangesLeavesTheProposalAsItWas(): void {
		$this->assertSame($this->proposal(), (new BaseProposalOverrides())->withOverrides(proposal: $this->proposal(), overrides: []));
	}//end testNoChangesLeavesTheProposalAsItWas()

	public function testARenamedSchemaKeepsTheReferencesToIt(): void {
		$result = (new BaseProposalOverrides())->withOverrides(
			proposal: $this->proposal(),
			overrides: ['schemas' => ['people' => ['title' => ' Colleagues ', 'slug' => ' colleagues ']]]
		);

		$this->assertSame('Colleagues', $result['schemas']['people']['title']);
		$this->assertSame('colleagues', $result['schemas']['people']['slug']);
		$this->assertSame('colleagues', $result['schemas']['tasks']['properties']['owner']['$ref']);
		$this->assertSame('colleagues', $result['schemas']['tasks']['properties']['team']['items']['$ref']);
	}//end testARenamedSchemaKeepsTheReferencesToIt()

	public function testABlankChangeIsIgnoredAndTheRegisterCanBeRenamed(): void {
		$result = (new BaseProposalOverrides())->withOverrides(
			proposal: $this->proposal(),
			overrides: ['register' => ['title' => '  ', 'slug' => 'crm'], 'schemas' => ['tasks' => ['title' => '']]]
		);

		$this->assertSame('Base', $result['register']['title']);
		$this->assertSame('crm', $result['register']['slug']);
		$this->assertSame('Tasks', $result['schemas']['tasks']['title']);
	}//end testABlankChangeIsIgnoredAndTheRegisterCanBeRenamed()
}//end class
