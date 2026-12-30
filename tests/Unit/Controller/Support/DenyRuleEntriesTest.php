<?php

/**
 * Unit test for DenyRuleEntries.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use OCA\OpenRegister\Controller\Support\DenyRuleEntries;
use OCA\OpenRegister\Service\Rbac\DenyResolverInterface;
use OCA\OpenRegister\Service\Rbac\PermissionCatalogueInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * One authorization block's deny rules, flattened into deny preview entries.
 */
#[CoversClass(\OCA\OpenRegister\Controller\Support\DenyRuleEntries::class)]
class DenyRuleEntriesTest extends TestCase {

	/**
	 * The deny grammar's reader.
	 *
	 * @var DenyResolverInterface&MockObject
	 */
	private DenyResolverInterface&MockObject $resolver;

	/**
	 * The entries under test.
	 *
	 * @var DenyRuleEntries
	 */
	private DenyRuleEntries $entries;

	/**
	 * Where the block lives.
	 *
	 * @var array{level: string, subject: string}
	 */
	private array $origin = ['level' => 'schema', 'subject' => 'cases'];

	protected function setUp(): void {
		$this->resolver = $this->createMock(DenyResolverInterface::class);
		$catalogue      = $this->createMock(PermissionCatalogueInterface::class);
		$catalogue->method('isGrantable')->willReturnCallback(fn (string $verb): bool => $verb !== 'publish');
		$this->entries = new DenyRuleEntries($this->resolver, $catalogue);
	}

	private function block(array $deny): void {
		$this->resolver->method('denyBlock')->with(['deny' => 'as written'])->willReturn($deny);
	}

	public function testABareNameIsAnUnconditionalEntryForItsVerb(): void {
		$this->block(['read' => ['guests']]);
		$this->assertSame(
			[[
				'level' => 'schema', 'subject' => 'cases', 'action' => 'read',
				'principal' => 'guests', 'conditional' => false, 'match' => null, 'declared' => true,
			]],
			$this->entries->of(['deny' => 'as written'], $this->origin)
		);
	}

	public function testAnObjectEntryWithAMatchIsConditionalAndKeepsTheClause(): void {
		$this->block(['update' => [['group' => 'clerks', 'match' => ['status' => 'closed']]]]);
		$entry = $this->entries->of(['deny' => 'as written'], $this->origin)[0];
		$this->assertSame('clerks', $entry['principal']);
		$this->assertTrue($entry['conditional']);
		$this->assertSame(['status' => 'closed'], $entry['match']);
	}

	public function testThePrincipalFollowsKeyPrecedenceAndSkipsEmptyNames(): void {
		$this->block(['delete' => [['principal' => '', 'group' => 'g', 'role' => 'r', 'user' => 'u'], ['user' => 'u'], ['other' => 'x']]]);
		$this->assertSame(['g', 'u', null], array_column($this->entries->of(['deny' => 'as written'], $this->origin), 'principal'));
	}

	public function testAnUndeclaredVerbIsMarked(): void {
		$this->block(['publish' => ['editors']]);
		$this->assertFalse($this->entries->of(['deny' => 'as written'], $this->origin)[0]['declared']);
	}

	public function testMalformedVerbsAndListsAreSkippedAndOrderIsKept(): void {
		$this->block([0 => ['x'], 'read' => 'not a list', 'create' => ['a', 'b'], 'update' => [42]]);
		$entries = $this->entries->of(['deny' => 'as written'], $this->origin);
		$this->assertSame(['create', 'create', 'update'], array_column($entries, 'action'));
		$this->assertSame(['a', 'b', null], array_column($entries, 'principal'));
		$this->assertNull($entries[2]['match']);
	}

	public function testAnEmptyBlockGivesNoEntries(): void {
		$this->resolver->method('denyBlock')->with(null)->willReturn([]);
		$this->assertSame([], $this->entries->of(null, $this->origin));
	}
}
