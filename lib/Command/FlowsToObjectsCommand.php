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

use OCA\OpenRegister\Db\Flow;
use OCA\OpenRegister\Service\Flow\FlowCopyRun;
use OCA\OpenRegister\Service\Flow\FlowObjectCopy;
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
	 * The command's name.
	 *
	 * @var string
	 */
	public const NAME = 'openregister:flows:to-objects';

	/**
	 * The outcome a flow that could not be written is counted under.
	 *
	 * @var string
	 */
	public const FAILED = 'failed';

	/**
	 * The outcomes the closing line counts, in order.
	 *
	 * @var list<string>
	 */
	private const COUNTED = [FlowObjectCopy::COPIED, FlowObjectCopy::WOULD_COPY, FlowObjectCopy::EXISTS, FlowObjectCopy::NO_UUID, self::FAILED];

	/**
	 * Takes the copy it runs.
	 *
	 * @param FlowObjectCopy $copy The copy.
	 */
	public function __construct(private readonly FlowObjectCopy $copy) {
		parent::__construct(name: self::NAME);
	}//end __construct()

	/**
	 * Names the --apply option; without it the run only reports.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/flows-stored-as-objects/specs/flow-storage/spec.md#requirement-every-flow-definition-is-copied-into-a-flow-object
	 */
	#[\Override]
	protected function configure(): void {
		$this->setDescription(description: 'Copy every flow into an object of the flow schema, keeping its uuid. Dry run unless --apply.');
		$this->addOption(name: 'apply', mode: InputOption::VALUE_NONE, description: 'Write. Without it the command reports what it would do.');
	}//end configure()

	/**
	 * Copy (or count) every flow, one line per flow, then the totals.
	 *
	 * @param InputInterface  $input  Console input.
	 * @param OutputInterface $output Console output.
	 *
	 * @return int The exit code: failure when the flows could not be read or one could not be written.
	 *
	 * @spec openspec/changes/flows-stored-as-objects/specs/flow-storage/spec.md#requirement-every-flow-definition-is-copied-into-a-flow-object
	 */
	#[\Override]
	protected function execute(InputInterface $input, OutputInterface $output): int {
		$started = $this->start(apply: ((bool)$input->getOption('apply') === true), output: $output);
		if ($started === null) {
			return Command::FAILURE;
		}

		[$counts, $lines] = $this->copyAll(flows: $started[0], run: $started[1]);
		$output->writeln($lines);
		$output->writeln(self::summary(counts: $counts));

		if ($counts[self::FAILED] > 0) {
			return Command::FAILURE;
		}

		return Command::SUCCESS;
	}//end execute()

	/**
	 * The flows and the run, or null when the flows cannot be read; a dry run says so first.
	 *
	 * @param bool            $apply  Whether the run writes.
	 * @param OutputInterface $output Console output.
	 *
	 * @return array{0: list<Flow>, 1: FlowCopyRun}|null The flows and the run, or null.
	 */
	private function start(bool $apply, OutputInterface $output): ?array {
		if ($apply === false) {
			$output->writeln('<comment>DRY RUN: nothing is written. Re-run with --apply to write.</comment>');
		}

		try {
			return [$this->copy->flows(), $this->copy->startRun(apply: $apply)];
		} catch (Throwable $e) {
			$output->writeln('<error>Could not read the flows: '.$e->getMessage().'</error>');
			return null;
		}
	}//end start()

	/**
	 * Copy every flow: the count per outcome and one line per flow.
	 *
	 * @param list<Flow>  $flows The flows.
	 * @param FlowCopyRun $run   The run.
	 *
	 * @return array{0: array<string, int>, 1: list<string>} The counts and the lines.
	 */
	private function copyAll(array $flows, FlowCopyRun $run): array {
		$counts = array_fill_keys(self::COUNTED, 0);
		$lines  = [];
		foreach ($flows as $flow) {
			[$outcome, $lines[]] = $this->copyOne(flow: $flow, run: $run);
			$counts[$outcome]++;
		}

		return [$counts, $lines];
	}//end copyAll()

	/**
	 * Copy one flow: the outcome it counts under and the line that reports it.
	 *
	 * @param Flow        $flow The flow.
	 * @param FlowCopyRun $run  The run.
	 *
	 * @return array{0: string, 1: string} The outcome and the line.
	 */
	private function copyOne(Flow $flow, FlowCopyRun $run): array {
		try {
			$outcome = $this->copy->copy(flow: $flow, run: $run);
			return [$outcome, (string)$flow->getUuid().'  '.$outcome];
		} catch (Throwable $e) {
			return [self::FAILED, (string)$flow->getUuid().'  failed: '.$e->getMessage()];
		}
	}//end copyOne()

	/**
	 * The closing line: how many flows, and how many had each outcome.
	 *
	 * @param array<string, int> $counts Flows per outcome.
	 *
	 * @return string The line.
	 */
	private static function summary(array $counts): string {
		$parts = [];
		foreach ($counts as $outcome => $count) {
			$parts[] = $outcome.': '.$count;
		}

		return array_sum($counts).' flows. '.implode(', ', $parts).'.';
	}//end summary()
}//end class
