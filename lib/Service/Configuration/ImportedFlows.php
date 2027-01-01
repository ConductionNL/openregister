<?php

/**
 * ImportedFlows: imports the flows a configuration ships.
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

use Exception;
use OCA\OpenRegister\Kernel\Contracts\ConfigurationFlowTransferInterface;
use Psr\Log\LoggerInterface;

/**
 * Hands each entry of `components.flows` to the flow transfer.
 *
 * An entry without a uuid takes its string map key as uuid. A forced import
 * rewrites an unchanged graph too. An entry that fails is logged and counted
 * as skipped; it never stops the other flows.
 *
 * @spec openspec/specs/data-import-export/spec.md
 */
final class ImportedFlows {

	/**
	 * Constructor.
	 *
	 * @param ConfigurationFlowTransferInterface $flowTransfer Imports one flow entry.
	 * @param LoggerInterface                    $logger       Records the progress and the failed entries.
	 */
	public function __construct(
		private readonly ConfigurationFlowTransferInterface $flowTransfer,
		private readonly LoggerInterface $logger
	) {
	}//end __construct()

	/**
	 * Import every flow entry of the run, adding each stored flow to `result.flows`.
	 *
	 * @param ImportRun $run   The import.
	 * @param array     $flows The `components.flows` map.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	public function import(ImportRun $run, array $flows): void {
		$this->logger->debug(
			message: '[ImportHandler] Starting flow import',
			context: ['file' => __FILE__, 'line' => __LINE__, 'totalFlows' => count($flows)]
		);

		foreach ($flows as $key => $flowData) {
			$this->importComponent(run: $run, component: new ImportComponent(key: $key, data: self::withKeyUuid(key: $key, flowData: $flowData)));
		}

		$this->logger->debug(
			message: '[ImportHandler] Flow import completed',
			context: ['file' => __FILE__, 'line' => __LINE__, 'importedCount' => count($run->result['flows'] ?? [])]
		);
	}//end import()

	/**
	 * A flow's data with its map key as uuid when it carries none and the key is a string.
	 *
	 * @param int|string $key      The flow's key in the components map.
	 * @param mixed      $flowData The flow's data.
	 *
	 * @return mixed The flow's data.
	 */
	private static function withKeyUuid(int|string $key, mixed $flowData): mixed {
		if (isset($flowData['uuid']) === false && is_string($key) === true) {
			$flowData['uuid'] = $key;
		}

		return $flowData;
	}//end withKeyUuid()

	/**
	 * Import one flow, logging and skipping it when it fails.
	 *
	 * @param ImportRun       $run       The import.
	 * @param ImportComponent $component The flow component.
	 *
	 * @return void
	 */
	private function importComponent(ImportRun $run, ImportComponent $component): void {
		try {
			$flow = $this->importOne(run: $run, data: $component->data);

			if ($flow !== null) {
				$run->result['flows'][] = $flow;
			}

			$flowUuid = ($component->data['uuid'] ?? $component->key);
			$this->logDebug(message: '[ImportHandler] Flow imported successfully', context: ['flowUuid' => $flowUuid]);
		} catch (Exception $e) {
			$run->result['skipped']['flows']++;
			$this->logError(message: '[ImportHandler] Failed to import flow', context: ['flowKey' => $component->key, 'error' => $e->getMessage()]);
		}
	}//end importComponent()

	/**
	 * Hand one flow entry to the transfer: a forced import rewrites an unchanged graph too.
	 *
	 * @param ImportRun            $run  The import.
	 * @param array<string, mixed> $data The flow entry.
	 *
	 * @return object|null The stored flow, or null when the transfer skipped it.
	 */
	private function importOne(ImportRun $run, array $data): ?object {
		$organisation = $run->configuration->getOrganisation();
		if ($run->force === true) {
			return $this->flowTransfer->reimportFlow(data: $data, owner: $run->owner, organisation: $organisation);
		}

		return $this->flowTransfer->importFlow(data: $data, owner: $run->owner, organisation: $organisation);
	}//end importOne()

	/**
	 * Log a debug line, with this file and line first in the context, as the flow import always did.
	 *
	 * @param string               $message The message.
	 * @param array<string, mixed> $context The flow.
	 *
	 * @return void
	 */
	private function logDebug(string $message, array $context): void {
		$this->logger->debug(message: $message, context: ['file' => __FILE__, 'line' => __LINE__] + $context);
	}//end logDebug()

	/**
	 * Log an error, with this file and line first in the context, as the flow import always did.
	 *
	 * @param string               $message The message.
	 * @param array<string, mixed> $context The flow and the error.
	 *
	 * @return void
	 */
	private function logError(string $message, array $context): void {
		$this->logger->error(message: $message, context: ['file' => __FILE__, 'line' => __LINE__] + $context);
	}//end logError()
}//end class
