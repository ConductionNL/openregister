<?php

/**
 * Upload tokens: file bytes held for a submit that has not happened yet.
 *
 * ADR-117 decision 5: a token is not an intake. It holds bytes, never
 * answers, belongs to one form and one property, and expires after 24
 * hours. A submit claims it; an unclaimed one is purged and counted. The
 * bytes land on the destination object only when the submit succeeds.
 *
 * Each token is two app-data files: `<token>.bin` (the bytes) and
 * `<token>.json` (form, property, name, type, size, expiry).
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
use OCP\Files\IAppData;
use OCP\IL10N;
use OCP\ITempManager;

/**
 * Issue, materialise, claim and purge upload tokens.
 *
 * @spec openspec/changes/form-destination-validator/specs/form-destination/spec.md#requirement-upload-tokens-must-hold-bytes-only-and-expire
 */
class FormUploadStore implements FormUploadStoreInterface {
	/**
	 * The app's data store.
	 *
	 * @var IAppData
	 */
	private readonly IAppData $appData;

	/**
	 * The app's data store and the clock.
	 *
	 * @var FormFileStorage
	 */
	private readonly FormFileStorage $storage;

	/**
	 * The checks an upload and a redeemed token pass.
	 *
	 * @var FormUploadIntake
	 */
	private readonly FormUploadIntake $intake;


	use AppDataFolder;

	/**
	 * The app-data folder.
	 *
	 * @var string
	 */
	public const FOLDER = 'form-uploads';

	/**
	 * How long an unclaimed token lives, in seconds.
	 *
	 * @var int
	 */
	public const TTL = 86400;

	/**
	 * The size cap, in bytes, of a file property that declares none (20 MiB).
	 *
	 * The upload endpoint is a public page, so "no `maxSize`" must not mean
	 * "no limit": it would store whatever PHP lets through for anyone. A
	 * property that declares a limit, larger or smaller, keeps it.
	 *
	 * @var int
	 */
	public const DEFAULT_MAX_BYTES = 20971520;

	/**
	 * Constructor.
	 *
	 * @param FormFileStorage   $storage The app's data store and the clock.
	 * @param ITempManager      $temp    Temporary files the save path reads a claimed upload from.
	 * @param FilePropertyRules $rules   The file property's size and type rules.
	 * @param IL10N             $l10n    Translations, for refusals a resident reads.
	 */
	public function __construct(
		FormFileStorage $storage,
		private readonly ITempManager $temp,
		FilePropertyRules $rules,
		IL10N $l10n,
	) {
		$this->appData = $storage->appData;
		$this->storage = $storage;
		$this->intake  = new FormUploadIntake(rules: $rules, l10n: $l10n);

	}//end __construct()

	/**
	 * Hold one uploaded file and return its token.
	 *
	 * @param string                                                             $formId   The form the token belongs to.
	 * @param string                                                             $property The destination property the file is for.
	 * @param array<string, mixed>                                               $rule     That property's schema definition.
	 * @param array{name?: mixed, type?: mixed, tmp_name?: mixed, error?: mixed, size?: mixed} $file The PHP upload array.
	 *
	 * @return array{token: string, expiresAt: int} The token and its expiry (unix seconds).
	 *
	 * @throws FormSubmitRefusedException 422 when the file breaks the property's rules or did not arrive.
	 *
	 * @spec openspec/changes/form-destination-validator/specs/form-destination/spec.md#requirement-upload-tokens-must-hold-bytes-only-and-expire
	 */
	public function issue(string $formId, string $property, array $rule, array $file): array {
		return $this->issueFor(target: new FormUploadTarget(formId: $formId, property: $property, rule: $rule), file: $file);
	}//end issue()

