<?php

/**
 * OpenRegister flows to objects command
 *
 * `occ openregister:flows:to-objects` copies every row of the flow table into an
 * object of the `flow` schema, with the same uuid, owner and organisation. Dry run
 * by default: it prints what it would copy and the counts. Pass --apply to write.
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
 * @spec openspec/changes/flows-stored-as-objects/specs/flow-storage/spec.md#requirement-every-flow-definition-is-copied-into-a-flow-object
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Command;

use OCA\OpenRegister\Service\Flow\FlowObjectCopy;
use Psr\Log\LoggerInterface;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Throwable;

/**
 * Copy the flow table into `flow` objects; dry run unless --apply.
 *
 * @spec openspec/changes/flows-stored-as-objects/specs/flow-storage/spec.md#requirement-every-flow-definition-is-copied-into-a-flow-object
 */
class FlowsToObjectsCommand extends Command {
	/**
	 * Constructor.
	 *
	 * @param FlowObjectCopy  $copy   The copy.
	 * @param LoggerInterface $logger Logger.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly FlowObjectCopy $copy,
		private readonly LoggerInterface $logger,
	) {
		parent::__construct();
	}//end __construct()

	/**
	 * Define the command name, description and options.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/flows-stored-as-objects/specs/flow-storage/spec.md#requirement-every-flow-definition-is-copied-into-a-flow-object
	 */
	#[\Override]
	protected function configure(): void {
		$this->setName(name: 'openregister:flows:to-objects')
			->setDescription('Copy every flow into an object of the flow schema, keeping its uuid. Dry run unless --apply.')
			->addOption('apply', null, InputOption::VALUE_NONE, 'Actually write. Without it the command reports what it would do.');
	}//end configure()

	/**
	 * Copy (or count) every flow, one line per flow, then the totals.
	 *
	 * @param InputInterface  $input  Console input.
	 * @param OutputInterface $output Console output.
	 *
	 * @return int The exit code: failure when a flow could not be read or written.
	 *
	 * @spec openspec/changes/flows-stored-as-objects/specs/flow-storage/spec.md#requirement-every-flow-definition-is-copied-into-a-flow-object
	 */
	#[\Override]
	protected function execute(InputInterface $input, OutputInterface $output): int {
		$apply = ((bool)$input->getOption('apply') === true);
		if ($apply === false) {
			$output->writeln('<comment>DRY RUN: nothing is written. Re-run with --apply to write.</comment>');
		}

		try {
			$flows  = $this->copy->flows();
			$copied = $this->copy->copiedUuids();
		} catch (Throwable $e) {
			$output->writeln('<error>Could not read the flows: '.$e->getMessage().'</error>');
			return Command::FAILURE;
		}

		$counts = [];
		$failed = 0;
		foreach ($flows as $flow) {
			try {
				$outcome = $this->copy->copy(flow: $flow, copied: $copied, apply: $apply);
			} catch (Throwable $e) {
				$outcome = 'failed: '.$e->getMessage();
				$failed++;
			}

			$counts[$outcome] = (($counts[$outcome] ?? 0) + 1);
			$output->writeln((string)$flow->getUuid().'  '.$outcome);
		}

		$output->writeln(self::summary(total: count($flows), counts: $counts, failed: $failed));
		$this->logger->info('OpenRegister: flows to objects', ['apply' => $apply, 'flows' => count($flows), 'failed' => $failed]);

		if ($failed > 0) {
			return Command::FAILURE;
		}

		return Command::SUCCESS;
	}//end execute()

	/**
	 * The closing line: how many flows, and how many had each outcome.
	 *
	 * @param int                $total  The number of flows read.
	 * @param array<string, int> $counts Flows per outcome.
	 * @param int                $failed The number of flows that failed.
	 *
	 * @return string The line.
	 */
	private static function summary(int $total, array $counts, int $failed): string {
		$parts = [];
		foreach ([FlowObjectCopy::COPIED, FlowObjectCopy::WOULD_COPY, FlowObjectCopy::EXISTS, FlowObjectCopy::NO_UUID] as $outcome) {
			$parts[] = $outcome.': '.($counts[$outcome] ?? 0);
		}

		$parts[] = 'failed: '.$failed;

		return $total.' flows. '.implode(', ', $parts).'.';
	}//end summary()
}//end class
