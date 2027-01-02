<?php

/**
 * The anonymiq ExApp as a region detector.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\File
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/image-anonymisation/spec.md#requirement-region-detectors-plug-into-the-seam-and-an-absent-one-is-never-read-as-run-req-ais-002
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\File;

use InvalidArgumentException;
use OCA\OpenRegister\Kernel\Contracts\Core\FileSettingsReaderInterface;
use OCP\App\IAppManager;
use OCP\Http\Client\IClientService;
use OCP\Http\Client\IResponse;
use RuntimeException;
use Throwable;

/**
 * Calls anonymiq's `POST /api/v1/image/regions` with `{image: <base64>, page}`.
 *
 * The answer must be `{regions: [{page, box: {x, y, w, h}, entityType,
 * confidence}], detector: {name, version, classes?}}`; anything else is
 * refused, so a malformed answer is recorded as a failed run and never as "no
 * regions". anonymiq runs as an AppAPI ExApp or as its own container: when
 * the operator chose the external OpenAnonymiser endpoint in the file
 * settings (`openAnonymiserSource: external`), or the ExApp is not enabled and
 * an endpoint is set, the same route is called on that endpoint with the
 * configured HTTP Basic credentials, as the text path does.
 * `detector.classes` (the classes anonymiq offered for this call,
 * e.g. only SIGNATURE while FACE has no model past its recall floor) is passed
 * on, so a run is never read as having checked a class it did not.
 *
 * @spec openspec/specs/image-anonymisation/spec.md#requirement-region-detectors-plug-into-the-seam-and-an-absent-one-is-never-read-as-run-req-ais-002
 */
class AnonymiqRegionDetector implements IImageRegionDetector {

	/**
	 * The ExApp id.
	 */
	public const APP_ID = 'anonymiq';

	/**
	 * The ExApp route.
	 */
	public const ROUTE = '/api/v1/image/regions';

	/**
	 * Seconds one external call may take (anonymiq's own per-page timeout is 30).
	 */
	public const EXTERNAL_TIMEOUT = 60;

	/**
	 * Constructor.
	 *
	 * @param IAppManager              $apps         Whether AppAPI and anonymiq are enabled.
	 * @param ExAppJsonRequester       $requester    The signed request.
	 * @param FileSettingsReaderInterface|null $fileSettings The OpenAnonymiser source, endpoint and credentials.
	 * @param IClientService|null      $http         The client for the external endpoint.
	 *
	 * @spec openspec/specs/image-anonymisation/spec.md#requirement-region-detectors-plug-into-the-seam-and-an-absent-one-is-never-read-as-run-req-ais-002
	 */
	public function __construct(
		private readonly IAppManager $apps,
		private readonly ExAppJsonRequester $requester,
		private readonly ?FileSettingsReaderInterface $fileSettings=null,
		private readonly ?IClientService $http=null,
	) {
	}//end __construct()

	/**
	 * The detector's name.
	 *
	 * @return string `anonymiq`.
	 *
	 * @spec openspec/specs/image-anonymisation/spec.md#requirement-region-detectors-plug-into-the-seam-and-an-absent-one-is-never-read-as-run-req-ais-002
	 */
	#[\Override]
	public function name(): string {
		return self::APP_ID;
	}//end name()

	/**
	 * Whether anonymiq can be called: the ExApp is enabled, or an external endpoint is configured.
	 *
	 * @return bool True when it can be called.
	 *
	 * @spec openspec/specs/image-anonymisation/spec.md#requirement-region-detectors-plug-into-the-seam-and-an-absent-one-is-never-read-as-run-req-ais-002
	 */
	#[\Override]
	public function isInstalled(): bool {
		return $this->externalEndpoint() !== null || $this->exAppEnabled() === true;
	}//end isInstalled()

	/**
	 * Whether AppAPI and the anonymiq ExApp are both enabled.
	 *
	 * @return bool True when the ExApp can be called.
	 */
	private function exAppEnabled(): bool {
		return $this->apps->isEnabledForUser('app_api') === true && $this->apps->isEnabledForUser(self::APP_ID) === true;
	}//end exAppEnabled()

