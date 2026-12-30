<?php

/**
 * OpenRegister TransitionEngineParts
 *
 * Builds the collaborators TransitionEngine hands its jobs to, from the
 * services the engine is constructed with.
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
 * The parts of TransitionEngine: the subject lookup, the save, the caller's
 * permission, the action words, the inputs, the announcer and the two
 * delegating modes.
 *
 * Every part is stateless, so one set serves every call. Building them here
 * keeps the engine's constructor and DI wiring unchanged while the engine
 * itself only names this class.
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */
final class TransitionEngineParts {

	/**
	 * Finds the object a lifecycle call acts on.
	 *
	 * @var TransitionSubjectLookup
	 */
	public readonly TransitionSubjectLookup $subjects;

	/**
	 * Saves a transitioned object's data inside the write boundary.
	 *
	 * @var TransitionSave
	 */
	public readonly TransitionSave $save;

	/**
	 * Whether the caller holds an action on an object.
	 *
	 * @var LifecycleCallerPermission
	 */
	public readonly LifecycleCallerPermission $permission;

	/**
	 * The schema's own words for a declared action, in the reader's language.
	 *
	 * @var LifecycleActionWords
	 */
	public readonly LifecycleActionWords $words;

	/**
	 * A transition's declared `inputs`: published, and enforced on a move.
	 *
	 * @var TransitionInputs
	 */
	public readonly TransitionInputs $inputs;

	/**
	 * Dispatches ObjectTransitionedEvent for a committed move.
	 *
	 * @var TransitionAnnouncer
	 */
	public readonly TransitionAnnouncer $announcer;

	/**
	 * The provider mode: the actions a provider offers and the move it runs.
	 *
	 * @var LifecycleProviderMode
	 */
	public readonly LifecycleProviderMode $providerMode;

	/**
	 * The graph mode: its action listing and its apply path.
	 *
	 * @var LifecycleGraphMode
	 */
	public readonly LifecycleGraphMode $graphMode;

	/**
	 * Constructor.
	 *
	 * @param TransitionEngineServices $services   The subjects, the dispatch, the platform and the access guard.
	 * @param callable                 $loadSchema The engine's schema load, given an object, answering its schema or null.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function __construct(TransitionEngineServices $services, callable $loadSchema) {
		$subjects = $services->subjects;
		$dispatch = $services->dispatch;
		$platform = $services->platform;

		$this->subjects   = new TransitionSubjectLookup(objectService: $subjects->objectService);
		$this->save       = new TransitionSave(
			writeBoundary: $dispatch->writeBoundary,
			objectService: $subjects->objectService,
			userSession: $platform->userSession
		);
		$this->permission = new LifecycleCallerPermission(permissionHandler: $services->permissionHandler, userSession: $platform->userSession);
		$this->words      = new LifecycleActionWords(l10nFactory: $platform->l10nFactory);
		$this->inputs     = new TransitionInputs();
		$this->announcer  = self::announcer(services: $services);

		$announce = $this->announcer->announce(...);
		$this->providerMode = $this->newProviderMode(services: $services, announce: $announce);
		$this->graphMode    = new LifecycleGraphMode(
			candidates: new LifecycleGraphCandidates(
				objectService: $subjects->objectService,
				permission: $this->permission,
				loadSchema: $loadSchema(...)
			),
			inputs: $this->inputs,
			save: $this->save,
			announce: $announce
		);
	}//end __construct()

	/**
	 * The provider mode, which lets the app that owns a schema answer its moves.
	 *
	 * @param TransitionEngineServices $services The subjects, the dispatch and the platform.
	 * @param \Closure                 $announce The announcer's announce, called after a move.
	 *
	 * @return LifecycleProviderMode The provider mode.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	private function newProviderMode(TransitionEngineServices $services, \Closure $announce): LifecycleProviderMode {
		$platform = $services->platform;

		return new LifecycleProviderMode(
			move: new LifecycleProviderMove(
				registry: $services->dispatch->providerRegistry,
				objectService: $services->subjects->objectService,
				userSession: $platform->userSession,
				logger: $platform->logger
			),
			inputs: $this->inputs,
			announce: $announce
		);
	}//end newProviderMode()

	/**
	 * The announcer of transitions, over the engine's event dispatch and event scope.
	 *
	 * @param TransitionEngineServices $services The subjects, the dispatch and the platform.
	 *
	 * @return TransitionAnnouncer The announcer.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	private static function announcer(TransitionEngineServices $services): TransitionAnnouncer {
		$platform = $services->platform;

		return new TransitionAnnouncer(
			eventDispatcher: $services->dispatch->eventDispatcher,
			userSession: $platform->userSession,
			writeBoundary: $services->dispatch->writeBoundary,
			scope: new TransitionEventScope(
				registerMapper: $services->subjects->catalog->registers(),
				schemaMapper: $services->subjects->catalog->schemas(),
				appConfig: $platform->appConfig,
				logger: $platform->logger
			),
			logger: $platform->logger
		);
	}//end announcer()
}//end class
