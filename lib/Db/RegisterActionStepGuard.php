<?php

/**
 * The check that a register save may declare its inline action steps.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Db
 * @package  OCA\OpenRegister\Db
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db;

use OCA\OpenRegister\Kernel\Contracts\Core\NodeRightsMapInterface;
use Psr\Container\ContainerInterface;
use RuntimeException;

/**
 * Refuses new or changed inline action steps the saver may not author.
 *
 * The node rights live in Processes, behind NodeRightsMapInterface; without a
 * map to ask, only command-line work may change a register's declared actions.
 *
 * @spec openspec/specs/flow-engine/spec.md#requirement-a-flow-with-a-restricted-step-is-saved-only-by-someone-who-holds-its-right
 */
final class RegisterActionStepGuard {

	/**
	 * Constructor.
	 *
	 * @param ContainerInterface $container The container the node-rights map is read from.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly ContainerInterface $container,
	) {
	}//end __construct()

	/**
	 * Refuse new or changed inline action steps the saver may not author.
	 *
	 * A register's declared actions are inherited by its schemas, and their
	 * steps are stored and published as a flow the first time anyone runs the
	 * action, so the author is judged at the save that writes them (the node
	 * rights live in Processes, behind NodeRightsMapInterface). An action whose
	 * steps match the stored row is not judged. Without a node-rights map to
	 * ask, only command-line work (install, `occ`) may change the actions.
	 *
	 * @param Register      $register The register being saved.
	 * @param Register|null $stored   Its stored row, or null on a create.
	 *
	 * @return void
	 *
	 * @throws \RuntimeException When a step may not be declared by this saver.
	 *
	 * @spec openspec/specs/flow-engine/spec.md#requirement-a-flow-with-a-restricted-step-is-saved-only-by-someone-who-holds-its-right
	 */
	public function assertAuthors(Register $register, ?Register $stored): void {
		$configuration = $register->getConfiguration();
		$before        = ($stored?->getConfiguration() ?? []);
		$rights        = $this->nodeRights();
		if ($rights !== null) {
			$rights->assertCallerMayDeclareActionSteps(configuration: $configuration, stored: $before);
			return;
		}

		$key = 'x-openregister-action';
		if (PHP_SAPI !== 'cli' && ($configuration[$key] ?? null) !== ($before[$key] ?? null)) {
			throw new RuntimeException('The declared actions cannot be checked against the node rights; refusing to save them.');
		}
	}//end assertAuthors()

	/**
	 * The node-rights map, or null when the container cannot provide one.
	 *
	 * @return NodeRightsMapInterface|null The map, or null.
	 */
	private function nodeRights(): ?NodeRightsMapInterface {
		try {
			$rights = $this->container->get(NodeRightsMapInterface::class);
		} catch (\Throwable $e) {
			return null;
		}

		if ($rights instanceof NodeRightsMapInterface) {
			return $rights;
		}

		return null;
	}//end nodeRights()
}//end class
