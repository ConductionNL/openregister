<?php

/**
 * OpenRegister rotate-field-encryption-key command
 *
 * Adds a new field encryption key and re-wraps every encrypted value under it
 * (#2709). Resumable and idempotent: a value already under the active key is
 * skipped, so an interrupted run is finished by running it again.
 *
 * @category Command
 * @package  OCA\OpenRegister\Command
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/field-level-encryption/spec.md#requirement-the-field-encryption-key-can-be-rotated
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Command;

use OCA\OpenRegister\Db\MagicMapper\MagicColumnNameTrait;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\FieldEncryptionHandlerInterface;
use OCA\OpenRegister\Service\FieldEncryptionKeyRing;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputOption;

/**
 * occ openregister:encryption:rotate-key [--new-key] [--dry-run] [--register=] [--schema=]
 *
 * @spec openspec/specs/field-level-encryption/spec.md#requirement-the-field-encryption-key-can-be-rotated
 */
class RotateFieldEncryptionKeyCommand extends MagicTableCommand {
	use MagicColumnNameTrait;

	/**
	 * Wire the table selection, the key ring, the envelope logic and the connection.
	 *
	 * @param MagicTableSelection             $selection  Finds the tables to work on.
	 * @param FieldEncryptionKeyRing          $keyRing    Adds the new key.
	 * @param FieldEncryptionHandlerInterface $encryption Re-wraps the values.
	 * @param IDBConnection                   $db         Reads and writes the rows.
	 *
	 * @spec openspec/specs/field-level-encryption/spec.md#requirement-the-field-encryption-key-can-be-rotated
	 */
	public function __construct(
		MagicTableSelection $selection,
		private readonly FieldEncryptionKeyRing $keyRing,
		private readonly FieldEncryptionHandlerInterface $encryption,
		private readonly IDBConnection $db,
	) {
		parent::__construct(selection: $selection);
	}//end __construct()

	/**
	 * Define the command.
	 *
	 * @return void
	 */
	#[\Override]
	protected function configure(): void {
		$this->setName(name: 'openregister:encryption:rotate-key')
			->setDescription(
				'Re-wrap every encrypted field value under the active field encryption key. '
				. 'With --new-key, add a new key and make it active first. Resumable: values already under the active key are skipped.'
			)
			->addOption('new-key', null, InputOption::VALUE_NONE, 'Add a new key and make it the active one before re-wrapping');
		$this->addSelectionOptions();
	}//end configure()

	/**
	 * Add the new key when asked; a dry run adds none.
	 *
	 * @param MagicTableRun $run The run.
	 *
	 * @return bool Always true.
	 */
	#[\Override]
	protected function isReady(MagicTableRun $run): bool {
		if ($run->input->getOption('new-key') === true && $run->isDryRun() === false) {
			$run->output->writeln(sprintf('<info>Added field encryption key %s; it is now the active key.</info>', $this->keyRing->rotate()));
		}

		return true;
	}//end isReady()

	/**
	 * Only schemas with encrypted properties.
	 *
	 * @param Schema        $schema The schema.
	 * @param MagicTableRun $run    The run.
	 *
	 * @return bool
	 */
	#[\Override]
	protected function applies(Schema $schema, MagicTableRun $run): bool {
		return $schema->getEncryptedProperties() !== [];
	}//end applies()

	/**
	 * Say what is about to happen.
	 *
	 * @param MagicTableRun $run The run.
	 *
	 * @return void
	 */
	#[\Override]
	protected function announce(MagicTableRun $run): void {
		$label = 'the instance secret';
		if ($this->keyRing->activeKeyId() !== '') {
			$label = 'key ' . $this->keyRing->activeKeyId();
		}

		$run->output->writeln(sprintf('<info>Re-wrapping encrypted fields under %s%s</info>', $label, $run->dryRunNote(words: ' (dry run)')));
	}//end announce()

