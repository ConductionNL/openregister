<?php

/**
 * OpenRegister webhook secret seal
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Database
 * @package  OCA\OpenRegister\Db
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db;

use OCA\OpenRegister\Db\Support\SecretAtRest;
use OCP\AppFramework\Db\Entity;

/**
 * Seals a webhook's signing secret before it is written and opens it again
 * after the write and on every read. Without a SecretAtRest the secret is
 * stored as given. Split out of WebhookMapper.
 *
 * @spec openspec/specs/notificatie-engine/spec.md
 */
final class WebhookSecretSeal {
	/**
	 * Hold the secret encryption.
	 *
	 * @param SecretAtRest|null $secrets Encrypts the signing secret at rest; null stores it as given
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md
	 */
	public function __construct(
		private readonly ?SecretAtRest $secrets,
	) {
	}//end __construct()

	/**
	 * Seal a webhook's secret before it is written.
	 *
	 * @param Entity $entity The webhook.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md
	 */
	public function seal(Entity $entity): void {
		if ($this->secrets !== null && $entity instanceof Webhook) {
			$entity->setSecret($this->secrets->seal(value: $entity->getSecret()));
		}
	}//end seal()

	/**
	 * Open a webhook's secret again after it was written, so the caller keeps using it.
	 *
	 * @param Entity $entity The webhook.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md
	 */
	public function open(Entity $entity): void {
		if ($this->secrets !== null && $entity instanceof Webhook && $entity->getSecret() !== null) {
			$entity->setSecret($this->secrets->open(value: $entity->getSecret()) ?? SecretAtRest::UNREADABLE);
		}
	}//end open()

	/**
	 * A stored row with its secret opened.
	 *
	 * @param array<string, mixed> $row The row.
	 *
	 * @return array<string, mixed> The row.
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md
	 */
	public function openRow(array $row): array {
		if ($this->secrets !== null && isset($row['secret']) === true) {
			$row['secret'] = ($this->secrets->open(value: (string)$row['secret']) ?? SecretAtRest::UNREADABLE);
		}

		return $row;
	}//end openRow()
}//end class
