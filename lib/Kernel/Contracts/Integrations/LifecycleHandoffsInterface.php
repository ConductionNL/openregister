<?php
/**
 * LifecycleHandoffsInterface: the handoffs a schema declares, and running one of them.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Contract
 * @package  OCA\OpenRegister\Kernel\Contracts\Integrations
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Integrations;

use OCA\OpenRegister\Db\Schema;

/**
 * List a schema's declared handoffs and run one on a source object.
 *
 * Integrations owns the handoff engine and binds it in its own wiring; the
 * Processes lifecycle listener reaches it through this port to fire the
 * handoffs declared for a state transition.
 *
 * @spec openspec/specs/semantic-object-handoff/spec.md
 */
interface LifecycleHandoffsInterface extends ObjectHandoffInterface {

	/**
	 * All `x-openregister-handoff` entries declared on a schema.
	 *
	 * @param Schema $schema The source schema.
	 *
	 * @return array<int, array<string, mixed>> The declared entries (empty when none).
	 *
	 * @spec openspec/specs/semantic-object-handoff/spec.md
	 */
	public function declaredHandoffs(Schema $schema): array;
}//end interface
