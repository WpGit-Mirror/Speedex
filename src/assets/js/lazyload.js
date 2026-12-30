/**
 * Speedex lightweight lazy loader for images, iframes, CSS backgrounds, and YouTube facades.
 * Human-readable source; zero external dependencies.
 *
 * @package Speedex
 */
(function () {
	'use strict';

	function revealElement(el) {
		var tag = el.tagName.toLowerCase();
		if (tag === 'img' || tag === 'iframe') {
			var src = el.getAttribute('data-speedex-src');
			if (src) {
				el.setAttribute('src', src);
				el.removeAttribute('data-speedex-src');
			}
			var srcset = el.getAttribute('data-speedex-srcset');
			if (srcset) {
				el.setAttribute('srcset', srcset);
				el.removeAttribute('data-speedex-srcset');
			}
		}

		var bg = el.getAttribute('data-speedex-bg');
		if (bg) {
			el.style.backgroundImage = 'url("' + bg + '")';
			el.removeAttribute('data-speedex-bg');
		}
	}

	var lazyObserver = null;

	function observeNode(el) {
		if (!el || el.nodeType !== 1) {
			return;
		}
		if (el.getAttribute('data-speedex-observed') === '1') {
			return;
		}
		if (!el.hasAttribute('data-speedex-src') && !el.hasAttribute('data-speedex-bg')) {
			return;
		}
		el.setAttribute('data-speedex-observed', '1');
		if (lazyObserver) {
			lazyObserver.observe(el);
		} else {
			revealElement(el);
		}
	}

	function revealAllInside(root) {
		if (!root || !root.querySelectorAll) {
			return;
		}
		if (root.nodeType === 1 && (root.hasAttribute('data-speedex-src') || root.hasAttribute('data-speedex-bg'))) {
			revealElement(root);
		}
		var nodes = root.querySelectorAll('[data-speedex-src], [data-speedex-bg]');
		for (var i = 0; i < nodes.length; i++) {
			revealElement(nodes[i]);
		}
	}

	function isPopupContainer(el) {
		if (!el || el.nodeType !== 1) {
			return false;
		}
		var selector = '.elementor-popup-modal, .dialog-widget-content, [data-elementor-type="popup"], .elementor-location-popup, .swiper, .swiper-wrapper, .swiper-slide, .ekit-main-swiper, .slick-slider, .owl-carousel, .splide';
		if (el.matches && el.matches(selector)) {
			return true;
		}
		return !!(el.querySelector && el.querySelector(selector));
	}

	function scanRoot(root) {
		if (!root || !root.querySelectorAll) {
			return;
		}
		if (isPopupContainer(root)) {
			revealAllInside(root);
			return;
		}
		if (root.nodeType === 1) {
			observeNode(root);
		}
		var nodes = root.querySelectorAll('[data-speedex-src], [data-speedex-bg]');
		for (var i = 0; i < nodes.length; i++) {
			if (nodes[i].closest && nodes[i].closest('.swiper, .swiper-slide, .ekit-main-swiper, .slick-slider, .owl-carousel, .splide')) {
				revealElement(nodes[i]);
			} else {
				observeNode(nodes[i]);
			}
		}
	}

	function initObserver() {
		if ('IntersectionObserver' in window) {
			lazyObserver = new IntersectionObserver(
				function (entries) {
					for (var j = 0; j < entries.length; j++) {
						if (entries[j].isIntersecting) {
							revealElement(entries[j].target);
							lazyObserver.unobserve(entries[j].target);
						}
					}
				},
				{ rootMargin: '200px 0px' }
			);
		}

		scanRoot(document);

		// Watch for dynamically appended AJAX content (e.g. "Load More Posts", infinite scroll, filters).
		if ('MutationObserver' in window && document.body) {
			var mo = new MutationObserver(function (mutations) {
				for (var m = 0; m < mutations.length; m++) {
					var added = mutations[m].addedNodes;
					for (var n = 0; n < added.length; n++) {
						if (added[n] && added[n].nodeType === 1) {
							scanRoot(added[n]);
							initFacades(added[n]);
						}
					}
				}
			});
			mo.observe(document.body, { childList: true, subtree: true });
		}
	}

	function initFacades(root) {
		var scope = root && root.querySelectorAll ? root : document;
		var facades = scope.querySelectorAll('.speedex-yt-facade[data-speedex-embed]');
		for (var i = 0; i < facades.length; i++) {
			if (facades[i].getAttribute('data-speedex-facade-bound') === '1') {
				continue;
			}
			facades[i].setAttribute('data-speedex-facade-bound', '1');
			facades[i].addEventListener('click', function () {
				var embed = this.getAttribute('data-speedex-embed');
				if (!embed) {
					return;
				}
				var iframe = document.createElement('iframe');
				iframe.src = embed;
				iframe.setAttribute('allow', 'accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture');
				iframe.setAttribute('allowfullscreen', '');
				iframe.style.width = '100%';
				iframe.style.height = '100%';
				iframe.style.border = '0';
				this.innerHTML = '';
				this.appendChild(iframe);
			}, { once: true });
		}
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', function () {
			initObserver();
			initFacades();
		});
	} else {
		initObserver();
		initFacades();
	}
})();
