<?php

/**
 * Repair step: recompute the derived share lists on every brokered credential.
 *
 * @category Repair
 * @package  OCA\OpenRegister\Repair
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/changes/shared-credentials-and-flows/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Repair;

use Closure;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Service\Sharing\SharePrincipalDeriverInterface;
use OCA\OpenRegister\Service\Sharing\SharePrincipalRepair;
use OCP\Migration\IOutput;
use OCP\Migration\IRepairStep;
use Psr\Container\ContainerInterface;
use Throwable;

/**
 * A credential written before the derived lists existed, or by a path that
 * bypassed the deriver, is brought in line with its `sharedWith`. Flows carry
 * the same lists, but flow sharing is not enabled yet (tasks group 6), so no
 * flow write path derives them; they join this step when it is.
 *
 * @spec openspec/changes/shared-credentials-and-flows/tasks.md
 */
class RepairSharedPrincipalLists implements IRepairStep {

	/**
	 * The register brokered credentials live in (CredentialBrokerService::REGISTER), restated so
	 * this Core step does not depend on the Integrations broker.
	 */
	private const REGISTER = 'credential-broker';

	/**
	 * The schema of a brokered credential (CredentialBrokerService::SCHEMA).
	 */
	private const SCHEMA = 'brokeredcredential';

	/**
	 * Constructor.
	 *
	 * @param ContainerInterface $container Resolves the object service on run, so an install without the register still repairs.
	 */
	public function __construct(
		private readonly ContainerInterface $container,
	) {
	}//end __construct()

	/**
	 * The step's name.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/shared-credentials-and-flows/tasks.md
	 */
	public function getName(): string {
		return 'Recompute the derived share lists of brokered credentials';
	}//end getName()

	/**
	 * Recompute the lists, reporting how many were stale.
	 *
	 * @param IOutput $output The output.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/shared-credentials-and-flows/tasks.md
	 */
	public function run(IOutput $output): void {
		$services = $this->resolveServices(output: $output);
		if ($services === null) {
			return;
		}

		[$objects, $deriver] = $services;
		$report = (new SharePrincipalRepair(deriver: $deriver))->repair(
			page: self::pageReader(objects: $objects),
			write: self::credentialWriter(objects: $objects)
		);
		$this->reportOutcome(output: $output, report: $report);
	}//end run()

	/**
	 * The object service, scoped to the credential schema, and the deriver; null, reported, when either is missing.
	 *
	 * @param IOutput $output The output.
	 *
	 * @return array{0: ObjectServiceInterface, 1: SharePrincipalDeriverInterface}|null
	 */
	private function resolveServices(IOutput $output): ?array {
		try {
			// The operations key, as LocalStoreRegistry does: not every container aliases the contract interface.
			$objects = $this->container->get(ObjectOperationsInterface::class);
			$deriver = $this->container->get(SharePrincipalDeriverInterface::class);
			if ($objects instanceof ObjectServiceInterface === false) {
				$output->info('Shared credential lists not checked: no object service');
				return null;
			}

			$objects->setRegister(self::REGISTER)->setSchema(self::SCHEMA);
		} catch (Throwable $e) {
			$output->info('Shared credential lists not checked: ' . $e->getMessage());
			return null;
		}

		return [$objects, $deriver];
	}//end resolveServices()

	/**
	 * Reads one page of credentials as the system.
	 *
	 * @param ObjectServiceInterface $objects The object service, scoped to the credential schema.
	 *
	 * @return Closure(int, int): array<int, mixed> The page reader.
	 */
	private static function pageReader(ObjectServiceInterface $objects): Closure {
		return static fn (int $offset, int $limit): array => $objects->findAll(
			config: ['limit' => $limit, 'offset' => $offset],
			_rbac: false,
			_multitenancy: false
		);
	}//end pageReader()

	/**
	 * Writes one credential back as the system, in the credential schema.
	 *
	 * @param ObjectServiceInterface $objects The object service.
	 *
	 * @return Closure(ObjectEntity, array): void The writer.
	 */
	private static function credentialWriter(ObjectServiceInterface $objects): Closure {
		return static function (ObjectEntity $object, array $data) use ($objects): void {
			$objects->saveObject(
				object: $data,
				options: new ObjectSaveOptions(
					target: new ObjectFindTarget(register: self::REGISTER, schema: self::SCHEMA),
					uuid: (string)$object->getUuid()
				),
				_rbac: false,
				_multitenancy: false
			);
		};
	}//end credentialWriter()

	/**
	 * Report how many lists were checked and recomputed, and warn about those that could not be written.
	 *
	 * @param IOutput                                                         $output The output.
	 * @param array{checked: int, repaired: int, failed: array<int, string>} $report The repair's report.
	 *
	 * @return void
	 */
	private function reportOutcome(IOutput $output, array $report): void {
		$output->info(sprintf('Shared credential lists: %d checked, %d recomputed.', $report['checked'], $report['repaired']));
		if ($report['failed'] !== []) {
			$output->warning('Shared credential lists could not be rewritten for: ' . implode(', ', $report['failed']));
		}
	}//end reportOutcome()
}//end class
