<?php

/**
 * ConnectionReportsInterface: the connection reports a settings save sends to integriq.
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
 *
 * @spec openspec/specs/app-connections/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Integrations;

use OCA\OpenRegister\Kernel\Contracts\Compliance\ConnectionStatusReporterInterface;

/**
 * The connection reports Configuration's settings controllers send.
 *
 * Integrations implements it in ConnectionReporter and binds this port in its
 * own map, so the settings side reaches integriq's connection registry
 * without naming an Integrations class.
 */
interface ConnectionReportsInterface extends ConnectionStatusReporterInterface {

	/**
	 * Ask integriq to resolve every connection whose config keys a save wrote.
	 *
	 * A save that names none of a connection's keys leaves that connection
	 * alone. Integriq reads the saved values itself and decides the status.
	 *
	 * @param array<int, string> $savedKeys The app-config keys the save wrote.
	 *
	 * @return array<int, string> The connection keys a refresh was sent for.
	 *
	 * @spec openspec/specs/app-connections/spec.md
	 */
	public function refreshFromSave(array $savedKeys): array;

	/**
	 * Report which LLM providers a settings save left chosen.
	 *
	 * With no provider nothing answers: chat throws a 503. So an empty choice is
	 * `unconfigured`, never `simulated`. One of the two is `limited`, both is
	 * `configured`. A save tests nothing, and the message says so
	 * (adopt-connection-registry design D2).
	 *
	 * @param mixed $chatProvider      The saved `chatProvider` value.
	 * @param mixed $embeddingProvider The saved `embeddingProvider` value.
	 *
	 * @return bool True when the report was sent.
	 *
	 * @spec openspec/specs/app-connections/spec.md
	 */
	public function reportLlmProviders(mixed $chatProvider, mixed $embeddingProvider): bool;
}//end interface
