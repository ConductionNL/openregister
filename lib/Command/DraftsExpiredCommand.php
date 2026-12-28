<?php

/**
 * Lists how many drafts the draft cleanup would remove, per schema (decision 228).
 *
 * Read-only. A draft that nobody changed for its schema's lifetime is removed
 * by DraftExpiryJob, and the lifetime is 30 days unless the schema says
 * otherwise. On the first run after an upgrade that applies to drafts that
 * were kept until then. This command lets an administrator look first: it
 * counts what a run at this moment would remove, and removes nothing.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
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
 * @spec openspec/specs/form-destination/spec.md#requirement-an-administrator-must-be-able-to-see-what-the-draft-cleanup-would-remove
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Command;

use DateTimeImmutable;
use OCA\OpenRegister\Service\Object\DraftExpiryInterface;
use Psr\Container\ContainerInterface;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * `occ openregister:drafts:expired`: the count per schema, and nothing removed.
 *
 * @spec openspec/specs/form-destination/spec.md#requirement-an-administrator-must-be-able-to-see-what-the-draft-cleanup-would-remove
 */
class DraftsExpiredCommand extends Command {

	/**
	 * The name an administrator types.
	 *
	 * @var string
	 */
	public const NAME = 'openregister:drafts:expired';

	/**
	 * Constructor.
	 *
	 * The sweep is resolved when the command runs, not when occ lists its
	 * commands: it depends on the object service, and that graph is too
	 * heavy to build for every occ call.
	 *
	 * @param ContainerInterface $container Resolves the sweep on execute.
	 */
	public function __construct(
		private readonly ContainerInterface $container,
	) {
		parent::__construct();
	}//end __construct()

	/**
	 * Configure the command.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/form-destination/spec.md#requirement-an-administrator-must-be-able-to-see-what-the-draft-cleanup-would-remove
	 */
	#[\Override]
	protected function configure(): void {
		$this->setName(name: self::NAME)
			->setDescription(description: 'List how many drafts the daily draft cleanup would remove per schema. Removes nothing')
			->addOption(
				name: 'json',
				shortcut: null,
				mode: InputOption::VALUE_NONE,
				description: 'Print the counts as JSON'
			);
	}//end configure()

	/**
	 * Count and print.
	 *
	 * @param InputInterface  $input  Input.
	 * @param OutputInterface $output Output.
	 *
	 * @return int Always 0: drafts past their lifetime are a state to look at, not a failure.
	 *
	 * @spec openspec/specs/form-destination/spec.md#requirement-an-administrator-must-be-able-to-see-what-the-draft-cleanup-would-remove
	 */
	#[\Override]
	protected function execute(InputInterface $input, OutputInterface $output): int {
		$counts = $this->container->get(DraftExpiryInterface::class)->preview(now: new DateTimeImmutable());

		if ($input->getOption('json') === true) {
			$output->writeln(self::json(counts: $counts));

			return 0;
		}

		$this->printPreview(counts: $counts, output: $output);

		return 0;
	}//end execute()

	/**
	 * Print the preview as text: how many schemas expire drafts, then the expired drafts or that there are none.
	 *
	 * @param array<string, mixed> $counts The sweep's preview.
	 * @param OutputInterface      $output Output.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/form-destination/spec.md#requirement-an-administrator-must-be-able-to-see-what-the-draft-cleanup-would-remove
	 */
	private function printPreview(array $counts, OutputInterface $output): void {
		$output->writeln(sprintf('Schemas whose drafts expire: %d. Nothing was removed.', $counts['schemas']));
		if ($counts['expired'] === 0) {
			$output->writeln('<info>No draft is past its lifetime.</info>');
			return;
		}

		$this->printExpired(counts: $counts, output: $output);
	}//end printPreview()

	/**
	 * The preview as JSON, each row cut down to the fields an administrator needs.
	 *
	 * @param array<string, mixed> $counts The sweep's preview.
	 *
	 * @return string The JSON line.
	 *
	 * @spec openspec/specs/form-destination/spec.md#requirement-an-administrator-must-be-able-to-see-what-the-draft-cleanup-would-remove
	 */
	private static function json(array $counts): string {
		$rows = [];
		foreach ($counts['perSchema'] as $row) {
			$rows[] = ['register' => $row['register'], 'schema' => $row['schema'], 'lifetimeDays' => $row['lifetimeDays'], 'expired' => $row['expired']];
		}

		return (string)json_encode(['schemas' => $counts['schemas'], 'expired' => $counts['expired'], 'perSchema' => $rows]);
	}//end json()

	/**
	 * Print the expired drafts per schema, what the next cleanup run removes, and how to keep them.
	 *
	 * @param array<string, mixed> $counts The sweep's preview.
	 * @param OutputInterface      $output The console output.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/form-destination/spec.md#requirement-an-administrator-must-be-able-to-see-what-the-draft-cleanup-would-remove
	 */
	private function printExpired(array $counts, OutputInterface $output): void {
		foreach ($counts['perSchema'] as $row) {
			$output->writeln(
				sprintf('  %s / %s: %d drafts unchanged for more than %d days', $row['register'], $row['schema'], $row['expired'], $row['lifetimeDays'])
			);
		}

		$output->writeln(
			sprintf(
				'<comment>The next run of the draft cleanup removes %d drafts, at most %d per run.</comment>',
				min($counts['expired'], DraftExpiryInterface::MAX_REMOVALS),
				DraftExpiryInterface::MAX_REMOVALS
			)
		);
		$output->writeln('To keep the drafts of a schema, set "draftLifetimeDays": false in its configuration. A number sets another lifetime in days.');
	}//end printExpired()
}//end class
