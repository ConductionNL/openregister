<?php

/**
 * OpenRegister lifecycle inputs contract.
 *
 * @category Lifecycle
 * @package  OCA\OpenRegister\Lifecycle
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Lifecycle;

/**
 * Optional beside LifecycleGuardInterface: what a listed edges-mode move asks for, per object.
 *
 * An edge's `requires` guard that also implements this is asked, when the
 * available actions are listed, which inputs the move asks the reader for:
 * for example a closing move that asks for a result out of the object's own
 * list. The answer replaces the edge's published inputs; a field the edge
 * does not declare is not offered. Read-only, like the guard.
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */
interface LifecycleInputsInterface {
	/**
	 * The inputs the listed move asks for, or null to keep the declared ones.
	 *
	 * @param array<string, mixed> $object The object payload at its current state.
	 * @param string               $action The edge id.
	 * @param string               $userId The reader, '' when no user is signed in.
	 *
	 * @return list<array{field: string, required?: bool, label?: string, options?: list<array{value: string, label: string}>}>|null
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function inputsFor(array $object, string $action, string $userId): ?array;
}//end interface
