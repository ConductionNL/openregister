<?php

/**
 * Unit tests for MagicWriteState and the mapper's use of it.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\MagicMapper\MagicWriteState;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;

/**
 * A fresh write state reports no write, and a mapper built without its constructor still has one.
 *
 * @spec openspec/specs/object-events/spec.md
 */
#[CoversClass(\OCA\OpenRegister\Db\MagicMapper\MagicWriteState::class)]
class MagicWriteStateTest extends TestCase {

	public function testAFreshStateReportsNoWriteAndHoldsNothingBack(): void {
		$state = new MagicWriteState();

		$this->assertSame('', $state->lastWriteAction);
		$this->assertNull($state->replacedByLastInsert);
		$this->assertFalse($state->deferNextAnnouncement);
		$this->assertFalse($state->holdThisInsert);
		$this->assertSame([], $state->deferredInsertAnnouncements);
		$this->assertSame([], $state->liveRowOnlyWrites);
	}//end testAFreshStateReportsNoWriteAndHoldsNothingBack()

	public function testTheMapperMakesOneStateOnFirstUseAndReportsItsLastWrite(): void {
		$mapper = (new ReflectionClass(MagicMapper::class))->newInstanceWithoutConstructor();
		$read   = new ReflectionMethod(MagicMapper::class, 'writeState');

		$state = $read->invoke($mapper);
		$state->lastWriteAction = 'update';

		$this->assertSame($state, $read->invoke($mapper));
		$this->assertSame('update', $mapper->getLastWriteAction());
	}//end testTheMapperMakesOneStateOnFirstUseAndReportsItsLastWrite()
}//end class
