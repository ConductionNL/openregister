<?php

/**
 * SeedDirectoryImporter: import the operator's mounted seed directory.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Configuration
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/data-import-export/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Configuration;

use OCA\OpenRegister\Kernel\Contracts\Value\AppImport;
use OCA\OpenRegister\Kernel\Contracts\Configuration\SeedDirectoryInterface;
use OCA\OpenRegister\Service\AppConfigurationImporterInterface;
use OCA\OpenRegister\Service\CauseFrame;
use OCA\OpenRegister\Service\WriteCause;
use OCP\IConfig;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Imports every `*.json` file directly in the directory `config.php` names as
 * `openregister.seed_directory`, in lexical order, through the same
 * configuration import as the import API, under the write cause `seed`.
 *
 * Each file imports under its own app id (`openregister-seed.<name>`), so the
 * importer's content-hash check skips a file whose content it already holds and
 * matches registers, schemas and objects by slug or uuid: a second run updates
 * or skips, it never duplicates.
 *
 * A file that resolves outside the directory or is larger than 50 MB is refused
 * and named without being read; a file that does not parse is named and the
 * others still import. Every run stores its report and the directory's digest.
 *
 * CONFIG_KEY, the `config.php` key naming the directory, is inherited from
 * SeedDirectoryInterface.
 *
 * @spec openspec/specs/data-import-export/spec.md
 */
class SeedDirectoryImporter implements SeedDirectoryInterface {

	/**
	 * The largest file imported, in bytes (50 MB).
	 */
	public const MAX_FILE_BYTES = 52428800;

	/**
	 * The app config key holding the digest of the last run.
	 */
	public const DIGEST_KEY = SeedReportStore::DIGEST_KEY;

	/**
	 * The app config key holding the last report as JSON.
	 */
	public const REPORT_KEY = SeedReportStore::REPORT_KEY;

	/**
	 * The prefix of the app id each file imports under.
	 */
	public const APP_ID_PREFIX = 'openregister-seed.';

