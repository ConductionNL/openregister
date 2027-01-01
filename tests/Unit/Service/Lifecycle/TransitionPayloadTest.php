<?php

/**
 * TransitionPayloadTest: the payload of a matched transition, its copy and its condition scope.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Lifecycle;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\Lifecycle\TransitionPayload;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(TransitionPayload::class)]
class TransitionPayloadTest extends TestCase {

	public function testTheScopePreviousReadsTheOldPayload(): void {
		$payload = new TransitionPayload(transition: 'approve', objectData: ['status' => 'approved'], previousData: ['status' => 'draft']);

		$this->assertSame(['status' => 'draft'], $payload->scope(scope: 'previous'));
	}//end testTheScopePreviousReadsTheOldPayload()

	public function testAnyOtherScopeReadsTheNewPayload(): void {
		$payload = new TransitionPayload(transition: 'approve', objectData: ['status' => 'approved'], previousData: ['status' => 'draft']);

		$this->assertSame(['status' => 'approved'], $payload->scope(scope: 'self'));
		$this->assertSame(['status' => 'approved'], $payload->scope(scope: 'anything'));
	}//end testAnyOtherScopeReadsTheNewPayload()

	public function testAnActionResultIsACopyAndTheOriginalStaysAsItWas(): void {
		$entity   = new ObjectEntity();
		$original = new TransitionPayload(transition: 'approve', objectData: ['a' => 1], previousData: ['a' => 0], object: $entity);

		$copy = $original->withObjectData(objectData: ['a' => 2]);

		$this->assertNotSame($original, $copy);
		$this->assertSame(['a' => 1], $original->objectData);
		$this->assertSame(['a' => 2], $copy->objectData);
		$this->assertSame('approve', $copy->transition);
		$this->assertSame(['a' => 0], $copy->previousData);
		$this->assertSame($entity, $copy->object);
	}//end testAnActionResultIsACopyAndTheOriginalStaysAsItWas()
}//end class
