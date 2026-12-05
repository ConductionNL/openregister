<?php

/**
 * A calendar recompute against the real timer tables.
 *
 * The unit suite proves the recompute's decisions over an in-memory store; these
 * two properties live in the database and the job's cursor, so they are proven
 * here against a live Nextcloud: rungs that already fired are inherited by the
 * successor and never fire again, and a pass that died halfway resumes without
 * superseding a timer twice.
 *
 * The old calendar is simulated by moving a timer's stored fire moment off the
 * moment the current calendar projects; that is exactly the difference a
 * calendar edit leaves behind, and it keeps the test independent of which
 * holidays the shipped descriptor carries.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Integration\Flow
 *
 * @author    Conduction Development Team <dev@conductio.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/archive/2026-12-05-calendar-change-recomputes-timers/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Integration\Flow;

use DateTimeImmutable;
use OCA\OpenRegister\BackgroundJob\RecomputeTimersForCalendarJob;
use OCA\OpenRegister\Db\FlowTimer;
use OCA\OpenRegister\Db\FlowTimerEvent;
use OCA\OpenRegister\Db\FlowTimerMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\TimerAnchorMove;
use OCA\OpenRegister\Kernel\Contracts\TimerChange;
use OCA\OpenRegister\Service\Flow\Timer\CalendarBatch;
use OCA\OpenRegister\Service\Flow\Timer\CalendarRecompute;
use OCA\OpenRegister\Service\Flow\Timer\CalendarRecomputeInterface;
use OCA\OpenRegister\Service\Flow\Timer\FlowTimerAct;
use OCA\OpenRegister\Service\Flow\Timer\FlowTimerService;
use OCA\OpenRegister\Service\Flow\Timer\WorkingCalendar;
use OCP\IAppConfig;
use OCP\IDBConnection;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;
use Symfony\Component\Uid\Uuid;

/**
 * Live recompute: fired rungs stay fired, a killed pass resumes once.
 */
class CalendarRecomputeLiveTest extends TestCase {

	private const APP_ID = 'it-calendar-recompute';

	private FlowTimerService $timers;

	private FlowTimerMapperInterface $mapper;

	private IDBConnection $db;

	private IAppConfig $appConfig;

	private string $version;

