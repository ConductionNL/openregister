<?php

/**
 * OpenRegister object-index:rebuild command
 *
 * Fills the object index from every magic table and marks it complete.
 * Without --restart it continues from the backfill's cursor; with it, every
 * table is copied again.
 *
 * @category Command
 * @package  OCA\OpenRegister\Command
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/changes/object-write-sub-500ms/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Command;

use OCA\OpenRegister\Db\ObjectIndexBackfill;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Rebuilds the object index.
 *
 * @spec openspec/changes/object-write-sub-500ms/tasks.md
 */
class RebuildObjectIndexCommand extends Command {
	/**
	 * Constructor.
	 *
	 * @param ObjectIndexBackfill $backfill Copies the magic tables into the index.
	 */
	public function __construct(
		private readonly ObjectIndexBackfill $backfill,
	) {
		parent::__construct();
	}//end __construct()

	/**
	 * Configure the command.
	 *
	 * @return void
	 */
	#[\Override]
	protected function configure(): void {
		$this->setName(name: 'openregister:object-index:rebuild')
			->setDescription(description: 'Fill the object index from every magic table, so a bare identifier is one probe')
			->addOption('restart', null, InputOption::VALUE_NONE, 'Copy every table again instead of continuing from the cursor');
	}//end configure()

	/**
	 * Run the backfill to the end.
	 *
	 * @param InputInterface  $input  The input.
	 * @param OutputInterface $output The output.
	 *
	 * @return int 0 when the index is complete, 1 when a table could not be copied.
	 */
	#[\Override]
	protected function execute(InputInterface $input, OutputInterface $output): int {
		$report = $this->backfill->run(
			budgetSeconds: null,
			restart: (bool)$input->getOption('restart'),
			progress: static function (string $table, int $rows) use ($output): void {
				$output->writeln(sprintf('%s: %d', $table, $rows), OutputInterface::VERBOSITY_VERBOSE);
			}
		);

		return self::reported(report: $report, output: $output);
	}//end execute()

	/**
	 * Write the backfill's outcome and answer the exit code: 0 when the index is complete.
	 *
	 * @param array<string, mixed> $report The backfill's report: rows, tables, complete and failed.
	 * @param OutputInterface      $output The console output.
	 *
	 * @return integer The exit code.
	 */
	private static function reported(array $report, OutputInterface $output): int {
		$output->writeln(sprintf('Indexed %d object(s) from %d table(s).', $report['rows'], $report['tables']));
		if ($report['complete'] === false) {
			$output->writeln('<error>Not complete; these tables could not be copied: ' . implode(', ', $report['failed']) . '</error>');
			return 1;
		}

		$output->writeln('The object index is complete.');
		return 0;
	}//end reported()
}//end class
