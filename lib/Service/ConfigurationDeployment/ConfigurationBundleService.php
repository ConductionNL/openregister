<?php

/**
 * ConfigurationBundleService — one configuration, many subjects.
 *
 * D-5: a bundle is a binding, not a template. A gemeente running two hundred
 * zaaktypen cannot keep two hundred copies of the same rechten- en
 * notificatieopzet in step by hand, and a template it copied once is exactly
 * two hundred copies. So nothing here copies a bundle's values onto a subject.
 * The values stay at the bundle layer, the subject carries a binding, and the
 * explainer walks through the bundle on its way to the subject. Change the
 * bundle and every bound subject changes with it, because they were never
 * holding their own answer.
 *
 * Three things this class owns.
 *
 * **The binding** (REQ-CAD-004). Bind a schema to a bundle, list what a bundle
 * carries, list who follows it.
 *
 * **The exception** (REQ-CAD-004, second scenario). A subject that needs to
 * differ writes its own value at the subject layer, which wins by precedence.
 * That is a fact the bundle's binding list reports by name, because an
 * override nobody can see is the drift a template would have caused.
 *
 * **The copy** (REQ-CAD-005, D-6). A whole permission or transition matrix
 * copied from one role or schema onto another, landing as drafts in a set
 * somebody reviews. Copying six roles across twenty-one schemas is the act
 * most likely to be wrong and the act nobody reviews today.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\ConfigurationDeployment
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/configuration-deployment/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\ConfigurationDeployment;

use OCA\OpenRegister\Db\ConfigurationBinding;
use OCA\OpenRegister\Db\ConfigurationBindingMapperInterface;
use OCA\OpenRegister\Db\ConfigurationValueMapper;
use OCP\AppFramework\Http;
use OCP\IUserSession;

/**
 * Bind a bundle to its subjects, and copy a matrix as a draft.
 *
 * @SuppressWarnings(PHPMD.StaticAccess) ConfigurationLayer is a closed
 * vocabulary of compile-time constants, and the bundle layer this class writes
 * against has to be the one the deployment applies against.
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects) A Nextcloud DI constructor
 * over the binding mapper, the value rows, the draft half of the lifecycle and
 * the session, plus the entity types it returns and the refusal it throws.
 */
class ConfigurationBundleService {

	/**
	 * Constructor.
	 *
	 * @param ConfigurationBindingMapperInterface $bindings The bindings.
	 * @param ConfigurationValueMapper            $values   The layered value rows.
	 * @param ConfigurationDraftsInterface        $drafts   The draft half of the lifecycle.
	 * @param IUserSession                        $session  The current session.
	 */
	public function __construct(
		private readonly ConfigurationBindingMapperInterface $bindings,
		private readonly ConfigurationValueMapper $values,
		private readonly ConfigurationDraftsInterface $drafts,
		private readonly IUserSession $session
	) {

	}//end __construct()

	/**
	 * Bind one subject to one bundle.
	 *
	 * A subject already following another bundle is refused by name rather
	 * than silently rebound: rebinding two hundred zaaktypen by accident is
	 * the failure this whole capability exists to prevent.
	 *
	 * @param string $bundle      The bundle name.
	 * @param string $subject     The subject to bind.
	 * @param string $subjectType What kind of subject it is.
	 *
	 * @return ConfigurationBinding The binding.
	 *
	 * @throws DeploymentRefusedException When a name is empty or the subject follows another bundle.
	 *
	 * @spec openspec/specs/configuration-deployment/spec.md
	 */
	public function bind(
		string $bundle,
		string $subject,
		string $subjectType = ConfigurationBinding::TYPE_SCHEMA
	): ConfigurationBinding {
		$bundle = trim($bundle);
		$subject = trim($subject);
		self::requireNamed(bundle: $bundle, subject: $subject);

		$existing = $this->existingBinding(subject: $subject, bundle: $bundle);
		if ($existing !== null) {
			return $existing;
		}

		$row = ['bundle' => $bundle, 'subject' => $subject, 'subjectType' => $subjectType];

		return $this->bindings->createFromArray($row + ['createdBy' => $this->actor()]);
	}//end bind()

	/**
	 * Refuse a binding that names no bundle or no subject.
	 *
	 * @param string $bundle  The trimmed bundle name.
	 * @param string $subject The trimmed subject.
	 *
	 * @return void
	 *
	 * @throws DeploymentRefusedException When either is empty.
	 */
	private static function requireNamed(string $bundle, string $subject): void {
		if ($bundle !== '' && $subject !== '') {
			return;
		}

		throw new DeploymentRefusedException(
			reason: DeploymentRefusedException::REASON_INVALID,
			message: 'a binding needs a bundle and a subject',
			refusals: [],
			statusCode: Http::STATUS_BAD_REQUEST
		);
	}//end requireNamed()

