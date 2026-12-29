<?php

/**
 * The node-rights questions the flow controllers ask.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Flow
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/flow-engine/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow;

use OCA\OpenRegister\Kernel\Contracts\Core\NodeRightsMapInterface;
use OCA\OpenRegister\Kernel\Contracts\Processes\FlowNodeRightsListInterface;
use OCP\IUser;

/**
 * Which right a step needs, and whether an author may save a flow holding it.
 *
 * The administrator's node map itself is the Core port it extends.
 */
interface FlowNodeRightsGuardInterface extends NodeRightsMapInterface, FlowNodeRightsListInterface {

	/**
	 * The right a step of this type and configuration needs, or null.
	 *
	 * @param string               $type   The step type.
	 * @param array<string, mixed> $config The step's configuration.
	 *
	 * @return string|null The right, or null when it needs none.
	 *
	 * @spec openspec/specs/flow-engine/spec.md#requirement-a-flow-step-type-can-require-a-named-right
	 */
	public function rightFor(string $type, array $config): ?string;

	/**
	 * Refuse unless the user holds the right of every step in the new and the stored document.
	 *
	 * @param IUser                     $user     The author.
	 * @param array<string, mixed>      $document The document being saved (`nodes`, `edges`).
	 * @param array<string, mixed>|null $stored   The stored document of the flow being changed, or null.
	 *
	 * @return void
	 *
	 * @throws FlowNodeRightRefused For the first step whose right the user lacks.
	 *
	 * @spec openspec/specs/flow-engine/spec.md#requirement-a-flow-with-a-restricted-step-is-saved-only-by-someone-who-holds-its-right
	 */
	public function assertMayAuthor(IUser $user, array $document, ?array $stored=null): void;

	/**
	 * Refuse unless the signed-in caller holds the right of every step in the new and the stored document.
	 *
	 * For the save paths that do not go through FlowController: the MCP tool, a
	 * schema's declared flows and a federated bundle install. Work without a
	 * signed-in user is the app itself only on the command line (install,
	 * `occ`, cron); anywhere else nobody holds a right.
	 *
	 * @param array<string, mixed>      $document The document being saved (`nodes`, `edges`).
	 * @param array<string, mixed>|null $stored   The stored document being changed, or null.
	 *
	 * @return void
	 *
	 * @throws FlowNodeRightRefused For the first step whose right the caller lacks.
	 *
	 * @spec openspec/specs/flow-engine/spec.md#requirement-a-flow-with-a-restricted-step-is-saved-only-by-someone-who-holds-its-right
	 */
	public function assertCallerMayAuthor(array $document, ?array $stored=null): void;

	/**
	 * The palette with each entry's `requiresRight` and, for this user, `locked`.
	 *
	 * @param IUser                            $user    The caller.
	 * @param array<int, array<string, mixed>> $palette The registry's palette.
	 *
	 * @return array<int, array<string, mixed>> The palette.
	 *
	 * @spec openspec/specs/flow-engine/spec.md#requirement-a-flow-step-type-can-require-a-named-right
	 */
	public function annotatePalette(IUser $user, array $palette): array;

	/**
	 * Every node right in use, with its description and the node types that require it.
	 *
	 * @return array<string, array{description: string, nodeTypes: array<int, string>}> Keyed by right.
	 *
	 * @spec openspec/specs/flow-engine/spec.md#requirement-the-action-rights-are-administered-and-published
	 */
	#[\Override]
	public function nodeRights(): array;
}//end interface
