<?php

declare(strict_types=1);

/**
 * A processing-log entry leaves the log only through the retention prune
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Architecture
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

namespace OCA\OpenRegister\Tests\Unit\Architecture;

use DateTime;
use OCA\OpenRegister\BackgroundJob\ProcessingLogRetentionJob;
use OCA\OpenRegister\Db\ProcessingLogMapperInterface;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use ReflectionClass;
use ReflectionNamedType;

/**
 * No erasure flow can delete, change or reduce a processing-log entry (OR-PA-10):
 * the store every caller holds offers no update and one removal, a cutoff on
 * age with no subject in it, and only the retention job calls that removal.
 */
class ProcessingLogLeavesOnlyByRetentionTest extends TestCase {

	/**
	 * The store's contract adds and reads entries and removes them by age only.
	 *
	 * @spec openspec/specs/avg-verwerkingsregister/spec.md#scenario-an-erasure-request-leaves-the-processing-log-unchanged
	 * @spec openspec/specs/avg-verwerkingsregister/spec.md#scenario-entries-of-an-erased-subject-leave-at-the-end-of-retention
	 *
	 * @return void
	 */
	public function testTheStoreRemovesEntriesByAgeOnly(): void {
		$methods = array_map(
			static fn ($method): string => $method->getName(),
			(new ReflectionClass(ProcessingLogMapperInterface::class))->getMethods()
		);
		sort($methods);

		$this->assertSame(['countByActivity', 'deleteCreatedBefore', 'findForSubject', 'findListed', 'insertBatch'], $methods, 'no update, no per-subject removal');

		$parameters = (new \ReflectionMethod(ProcessingLogMapperInterface::class, 'deleteCreatedBefore'))->getParameters();
		$this->assertCount(1, $parameters, 'the removal takes a cutoff and nothing that names a subject');
		$type = $parameters[0]->getType();
		$this->assertInstanceOf(ReflectionNamedType::class, $type);
		$this->assertSame(DateTime::class, $type->getName());
	}//end testTheStoreRemovesEntriesByAgeOnly()

	/**
	 * Outside the mapper, code holds the log through the contract, and only the
	 * retention job removes entries; no other code names the log's table.
	 *
	 * @spec openspec/specs/avg-verwerkingsregister/spec.md#scenario-an-erasure-request-leaves-the-processing-log-unchanged
	 *
	 * @return void
	 */
	public function testOnlyTheRetentionJobRemovesEntries(): void {
		$concrete = [];
		$removers = [];
		$table    = [];
		foreach ($this->libFiles() as $relative => $code) {
			if (preg_match('/\bProcessingLogMapper\b(?!Interface)/', $code) === 1) {
				$concrete[] = $relative;
			}

			if (str_contains($code, 'deleteCreatedBefore') === true) {
				$removers[] = $relative;
			}

			if (str_contains($code, 'openregister_processing_log') === true) {
				$table[] = $relative;
			}
		}

		sort($concrete);
		sort($removers);
		$job = 'BackgroundJob/'.(new ReflectionClass(ProcessingLogRetentionJob::class))->getShortName().'.php';

		$this->assertSame(['Db/ComplianceMapperBindings.php', 'Db/ProcessingLogMapper.php'], $concrete, 'callers hold the contract, so the inherited update and delete are out of reach');
		$this->assertSame([$job, 'Db/ProcessingLogMapper.php', 'Db/ProcessingLogMapperInterface.php'], $removers, 'only the retention job removes entries');
		$this->assertSame(['Db/ProcessingLogMapper.php'], $table, 'no other code writes to the table directly');
	}//end testOnlyTheRetentionJobRemovesEntries()

	/**
	 * The code of every lib file outside migrations, comments removed, by path under lib/.
	 *
	 * @return array<string, string>
	 */
	private function libFiles(): array {
		$lib   = dirname(__DIR__, 3).'/lib';
		$files = [];
		foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($lib, RecursiveDirectoryIterator::SKIP_DOTS)) as $file) {
			$relative = substr($file->getPathname(), strlen($lib) + 1);
			if ($file->getExtension() !== 'php' || str_starts_with($relative, 'Migration/') === true) {
				continue;
			}

			$code = '';
			foreach (token_get_all((string) file_get_contents($file->getPathname())) as $token) {
				if (is_array($token) === true && in_array($token[0], [T_COMMENT, T_DOC_COMMENT], true) === true) {
					continue;
				}

				$code .= is_array($token) === true ? $token[1] : $token;
			}

			$files[$relative] = $code;
		}

		ksort($files);
		return $files;
	}//end libFiles()
}//end class
