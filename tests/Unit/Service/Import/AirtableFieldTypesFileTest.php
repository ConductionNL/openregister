<?php

/**
 * The field-type tables AirtableBaseReader reads from airtable-field-types.json.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Import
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

namespace OCA\OpenRegister\Tests\Unit\Service\Import;

use OCA\OpenRegister\Service\Import\BaseColumn;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * Computed types are a list of names, every mapped type reads as one of BaseColumn's neutral
 * types, and no computed type is also mapped.
 */
#[CoversNothing]
class AirtableFieldTypesFileTest extends TestCase {
	private const FILE = __DIR__ . '/../../../../lib/Service/Import/airtable-field-types.json';

	private function tables(): array {
		return json_decode((string) file_get_contents(self::FILE), true, 3, JSON_THROW_ON_ERROR);
	}

	public function testTheFileHoldsTheTwoTables(): void {
		$this->assertSame(['computed', 'types'], array_keys($this->tables()));
	}

	public function testComputedTypesAreAListOfNames(): void {
		$computed = $this->tables()['computed'];
		$this->assertTrue(array_is_list($computed));
		$this->assertContains('formula', $computed);
		$this->assertContains('rollup', $computed);
		$this->assertSame(count($computed), count(array_unique($computed)));
	}

	public function testEveryMappedTypeIsANeutralBaseColumnType(): void {
		$neutral = array_filter(
			(new ReflectionClass(BaseColumn::class))->getConstants(),
			static fn (string $name): bool => str_starts_with($name, 'TYPE_'),
			ARRAY_FILTER_USE_KEY
		);
		foreach ($this->tables()['types'] as $airtable => $type) {
			$this->assertContains($type, $neutral, $airtable);
		}

		$this->assertSame(BaseColumn::TYPE_FILE, $this->tables()['types']['multipleAttachments']);
		$this->assertSame(BaseColumn::TYPE_DATETIME, $this->tables()['types']['dateTime']);
	}

	public function testNoComputedTypeIsAlsoMapped(): void {
		$tables = $this->tables();
		$this->assertSame([], array_intersect($tables['computed'], array_keys($tables['types'])));
	}
}
