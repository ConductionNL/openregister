<?php

/**
 * Unit tests for kernel contract value objects that no other test built: each
 * holds exactly what it was given, defaults included.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Kernel\Contracts
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/changes/unit-test-coverage/specs/unit-test-coverage/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Kernel\Contracts;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use DateTime;
use DateTimeImmutable;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Core\AuditActor;
use OCA\OpenRegister\Kernel\Contracts\Core\AuditChange;
use OCA\OpenRegister\Kernel\Contracts\Core\AuditEntry;
use OCA\OpenRegister\Kernel\Contracts\Core\AuditFlowHop;
use OCA\OpenRegister\Kernel\Contracts\Core\PlacedAuditEntry;
use OCA\OpenRegister\Kernel\Contracts\Core\RouteCallWindow;
use OCA\OpenRegister\Kernel\Contracts\Notifications\NotificationRun;
use OCA\OpenRegister\Kernel\Contracts\Notifications\NotificationRunResult;
use OCA\OpenRegister\Kernel\Contracts\Notifications\NotificationRunSubject;
use OCA\OpenRegister\Kernel\Contracts\TimerAnchorMove;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Kernel\Contracts\TimerAnchorMove::class)]
#[CoversClass(\OCA\OpenRegister\Kernel\Contracts\Core\RouteCallWindow::class)]
#[CoversClass(\OCA\OpenRegister\Kernel\Contracts\Core\PlacedAuditEntry::class)]
#[CoversClass(\OCA\OpenRegister\Kernel\Contracts\Notifications\NotificationRun::class)]
#[CoversClass(\OCA\OpenRegister\Kernel\Contracts\Core\AuditFlowHop::class)]
#[CoversClass(\OCA\OpenRegister\Kernel\Contracts\Notifications\NotificationRunResult::class)]
#[CoversClass(\OCA\OpenRegister\Kernel\Contracts\Notifications\NotificationRunSubject::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Core\AuditEntry::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Core\AuditActor::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Core\AuditChange::class)]
class KernelValueObjectsTest extends TestCase {

	public function testATimerAnchorMoveNamesTheObjectAndTheNewAnchor(): void {
		$at = new DateTimeImmutable('2026-12-01T09:00:00Z');
		$move = new TimerAnchorMove('zaak-1', $at);

		$this->assertSame(['zaak-1', $at], [$move->uuid, $move->anchorEventAt]);
	}

	public function testARouteCallWindowHoldsItsPrefixesAndStart(): void {
		$from = new DateTime('2026-12-01T00:00:00Z');
		$window = new RouteCallWindow(['/api/objects', '/api/registers'], $from);

		$this->assertSame([['/api/objects', '/api/registers'], $from], [$window->prefixes, $window->from]);
	}

	public function testAPlacedAuditEntryDefaultsToNoRegisterOrSchema(): void {
		$entry = new AuditEntry('a-1', new AuditChange('update', ['title' => ['old' => 'a', 'new' => 'b']], new DateTimeImmutable('2026-12-01')), new AuditActor('lars', 'Lars de Koning'));

		$unplaced = new PlacedAuditEntry($entry);
		$placed   = new PlacedAuditEntry($entry, 3, 12);

		$this->assertSame([$entry, null, null], [$unplaced->entry, $unplaced->register, $unplaced->schema]);
		$this->assertSame([3, 12], [$placed->register, $placed->schema]);
	}

	public function testANotificationRunRecordsItsOutcome(): void {
		$object = new ObjectEntity();
		$run = new NotificationRun(
			new NotificationRunSubject('rule-1', 'Termijn verstreken', $object, 'evt-9'),
			new NotificationRunResult('skipped', 'no recipient', null, 'mail,app')
		);

		$this->assertSame(
			['rule-1', 'Termijn verstreken', $object, 'evt-9', 'skipped', 'no recipient', null, 'mail,app'],
			[$run->subject->key, $run->subject->name, $run->subject->object, $run->subject->eventId, $run->result->outcome, $run->result->reason, $run->result->message, $run->result->channels]
		);
	}

	public function testAFlowHopNamesItsRunNodeAndStepAndMayNameNone(): void {
		$hop  = new AuditFlowHop('run-7', 'node-approve', 4);
		$none = new AuditFlowHop(null, null, null);

		$this->assertSame(['run-7', 'node-approve', 4], [$hop->run, $hop->node, $hop->step]);
		$this->assertSame([null, null, null], [$none->run, $none->node, $none->step]);
	}
}
