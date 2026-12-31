<?php

/**
 * Who a draft is kept from: one rule for every explicit guard.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/form-destination/spec.md#requirement-a-draft-must-not-be-changed-by-somebody-who-cannot-read-it
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Object\DraftCaller;
use OCA\OpenRegister\Service\Object\DraftCallerRule;
use OCA\OpenRegister\Service\Object\DraftSubject;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Owner, administrator, system caller, anonymous caller.
 */
#[CoversClass(\OCA\OpenRegister\Service\Object\DraftCallerRule::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\DraftStatusPolicy::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Service\AnonymousEvaluationContext::class)]
#[UsesClass(\OCA\OpenRegister\Service\SystemOperationContext::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\ConfigurationEntryRules::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\ConfigurationValidator::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\ConfigurationValueRules::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\DraftCaller::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\DraftSubject::class)]
class DraftCallerRuleTest extends TestCase {

	private DraftCallerRule $rule;

	protected function setUp(): void {
		$this->rule = new DraftCallerRule();
	}//end setUp()

	/**
	 * An object in the given status.
	 *
	 * @param string $status The status.
	 *
	 * @return ObjectEntity The object.
	 */
	private function entity(string $status): ObjectEntity {
		$entity = new ObjectEntity();
		$entity->setUuid('uuid-1');
		$entity->setId(7);
		$entity->setStatus($status);

		return $entity;
	}//end entity()

	/**
	 * The one caller rule: owner and admin pass, a system caller passes, an anonymous or foreign web caller is kept.
	 *
	 * @return void
	 */
	public function testKeptFromCallerIsOneRuleForEveryCaller(): void {
		$draft = $this->entity(status: 'draft');
		$draft->setOwner('alice');
		$schema = new Schema();

		// A foreign signed-in caller is kept; so is an anonymous web caller.
		$this->assertTrue($this->rule->keptFromCaller(
			subject: new DraftSubject(object: $draft, schema: $schema),
			caller: new DraftCaller(userId: 'bob', isAdmin: false, commandLine: true)
		));
		$this->assertTrue($this->rule->keptFromCaller(
			subject: new DraftSubject(object: $draft, schema: $schema),
			caller: new DraftCaller(userId: null, isAdmin: false, commandLine: false)
		));
		// The owner, an administrator and the command line without a user are not.
		$this->assertFalse($this->rule->keptFromCaller(subject: new DraftSubject(object: $draft, schema: $schema), caller: new DraftCaller(userId: 'alice', isAdmin: false)));
		$this->assertFalse($this->rule->keptFromCaller(subject: new DraftSubject(object: $draft, schema: $schema), caller: new DraftCaller(userId: 'bob', isAdmin: true)));
		$this->assertFalse($this->rule->keptFromCaller(
			subject: new DraftSubject(object: $draft, schema: $schema),
			caller: new DraftCaller(userId: null, isAdmin: false, commandLine: true)
		));
		// A system operation context passes a web request without a user, and a forced-anonymous evaluation does not.
		(new \OCA\OpenRegister\Service\SystemOperationContext())->run(function () use ($draft, $schema): void {
			$this->assertFalse($this->rule->keptFromCaller(
				subject: new DraftSubject(object: $draft, schema: $schema),
				caller: new DraftCaller(userId: null, isAdmin: false, commandLine: false)
			));
			(new \OCA\OpenRegister\Service\AnonymousEvaluationContext())->run(function () use ($draft, $schema): void {
				$this->assertTrue($this->rule->keptFromCaller(
					subject: new DraftSubject(object: $draft, schema: $schema),
					caller: new DraftCaller(userId: null, isAdmin: false, commandLine: true)
				));
			});
		});
		// A schema that shows its drafts, and an object that is no draft, keep nothing from anybody.
		$visible = new Schema();
		$visible->setConfiguration(['draftsVisible' => true]);
		$this->assertFalse($this->rule->keptFromCaller(subject: new DraftSubject(object: $draft, schema: $visible), caller: new DraftCaller(userId: 'bob', isAdmin: false)));
		$this->assertFalse($this->rule->keptFromCaller(
			subject: new DraftSubject(object: $this->entity(status: 'active'), schema: $schema),
			caller: new DraftCaller(userId: 'bob', isAdmin: false)
		));
	}//end testKeptFromCallerIsOneRuleForEveryCaller()
}//end class
