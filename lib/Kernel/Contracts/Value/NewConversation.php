<?php

/**
 * A conversation a user starts with one agent.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Kernel\Contracts\Value
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/specs/chat-ai/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Value;

/**
 * The fields of a new conversation; the mapper mints its uuid and timestamps.
 *
 * An organisation or metadata left null is not written, so the column keeps its default.
 *
 * @psalm-immutable
 *
 * @spec openspec/specs/chat-ai/spec.md
 */
final class NewConversation {
	/**
	 * Hold the fields.
	 *
	 * @param string                    $userId       Owning user ID.
	 * @param int|null                  $agentId      Agent ID, or null for none.
	 * @param string|null               $title        Conversation title, or null for none.
	 * @param string|null               $organisation Organisation UUID, or null to leave unset.
	 * @param array<string, mixed>|null $metadata     Metadata, or null to leave unset.
	 */
	public function __construct(
		public readonly string $userId,
		public readonly ?int $agentId,
		public readonly ?string $title,
		public readonly ?string $organisation = null,
		public readonly ?array $metadata = null,
	) {
	}//end __construct()
}//end class