	/**
	 * The subject's binding when it already follows this bundle.
	 *
	 * @param string $subject The subject.
	 * @param string $bundle  The bundle it is to follow.
	 *
	 * @return ConfigurationBinding|null The binding, or null when the subject follows no bundle.
	 *
	 * @throws DeploymentRefusedException When the subject follows another bundle.
	 */
	private function existingBinding(string $subject, string $bundle): ?ConfigurationBinding {
		$existing = $this->bindings->findBySubject(subject: $subject);
		if ($existing === null || $existing->getBundle() === $bundle) {
			return $existing;
		}

		throw new DeploymentRefusedException(
			reason: DeploymentRefusedException::REASON_STATE,
			message: sprintf(
				'"%s" already follows the bundle "%s"; unbind it before binding it to "%s"',
				$subject,
				(string)$existing->getBundle(),
				$bundle
			)
		);
	}//end existingBinding()

	/**
	 * Stop a subject following a bundle.
	 *
	 * The subject's own values are left where they are. Deleting them here
	 * would make unbinding a destructive act nobody asked for, and a subject
	 * that leaves a bundle usually leaves because it needs its own answers.
	 *
	 * @param string $subject The subject to unbind.
	 *
	 * @return boolean True when a binding was removed.
	 *
	 * @spec openspec/specs/configuration-deployment/spec.md
	 */
	public function unbind(string $subject): bool {
		$binding = $this->bindings->findBySubject(subject: $subject);
		if ($binding === null) {
			return false;
		}

		$this->bindings->remove(binding: $binding);

		return true;

	}//end unbind()

	/**
	 * The bundle one subject follows, when it follows one.
	 *
	 * @param string $subject The subject.
	 *
	 * @return string|null The bundle name, or null.
	 *
	 * @spec openspec/specs/configuration-deployment/spec.md
	 */
	public function bundleFor(string $subject): ?string {
		return $this->bindings->findBySubject(subject: $subject)?->getBundle();

	}//end bundleFor()

	/**
	 * What a bundle carries, by key.
	 *
	 * @param string $bundle The bundle name.
	 *
	 * @return array<string, mixed> The bundle's values.
	 *
	 * @spec openspec/specs/configuration-deployment/spec.md
	 */
	public function valuesOf(string $bundle): array {
		$rows = $this->values->findAtLayer(layer: ConfigurationLayer::BUNDLE, layerRef: $bundle);

		$carried = [];
		foreach ($rows as $row) {
			$carried[(string)$row->getConfigKey()] = $row->readValue();
		}

		return $carried;

	}//end valuesOf()

	/**
	 * Who follows a bundle, and which of them overrides it.
	 *
	 * REQ-CAD-004, second scenario: an exception is visible as an exception.
	 * A subject overriding one value of its bundle is listed as overriding,
	 * naming the value, rather than sitting in the list looking compliant.
	 *
	 * @param string $bundle The bundle name.
	 *
	 * @return array<int, array<string, mixed>> One entry per bound subject.
	 *
	 * @spec openspec/specs/configuration-deployment/spec.md
	 */
	public function bindingsOf(string $bundle): array {
		$carried = array_keys($this->valuesOf(bundle: $bundle));

		$listed = [];
		foreach ($this->bindings->findByBundle(bundle: $bundle) as $binding) {
			$listed[] = $this->bindingEntry(binding: $binding, carried: $carried);
		}

		return $listed;

	}//end bindingsOf()

	/**
	 * Describe one bound subject, and the bundle values it overrides.
	 *
	 * @param ConfigurationBinding $binding The binding.
	 * @param string[]             $carried The keys the bundle carries.
	 *
	 * @return array<string, mixed> The subject, its type, who bound it and its overrides.
	 */
	private function bindingEntry(ConfigurationBinding $binding, array $carried): array {
		$subject   = (string)$binding->getSubject();
		$overrides = $this->overridesOf(subject: $subject, carried: $carried);

		return [
			'subject' => $subject,
			'subjectType' => $binding->getSubjectType(),
			'boundBy' => $binding->getCreatedBy(),
			'overriding' => ($overrides !== []),
			'overrides' => $overrides,
		];
	}//end bindingEntry()

