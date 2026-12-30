<?php

/**
 * Which `read` entries of an authorization block ReadRuleResolver tries, in order.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/audit-trail-immutable/spec.md#requirement-a-read-entry-names-the-access-rule-that-let-the-reader-see-the-object
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

namespace OCA\OpenRegister\Tests\Unit\Service\Audit;

use OCA\OpenRegister\Service\Audit\ReadRuleResolver;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

#[CoversClass(\OCA\OpenRegister\Service\Audit\ReadRuleResolver::class)]
#[CoversClass(\OCA\OpenRegister\Service\Audit\ReadRuleRequests::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\McpScope::class)]
final class ReadRuleResolverRuleEntriesTest extends TestCase {

	/**
	 * The blocks and the entries each yields.
	 *
	 * @return array<string, array{0: array<string, mixed>|null, 1: array<int|string, mixed>}>
	 */
	public static function blocks(): array {
		return [
			'no block'             => [null, []],
			'no read entries'      => [['update' => ['editors']], []],
			'read is not a list'   => [['read' => 'editors'], []],
			'empty read'           => [['read' => []], []],
			'public block'         => [['public' => true, 'read' => ['editors']], []],
			'public not true'      => [['public' => 'yes', 'read' => ['editors']], ['editors']],
			'strings and objects'  => [['read' => ['editors', ['group' => 'x', 'match' => []]]], ['editors', ['group' => 'x', 'match' => []]]],
			'other values dropped' => [['read' => [1, 'editors', null, true]], [1 => 'editors']],
		];
	}//end blocks()

	/**
	 * A block yields its string and object entries, keys kept, and nothing when public.
	 *
	 * @param array<string, mixed>|null $authorization The block.
	 * @param array<int|string, mixed>  $expected      The entries.
	 *
	 * @return void
	 */
	#[DataProvider('blocks')]
	public function testRuleEntries(?array $authorization, array $expected): void {
		$method = new ReflectionMethod(ReadRuleResolver::class, 'ruleEntries');

		$this->assertSame($expected, $method->invoke(null, $authorization));
	}//end testRuleEntries()
}//end class
