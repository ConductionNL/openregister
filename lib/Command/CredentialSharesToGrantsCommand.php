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
	 */
	protected function execute(InputInterface $input, OutputInterface $output): int {
		$apply = ((bool)$input->getOption('apply') === true);
		$rollback = ((bool)$input->getOption('rollback') === true);

		$refusal = $this->migration->refusal();
		if ($refusal !== '') {
			$output->writeln('<error>'.$refusal.'</error>');
			return Command::FAILURE;
		}

		if ($apply === false) {
			$output->writeln('<comment>DRY RUN: nothing is written. Re-run with --apply to write.</comment>');
		}

		try {
			$credentials = $this->migration->credentials();
		} catch (Throwable $e) {
			$output->writeln('<error>Could not read the credentials: '.$e->getMessage().'</error>');
			return Command::FAILURE;
		}

		$tally = ['credentials' => count($credentials), 'lines' => 0, 'failed' => 0];
		foreach ($credentials as $credential) {
			$lines = $this->linesFor(credential: $credential, apply: $apply, rollback: $rollback);
			foreach ($lines as $line) {
				$output->writeln(sprintf('%s %s: %s', (string)$credential->getUuid(), $line['principal'], $line['outcome']));
				$tally['lines']++;
				if (str_starts_with($line['outcome'], 'failed') === true) {
					$tally['failed']++;
				}
			}
		}

		$output->writeln($this->summaryLine(tally: $tally, apply: $apply, rollback: $rollback));

		$this->logger->info(
			'OpenRegister: credential shares to grants',
			$tally + ['apply' => $apply, 'rollback' => $rollback]
		);

		if ($tally['failed'] > 0) {
			return Command::FAILURE;
		}

		return Command::SUCCESS;
	}//end execute()

	/**
	 * The closing line: how many credentials and lines were read and how many failed.
	 *
	 * @param array{credentials: int, lines: int, failed: int} $tally    The counts.
	 * @param bool                                             $apply    Whether the run wrote.
	 * @param bool                                             $rollback Whether the run rolled grants back.
	 *
	 * @return string The line.
	 *
	 * @spec openspec/changes/object-level-sharing-and-private-scope/specs/object-level-sharing/spec.md#requirement-a-credentials-share-list-moves-onto-object-grants
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) The two run options of the command, read once in execute()
	 */
	private function summaryLine(array $tally, bool $apply, bool $rollback): string {
		$prefix = 'DRY RUN: ';
		if ($apply === true) {
			$prefix = '';
		}

		$counted = 'share entries';
		if ($rollback === true) {
			$counted = 'migrated grants';
		}

		return sprintf('%s%d credentials, %d %s, %d failed.', $prefix, $tally['credentials'], $tally['lines'], $counted, $tally['failed']);
	}//end summaryLine()

	/**
	 * The outcome lines for one credential, forward or back.
	 *
	 * @param ObjectEntity $credential The credential.
	 * @param bool                              $apply      Whether to write.
	 * @param bool                              $rollback   Whether to roll back.
	 *
	 * @return array<int, array{principal: string, outcome: string}> The lines.
	 */
	private function linesFor(ObjectEntity $credential, bool $apply, bool $rollback): array {
		try {
			if ($rollback === true) {
				return $this->migration->rollBack(credential: $credential, apply: $apply);
			}

			return $this->migration->migrate(credential: $credential, apply: $apply);
		} catch (Throwable $e) {
			return [['principal' => '*', 'outcome' => 'failed: '.$e->getMessage()]];
		}
	}//end linesFor()
}//end class
