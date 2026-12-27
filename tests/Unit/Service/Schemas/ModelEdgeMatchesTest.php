<?php

/**
 * ModelEdgeMatches recognises a link already drawn, and drops the second half of an inverse pair.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Schemas
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/schema-diagram/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Schemas;

use OCA\OpenRegister\Service\Schemas\ModelEdgeMatches;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ModelEdgeMatches::class)]
class ModelEdgeMatchesTest extends TestCase {

	/**
	 * @return array<string, mixed>
	 */
	private function edge(string $from, ?string $to, string $property, ?string $inverse = null, ?string $target = null): array {
		// A real edge always carries the reference it was declared with.
		return ['from' => $from, 'to' => $to, 'property' => $property, 'inverse' => $inverse, 'target' => ($target ?? 'ref-' . ($to ?? 'none'))];
	}

	public function testALinkIsDrawnWhenTheSameSourcePropertyAndTargetAreThere(): void {
		$matches = new ModelEdgeMatches();
		$edges = [$this->edge('person', 'order', 'orders')];

		$this->assertTrue($matches->drawn($this->edge('person', 'order', 'orders'), $edges));
		$this->assertFalse($matches->drawn($this->edge('person', 'order', 'invoices'), $edges), 'another property is another link');
		$this->assertFalse($matches->drawn($this->edge('company', 'order', 'orders'), $edges), 'another source is another link');
		$this->assertFalse($matches->drawn($this->edge('person', 'invoice', 'orders'), $edges), 'another target is another link');
	}

	public function testADanglingLinkIsTheSameLinkWhateverItsDeclaredTargetSays(): void {
		$matches = new ModelEdgeMatches();
		$edges = [$this->edge('person', null, 'orders', target: 'nowhere')];

		$this->assertTrue($matches->drawn($this->edge('person', null, 'orders', target: 'nowhere'), $edges));
		$this->assertTrue($matches->drawn($this->edge('person', null, 'orders', target: 'elsewhere'), $edges), 'a property that points nowhere is drawn once');
		$this->assertFalse($matches->drawn($this->edge('person', null, 'invoices', target: 'nowhere'), $edges));
	}

	public function testAResolvedLinkIsNotMatchedByAnotherResolvedTarget(): void {
		$edges = [$this->edge('person', 'order', 'orders', target: 'order-ref')];

		$this->assertTrue((new ModelEdgeMatches())->drawn($this->edge('person', 'order', 'orders', target: 'order-alias'), $edges), 'the same schema reached by another reference is the same link');
		$this->assertFalse((new ModelEdgeMatches())->drawn($this->edge('person', 'invoice', 'orders', target: 'invoice-ref'), $edges));
	}

	public function testTheSecondHalfOfAnInversePairIsDropped(): void {
		$forward = $this->edge('person', 'order', 'orders', inverse: 'customer');
		$back = $this->edge('order', 'person', 'customer', inverse: 'orders');

		$kept = (new ModelEdgeMatches())->withoutInverseTwins([$forward, $back]);

		$this->assertSame([$forward], $kept);
	}

	public function testEdgesThatAreNotTwinsSurviveInOrder(): void {
		$matches = new ModelEdgeMatches();
		$a = $this->edge('person', 'order', 'orders', inverse: 'customer');
		$notInverse = $this->edge('order', 'person', 'owner', inverse: 'orders');
		$unresolved = $this->edge('order', null, 'ref', target: 'x');

		$this->assertSame([$a, $notInverse, $unresolved], $matches->withoutInverseTwins([$a, $notInverse, $unresolved]));
		$this->assertSame([], $matches->withoutInverseTwins([]));
	}
}
