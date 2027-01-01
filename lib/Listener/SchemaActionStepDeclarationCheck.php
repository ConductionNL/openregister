<?php
/**
 * The declared-action check of the schema save, with the action-step author check.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Listener
 * @package  OCA\OpenRegister\Listener
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Listener;

use Closure;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper\DeclaredActionCheck;
use OCA\OpenRegister\Kernel\Contracts\Core\SchemaDeclarationChecksInterface;
use OCA\OpenRegister\Kernel\Contracts\Processes\FlowNodeRightsGuardInterface;
use OCA\OpenRegister\Service\ObjectAction\ObjectActionValidatorInterface;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Throwable;

/**
 * Checks the declared actions, then refuses inline action steps the saver may not author.
 *
 * @spec openspec/specs/flow-engine/spec.md#requirement-a-flow-with-a-restricted-step-is-saved-only-by-someone-who-holds-its-right
 */
final class SchemaActionStepDeclarationCheck {

	/**
	 * Constructor.
	 *
	 * @param LoggerInterface    $logger    Logger the declared-action check reports to.
	 * @param ContainerInterface $container Resolves the action validator and the node-rights guard on first use,
	 *                                      which breaks the construction cycle through the flow services.
	 */
	public function __construct(
		private readonly LoggerInterface $logger,
		private readonly ContainerInterface $container,
	) {
	}//end __construct()

	/**
	 * The declared-action check, followed by the action-step author check.
	 *
	 * @param SchemaDeclarationChecksInterface|null $event The collection event, which answers the stored row when the check runs.
	 *
	 * @return Closure
	 *
	 * @spec openspec/specs/flow-engine/spec.md#requirement-a-flow-with-a-restricted-step-is-saved-only-by-someone-who-holds-its-right
	 */
	public function check(?SchemaDeclarationChecksInterface $event): Closure {
		$container = $this->container;
		return function (Schema $schema) use ($container, $event): void {
			(new DeclaredActionCheck(
				objectActions: static fn (): ?ObjectActionValidatorInterface => $container->get(ObjectActionValidatorInterface::class),
				logger: $this->logger
			))->check(schema: $schema);
			$this->assertActionStepAuthors(schema: $schema, stored: $event?->storedSchema());
		};
	}//end check()

	/**
	 * Refuse new or changed inline action steps the saver may not author.
	 *
	 * The steps become a flow the first time the action runs, so the author is
	 * judged here, at the save that writes them; an action whose steps match the
	 * stored row is not judged. Without a guard to ask only command-line work
	 * (install, `occ`) may change them.
	 *
	 * @param Schema      $schema The schema being saved.
	 * @param Schema|null $stored Its stored row, or null on a create.
	 *
	 * @return void
	 *
	 * @throws RuntimeException When a step may not be declared by this saver.
	 *
	 * @spec openspec/specs/flow-engine/spec.md#requirement-a-flow-with-a-restricted-step-is-saved-only-by-someone-who-holds-its-right
	 */
	private function assertActionStepAuthors(Schema $schema, ?Schema $stored): void {
		$configuration = ($schema->getConfiguration() ?? []);
		$before        = ($stored?->getConfiguration() ?? []);
		$guard         = $this->rightsGuard();
		if ($guard instanceof FlowNodeRightsGuardInterface) {
			$guard->assertCallerMayDeclareActionSteps(configuration: $configuration, stored: $before);
			return;
		}

		$key = 'x-openregister-action';
		if (PHP_SAPI !== 'cli' && ($configuration[$key] ?? null) !== ($before[$key] ?? null)) {
			throw new RuntimeException('The declared actions cannot be checked against the node rights; refusing to save them.');
		}
	}//end assertActionStepAuthors()

	/**
	 * The node-rights guard, or null when the container cannot build it.
	 *
	 * @return mixed The guard, or null.
	 */
	private function rightsGuard(): mixed {
		try {
			return $this->container->get(FlowNodeRightsGuardInterface::class);
		} catch (Throwable $e) {
			return null;
		}
	}//end rightsGuard()
}//end class
