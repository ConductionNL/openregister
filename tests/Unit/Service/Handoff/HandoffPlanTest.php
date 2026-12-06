<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Handoff
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Handoff;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Handoff\HandoffPlan;
use OCA\OpenRegister\Service\Handoff\HandoffRequest;
use OCA\OpenRegister\Service\Handoff\HandoffSourceRef;
use PHPUnit\Framework\TestCase;

/**
 * A handoff plan names its target kind from the entry's targetSemanticType, empty when the entry names none.
 */
class HandoffPlanTest extends TestCase {
	/**
	 * A plan over the given handoff entry.
	 *
	 * @param array $entry The handoff entry.
	 *
	 * @return HandoffPlan
	 */
	private function plan(array $entry): HandoffPlan {
		$source  = new HandoffSourceRef(register: 'woo', schema: 'verzoek', id: 'u-1');
		$request = new HandoffRequest(source: $source, handoffId: 'to-case', deferred: false, correlationId: 'c-1');

		return new HandoffPlan(request: $request, source: new ObjectEntity(), sourceSchema: new Schema(), entry: $entry);
	}//end plan()

	/**
	 * The kind is the entry's target semantic type.
	 *
	 * @return void
	 */
	public function testTheKindIsTheTargetSemanticType(): void {
		$this->assertSame(expected: 'https://schema.org/Case', actual: $this->plan(entry: ['targetSemanticType' => 'https://schema.org/Case'])->kindUri());
	}//end testTheKindIsTheTargetSemanticType()

	/**
	 * An entry without one, or with a null, has an empty kind.
	 *
	 * @return void
	 */
	public function testNoTargetSemanticTypeIsAnEmptyKind(): void {
		$this->assertSame(expected: '', actual: $this->plan(entry: [])->kindUri());
		$this->assertSame(expected: '', actual: $this->plan(entry: ['targetSemanticType' => null])->kindUri());
	}//end testNoTargetSemanticTypeIsAnEmptyKind()
}//end class
