<?php

/**
 * TranslationMapper::rowStatus on the migrated translations table.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Db
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Db;

use OCA\OpenRegister\Db\Translation;
use OCA\OpenRegister\Db\TranslationMapper;
use OCA\OpenRegister\Db\TranslationSlot;
use OCA\OpenRegister\Tests\Support\MigratedSqliteDatabase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Db\TranslationMapper::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[UsesClass(\OCA\OpenRegister\Db\Translation::class)]
#[UsesClass(\OCA\OpenRegister\Db\TranslationSlot::class)]
final class TranslationRowStatusMigratedTest extends TestCase {

	private const TABLE = 'openregister_translations';

	public function testTheStatusOfOneSlotIsReadFromItsOwnRowOnly(): void {
		$database = new MigratedSqliteDatabase($this, [self::TABLE]);
		$database->insert(self::TABLE, ['object_uuid' => 'o-1', 'property' => 'title', 'language' => 'en', 'value' => 'Title', 'status' => Translation::STATUS_APPROVED]);
		$database->insert(self::TABLE, ['object_uuid' => 'o-1', 'property' => 'title', 'language' => 'de', 'value' => 'Titel', 'status' => 'outdated']);
		$database->insert(self::TABLE, ['object_uuid' => 'o-1', 'property' => 'summary', 'language' => 'en', 'value' => 'Summary', 'status' => 'outdated']);
		$database->insert(self::TABLE, ['object_uuid' => 'o-2', 'property' => 'title', 'language' => 'en', 'value' => 'Other', 'status' => 'outdated']);
		$mapper = new TranslationMapper($database->idbConnection());

		$this->assertSame(Translation::STATUS_APPROVED, $mapper->rowStatus(new TranslationSlot('o-1', 'title', 'en')));
		$this->assertSame('outdated', $mapper->rowStatus(new TranslationSlot('o-1', 'title', 'de')));
		$this->assertSame('outdated', $mapper->rowStatus(new TranslationSlot('o-1', 'summary', 'en')));
		$this->assertNull($mapper->rowStatus(new TranslationSlot('o-1', 'title', 'fr')));
		$this->assertNull($mapper->rowStatus(new TranslationSlot('o-3', 'title', 'en')));
	}//end testTheStatusOfOneSlotIsReadFromItsOwnRowOnly()
}//end class
