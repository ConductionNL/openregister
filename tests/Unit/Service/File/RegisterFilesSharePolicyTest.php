<?php

/**
 * The widening check behind a register's opt-in share into Files (#4473).
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\File;

use OCA\OpenRegister\Service\File\RegisterFilesSharePolicy;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(RegisterFilesSharePolicy::class)]
class RegisterFilesSharePolicyTest extends TestCase {

	private const READ = ['group' => 'team', 'permission' => 'read'];

	private const EDIT = ['group' => 'team', 'permission' => 'edit'];

	/**
	 * The setting is read from the register's configuration, and off unless well formed.
	 *
	 * @return void
	 */
	public function testSettingOf(): void {
		$this->assertSame(self::READ, (new RegisterFilesSharePolicy())->settingOf(['filesShare' => ['group' => 'team']]));
		$this->assertSame(self::EDIT, (new RegisterFilesSharePolicy())->settingOf(['filesShare' => ['group' => ' team ', 'permission' => 'edit']]));
		$this->assertNull((new RegisterFilesSharePolicy())->settingOf([]));
		$this->assertNull((new RegisterFilesSharePolicy())->settingOf(['filesShare' => true]));
		$this->assertNull((new RegisterFilesSharePolicy())->settingOf(['filesShare' => ['group' => '']]));
		$this->assertNull((new RegisterFilesSharePolicy())->settingOf(['filesShare' => ['group' => 'team', 'permission' => 'admin']]));
	}//end testSettingOf()

	/**
	 * Blocks that grant the group read without a condition.
	 *
	 * @return array<string, array{0: array<string, mixed>}>
	 */
	public static function coveringBlocks(): array {
		return [
			'public opt-in'           => [['public' => true]],
			'the group'               => [['read' => ['team']]],
			'authenticated'           => [['read' => ['authenticated']]],
			'public entry'            => [['read' => ['public']]],
			'group object, no match'  => [['read' => [['group' => 'team']]]],
			'among others'            => [['read' => ['other', 'team']]],
		];
	}//end coveringBlocks()

	/**
	 * A schema that grants the group read without a condition lets a read-only share exist.
	 *
	 * @param array<string, mixed> $block The schema's authorization block.
	 *
	 * @return void
	 */
	#[DataProvider('coveringBlocks')]
	public function testAnUnconditionalGrantAllowsTheShare(array $block): void {
		$this->assertSame([], (new RegisterFilesSharePolicy())->refusals(self::READ, ['cases' => $block], false));
	}//end testAnUnconditionalGrantAllowsTheShare()

	/**
	 * Blocks that do not prove the group may read every object.
	 *
	 * @return array<string, array{0: array<string, mixed>|null}>
	 */
	public static function refusingBlocks(): array {
		return [
			'no block'               => [null],
			'empty block'            => [[]],
			'no read rule'           => [['update' => ['team']]],
			'other group only'       => [['read' => ['other']]],
			'match condition'        => [['read' => [['group' => 'team', 'match' => ['status' => 'open']]]]],
			'everyone with a match'  => [['read' => [['group' => 'authenticated', 'match' => ['@self.owner' => '$userId']]]]],
			'public set but not true' => [['public' => 'yes', 'read' => ['other']]],
		];
	}//end refusingBlocks()

	/**
	 * A schema whose rules do not cover the group refuses the share, naming the schema.
	 *
	 * @param array<string, mixed>|null $block The schema's authorization block.
	 *
	 * @return void
	 */
	#[DataProvider('refusingBlocks')]
	public function testAnythingLessRefusesTheShare(?array $block): void {
		$refusals = (new RegisterFilesSharePolicy())->refusals(self::READ, ['open' => ['read' => ['team']], 'cases' => $block], false);
		$this->assertSame(['schema cases does not grant read to team without a condition'], $refusals);
	}//end testAnythingLessRefusesTheShare()

	/**
	 * An edit share also needs an unconditional update grant.
	 *
	 * @return void
	 */
	public function testAnEditShareNeedsUpdateToo(): void {
		$this->assertSame(
			['schema cases does not grant update to team without a condition'],
			(new RegisterFilesSharePolicy())->refusals(self::EDIT, ['cases' => ['read' => ['team']]], false)
		);
		$this->assertSame([], (new RegisterFilesSharePolicy())->refusals(self::EDIT, ['cases' => ['read' => ['team'], 'update' => ['team']]], false));
	}//end testAnEditShareNeedsUpdateToo()

	/**
	 * Multitenancy and a register without schemas refuse outright.
	 *
	 * @return void
	 */
	public function testMultitenancyAndNoSchemasRefuse(): void {
		$this->assertCount(1, (new RegisterFilesSharePolicy())->refusals(self::READ, ['cases' => ['public' => true]], true));
		$this->assertCount(1, (new RegisterFilesSharePolicy())->refusals(self::READ, [], false));
	}//end testMultitenancyAndNoSchemasRefuse()
}//end class