	/**
	 * Build the importer.
	 *
	 * @param IConfig                           $config    Reads `openregister.seed_directory` from config.php.
	 * @param SeedReportStore                   $reports   Keeps the digest and the last report, and stamps a run.
	 * @param AppConfigurationImporterInterface $importer  The configuration import the import API uses.
	 * @param LoggerInterface                   $logger    Receives every run's summary.
	 */
	public function __construct(
		private readonly IConfig $config,
		private readonly SeedReportStore $reports,
		private readonly AppConfigurationImporterInterface $importer,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Import the directory, whatever its digest.
	 *
	 * @return SeedReport|null The report; null when no directory is configured.
	 *
	 * @spec openspec/specs/data-import-export/spec.md#requirement-an-installation-is-seeded-from-an-operators-mounted-directory-without-the-admin-req-smd-001
	 */
	#[\Override]
	public function import(): ?SeedReport {
		return $this->run(onlyWhenChanged: false);
	}//end import()

	/**
	 * Import the directory only when its digest differs from the last run's.
	 *
	 * @return SeedReport|null The report; null when no directory is configured or nothing changed.
	 *
	 * @spec openspec/specs/data-import-export/spec.md#requirement-an-installation-is-seeded-from-an-operators-mounted-directory-without-the-admin-req-smd-001
	 */
	public function importIfChanged(): ?SeedReport {
		return $this->run(onlyWhenChanged: true);
	}//end importIfChanged()

	/**
	 * The last stored report.
	 *
	 * @return array<string, mixed>|null The report as {@see SeedReport::toArray()} gave it; null when none ran.
	 *
	 * @spec openspec/specs/data-import-export/spec.md#requirement-every-seed-run-reports-what-it-did-and-a-partial-run-says-it-is-partial-req-smd-002
	 */
	public function lastReport(): ?array {
		return $this->reports->lastReport();
	}//end lastReport()

	/**
	 * The seed directory config.php names, or null when it names none.
	 *
	 * @return string|null The configured directory.
	 *
	 * @spec openspec/specs/data-import-export/spec.md#requirement-every-seed-run-reports-what-it-did-and-a-partial-run-says-it-is-partial-req-smd-002
	 */
	public function configuredDirectory(): ?string {
		$directory = trim($this->config->getSystemValueString(self::CONFIG_KEY, ''));

		if ($directory === '') {
			return null;
		}

		return $directory;
	}//end configuredDirectory()

	/**
	 * Run the seed.
	 *
	 * @param bool $onlyWhenChanged Skip when the digest equals the last run's.
	 *
	 * @return SeedReport|null
	 *
	 * @spec openspec/specs/data-import-export/spec.md#requirement-an-installation-is-seeded-from-an-operators-mounted-directory-without-the-admin-req-smd-001
	 */
	private function run(bool $onlyWhenChanged): ?SeedReport {
		$directory = $this->configuredDirectory();
		if ($directory === null) {
			return null;
		}

		$problem = $this->directoryProblem(directory: $directory);
		if ($problem !== null) {
			$report = new SeedReport(directory: $directory, digest: '', moment: $this->reports->moment(), files: [], problems: [$problem]);

			return $this->finish(report: $report, digest: null);
		}

		return $this->seed(directory: $directory, onlyWhenChanged: $onlyWhenChanged);
	}//end run()

	/**
	 * Import every file of a readable directory, unless nothing changed and
	 * only a change was asked for.
	 *
	 * @param string $directory       The configured, readable directory.
	 * @param bool   $onlyWhenChanged Skip when the digest equals the last run's.
	 *
	 * @return SeedReport|null
	 */
	private function seed(string $directory, bool $onlyWhenChanged): ?SeedReport {
		$entries = $this->entries(directory: $directory);
		$digest  = $this->digest(entries: $entries);
		if ($onlyWhenChanged === true && $this->reports->isLastDigest(digest: $digest) === true) {
			return null;
		}

		$files = [];
		foreach ($entries as $entry) {
			$files[] = $this->importEntry(entry: $entry, digest: $digest);
		}

		$report = new SeedReport(directory: $directory, digest: $digest, moment: $this->reports->moment(), files: $files);

		return $this->finish(report: $report, digest: $digest);
	}//end seed()

	/**
	 * Why the directory cannot be read, or null when it can.
	 *
	 * @param string $directory The configured path.
	 *
	 * @return string|null
	 */
	private function directoryProblem(string $directory): ?string {
		if (str_starts_with($directory, '/') === false) {
			return 'the seed directory "' . $directory . '" is not an absolute path';
		}

		if (is_dir($directory) === false || is_readable($directory) === false) {
			return 'the seed directory "' . $directory . '" is not a readable directory';
		}

		return null;
	}//end directoryProblem()

	/**
	 * Every `*.json` file directly in the directory, in lexical order, each
	 * read or refused.
	 *
	 * @param string $directory The directory.
	 *
	 * @return list<array{name: string, refused: string|null, content: string|null}>
	 */
	private function entries(string $directory): array {
		$root    = (string)realpath($directory);
		$entries = [];
		foreach ($this->jsonNames(directory: $directory) as $name) {
			$entries[] = $this->entry(root: $root, name: $name);
		}

		return $entries;
	}//end entries()

	/**
	 * The names of the `*.json` files directly in the directory, sorted.
	 *
	 * @param string $directory The directory.
	 *
	 * @return list<string>
	 */
	private function jsonNames(string $directory): array {
		$listing = scandir($directory);
		if ($listing === false) {
			return [];
		}

		$names = [];
		foreach ($listing as $name) {
			if (str_ends_with(strtolower($name), '.json') === true && is_dir($directory . '/' . $name) === false) {
				$names[] = $name;
			}
		}

		sort($names, SORT_STRING);

		return $names;
	}//end jsonNames()

	/**
	 * One file, read, or refused with the reason.
	 *
	 * @param string $root The directory's real path.
	 * @param string $name The file's name, directly in that directory.
	 *
	 * @return array{name: string, refused: string|null, content: string|null}
	 */
	private function entry(string $root, string $name): array {
		$real    = (string)realpath($root . '/' . $name);
		$refused = $this->refusal(root: $root, real: $real);
		if ($refused !== null) {
			return ['name' => $name, 'refused' => $refused, 'content' => null];
		}

		$content = file_get_contents($real);
		if ($content === false) {
			return ['name' => $name, 'refused' => 'could not be read', 'content' => null];
		}

		return ['name' => $name, 'refused' => null, 'content' => $content];
	}//end entry()

	/**
	 * Why a file is not read: it resolves outside the directory or is too large.
	 *
	 * @param string $root The directory's real path.
	 * @param string $real The file's real path, empty when it does not resolve.
	 *
	 * @return string|null The reason, or null when the file may be read.
	 */
	private function refusal(string $root, string $real): ?string {
		if (str_starts_with($real, $root . '/') === false) {
			return 'resolves outside the seed directory';
		}

		$size = filesize($real);
		if ($size === false || $size > self::MAX_FILE_BYTES) {
			return 'is larger than 50 MB';
		}

		return null;
	}//end refusal()

	/**
	 * The SHA-256 over the file names and the contents of the files read.
	 *
	 * A refused file contributes its name and reason, never its target's content.
	 *
	 * @param list<array{name: string, refused: string|null, content: string|null}> $entries The files.
	 *
	 * @return string
	 */
	private function digest(array $entries): string {
		$context = hash_init('sha256');
		foreach ($entries as $entry) {
			hash_update($context, $entry['name'] . "\0" . ($entry['refused'] ?? hash('sha256', (string)$entry['content'])) . "\0");
		}

		return hash_final($context);
	}//end digest()

	/**
	 * Import one file and report it.
	 *
	 * @param array{name: string, refused: string|null, content: string|null} $entry  The file.
	 * @param string                                                         $digest The run's digest, named as the run of every write.
	 *
	 * @return array<string, mixed> The file entry of the report.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) SeedReport's named constructors and WriteCause::runAs, the static cause-frame helper every caused
	 *                                                    write uses.
	 */
	private function importEntry(array $entry, string $digest): array {
		if ($entry['refused'] !== null) {
			return SeedFileEntry::refused(file: $entry['name'], reason: $entry['name'] . ' ' . $entry['refused']);
		}

		$data = json_decode((string)$entry['content'], true);
		if (is_array($data) === false) {
			return SeedFileEntry::failed(file: $entry['name'], reason: $entry['name'] . ' is not valid JSON: ' . json_last_error_msg());
		}

		try {
			$result = $this->runImport(import: $this->appImport(name: $entry['name'], data: $data), digest: $digest);
		} catch (Throwable $e) {
			return SeedFileEntry::failed(file: $entry['name'], reason: $entry['name'] . ' could not be imported: ' . $e->getMessage());
		}

		return SeedFileEntry::fromResult(file: $entry['name'], result: $result);
	}//end importEntry()

	/**
	 * Import one seed file as the seed cause of this directory's digest.
	 *
	 * @param AppImport $import The seed file's import.
	 * @param string    $digest The directory's digest.
	 *
	 * @return array The import result.
	 */
	private function runImport(AppImport $import, string $digest): array {
		return (new WriteCause())->runAs(
			frame: new CauseFrame(cause: WriteCause::SEED, run: 'seed-' . substr($digest, 0, 12)),
			operation: fn (): array => $this->importer->importApp(import: $import)
		);
	}//end runImport()

	/**
	 * The app import of one decoded seed file.
	 *
	 * @param string $name The file name.
	 * @param array  $data The decoded file.
	 *
	 * @return AppImport
	 */
	private function appImport(string $name, array $data): AppImport {
		return new AppImport(
			appId: self::APP_ID_PREFIX . $this->baseName(name: $name),
			data: $data,
			version: $this->version(data: $data),
			force: false
		);
	}//end appImport()

	/**
	 * The file name without `.json`, lower-cased and limited to safe characters.
	 *
	 * @param string $name The file name.
	 *
	 * @return string
	 */
	private function baseName(string $name): string {
		return (string)preg_replace('/[^a-z0-9._-]+/', '-', strtolower(substr($name, 0, -5)));
	}//end baseName()

	/**
	 * The version a file declares (`version`, else `info.version`), else 1.0.0.
	 *
	 * @param array<string, mixed> $data The file's content.
	 *
	 * @return string
	 */
	private function version(array $data): string {
		$version = $data['version'] ?? $data['info']['version'] ?? '1.0.0';
		if (is_scalar($version) === false || (string)$version === '') {
			return '1.0.0';
		}

		return (string)$version;
	}//end version()

	/**
	 * Store and log a finished run.
	 *
	 * @param SeedReport  $report The report.
	 * @param string|null $digest The digest to remember; null when the directory was not read.
	 *
	 * @return SeedReport
	 */
	private function finish(SeedReport $report, ?string $digest): SeedReport {
		$this->reports->remember(report: $report, digest: $digest);

		$context = ['status' => $report->status(), 'failures' => $report->failures()];
		if ($report->status() === SeedReport::STATUS_SUCCESS) {
			$this->logger->info(message: '[SeedDirectoryImporter] ' . $report->summary(), context: $context);
			return $report;
		}

		$this->logger->warning(message: '[SeedDirectoryImporter] ' . $report->summary(), context: $context);

		return $report;
	}//end finish()
}//end class
