<?php

/**
 * The checks an upload passes: before it is held (the property holds files, the file arrived, its size and its type), and when its token is redeemed.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Form
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/form-destination-validator/specs/form-destination/spec.md#requirement-upload-tokens-must-hold-bytes-only-and-expire
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Form;

use OCA\OpenRegister\Exception\FormSubmitRefusedException;
use OCA\OpenRegister\Service\File\FilePropertyRules;
use OCP\IL10N;

/**
 * Accept or refuse one upload for its target property.
 *
 * @spec openspec/changes/form-destination-validator/specs/form-destination/spec.md#requirement-upload-tokens-must-hold-bytes-only-and-expire
 */
final class FormUploadIntake {

	/**
	 * Constructor.
	 *
	 * @param FilePropertyRules $rules The file property's size and type rules.
	 * @param IL10N             $l10n  Translations, for refusals a resident reads.
	 */
	public function __construct(
		private readonly FilePropertyRules $rules,
		private readonly IL10N $l10n,
	) {

	}//end __construct()

	/**
	 * The record of an upload its target property accepts, with the path its bytes are at.
	 *
	 * @param FormUploadTarget                                                               $target The form, property and that property's rules.
	 * @param array{name?: mixed, type?: mixed, tmp_name?: mixed, error?: mixed, size?: mixed} $file   The PHP upload array.
	 *
	 * @return array{path: string, meta: array{formId: string, property: string, name: string, type: string, size: int}} The path and the record.
	 *
	 * @throws FormSubmitRefusedException 422 when the file breaks the property's rules or did not arrive.
	 *
	 * @spec openspec/changes/form-destination-validator/specs/form-destination/spec.md#requirement-upload-tokens-must-hold-bytes-only-and-expire
	 */
	public function accept(FormUploadTarget $target, array $file): array {
		$fileConfig = $this->fileConfigFor(property: $target->property, rule: $target->rule);
		$path = $this->arrivedPath(property: $target->property, file: $file);
		$meta = [
			'formId' => $target->formId,
			'property' => $target->property,
			'name' => basename((string)($file['name'] ?? 'upload')),
			'type' => (string)($file['type'] ?? 'application/octet-stream'),
			'size' => (int)($file['size'] ?? filesize($path)),
		];
		$this->assertSize(meta: $meta, fileConfig: $fileConfig);
		$this->assertType(meta: $meta, fileConfig: $fileConfig);

		return ['path' => $path, 'meta' => $meta];
	}//end accept()

	/**
	 * The refusal for a token that is unknown, expired, claimed or another form's.
	 *
	 * @return FormSubmitRefusedException The 422 refusal.
	 *
	 * @spec openspec/changes/form-destination-validator/specs/form-destination/spec.md#requirement-upload-tokens-must-hold-bytes-only-and-expire
	 */
	public function unknownToken(): FormSubmitRefusedException {
		$message = $this->l10n->t('An uploaded file has expired or is unknown. Please add it again.');

		return (new FormFinding(property: '', code: 'upload-token-unknown', message: $message))->refusal();
	}//end unknownToken()

	/**
	 * The refusal for a token issued for another property than the one redeeming it.
	 *
	 * @param string $property The property redeeming it.
	 *
	 * @return FormSubmitRefusedException The 422 refusal.
	 *
	 * @spec openspec/changes/form-destination-validator/specs/form-destination/spec.md#requirement-upload-tokens-must-hold-bytes-only-and-expire
	 */
	public function tokenForAnotherProperty(string $property): FormSubmitRefusedException {
		$message = $this->l10n->t('An uploaded file was sent for another question. Please add it again.');

		return (new FormFinding(property: $property, code: 'upload-token-unknown', message: $message))->refusal();
	}//end tokenForAnotherProperty()

	/**
	 * The file rules of the property an upload is for.
	 *
	 * @param string               $property The destination property.
	 * @param array<string, mixed> $rule     That property's schema definition.
	 *
	 * @return array<string, mixed> The file rules.
	 *
	 * @throws FormSubmitRefusedException 422 when the property holds no files.
	 */
	private function fileConfigFor(string $property, array $rule): array {
		$fileConfig = $this->rules->fileConfigOf(property: $rule);
		if ($fileConfig === null) {
			$message = $this->l10n->t('"%1$s" does not hold files.', [$property]);
			throw (new FormFinding(property: $property, code: 'property-holds-no-files', message: $message))->refusal();
		}

		return $fileConfig;
	}//end fileConfigFor()

	/**
	 * The path of an upload that arrived.
	 *
	 * @param string                                                                         $property The destination property.
	 * @param array{name?: mixed, type?: mixed, tmp_name?: mixed, error?: mixed, size?: mixed} $file     The PHP upload array.
	 *
	 * @return string The readable temporary path.
	 *
	 * @throws FormSubmitRefusedException 422 when the file did not arrive.
	 */
	private function arrivedPath(string $property, array $file): string {
		$path = (string)($file['tmp_name'] ?? '');
		if ((int)($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || is_readable($path) === false) {
			$message = $this->l10n->t('The file did not arrive. Please try again.');
			throw (new FormFinding(property: $property, code: 'upload-failed', message: $message))->refusal();
		}

		return $path;
	}//end arrivedPath()

	/**
	 * Refuse a file larger than the property's limit, or than the default cap when it declares none.
	 *
	 * @param array{property: string, size: int} $meta       The upload's record.
	 * @param array<string, mixed>               $fileConfig The property's file rules.
	 *
	 * @return void
	 *
	 * @throws FormSubmitRefusedException 422 when the file is too large.
	 */
	private function assertSize(array $meta, array $fileConfig): void {
		$limit = $this->rules->maxSizeBytes(fileConfig: $fileConfig);
		if ($limit <= 0) {
			$limit = FormUploadStore::DEFAULT_MAX_BYTES;
		}

		if ($meta['size'] > $limit) {
			$message = $this->l10n->t(
				'The file is %1$s MB; "%2$s" takes at most %3$s MB.',
				[$this->megabytes(bytes: $meta['size']), $meta['property'], $this->megabytes(bytes: $limit)]
			);
			throw (new FormFinding(property: $meta['property'], code: 'file-too-large', message: $message))->refusal();
		}
	}//end assertSize()

	/**
	 * Refuse a file of a type the property does not take.
	 *
	 * @param array{property: string, type: string} $meta       The upload's record.
	 * @param array<string, mixed>                  $fileConfig The property's file rules.
	 *
	 * @return void
	 *
	 * @throws FormSubmitRefusedException 422 when the type is not allowed.
	 */
	private function assertType(array $meta, array $fileConfig): void {
		$allowed = $this->rules->allowedTypes(fileConfig: $fileConfig);
		if ($allowed !== [] && in_array($meta['type'], $allowed, true) === false) {
			$message = $this->l10n->t('"%1$s" takes these file types: %2$s.', [$meta['property'], implode(', ', $allowed)]);
			throw (new FormFinding(property: $meta['property'], code: 'file-type-not-allowed', message: $message))->refusal();
		}
	}//end assertType()


	/**
	 * Bytes as megabytes with one decimal, for a message.
	 *
	 * @param int $bytes The size.
	 *
	 * @return string The size in MB.
	 */
	private function megabytes(int $bytes): string {
		return number_format($bytes / 1048576, 1);
	}//end megabytes()
}//end class
