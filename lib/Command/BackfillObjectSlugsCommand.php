<?php

/**
 * OpenRegister backfill-slugs command
 *
 * Fills object slugs for the existing objects of one register and schema
 * that have none yet (#4037). Idempotent: a second run changes nothing.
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
 * @spec openspec/specs/object-lifecycle/spec.md#requirement-occ-openregisterbackfill-slugs-must-fill-missing-slugs-idempotently-and-must-not-silently-change-duplicates
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Command;

use InvalidArgumentException;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Db\SchemaCatalogInterface;
use OCA\OpenRegister\Exception\SlugBackfillWriteException;
use OCA\OpenRegister\Service\Object\ObjectSlugBackfillRequest;
use OCA\OpenRegister\Service\Object\ObjectSlugBackfillServiceInterface;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Throwable;

/**
 * `occ openregister:backfill-slugs <register> <schema> [--dry-run]`.
 *
 * @spec openspec/specs/object-lifecycle/spec.md#requirement-occ-openregisterbackfill-slugs-must-fill-missing-slugs-idempotently-and-must-not-silently-change-duplicates
 */
class BackfillObjectSlugsCommand extends Command {
	/**
	 * The summary counts of a run, in the order the summary line prints them.
	 *
	 * @var list<string>
	 */
	private const SUMMARY_COUNTS = ['scanned', 'assigned', 'collisions', 'unchanged', 'duplicates', 'skipped'];

	/**
	 * Resolves the register argument.
	 *
	 * @var RegisterMapperInterface
	 */
	private readonly RegisterMapperInterface $registerMapper;

	/**
	 * Resolves the schema argument.
	 *
	 * @var SchemaMapperInterface
	 */
	private readonly SchemaMapperInterface $schemaMapper;

	/**
	 * Wire the mappers and the backfill service.
	 *
	 * @param SchemaCatalogInterface             $catalog  Resolves the register and the schema argument.
	 * @param ObjectSlugBackfillServiceInterface $backfill Plans and writes the slugs.
	 *
	 * @return void
	 */
	public function __construct(
		SchemaCatalogInterface $catalog,
		private readonly ObjectSlugBackfillServiceInterface $backfill,
	) {
		$this->registerMapper = $catalog->registers();
		$this->schemaMapper = $catalog->schemas();
		parent::__construct();
	}//end __construct()

	/**
	 * Define command name, arguments and options.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md#requirement-occ-openregisterbackfill-slugs-must-fill-missing-slugs-idempotently-and-must-not-silently-change-duplicates
	 */
	#[\Override]
	protected function configure(): void {
		$this->setName(name: 'openregister:backfill-slugs')
			->setDescription(
				'Fill missing object slugs of one register and schema from the schema\'s objectSlugField; '
				. 'existing slugs are never changed (also not after switching the slug field) and duplicates are reported, not changed. '
				. 'No per-object version or event is written; a run that changes slugs writes one audit-trail entry that lists them. '
				. 'Run with --dry-run first'
			)
			->addArgument('register', InputArgument::REQUIRED, 'Register (id, uuid or slug)')
			->addArgument('schema', InputArgument::REQUIRED, 'Schema in that register (id, uuid or slug)')
			->addOption('dry-run', null, InputOption::VALUE_NONE, 'Print the plan without writing anything');
	}//end configure()

	/**
	 * Run the backfill and print the duplicate report, the plan and a summary.
	 *
	 * @param InputInterface  $input  Console input.
	 * @param OutputInterface $output Console output stream.
	 *
	 * @return int 0 on success (also when duplicates were reported), 1 on unresolved input,
	 *             a schema without objectSlugField or a failing write (the applied count is printed).
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md#requirement-occ-openregisterbackfill-slugs-must-fill-missing-slugs-idempotently-and-must-not-silently-change-duplicates
	 */
	#[\Override]
	protected function execute(InputInterface $input, OutputInterface $output): int {
		try {
			$request = $this->resolveRequest(input: $input);
		} catch (Throwable $e) {
			$output->writeln('<error>Register or schema not found: ' . $e->getMessage() . '</error>');
			return Command::FAILURE;
		}

		$misplaced = self::schemaOutsideRegister(request: $request);
		if ($misplaced !== null) {
			$output->writeln($misplaced);
			return Command::FAILURE;
		}

		return $this->runBackfill(request: $request, output: $output);
	}//end execute()

	/**
	 * The backfill request for the register and schema arguments and the dry-run option.
	 *
	 * @param InputInterface $input Console input.
	 *
	 * @return ObjectSlugBackfillRequest The request to run.
	 *
	 * @throws Throwable When the register or the schema cannot be found.
	 */
	private function resolveRequest(InputInterface $input): ObjectSlugBackfillRequest {
		$dryRun    = (bool)$input->getOption('dry-run');
		$register  = $this->registerMapper->find((string)$input->getArgument('register'), _rbac: false, _multitenancy: false);
		$schemaArg = (string)$input->getArgument('schema');
		// A schema slug can be shared by several schemas (other organisations,
		// other apps); resolve it among the register's own schemas first.
		$schema = null;
		if (is_numeric($schemaArg) === false) {
			$schema = $this->schemaMapper->findBySlugInIds(slug: $schemaArg, schemaIds: $register->getSchemas());
		}

		$schema ??= $this->schemaMapper->find($schemaArg, _rbac: false, _multitenancy: false);

		return new ObjectSlugBackfillRequest(register: $register, schema: $schema, dryRun: $dryRun);
	}//end resolveRequest()

