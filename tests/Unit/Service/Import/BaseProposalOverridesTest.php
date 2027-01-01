<?php

/**
 * BaseProposalOverrides applies the administrator's renames to a proposed register and its schemas.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Import
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Import;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\Import\BaseProposalOverrides;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Import\BaseProposalOverrides::class)]
final class BaseProposalOverridesTest extends TestCase {

	private function proposal(): array {
		return [
			'register' => ['title' => 'Projecten', 'slug' => 'projecten', 'source' => 'Baserow'],
			'schemas'  => [
				'Projects' => ['title' => 'Project', 'slug' => 'project', 'properties' => ['name' => ['type' => 'string']]],
				'Tasks'    => [
					'title'      => 'Task',
					'slug'       => 'task',
					'properties' => [
						'project'  => ['type' => 'string', '$ref' => 'project'],
						'related'  => ['type' => 'array', 'items' => ['$ref' => 'project']],
						'subtasks' => ['type' => 'array', 'items' => ['$ref' => 'task']],
					],
				],
			],
		];
	}

	public function testWithoutOverridesTheProposalIsUnchanged(): void {
		self::assertSame($this->proposal(), BaseProposalOverrides::apply(proposal: $this->proposal(), overrides: []));
	}

	public function testTheRegisterTakesTheNewTitleAndSlug(): void {
		$result = BaseProposalOverrides::apply(proposal: $this->proposal(), overrides: ['register' => ['title' => ' Werk ', 'slug' => 'werk']]);

		self::assertSame(['title' => 'Werk', 'slug' => 'werk', 'source' => 'Baserow'], $result['register']);
	}

	public function testABlankOverrideKeepsTheProposedValue(): void {
		$result = BaseProposalOverrides::apply(proposal: $this->proposal(), overrides: ['schemas' => ['Projects' => ['title' => '  ', 'slug' => '']]]);

		self::assertSame('Project', $result['schemas']['Projects']['title']);
		self::assertSame('project', $result['schemas']['Projects']['slug']);
	}

	public function testARenamedSchemaKeepsTheReferencesAndListReferencesToIt(): void {
		$result = BaseProposalOverrides::apply(proposal: $this->proposal(), overrides: ['schemas' => ['Projects' => ['slug' => 'werkpakket']]]);

		self::assertSame('werkpakket', $result['schemas']['Projects']['slug']);
		self::assertSame('werkpakket', $result['schemas']['Tasks']['properties']['project']['$ref']);
		self::assertSame('werkpakket', $result['schemas']['Tasks']['properties']['related']['items']['$ref']);
		self::assertSame('task', $result['schemas']['Tasks']['properties']['subtasks']['items']['$ref']);
	}
}//end class
