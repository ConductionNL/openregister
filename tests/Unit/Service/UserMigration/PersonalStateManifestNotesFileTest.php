<?php

/**
 * The manifest notes PersonalStateMigrator reads from personal-state-manifest-notes.json.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\UserMigration
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\UserMigration;

use OCA\OpenRegister\Support\NameList;
use PHPUnit\Framework\TestCase;

/**
 * The export manifest carries the same eight notes, in the same order, as when they were a class constant.
 *
 * @coversNothing
 */
class PersonalStateManifestNotesFileTest extends TestCase {
	private const FILE = __DIR__ . '/../../../../lib/Service/UserMigration/personal-state-manifest-notes.json';

	public function testTheNotesAreTheOnesTheManifestCarried(): void {
		$expected = [
			'Objects are not exported: they belong to the organisation that holds them.',
			'A watch names an object by its uuid; the object itself is not in this export.',
			'Register and schema references are slugs; an import resolves them on the target and creates none.',
			'Views are restored private.',
			'Calendar feed tokens are listed by label, scope and dates; their values are not exported and an import creates none.',
			'Your own notes and timeline entries are an archive to read; an import does not restore them.',
			'Recently opened objects are listed by uuid and moment; an import does not restore them, the target reads its own audit trail.',
			'Your own notification preferences are exported by key; an import restores each one this account has not set itself. Group defaults are not exported.',
		];
		$this->assertSame($expected, NameList::read(self::FILE));
	}
}
