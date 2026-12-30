<?php

/**
 * Unit tests for ExportReadRowGrants: which `read` entries count as a row
 * grant the principal holds, and when none is held at all.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Export
 *
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/authorization-rbac/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Export;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Export\ExportReadRowGrants;
use OCA\OpenRegister\Service\Object\DenialQuestion;
use OCA\OpenRegister\Service\Object\PermissionHandler;
use OCP\IGroupManager;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

final class ExportReadRowGrantsTest extends TestCase {
	private const MATCH = ['userId' => '$userId'];

	/**
	 * The questions the deny pass was asked.
	 *
	 * @var array<int, DenialQuestion>
	 */
	private array $denialQuestions = [];

	/**
	 * A reader over the given `read` block.
	 *
	 * @param array<string, mixed>|null $authorization The resolved block.
	 * @param array<int, string>        $memberOf      The principal's groups.
	 * @param array<string, mixed>|null $denial        What the deny pass answers.
	 * @param bool                      $resolves      Whether the block resolves.
	 *
	 * @return ExportReadRowGrants The reader under test.
	 */
	private function reader(?array $authorization, array $memberOf = [], ?array $denial = null, bool $resolves = true): ExportReadRowGrants {
		$this->denialQuestions = [];

		$groups = $this->createMock(IGroupManager::class);
		$groups->method('isInGroup')->willReturnCallback(
			static fn (string $uid, string $group): bool => in_array($group, $memberOf, true)
		);

		$permissions = $this->createMock(PermissionHandler::class);
		if ($resolves === true) {
			$permissions->method('resolveAuthorization')->willReturn($authorization);
		} else {
			$permissions->method('resolveAuthorization')->willThrowException(new \RuntimeException('unreadable'));
		}

		$permissions->method('getAuthorizedGroups')->willReturnCallback(
			static fn (?array $block, string $action): array => ($block[$action] ?? [])
		);
		$permissions->method('enforcedDenialFor')->willReturnCallback(
			function (DenialQuestion $question) use ($denial): ?array {
				$this->denialQuestions[] = $question;

				return $denial;
			}
		);

		return new ExportReadRowGrants($permissions, $groups, new NullLogger());
	}//end reader()

	private function schema(): Schema {
		$schema = new Schema();
		$schema->setId(7);
		$schema->setSlug('expense');

		return $schema;
	}//end schema()

	/**
	 * @return array<string, array{0: array<int, mixed>, 1: array<int, string>, 2: bool}>
	 */
	public static function entries(): array {
		return [
			'authenticated row grant'       => [[['group' => 'authenticated', 'match' => self::MATCH]], [], true],
			'public row grant'              => [[['group' => 'public', 'match' => self::MATCH]], [], true],
			'row grant of a member group'   => [[['group' => 'finance', 'match' => self::MATCH]], ['finance'], true],
			'row grant of another group'    => [[['group' => 'finance', 'match' => self::MATCH]], ['sales'], false],
			'user override naming them'     => [[['user' => 'employee-1', 'match' => self::MATCH]], [], true],
			'user override naming another'  => [[['user' => 'employee-2', 'match' => self::MATCH]], [], false],
			'unconditional grant'           => [[['group' => 'authenticated']], [], false],
			'empty match'                   => [[['group' => 'authenticated', 'match' => []]], [], false],
			'plain group name'              => [['authenticated'], [], false],
			'empty group'                   => [[['group' => '', 'match' => self::MATCH]], [], false],
			'non-string group'              => [[['group' => 5, 'match' => self::MATCH]], [], false],
			'no read entries'               => [[], [], false],
			'second entry is the row grant' => [
				[['group' => 'sales', 'match' => self::MATCH], ['group' => 'authenticated', 'match' => self::MATCH]],
				[],
				true,
			],
		];
	}//end entries()

	/**
	 * @param array<int, mixed>  $read     The `read` entries.
	 * @param array<int, string> $memberOf The principal's groups.
	 * @param bool               $held     Whether a row grant is held.
	 *
	 * @return void
	 */
	#[DataProvider('entries')]
	public function testRowGrantHeldOnlyWhenAMatchEntryNamesThePrincipal(array $read, array $memberOf, bool $held): void {
		$reader = $this->reader(authorization: ['read' => $read], memberOf: $memberOf);

		$this->assertSame($held, $reader->heldBy($this->schema(), 'employee-1'));
	}//end testRowGrantHeldOnlyWhenAMatchEntryNamesThePrincipal()

	public function testEnforcedDenyOnReadHoldsNothing(): void {
		$reader = $this->reader(
			authorization: ['read' => [['group' => 'authenticated', 'match' => self::MATCH]]],
			denial: ['rule' => 'deny']
		);

		$this->assertFalse($reader->heldBy($this->schema(), 'employee-1'));
		$this->assertCount(1, $this->denialQuestions);
		$this->assertSame('read', $this->denialQuestions[0]->action);
	}//end testEnforcedDenyOnReadHoldsNothing()

	public function testUnreadableRuleHoldsNothing(): void {
		$reader = $this->reader(authorization: null, resolves: false);

		$this->assertFalse($reader->heldBy($this->schema(), 'employee-1'));
		$this->assertSame([], $this->denialQuestions);
	}//end testUnreadableRuleHoldsNothing()
}//end class
