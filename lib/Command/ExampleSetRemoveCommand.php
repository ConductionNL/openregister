<?php

/**
 * OpenRegister example-set remove command
 *
 * `occ openregister:example-set:remove <set>` deletes exactly what an install
 * of the set made, as its record says. Exit codes: 0 everything recorded is
 * gone (or nothing was installed), 2 something could not be removed, each
 * named and kept in the record.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Command
 * @package  OCA\OpenRegister\Command
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/specs/example-sets/spec.md#requirement-remove-deletes-exactly-what-the-install-made-req-exs-007
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Command;

use OCA\OpenRegister\Service\ExampleSet\ExampleSetAdminServiceInterface;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetRemoverInterface;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Remove an installed example set.
 *
 * @spec openspec/specs/example-sets/spec.md#requirement-remove-deletes-exactly-what-the-install-made-req-exs-007
 */
class ExampleSetRemoveCommand extends Command {
	/**
	 * How a `left` line that is a sentence of its own begins; any other line is an adopted account.
	 *
	 * @var array<int, string>
	 */
	private const NOTES = ['app config ', 'user preference ', 'OpenRegister organisation ', 'change '];

	/**
	 * Constructor.
	 *
	 * @param ExampleSetRemoverInterface           $remover Deletes what the record holds.
	 * @param ExampleSetAdminServiceInterface|null $admin   Runs started over HTTP; a set with one queued or running is refused here.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly ExampleSetRemoverInterface $remover,
		private readonly ?ExampleSetAdminServiceInterface $admin=null,
	) {
		parent::__construct();
	}//end __construct()

	/**
	 * Name and describe the command.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-remove-deletes-exactly-what-the-install-made-req-exs-007
	 */
	#[\Override]
	protected function configure(): void {
		$this->setName(name: 'openregister:example-set:remove')
			->setDescription(description: 'Remove exactly what an install of an example set made: objects, memberships, groups and accounts')
			->addArgument(name: 'set', mode: InputArgument::REQUIRED, description: 'The set id');
	}//end configure()

	/**
	 * Remove the set and report.
	 *
	 * @param InputInterface  $input  The command input.
	 * @param OutputInterface $output The command output.
	 *
	 * @return int 0 or 2; see the class.
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-remove-deletes-exactly-what-the-install-made-req-exs-007
	 */
	#[\Override]
	protected function execute(InputInterface $input, OutputInterface $output): int {
		$set  = trim((string) $input->getArgument('set'));
		$busy = ExampleSetAdminBusy::message(admin: $this->admin, set: $set);
		if ($busy !== null) {
			$output->writeln('<error>'.$busy.'</error>');
			return self::FAILURE;
		}

		$report = $this->remover->remove(set: $set);
		if ($report['installed'] === false) {
			$output->writeln('Example set '.$set.' is not installed on this instance; nothing to remove.');
			return self::SUCCESS;
		}

		return $this->printReport(report: $report, output: $output);
	}//end execute()

	/**
	 * Print what was removed, what was left in place and what failed; answer the exit code.
	 *
	 * @param array<string, mixed> $report The remover's report of an installed set.
	 * @param OutputInterface      $output The command output.
	 *
	 * @return int The exit code.
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-remove-deletes-exactly-what-the-install-made-req-exs-007
	 */
	private function printReport(array $report, OutputInterface $output): int {
		foreach ($report['removed'] as $kind => $count) {
			$output->writeln('Removed '.$kind.': '.$count);
		}

		$this->printLeft(left: $report['left'], output: $output);

		return $this->reportFailed(failed: $report['failed'], output: $output);
	}//end printReport()

	/**
	 * Print what was left in place: a note of its own, or an account the set adopted.
	 *
	 * @param array<int, string> $left   The remover's `left` lines.
	 * @param OutputInterface    $output The command output.
	 *
	 * @return void
	 */
	private function printLeft(array $left, OutputInterface $output): void {
		foreach ($left as $line) {
			if ($this->isNote(left: $line) === true) {
				$output->writeln('Left in place: '.$line.'.');
				continue;
			}

			$output->writeln('Left in place: account '.$line.', which the set adopted and did not create.');
		}
	}//end printLeft()

	/**
	 * Print what could not be removed, and pick the exit code.
	 *
	 * @param array<int, string> $failed The remover's `failed` lines.
	 * @param OutputInterface    $output The command output.
	 *
	 * @return int INCOMPLETE when something stays, SUCCESS otherwise.
	 */
	private function reportFailed(array $failed, OutputInterface $output): int {
		foreach ($failed as $line) {
			$output->writeln('<error>Not removed: '.$line.'</error>');
		}

		if ($failed !== []) {
			$output->writeln('<error>Some of the set is still here and stays in its record; run remove again once the cause is fixed.</error>');
			return ExampleSetInstallCommand::INCOMPLETE;
		}

		return self::SUCCESS;
	}//end reportFailed()

	/**
	 * Whether a `left` line is a sentence of its own and not an adopted account's id.
	 *
	 * @param string $left The line.
	 *
	 * @return bool
	 */
	private function isNote(string $left): bool {
		foreach (self::NOTES as $prefix) {
			if (str_starts_with($left, $prefix) === true) {
				return true;
			}
		}

		return false;
	}//end isNote()
}//end class