	/**
	 * Skip unless a live Nextcloud with OpenRegister's timer tables is booted.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		if (class_exists(\OC::class) === false || isset(\OC::$server) === false) {
			$this->markTestSkipped('Needs a live Nextcloud.');
		}

		$this->timers    = \OC::$server->get(FlowTimerService::class);
		$this->mapper    = \OC::$server->get(FlowTimerMapperInterface::class);
		$this->db        = \OC::$server->get(IDBConnection::class);
		$this->appConfig = \OC::$server->get(IAppConfig::class);
		if ($this->db->tableExists('openregister_flow_timers') === false) {
			$this->markTestSkipped('OpenRegister\'s timer tables are not installed.');
		}

		// A fresh version per test, so the (slug, version) idempotency mark of an earlier run never skips this one.
		$this->version = 'it-' . Uuid::v4()->toRfc4122();
	}//end setUp()

	/**
	 * Remove the timers this test armed, their fires and ledger rows, and the recompute mark.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		if (isset($this->db) === true) {
			$uuids = $this->db->getQueryBuilder();
			$uuids->select('uuid')->from('openregister_flow_timers')
				->where($uuids->expr()->eq('app_id', $uuids->createNamedParameter(self::APP_ID)));
			$list = $uuids->executeQuery()->fetchAll(\PDO::FETCH_COLUMN);
			foreach (['openregister_flow_timer_fires', 'openregister_flow_timer_events'] as $table) {
				if ($list !== []) {
					$delete = $this->db->getQueryBuilder();
					$delete->delete($table)->where($delete->expr()->in('timer_uuid', $delete->createNamedParameter($list, \OCP\DB\QueryBuilder\IQueryBuilder::PARAM_STR_ARRAY)));
					$delete->executeStatement();
				}
			}

			$timers = $this->db->getQueryBuilder();
			$timers->delete('openregister_flow_timers')
				->where($timers->expr()->eq('app_id', $timers->createNamedParameter(self::APP_ID)));
			$timers->executeStatement();
			$this->appConfig->deleteKey('openregister', CalendarRecompute::DONE_KEY_PREFIX . WorkingCalendar::DEFAULT_SLUG);
		}//end if

		parent::tearDown();
	}//end tearDown()

	/**
	 * Rungs that fired before the calendar changed are inherited by the successor and do not fire again.
	 *
	 * @return void
	 */
	public function testFiredRungsAreInheritedAndNotRepeated(): void {
		$now   = new DateTimeImmutable();
		$timer = $this->arm(now: $now);
		$uuid  = (string) $timer->getUuid();
		$fired = $this->timers->fireRungs(timer: $timer, now: $now);
		self::assertGreaterThan(0, $fired, 'the seeded ladder has rungs in the past to fire');
		$firedKeys = $this->rungKeys(timerUuid: $uuid);
		self::assertCount($fired, $firedKeys);
		$projected = $this->mapper->findByUuid(uuid: $uuid)->getFireAt()->getTimestamp();

		$this->moveStoredFireAt(uuid: $uuid, seconds: -86400);
		$this->runJob();

		self::assertSame(FlowTimer::STATE_SUPERSEDED, $this->mapper->findByUuid(uuid: $uuid)->getState());
		$successors = $this->successorsOf(uuid: $uuid);
		self::assertCount(1, $successors, 'one successor per superseded timer');
		$successor = $successors[0];
		self::assertSame(FlowTimer::STATE_ARMED, $successor->getState());
		self::assertSame($projected, $successor->getFireAt()->getTimestamp(), 'the successor carries the moment the calendar projects');

		// The fired rungs moved across as inherited rows; firing the successor now, or an hour later, raises nothing.
		self::assertSame($firedKeys, $this->rungKeys(timerUuid: (string) $successor->getUuid(), inherited: true));
		self::assertSame(0, $this->timers->fireRungs(timer: $successor, now: $now));
		self::assertSame(0, $this->timers->fireRungs(timer: $this->mapper->findByUuid(uuid: (string) $successor->getUuid()), now: $now->modify('+1 hour')));
		self::assertSame($firedKeys, $this->rungKeys(timerUuid: (string) $successor->getUuid()), 'no new fire row on the successor');

		// The ledger names the calendar version, and the pass is marked done.
		$reasons = array_map(
			static fn (FlowTimerEvent $event): string => (string) $event->getReason(),
			array_filter($this->timers->history(uuid: $uuid), static fn (FlowTimerEvent $event): bool => $event->getType() === FlowTimerEvent::TYPE_SUPERSEDED)
		);
		self::assertSame(['calendar-changed: ' . WorkingCalendar::DEFAULT_SLUG . ' version ' . $this->version], array_values($reasons));
		self::assertTrue(\OC::$server->get(CalendarRecomputeInterface::class)->alreadyRan(slug: WorkingCalendar::DEFAULT_SLUG, version: $this->version));
	}//end testFiredRungsAreInheritedAndNotRepeated()

	/**
	 * A pass that died after its first timer leaves no mark; the next run moves the rest and none twice.
	 *
	 * @return void
	 */
	public function testAKilledPassResumesWithoutSupersedingTwice(): void {
		$now    = new DateTimeImmutable();
		$armed  = [$this->arm(now: $now), $this->arm(now: $now), $this->arm(now: $now)];
		$uuids  = array_map(static fn (FlowTimer $timer): string => (string) $timer->getUuid(), $armed);
		foreach ($uuids as $uuid) {
			$this->moveStoredFireAt(uuid: $uuid, seconds: -86400);
		}

		// The killed pass: the job's own recompute reached the first timer, then the process died, so no mark.
		$recompute = \OC::$server->get(CalendarRecomputeInterface::class);
		$partial   = $recompute->recompute(batch: new CalendarBatch(
			slug: WorkingCalendar::DEFAULT_SLUG,
			version: $this->version,
			timers: [$this->mapper->findByUuid(uuid: $uuids[0])],
			supersede: function (FlowTimer $timer, string $reason): void {
				$this->timers->supersede(
					move: new TimerAnchorMove(uuid: (string) $timer->getUuid(), anchorEventAt: ($timer->getAnchorAt() ?? $timer->getRunningSince())),
					change: new TimerChange(reason: $reason, actor: CalendarRecomputeInterface::ACTOR)
				);
			}
		));
		self::assertSame(1, $partial['moved']);
		self::assertFalse($recompute->alreadyRan(slug: WorkingCalendar::DEFAULT_SLUG, version: $this->version));

		$this->runJob();

		foreach ($uuids as $uuid) {
			self::assertSame(FlowTimer::STATE_SUPERSEDED, $this->mapper->findByUuid(uuid: $uuid)->getState());
			$successors = $this->successorsOf(uuid: $uuid);
			self::assertCount(1, $successors, 'exactly one successor for ' . $uuid);
			self::assertSame(FlowTimer::STATE_ARMED, $successors[0]->getState(), 'the successor of ' . $uuid . ' was not superseded again');
			self::assertSame([], $this->successorsOf(uuid: (string) $successors[0]->getUuid()));
		}

		self::assertTrue($recompute->alreadyRan(slug: WorkingCalendar::DEFAULT_SLUG, version: $this->version));
	}//end testAKilledPassResumesWithoutSupersedingTwice()

