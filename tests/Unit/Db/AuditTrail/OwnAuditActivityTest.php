<?php

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Db\AuditTrail;

use DateTimeImmutable;
use DateTimeZone;
use OCA\OpenRegister\Kernel\Contracts\Compliance\Audit\AuditWindow;
use OCA\OpenRegister\Db\AuditTrail\OwnAuditActivity;
use OCA\OpenRegister\Exception\AuditTrailsDisabledException;
use OCA\OpenRegister\Kernel\Contracts\Core\RetentionSettingsInterface;
use OCA\OpenRegister\Tests\Unit\Db\RecordingQueryBuilderTrait;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * A user's own audit entries for one day: only that actor, in time order, bounded, and off when trails are off.
 *
 * @spec openspec/changes/own-audit-activity/specs/audit-trail-immutable/spec.md#requirement-a-users-own-entries-can-be-read-in-process-for-one-day
 */
class OwnAuditActivityTest extends TestCase {
	use RecordingQueryBuilderTrait;

	private function activity(array $rows, array|RuntimeException $settings = ['auditTrailsEnabled' => true]): OwnAuditActivity {
		$this->queryLog = [];
		$this->builderCount = 0;
		$this->parameterCount = 0;
		$this->queuedRows = [$rows];
		$db = $this->createMock(IDBConnection::class);
		$db->method('getQueryBuilder')->willReturnCallback(fn (): IQueryBuilder => $this->recordingBuilder());
		$retention = $this->createMock(RetentionSettingsInterface::class);
		if ($settings instanceof RuntimeException) {
			$retention->method('getRetentionSettingsOnly')->willThrowException($settings);
		} else {
			$retention->method('getRetentionSettingsOnly')->willReturn($settings);
		}

		return new OwnAuditActivity($db, $retention);
	}

	private function day(DateTimeZone $zone): AuditWindow {
		return new AuditWindow(new DateTimeImmutable('2026-12-29T00:00:00', $zone), new DateTimeImmutable('2026-12-30T00:00:00', $zone));
	}

	private function logHas(string $needle): bool {
		foreach ($this->queryLog as $line) {
			if (str_contains($line, $needle) === true) {
				return true;
			}
		}

		return false;
	}

	public function testAUsersOwnEntriesComeBackWithTheirRegisterSchemaAndApp(): void {
		$activity = $this->activity([
			[
				'created' => '2026-12-29 09:00:00',
				'action' => 'read',
				'object_uuid' => 'uuid-a',
				'changed' => null,
				'register_slug' => 'cases',
				'schema_slug' => 'case',
				'app' => 'dossiq',
			],
			[
				'created' => '2026-12-29 09:30:00',
				'action' => 'update',
				'object_uuid' => 'uuid-b',
				'changed' => '{"title":{"old":"x","new":"Lead B"}}',
				'register_slug' => 'sales',
				'schema_slug' => 'lead',
				'app' => 'pipelinq',
			],
		]);
		$zone = new DateTimeZone('Europe/Amsterdam');

		$entries = $activity->entriesOf('alice', $this->day($zone));

		$this->assertSame([
			[
				'created' => '2026-12-29T09:00:00+00:00',
				'action' => 'read',
				'register' => 'cases',
				'schema' => 'case',
				'object' => 'uuid-a',
				'title' => '',
				'app' => 'dossiq',
			],
			[
				'created' => '2026-12-29T09:30:00+00:00',
				'action' => 'update',
				'register' => 'sales',
				'schema' => 'lead',
				'object' => 'uuid-b',
				'title' => 'Lead B',
				'app' => 'pipelinq',
			],
		], $entries);
	}

	public function testTheQueryIsScopedToTheActorAndTheTimeRangeInUtcOldestFirstAndBounded(): void {
		$activity = $this->activity([]);
		$zone = new DateTimeZone('Europe/Amsterdam');

		$activity->entriesOf('alice', $this->day($zone));

		$this->assertTrue($this->logHas('alice'), 'the actor is a bound parameter');
		$this->assertTrue($this->logHas('2026-12-28 23:00:00'), 'the range starts at local midnight, in UTC');
		$this->assertTrue($this->logHas('2026-12-29 23:00:00'), 'the range ends at the next local midnight, in UTC');
		$this->assertTrue($this->logHas('orderBy'));
		$this->assertTrue($this->logHas('setMaxResults(5000)'));
		$this->assertFalse($this->logHas('bob'));
	}

	public function testAnEmptyUserIdReadsNothing(): void {
		$activity = $this->activity([
			['created' => '2026-12-29 09:00:00', 'action' => 'read', 'object_uuid' => 'uuid-p', 'changed' => '{}'],
		]);

		$this->assertSame([], $activity->entriesOf('', $this->day(new DateTimeZone('UTC'))));
		$this->assertSame([], $activity->entriesOf('  ', $this->day(new DateTimeZone('UTC'))));
		$this->assertSame([], $this->queryLog, 'no query runs for an empty user id');
	}

	public function testTheTitleComesFromTheStoredChangeWhenItNamesOne(): void {
		$this->assertSame('Case 7', OwnAuditActivity::titleOf('{"title":"Case 7"}'));
		$this->assertSame('Acme', OwnAuditActivity::titleOf('{"name":{"new":"Acme"}}'));
		$this->assertSame('', OwnAuditActivity::titleOf('{"status":"open"}'));
		$this->assertSame('', OwnAuditActivity::titleOf('not json'));
		$this->assertSame('', OwnAuditActivity::titleOf(null));
	}

	public function testWithAuditTrailsSwitchedOffItSaysSoInsteadOfAnsweringEmpty(): void {
		$activity = $this->activity([], ['auditTrailsEnabled' => false]);

		$this->assertFalse($activity->isEnabled());
		$this->expectException(AuditTrailsDisabledException::class);
		$activity->entriesOf('alice', new AuditWindow(new DateTimeImmutable('2026-12-29'), new DateTimeImmutable('2026-12-30')));
	}

	public function testTheTrailCountsAsOnWhenTheSettingCannotBeRead(): void {
		$this->assertTrue($this->activity([], new RuntimeException('settings down'))->isEnabled());
		$this->assertTrue($this->activity([], [])->isEnabled());
	}
}