	/**
	 * The error line when the schema is not one of the register's schemas.
	 *
	 * @param ObjectSlugBackfillRequest $request The resolved request.
	 *
	 * @return string|null The error line, or null when the schema is in the register.
	 */
	private static function schemaOutsideRegister(ObjectSlugBackfillRequest $request): ?string {
		$register   = $request->register;
		$schema     = $request->schema;
		$inRegister = array_map('intval', $register->getSchemas());
		if (in_array((int)$schema->getId(), $inRegister, true) === true) {
			return null;
		}

		return sprintf(
			'<error>Schema %s is not in register %s</error>',
			(string)($schema->getSlug() ?? $schema->getId()),
			(string)($register->getSlug() ?? $register->getId())
		);
	}//end schemaOutsideRegister()

	/**
	 * Run the backfill and print its report, or why it could not finish.
	 *
	 * @param ObjectSlugBackfillRequest $request The resolved request.
	 * @param OutputInterface           $output  Console output stream.
	 *
	 * @return int 0 when the run finished, 1 when it threw.
	 */
	private function runBackfill(ObjectSlugBackfillRequest $request, OutputInterface $output): int {
		try {
			$result = $this->backfill->run(request: $request);
		} catch (Throwable $e) {
			self::reportFailure(error: $e, output: $output);
			return Command::FAILURE;
		}

		$this->printResult(result: $result, output: $output);
		$output->writeln(self::summaryLine(summary: $result['summary'], dryRun: $request->dryRun));

		return Command::SUCCESS;
	}//end runBackfill()

	/**
	 * Print the duplicates and the planned or written changes of a run.
	 *
	 * @param array           $result The run's duplicates, plan and summary.
	 * @param OutputInterface $output Console output stream.
	 *
	 * @return void
	 */
	private function printResult(array $result, OutputInterface $output): void {
		foreach ($result['duplicates'] as $slug => $uuids) {
			$output->writeln(sprintf('<comment>duplicate "%s": %s</comment>', $slug, implode(', ', $uuids)));
		}

		foreach ($result['plan'] as $step) {
			$output->writeln(
				sprintf(
					'%s: "%s" -> "%s"',
					$step['uuid'],
					(string)($step['old'] ?? ''),
					(string)($step['new'] ?? '')
				)
			);
		}
	}//end printResult()

	/**
	 * The closing summary line of a run.
	 *
	 * @param array $summary The run's counts.
	 * @param bool  $dryRun  Whether nothing was written.
	 *
	 * @return string The line to print.
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) `dryRun` is the documented command option.
	 */
	private static function summaryLine(array $summary, bool $dryRun): string {
		$dryRunNote = '';
		if ($dryRun === true) {
			$dryRunNote = ' (dry run — nothing written)';
		}

		$counts = array_map(static fn (string $key): int => (int)$summary[$key], self::SUMMARY_COUNTS);

		return vsprintf(
			'<info>scanned=%d assigned=%d collisions=%d unchanged=%d duplicates=%d skipped=%d%s</info>',
			[...$counts, $dryRunNote]
		);
	}//end summaryLine()

	/**
	 * Print why the backfill could not finish.
	 *
	 * @param Throwable       $error  What the backfill threw.
	 * @param OutputInterface $output Console output stream.
	 *
	 * @return void
	 */
	private static function reportFailure(Throwable $error, OutputInterface $output): void {
		$lines = match (true) {
			$error instanceof InvalidArgumentException => ['<error>' . $error->getMessage() . '</error>'],
			$error instanceof SlugBackfillWriteException => self::partialWriteLines(error: $error),
			default => ['<error>The slug backfill failed: ' . $error->getMessage() . '</error>'],
		};

		foreach ($lines as $line) {
			$output->writeln($line);
		}
	}//end reportFailure()

	/**
	 * The lines reporting a write that failed part-way.
	 *
	 * The chunks before the failing one stay written, are audited and evicted.
	 *
	 * @param SlugBackfillWriteException $error The failed write, with its applied and skipped counts.
	 *
	 * @return list<string> The lines to print.
	 */
	private static function partialWriteLines(SlugBackfillWriteException $error): array {
		return [
			'<error>' . $error->getMessage() . '</error>',
			sprintf(
				'<error>applied=%d skipped=%d; run the command again to continue, it only touches what is left</error>',
				$error->getApplied(),
				$error->getSkipped()
			),
		];
	}//end partialWriteLines()
}//end class
