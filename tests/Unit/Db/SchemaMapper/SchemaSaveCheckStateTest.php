<?php

/**
 * Unit tests for SchemaSaveCheckState: what the declaration checks of a schema save read and write.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db\SchemaMapper
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\SchemaMapper;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper\SchemaSaveCheckState;
use PHPUnit\Framework\TestCase;

/**
 * A fresh state refuses unlinkable actions and knows no save; each save starts its own list.
 */
class SchemaSaveCheckStateTest extends TestCase {

	public function testAFreshStateRefusesAndHasNoSave(): void {
		$state = new SchemaSaveCheckState();

		$this->assertFalse($state->warnUnlinkable);
		$this->assertNull($state->discarded);
		$this->assertNull($state->stored);
		$this->assertNull($state->contributed);
	}//end testAFreshStateRefusesAndHasNoSave()

	public function testWarnFromNowReportsTheEarlierSetting(): void {
		$state = new SchemaSaveCheckState();

		$this->assertFalse($state->warnFromNow());
		$this->assertTrue($state->warnUnlinkable);
		$this->assertTrue($state->warnFromNow());
		$this->assertTrue($state->warnUnlinkable);
	}//end testWarnFromNowReportsTheEarlierSetting()

	public function testEachSaveStartsAnEmptyList(): void {
		$state  = new SchemaSaveCheckState();
		$schema = new Schema();
		$schema->setSlug('caseish');

		$first = $state->startSave();
		$first->record(family: 'configuration', schema: $schema, errors: [['message' => 'dropped']]);
		$this->assertCount(1, $state->discarded->all());

		$second = $state->startSave();
		$this->assertNotSame($first, $second);
		$this->assertSame($second, $state->discarded);
		$this->assertSame([], $state->discarded->all());
	}//end testEachSaveStartsAnEmptyList()
}//end class
