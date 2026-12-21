<?php

/**
 * OpenRegister Source Field Rules
 *
 * Checks a source's config, schedule, runAs, conflict rules, delete strategy and
 * item cap, refusing the first field that breaks its rule.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Sync
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/app-harvest-fetchers-and-flow-node/specs/data-sync-harvesting/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Sync;

use Cron\CronExpression;
use InvalidArgumentException;

/**
 * The field rules of a source write, split from SourceService so the writer stays small.
 *
 * Refuses, naming the field, a `config` that fails the fetcher's schema, a
 * `schedule` without a resolvable enabled `runAs`, a `conflictRules` table the
 * evaluator cannot run, `hard-delete` on an app's source, and a
 * `maxItemsPerRun` out of range.
 *
 * @spec openspec/changes/app-harvest-fetchers-and-flow-node/specs/data-sync-harvesting/spec.md
 */
final class SourceFieldRules {

	/**
	 * Constructor.
	 *
	 * @param SourceValidators $validators The fetcher lookup, users, decision tables and JSON Schema a write is checked against.
	 */
	public function __construct(
		private readonly SourceValidators $validators,
	) {
	}//end __construct()

	/**
	 * Refuse a source whose fields break a rule, naming the first field that does.
	 *
	 * @param array<string, mixed> $fields The source's fields, as they would be stored.
	 *
	 * @return void
	 *
	 * @throws SourceRefused When a field is refused.
	 *
	 * @spec openspec/changes/app-harvest-fetchers-and-flow-node/specs/data-sync-harvesting/spec.md
	 */
	public function validate(array $fields): void {
		$this->validateConfig(type: (string)($fields['type'] ?? ''), config: ($fields['config'] ?? null));
		$this->validateSchedule(schedule: ($fields['schedule'] ?? null), runAs: ($fields['runAs'] ?? null));
		$this->validateConflictRules(rules: ($fields['conflictRules'] ?? null));
		self::validateDeleteStrategy(strategy: ($fields['deleteStrategy'] ?? null), application: ($fields['application'] ?? null));
		self::validateMaxItems(max: ($fields['maxItemsPerRun'] ?? null));
	}//end validate()

	/**
	 * Refuse a config that fails the fetcher's JSON Schema.
	 *
	 * A type with no registered fetcher is not checked: its app may be
	 * disabled, and the source must stay editable.
	 *
	 * @param string $type   The source type.
	 * @param mixed  $config The config.
	 *
	 * @return void
	 *
	 * @throws SourceRefused When the config is not an object or fails the schema.
	 */
	private function validateConfig(string $type, mixed $config): void {
		if ($config === null) {
			return;
		}

		if (is_array($config) === false) {
			throw new SourceRefused(field: 'config', message: 'config must be an object');
		}

		$schema = $this->configSchemaOf(type: $type);
		if ($schema === null) {
			return;
		}

		$errors = $this->validators->schemas->validate(body: (object)$config, schema: $schema);
		if ($errors === []) {
			return;
		}

		throw self::configRefusal(error: self::deepestError(errors: $errors));
	}//end validateConfig()

	/**
	 * The config schema of a type's fetcher; null when there is nothing to check.
	 *
	 * @param string $type The source type.
	 *
	 * @return array<string, mixed>|null The schema; null for a type without a fetcher or with an empty schema.
	 */
	private function configSchemaOf(string $type): ?array {
		$fetcher = $this->validators->fetchers->get($type);
		if ($fetcher === null) {
			return null;
		}

		$schema = $fetcher->getConfigSchema();
		if ($schema === []) {
			return null;
		}

		return $schema;
	}//end configSchemaOf()

	/**
	 * The deepest of the schema errors: it names the field, the ones above it only say a child failed.
	 *
	 * @param non-empty-list<array<string, mixed>> $errors The schema errors.
	 *
	 * @return array<string, mixed> The first error with the longest path.
	 */
	private static function deepestError(array $errors): array {
		$first = $errors[0];
		foreach ($errors as $error) {
			if (strlen((string)($error['path'] ?? '')) > strlen((string)($first['path'] ?? ''))) {
				$first = $error;
			}
		}

		return $first;
	}//end deepestError()

	/**
	 * The refusal for one schema error, naming the config field it points at.
	 *
	 * @param array<string, mixed> $error The schema error.
	 *
	 * @return SourceRefused The refusal.
	 */
	private static function configRefusal(array $error): SourceRefused {
		$path  = trim((string)($error['path'] ?? ''), '/');
		$field = 'config';
		if ($path !== '') {
			$field = 'config.'.str_replace('/', '.', $path);
		}

		return new SourceRefused(field: $field, message: (string)($error['message'] ?? 'config does not match the type\'s schema'));
	}//end configRefusal()

