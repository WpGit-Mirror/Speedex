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

	function initObserver() {
		var nodes = document.querySelectorAll('[data-speedex-src], [data-speedex-bg]');
		if (!nodes.length) {
			return;
		}

		if (!('IntersectionObserver' in window)) {
			for (var i = 0; i < nodes.length; i++) {
				revealElement(nodes[i]);
			}
			return;
		}

		var observer = new IntersectionObserver(
			function (entries) {
				for (var j = 0; j < entries.length; j++) {
					if (entries[j].isIntersecting) {
						revealElement(entries[j].target);
						observer.unobserve(entries[j].target);
					}
				}
			},
			{ rootMargin: '200px 0px' }
		);

		for (var k = 0; k < nodes.length; k++) {
			observer.observe(nodes[k]);
		}
	}

	function initFacades() {
		var facades = document.querySelectorAll('.speedex-yt-facade[data-speedex-embed]');
		for (var i = 0; i < facades.length; i++) {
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
