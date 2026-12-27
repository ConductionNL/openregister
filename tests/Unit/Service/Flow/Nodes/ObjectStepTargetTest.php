<?php

/**
 * ObjectStepTarget: which object a note or follow step writes on, read from an item.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Flow\Nodes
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

namespace OCA\OpenRegister\Tests\Unit\Service\Flow\Nodes;

use OCA\OpenRegister\Service\Flow\FlowItems;
use OCA\OpenRegister\Service\Flow\Nodes\ObjectStepTarget;
use PHPUnit\Framework\TestCase;

/**
 * @spec openspec/changes/flow-engine-sync-readiness/specs/flow-object-notes-and-follows/spec.md#requirement-an-object-note-step-writes-a-note-on-the-object-of-each-item-g-or5
 */
class ObjectStepTargetTest extends TestCase {

	public function testJsonOfReadsTheItemsRecordOrNothing(): void {
		$this->assertSame(['a' => 1], ObjectStepTarget::jsonOf([FlowItems::JSON => ['a' => 1]]));
		$this->assertSame([], ObjectStepTarget::jsonOf([FlowItems::JSON => 'text']));
		$this->assertSame([], ObjectStepTarget::jsonOf([]));
		$this->assertSame([], ObjectStepTarget::jsonOf('item'));
	}

	public function testAConfiguredTemplateWinsOverTheRecordsOwnUuid(): void {
		$json = ['uuid' => 'own', 'case' => ['id' => ' c-1 ']];

		$this->assertSame('c-1', ObjectStepTarget::uuidOf($json, '{{ case.id }}'));
	}

	public function testWithoutATemplateTheRecordsUuidThenItsEnvelopeIdIsUsed(): void {
		$this->assertSame('own', ObjectStepTarget::uuidOf(['uuid' => ' own ', '@self' => ['id' => 'env']], '  '));
		$this->assertSame('env', ObjectStepTarget::uuidOf(['uuid' => '', '@self' => ['id' => ' env ']], null));
		$this->assertSame('', ObjectStepTarget::uuidOf(['@self' => ['id' => ['x']]], null));
		$this->assertSame('', ObjectStepTarget::uuidOf(['@self' => 'env'], null));
		$this->assertSame('', ObjectStepTarget::uuidOf([], null));
	}

	public function testRenderedAnswersOnlyAScalarAsTrimmedText(): void {
		$this->assertSame('5', ObjectStepTarget::rendered('{{ n }}', ['n' => 5]));
		$this->assertSame('', ObjectStepTarget::rendered('{{ list }}', ['list' => [1]]));
		$this->assertSame('', ObjectStepTarget::rendered(['{{ n }}'], ['n' => 5]));
	}
}
