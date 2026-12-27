<?php

/**
 * ChunkedUploadService: uploads a large file in parts, resumably, and creates
 * the file only once every byte is there and matches its declared SHA-256.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\File
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/file-actions/spec.md#requirement-a-large-file-uploads-in-parts-with-stated-boundaries-req-lfh-002
 * @spec openspec/specs/file-actions/spec.md#requirement-an-interrupted-upload-resumes-and-states-its-completeness-req-lfh-003
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\File;

use DateInterval;
use DateTime;
use DateTimeInterface;
use OCA\OpenRegister\Kernel\Contracts\AppIdentity;
use OCA\OpenRegister\Kernel\Contracts\UploadScanUnavailable;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\UploadSession;
use OCA\OpenRegister\Files\Controller\Support\FileActionRefusal;
use OCP\Files\File;
use OCP\Files\IAppData;
use OCP\Files\NotFoundException;
use OCP\Files\SimpleFS\ISimpleFolder;
use Psr\Log\LoggerInterface;
use Symfony\Component\Uid\Uuid;
use Throwable;

/**
 * Upload sessions: open, store a part, report, complete, expire.
 *
 * A session states the declared name, size and SHA-256 and cuts the size into
 * parts of `upload.partSizeBytes`; the last part may be shorter. A part is
 * stored only when its length is exactly its range's, under the app's data
 * folder `uploads/{uploadId}`, never in the object's folder. Completion fails
 * closed: a missing part, a size or a checksum that does not match, or a
 * refused upload check creates no file and keeps the parts for a retry until
 * the session expires. The file is created through FileWriterInterface::addFile(),
 * the path `FilesController::create()` uses, so it gets the same upload checks.
 *
 * @spec openspec/specs/file-actions/spec.md#requirement-a-large-file-uploads-in-parts-with-stated-boundaries-req-lfh-002
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects) A session spans the app data folder, the session store, the object
 *   rule, hashing, the clock and the file writer; each is one step of open, store, complete or expire.
 */
class ChunkedUploadService {

	/**
	 * The app data folder the parts live under.
	 *
	 * @var string
	 */
	public const FOLDER = 'uploads';

	/**
	 * Bytes copied per read while assembling.
	 *
	 * @var int
	 */
	private const COPY_BUFFER = 1048576;

	/**
	 * The app's data store, resolved on first use.
	 *
	 * @var IAppData|null
	 */
	private ?IAppData $appData = null;

