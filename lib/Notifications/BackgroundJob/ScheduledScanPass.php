<?php

/**
 * OpenRegister Scheduled Notification Scan Pass
 *
 * One pass of the scheduled-notification job over every schema's scheduled rules.
 *
 * @category BackgroundJob
 * @package  OCA\OpenRegister\BackgroundJob
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Notifications\BackgroundJob;

use DateTimeImmutable;
use DateTimeZone;
use OCA\OpenRegister\Db\Schema;
use OCP\ICache;

/**
 * Finds the scheduled rules declared on the schemas, fires those that are due
 * and drops dedupe rows past their retention.
 *
 * @spec openspec/specs/notificatie-engine/spec.md
 */
final class ScheduledScanPass {

	/**
	 * Drops dedupe rows past their retention, through the same delivery.
	 *
	 * @var ScheduledDedupeRetention
	 */
	private readonly ScheduledDedupeRetention $retention;

	/**
	 * Constructor.
	 *
	 * @param ScheduledObjectSources        $sources    Schemas, objects and the filter evaluator.
	 * @param ScheduledNotificationDelivery $delivery   Dispatcher, dedup state, app config and logger.
	 * @param ScheduledRuleRun              $ruleRun    Fires one due rule over its schema's objects.
	 * @param ICache|null                   $stateCache Distributed cache holding last-fire timestamps, null when unavailable.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly ScheduledObjectSources $sources,
		private readonly ScheduledNotificationDelivery $delivery,
		private readonly ScheduledRuleRun $ruleRun,
		private readonly ?ICache $stateCache=null,
	) {
		$this->retention = new ScheduledDedupeRetention(delivery: $delivery);
	}//end __construct()

	/**
	 * Iterate every schema, fire any due scheduled notifications, then sweep old dedupe rows.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md
	 */
	public function scan(): void {
		// One logical "now" per scan pass so every entry sees the same window
		// (Phase 1 — filter operator evaluator).
		$nowDt   = (new DateTimeImmutable('@'.time()))->setTimezone(new DateTimeZone('UTC'));
		$schemas = $this->loadSchemas();
		if ($schemas === null) {
			return;
		}

		foreach ($schemas as $schema) {
			if (($schema instanceof Schema) === true) {
				$this->processSchema(schema: $schema, nowDt: $nowDt);
			}
		}

		// Retention sweep — once per scan pass, best-effort. Drop dedup rows
		// last seen before the configured cutoff so that an object that no
		// longer matches any rule (purged / archived / annotation removed)
		// does not pile up state forever.
		$this->retention->sweep(nowDt: $nowDt);
	}//end scan()

	/**
	 * Every schema; null (with a warning) when the list cannot be read.
	 *
	 * @return array|null
	 */
	private function loadSchemas(): ?array {
		try {
			return $this->sources->tables->schemas->findAll();
		} catch (\Throwable $e) {
			$this->delivery->logger->warning(sprintf('[ScheduledNotificationJob] schema list failed: %s', $e->getMessage()));
			return null;
		}
	}//end loadSchemas()

	/**
	 * Fire every due scheduled rule declared on a schema.
	 *
	 * @param Schema            $schema Schema to scan
	 * @param DateTimeImmutable $nowDt  Scan time, in UTC
	 *
	 * @return void
	 */
	private function processSchema(Schema $schema, DateTimeImmutable $nowDt): void {
		$config        = ($schema->getConfiguration() ?? []);
		$notifications = ($config['x-openregister-notifications'] ?? null);
		if (is_array($notifications) === false || count($notifications) === 0) {
			return;
		}

		foreach ($notifications as $name => $spec) {
			$trigger = $this->scheduledTrigger(spec: $spec);
			if ($trigger !== null) {
				$fire = new ScheduledFire(schema: $schema, name: (string)$name, trigger: $trigger, nowDt: $nowDt);
				$this->fireIfDue(fire: $this->withReminder(fire: $fire, spec: $spec));
			}
		}
	}//end processSchema()

	/**
	 * The fire with the rule's `reminder` block attached when the rule declares one.
	 *
	 * @param ScheduledFire        $fire The fire of a scheduled rule.
	 * @param array<string, mixed> $spec The rule as declared on the schema.
	 *
	 * @return ScheduledFire The same fire.
	 */
	private function withReminder(ScheduledFire $fire, array $spec): ScheduledFire {
		if (is_array($spec['reminder'] ?? null) === true) {
			$fire->reminder = $spec['reminder'];
		}

		return $fire;
	}//end withReminder()

	/**
	 * The trigger of a rule when it is scheduled at an interval of a minute or more, else null.
	 *
	 * @param mixed $spec Notification rule as declared on the schema
	 *
	 * @return array<string, mixed>|null
	 */
	private function scheduledTrigger(mixed $spec): ?array {
		if (is_array($spec) === false) {
			return null;
		}

		$trigger = ($spec['trigger'] ?? null);
		if ($this->isScheduledEveryMinuteOrMore(trigger: $trigger) === false) {
			return null;
		}

		return $trigger;
	}//end scheduledTrigger()

	/**
	 * Whether a trigger is a `scheduled` one with an interval of a minute or more.
	 *
	 * @param mixed $trigger The trigger as declared on the rule.
	 *
	 * @return bool True when it is.
	 *
	 * @psalm-assert-if-true array<string, mixed> $trigger
	 * @phpstan-assert-if-true array<string, mixed> $trigger
	 */
	private function isScheduledEveryMinuteOrMore(mixed $trigger): bool {
		return is_array($trigger) === true
			&& (string)($trigger['type'] ?? '') === 'scheduled'
			&& (int)($trigger['intervalSec'] ?? 0) >= 60;
	}//end isScheduledEveryMinuteOrMore()

	/**
	 * Fire a rule when its interval has elapsed, then record the fire time.
	 *
	 * The fire time is recorded regardless of per-object errors; the
	 * dispatcher already swallows and logs its own failures.
	 *
	 * @param ScheduledFire $fire The rule to fire
	 *
	 * @return void
	 */
	private function fireIfDue(ScheduledFire $fire): void {
		if ($this->state()->isDue(fire: $fire) === false) {
			return;
		}

		$this->ruleRun->fire(fire: $fire);
		$this->state()->markFired(fire: $fire);
	}//end fireIfDue()

	/**
	 * The fire-time state of the rules, kept in the distributed cache.
	 *
	 * @return ScheduledFireState The state.
	 */
	private function state(): ScheduledFireState {
		return new ScheduledFireState(cache: $this->stateCache, delivery: $this->delivery);
	}//end state()
}//end class
