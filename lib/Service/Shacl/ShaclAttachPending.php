<?php

/**
 * ShaclAttachPending: the "Preparing shapes" state of a queued attach.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Shacl
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Shacl;

use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IAppConfig;

/**
 * Remembers, per schema, that a large shapes document is being attached in
 * the background, and why it failed when it did, so the Shapes tab can show
 * "Preparing shapes" and then the refusal. Kept as a lazy app config value:
 * the change owns no table (design decision 6), and the state is one small
 * record per schema that lives only until the job ends or the next attach.
 *
 * @spec openspec/changes/shacl-validation/specs/shacl-validation/spec.md
 */
class ShaclAttachPending
{

	private const APP_ID = 'openregister';

	private const KEY_PREFIX = 'shacl_attach_pending_';

	/**
	 * Constructor.
	 *
	 * @param IAppConfig   $appConfig The app config.
	 * @param ITimeFactory $time      The clock.
	 */
	public function __construct(
		private readonly IAppConfig $appConfig,
		private readonly ITimeFactory $time,
	) {
	}//end __construct()

	/**
	 * Record that an attach of a URL is queued for a schema.
	 *
	 * @param int    $schemaId The schema.
	 * @param string $url      The document being attached.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/shacl-validation/specs/shacl-validation/spec.md
	 */
	public function preparing(int $schemaId, string $url): void {
		$this->write(schemaId: $schemaId, record: ['state' => 'preparing', 'url' => $url, 'since' => $this->time->getTime()]);
	}//end preparing()

	/**
	 * Record why a queued attach failed.
	 *
	 * @param int                  $schemaId The schema.
	 * @param string               $code     The refusal's code.
	 * @param string               $message  The refusal's message.
	 * @param array<string, mixed> $detail   The refusal's detail.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/shacl-validation/specs/shacl-validation/spec.md
	 */
	public function failed(int $schemaId, string $code, string $message, array $detail=[]): void {
		$record = ($this->of(schemaId: $schemaId) ?? []);
		$record = ['state' => 'failed', 'error' => $code, 'message' => $message, 'detail' => $detail] + $record;
		$this->write(schemaId: $schemaId, record: $record);
	}//end failed()

	/**
	 * Forget the state: the slice is in the block.
	 *
	 * @param int $schemaId The schema.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/shacl-validation/specs/shacl-validation/spec.md
	 */
	public function clear(int $schemaId): void {
		$this->appConfig->deleteKey(app: self::APP_ID, key: self::KEY_PREFIX.$schemaId);
	}//end clear()

	/**
	 * The schema's queued attach, if any.
	 *
	 * @param int $schemaId The schema.
	 *
	 * @return array<string, mixed>|null `{state: preparing|failed, url, since, error?, message?, detail?}`, or null.
	 *
	 * @spec openspec/changes/shacl-validation/specs/shacl-validation/spec.md
	 */
	public function of(int $schemaId): ?array {
		$stored = $this->appConfig->getValueString(app: self::APP_ID, key: self::KEY_PREFIX.$schemaId, default: '', lazy: true);
		$record = json_decode($stored, true);
		if (is_array($record) === false) {
			return null;
		}

		return $record;
	}//end of()

	/**
	 * Store a record.
	 *
	 * @param int                  $schemaId The schema.
	 * @param array<string, mixed> $record   The record.
	 *
	 * @return void
	 */
	private function write(int $schemaId, array $record): void {
		$this->appConfig->setValueString(app: self::APP_ID, key: self::KEY_PREFIX.$schemaId, value: (string) json_encode($record), lazy: true);
	}//end write()
}//end class