	/**
	 * The external endpoint to call, or null when the ExApp is to be used.
	 *
	 * External when the operator chose it, or when the ExApp is not enabled and an endpoint is set.
	 *
	 * @return array{url: string, headers: array<string, string>}|null The URL and headers, or null.
	 */
	private function externalEndpoint(): ?array {
		$settings = $this->externalSettings();
		if ($settings === null) {
			return null;
		}

		$endpoint = rtrim(trim((string)($settings['openAnonymiserApiEndpoint'] ?? '')), '/');
		if ($endpoint === '' || $this->prefersExApp(settings: $settings) === true) {
			return null;
		}

		return ['url' => $endpoint.self::ROUTE, 'headers' => $this->externalHeaders(settings: $settings)];
	}//end externalEndpoint()

	/**
	 * The file settings, or null when there is no reader or client or they cannot be read.
	 *
	 * @return array<string, mixed>|null The settings.
	 */
	private function externalSettings(): ?array {
		if ($this->fileSettings === null || $this->http === null) {
			return null;
		}

		try {
			return $this->fileSettings->getFileSettingsOnly();
		} catch (Throwable $e) {
			return null;
		}
	}//end externalSettings()

	/**
	 * Whether the ExApp wins over a set endpoint: the operator did not choose external and the ExApp is enabled.
	 *
	 * @param array<string, mixed> $settings The file settings.
	 *
	 * @return bool True when the ExApp is to be used.
	 */
	private function prefersExApp(array $settings): bool {
		$chosen = (($settings['openAnonymiserSource'] ?? 'internal') === 'external');
		return $chosen === false && $this->exAppEnabled() === true;
	}//end prefersExApp()

	/**
	 * The JSON headers for the external endpoint, with HTTP Basic credentials when a username is set.
	 *
	 * @param array<string, mixed> $settings The file settings.
	 *
	 * @return array<string, string> The headers.
	 */
	private function externalHeaders(array $settings): array {
		$headers  = ['Content-Type' => 'application/json', 'Accept' => 'application/json'];
		$username = trim((string)($settings['openAnonymiserUsername'] ?? ''));
		if ($username !== '' && $this->fileSettings !== null) {
			$headers['Authorization'] = 'Basic '.base64_encode($username.':'.$this->fileSettings->getOpenAnonymiserPassword());
		}

		return $headers;
	}//end externalHeaders()

	/**
	 * Call the route on the external endpoint and decode its JSON object.
	 *
	 * @param array{url: string, headers: array<string, string>} $external The endpoint.
	 * @param array<string, mixed>                               $params   The request body.
	 *
	 * @return array<string, mixed> The answer.
	 *
	 * @throws RuntimeException When the call fails, answers non-2xx or no JSON object.
	 */
	private function requestExternal(array $external, array $params): array {
		$response = $this->postExternal(external: $external, params: $params);
		$status   = $response->getStatusCode();
		if ($status < 200 || $status > 299) {
			throw new RuntimeException('anonymiq answered HTTP '.$status.'.');
		}

		$data = json_decode((string)$response->getBody(), true);
		if (is_array($data) === false || array_is_list($data) === true) {
			throw new RuntimeException('anonymiq answered no JSON object.');
		}

		return $data;
	}//end requestExternal()

	/**
	 * Post the request body to the external endpoint.
	 *
	 * @param array{url: string, headers: array<string, string>} $external The endpoint.
	 * @param array<string, mixed>                               $params   The request body.
	 *
	 * @return IResponse The response, whatever its status.
	 *
	 * @throws RuntimeException When the call fails or gives no response.
	 */
	private function postExternal(array $external, array $params): IResponse {
		try {
			$response = $this->http?->newClient()->post(
				$external['url'],
				self::externalRequestOptions(external: $external, params: $params)
			);
		} catch (Throwable $e) {
			throw new RuntimeException('anonymiq could not be reached: '.$e->getMessage(), 0, $e);
		}

		if ($response === null) {
			throw new RuntimeException('anonymiq gave no response.');
		}

		return $response;
	}//end postExternal()

	/**
	 * The request options for a call to the external endpoint: its headers, the parameters as JSON, the timeout.
	 *
	 * @param array{url: string, headers: array<string, string>} $external The endpoint.
	 * @param array<string, mixed>                               $params   The request body.
	 *
	 * @return array<string, mixed> The options.
	 *
	 * @throws \JsonException When the parameters cannot be written as JSON.
	 */
	private static function externalRequestOptions(array $external, array $params): array {
		return [
			'headers'     => $external['headers'],
			'body'        => json_encode($params, JSON_THROW_ON_ERROR),
			'timeout'     => self::EXTERNAL_TIMEOUT,
			'http_errors' => false,
		];
	}//end externalRequestOptions()

