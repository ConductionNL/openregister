<?php

/**
 * Whether a principal exists at all, apart from who holds it now.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Flow\Principal
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/flow-typed-principals/spec.md#requirement-a-reference-that-resolves-to-nobody-refuses-the-task
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow\Principal;

/**
 * Optional companion to IPrincipalResolver: says whether a principal EXISTS.
 *
 * A group that does not exist and a group without members both resolve to
 * nobody, but they are fixed in different places: the first is a typo or a
 * group never created, the second is an empty group someone has to fill. A
 * step that fails for either names which it is, so the author knows where to
 * look.
 *
 * SEPARATE AND OPTIONAL on purpose, like IFlowNodeConfigKeys: resolvers live
 * in other apps, and widening IPrincipalResolver would make every un-updated
 * resolver a fatal error on load. A resolver without it is simply not asked,
 * and its references are reported as resolving to nobody, as before.
 */
interface IPrincipalExistence {

	/**
	 * Whether the principal with this id exists on this instance.
	 *
	 * @param string $id The id within the resolver's type.
	 *
	 * @return bool True when it exists, whether or not anybody holds it now.
	 *
	 * @spec openspec/specs/flow-typed-principals/spec.md#requirement-a-reference-that-resolves-to-nobody-refuses-the-task
	 */
	public function exists(string $id): bool;
}//end interface
