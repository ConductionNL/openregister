<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Direct tests for methods no test named: UniqueHintWarnings (visible and
 * hidden warnings, drained once), HarvestedRecord::trackedUuid,
 * RelatedRowSubquery (placeholders and inner/outer fields),
 * LifecycleGraphCheck (state names from strings or named states, touched
 * states, errors in order) and ResolverConfigKey::notInTenant.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Support;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\SyncRecord;
use OCA\OpenRegister\Service\Lifecycle\LifecycleGraphCheck;
use OCA\OpenRegister\Service\Quality\UniqueHintWarnings;
use OCA\OpenRegister\Service\Query\RelatedRowInnerRow;
use OCA\OpenRegister\Service\Query\RelatedRowSqlTarget;
use OCA\OpenRegister\Service\Query\RelatedRowSubquery;
use OCA\OpenRegister\Service\Resolver\Exception\ResolverConfigKey;
use OCA\OpenRegister\Service\Sync\HarvestedRecord;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Quality\UniqueHintWarnings::class)]
#[CoversClass(\OCA\OpenRegister\Service\Sync\HarvestedRecord::class)]
#[CoversClass(\OCA\OpenRegister\Service\Query\RelatedRowSubquery::class)]
#[CoversClass(\OCA\OpenRegister\Service\Lifecycle\LifecycleGraphCheck::class)]
#[CoversClass(\OCA\OpenRegister\Service\Resolver\Exception\ResolverConfigKey::class)]
#[UsesClass(\OCA\OpenRegister\Db\SyncRecord::class)]
#[UsesClass(\OCA\OpenRegister\Service\Query\RelatedRowField::class)]
#[UsesClass(\OCA\OpenRegister\Service\Query\RelatedRowInnerRow::class)]
#[UsesClass(\OCA\OpenRegister\Service\Query\RelatedRowSqlTarget::class)]
final class CollectorObjectsTest extends TestCase {

	public function testUniqueHintWarningsAreDrainedOnce(): void {
		$warnings = new UniqueHintWarnings();
		$warnings->recordVisible('email', ['b' => 'uuid-2', 'a' => 'uuid-1']);
		$warnings->recordHidden('bsn');

		$this->assertSame(
			[
				['property' => 'email', 'matches' => ['uuid-2', 'uuid-1'], 'visible' => true],
				['property' => 'bsn', 'matches' => [], 'visible' => false],
			],
			$warnings->drain()
		);
		$this->assertSame([], $warnings->drain());
	}

	public function testTrackedUuid(): void {
		$tracked = new SyncRecord();
		$tracked->setObjectUuid('object-uuid');

		$this->assertSame('object-uuid', (new HarvestedRecord(new SyncRecord(), [], 'h', $tracked))->trackedUuid());
		$this->assertNull((new HarvestedRecord(new SyncRecord(), [], 'h', null))->trackedUuid());
	}

	public function testRelatedRowSubqueryNamesItsPlaceholdersAndFields(): void {
		$subquery = new RelatedRowSubquery(
			new RelatedRowSqlTarget('postgres', 'oc_openregister_table_1_2', 'o'),
			new RelatedRowInnerRow('r', 'TRUE', 'rr0')
		);

		$this->assertSame('rr0_c0', $subquery->placeholderFor(0));
		$this->assertSame('rr0_c12', $subquery->placeholderFor(12));
		$inner = $subquery->innerField('status');
		$outer = $subquery->outerField('uuid');
		$this->assertSame(['r', 'status'], [$inner->alias, $inner->name]);
		$this->assertSame(['o', 'uuid'], [$outer->alias, $outer->name]);
	}

	public function testLifecycleGraphCheckCollectsStateNames(): void {
		$check = new LifecycleGraphCheck(['open', ['name' => 'closed'], ['label' => 'no name'], '', 3, ['name' => ''], 'open'], null);

		$this->assertSame(['open' => true, 'closed' => true], $check->stateNames);
		$this->assertNull($check->knownGuards);
	}

	public function testLifecycleGraphCheckTouchesAndErrors(): void {
		$check = new LifecycleGraphCheck([], ['isOwner']);

		$this->assertFalse($check->isTouched('open'));
		$check->touch('open');
		$this->assertTrue($check->isTouched('open'));
		$this->assertFalse($check->isTouched('closed'));
		$this->assertSame([], $check->errors());
		$check->addError('unreachable', 'State closed is unreachable');
		$check->addError('unknown_guard', 'Guard x is unknown');
		$this->assertSame(
			[
				['code' => 'unreachable', 'message' => 'State closed is unreachable'],
				['code' => 'unknown_guard', 'message' => 'Guard x is unknown'],
			],
			$check->errors()
		);
		$this->assertSame(['isOwner'], $check->knownGuards);
	}

	public function testNotInTenantNamesKeyAndApp(): void {
		$this->assertSame(
			'Register "cases" (from config key "case_register" on app "dossiq") not found in caller tenant.',
			(new ResolverConfigKey('dossiq', 'case_register'))->notInTenant('Register', 'cases')
		);
	}
}