	/**
	 * Hold one uploaded file for its target property and return its token.
	 *
	 * @param FormUploadTarget                                                               $target The form, property and that property's rules.
	 * @param array{name?: mixed, type?: mixed, tmp_name?: mixed, error?: mixed, size?: mixed} $file   The PHP upload array.
	 *
	 * @return array{token: string, expiresAt: int} The token and its expiry (unix seconds).
	 *
	 * @throws FormSubmitRefusedException 422 when the file breaks the property's rules or did not arrive.
	 *
	 * @spec openspec/changes/form-destination-validator/specs/form-destination/spec.md#requirement-upload-tokens-must-hold-bytes-only-and-expire
	 */
	public function issueFor(FormUploadTarget $target, array $file): array {
		$accepted = $this->intake->accept(target: $target, file: $file);

		return $this->hold(path: $accepted['path'], meta: $accepted['meta']);
	}//end issueFor()

	/**
	 * Store an accepted upload's bytes and record under a fresh token.
	 *
	 * @param string               $path The upload's temporary path.
	 * @param array<string, mixed> $meta The record: formId, property, name, type, size.
	 *
	 * @return array{token: string, expiresAt: int} The token and its expiry (unix seconds).
	 */
	private function hold(string $path, array $meta): array {
		$token = bin2hex(random_bytes(16));
		$meta['expiresAt'] = $this->storage->time->getTime() + self::TTL;
		$folder = $this->folder(create: true);
		$folder->newFile($token . '.bin', (string)file_get_contents($path));
		$folder->newFile($token . '.json', (string)json_encode($meta));

		return ['token' => $token, 'expiresAt' => $meta['expiresAt']];
	}//end hold()

	/**
	 * A token as the upload array the save path reads, bytes in a temporary file.
	 *
	 * @param string $formId The form submitting it; a token of another form is unknown here.
	 * @param string $token  The token.
	 *
	 * @return array{property: string, name: string, type: string, tmp_name: string, error: int, size: int} The upload.
	 *
	 * @throws FormSubmitRefusedException 422 when the token is unknown, expired, claimed or another form's.
	 *
	 * @spec openspec/changes/form-destination-validator/specs/form-destination/spec.md#requirement-upload-tokens-must-hold-bytes-only-and-expire
	 */
	public function materialise(string $formId, string $token): array {
		$meta = $this->liveMeta(formId: $formId, token: $token);
		$path = $this->temp->getTemporaryFile();
		file_put_contents($path, $this->folder(create: true)->getFile($token . '.bin')->getContent());

		return [
			'property' => $meta['property'],
			'name' => $meta['name'],
			'type' => $meta['type'],
			'tmp_name' => $path,
			'error' => UPLOAD_ERR_OK,
			'size' => $meta['size'],
		];
	}//end materialise()

	/**
	 * A token's record, when it is this form's and has not expired.
	 *
	 * @param string $formId The form submitting it.
	 * @param string $token  The token.
	 *
	 * @return array{formId: string, property: string, name: string, type: string, size: int, expiresAt: int} The record.
	 *
	 * @throws FormSubmitRefusedException 422 when the token is unknown, expired, claimed or another form's.
	 */
	private function liveMeta(string $formId, string $token): array {
		$meta = $this->meta(token: $token);
		if ($meta === null || $meta['formId'] !== $formId || $meta['expiresAt'] <= $this->storage->time->getTime()) {
			throw $this->intake->unknownToken();
		}

		return $meta;
	}//end liveMeta()

	/**
	 * Whether claiming a token leaves a record: only a draft claim of a token that was live does.
	 *
	 * @param string|null               $draftId The draft the files now sit on; null for a final submit.
	 * @param array<string, mixed>|null $meta    The token's record before it was deleted; null when unknown.
	 *
	 * @return bool
	 */
	private static function leavesClaimRecord(?string $draftId, ?array $meta): bool {
		return $draftId !== null && $meta !== null;
	}//end leavesClaimRecord()

