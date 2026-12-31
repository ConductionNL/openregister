<?php

/**
 * OpenRegister TransitionEngineModes
 *
 * Builds the two delegating modes of TransitionEngine: the provider mode and
 * the graph mode.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Lifecycle
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Lifecycle;

/**
 * The provider mode (a registered lifecycle provider moves the object) and the
 * graph mode (the schema's declared transitions), built from the engine's
 * services and the parts they share with it. Split from TransitionEngineParts,
 * which builds the other parts.
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */
final class TransitionEngineModes
{

	/**
	 * Moves an object through a registered lifecycle provider.
	 *
	 * @var LifecycleProviderMode
	 */
	public readonly LifecycleProviderMode $providerMode;

	/**
	 * Moves an object along its schema's declared transition graph.
	 *
	 * @var LifecycleGraphMode
	 */
	public readonly LifecycleGraphMode $graphMode;

	/**
	 * Build both modes.
	 *
	 * @param TransitionEngineServices  $services   The subjects, the dispatch and the platform.
	 * @param TransitionInputs          $inputs     Reads a transition's inputs.
	 * @param TransitionSave            $save       Saves the moved object.
	 * @param LifecycleCallerPermission $permission Whether the caller may take a transition.
	 * @param \Closure                  $announce   The announcer's announce, called after a move.
	 * @param callable                  $loadSchema The engine's schema load, given an object, answering its schema or null.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function __construct(
		TransitionEngineServices $services,
		TransitionInputs $inputs,
		TransitionSave $save,
		LifecycleCallerPermission $permission,
		\Closure $announce,
		callable $loadSchema
	) {
		$objects    = $services->subjects->objectService;
		$candidates = new LifecycleGraphCandidates(objectService: $objects, permission: $permission, loadSchema: $loadSchema(...));

		$this->providerMode = new LifecycleProviderMode(move: $this->providerMove(services: $services), inputs: $inputs, announce: $announce);
		$this->graphMode    = new LifecycleGraphMode(candidates: $candidates, inputs: $inputs, save: $save, announce: $announce);
	}//end __construct()

	/**
	 * The move a registered lifecycle provider answers.
	 *
	 * @param TransitionEngineServices $services The subjects, the dispatch and the platform.
	 *
	 * @return LifecycleProviderMove The move.
	 */
	private function providerMove(TransitionEngineServices $services): LifecycleProviderMove {
		$platform = $services->platform;

		return new LifecycleProviderMove(
			registry: $services->dispatch->providerRegistry,
			objectService: $services->subjects->objectService,
			userSession: $platform->userSession,
			logger: $platform->logger
		);
	}//end providerMove()
}//end class