	/**
	 * Every bundle that exists, with what it carries and who follows it.
	 *
	 * A bundle exists because something references it: a value recorded
	 * against it, or a subject bound to it. There is no bundle row to create
	 * first, which is the point of D-5.
	 *
	 * @return array<int, array<string, mixed>> The bundles, by name.
	 *
	 * @spec openspec/specs/configuration-deployment/spec.md
	 */
	public function listBundles(): array {
		$bundles = [];
		foreach ($this->bundleNames() as $name) {
			$bundles[] = $this->bundleSummary(name: $name);
		}

		return $bundles;

	}//end listBundles()

	/**
	 * The name of every bundle something references, binding or value.
	 *
	 * @return array<int, string> The names, in first-referenced order.
	 */
	private function bundleNames(): array {
		$names = [];
		foreach ($this->bindings->findAllBindings() as $binding) {
			$names[(string)$binding->getBundle()] = true;
		}

		foreach ($this->values->findAllAtLayer(layer: ConfigurationLayer::BUNDLE) as $row) {
			$names[(string)$row->getLayerRef()] = true;
		}

		// A bundle-layer row always carries a reference, so a null one would be
		// a row nothing can address. Listing it as a bundle named "" would put
		// a bundle nobody can open in front of an operator.
		unset($names['']);

		return array_keys($names);
	}//end bundleNames()

	/**
	 * One bundle's listing entry: what it carries and who follows it.
	 *
	 * @param string $name The bundle name.
	 *
	 * @return array<string, mixed> The entry.
	 */
	private function bundleSummary(string $name): array {
		$bound = $this->bindingsOf(bundle: $name);

		return [
			'name' => $name,
			'keys' => array_keys($this->valuesOf(bundle: $name)),
			'subjects' => count($bound),
			'overriding' => count(array_filter($bound, static fn (array $entry): bool => $entry['overriding'])),
		];
	}//end bundleSummary()

	/**
	 * Copy a matrix from one address onto another, as drafts.
	 *
	 * D-6: landing it as a draft makes the review possible without making the
	 * copy harder. Nothing here writes a live value, so the target's live
	 * matrix is unchanged until the set is deployed.
	 *
	 * @param string                  $setUuid The draft set to copy into.
	 * @param ConfigurationMatrixCopy $copy    The key prefix naming the matrix, the subject or bundle to copy
	 *                                         from and onto, and the layer both live at.
	 *
	 * @return array<int, array<string, mixed>> The keys drafted onto the target.
	 *
	 * @throws DeploymentRefusedException When the copy is empty, unaddressed or onto itself.
	 *
	 * @spec openspec/specs/configuration-deployment/spec.md
	 */
	public function copyMatrix(string $setUuid, ConfigurationMatrixCopy $copy): array {
		self::requireCopyable(copy: $copy);

		$rows = $this->values->findAtLayer(layer: $copy->layer, layerRef: $copy->fromRef, prefix: $copy->prefix);
		if ($rows === []) {
			throw self::nothingToCopy(fromRef: $copy->fromRef, prefix: $copy->prefix);
		}

		$copied = [];
		foreach ($rows as $row) {
			$address = new ConfigurationAddress(layer: $copy->layer, layerRef: $copy->toRef, configKey: (string)$row->getConfigKey());
			$target  = new ConfigurationDraftTarget(setUuid: $setUuid, address: $address);
			$copied[] = $this->draftCopy(target: $target, value: $row->readValue());
		}

		return $copied;
	}//end copyMatrix()

	/**
	 * Draft one copied value onto the target and describe what was drafted.
	 *
	 * @param ConfigurationDraftTarget $target The draft set and the address on the target.
	 * @param mixed                    $value  The source's value.
	 *
	 * @return array{key: string, layer: string, layerRef: string|null} The drafted key.
	 */
	private function draftCopy(ConfigurationDraftTarget $target, mixed $value): array {
		$this->drafts->draftValue(target: $target, value: $value);
		$address = $target->address;

		return ['key' => $address->configKey, 'layer' => $address->layer, 'layerRef' => $address->layerRef];
	}//end draftCopy()

	/**
	 * The refusal of a copy whose source holds nothing under the prefix.
	 *
	 * @param string $fromRef The source reference.
	 * @param string $prefix  The key prefix.
	 *
	 * @return DeploymentRefusedException The refusal to throw.
	 */
	private static function nothingToCopy(string $fromRef, string $prefix): DeploymentRefusedException {
		return new DeploymentRefusedException(
			reason: DeploymentRefusedException::REASON_EMPTY,
			message: sprintf('"%s" holds no value under "%s", so there is nothing to copy', $fromRef, $prefix),
			refusals: [],
			statusCode: Http::STATUS_NOT_FOUND
		);
	}//end nothingToCopy()

