<?php

/**
 * Reads migration pack definitions, uploads and preview input from a request.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\MigrationPack
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/migration-mapping-packs/spec.md#requirement-create-and-update-must-accept-a-definition-envelope-and-keep-the-route-id
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\MigrationPack;

use DateTimeImmutable;
use OCA\OpenRegister\Exception\InvalidPackDefinitionException;
use OCA\OpenRegister\Exception\MigrationPackRequestException;
use OCP\IL10N;
use OCP\IRequest;

/**
 * Turns a MigrationPacksController request into the input its service call needs.
 *
 * Every refusal here happens before a pack is read or written, and is thrown
 * as an exception the controller answers in the shared error shape.
 *
 * @spec openspec/specs/migration-mapping-packs/spec.md#requirement-create-and-update-must-accept-a-definition-envelope-and-keep-the-route-id
 */
class MigrationPackRequestReader implements MigrationPackRequestReaderInterface {
	/**
	 * Constructor.
	 *
	 * @param PackDefinitionValidator $validator Reports what is wrong with a raw body that lost its id.
	 * @param IL10N                   $l10n      Translates the refusals the caller is shown.
	 *
	 * @spec openspec/specs/migration-mapping-packs/spec.md#requirement-create-and-update-must-accept-a-definition-envelope-and-keep-the-route-id
	 */
	public function __construct(
		private readonly PackDefinitionValidator $validator,
		private readonly IL10N $l10n,
	) {
	}//end __construct()

	/**
	 * The pack row id from the route, falling back to the dispatched argument.
	 *
	 * The dispatched `$id` is read from the merged parameters, where a body
	 * `id` wins; a pack slug there is cast to 0. The route value does not
	 * have that problem.
	 *
	 * @param IRequest $request      The request.
	 * @param int      $dispatchedId The id the dispatcher passed to the controller.
	 *
	 * @return int
	 *
	 * @spec openspec/specs/migration-mapping-packs/spec.md#requirement-create-and-update-must-accept-a-definition-envelope-and-keep-the-route-id
	 */
	#[\Override]
	public function routeId(IRequest $request, int $dispatchedId): int {
		$routeId = (string)($this->routeParams(request: $request)['id'] ?? '');
		if (ctype_digit($routeId) === true) {
			return (int)$routeId;
		}

		return $dispatchedId;
	}//end routeId()

	/**
	 * Read the pack definition from a create or update request body.
	 *
	 * Accepts the envelope `{"definition": {...}}`, taken as is, or the pack
	 * document as the whole body (the raw form). A body with a top-level
	 * `definition` object is always read as the envelope. In the raw form,
	 * every `_`-prefixed key is dropped, because Nextcloud merges router keys
	 * such as `_route` into the same parameters; a pack that needs such keys
	 * must use the envelope.
	 *
	 * Nextcloud also merges the route `id` into those parameters, so in the
	 * raw form a body `id` equal to the row id in the URL cannot be told apart
	 * from no body `id` at all. That request is refused, with every validation
	 * error of the pack without an id plus a pointer to the envelope, rather
	 * than guessed at.
	 *
	 * @param IRequest $request The request.
	 *
	 * @return array<string, mixed>
	 *
	 * @throws InvalidPackDefinitionException When the raw form's id is the route id.
	 *
	 * @spec openspec/specs/migration-mapping-packs/spec.md#requirement-create-and-update-must-accept-a-definition-envelope-and-keep-the-route-id
	 */
	#[\Override]
	public function definition(IRequest $request): array {
		$params = $request->getParams();
		if (is_array($params['definition'] ?? null) === true) {
			return $params['definition'];
		}

		$definition = $this->bodyDefinition(params: $params);

		$routeParams = $this->routeParams(request: $request);
		if (array_key_exists('id', $routeParams) === false
			|| array_key_exists('id', $definition) === false
			|| (string)$definition['id'] !== (string)$routeParams['id']
		) {
			return $definition;
		}

		$this->refuseRowIdInBody(definition: $definition);
	}//end definition()

	/**
	 * The pack sent as the body itself: every parameter that is not framework-internal.
	 *
	 * @param array<string, mixed> $params The request parameters.
	 *
	 * @return array<string, mixed> The definition.
	 */
	private function bodyDefinition(array $params): array {
		return array_filter(
			$params,
			static fn ($key): bool => str_starts_with((string)$key, '_') === false,
			ARRAY_FILTER_USE_KEY
		);
	}//end bodyDefinition()

