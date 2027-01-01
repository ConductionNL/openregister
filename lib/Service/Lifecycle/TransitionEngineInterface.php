<?php
/**
 * TransitionEngineInterface: the lifecycle moves of an object, as its callers use them.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Lifecycle
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Lifecycle;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Kernel\Contracts\Compliance\LifecycleTransitionInterface;
use OCA\OpenRegister\Kernel\Contracts\LifecycleActionsInterface;
use OCP\IUser;

/**
 * Runs a declared lifecycle transition and answers what a transition allows.
 *
 * Callers type against this, not against TransitionEngine, so the engine can
 * change without touching the controllers, jobs, flow nodes and task forms
 * that move objects.
 */
interface TransitionEngineInterface extends LifecycleTransitionInterface, LifecycleActionsInterface {

	/**
	 * Run a transition as a user, with the transition's declared inputs.
	 *
	 * @param string $objectId Object id, uuid or slug.
	 * @param string $action Transition action name.
	 * @param array<string, mixed> $data Values for the transition's declared `inputs`.
	 * @param IUser|null $actor The acting user; null for the session user.
	 *
	 * @return ObjectEntity The saved object after the transition.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	#[\Override]
	public function transition(string $objectId, string $action, array $data = [], ?IUser $actor = null): ObjectEntity;

	/**
	 * Run a transition on behalf of an app, without a user.
	 *
	 * @param string $objectId Object id, uuid or slug.
	 * @param string $action Transition action name.
	 * @param string $app The id of the app taking responsibility for the caller check.
	 * @param array<string, mixed> $data Values for the transition's declared `inputs`.
	 *
	 * @return ObjectEntity The saved object after the transition.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function transitionAsSystem(string $objectId, string $action, string $app, array $data = []): ObjectEntity;

	/**
	 * The inputs a schema's transition declares, or null when it declares no such transition.
	 *
	 * @param Schema $schema The schema whose lifecycle declares the transition.
	 * @param string $action The transition action name.
	 *
	 * @return list<array<string, mixed>>|null
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md#requirement-a-transition-may-declare-inputs-bounding-the-payload-it-accepts
	 */
	public function declaredInputs(Schema $schema, string $action): ?array;

	/**
	 * Check a payload against the declared inputs and keep the accepted values.
	 *
	 * @param array<int, mixed> $inputs The transition's declared `inputs` list.
	 * @param array<string, mixed> $data The caller-supplied payload.
	 * @param string $action The transition action name, for error messages.
	 *
	 * @return array<string, mixed> The accepted field => value pairs.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md#requirement-a-transition-may-declare-inputs-bounding-the-payload-it-accepts
	 */
	public function resolveTransitionInputs(array $inputs, array $data, string $action): array;
}//end interface