	/**
	 * Refuse a copy that cannot be addressed.
	 *
	 * @param ConfigurationMatrixCopy $copy The copy.
	 *
	 * @return void
	 *
	 * @throws DeploymentRefusedException When the copy is unaddressed or onto itself.
	 *
	 * @spec openspec/specs/configuration-deployment/spec.md
	 */
	private static function requireCopyable(ConfigurationMatrixCopy $copy): void {
		$refusal = self::copyRefusal(copy: $copy);
		if ($refusal === null) {
			return;
		}

		throw new DeploymentRefusedException(
			reason: DeploymentRefusedException::REASON_INVALID,
			message: $refusal,
			refusals: [],
			statusCode: Http::STATUS_BAD_REQUEST
		);

	}//end requireCopyable()

	/**
	 * Why a copy cannot be addressed, when it cannot.
	 *
	 * Early returns rather than one guarded chain: a copy has five separate
	 * ways of being unaddressable, and a reader checking one of them should
	 * not have to hold the other four in their head.
	 *
	 * @param ConfigurationMatrixCopy $copy The copy.
	 *
	 * @return string|null The reason, or null when the copy is addressable.
	 *
	 * @spec openspec/specs/configuration-deployment/spec.md
	 */
	private static function copyRefusal(ConfigurationMatrixCopy $copy): ?string {
		return (self::layerRefusal(layer: $copy->layer) ?? self::addressRefusal(copy: $copy));

	}//end copyRefusal()

	/**
	 * Why a copy cannot happen at this layer, when it cannot.
	 *
	 * @param string $layer The layer.
	 *
	 * @return string|null The reason, or null when the layer addresses subjects or bundles.
	 */
	private static function layerRefusal(string $layer): ?string {
		if (ConfigurationLayer::isKnown($layer) === false) {
			return sprintf('unknown layer "%s"', $layer);
		}

		if (ConfigurationLayer::requiresReference($layer) === false) {
			return 'a matrix is copied between two subjects or bundles, and the instance layer has neither';
		}

		return null;
	}//end layerRefusal()

	/**
	 * Why a copy's prefix, source or target cannot be addressed, when they cannot.
	 *
	 * @param ConfigurationMatrixCopy $copy The copy.
	 *
	 * @return string|null The reason, or null when the copy is addressable.
	 */
	private static function addressRefusal(ConfigurationMatrixCopy $copy): ?string {
		$prefix  = $copy->prefix;
		$fromRef = $copy->fromRef;
		$toRef   = $copy->toRef;
		// Without a prefix ending in a dot, "permission" would also match
		// "permissions_legacy", and a copy that takes more than it was asked
		// for is a copy nobody can review against what they asked.
		if ($prefix === '' || str_ends_with($prefix, '.') === false) {
			return 'a matrix is named by a key prefix ending in a dot, such as "permission."';
		}

		return self::endpointRefusal(fromRef: $fromRef, toRef: $toRef);
	}//end addressRefusal()

	/**
	 * Why a copy's source and target cannot be used, when they cannot.
	 *
	 * @param string $fromRef The source.
	 * @param string $toRef   The target.
	 *
	 * @return string|null The reason, or null when both are given and differ.
	 */
	private static function endpointRefusal(string $fromRef, string $toRef): ?string {
		if ($fromRef === '' || $toRef === '') {
			return 'a copy needs a source and a target';
		}

		if ($fromRef === $toRef) {
			return sprintf('"%s" is both the source and the target of this copy', $fromRef);
		}

		return null;
	}//end endpointRefusal()

	/**
	 * Which of a bundle's keys one subject answers for itself.
	 *
	 * @param string             $subject The subject.
	 * @param array<int, string> $carried The keys the bundle carries.
	 *
	 * @return array<int, string> The overridden keys.
	 *
	 * @spec openspec/specs/configuration-deployment/spec.md
	 */
	private function overridesOf(string $subject, array $carried): array {
		if ($carried === []) {
			return [];
		}

		$own = [];
		foreach ($this->values->findAtLayer(layer: ConfigurationLayer::SUBJECT, layerRef: $subject) as $row) {
			$own[] = (string)$row->getConfigKey();
		}

		return array_values(array_intersect($carried, $own));

	}//end overridesOf()

	/**
	 * The current user id, or null when there is no session.
	 *
	 * @return string|null The actor.
	 *
	 * @spec openspec/specs/configuration-deployment/spec.md
	 */
	private function actor(): ?string {
		return $this->session->getUser()?->getUID();

	}//end actor()
}//end class
