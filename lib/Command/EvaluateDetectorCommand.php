<?php

/**
 * OpenRegister Evaluate Detector Command
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Command
 * @package   OCA\OpenRegister\Command
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://www.OpenRegister.app
 *
 * @spec openspec/changes/anonymisation-discloses-itself/specs/anonymisation-disclosure/spec.md#requirement-precision-and-recall-are-measured-over-a-named-corpus-and-published-with-the-detector-version-req-adi-002
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Command;

use InvalidArgumentException;
use OCA\OpenRegister\Service\Anonymisation\DetectorEvaluation;
use OCA\OpenRegister\Service\Anonymisation\DetectorEvaluationService;
use OCA\OpenRegister\Service\Anonymisation\EvaluationCorpusReader;
use Psr\Container\ContainerInterface;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * `occ openregister:anonymisation:evaluate`: run a detection backend over the
 * evaluation corpus and store precision, recall and support per entity type
 * with the corpus and the detector version (REQ-ADI-002).
 *
 * The service is fetched when the command runs, not when occ starts, so the
 * anonymisation services do not join every occ bootstrap.
 *
 * @category Command
 * @package  OCA\OpenRegister\Command
 *
 * @spec openspec/changes/anonymisation-discloses-itself/specs/anonymisation-disclosure/spec.md#requirement-precision-and-recall-are-measured-over-a-named-corpus-and-published-with-the-detector-version-req-adi-002
 */
class EvaluateDetectorCommand extends Command {

	/**
	 * The command name.
	 */
	public const NAME = 'openregister:anonymisation:evaluate';

	/**
	 * The corpus shipped with the app, relative to the app directory.
	 */
	public const DEFAULT_CORPUS = 'tests/Fixtures/anonymisation-eval/nl-woo-synthetic';

	/**
	 * Constructor.
	 *
	 * @param ContainerInterface $container Serves the evaluation service when the command runs.
	 *
	 * @spec openspec/changes/anonymisation-discloses-itself/specs/anonymisation-disclosure/spec.md#requirement-precision-and-recall-are-measured-over-a-named-corpus-and-published-with-the-detector-version-req-adi-002
	 */
	public function __construct(
		private readonly ContainerInterface $container,
	) {
		parent::__construct();
	}//end __construct()

	/**
	 * Name, description and options.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/anonymisation-discloses-itself/specs/anonymisation-disclosure/spec.md#requirement-precision-and-recall-are-measured-over-a-named-corpus-and-published-with-the-detector-version-req-adi-002
	 */
	#[\Override]
	protected function configure(): void {
		$this->setName(name: self::NAME)
			->setDescription(
				description: 'Measure precision and recall of a detection backend over an annotated corpus '
					. 'and store them with the detector version'
			);
		$this->addOptions();
	}//end configure()

	/**
	 * The corpus, method and json options.
	 *
	 * @return void
	 */
	private function addOptions(): void {
		$this->addValueOption(
			name: 'corpus',
			description: 'The corpus directory (holding corpus.json); defaults to the shipped nl-woo-synthetic corpus'
		);
		$this->addValueOption(
			name: 'method',
			description: 'The backend to measure (regex, presidio, openanonymiser, llm, hybrid); defaults to the effective one'
		);
		$this->addOption(name: 'json', shortcut: null, mode: InputOption::VALUE_NONE, description: 'Print the result as JSON');
	}//end addOptions()

	/**
	 * Add an option that takes a value.
	 *
	 * @param string $name        The option name.
	 * @param string $description The option description.
	 *
	 * @return void
	 */
	private function addValueOption(string $name, string $description): void {
		$this->addOption(name: $name, shortcut: null, mode: InputOption::VALUE_REQUIRED, description: $description);
	}//end addValueOption()

	/**
	 * Run the evaluation and print the figures.
	 *
	 * @param InputInterface  $input  The input.
	 * @param OutputInterface $output The output.
	 *
	 * @return int 0 when measured, 1 when the corpus or the backend is refused.
	 *
	 * @spec openspec/changes/anonymisation-discloses-itself/specs/anonymisation-disclosure/spec.md#requirement-precision-and-recall-are-measured-over-a-named-corpus-and-published-with-the-detector-version-req-adi-002
	 */
	#[\Override]
	protected function execute(InputInterface $input, OutputInterface $output): int {
		$evaluation = $this->measure(input: $input, output: $output);
		if ($evaluation === null) {
			return 1;
		}

		if ($input->getOption('json') === true) {
			$output->writeln((string) json_encode($evaluation, JSON_PRESERVE_ZERO_FRACTION));

			return 0;
		}

		$this->printFigures(evaluation: $evaluation, output: $output);

		return 0;
	}//end execute()

	/**
	 * Run the evaluation, or print why the corpus or the backend is refused.
	 *
	 * @param InputInterface  $input  The input.
	 * @param OutputInterface $output The output.
	 *
	 * @return DetectorEvaluation|null The figures, or null when refused.
	 */
	private function measure(InputInterface $input, OutputInterface $output): ?DetectorEvaluation {
		$service = $this->container->get(DetectorEvaluationService::class);
		$method  = (string) ($input->getOption('method') ?? '');
		if ($method === '') {
			$method = $service->effectiveMethod();
		}

		try {
			$corpus = $this->container->get(EvaluationCorpusReader::class)->read(directory: $this->corpusDirectory(option: $input->getOption('corpus')));

			return $service->evaluate(corpus: $corpus, method: $method);
		} catch (InvalidArgumentException $exception) {
			$output->writeln('<error>' . $exception->getMessage() . '</error>');

			return null;
		}
	}//end measure()

	/**
	 * Print the figures per entity type under a heading naming the method and corpus.
	 *
	 * @param DetectorEvaluation $evaluation The figures.
	 * @param OutputInterface    $output     The output.
	 *
	 * @return void
	 */
	private function printFigures(DetectorEvaluation $evaluation, OutputInterface $output): void {
		$output->writeln(
			sprintf('%s over %s version %s, measured %s:', $evaluation->method, $evaluation->corpus, $evaluation->corpusVersion, $evaluation->measuredAt)
		);
		foreach ($evaluation->types as $type => $figures) {
			$output->writeln(self::figureLine(type: (string)$type, figures: $figures));
		}
	}//end printFigures()

	/**
	 * One entity type's line: precision, recall and support.
	 *
	 * @param string               $type    The entity type.
	 * @param array<string, mixed> $figures Its precision, recall and support.
	 *
	 * @return string
	 */
	private static function figureLine(string $type, array $figures): string {
		return sprintf(
			'  %-13s precision %s  recall %s  support %d',
			$type,
			self::share(value: $figures['precision']),
			self::share(value: $figures['recall']),
			$figures['support']
		);
	}//end figureLine()

	/**
	 * The corpus directory: the option, else the shipped corpus.
	 *
	 * @param mixed $option The --corpus option.
	 *
	 * @return string
	 */
	private function corpusDirectory(mixed $option): string {
		if (is_string($option) === true && $option !== '') {
			return $option;
		}

		return dirname(__DIR__, 2) . '/' . self::DEFAULT_CORPUS;
	}//end corpusDirectory()

	/**
	 * A share as a percentage, or "n/a" when there is none.
	 *
	 * @param mixed $value The share, 0 to 1, or null.
	 *
	 * @return string
	 */
	private static function share(mixed $value): string {
		if (is_float($value) === false && is_int($value) === false) {
			return 'n/a';
		}

		return sprintf('%.1f%%', ((float)$value * 100.0));
	}//end share()
}//end class
