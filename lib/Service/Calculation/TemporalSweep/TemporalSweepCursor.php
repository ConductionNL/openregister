<?php

/**
 * OpenRegister TemporalSweepCursor
 *
 * Remembers where a temporal sweep that ran out of pages stopped, so the next
 * run continues there instead of starting over.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Calculation\TemporalSweep
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/changes/temporal-sweep-paged/specs/dsar-deadline-escalation/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Calculation\TemporalSweep;

use OCA\OpenRegister\Db\Schema;
use OCP\IAppConfig;

/**
 * The schema and row offset a sweep stopped at, kept in app config.
 *
 * @spec openspec/changes/temporal-sweep-paged/specs/dsar-deadline-escalation/spec.md
 */
final class TemporalSweepCursor {

	/**
	 * App-config key holding `<schema id>:<row offset>`.
	 *
	 * @var string
	 */
	public const CONFIG_KEY = 'temporal_calculation_sweep_cursor';

	/**
	 * App identifier for app-config lookups.
	 *
	 * @var string
	 */
	private const APP_ID = 'openregister';

	/**
	 * Constructor.
	 *
	 * @param IAppConfig $appConfig Stores the cursor between runs.
	 */
	public function __construct(
		private readonly IAppConfig $appConfig,
	) {
	}//end __construct()

	/**
	 * Where to start in this list of schemas: the index of the stored schema and its row offset.
	 *
	 * A missing cursor, or one naming a schema no longer in the list, starts at the beginning.
	 *
	 * @param Schema[] $schemas The schemas of this run, in sweep order.
	 *
	 * @return array{0: int, 1: int} The schema index and the row offset.
	 *
	 * @spec openspec/changes/temporal-sweep-paged/specs/dsar-deadline-escalation/spec.md
	 */
	public function position(array $schemas): array {
		$stored = $this->appConfig->getValueString(app: self::APP_ID, key: self::CONFIG_KEY, default: '');
		if (preg_match('/^(\d+):(\d+)$/', $stored, $match) !== 1) {
			return [0, 0];
		}

		foreach (array_values($schemas) as $index => $schema) {
			if ((string)$schema->getId() === $match[1]) {
				return [$index, (int)$match[2]];
			}
		}

		return [0, 0];
	}//end position()

	/**
	 * Remember that the sweep stopped in a schema at a row offset.
	 *
	 * @param Schema $schema The schema whose table was not read to its end.
	 * @param int    $offset The offset of the first row not yet read.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/temporal-sweep-paged/specs/dsar-deadline-escalation/spec.md
	 */
	public function stopAt(Schema $schema, int $offset): void {
		$this->appConfig->setValueString(app: self::APP_ID, key: self::CONFIG_KEY, value: $schema->getId() . ':' . $offset);
	}//end stopAt()

	/**
	 * Forget the stored position: the sweep reached the end of every table.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/temporal-sweep-paged/specs/dsar-deadline-escalation/spec.md
	 */
	public function clear(): void {
		if ($this->appConfig->getValueString(app: self::APP_ID, key: self::CONFIG_KEY, default: '') !== '') {
			$this->appConfig->deleteKey(app: self::APP_ID, key: self::CONFIG_KEY);
		}
	}//end clear()
}//end class
