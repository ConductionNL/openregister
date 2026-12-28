<?php
/**
 * Leaf Refusals
 *
 * The checks a leaf descriptor must pass before LeafRegistry registers it: a
 * kebab-case id with at least one kind, known kinds and render mode, and a
 * provider when it declares the data-provider kind.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Integration
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/app-leaf-provider-registration/specs/leaf-provider-registration/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Integration;

/**
 * Pure checks on one leaf descriptor; each answers the log line that says why the
 * leaf is skipped, or null when it may register. The first refusal wins.
 *
 * @spec openspec/changes/app-leaf-provider-registration/specs/leaf-provider-registration/spec.md
 */
final class LeafRefusals {

	/**
	 * Why a contributed leaf is skipped, or null when it is kept.
	 *
	 * Every refusal names the leaf and says what is wrong with it. A leaf that
	 * vanished without a line in the log looks exactly like an app that never
	 * contributed one.
	 *
	 * @param LeafDescriptor           $descriptor The contributed descriptor.
	 * @param IntegrationProvider|null $provider   The accompanying provider, or null.
	 *
	 * @return string|null The warning to log, or null when the leaf is sound.
	 *
	 * @spec openspec/changes/app-leaf-provider-registration/specs/leaf-provider-registration/spec.md
	 */
	public function refusalForLeaf(LeafDescriptor $descriptor, ?IntegrationProvider $provider): ?string {
		return $this->identityRefusal(descriptor: $descriptor)
			?? $this->vocabularyRefusal(descriptor: $descriptor)
			?? $this->providerRefusal(descriptor: $descriptor, provider: $provider);
	}//end refusalForLeaf()

	/**
	 * The refusal for a leaf whose id is not kebab-case or that declares no kinds.
	 *
	 * @param LeafDescriptor $descriptor The announced leaf.
	 *
	 * @return string|null The refusal message, or null.
	 */
	private function identityRefusal(LeafDescriptor $descriptor): ?string {
		$id = $descriptor->getId();

		if (preg_match('/^[a-z0-9]+(-[a-z0-9]+)*$/D', $id) === 0) {
			return sprintf('[LeafRegistry] leaf id "%s" is not kebab-case — skipping', $id);
		}

		if ($descriptor->getKinds() === []) {
			return sprintf('[LeafRegistry] leaf "%s" declares no kinds — skipping', $id);
		}

		return null;
	}//end identityRefusal()

	/**
	 * The refusal for a leaf that declares an unknown kind or render mode.
	 *
	 * @param LeafDescriptor $descriptor The announced leaf.
	 *
	 * @return string|null The refusal message, or null.
	 */
	private function vocabularyRefusal(LeafDescriptor $descriptor): ?string {
		return $this->unknownKindsRefusal(descriptor: $descriptor)
			?? $this->unknownRenderModeRefusal(descriptor: $descriptor);
	}//end vocabularyRefusal()

	/**
	 * Refuse a leaf that declares a kind outside the vocabulary.
	 *
	 * @param LeafDescriptor $descriptor The leaf.
	 *
	 * @return string|null The refusal, or null when every kind is known.
	 */
	private function unknownKindsRefusal(LeafDescriptor $descriptor): ?string {
		$unknown = array_diff($descriptor->getKinds(), LeafDescriptor::VALID_KINDS);
		if ($unknown === []) {
			return null;
		}

		return sprintf(
			'[LeafRegistry] leaf "%s" declares unknown kind(s) "%s" — skipping',
			$descriptor->getId(),
			implode(', ', $unknown)
		);
	}//end unknownKindsRefusal()

	/**
	 * Refuse a leaf that declares a render mode outside the vocabulary.
	 *
	 * @param LeafDescriptor $descriptor The leaf.
	 *
	 * @return string|null The refusal, or null when the render mode is known.
	 */
	private function unknownRenderModeRefusal(LeafDescriptor $descriptor): ?string {
		$renderMode = $descriptor->getRenderMode();
		if (in_array($renderMode, LeafDescriptor::VALID_RENDER_MODES, true) === true) {
			return null;
		}

		return sprintf(
			'[LeafRegistry] leaf "%s" declares unknown renderMode "%s" — skipping',
			$descriptor->getId(),
			$renderMode
		);
	}//end unknownRenderModeRefusal()

	/**
	 * The refusal for a data-provider leaf that supplied no provider.
	 *
	 * @param LeafDescriptor           $descriptor The announced leaf.
	 * @param IntegrationProvider|null $provider   The supplied provider.
	 *
	 * @return string|null The refusal message, or null.
	 */
	private function providerRefusal(LeafDescriptor $descriptor, ?IntegrationProvider $provider): ?string {
		if ($descriptor->hasKind(LeafDescriptor::KIND_DATA_PROVIDER) === true && $provider === null) {
			return sprintf(
				'[LeafRegistry] leaf "%s" declares the data-provider kind but supplied no provider — skipping',
				$descriptor->getId()
			);
		}

		return null;
	}//end providerRefusal()
}//end class
