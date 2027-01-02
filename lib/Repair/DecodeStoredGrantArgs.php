<?php

/**
 * DecodeStoredGrantArgs: gives constraint values stored before grant strings were
 * percent-encoded the meaning they always had.
 *
 * Before ToolGrantCodec encoded `%`, `&`, `,` and `#` on write, it split a grant
 * string's query on `&` and stored the pieces raw, while the resolver URL-decoded
 * every key, value and set member when it read a grant. An operator who wrote
 * `subject=a%26b` meant `a&b`, the entry stored `a%26b`, and the resolver decoded
 * it at use time. Since the codec encodes on write, that same stored entry renders
 * as `a%2526b` and resolves to `a%26b`: the grant means something else.
 *
 * This step decodes the `args` of each structured grant once. It leaves an agent
 * written on or after the day the codec started encoding alone, because such an
 * entry already holds the value the operator meant and decoding it again would
 * change it. A lone `%` (as in `50%`) passes through the decoding unchanged.
 * A run sets a flag, so the step never runs twice.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Repair
 * @package  OCA\OpenRegister\Repair
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/structured-tool-grants/spec.md#requirement-the-legacy-grant-grammar-lives-in-exactly-one-place
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Repair;

use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IAppConfig;
use OCP\IDBConnection;
use OCP\Migration\IOutput;
use OCP\Migration\IRepairStep;
use Throwable;

/**
 * Decodes the percent sequences in the stored constraint args of structured tool grants, once.
 *
 * @spec openspec/specs/structured-tool-grants/spec.md#requirement-the-legacy-grant-grammar-lives-in-exactly-one-place
 */
class DecodeStoredGrantArgs implements IRepairStep {

	/**
	 * The app config key that records the step has run.
	 *
	 * @var string
	 */
	public const DONE_FLAG = 'tool_grant_args_decoded';

	/**
	 * An agent updated at or after this moment (UTC, the merge of the encoding codec) already holds decoded values.
	 *
	 * @var string
	 */
	public const ENCODING_SINCE = '2026-12-30 22:09:24';

	/**
	 * Constructor.
	 *
	 * @param IDBConnection $db        Reads and writes the agents' stored tools.
	 * @param IAppConfig    $appConfig Holds the flag.
	 *
	 * @spec openspec/specs/structured-tool-grants/spec.md#requirement-the-legacy-grant-grammar-lives-in-exactly-one-place
	 */
	public function __construct(
		private readonly IDBConnection $db,
		private readonly IAppConfig $appConfig,
	) {
	}//end __construct()

	/**
	 * Get the name of this repair step.
	 *
	 * @return string The step name.
	 *
	 * @spec openspec/specs/structured-tool-grants/spec.md#requirement-the-legacy-grant-grammar-lives-in-exactly-one-place
	 */
	#[\Override]
	public function getName(): string {
		return 'Decode the percent sequences in stored tool grant constraint values';
	}//end getName()

	/**
	 * Decode every stored structured grant written before the codec encoded, then set the flag.
	 *
	 * @param IOutput $output Output interface for status messages.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/structured-tool-grants/spec.md#requirement-the-legacy-grant-grammar-lives-in-exactly-one-place
	 */
	#[\Override]
	public function run(IOutput $output): void {
		if ($this->appConfig->getValueString('openregister', self::DONE_FLAG, '') === 'yes') {
			$output->info('Stored tool grant constraint values were already decoded.');

			return;
		}

		try {
			$this->db->beginTransaction();
			$changed = $this->decodeAll();
			$this->db->commit();
		} catch (Throwable $failure) {
			// A failed run leaves no row half decoded, so a retry never decodes one twice.
			$this->rollBack();
			// A fresh install runs this before the agents table exists; the flag stays unset so a later upgrade retries.
			$output->info('Tool grant constraint values not decoded: ' . $failure->getMessage());

			return;
		}

		$this->appConfig->setValueString('openregister', self::DONE_FLAG, 'yes');
		$output->info(sprintf('%d agents had stored grant constraint values decoded.', $changed));
	}//end run()