	/**
	 * Constructor.
	 *
	 * @param ChunkedUploadStorage $storage The sessions table, the app data store, the part size and lifetime, and the clock.
	 * @param ChunkedUploadOutput  $output  The malware check and the file writer the assembled file goes through.
	 * @param LoggerInterface      $logger  Logger.
	 */
	public function __construct(
		private readonly ChunkedUploadStorage $storage,
		private readonly ChunkedUploadOutput $output,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Open a session for a declared file on an object.
	 *
	 * @param UploadCaller $caller   The user opening it and the object the file is for.
	 * @param array        $declared The request body: name, size, sha256.
	 *
	 * @return array<string, mixed> The plan: uploadId, partSize, partCount, parts, expiresAt.
	 *
	 * @throws FileActionRefusal With 400 for a missing name, a size that is not positive or a SHA-256 that is not 64 hex digits.
	 *
	 * @spec openspec/changes/archive/2026-12-05-large-file-handling/tasks.md#task-2-1
	 */
	public function open(UploadCaller $caller, array $declared): array {
		$session = $this->newSession(caller: $caller, declaration: $this->declaration(declared: $declared));
		$this->storage->sessions->insert($session);

		return $this->plan(session: $session);
	}//end open()

	/**
	 * The session the caller may use: theirs, on this object, and not expired.
	 *
	 * Anything else is answered as not there, so a session id of somebody
	 * else's tells nothing about it.
	 *
	 * @param string       $uploadId The upload id.
	 * @param UploadCaller $caller   The caller and the object the route names.
	 *
	 * @return UploadSession
	 *
	 * @throws FileActionRefusal With 404 when it is not the caller's usable session.
	 *
	 * @spec openspec/changes/archive/2026-12-05-large-file-handling/tasks.md#task-2-2
	 */
	public function sessionFor(string $uploadId, UploadCaller $caller): UploadSession {
		$session = $this->storage->sessions->findByUploadId(uploadId: $uploadId);
		if ($session === null || self::belongsTo(session: $session, caller: $caller) === false || $this->isExpired(session: $session) === true) {
			throw new FileActionRefusal(message: 'Upload session not found', code: 404);
		}

		return $session;
	}//end sessionFor()

	/**
	 * Whether an upload session was opened by this signed-in caller on this object.
	 *
	 * @param UploadSession $session The stored session.
	 * @param UploadCaller  $caller  The caller and the object.
	 *
	 * @return bool True when the user and the object both match.
	 */
	private static function belongsTo(UploadSession $session, UploadCaller $caller): bool {
		$objectIds = [(string) $caller->object->getUuid(), (string) $caller->object->getId()];
		return $caller->userId !== ''
			&& hash_equals($session->getUserId(), $caller->userId) === true
			&& in_array($session->getObjectUuid(), $objectIds, true) === true;
	}//end belongsTo()

	/**
	 * Store part n; a part whose length differs from its range is refused and nothing is stored.
	 *
	 * @param UploadSession $session The caller's session.
	 * @param UploadPart    $part    The part number, from 1, and its bytes.
	 *
	 * @return array<string, mixed> The session status after it.
	 *
	 * @throws FileActionRefusal With 400 for a part number outside the plan or a wrong length.
	 *
	 * @spec openspec/changes/archive/2026-12-05-large-file-handling/tasks.md#task-2-1
	 */
	public function storePart(UploadSession $session, UploadPart $part): array {
		$this->assertPartFits(session: $session, part: $part);
		$this->partsFolder(session: $session, create: true)->newFile(self::partName(n: $part->n), $part->bytes);
		$session->markReceived(n: $part->n);
		$session->setExpiresAt($this->expiry());
		$this->storage->sessions->update($session);

		return $this->status(session: $session);
	}//end storePart()

	/**
	 * The plan and what has arrived: received, missing and complete.
	 *
	 * @param UploadSession $session The session.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/changes/archive/2026-12-05-large-file-handling/tasks.md#task-2-1
	 */
	public function status(UploadSession $session): array {
		$missing = $session->missingParts();

		return $this->plan(session: $session) + [
			'name' => $session->getName(),
			'size' => $session->getSize(),
			'sha256' => $session->getSha256(),
			'received' => $session->receivedParts(),
			'missing' => $missing,
			'complete' => ($missing === []),
		];
	}//end status()

	/**
	 * Assemble the parts, verify size and SHA-256 and create the file on the object.
	 *
	 * Fails closed: nothing is created when a part is missing, the size or the
	 * checksum differs, or the file creation refuses the bytes; the parts stay
	 * for a retry. On success the parts and the session are removed.
	 *
	 * @param UploadSession $session The caller's session.
	 * @param ObjectEntity  $object  The object, its update right checked again by the caller.
	 *
	 * @return File The created file.
	 *
	 * @throws FileActionRefusal With 409 naming the missing parts or the mismatch.
	 * @throws \Exception        When the file creation refuses the upload (the shared upload checks).
	 *
	 * @spec openspec/changes/archive/2026-12-05-large-file-handling/tasks.md#task-3-1
	 */
	public function complete(UploadSession $session, ObjectEntity $object): File {
		$this->assertAllPartsReceived(session: $session);
		$assembled = $this->assemble(session: $session);
		try {
			$this->assertAssembledAsDeclared(session: $session, assembled: $assembled);
			rewind($assembled['stream']);
			$file = $this->writeScanned(session: $session, target: new FileTarget(object: $object), stream: $assembled['stream']);
		} finally {
			// Nextcloud's file write closes the stream it was handed; close it only when it is still open.
			self::closeIfOpen(stream: $assembled['stream']);
		}

		$this->discard(session: $session);

		return $file;
	}//end complete()

	/**
	 * Remove every session that expired, with its parts.
	 *
	 * @return int How many were removed.
	 *
	 * @spec openspec/changes/archive/2026-12-05-large-file-handling/tasks.md#task-3-2
	 */
	public function removeExpired(): int {
		$removed = 0;
		foreach ($this->storage->sessions->findExpired(now: $this->now()) as $session) {
			try {
				$this->discard(session: $session);
				$removed++;
			} catch (Throwable $e) {
				$this->logger->warning(
					message: '[ChunkedUploadService] Could not remove an expired upload session',
					context: ['file' => __FILE__, 'line' => __LINE__, 'uploadId' => $session->getUploadId(), 'error' => $e->getMessage()]
				);
			}
		}

		return $removed;
	}//end removeExpired()

	/**
	 * The plan a session states: id, part size and count, every part's range and the expiry.
	 *
	 * @param UploadSession $session The session.
	 *
	 * @return array<string, mixed>
	 */
	private function plan(UploadSession $session): array {
		$parts = [];
		for ($n = 1; $n <= $session->partCount(); $n++) {
			$parts[] = $session->partRange(n: $n);
		}

		return [
			'uploadId' => $session->getUploadId(),
			'partSize' => $session->getPartSize(),
			'partCount' => $session->partCount(),
			'parts' => $parts,
			'expiresAt' => $session->getExpiresAt()?->format(DateTimeInterface::ATOM),
		];
	}//end plan()

	/**
	 * The parts, in order, copied into one temporary stream with its size and SHA-256.
	 *
	 * @param UploadSession $session The session.
	 *
	 * @return array{stream: resource, size: int, sha256: string}
	 *
	 * @throws FileActionRefusal With 409 when a part recorded as received cannot be read.
	 */
	private function assemble(UploadSession $session): array {
		$folder = $this->partsFolder(session: $session, create: false);
		$stream = fopen('php://temp/maxmemory:' . (8 * self::COPY_BUFFER), 'w+b');
		$size   = 0;
		for ($n = 1; $n <= $session->partCount(); $n++) {
			$part = self::openPart(folder: $folder, n: $n);
			if (is_resource($part) === false) {
				fclose($stream);
				throw new FileActionRefusal(message: sprintf('The upload is not complete; missing parts: %d', $n), code: 409);
			}

			$size += (int) stream_copy_to_stream($part, $stream);
			fclose($part);
		}

		return ['stream' => $stream, 'size' => $size, 'sha256' => self::sha256Of(stream: $stream)];
	}//end assemble()

	/**
	 * Part n's bytes as a read stream.
	 *
	 * @param ISimpleFolder|null $folder The session's parts folder, null when absent.
	 * @param int                $n      The part number.
	 *
	 * @return mixed The stream; anything else when the part cannot be read.
	 */
	private static function openPart(?ISimpleFolder $folder, int $n): mixed {
		try {
			return $folder?->getFile(self::partName(n: $n))->read();
		} catch (NotFoundException) {
			return null;
		}
	}//end openPart()

	/**
	 * The SHA-256 of a stream's whole content; the stream is left at its end.
	 *
	 * @param resource $stream The stream.
	 *
	 * @return string The hex digest.
	 */
	private static function sha256Of($stream): string {
		rewind($stream);
		$hash = hash_init('sha256');
		while (feof($stream) === false) {
			hash_update($hash, (string) fread($stream, self::COPY_BUFFER));
		}

		return hash_final($hash);
	}//end sha256Of()

	/**
	 * Close a stream unless something already closed it.
	 *
	 * @param mixed $stream The stream.
	 *
	 * @return void
	 */
	private static function closeIfOpen(mixed $stream): void {
		if (is_resource($stream) === true) {
			fclose($stream);
		}
	}//end closeIfOpen()

	/**
	 * Refuse completion while a part is missing.
	 *
	 * @param UploadSession $session The session.
	 *
	 * @return void
	 *
	 * @throws FileActionRefusal With 409 naming the missing parts.
	 */
	private function assertAllPartsReceived(UploadSession $session): void {
		$missing = $session->missingParts();
		if ($missing !== []) {
			throw new FileActionRefusal(message: 'The upload is not complete; missing parts: ' . implode(', ', $missing), code: 409);
		}
	}//end assertAllPartsReceived()

	/**
	 * Refuse assembled bytes whose size or SHA-256 differs from the declared ones.
	 *
	 * @param UploadSession                    $session   The session with the declared size and SHA-256.
	 * @param array{size: int, sha256: string} $assembled The assembled size and SHA-256.
	 *
	 * @return void
	 *
	 * @throws FileActionRefusal With 409 naming the mismatch.
	 */
	private function assertAssembledAsDeclared(UploadSession $session, array $assembled): void {
		if ($assembled['size'] !== $session->getSize()) {
			throw new FileActionRefusal(
				message: sprintf('Size mismatch: declared %d bytes, assembled %d', $session->getSize(), $assembled['size']),
				code: 409
			);
		}

		if (hash_equals($session->getSha256(), $assembled['sha256']) === false) {
			throw new FileActionRefusal(message: 'Checksum mismatch: the assembled bytes do not have the declared SHA-256', code: 409);
		}
	}//end assertAssembledAsDeclared()

	/**
	 * Scan the assembled bytes, create the file on the object and record the scan.
	 *
	 * REQ-UMS-001: the assembled file is scanned before it is written; a refusal keeps the parts.
	 *
	 * @param UploadSession $session The session with the file name.
	 * @param FileTarget    $target  The object the file is created on.
	 * @param resource      $stream  The assembled bytes, rewound.
	 *
	 * @return File The created file.
	 *
	 * @throws UploadScanUnavailable When no malware check is wired.
	 */
	private function writeScanned(UploadSession $session, FileTarget $target, $stream): File {
		$check = ($this->output->malwareCheck ?? throw new UploadScanUnavailable());
		$verdict = $check->scanPosted(fileName: $session->getName(), content: $stream);
		$file = $this->output->files->addFile(
			target: $target,
			upload: new FileUpload(fileName: $session->getName(), content: $stream, share: false)
		);
		$check->record(fileId: (int)$file->getId(), verdict: $verdict);

		return $file;
	}//end writeScanned()

	/**
	 * Refuse a part outside the plan or whose length differs from its range.
	 *
	 * @param UploadSession $session The session.
	 * @param UploadPart    $part    The part.
	 *
	 * @return void
	 *
	 * @throws FileActionRefusal With 400 naming the fault.
	 */
	private function assertPartFits(UploadSession $session, UploadPart $part): void {
		if ($part->n < 1 || $part->n > $session->partCount()) {
			throw new FileActionRefusal(message: sprintf('Part %d is not in this upload; it has parts 1 to %d', $part->n, $session->partCount()), code: 400);
		}

		$expected = $session->partLength(n: $part->n);
		if (strlen($part->bytes) !== $expected) {
			throw new FileActionRefusal(
				message: sprintf('Part %d must be %d bytes, received %d', $part->n, $expected, strlen($part->bytes)),
				code: 400
			);
		}
	}//end assertPartFits()

	/**
	 * The declared name, size and SHA-256, checked.
	 *
	 * @param array $declared The request body: name, size, sha256.
	 *
	 * @return array{name: string, size: int, sha256: string}
	 *
	 * @throws FileActionRefusal With 400 for a missing name, a size that is not positive or a SHA-256 that is not 64 hex digits.
	 */
	private function declaration(array $declared): array {
		$name   = trim((string) ($declared['name'] ?? ''));
		if ($name === '' || str_contains($name, '/') === true) {
			throw new FileActionRefusal(message: 'A file name without a slash is required', code: 400);
		}

		$size   = self::declaredSize(size: ($declared['size'] ?? null));
		$sha256 = strtolower((string) ($declared['sha256'] ?? ''));
		if (preg_match('/^[0-9a-f]{64}$/D', $sha256) !== 1) {
			throw new FileActionRefusal(message: 'sha256 must be the 64 hex digit SHA-256 of the file', code: 400);
		}

		return ['name' => $name, 'size' => $size, 'sha256' => $sha256];
	}//end declaration()

	/**
	 * The declared size as a positive whole number of bytes; a string of digits counts.
	 *
	 * @param mixed $size The declared size.
	 *
	 * @return int
	 *
	 * @throws FileActionRefusal With 400 when it is not a positive whole number.
	 */
	private static function declaredSize(mixed $size): int {
		if (is_string($size) === true && ctype_digit($size) === true) {
			$size = (int) $size;
		}

		if (is_int($size) === false || $size < 1) {
			throw new FileActionRefusal(message: 'size must be a positive whole number of bytes', code: 400);
		}

		return $size;
	}//end declaredSize()

	/**
	 * A new session for a checked declaration, not yet stored.
	 *
	 * @param UploadCaller                                    $caller      The user opening it and the object the file is for.
	 * @param array{name: string, size: int, sha256: string} $declaration The checked declaration.
	 *
	 * @return UploadSession
	 */
	private function newSession(UploadCaller $caller, array $declaration): UploadSession {
		$session = new UploadSession();
		$session->setUploadId(Uuid::v4()->toRfc4122());
		$session->setUserId($caller->userId);
		$session->setObjectUuid((string) ($caller->object->getUuid() ?? $caller->object->getId()));
		$session->setName($declaration['name']);
		$session->setSize($declaration['size']);
		$session->setSha256($declaration['sha256']);
		$session->setPartSize($this->storage->settings->uploadSettings()['partSizeBytes']);
		$session->setReceived('[]');
		$session->setCreated($this->now());
		$session->setExpiresAt($this->expiry());

		return $session;
	}//end newSession()

	/**
	 * Delete the session's parts and its row.
	 *
	 * @param UploadSession $session The session.
	 *
	 * @return void
	 */
	private function discard(UploadSession $session): void {
		$this->partsFolder(session: $session, create: false)?->delete();
		$this->storage->sessions->delete($session);
	}//end discard()

	/**
	 * The session's parts folder, `uploads/{uploadId}` in the app's data store.
	 *
	 * @param UploadSession $session The session.
	 * @param bool          $create  Create it when absent.
	 *
	 * @return ISimpleFolder|null Null only when absent and not created.
	 *
	 * @psalm-return ($create is true ? ISimpleFolder : ISimpleFolder|null)
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) Found, or found or made.
	 */
	private function partsFolder(UploadSession $session, bool $create): ?ISimpleFolder {
		$path = self::FOLDER . '/' . $session->getUploadId();
		$this->appData ??= $this->storage->appDataFactory->get(AppIdentity::APP_ID);
		try {
			return $this->appData->getFolder($path);
		} catch (NotFoundException) {
			if ($create === false) {
				return null;
			}

			return $this->appData->newFolder($path);
		}
	}//end partsFolder()

	/**
	 * The file name part n is stored under.
	 *
	 * @param int $n The part number.
	 *
	 * @return string
	 */
	private static function partName(int $n): string {
		return sprintf('part-%06d', $n);
	}//end partName()

	/**
	 * Whether the session's expiry has passed.
	 *
	 * @param UploadSession $session The session.
	 *
	 * @return bool
	 */
	private function isExpired(UploadSession $session): bool {
		$expiresAt = $session->getExpiresAt();

		return $expiresAt !== null && $expiresAt < $this->now();
	}//end isExpired()

	/**
	 * Now, from the clock.
	 *
	 * @return DateTime
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) DateTime::createFromImmutable() converts the clock's value; no instance to call it on.
	 */
	private function now(): DateTime {
		return DateTime::createFromImmutable($this->storage->clock->now());
	}//end now()

	/**
	 * When a session touched now expires: now plus `upload.sessionTtl`.
	 *
	 * @return DateTime
	 */
	private function expiry(): DateTime {
		return $this->now()->add(new DateInterval($this->storage->settings->uploadSettings()['sessionTtl']));
	}//end expiry()
}//end class
