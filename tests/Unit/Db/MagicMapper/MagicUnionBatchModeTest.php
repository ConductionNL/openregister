<?php

/**
 * Tests for MagicUnionBatchMode and how MagicUnionBatch reads it.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Db\MagicMapper
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\MagicMapper\MagicUnionBatch;
use OCA\OpenRegister\Db\MagicMapper\MagicUnionBatchMode;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(MagicUnionBatchMode::class)]
#[CoversClass(MagicUnionBatch::class)]
final class MagicUnionBatchModeTest extends TestCase {

	/**
	 * Without a mode a batch neither counts its total nor pages on keys only.
	 *
	 * @return void
	 */
	public function testABatchWithoutAModeDoesNeither(): void {
		$batch = new MagicUnionBatch(query: ['_limit' => 5], registerSchemaPairs: [['r', 's']]);

		$this->assertFalse($batch->withTotal);
		$this->assertFalse($batch->pageKeysOnly);
		$this->assertSame(['_limit' => 5], $batch->query);
		$this->assertSame([['r', 's']], $batch->registerSchemaPairs);
		$this->assertSame([], $batch->textColumns);
	}//end testABatchWithoutAModeDoesNeither()

	/**
	 * A batch takes each flag from its mode, independently.
	 *
	 * @return void
	 */
	public function testABatchTakesEachFlagFromItsMode(): void {
		$total = new MagicUnionBatch(query: [], registerSchemaPairs: [], mode: new MagicUnionBatchMode(withTotal: true));
		$keys  = new MagicUnionBatch(query: [], registerSchemaPairs: [], textColumns: ['title'], mode: new MagicUnionBatchMode(pageKeysOnly: true));

		$this->assertTrue($total->withTotal);
		$this->assertFalse($total->pageKeysOnly);
		$this->assertFalse($keys->withTotal);
		$this->assertTrue($keys->pageKeysOnly);
		$this->assertSame(['title'], $keys->textColumns);
	}//end testABatchTakesEachFlagFromItsMode()
}//end class