	/**
	 * Arm a due timer on the default calendar whose ladder already has rungs in the past.
	 *
	 * @param DateTimeImmutable $now The clock.
	 *
	 * @return FlowTimer
	 */
	private function arm(DateTimeImmutable $now): FlowTimer {
		return $this->timers->arm(
			config: [
				'subjectType'   => 'task',
				'subjectUuid'   => Uuid::v4()->toRfc4122(),
				'appId'         => self::APP_ID,
				'purpose'       => 'due',
				'legalEffect'   => 'servicenorm',
				'sla'           => ['value' => 56, 'unit' => 'calendarDays'],
				'anchorEventAt' => $now->modify('-50 days'),
				'ladder'        => 'nl-termijn-default',
				'calendar'      => WorkingCalendar::DEFAULT_SLUG,
			],
			act: FlowTimerAct::of(actor: 'it-calendar-recompute', now: $now)
		);
	}//end arm()

	/**
	 * Run the queued recompute job for the default calendar at this test's version.
	 *
	 * @return void
	 */
	private function runJob(): void {
		$job = \OC::$server->get(RecomputeTimersForCalendarJob::class);
		$run = new ReflectionMethod($job, 'run');
		$run->invoke($job, ['slug' => WorkingCalendar::DEFAULT_SLUG, 'version' => $this->version]);
	}//end runJob()

	/**
	 * Shift a timer's stored fire moment, as an older calendar would have placed it.
	 *
	 * @param string $uuid    The timer.
	 * @param int    $seconds The shift.
	 *
	 * @return void
	 */
	private function moveStoredFireAt(string $uuid, int $seconds): void {
		$timer = $this->mapper->findByUuid(uuid: $uuid);
		$timer->setFireAt(\DateTime::createFromInterface($timer->getFireAt())->modify(sprintf('%+d seconds', $seconds)));
		$this->mapper->update($timer);
	}//end moveStoredFireAt()

	/**
	 * The timers that supersede the given one.
	 *
	 * @param string $uuid The superseded timer.
	 *
	 * @return array<int, FlowTimer>
	 */
	private function successorsOf(string $uuid): array {
		$query = $this->db->getQueryBuilder();
		$query->select('uuid')->from('openregister_flow_timers')
			->where($query->expr()->eq('supersedes_uuid', $query->createNamedParameter($uuid)));

		return array_map(fn (string $id): FlowTimer => $this->mapper->findByUuid(uuid: $id), $query->executeQuery()->fetchAll(\PDO::FETCH_COLUMN));
	}//end successorsOf()

	/**
	 * The rung keys recorded as fired for a timer, sorted.
	 *
	 * @param string    $timerUuid The timer.
	 * @param bool|null $inherited Only inherited (true) or only own (false) rows; null for both.
	 *
	 * @return array<int, string>
	 */
	private function rungKeys(string $timerUuid, ?bool $inherited=null): array {
		$query = $this->db->getQueryBuilder();
		$query->select('rung_key', 'inherited')->from('openregister_flow_timer_fires')
			->where($query->expr()->eq('timer_uuid', $query->createNamedParameter($timerUuid)));
		$keys = [];
		foreach ($query->executeQuery()->fetchAll() as $row) {
			if ($inherited === null || (bool) $row['inherited'] === $inherited) {
				$keys[] = (string) $row['rung_key'];
			}
		}

		sort($keys);

		return $keys;
	}//end rungKeys()
}//end class
