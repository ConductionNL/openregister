<?php

/**
 * The conflict policy catalogue ImportPreviewController reads from import-conflict-policies.json.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Controller;

use OCA\OpenRegister\Controller\ImportPreviewController;
use OCA\OpenRegister\Service\Import\ConflictPolicyNames;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * @spec exclude refactor: the catalogue moved out of ImportPreviewController unchanged, no capability of its own
 */
final class ImportConflictPoliciesFileTest extends TestCase {
	/**
	 * The catalogue as the controller reads it.
	 *
	 * @return list<array{id: string, label: string, description: string}>
	 */
	private static function catalogue(): array {
		return (new ReflectionMethod(ImportPreviewController::class, 'policyCatalogue'))->invoke(null);
	}

	public function testTheFileHoldsTheCatalogueTheControllerUsedToDeclare(): void {
		$expected = [
			[
				'id'          => ConflictPolicyNames::CREATE_ONLY,
				'label'       => 'Create only',
				'description' => 'Every row creates. A row that matches an existing object is refused.',
			],
			[
				'id'          => ConflictPolicyNames::UPDATE_ONLY,
				'label'       => 'Update only',
				'description' => 'Only matched rows are written. A row that matches nothing is skipped.',
			],
			[
				'id'          => ConflictPolicyNames::UPSERT,
				'label'       => 'Upsert',
				'description' => 'A matched row updates, an unmatched row creates.',
			],
			[
				'id'          => ConflictPolicyNames::REFUSE_ON_CONFLICT,
				'label'       => 'Refuse on conflict',
				'description' => 'A matched row is refused. Unmatched rows create.',
			],
		];

		$this->assertSame($expected, self::catalogue());
	}

	public function testTheDefaultPolicyIsInTheCatalogue(): void {
		$this->assertContains(ConflictPolicyNames::DEFAULT_POLICY, array_column(self::catalogue(), 'id'));
	}
}
