<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Direct tests for value-object methods no test named: GroupRuleRequest
 * (public opt-in only for a literal true; the match envelope carries the
 * object's organisation in @self), DeletionTarget cache ids (numeric only),
 * ListedSeed::seedKey (only for an app-shipped seed) and CascadeRestorePlan
 * (items by class, the public plan with skipped classes and the forbidden
 * summary per schema; a uuid only for a visible item).
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Support;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Configuration\ListedSeed;
use OCA\OpenRegister\Service\Deletion\CascadeRestoreItem;
use OCA\OpenRegister\Service\Deletion\CascadeRestoreSubject;
use OCA\OpenRegister\Service\Deletion\CascadeRelink;
use OCA\OpenRegister\Service\Deletion\CascadeRestorePlan;
use OCA\OpenRegister\Service\Object\DeletionTarget;
use OCA\OpenRegister\Service\Object\GroupRuleRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Object\GroupRuleRequest::class)]
#[CoversClass(\OCA\OpenRegister\Service\Object\DeletionTarget::class)]
#[CoversClass(\OCA\OpenRegister\Service\Configuration\ListedSeed::class)]
#[CoversClass(\OCA\OpenRegister\Service\Deletion\CascadeRestorePlan::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Service\Deletion\CascadeRestoreItem::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Service\Deletion\CascadeRelink::class)]
#[UsesClass(\OCA\OpenRegister\Service\Deletion\CascadeRestoreSubject::class)]
final class RequestAndPlanObjectsTest extends TestCase {

	public function testPublicOptInIsALiteralTrue(): void {
		$this->assertTrue((new GroupRuleRequest(['public' => true], 'read'))->publicOptIn());
		foreach ([null, [], ['public' => 'true'], ['public' => 1], ['public' => false]] as $authorization) {
			$this->assertFalse((new GroupRuleRequest($authorization, 'read'))->publicOptIn(), var_export($authorization, true));
		}
	}

	public function testMatchEnvelope(): void {
		$request = (new GroupRuleRequest(null, 'update'))
			->forGroup('auditors', 'auditors')
			->forUser('sanne', 'owner');

		$this->assertSame([], $request->matchEnvelope());
		$this->assertSame(['name' => 'x'], $request->onObject(['name' => 'x'], null)->matchEnvelope());
		$this->assertSame(
			['name' => 'x', '@self' => ['owner' => 'o', 'organisation' => 'org-2']],
			$request->onObject(['name' => 'x', '@self' => ['owner' => 'o', 'organisation' => 'org-1']], 'org-2')->matchEnvelope()
		);
		$this->assertSame(['@self' => ['organisation' => 'org-3']], $request->onObject(null, 'org-3')->matchEnvelope());
		$this->assertSame('auditors', $request->groupId);
		$this->assertSame('owner', $request->objectOwner);
	}

	public function testDeletionTargetCacheIdsAreNumericOnly(): void {
		$object = new ObjectEntity();
		$object->setRegister('12');
		$object->setSchema('cases');
		$target = new DeletionTarget($object, null, null);

		$this->assertSame(12, $target->registerCacheId());
		$this->assertNull($target->schemaCacheId());
		$this->assertNull((new DeletionTarget(new ObjectEntity(), null, null))->registerCacheId());
	}

	public function testSeedKeyOnlyForAnAppShippedSeed(): void {
		$register = new Register();
		$register->setId(3);
		$schema = new Schema();
		$schema->setId(8);

		$this->assertSame('3/8/intake', (new ListedSeed($register, $schema, ['slug' => 'intake', 'appId' => 'dossiq', 'user' => null]))->seedKey());
		$this->assertNull((new ListedSeed($register, $schema, ['slug' => 'intake', 'appId' => null, 'user' => null]))->seedKey());
		$this->assertNull((new ListedSeed($register, $schema, ['slug' => 'intake', 'appId' => '', 'user' => null]))->seedKey());
	}

	private function plan(): CascadeRestorePlan {
		return new CascadeRestorePlan('root-uuid', true, [
			new CascadeRestoreItem('restore', 'cascade', new CascadeRestoreSubject('a', 'task', true)),
			new CascadeRestoreItem('relink', 'pointer', new CascadeRestoreSubject('b', 'note', false), new CascadeRelink('case')),
			new CascadeRestoreItem('forbidden', 'no right', new CascadeRestoreSubject('c', 'secret')),
			new CascadeRestoreItem('forbidden', 'no right', new CascadeRestoreSubject('d', 'secret')),
			new CascadeRestoreItem('forbidden', 'no right', new CascadeRestoreSubject('e')),
			new CascadeRestoreItem('gone', 'purged', new CascadeRestoreSubject('f', 'task', true)),
			new CascadeRestoreItem('restore', 'cascade', new CascadeRestoreSubject('g', 'task')),
		]);
	}

	public function testItemsByClass(): void {
		$plan = $this->plan();

		$this->assertSame(['a', 'g'], array_map(static fn (CascadeRestoreItem $item): string => $item->subject->uuid, $plan->ofClass('restore')));
		$this->assertSame([], $plan->ofClass('already'));
		$this->assertTrue($plan->isForbidden());
		$this->assertFalse((new CascadeRestorePlan('r', false, []))->isForbidden());
		$this->assertSame(
			[['uuid' => 'a', 'reason' => 'cascade', 'schema' => 'task'], ['reason' => 'cascade', 'schema' => 'task']],
			$plan->publicItems('restore')
		);
	}

	public function testThePublicPlan(): void {
		$this->assertSame(
			[
				'root' => 'root-uuid',
				'cascadeKnown' => true,
				'restore' => [['uuid' => 'a', 'reason' => 'cascade', 'schema' => 'task'], ['reason' => 'cascade', 'schema' => 'task']],
				'relink' => [['reason' => 'pointer', 'schema' => 'note', 'property' => 'case']],
				'changed' => [],
				'gone' => [['uuid' => 'f', 'reason' => 'purged', 'schema' => 'task']],
				'already' => [],
				'forbidden' => ['count' => 3, 'schemas' => ['secret' => 2, 'unknown' => 1]],
			],
			$this->plan()->toArray()
		);
	}
}
