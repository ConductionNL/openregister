<?php

/**
 * UrlFileFetcher
 *
 * Fetches a file's bytes from a URL behind the anti-SSRF guard, with the size
 * ceiling enforced while reading (REQ-FCU-001, REQ-FCU-002).
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Service
 * @package   OCA\OpenRegister
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/openregister
 *
 * @spec openspec/specs/file-actions/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\File;

use InvalidArgumentException;
use OCA\OpenRegister\Kernel\Contracts\UrlFileFetchInterface;
use OCA\OpenRegister\Service\Security\SafeFetchUrl;

/**
 * The shared fetch: the address checked first, one request, at most the
 * ceiling read, and every failure reported with its reason.
 *
 * @spec openspec/specs/file-actions/spec.md
 */
class UrlFileFetcher implements UrlFileFetchInterface {

	/**
	 * The bytes read per chunk.
	 *
	 * @var int
	 */
	private const CHUNK = 8192;

	/**
	 * Constructor.
	 *
	 * @param UrlStreamOpener $opener Opens the URL.
	 */
	public function __construct(
		private readonly UrlStreamOpener $opener,
	) {
	}//end __construct()

	/**
	 * Fetch the bytes at a URL, refusing any answer outside 2xx and an empty body.
	 *
	 * This is the default, used when creating a file from a URL.
	 *
	 * @param string $url      The URL.
	 * @param int    $maxBytes The size ceiling; reading stops past it.
	 *
	 * @return string The body.
	 *
	 * @throws UrlFetchRefused With the reason when no bytes can be returned.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	#[\Override]
	public function fetch(string $url, int $maxBytes): string {
		$body = $this->readAnswer(ask: ['url' => $url, 'maxBytes' => $maxBytes], refusesStatus: self::isOutsideSuccess(...));
		if ($body === '') {
			throw new UrlFetchRefused(reason: UrlFetchRefused::EMPTY, message: 'The URL answered with an empty body.');
		}

		return $body;
	}//end fetch()

	/**
	 * Fetch the bytes at a URL, reading any answer below 400 and an empty body as it is.
	 *
	 * This keeps the object-save file property's long-standing contract: an answer
	 * without a status line is read too.
	 *
	 * @param string $url      The URL.
	 * @param int    $maxBytes The size ceiling; reading stops past it.
	 *
	 * @return string The body, possibly empty.
	 *
	 * @throws UrlFetchRefused With the reason when no bytes can be returned.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	#[\Override]
	public function fetchLenient(string $url, int $maxBytes): string {
		return $this->readAnswer(ask: ['url' => $url, 'maxBytes' => $maxBytes], refusesStatus: self::isErrorStatus(...));
	}//end fetchLenient()

	/**
	 * Check the address, make one request and read at most the ceiling.
	 *
	 * @param array{url: string, maxBytes: int} $ask           The URL, and the size ceiling past which reading stops.
	 * @param callable(?int): bool              $refusesStatus Whether an answer's status refuses the fetch.
	 *
	 * @return string The body.
	 *
	 * @throws UrlFetchRefused With the reason when no bytes can be returned.
	 */
	private function readAnswer(array $ask, callable $refusesStatus): string {
		self::assertSafeAddress(url: $ask['url']);

		$opened = $this->opener->open(url: $ask['url']);
		if ($opened['stream'] === null) {
			throw new UrlFetchRefused(reason: UrlFetchRefused::TIMEOUT, message: 'The URL could not be reached in time.');
		}

		try {
			self::assertAcceptedStatus(status: $opened['status'], refusesStatus: $refusesStatus);

			return self::read(stream: $opened['stream'], maxBytes: $ask['maxBytes']);
		} finally {
			fclose($opened['stream']);
		}
	}//end readAnswer()

	/**
	 * Refuse an answer whose status the caller's rule refuses.
	 *
	 * @param int|null             $status        The HTTP status, null without a status line.
	 * @param callable(?int): bool $refusesStatus Whether an answer's status refuses the fetch.
	 *
	 * @return void
	 *
	 * @throws UrlFetchRefused With STATUS when the status is refused.
	 */
	private static function assertAcceptedStatus(?int $status, callable $refusesStatus): void {
		if ($refusesStatus($status) === true) {
			throw new UrlFetchRefused(reason: UrlFetchRefused::STATUS, message: sprintf('The URL answered with status %s.', ($status ?? 'unknown')));
		}
	}//end assertAcceptedStatus()

	/**
	 * Refuse an address the shared fetch guard refuses.
	 *
	 * @param string $url The URL.
	 *
	 * @return void
	 *
	 * @throws UrlFetchRefused With REFUSED_ADDRESS and the guard's reason.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) SafeFetchUrl::assert is the app's one shared outbound URL guard.
	 */
	private static function assertSafeAddress(string $url): void {
		try {
			SafeFetchUrl::assert(url: $url);
		} catch (InvalidArgumentException $refusal) {
			throw new UrlFetchRefused(reason: UrlFetchRefused::REFUSED_ADDRESS, message: $refusal->getMessage());
		}
	}//end assertSafeAddress()

	/**
	 * Whether a status line says the request failed (400 and up); no status line is no failure.
	 *
	 * @param int|null $status The HTTP status, null without a status line.
	 *
	 * @return bool
	 */
	private static function isErrorStatus(?int $status): bool {
		return $status !== null && $status >= 400;
	}//end isErrorStatus()

	/**
	 * Whether an answer is anything but a 2xx, a missing status line included.
	 *
	 * @param int|null $status The HTTP status, null without a status line.
	 *
	 * @return bool
	 */
	private static function isOutsideSuccess(?int $status): bool {
		return $status === null || $status < 200 || $status > 299;
	}//end isOutsideSuccess()

	/**
	 * Read a stream, stopping as soon as it passes the ceiling.
	 *
	 * @param resource $stream   The body stream.
	 * @param int      $maxBytes The ceiling.
	 *
	 * @return string
	 *
	 * @throws UrlFetchRefused When the body passes the ceiling or the read times out.
	 */
	private static function read($stream, int $maxBytes): string {
		$body = '';
		while (feof($stream) === false) {
			$chunk = fread($stream, self::CHUNK);
			if ($chunk === false) {
				break;
			}

			$body .= $chunk;
			self::assertWithinCeiling(body: $body, maxBytes: $maxBytes);
			self::assertNotTimedOut(stream: $stream);
		}

		return $body;
	}//end read()

	/**
	 * Refuse a body that has passed the ceiling.
	 *
	 * @param string $body     The bytes read so far.
	 * @param int    $maxBytes The ceiling.
	 *
	 * @return void
	 *
	 * @throws UrlFetchRefused With TOO_LARGE when the body passes the ceiling.
	 */
	private static function assertWithinCeiling(string $body, int $maxBytes): void {
		if (strlen($body) > $maxBytes) {
			throw new UrlFetchRefused(reason: UrlFetchRefused::TOO_LARGE, message: sprintf('The file is larger than %d bytes.', $maxBytes));
		}
	}//end assertWithinCeiling()

	/**
	 * Refuse a stream whose read timed out.
	 *
	 * @param resource $stream The body stream.
	 *
	 * @return void
	 *
	 * @throws UrlFetchRefused With TIMEOUT when the read timed out.
	 */
	private static function assertNotTimedOut($stream): void {
		if (stream_get_meta_data($stream)['timed_out'] === true) {
			throw new UrlFetchRefused(reason: UrlFetchRefused::TIMEOUT, message: 'The URL stopped answering in time.');
		}
	}//end assertNotTimedOut()
}//end class
