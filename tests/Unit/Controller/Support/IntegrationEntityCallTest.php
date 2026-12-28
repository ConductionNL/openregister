<?php

/**
 * IntegrationEntityCall: one read, update or delete of a linked thing.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use OCA\OpenRegister\Controller\Support\IntegrationEntityCall;
use OCA\OpenRegister\Kernel\Contracts\ObjectRef;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The call carries the object and the linked thing's id, and a payload only when given one.
 *
 * @spec openspec/specs/integration-registry/spec.md
 */
#[CoversClass(IntegrationEntityCall::class)]
final class IntegrationEntityCallTest extends TestCase {

	/**
	 * A read or delete call carries the object and id, and no payload.
	 *
	 * @return void
	 */
	public function testACallCarriesTheObjectAndTheIdWithoutAPayload(): void {
		$ref  = new ObjectRef(register: 'r', schema: 's', id: 'o1');
		$call = new IntegrationEntityCall(ref: $ref, entityId: 'e1');

		$this->assertSame($ref, $call->ref);
		$this->assertSame('e1', $call->entityId);
		$this->assertSame([], $call->payload());
	}//end testACallCarriesTheObjectAndTheIdWithoutAPayload()

	/**
	 * Adding a payload gives a copy with it and leaves the original call without one.
	 *
	 * @return void
	 */
	public function testWithPayloadCopiesTheCall(): void {
		$call    = new IntegrationEntityCall(ref: new ObjectRef(register: 'r', schema: 's', id: 'o1'), entityId: 'e1');
		$updated = $call->withPayload(payload: ['title' => 't']);

		$this->assertNotSame($call, $updated);
		$this->assertSame(['title' => 't'], $updated->payload());
		$this->assertSame('e1', $updated->entityId);
		$this->assertSame($call->ref, $updated->ref);
		$this->assertSame([], $call->payload());
	}//end testWithPayloadCopiesTheCall()
}//end class