	/**
	 * Refuse a body whose `id` equals the row id in the URL, with the rest of its errors.
	 *
	 * @param array<string, mixed> $definition The body definition, carrying that id.
	 *
	 * @return never
	 *
	 * @throws InvalidPackDefinitionException Always.
	 */
	private function refuseRowIdInBody(array $definition): never {
		unset($definition['id']);
		$errors   = $this->validator->validate(definition: $definition);
		$errors[] = $this->l10n->t('An "id" in the request body that equals the row id in the URL cannot be told apart from it.')
			. ' '
			. $this->l10n->t('Send the pack as {"definition": {...}} to keep that id.');

		throw new InvalidPackDefinitionException(errors: $errors);
	}//end refuseRowIdInBody()

	/**
	 * The `updatedAt` an update was based on, from the envelope's `expectedUpdatedAt`.
	 *
	 * An update that names it is refused when the pack was saved since; one
	 * that does not overwrites whatever is stored. Only the envelope carries
	 * it: in the raw form every body key belongs to the pack document.
	 *
	 * @param IRequest $request The request.
	 *
	 * @return DateTimeImmutable|null Null when the request names no version.
	 *
	 * @throws MigrationPackRequestException When it is not a date-time as the API answers `updatedAt`.
	 *
	 * @spec openspec/specs/migration-mapping-packs/spec.md#requirement-create-and-update-must-accept-a-definition-envelope-and-keep-the-route-id
	 */
	#[\Override]
	public function expectedUpdatedAt(IRequest $request): ?DateTimeImmutable {
		$params = $request->getParams();
		if (self::namesVersion(params: $params) === false) {
			return null;
		}

		return $this->parsedVersion(expected: $params['expectedUpdatedAt']);
	}//end expectedUpdatedAt()

	/**
	 * Whether an update request names the version it was based on: an envelope with a non-null `expectedUpdatedAt`.
	 *
	 * @param array<mixed> $params The request parameters.
	 *
	 * @return bool
	 */
	private static function namesVersion(array $params): bool {
		return is_array($params['definition'] ?? null) === true
			&& array_key_exists('expectedUpdatedAt', $params) === true
			&& $params['expectedUpdatedAt'] !== null;
	}//end namesVersion()

	/**
	 * The named version as a date-time, in the format the API answers `updatedAt`.
	 *
	 * @param mixed $expected The `expectedUpdatedAt` as sent.
	 *
	 * @return DateTimeImmutable
	 *
	 * @throws MigrationPackRequestException When it is not such a date-time.
	 */
	private function parsedVersion(mixed $expected): DateTimeImmutable {
		$parsed = false;
		if (is_string($expected) === true) {
			$parsed = DateTimeImmutable::createFromFormat(DATE_ATOM, $expected);
		}

		if ($parsed === false) {
			throw new MigrationPackRequestException(
				errorCode: 'invalid-request',
				userMessage: $this->l10n->t('The expected update time must be the updatedAt of the pack as it was read')
			);
		}

		return $parsed;
	}//end parsedVersion()

	/**
	 * Read the pack document from the uploaded `file` of an import request.
	 *
	 * @param IRequest $request The request.
	 *
	 * @return array<string, mixed>
	 *
	 * @throws MigrationPackRequestException When no file was uploaded, or it is not a JSON object.
	 *
	 * @spec openspec/specs/migration-mapping-packs/spec.md#migration-packs-must-be-manageable-via-admin-gated-rest-crud-with-json-file-importexport
	 */
	#[\Override]
	public function uploadedDefinition(IRequest $request): array {
		$decoded = $this->decodedUpload(path: $this->uploadedPath(request: $request));
		if ($decoded === null) {
			throw new MigrationPackRequestException(
				errorCode: 'invalid-request',
				userMessage: $this->l10n->t('Uploaded file is not a valid JSON object')
			);
		}

		return $decoded;
	}//end uploadedDefinition()

	/**
	 * The temporary path of the uploaded `file` of an import request.
	 *
	 * @param IRequest $request The request.
	 *
	 * @return string
	 *
	 * @throws MigrationPackRequestException When no file was uploaded.
	 */
	private function uploadedPath(IRequest $request): string {
		$uploadedFile = $request->getUploadedFile('file');
		if (is_array($uploadedFile) === false || empty($uploadedFile['tmp_name']) === true) {
			throw new MigrationPackRequestException(
				errorCode: 'invalid-request',
				userMessage: $this->l10n->t('No file uploaded')
			);
		}

		return $uploadedFile['tmp_name'];
	}//end uploadedPath()

	/**
	 * The JSON object an uploaded file holds.
	 *
	 * @param string $path The uploaded file's temporary path.
	 *
	 * @return array<string, mixed>|null Null when the file cannot be read or is not a JSON object.
	 */
	private function decodedUpload(string $path): ?array {
		$raw     = file_get_contents($path);
		$decoded = ($raw === false) ? null : json_decode($raw, true);

		return is_array($decoded) ? $decoded : null;
	}//end decodedUpload()

