<?php

/**
 * OpenRegister document-store:move command
 *
 * Moves the managed documents, register by register, into a root on another
 * storage, keeping every reference, publication link, tag and earlier version;
 * or, with --purge-source, deletes the old tree once every file in it has a
 * verified copy.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Command
 * @package  OCA\OpenRegister\Command
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/file-actions/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Command;

use OCA\OpenRegister\Service\File\DocumentMoveOutcome;
use OCA\OpenRegister\Service\File\DocumentStoreMove;
use OCA\OpenRegister\Service\File\DocumentStoreMoveOptions;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Move the document store, or purge the old one.
 *
 * @spec openspec/specs/file-actions/spec.md
 */
class DocumentStoreMoveCommand extends Command {
	/**
	 * The options: name => [mode, description].
	 *
	 * @var array<string, array{0: int, 1: string}>
	 */
	private const OPTIONS = [
		'to'                       => [
			InputOption::VALUE_REQUIRED,
			'The target folder in the openregister account\'s home, on the new storage.',
		],
		'register'                 => [InputOption::VALUE_REQUIRED, 'Move only this register (its id).'],
		'dry-run'                  => [InputOption::VALUE_NONE, 'Report what would be moved and what would stop it; change nothing.'],
		'without-earlier-versions' => [
			InputOption::VALUE_NONE,
			'Move files with earlier versions to a target that keeps none, recording it per file.',
		],
		'purge-source'             => [
			InputOption::VALUE_NONE,
			'Delete the old tree, only when every file in it has a verified copy.',
		],
	];

	/**
	 * Constructor.
	 *
	 * @param DocumentStoreMove $move The move.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	public function __construct(
		private readonly DocumentStoreMove $move,
	) {
		parent::__construct();
	}//end __construct()

	/**
	 * Name, describe and declare the options.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	#[\Override]
	protected function configure(): void {
		$this->setName(name: 'openregister:document-store:move')
			->setDescription(description: 'Move OpenRegister\'s documents to a folder on another storage, or purge the old one.');
		foreach (self::OPTIONS as $name => [$mode, $description]) {
			$this->addOption(name: $name, mode: $mode, description: $description);
		}
	}//end configure()

	/**
	 * Run the move or the purge and print the report.
	 *
	 * @param InputInterface  $input  Console input.
	 * @param OutputInterface $output Console output.
	 *
	 * @return int Command::SUCCESS, or Command::FAILURE when anything was refused.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	#[\Override]
	protected function execute(InputInterface $input, OutputInterface $output): int {
		if ($input->getOption('purge-source') === true) {
			return $this->purge(output: $output);
		}

		$options = $this->options(input: $input, output: $output);
		if ($options === null) {
			return Command::FAILURE;
		}

		return $this->runMove(options: $options, output: $output);
	}//end execute()

	/**
	 * Run the move and print every register's outcome and the root switch.
	 *
	 * @param DocumentStoreMoveOptions $options The run's options.
	 * @param OutputInterface          $output  Console output.
	 *
	 * @return int Command::SUCCESS, or Command::FAILURE when anything was refused.
	 */
	private function runMove(DocumentStoreMoveOptions $options, OutputInterface $output): int {
		try {
			$result = $this->move->move(options: $options);
		} catch (\Throwable $e) {
			$output->writeln(messages: sprintf('<error>%s</error>', $e->getMessage()));
			return Command::FAILURE;
		}

		if ($this->printReport(result: $result, options: $options, output: $output) === true) {
			return Command::FAILURE;
		}

		return Command::SUCCESS;
	}//end runMove()

	/**
	 * Print every register's outcome and, when it happened, the root switch.
	 *
	 * @param array{outcomes: list<DocumentMoveOutcome>, rootSwitched: bool} $result  The move's result.
	 * @param DocumentStoreMoveOptions                                       $options The run's options.
	 * @param OutputInterface                                                $output  Console output.
	 *
	 * @return bool Whether any register was refused.
	 */
	private function printReport(array $result, DocumentStoreMoveOptions $options, OutputInterface $output): bool {
		$refused = $this->printOutcomes(outcomes: $result['outcomes'], output: $output);
		if ($result['rootSwitched'] === true) {
			$output->writeln(messages: sprintf('Every register is switched: the document store root is now "%s".', $options->targetPath()));
		}

		return $refused;
	}//end printReport()

	/**
	 * The run's options from the input, or null after printing why they are refused.
	 *
	 * @param InputInterface  $input  Console input.
	 * @param OutputInterface $output Console output.
	 *
	 * @return DocumentStoreMoveOptions|null
	 */
	private function options(InputInterface $input, OutputInterface $output): ?DocumentStoreMoveOptions {
		$refusal = self::optionsRefusal(input: $input);
		if ($refusal !== null) {
			$output->writeln(messages: sprintf('<error>%s</error>', $refusal));
			return null;
		}

		return new DocumentStoreMoveOptions(
			target: (string)$input->getOption('to'),
			registerId: self::registerId(value: $input->getOption('register')),
			dryRun: ($input->getOption('dry-run') === true),
			withoutVersions: ($input->getOption('without-earlier-versions') === true),
		);
	}//end options()