	/**
	 * Undo the open transaction; a failure to do so is not worth hiding the first one.
	 *
	 * @return void
	 */
	private function rollBack(): void {
		try {
			$this->db->rollBack();
		} catch (Throwable) {
			return;
		}
	}//end rollBack()

	/**
	 * Decode the tools of every agent written before the encoding codec and count the agents that changed.
	 *
	 * @return int How many agents were written.
	 *
	 * @spec openspec/specs/structured-tool-grants/spec.md#requirement-the-legacy-grant-grammar-lives-in-exactly-one-place
	 */
	private function decodeAll(): int {
		$select = $this->db->getQueryBuilder();
		$select->select('id', 'tools')
			->from('openregister_agents')
			->where($select->expr()->isNotNull('tools'))
			->andWhere(
				$select->expr()->orX(
					$select->expr()->isNull('updated'),
					$select->expr()->lt('updated', $select->createNamedParameter(self::ENCODING_SINCE))
				)
			);
		$rows = $select->executeQuery()->fetchAll();

		$changed = 0;
		foreach ($rows as $row) {
			$tools   = json_decode((string) $row['tools'], true);
			if (is_array($tools) === false) {
				continue;
			}

			$decoded = self::decoded(tools: $tools);
			if ($decoded !== $tools) {
				$this->store(id: (int) $row['id'], tools: $decoded);
				$changed++;
			}
		}

		return $changed;
	}//end decodeAll()

	/**
	 * Write one agent's decoded tools.
	 *
	 * @param int                  $id    The agent's row id.
	 * @param array<string, mixed> $tools The decoded structure.
	 *
	 * @return void
	 */
	private function store(int $id, array $tools): void {
		$update = $this->db->getQueryBuilder();
		$update->update('openregister_agents')
			->set('tools', $update->createNamedParameter(json_encode($tools, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)))
			->where($update->expr()->eq('id', $update->createNamedParameter($id, IQueryBuilder::PARAM_INT)))
			->executeStatement();
	}//end store()

	/**
	 * The stored tools with the args of every `{id, args}` entry decoded once.
	 *
	 * A legacy list of grant strings is returned as it is: those strings were always decoded when read.
	 *
	 * @param array<mixed> $tools The stored tools, a structure app => subject => action => entries, or a list.
	 *
	 * @return array<mixed> The tools, decoded.
	 *
	 * @spec openspec/specs/structured-tool-grants/spec.md#requirement-the-legacy-grant-grammar-lives-in-exactly-one-place
	 */
	public static function decoded(array $tools): array {
		if (array_is_list($tools) === true) {
			return $tools;
		}

		foreach ($tools as $app => $subjects) {
			foreach ((array) $subjects as $subject => $actions) {
				foreach ((array) $actions as $action => $entries) {
					$tools[$app][$subject][$action] = array_map(self::decodedEntry(...), (array) $entries);
				}
			}
		}

		return $tools;
	}//end decoded()

	/**
	 * One stored entry, its args decoded when it has any.
	 *
	 * @param mixed $entry The bare tool id, or `{id, args}`.
	 *
	 * @return mixed The entry.
	 */
	private static function decodedEntry(mixed $entry): mixed {
		if (is_array($entry) === false || is_array(($entry['args'] ?? null)) === false) {
			return $entry;
		}

		$args = [];
		foreach ($entry['args'] as $key => $value) {
			$args[rawurldecode((string) $key)] = self::decodedValue(value: $value);
		}

		$entry['args'] = $args;

		return $entry;
	}//end decodedEntry()

	/**
	 * One constraint value, or each member of a value set, URL-decoded once; a value that is not a string is kept.
	 *
	 * @param mixed $value The pinned value, or the list of allowed values.
	 *
	 * @return mixed The value, decoded.
	 */
	private static function decodedValue(mixed $value): mixed {
		if (is_array($value) === true) {
			return array_map(self::decodedValue(...), $value);
		}

		if (is_string($value) === true) {
			return rawurldecode($value);
		}

		return $value;
	}//end decodedValue()
}//end class
