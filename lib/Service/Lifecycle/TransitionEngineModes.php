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
	 * The engine's schema load, as a closure.
	 *
	 * @var \Closure
	 */
	private readonly \Closure $loadSchema;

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
		private readonly TransitionEngineServices $services,
		private readonly TransitionInputs $inputs,
		private readonly TransitionSave $save,
		private readonly LifecycleCallerPermission $permission,
		private readonly \Closure $announce,
		callable $loadSchema
	) {
		$this->loadSchema   = $loadSchema(...);
		$this->providerMode = $this->buildProviderMode();
		$this->graphMode    = $this->buildGraphMode();
	}//end __construct()

	/**
	 * Build the provider mode: a registered lifecycle provider moves the object.
	 *
	 * @return LifecycleProviderMode The provider mode.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	private function buildProviderMode(): LifecycleProviderMode {
		$platform = $this->services->platform;

		return new LifecycleProviderMode(
			move: new LifecycleProviderMove(
				registry: $this->services->dispatch->providerRegistry,
				objectService: $this->services->subjects->objectService,
				userSession: $platform->userSession,
				logger: $platform->logger
			),
			inputs: $this->inputs,
			announce: $this->announce
		);
	}//end buildProviderMode()

	/**
	 * Build the graph mode: the object moves along its schema's declared transitions.
	 *
	 * @return LifecycleGraphMode The graph mode.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	private function buildGraphMode(): LifecycleGraphMode {
		return new LifecycleGraphMode(
			candidates: new LifecycleGraphCandidates(
				objectService: $this->services->subjects->objectService,
				permission: $this->permission,
				loadSchema: $this->loadSchema
			),
			inputs: $this->inputs,
			save: $this->save,
			announce: $this->announce
		);
	}//end buildGraphMode()
}//end class
