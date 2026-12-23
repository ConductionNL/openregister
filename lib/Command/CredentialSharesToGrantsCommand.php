<?php

/**
 * OpenRegister credential shares to grants command
 *
 * `occ openregister:credentials:shares-to-grants` writes, for every entry of
 * every brokered credential's `sharedWith[]` list, the object grant carrying
 * `use` that admits the same principal (object-level-sharing-and-private-scope
 * 8.3). The broker reads both, so the run changes no verdict; it is what lets
 * the list be retired later (8.5).
 *
 * Dry run by default: it prints what it would grant and the counts. Pass
 * --apply to write. Pass --rollback (with --apply to write) to revoke only the
 * grants an earlier run made, which carry the migration's note.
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
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Command;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\Sharing\CredentialShareGrantMigration;
use Psr\Log\LoggerInterface;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Throwable;

/**
 * Move brokered credentials' share lists onto object grants.
 *
 * @spec openspec/changes/object-level-sharing-and-private-scope/specs/object-level-sharing/spec.md#requirement-a-credentials-share-list-moves-onto-object-grants
 */
class CredentialSharesToGrantsCommand extends Command {
	/**
	 * Constructor.
	 *
	 * @param CredentialShareGrantMigration $migration The migration.
	 * @param LoggerInterface               $logger    Logger.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly CredentialShareGrantMigration $migration,
		private readonly LoggerInterface $logger,
	) {
		parent::__construct();
	}//end __construct()

	/**
	 * Define the command name, description and options.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/object-level-sharing-and-private-scope/specs/object-level-sharing/spec.md#requirement-a-credentials-share-list-moves-onto-object-grants
	 */
	#[\Override]
	protected function configure(): void {
		$this->setName(name: 'openregister:credentials:shares-to-grants')
			->setDescription(
				'Write the object grant (verb use) that each entry of a brokered credential\'s share list stands for. '
				. 'Dry run unless --apply.'
			)
			->addOption('apply', null, InputOption::VALUE_NONE, 'Actually write. Without it the command reports what it would do.')
			->addOption(
				'rollback',
				null,
				InputOption::VALUE_NONE,
				'Revoke the grants an earlier run made (those carrying the migration note); grants made by hand stay.'
			);
	}//end configure()

	/**
	 * Run the migration (or its rollback) over every credential.
	 *
	 * @param InputInterface  $input  Console input.
	 * @param OutputInterface $output Console output.
	 *
	 * @return int The exit code.
	 *
	 * @spec openspec/changes/object-level-sharing-and-private-scope/specs/object-level-sharing/spec.md#requirement-a-credentials-share-list-moves-onto-object-grants
	 */
	#[\Override]
	protected function execute(InputInterface $input, OutputInterface $output): int {
		$run = $this->runFrom(input: $input);
		$credentials = $this->readCredentials(run: $run, output: $output);
		if ($credentials === null) {
			return Command::FAILURE;
		}

		foreach ($credentials as $credential) {
			$outcomes = $this->linesFor(credential: $credential, run: $run);
			$output->writeln($run->record(uuid: (string)$credential->getUuid(), outcomes: $outcomes));
		}

		$output->writeln($run->summaryLine());
		$this->logger->info('OpenRegister: credential shares to grants', $run->logContext());

		return $run->exitCode();
	}//end execute()

	/**
	 * The run the command line asks for: dry run or --apply, forward or --rollback.
	 *
	 * @param InputInterface $input Console input.
	 *
	 * @return CredentialSharesRun The run.
	 */
	private function runFrom(InputInterface $input): CredentialSharesRun {
		return new CredentialSharesRun(
			apply: ((bool)$input->getOption('apply') === true),
			rollback: ((bool)$input->getOption('rollback') === true)
		);
	}//end runFrom()

	/**
	 * The credentials to run over, or null when the run stops before it starts.
	 *
	 * A refusal stops the run before anything is read; a dry run says so first.
	 *
	 * @param CredentialSharesRun $run    The run.
	 * @param OutputInterface     $output Console output.
	 *
	 * @return array<int, ObjectEntity>|null The credentials, or null when the run failed.
	 */
	private function readCredentials(CredentialSharesRun $run, OutputInterface $output): ?array {
		if ($this->refused(output: $output) === true) {
			return null;
		}

		if ($run->apply === false) {
			$output->writeln('<comment>DRY RUN: nothing is written. Re-run with --apply to write.</comment>');
		}

		try {
			return $this->migration->credentials();
		} catch (Throwable $e) {
			$output->writeln('<error>Could not read the credentials: '.$e->getMessage().'</error>');
			return null;
		}
	}//end readCredentials()

	/**
	 * Whether the migration refuses to run, saying why when it does.
	 *
	 * @param OutputInterface $output Console output.
	 *
	 * @return bool True when the run must stop.
	 */
	private function refused(OutputInterface $output): bool {
		$refusal = $this->migration->refusal();
		if ($refusal === '') {
			return false;
		}

		$output->writeln('<error>'.$refusal.'</error>');
		return true;
	}//end refused()

	/**
	 * The outcome lines for one credential, forward or back.
	 *
	 * @param ObjectEntity        $credential The credential.
	 * @param CredentialSharesRun $run        The run: whether to write and whether to roll back.
	 *
	 * @return array<int, array{principal: string, outcome: string}> The lines.
	 */
	private function linesFor(ObjectEntity $credential, CredentialSharesRun $run): array {
		try {
			if ($run->rollback === true) {
				return $this->migration->rollBack(credential: $credential, apply: $run->apply);
			}

			return $this->migration->migrate(credential: $credential, apply: $run->apply);
		} catch (Throwable $e) {
			return [['principal' => '*', 'outcome' => 'failed: '.$e->getMessage()]];
		}
	}//end linesFor()
}//end class
