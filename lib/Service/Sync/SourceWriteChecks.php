<?php

/**
 * Checks a source's config against its fetcher's schema, and its schedule against its runAs.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Sync
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/data-sync-harvesting/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Sync;

use Cron\CronExpression;
use InvalidArgumentException;

/**
 * Two of the rules SourceService applies to every write. A config must be an object and, when the
 * type has a registered fetcher with a schema, pass that schema; a refusal names the deepest config
 * field the schema points at. A schedule must be a cron expression, and a scheduled source needs a
 * runAs that names an existing, enabled account.
 *
 * @spec openspec/specs/data-sync-harvesting/spec.md
 */
final class SourceWriteChecks {

	/**
	 * Constructor.
	 *
	 * @param SourceValidators $validators The fetcher lookup, the users and the JSON Schema validator.
	 */
	public function __construct(
		private readonly SourceValidators $validators,
	) {
	}//end __construct()

	/**
	 * Refuse a config that fails the fetcher's JSON Schema.
	 *
	 * A type with no registered fetcher is not checked: its app may be
	 * disabled, and the source must stay editable.
	 *
	 * @param string $type   The source type.
	 * @param mixed  $config The config.
	 *
	 * @spec openspec/specs/data-sync-harvesting/spec.md
	 *
	 * @return void
	 *
	 * @throws SourceRefused When the config is not an object or fails the schema.
	 */
	public function config(string $type, mixed $config): void {
		if ($config === null) {
			return;
		}

		if (is_array($config) === false) {
			throw new SourceRefused(field: 'config', message: 'config must be an object');
		}

		$errors = $this->configErrors(type: $type, config: $config);
		if ($errors === []) {
			return;
		}

		throw $this->configRefusal(error: $this->deepestError(errors: $errors));
	}//end config()

	/**
	 * The schema errors of a config against its type's schema; none when the type declares no schema.
	 *
	 * @param string               $type   The source type.
	 * @param array<string, mixed> $config The submitted config.
	 *
	 * @return array<int, array<string, mixed>> The errors.
	 */
	private function configErrors(string $type, array $config): array {
		$schema = $this->configSchemaOf(type: $type);
		if ($schema === null) {
			return [];
		}

		return $this->validators->schemas->validate(body: (object)$config, schema: $schema);
	}//end configErrors()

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
	private function deepestError(array $errors): array {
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
	private function configRefusal(array $error): SourceRefused {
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
	 * @spec openspec/specs/data-sync-harvesting/spec.md
	 *
	 * @return void
	 *
	 * @throws SourceRefused When either is refused.
	 */
	public function schedule(mixed $schedule, mixed $runAs): void {
		$schedule = trim((string)$schedule);
		$runAs    = trim((string)$runAs);
		if ($schedule !== '') {
			$this->validateCron(schedule: $schedule, runAs: $runAs);
		}

		if ($runAs !== '') {
			$this->validateRunAs(runAs: $runAs);
		}
	}//end schedule()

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
	private function validateCron(string $schedule, string $runAs): void {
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
}//end class