	/**
	 * Why the input's options are refused, or null when they are usable.
	 *
	 * @param InputInterface $input Console input.
	 *
	 * @return string|null
	 */
	private static function optionsRefusal(InputInterface $input): ?string {
		if ((string)$input->getOption('to') === '') {
			return 'Pass --to with the target folder, or --purge-source.';
		}

		$register = $input->getOption('register');
		if ($register !== null && self::registerId(value: $register) === null) {
			return '--register takes a register id.';
		}

		return null;
	}//end optionsRefusal()

	/**
	 * Print every register's outcome.
	 *
	 * @param list<DocumentMoveOutcome> $outcomes The outcomes.
	 * @param OutputInterface           $output   Console output.
	 *
	 * @return bool Whether any register was refused.
	 */
	private function printOutcomes(array $outcomes, OutputInterface $output): bool {
		$refused = false;
		foreach ($outcomes as $outcome) {
			$this->printOutcome(outcome: $outcome, output: $output);
			if ($outcome->isRefused() === true) {
				$refused = true;
			}
		}

		return $refused;
	}//end printOutcomes()

	/**
	 * Purge the renamed old tree and print what stopped it.
	 *
	 * @param OutputInterface $output Console output.
	 *
	 * @return int
	 */
	private function purge(OutputInterface $output): int {
		$result = $this->move->purge();
		if ($result['path'] === null) {
			$output->writeln(messages: 'There is no old document tree to purge.');
			return Command::SUCCESS;
		}

		if ($result['deleted'] === true) {
			$output->writeln(messages: sprintf('Deleted the old document tree "%s".', $result['path']));
			return Command::SUCCESS;
		}

		self::printPurgeRefusal(path: $result['path'], unmapped: $result['unmapped'], output: $output);
		return Command::FAILURE;
	}//end purge()

	/**
	 * Print why the purge deleted nothing: the items without a verified copy.
	 *
	 * @param string          $path     The old tree.
	 * @param list<string>    $unmapped The items without a verified copy.
	 * @param OutputInterface $output   Console output.
	 *
	 * @return void
	 */
	private static function printPurgeRefusal(string $path, array $unmapped, OutputInterface $output): void {
		$output->writeln(
			messages: sprintf('<error>Nothing deleted: %d items in "%s" have no verified copy:</error>', count($unmapped), $path)
		);
		self::printList(prefix: '  ', lines: $unmapped, output: $output);
	}//end printPurgeRefusal()

	/**
	 * Print one register's line, its refusals and its notes.
	 *
	 * @param DocumentMoveOutcome $outcome The register's outcome.
	 * @param OutputInterface     $output  Console output.
	 *
	 * @return void
	 */
	private function printOutcome(DocumentMoveOutcome $outcome, OutputInterface $output): void {
		$output->writeln(messages: self::outcomeLine(outcome: $outcome));
		self::printList(prefix: '  refused: ', lines: $outcome->refusals, output: $output);
		self::printList(prefix: '  note: ', lines: $outcome->notes, output: $output);
	}//end printOutcome()

	/**
	 * One register's summary line.
	 *
	 * @param DocumentMoveOutcome $outcome The register's outcome.
	 *
	 * @return string
	 */
	private static function outcomeLine(DocumentMoveOutcome $outcome): string {
		$state = $outcome->state;
		if ($outcome->isRefused() === true) {
			$state = DocumentMoveOutcome::REFUSED;
		}

		$counts = [$outcome->folders, $outcome->files, $outcome->versions, $outcome->shares, $outcome->objects];
		return sprintf(
			'Register %d (%s): %s; %d folders, %d files, %d earlier versions, %d shares, %d objects.',
			$outcome->registerId,
			$outcome->name,
			$state,
			...$counts
		);
	}//end outcomeLine()

	/**
	 * Print each line with a prefix.
	 *
	 * @param string          $prefix The prefix.
	 * @param list<string>    $lines  The lines.
	 * @param OutputInterface $output Console output.
	 *
	 * @return void
	 */
	private static function printList(string $prefix, array $lines, OutputInterface $output): void {
		foreach ($lines as $line) {
			$output->writeln(messages: $prefix.$line);
		}
	}//end printList()

	/**
	 * The --register value as an id, or null.
	 *
	 * @param mixed $value The option value.
	 *
	 * @return int|null
	 */
	private static function registerId(mixed $value): ?int {
		if (is_string($value) === true && ctype_digit($value) === true) {
			return (int)$value;
		}

		return null;
	}//end registerId()
}//end class