	/**
	 * Delete claimed tokens: their bytes now live on the destination object.
	 *
	 * A token claimed for a draft leaves a small record behind (which form,
	 * which property, which draft, until when), so the next autosave or the
	 * final submit that still carries the same token is recognised as the
	 * draft's own and not refused as unknown (see claimedBy()).
	 *
	 * @param array<int, string> $tokens  The tokens.
	 * @param string|null        $draftId The draft the files now sit on; null for a final submit, which leaves no record.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/form-destination-validator/specs/form-destination/spec.md#requirement-upload-tokens-must-hold-bytes-only-and-expire
	 */
	public function claim(array $tokens, ?string $draftId = null): void {
		$folder = $this->folder(create: false);
		if ($folder === null) {
			return;
		}

		$claims = new FormUploadClaims(time: $this->storage->time, folder: $folder);
		foreach ($tokens as $token) {
			$meta = $this->meta(token: $token);
			(new FormUploadTokenFiles(folder: $folder))->delete(token: $token);
			if (self::leavesClaimRecord(draftId: $draftId, meta: $meta) === true) {
				$claims->record(token: $token, claim: new FormUploadClaim(formId: $meta['formId'], property: $meta['property'], draftId: $draftId));
			}
		}
	}//end claim()

	/**
	 * A token as the upload for the claim's property, or null when the claim's draft already holds that file.
	 *
	 * @param FormUploadClaim $claim The form, destination property and draft redeeming it.
	 * @param string          $token The token.
	 *
	 * @return array{name: string, type: string, tmp_name: string, error: int, size: int}|null The upload, null when satisfied.
	 *
	 * @throws FormSubmitRefusedException 422 when the token is unknown, expired, another form's or issued for another property.
	 *
	 * @spec openspec/changes/form-destination-validator/specs/form-destination/spec.md#requirement-upload-tokens-must-hold-bytes-only-and-expire
	 */
	public function redeem(FormUploadClaim $claim, string $token): ?array {
		$claims = new FormUploadClaims(time: $this->storage->time, folder: $this->folder(create: false));
		if ($claims->isClaimedBy(token: $token, claim: $claim) === true) {
			return null;
		}

		return $this->forProperty(file: $this->materialise(formId: $claim->formId, token: $token), property: $claim->property);
	}//end redeem()

	/**
	 * A materialised upload for the property it was issued for, without that property.
	 *
	 * @param array{property: string, name: string, type: string, tmp_name: string, error: int, size: int} $file     The upload.
	 * @param string                                                                                       $property The token's property.
	 *
	 * @return array{name: string, type: string, tmp_name: string, error: int, size: int} The upload.
	 *
	 * @throws FormSubmitRefusedException 422 when it was issued for another property.
	 */
	private function forProperty(array $file, string $property): array {
		if ($file['property'] !== $property) {
			throw $this->intake->tokenForAnotherProperty(property: $property);
		}

		unset($file['property']);

		return $file;
	}//end forProperty()

	/**
	 * Claim every token the plans of a submit or an autosave hold.
	 *
	 * @param array<int, array<string, mixed>> $plans   The plans; each carries its `tokens`.
	 * @param string|null                      $draftId The draft the files now sit on; null for a final submit.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/form-destination-validator/specs/form-destination/spec.md#requirement-upload-tokens-must-hold-bytes-only-and-expire
	 */
	public function claimPlanned(array $plans, ?string $draftId = null): void {
		$this->claim(tokens: array_merge([], ...array_map(static fn (array $plan): array => $plan['tokens'], $plans)), draftId: $draftId);
	}//end claimPlanned()

	/**
	 * Delete every expired, unclaimed token, and the bytes of an upload whose record was never written.
	 *
	 * @return int How many tokens were deleted, so a zero is a counted zero.
	 *
	 * @spec openspec/changes/form-destination-validator/specs/form-destination/spec.md#requirement-upload-tokens-must-hold-bytes-only-and-expire
	 */
	public function purge(): int {
		$folder = $this->folder(create: false);
		if ($folder === null) {
			return 0;
		}

		return (new FormUploadPurge(time: $this->storage->time))->run(folder: $folder);
	}//end purge()

	/**
	 * A token's record, or null when absent or unreadable.
	 *
	 * @param string $token The token.
	 *
	 * @return array{formId: string, property: string, name: string, type: string, size: int, expiresAt: int}|null The record.
	 */
	private function meta(string $token): ?array {
		$folder = $this->folder(create: false);
		if ($folder === null) {
			return null;
		}

		return (new FormUploadTokenFiles(folder: $folder))->record(token: $token);
	}//end meta()

}//end class