	/**
	 * Refuse a schedule that is not a cron expression or has no resolvable enabled runAs.
	 *
	 * @param mixed $schedule The cron expression.
	 * @param mixed $runAs    The user id the harvest runs as.
	 *
	 * @return void
	 *
	 * @throws SourceRefused When either is refused.
	 */
	private function validateSchedule(mixed $schedule, mixed $runAs): void {
		$schedule = trim((string)$schedule);
		$runAs    = trim((string)$runAs);
		if ($schedule !== '') {
			self::validateCron(schedule: $schedule, runAs: $runAs);
		}

		if ($runAs !== '') {
			$this->validateRunAs(runAs: $runAs);
		}
	}//end validateSchedule()

	/**
	 * Refuse a set schedule that is not a cron expression or names no runAs.
	 *
	 * @param string $schedule The trimmed, non-empty cron expression.
	 * @param string $runAs    The trimmed user id the harvest runs as.
	 *
	 * @return void
	 *
	 * @throws SourceRefused When either is refused.
	 */
	private static function validateCron(string $schedule, string $runAs): void {
		try {
			// The parser refuses what isValidExpression() would call invalid; only the refusal matters here.
			new CronExpression(expression: $schedule);
		} catch (InvalidArgumentException) {
			throw new SourceRefused(field: 'schedule', message: 'schedule must be a cron expression');
		}

		if ($runAs === '') {
			throw new SourceRefused(field: 'runAs', message: 'A scheduled source needs runAs: the account the harvest runs as');
		}
	}//end validateCron()

	/**
	 * Refuse a runAs that names no existing, enabled account.
	 *
	 * @param string $runAs The trimmed, non-empty user id.
	 *
	 * @return void
	 *
	 * @throws SourceRefused When the account is missing or disabled.
	 */
	private function validateRunAs(string $runAs): void {
		$user = $this->validators->users->get($runAs);
		if ($user === null || $user->isEnabled() === false) {
			throw new SourceRefused(field: 'runAs', message: 'runAs must name an existing, enabled account');
		}
	}//end validateRunAs()

	/**
	 * Refuse conflict rules the decision-table evaluator cannot run.
	 *
	 * @param mixed $rules The decision table.
	 *
	 * @return void
	 *
	 * @throws SourceRefused When the table is refused.
	 */
	private function validateConflictRules(mixed $rules): void {
		if ($rules === null || $rules === []) {
			return;
		}

		if (is_array($rules) === false) {
			throw new SourceRefused(field: 'conflictRules', message: 'conflictRules must be a decision table');
		}

		$problems = $this->validators->tables->validate(table: $rules);
		if ($problems !== []) {
			throw new SourceRefused(field: 'conflictRules', message: implode('; ', $problems));
		}
	}//end validateConflictRules()

	/**
	 * Refuse an unknown delete strategy, and hard-delete on an app's source.
	 *
	 * @param mixed $strategy    The delete strategy.
	 * @param mixed $application The owning app, if any.
	 *
	 * @return void
	 *
	 * @throws SourceRefused When the strategy is refused.
	 */
	private static function validateDeleteStrategy(mixed $strategy, mixed $application): void {
		$strategy = trim((string)$strategy);
		if ($strategy === '') {
			return;
		}

		if (in_array($strategy, HarvestTombstonePass::STRATEGIES, true) === false) {
			throw new SourceRefused(
				field: 'deleteStrategy',
				message: 'deleteStrategy must be one of '.implode(', ', HarvestTombstonePass::STRATEGIES)
			);
		}

		if ($strategy === HarvestTombstonePass::STRATEGY_HARD_DELETE && trim((string)$application) !== '') {
			throw new SourceRefused(field: 'deleteStrategy', message: 'hard-delete is not offered for an app\'s source');
		}
	}//end validateDeleteStrategy()

	/**
	 * Refuse a maxItemsPerRun outside 1 and the ceiling.
	 *
	 * @param mixed $max The cap.
	 *
	 * @return void
	 *
	 * @throws SourceRefused When the cap is refused.
	 */
	private static function validateMaxItems(mixed $max): void {
		if ($max === null || $max === '') {
			return;
		}

		$ceiling = HarvestPipelineService::MAX_ITEMS_PER_RUN;
		if (self::isWithinCeiling(value: filter_var($max, FILTER_VALIDATE_INT), ceiling: $ceiling) === false) {
			throw new SourceRefused(field: 'maxItemsPerRun', message: 'maxItemsPerRun must be a whole number from 1 to '.$ceiling);
		}
	}//end validateMaxItems()

	/**
	 * Whether a validated cap is a whole number from 1 to the ceiling.
	 *
	 * @param int|false $value   The cap as FILTER_VALIDATE_INT read it.
	 * @param int       $ceiling The highest cap allowed.
	 *
	 * @return bool True when the cap is allowed.
	 */
	private static function isWithinCeiling(int|false $value, int $ceiling): bool {
		return $value !== false && $value >= 1 && $value <= $ceiling;
	}//end isWithinCeiling()
}//end class
