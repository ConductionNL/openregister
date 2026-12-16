<template>
	<div class="whenNearViewport" :style="shown ? null : { minHeight: height }">
		<slot v-if="shown" />
	</div>
</template>

<script>
/**
 * Call `then` once the document has loaded and the browser is idle (or after
 * at most a second).
 *
 * @param {Function} then What to run
 * @return {void}
 */
function afterPageSettles(then) {
	const whenIdle = () =>
		typeof window.requestIdleCallback === 'function'
			? window.requestIdleCallback(then, { timeout: 1000 })
			: setTimeout(then, 200)
	if (document.readyState === 'complete') {
		whenIdle()
	} else {
		window.addEventListener('load', whenIdle, { once: true })
	}
}

/**
 * Renders its content only once it comes near the viewport (looked at after
 * the page has loaded); until then an empty box of `height` keeps the layout
 * in place. For costly content below the fold, such as a chart: drawing it
 * during the page load costs main thread while the user cannot see it yet.
 *
 * Without IntersectionObserver the content renders at once.
 *
 * @spec openspec/specs/built-in-dashboards/spec.md
 * @license EUPL-1.2
 * @copyright 2026 Conduction B.V.
 */
export default {
	name: 'WhenNearViewport',

	props: {
		/** The height of the empty box shown until the content renders (CSS length). */
		height: {
			type: String,
			default: '0px',
		},

		/** How far outside the viewport the box already counts as near (IntersectionObserver rootMargin). */
		margin: {
			type: String,
			default: '200px',
		},
	},

	data() {
		return {
			shown: false,
		}
	},

	/**
	 * Watch the box, or show the content at once without IntersectionObserver.
	 *
	 * @spec openspec/specs/built-in-dashboards/spec.md
	 * @return {void}
	 */
	mounted() {
		if (typeof IntersectionObserver === 'undefined') {
			this.shown = true
			return
		}
		afterPageSettles(() => this.watchBox())
	},

	beforeUnmount() {
		this.unmounted = true
		this.stopWatching()
	},

	methods: {
		/**
		 * Show the content once the box is near the viewport. Started after the
		 * page settled: while the page above still lays out, the box can sit
		 * inside the viewport for a moment and would show at once.
		 *
		 * @spec openspec/specs/built-in-dashboards/spec.md
		 * @return {void}
		 */
		watchBox() {
			if (this.unmounted) {
				return
			}
			this.observer = new IntersectionObserver(
				(entries) => {
					if (entries.some((entry) => entry.isIntersecting)) {
						this.shown = true
						this.stopWatching()
					}
				},
				{ rootMargin: this.margin },
			)
			this.observer.observe(this.$el)
		},

		/**
		 * Stop watching the box.
		 *
		 * @spec openspec/specs/built-in-dashboards/spec.md
		 * @return {void}
		 */
		stopWatching() {
			this.observer?.disconnect()
			this.observer = null
		},
	},
}
</script>