	/**
	 * Re-wrap every encrypted property of one table.
	 *
	 * @param MagicTableTarget $target The table.
	 * @param MagicTableRun    $run    The run.
	 *
	 * @return void
	 */
	#[\Override]
	protected function workOn(MagicTableTarget $target, MagicTableRun $run): void {
		foreach ($target->schema->getEncryptedProperties() as $property) {
			$pass = new FieldEncryptionPass(target: $target, run: $run);
			$pass->column = $this->sanitizeColumnName(name: (string) $property);
			$this->rewrapColumn(pass: $pass);
			$run->scanned += $pass->scanned;
			$run->changed += $pass->encrypted;
			$run->failed  += $pass->failed;
			$counts = [$target->label(), $property, $pass->scanned, $pass->encrypted, $pass->failed];
			$run->output->writeln(sprintf('  %s.%s: scanned=%d rewrapped=%d failed=%d', ...$counts));
		}
	}//end workOn()

	/**
	 * Report the totals; failure when any value could not be re-wrapped.
	 *
	 * @param MagicTableRun $run The run.
	 *
	 * @return int The exit code.
	 */
	#[\Override]
	protected function finish(MagicTableRun $run): int {
		$totals = [$run->tables, $run->scanned, $run->changed, $run->failed, $run->dryRunNote(words: ' (dry run — no writes performed)')];
		$run->output->writeln(sprintf('<info>Done. Tables=%d scanned=%d rewrapped=%d failed=%d%s</info>', ...$totals));
		if ($run->failed > 0) {
			$run->output->writeln('<error>Some values could not be re-wrapped; keep every old key in the ring and run again after fixing them.</error>');
			return Command::FAILURE;
		}

		return Command::SUCCESS;
	}//end finish()

	/**
	 * Re-wrap the envelopes of one column that are not under the active key.
	 *
	 * @param FieldEncryptionPass $pass The column pass.
	 *
	 * @return void
	 */
	private function rewrapColumn(FieldEncryptionPass $pass): void {
		$select = $this->db->getQueryBuilder();
		$select->select('_id', $pass->column)
			->from($pass->target->tableName)
			->where($select->expr()->isNotNull($pass->column));
		$result = $select->executeQuery();
		while (($row = $result->fetch()) !== false) {
			$this->rewrapRow(row: $row, pass: $pass);
		}

		$result->closeCursor();
	}//end rewrapColumn()

	/**
	 * Re-wrap one row's value when it is an envelope under another key.
	 *
	 * @param array<string, mixed> $row  The row.
	 * @param FieldEncryptionPass  $pass The column pass.
	 *
	 * @return void
	 */
	private function rewrapRow(array $row, FieldEncryptionPass $pass): void {
		$value = $row[$pass->column] ?? null;
		if (is_string($value) === false || $this->encryption->isEnvelope(value: $value) === false) {
			return;
		}

		$pass->scanned++;
		if ($this->encryption->needsRewrap(envelope: $value) === false) {
			return;
		}

		if ($pass->run->isDryRun() === true) {
			$pass->encrypted++;
			return;
		}

		$this->writeRewrapped(row: $row, pass: $pass);
	}//end rewrapRow()

	/**
	 * Write one row's value re-wrapped under the active key, only while the
	 * row still holds the envelope that was read; a failure is counted and
	 * reported, and the run goes on.
	 *
	 * @param array<string, mixed> $row  The row, its column holding an envelope.
	 * @param FieldEncryptionPass  $pass The column pass.
	 *
	 * @return void
	 */
	private function writeRewrapped(array $row, FieldEncryptionPass $pass): void {
		$value = (string) $row[$pass->column];
		try {
			$update = $this->db->getQueryBuilder();
			$update->update($pass->target->tableName)
				->set($pass->column, $update->createNamedParameter($this->encryption->rewrap(envelope: $value)))
				->where($update->expr()->eq('_id', $update->createNamedParameter($row['_id'], IQueryBuilder::PARAM_INT)))
				->andWhere($update->expr()->eq($pass->column, $update->createNamedParameter($value)));
			$update->executeStatement();
			$pass->encrypted++;
		} catch (\Throwable $e) {
			$pass->failed++;
			$pass->run->output->writeln(sprintf('  <error>row id=%s: could not re-wrap: %s</error>', (string) ($row['_id'] ?? '?'), $e->getMessage()));
		}
	}//end writeRewrapped()
}//end class
