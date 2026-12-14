<?php

/**
 * Tail test for MagicRelationsTable: relations the driver already decoded are used as they are.
 *
 * A driver that hands the relations column back as a list (not as JSON text)
 * is read as that list: the new UUID is added to it and nothing already held
 * is lost.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/magic-table-columns/spec.md
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit mock helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

use OCA\OpenRegister\Db\MagicMapper\MagicRelationsTable;
use OCA\OpenRegister\Tests\Unit\Db\Support\RecordsQueries;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(MagicRelationsTable::class)]
final class MagicRelationsTableDecodedTailTest extends TestCase {
	use RecordsQueries;

	public function testRelationsAlreadyDecodedAreExtended(): void {
		$this->rowSets          = [[['_relations' => ['a', 'b']]]];
		$this->statementResults = [1];

		$this->assertSame(1, (new MagicRelationsTable($this->recordingConnection(), 'openregister_table_42_72'))->append('target', 'saved'));
		$this->assertSame("set(_relations, '[\"a\",\"b\",\"saved\"]')", $this->queries[1][1]);
	}
}