	/**
	 * Read the definition and sample rows of a preview request.
	 *
	 * Bounded twice: at most MAX_PREVIEW_ROWS rows, and at most
	 * MAX_PREVIEW_BYTES for the definition and rows together.
	 *
	 * @param IRequest $request The request.
	 *
	 * @return array{definition: array<string, mixed>, rows: list<array<string, mixed>>}
	 *
	 * @throws MigrationPackRequestException When the body is malformed, or has too many or too large rows.
	 *
	 * @spec openspec/specs/migration-mapping-packs/spec.md#requirement-a-pack-must-be-testable-against-sample-rows-without-saving-it
	 */
	#[\Override]
	public function previewInput(IRequest $request): array {
		$definition = $request->getParam('definition');
		if (is_array($definition) === false) {
			throw $this->invalidRequest(userMessage: $this->l10n->t('The request must contain a pack definition object'));
		}

		$rows = $this->sampleRows(rows: $request->getParam('rows', []));

		$size = strlen((string)json_encode([$definition, $rows], JSON_PARTIAL_OUTPUT_ON_ERROR));
		if ($size > self::MAX_PREVIEW_BYTES) {
			throw $this->invalidRequest(userMessage: $this->l10n->t('The preview request is too large'));
		}

		return ['definition' => $definition, 'rows' => $rows];
	}//end previewInput()

	/**
	 * The refusal of a malformed preview request.
	 *
	 * @param string $userMessage The translated message for the caller.
	 *
	 * @return MigrationPackRequestException
	 */
	private function invalidRequest(string $userMessage): MigrationPackRequestException {
		return new MigrationPackRequestException(errorCode: 'invalid-request', userMessage: $userMessage);
	}//end invalidRequest()

	/**
	 * Check that the sample rows are a list of at most MAX_PREVIEW_ROWS objects.
	 *
	 * @param mixed $rows The `rows` parameter as sent.
	 *
	 * @return list<array<string, mixed>>
	 *
	 * @throws MigrationPackRequestException When the rows are not a list of objects, or too many.
	 *
	 * @spec openspec/specs/migration-mapping-packs/spec.md#requirement-a-pack-must-be-testable-against-sample-rows-without-saving-it
	 */
	private function sampleRows(mixed $rows): array {
		if (is_array($rows) === false || array_is_list($rows) === false) {
			throw $this->rowsAreNotAList();
		}

		if (count($rows) > self::MAX_PREVIEW_ROWS) {
			throw new MigrationPackRequestException(
				errorCode: 'too-many-rows',
				userMessage: $this->l10n->t('A preview takes at most %s sample rows', [self::MAX_PREVIEW_ROWS])
			);
		}

		if (self::allRowsAreObjects(rows: $rows) === false) {
			throw $this->rowsAreNotAList();
		}

		return $rows;
	}//end sampleRows()

	/**
	 * Whether every sample row is an object (an array).
	 *
	 * @param array<mixed> $rows The sample rows.
	 *
	 * @return bool
	 */
	private static function allRowsAreObjects(array $rows): bool {
		return array_filter($rows, static fn (mixed $row): bool => is_array($row) === false) === [];
	}//end allRowsAreObjects()

	/**
	 * The refusal for sample rows that are not a list of objects.
	 *
	 * @return MigrationPackRequestException
	 *
	 * @spec openspec/specs/migration-mapping-packs/spec.md#requirement-a-pack-must-be-testable-against-sample-rows-without-saving-it
	 */
	private function rowsAreNotAList(): MigrationPackRequestException {
		return new MigrationPackRequestException(
			errorCode: 'invalid-request',
			userMessage: $this->l10n->t('Sample rows must be a list of objects')
		);
	}//end rowsAreNotAList()

	/**
	 * The parameters the router extracted from the URL, without the body.
	 *
	 * IRequest declares `urlParams` with `@property-read`; the isset() lets a
	 * request double that does not carry it fall back to no route values.
	 *
	 * @param IRequest $request The request.
	 *
	 * @return array<string, string>
	 *
	 * @psalm-suppress NoInterfaceProperties `urlParams` is a documented read-only property of IRequest.
	 *
	 * @spec openspec/specs/migration-mapping-packs/spec.md#requirement-create-and-update-must-accept-a-definition-envelope-and-keep-the-route-id
	 */
	private function routeParams(IRequest $request): array {
		if (isset($request->urlParams) === false) {
			return [];
		}

		return $request->urlParams;
	}//end routeParams()
}//end class