	/**
	 * Anonymiq's answer for one image: from the configured external endpoint when there is one, else from the app.
	 *
	 * @param array<string, mixed> $params The request parameters.
	 *
	 * @return array<string, mixed> The answer.
	 */
	private function answerFor(array $params): array {
		$external = $this->externalEndpoint();
		if ($external !== null) {
			return $this->requestExternal(external: $external, params: $params);
		}

		return $this->requester->request(appId: self::APP_ID, route: self::ROUTE, params: $params);
	}//end answerFor()

	/**
	 * Ask anonymiq for the regions of one image.
	 *
	 * @param string   $imageBytes The image.
	 * @param int|null $page       Its page, null for a standalone image.
	 *
	 * @return array{regions: list<array<string, mixed>>, detector: array{name: string, version: string, classes?: list<string>}} Regions, finder.
	 *
	 * @throws RuntimeException When the call fails or the answer is malformed.
	 *
	 * @spec openspec/specs/image-anonymisation/spec.md#requirement-region-detectors-plug-into-the-seam-and-an-absent-one-is-never-read-as-run-req-ais-002
	 */
	#[\Override]
	public function detect(string $imageBytes, ?int $page): array {
		$params   = ['image' => base64_encode($imageBytes), 'page' => $page];
		$answer   = $this->answerFor(params: $params);
		$detector = $this->detectorOf(answer: $answer);
		$regions  = $this->regionsOf(answer: $answer, source: $detector['name'].' '.$detector['version']);

		return ['regions' => $regions, 'detector' => $this->aboutOf(detector: $detector)];
	}//end detect()

	/**
	 * The detector block of an answer, refused without a name and a version.
	 *
	 * @param array<string, mixed> $answer The anonymiq answer.
	 *
	 * @return array<string, mixed> The detector block.
	 *
	 * @throws RuntimeException When name or version is missing.
	 */
	private function detectorOf(array $answer): array {
		$detector = ($answer['detector'] ?? null);
		if (is_array($detector) === false
			|| is_string($detector['name'] ?? null) === false
			|| is_string($detector['version'] ?? null) === false
		) {
			throw new RuntimeException('anonymiq answered without detector.name and detector.version.');
		}

		return $detector;
	}//end detectorOf()

	/**
	 * The regions of an answer, each checked and stamped with its source.
	 *
	 * @param array<string, mixed> $answer The anonymiq answer.
	 * @param string               $source Detector name and version.
	 *
	 * @return list<array<string, mixed>> The regions.
	 *
	 * @throws RuntimeException When the list or one region is malformed.
	 */
	private function regionsOf(array $answer, string $source): array {
		$regions = ($answer['regions'] ?? null);
		if (is_array($regions) === false || array_is_list($regions) === false) {
			throw new RuntimeException('anonymiq answered without a regions list.');
		}

		$out = [];
		foreach ($regions as $index => $region) {
			try {
				$out[] = ImageRegion::fromDetector(region: $region, source: $source)->toArray();
			} catch (InvalidArgumentException $e) {
				throw new RuntimeException(sprintf('anonymiq region %d is malformed: %s', $index, $e->getMessage()), 0, $e);
			}
		}

		return $out;
	}//end regionsOf()

	/**
	 * What the result says about the detector: name, version and its classes when given.
	 *
	 * @param array<string, mixed> $detector The checked detector block.
	 *
	 * @return array{name: string, version: string, classes?: list<string>} The detector.
	 *
	 * @throws RuntimeException When classes is not a list of class names.
	 */
	private function aboutOf(array $detector): array {
		$about = ['name' => $detector['name'], 'version' => $detector['version']];
		if (array_key_exists('classes', $detector) === false) {
			return $about;
		}

		$classes = $detector['classes'];
		if (is_array($classes) === false || array_is_list($classes) === false
			|| count(array_filter($classes, static fn ($class): bool => is_string($class) === false)) > 0
		) {
			throw new RuntimeException('anonymiq answered detector.classes that is not a list of class names.');
		}

		$about['classes'] = $classes;
		return $about;
	}//end aboutOf()
}//end class
