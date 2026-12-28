<?php

/**
 * DescriptorFileImport — one register descriptor file's forced import, reported.
 *
 * Imports a descriptor under its own configuration identity with `force`, and
 * answers what the admin re-import reports: success or the failure, the path,
 * the source it came from and the import job it ran under. Split out of
 * RegisterDescriptorService, which decides which descriptor to import.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/register-descriptor-admin/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service;

use OCA\OpenRegister\Kernel\Contracts\Value\AppImport;
use OCA\OpenRegister\Service\Configuration\DescriptorConfigIds;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Runs and reports the forced import of one register descriptor file.
 *
 * @spec openspec/specs/register-descriptor-admin/spec.md
 */
class DescriptorFileImport {

	/**
	 * Constructor.
	 *
	 * @param AppConfigurationImporterInterface $configurationService Performs the import.
	 * @param LoggerInterface                   $logger               Records a failed import.
	 */
	public function __construct(
		private readonly AppConfigurationImporterInterface $configurationService,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Import one non-mock descriptor file, forced, under the configuration id its install-time import uses.
	 *
	 * 🔴 THE CONFIGURATION ID IS THE ONE THE REPAIR STEP USES, not always the
	 * app's. OpenRegister imports eight of its own descriptors under an id of
	 * their own (see {@see DescriptorConfigIds}): importing one under the
	 * shared `openregister` id would set that configuration's version to the
	 * descriptor's, lowering or raising the gate the force:false repair steps
	 * of flows, surveys, credential-broker, flow-timers and intake-sources
	 * compare against, and would append the register to a second configuration
	 * besides its own.
	 *
	 * @param string                                                                          $appId      The app.
	 * @param array{file: string, data: array<string, mixed>, registers: array<string, mixed>} $descriptor The descriptor.
	 *
	 * @return array{success: bool, path: string, via: string, message: string, importJobId: string|null, importAppId: string}
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) DescriptorConfigIds::forFile() is a stateless lookup table shared with the
	 * repair steps; injecting it would add a dependency without removing any coupling.
	 *
	 * @spec openspec/specs/register-descriptor-admin/spec.md
	 */
	public function importFile(string $appId, array $descriptor): array {
		$target = new DescriptorImportTarget(
			via: sprintf('OpenRegister (lib/Settings/%s)', $descriptor['file']),
			configId: DescriptorConfigIds::forFile(appId: $appId, file: $descriptor['file'])
		);
		try {
			$imported = $this->forced(configId: $target->configId, descriptor: $descriptor);
		} catch (Throwable $e) {
			$this->logger->warning('[RegisterDescriptorService] re-import failed: ' . $e->getMessage());
			return $this->fileImportFailed(target: $target, failure: $e->getMessage());
		}

		return $this->fileImportSucceeded(target: $target, jobId: $this->jobIdOf(imported: $imported));
	}//end importFile()

	/**
	 * Run the configuration import, forced past the version gate, at the version the descriptor ships.
	 *
	 * @param string               $configId   The configuration id to import under.
	 * @param array<string, mixed> $descriptor The descriptor (file, data, registers).
	 *
	 * @return array<string, mixed> The import's own result.
	 *
	 * @spec openspec/specs/register-descriptor-admin/spec.md
	 */
	public function forced(string $configId, array $descriptor): array {
		return $this->configurationService->importApp(import: new AppImport(
			appId: $configId,
			data: $descriptor['data'],
			version: $this->versionOf(descriptor: $descriptor),
			force: true
		));
	}//end forced()

	/**
	 * The forced import, or the failure it ended in.
	 *
	 * 🔴 REPORTED, NOT SWALLOWED. The Repair steps this complements are
	 * documented to never throw: defensible at boot, where the alternative is an
	 * app that will not install. It is not defensible for an action somebody
	 * just took: an operation that reports nothing is indistinguishable from one
	 * that did nothing.
	 *
	 * @param string               $configId   The configuration id to import under.
	 * @param array<string, mixed> $descriptor The descriptor (file, data, registers).
	 *
	 * @return array{result?: array<string, mixed>, failure?: array{outcome: string, reason: string}}
	 *
	 * @spec openspec/specs/register-descriptor-admin/spec.md
	 */
	public function forcedOrFailure(string $configId, array $descriptor): array {
		try {
			return ['result' => $this->forced(configId: $configId, descriptor: $descriptor)];
		} catch (Throwable $e) {
			$this->logger->warning('[RegisterDescriptorService] re-import failed: ' . $e->getMessage());
			return ['failure' => ['outcome' => 'failed', 'reason' => $e->getMessage()]];
		}
	}//end forcedOrFailure()

	/**
	 * The import job id an import recorded, or null when it recorded none.
	 *
	 * @param array<string, mixed> $imported The import's result.
	 *
	 * @return string|null The job id.
	 */
	private function jobIdOf(array $imported): ?string {
		$jobId = ($imported['importJobId'] ?? null);
		if (is_string($jobId) === false || $jobId === '') {
			return null;
		}

		return $jobId;
	}//end jobIdOf()

	/**
	 * The result of a descriptor file import that completed.
	 *
	 * @param DescriptorImportTarget $target The label and configuration id the file imported under.
	 * @param string|null            $jobId  The import job id, when the import recorded one.
	 *
	 * @return array<string, mixed> success, path, via, message, importJobId, importAppId.
	 */
	private function fileImportSucceeded(DescriptorImportTarget $target, ?string $jobId): array {
		return [
			'success'     => true,
			'path'        => RegisterDescriptorService::PATH_DESCRIPTOR,
			'via'         => $target->via,
			'message'     => '',
			'importJobId' => $jobId,
			'importAppId' => $target->configId,
		];
	}//end fileImportSucceeded()

	/**
	 * The result of a descriptor file import that threw.
	 *
	 * @param DescriptorImportTarget $target  The label and configuration id the file imported under.
	 * @param string                 $failure The failure message.
	 *
	 * @return array<string, mixed> success, path, via, message, importJobId, importAppId.
	 */
	private function fileImportFailed(DescriptorImportTarget $target, string $failure): array {
		return [
			'success'     => false,
			'path'        => RegisterDescriptorService::PATH_DESCRIPTOR,
			'via'         => $target->via,
			'message'     => $failure,
			'importJobId' => null,
			'importAppId' => $target->configId,
		];
	}//end fileImportFailed()

	/**
	 * The version a descriptor ships, `0.0.1` when it names none.
	 *
	 * @param array<string, mixed> $descriptor The descriptor (file, data, registers).
	 *
	 * @return string
	 *
	 * @spec openspec/specs/register-descriptor-admin/spec.md
	 */
	public function versionOf(array $descriptor): string {
		return (string)($descriptor['data']['info']['version'] ?? '0.0.1');
	}//end versionOf()
}//end class
