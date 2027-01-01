<?php

/**
 * OpenRegister DeferredEntryStore
 *
 * Keeps a deferred listener entry that is too large for a background job's
 * arguments in the app's data folder, so the job carries a short reference
 * and the entry is still delivered (openregister#4707).
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Deferral
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Deferral;

use OCA\OpenRegister\Kernel\Contracts\AppIdentity;
use OCP\Files\AppData\IAppDataFactory;
use OCP\Files\IAppData;
use OCP\Files\NotFoundException;
use OCP\Files\SimpleFS\ISimpleFile;
use OCP\Files\SimpleFS\ISimpleFolder;

/**
 * Stores oversized deferred entries aside and hands them back once.
 *
 * An entry is written as JSON under `deferred-entries/<id>.json` and removed
 * when it is taken, so a job that runs delivers it exactly once.
 *
 * @spec openspec/specs/event-driven-architecture/spec.md#requirement-a-deferred-listener-chunk-fits-the-job-argument-limit
 */
class DeferredEntryStore {

	/**
	 * The key a stub entry carries instead of the entry's content.
	 *
	 * @var string
	 */
	public const ASIDE_KEY = '@deferredAside';

	/**
	 * The app data folder the entries are kept in.
	 *
	 * @var string
	 */
	private const FOLDER = 'deferred-entries';

	/**
	 * The app's data store, resolved on first use.
	 *
	 * @var IAppData|null
	 */
	private ?IAppData $appData = null;

	/**
	 * Constructor.
	 *
	 * @param IAppDataFactory $appDataFactory The app data store's factory.
	 */
	public function __construct(
		private readonly IAppDataFactory $appDataFactory,
	) {
	}//end __construct()

	/**
	 * Store an entry and return the stub a job carries in its place.
	 *
	 * The stub keeps the entry's uuid, so logs and a failed restore still name the object.
	 *
	 * @param array<string, mixed> $entry The entry as it was deferred.
	 *
	 * @return array<string, string> The stub.
	 *
	 * @throws \Throwable When the entry cannot be written.
	 *
	 * @spec openspec/specs/event-driven-architecture/spec.md#requirement-a-deferred-listener-chunk-fits-the-job-argument-limit
	 */
	public function put(array $entry): array {
		$id = bin2hex(random_bytes(16));
		$this->folder()->newFile($id . '.json', (string)json_encode($entry));

		return [
			'uuid' => (string)($entry['uuid'] ?? ''),
			self::ASIDE_KEY => $id,
		];
	}//end put()

	/**
	 * Whether an entry is a stub for an entry stored aside.
	 *
	 * @param array<string, mixed> $entry The entry as the job received it.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/event-driven-architecture/spec.md#requirement-a-deferred-listener-chunk-fits-the-job-argument-limit
	 */
	public static function isStub(array $entry): bool {
		return is_string($entry[self::ASIDE_KEY] ?? null) === true;
	}//end isStub()

	/**
	 * The entry a stub stands for, removed from the store; null when it is gone or unreadable.
	 *
	 * @param array<string, mixed> $stub The stub the job carried.
	 *
	 * @return array<string, mixed>|null
	 *
	 * @spec openspec/specs/event-driven-architecture/spec.md#requirement-a-deferred-listener-chunk-fits-the-job-argument-limit
	 */
	public function take(array $stub): ?array {
		$id = (string)($stub[self::ASIDE_KEY] ?? '');
		if (preg_match('/^[a-f0-9]{32}$/', $id) !== 1) {
			return null;
		}

		try {
			$file = $this->folder()->getFile($id . '.json');
		} catch (NotFoundException) {
			return null;
		}

		return self::consume(file: $file);
	}//end take()

	/**
	 * Read an entry file and delete it, so an entry is taken once.
	 *
	 * @param ISimpleFile $file The entry file.
	 *
	 * @return array<string, mixed>|null The entry, or null when the file held no entry.
	 */
	private static function consume(ISimpleFile $file): ?array {
		$entry = json_decode($file->getContent(), true);
		$file->delete();

		if (is_array($entry) === false) {
			return null;
		}

		return $entry;
	}//end consume()

	/**
	 * The folder the entries are kept in, created when absent.
	 *
	 * @return ISimpleFolder
	 */
	private function folder(): ISimpleFolder {
		$this->appData ??= $this->appDataFactory->get(AppIdentity::APP_ID);
		try {
			return $this->appData->getFolder(self::FOLDER);
		} catch (NotFoundException) {
			return $this->appData->newFolder(self::FOLDER);
		}
	}//end folder()
}//end class
