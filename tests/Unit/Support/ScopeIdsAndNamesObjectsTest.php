<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Direct tests for methods no test named: EndpointLogScope::endpointIds
 * (one asked endpoint only when the caller may see it), RegisterSchemaIds
 * (ids from JSON or a list, scalars only, numeric containment),
 * CalendarDefinition (dtstart field, all-day from config or the field's
 * format), DisplayNames::forUid (display name, else the uid),
 * CospendEntryKey::withBill and RevertOptions::forPoint.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Support;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Calendar\CalendarDefinition;
use OCA\OpenRegister\Db\AuditTrail\RevertOptions;
use OCA\OpenRegister\Db\CospendEntryKey;
use OCA\OpenRegister\Db\EndpointLogScope;
use OCA\OpenRegister\Db\Register\RegisterSchemaIds;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Notification\DisplayNames;
use OCP\IUser;
use OCP\IUserManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Db\EndpointLogScope::class)]
#[CoversClass(\OCA\OpenRegister\Db\Register\RegisterSchemaIds::class)]
#[CoversClass(\OCA\OpenRegister\Calendar\CalendarDefinition::class)]
#[CoversClass(\OCA\OpenRegister\Notification\DisplayNames::class)]
#[CoversClass(\OCA\OpenRegister\Db\CospendEntryKey::class)]
#[CoversClass(\OCA\OpenRegister\Db\AuditTrail\RevertOptions::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
final class ScopeIdsAndNamesObjectsTest extends TestCase {

	public function testAnAskedEndpointMustBeVisible(): void {
		$this->assertSame([1, 2, 3], (new EndpointLogScope([1, 2, 3]))->endpointIds());
		$this->assertSame([2], (new EndpointLogScope([1, 2, 3], 2))->endpointIds());
		$this->assertSame([], (new EndpointLogScope([1, 2, 3], 9))->endpointIds());
		$this->assertSame([], (new EndpointLogScope([], 2))->endpointIds());
	}

	public function testSchemaIdsFromInput(): void {
		$ids = new RegisterSchemaIds();

		$this->assertSame([1, 'zaak'], array_values($ids->fromInput('[1, "zaak", {"id": 3}, null, 2.5]')));
		$this->assertSame([], $ids->fromInput('not json'));
		$this->assertSame([], $ids->fromInput(7));
		$this->assertSame([0 => 4, 2 => '5'], $ids->idsOnly([4, ['x'], '5', true]));
	}

	public function testContainmentIsNumeric(): void {
		$ids = new RegisterSchemaIds();

		$this->assertTrue($ids->contains([1, '7'], 7));
		$this->assertTrue($ids->contains(['07'], 7));
		$this->assertFalse($ids->contains(['zaak', 8], 7));
		$this->assertFalse($ids->contains(['7abc'], 7));
		$this->assertFalse($ids->contains([], 7));
	}

	private function calendar(array $config, array $properties): CalendarDefinition {
		$schema = new Schema();
		$schema->setProperties($properties);
		return new CalendarDefinition($schema, $config);
	}

	public function testAllDayFollowsConfigThenTheFieldFormat(): void {
		$this->assertTrue($this->calendar(['dtstart' => 'start', 'allDay' => 1], ['start' => ['format' => 'date-time']])->allDay());
		$this->assertFalse($this->calendar(['dtstart' => 'start', 'allDay' => false], ['start' => ['format' => 'date']])->allDay());
		$this->assertFalse($this->calendar(['dtstart' => 'start'], ['start' => ['type' => 'string', 'format' => 'date-time']])->allDay());
		$this->assertTrue($this->calendar(['dtstart' => 'start'], ['start' => ['format' => 'date']])->allDay());
		$this->assertTrue($this->calendar(['dtstart' => 'start'], ['start' => ['type' => 'string']])->allDay());
		$this->assertTrue($this->calendar([], ['start' => ['format' => 'date-time']])->allDay());
	}

	public function testTheDtstartFieldMayBeNamedByTitle(): void {
		$calendar = $this->calendar(['dtstart' => 'Begin'], ['begint_op' => ['title' => 'Begin', 'format' => 'date-time'], 'other' => 'x']);

		$this->assertSame('Begin', $calendar->dtstartField());
		$this->assertFalse($calendar->allDay());
		$this->assertNull($this->calendar([], [])->dtstartField());
	}

	public function testADisplayNameOrTheUid(): void {
		$jan = $this->createMock(IUser::class);
		$jan->method('getDisplayName')->willReturn(' Jan Jansen ');
		$blank = $this->createMock(IUser::class);
		$blank->method('getDisplayName')->willReturn('  ');
		$users = $this->createMock(IUserManager::class);
		$users->method('get')->willReturnMap([['jan', $jan], ['blank', $blank], ['gone', null]]);
		$names = new DisplayNames($users);

		$this->assertSame('Jan Jansen', $names->forUid('jan'));
		$this->assertSame('blank', $names->forUid('blank'));
		$this->assertSame('gone', $names->forUid('gone'));
		$this->assertSame('', $names->forUid(''));
		$this->assertSame('jan', (new DisplayNames(null))->forUid('jan'));

		// An empty uid is never looked up.
		$anyone = $this->createMock(IUserManager::class);
		$anyone->expects($this->never())->method('get');
		$this->assertSame('', (new DisplayNames($anyone))->forUid(''));
	}

	public function testABillIsSetOnACopy(): void {
		$key = new CospendEntryKey('bill', 'p-1');
		$billed = $key->withBill(42);

		$this->assertNull($key->billId());
		$this->assertSame(42, $billed->billId());
		$this->assertSame(['bill', 'p-1'], [$billed->entryType, $billed->projectId]);
	}

	public function testARevertPoint(): void {
		$options = RevertOptions::forPoint('1.2.0', true);
		$this->assertSame('1.2.0', $options->until);
		$this->assertTrue($options->overwriteVersion);
		$this->assertFalse(RevertOptions::forPoint(null)->overwriteVersion);
		$this->assertNull(RevertOptions::forPoint(null)->until);
	}
}
