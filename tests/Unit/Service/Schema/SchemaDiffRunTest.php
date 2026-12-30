<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Direct test of SchemaDiffRun: normalised properties and required lists,
 * declared renames (recorded only when both sides exist, excluded either way),
 * required-without-default, and the major/minor/patch/none classification.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Schema;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\Schema\SchemaChangeSet;
use OCA\OpenRegister\Service\Schema\SchemaDiffRun;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Schema\SchemaDiffRun::class)]
#[UsesClass(\OCA\OpenRegister\Service\Schema\SchemaChangeSet::class)]
final class SchemaDiffRunTest extends TestCase {

	public function testDefinitionsAreNormalised(): void {
		$run = new SchemaDiffRun(
			['properties' => 'oops', 'required' => 'name'],
			['properties' => ['a' => ['type' => 'string']], 'required' => ['a', 7, null, 'b']]
		);

		$this->assertSame([], $run->oldProps);
		$this->assertSame([], $run->oldReq);
		$this->assertSame(['a' => ['type' => 'string']], $run->newProps);
		$this->assertSame(['a', 'b'], $run->newReq);

		$empty = new SchemaDiffRun([], []);
		$this->assertSame([], $empty->newProps);
		$this->assertSame([], $empty->newReq);
	}//end testDefinitionsAreNormalised()

	public function testMatchedRenameIsBreakingAndUnmatchedOnlyExcludes(): void {
		$run = new SchemaDiffRun(
			['properties' => ['first' => [], 'gone' => []]],
			['properties' => ['given' => [], 'other' => []]]
		);
		$run->declareRenames(['first' => 'given', 'gone' => 'missing', 'ghost' => 'other']);

		$this->assertTrue($run->isRenamedFrom('first'));
		$this->assertTrue($run->isRenamedFrom('gone'));
		$this->assertTrue($run->isRenamedFrom('ghost'));
		$this->assertFalse($run->isRenamedFrom('given'));
		$this->assertTrue($run->isRenamedTo('given'));
		$this->assertTrue($run->isRenamedTo('missing'));
		$this->assertFalse($run->isRenamedTo('first'));

		$set = $run->changeSet();
		$this->assertSame(
			[['property' => 'first', 'kind' => 'renamed', 'old' => 'first', 'new' => 'given']],
			$set->getChanges()
		);
		$this->assertSame(SchemaChangeSet::CLASS_BREAKING, $set->getClassification());
		$this->assertSame('major', $set->getBump());
	}//end testMatchedRenameIsBreakingAndUnmatchedOnlyExcludes()

	public function testRenameLookupIsStrict(): void {
		$run = new SchemaDiffRun([], []);
		$run->declareRenames(['1' => 'x', 'n' => '5']);

		$this->assertTrue($run->isRenamedFrom(1));
		$this->assertFalse($run->isRenamedFrom('1'));
		$this->assertFalse($run->isRenamedTo('y'));
		$this->assertTrue($run->isRenamedTo('5'));
		$this->assertFalse($run->isRenamedTo(5));
		$this->assertSame(SchemaChangeSet::CLASS_NONE, $run->changeSet()->getClassification());
	}//end testRenameLookupIsStrict()

	public function testRequiredWithoutDefault(): void {
		$run = new SchemaDiffRun(
			[],
			[
				'properties' => ['plain' => ['type' => 'string'], 'nulled' => ['default' => null], 'opt' => []],
				'required'   => ['plain', 'nulled', 'absent'],
			]
		);

		$this->assertTrue($run->requiredWithoutDefault('plain'));
		$this->assertFalse($run->requiredWithoutDefault('nulled'));
		$this->assertTrue($run->requiredWithoutDefault('absent'));
		$this->assertFalse($run->requiredWithoutDefault('opt'));
	}//end testRequiredWithoutDefault()

	public function testClassificationPerKindOfChange(): void {
		$none = (new SchemaDiffRun([], []))->changeSet();
		$this->assertSame([], $none->getChanges());
		$this->assertSame([SchemaChangeSet::CLASS_NONE, 'none'], [$none->getClassification(), $none->getBump()]);

		$patch = new SchemaDiffRun([], []);
		$patch->compatible(['kind' => 'description']);
		$set = $patch->changeSet();
		$this->assertSame([['kind' => 'description']], $set->getChanges());
		$this->assertSame([SchemaChangeSet::CLASS_COMPATIBLE, 'patch'], [$set->getClassification(), $set->getBump()]);

		$minor = new SchemaDiffRun([], []);
		$minor->compatible(['kind' => 'description']);
		$minor->addition(['kind' => 'added']);
		$set = $minor->changeSet();
		$this->assertSame([['kind' => 'description'], ['kind' => 'added']], $set->getChanges());
		$this->assertSame([SchemaChangeSet::CLASS_COMPATIBLE, 'minor'], [$set->getClassification(), $set->getBump()]);

		$major = new SchemaDiffRun([], []);
		$major->addition(['kind' => 'added']);
		$major->breaking(['kind' => 'removed']);
		$set = $major->changeSet();
		$this->assertSame([['kind' => 'added'], ['kind' => 'removed']], $set->getChanges());
		$this->assertSame([SchemaChangeSet::CLASS_BREAKING, 'major'], [$set->getClassification(), $set->getBump()]);
	}//end testClassificationPerKindOfChange()
}//end class
