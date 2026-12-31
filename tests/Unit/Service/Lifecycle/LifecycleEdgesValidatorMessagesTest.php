<?php

/**
 * Characterisation of the messages LifecycleEdgesValidator gives a malformed `edges` block:
 * one per malformed key, in the order schema, list, match, where, matchIfEmpty.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Lifecycle
 *
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Lifecycle;

use OCA\OpenRegister\Service\Lifecycle\LifecycleEdgesValidator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Lifecycle\LifecycleEdgesValidator::class)]
#[UsesClass(\OCA\OpenRegister\Service\Lifecycle\LifecycleEdgesOptionsCheck::class)]
final class LifecycleEdgesValidatorMessagesTest extends TestCase {

	/**
	 * Every malformed map key is named, in check order; an empty `where` passes, an empty `match` does not.
	 *
	 * @return void
	 */
	public function testEveryMalformedKeyIsNamedInOrder(): void {
		$edges = [
			'matchIfEmpty' => ['standaard'],
			'where'        => ['a' => ['b']],
			'match'        => [],
			'list'         => ['transitions'],
			'schema'       => 12,
		];

		$messages = $this->malformedMessages(edges: $edges);

		$this->assertSame(
			expected: [
				'x-openregister-lifecycle.edges.schema must be a string.',
				'x-openregister-lifecycle.edges.list must be a string.',
				'x-openregister-lifecycle.edges.match must map definition properties to object property names.',
				'x-openregister-lifecycle.edges.where must map definition properties to constant values.',
				'x-openregister-lifecycle.edges.matchIfEmpty must map definition properties to constant values.',
			],
			actual: $messages
		);
	}//end testEveryMalformedKeyIsNamedInOrder()

	/**
	 * An empty `where` and `matchIfEmpty` are well-formed maps.
	 *
	 * @return void
	 */
	public function testEmptyScalarMapsAreAccepted(): void {
		$edges = ['schema' => 'workflowTemplate', 'list' => 'transitions', 'match' => ['a' => 'b'], 'where' => [], 'matchIfEmpty' => []];

		$this->assertSame(expected: [], actual: $this->malformedMessages(edges: $edges));
	}//end testEmptyScalarMapsAreAccepted()

	/**
	 * The messages of the `lifecycle-edges-malformed` errors for an annotation with these edges.
	 *
	 * @param array<string, mixed> $edges The edges block.
	 *
	 * @return list<string>
	 */
	private function malformedMessages(array $edges): array {
		$errors = (new LifecycleEdgesValidator())->validate(annotation: ['field' => 'status', 'edges' => $edges]);
		$malformed = array_filter($errors, static fn (array $error): bool => $error['code'] === 'lifecycle-edges-malformed');

		return array_values(array_column($malformed, 'message'));
	}//end malformedMessages()
}//end class
