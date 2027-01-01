<?php

/**
 * OpenRegister `openregister:translations:backfill-source-language` command.
 *
 * Idempotent one-shot back-fill for the `source_language` column added by
 * migration `Version1Date20260520120000`. Reads every register's
 * default language and updates every translation row whose
 * `source_language` is still the empty NOT-NULL default. Subsequent runs
 * report "0 rows updated".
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
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/specs/i18n-source-of-truth/spec.md#requirement-the-openregister_translations-table-must-include-a-source_language-column
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Command;

use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\TranslationSourceLanguageBackfillInterface;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Back-fills `openregister_translations.source_language` from each row's
 * parent register default language.
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)
 *
 * @spec openspec/specs/i18n-source-of-truth/spec.md#requirement-the-openregister_translations-table-must-include-a-source_language-column
 */
class BackfillTranslationSourceLanguageCommand extends Command {
	/**
	 * Wire the mappers used by the command.
	 *
	 * @param RegisterMapperInterface $registerMapper Register lookup mapper.
	 * @param TranslationSourceLanguageBackfillInterface $translationMapper Translation sidecar back-fill.
	 */
	public function __construct(
		private readonly RegisterMapperInterface $registerMapper,
		private readonly TranslationSourceLanguageBackfillInterface $translationMapper,
	) {
		parent::__construct();
	}//end __construct()

	/**
	 * Configure command name + options.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/i18n-source-of-truth/spec.md#requirement-the-openregister_translations-table-must-include-a-source_language-column
	 */
	#[\Override]
	protected function configure(): void {
		$this->setName(name: 'openregister:translations:backfill-source-language')
			->setDescription(
				'Back-fill openregister_translations.source_language from each register default. Idempotent.'
			);
		$this->addRunOptions();
	}//end configure()

	/**
	 * Add the batch size and dry-run options.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/i18n-source-of-truth/spec.md#requirement-the-openregister_translations-table-must-include-a-source_language-column
	 */
	private function addRunOptions(): void {
		$this->addOption(
			name: 'batch-size',
			shortcut: null,
			mode: InputOption::VALUE_REQUIRED,
			description: 'Maximum rows updated per register pass.',
			default: '1000'
		)->addOption(
			name: 'dry-run',
			shortcut: null,
			mode: InputOption::VALUE_NONE,
			description: 'Report rows that would be updated without writing.'
		);
	}//end addRunOptions()

	/**
	 * Execute the back-fill.
	 *
	 * @param InputInterface $input Console input.
	 * @param OutputInterface $output Console output.
	 *
	 * @return int Symfony command exit code.
	 *
	 * @spec openspec/specs/i18n-source-of-truth/spec.md#requirement-the-openregister_translations-table-must-include-a-source_language-column
	 */
	#[\Override]
	protected function execute(InputInterface $input, OutputInterface $output): int {
		$batchSize = self::batchSize(input: $input);

		$pending = $this->translationMapper->countMissingSourceLanguage();
		$output->writeln(sprintf('<info>Translation rows pending back-fill: %d</info>', $pending));

		if ($pending === 0) {
			$output->writeln('<info>0 rows updated — column is fully back-filled.</info>');
			return Command::SUCCESS;
		}

		if ((bool)$input->getOption('dry-run') === true) {
			$output->writeln(self::dryRunLine(pending: $pending, batchSize: $batchSize));
			return Command::SUCCESS;
		}

		return $this->backfill(output: $output, batchSize: $batchSize);
	}//end execute()

	/**
	 * The --batch-size option, or 1000 when it is below one.
	 *
	 * @param InputInterface $input The console input.
	 *
	 * @return int The batch size.
	 *
	 * @spec openspec/specs/i18n-source-of-truth/spec.md#requirement-the-openregister_translations-table-must-include-a-source_language-column
	 */
	private static function batchSize(InputInterface $input): int {
		$batchSize = (int)$input->getOption('batch-size');
		if ($batchSize < 1) {
			$batchSize = 1000;
		}

		return $batchSize;
	}//end batchSize()

	/**
	 * What a dry run would update.
	 *
	 * @param int $pending   The rows pending back-fill.
	 * @param int $batchSize The rows a real run updates at most.
	 *
	 * @return string The line to print.
	 *
	 * @spec openspec/specs/i18n-source-of-truth/spec.md#requirement-the-openregister_translations-table-must-include-a-source_language-column
	 */
	private static function dryRunLine(int $pending, int $batchSize): string {
		return sprintf(
			'<comment>Dry-run: would update up to %d rows (batch size %d).</comment>',
			$pending,
			$batchSize
		);
	}//end dryRunLine()

	/**
	 * Back-fill one batch, then say how many rows are still pending.
	 *
	 * @param OutputInterface $output    The console output.
	 * @param int             $batchSize The rows to update at most.
	 *
	 * @return int Always SUCCESS.
	 *
	 * @spec openspec/specs/i18n-source-of-truth/spec.md#requirement-the-openregister_translations-table-must-include-a-source_language-column
	 */
	private function backfill(OutputInterface $output, int $batchSize): int {
		$updated = $this->translationMapper->backfillSourceLanguage($this->defaultLanguages(), $batchSize);
		$output->writeln(sprintf('<info>%d rows updated.</info>', $updated));

		$remaining = $this->translationMapper->countMissingSourceLanguage();
		if ($remaining > 0) {
			$output->writeln(
				sprintf(
					'<comment>%d rows still pending — re-run the command to continue back-filling.</comment>',
					$remaining
				)
			);
		}

		return Command::SUCCESS;
	}//end backfill()

	/**
	 * Build the register-id -> default-language map.
	 *
	 * @return array<int|string, string> Default language per register id.
	 */
	private function defaultLanguages(): array {
		$registers = $this->registerMapper->findAll(_multitenancy: false);
		$defaults = [];
		foreach ($registers as $register) {
			if (($register instanceof Register) === false) {
				continue;
			}

			$id = $register->getId();
			if ($id === null) {
				continue;
			}

			$defaults[(string)$id] = $register->getDefaultLanguage();
		}

		return $defaults;
	}//end defaultLanguages()
}//end class
