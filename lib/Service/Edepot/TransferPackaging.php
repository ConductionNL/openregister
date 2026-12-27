<?php

/**
 * Builds the SIP packages of a transfer attempt and delivers them through the transport.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Edepot
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/archival-transfer-hardening/specs/edepot-durable-retry/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Edepot;

use DateTime;
use OCA\OpenRegister\Service\Edepot\Transport\TransportInterface;
use OCA\OpenRegister\Service\Edepot\Transport\TransportResult;

/**
 * The package-and-send half of one transfer attempt.
 *
 * @spec openspec/changes/archival-transfer-hardening/specs/edepot-durable-retry/spec.md
 */
class TransferPackaging {

	/**
	 * Constructor.
	 *
	 * @param SipPackageBuilder $sipBuilder The SIP package builder.
	 * @param TransferPipeline  $pipeline   The steps of a transfer attempt.
	 */
	public function __construct(
		private readonly SipPackageBuilder $sipBuilder,
		private readonly TransferPipeline $pipeline,
	) {
	}//end __construct()

	/**
	 * Build the SIP package(s) in the list's chosen format (zip default | bagit).
	 *
	 * @param TransferAttempt $run The attempt, with the objects to package.
	 *
	 * @return array<int, string> The package paths.
	 *
	 * @throws \Exception When a package cannot be built.
	 */
	public function build(TransferAttempt $run): array {
		return $this->sipBuilder->package(
			request: new TransferPackageRequest(
				transferId: (string)$run->transferList['uuid'],
				objectsWithFiles: $run->objectsWithFiles,
				maxPackageSize: 0,
				format: TransferContext::formatOf(transferList: $run->transferList)
			)
		);
	}//end build()


	/**
	 * Send every package once, record each object's outcome, append the attempt and notify.
	 *
	 * @param TransferAttempt    $run      The attempt, with the objects sent.
	 * @param array<int, string> $sipFiles The package paths.
	 *
	 * @return array<string,mixed> The updated transfer list.
	 */
	public function deliver(TransferAttempt $run, array $sipFiles): array {
		$results  = $this->sendAll(transport: $run->transport, sipFiles: $sipFiles);
		$delivery = new TransferDelivery(results: $results, objectsWithFiles: $run->objectsWithFiles, context: $this->confirmedContext(run: $run));
		$run->transferList = $this->pipeline->processor->process(transferList: $run->transferList, delivery: $delivery);
		$transferList      = $run->recordOutcome(
			outcome: (string)$run->transferList['status'],
			error: $this->pipeline->processor->firstError(results: $results)
		);
		$this->pipeline->auditLog->notifyCompletion(transferList: $transferList);

		return $transferList;
	}//end deliver()

	/**
	 * The context of the attempt's confirmations: the transport and the moment.
	 *
	 * @param TransferAttempt $run The attempt.
	 *
	 * @return TransferContext
	 */
	private function confirmedContext(TransferAttempt $run): TransferContext {
		return TransferContext::confirmed(
			transferList: $run->transferList,
			transportName: $run->transportName(),
			confirmedAt: (new DateTime())->format('c')
		);
	}//end confirmedContext()

	/**
	 * One transport send per package — no retry loop, no sleep. Each package
	 * file is removed once sent.
	 *
	 * @param TransportInterface $transport The transport to use.
	 * @param array<int, string> $sipFiles  The package paths.
	 *
	 * @return array<int, TransportResult> One result per package.
	 *
	 * @spec openspec/changes/archival-transfer-hardening/specs/edepot-durable-retry/spec.md
	 *   (Requirement: One job run performs one transport attempt per package)
	 */
	private function sendAll(TransportInterface $transport, array $sipFiles): array {
		$config  = $this->pipeline->settings->getTransportConfig();
		$results = [];
		foreach ($sipFiles as $sipFile) {
			$results[] = $transport->send($sipFile, $config);
			if (file_exists($sipFile) === true) {
				// NOSEMGREP: php.lang.security.unlink-use.unlink-use -- The path is a package file this service generated.
				unlink($sipFile);
			}
		}

		return $results;
	}//end sendAll()
}//end class
