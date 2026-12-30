/**
 * Speedex lightweight delayed resource loader (scripts & deferred stylesheets).
 * Human-readable source; zero external dependencies.
 *
 * @package Speedex
 */
(function () {
	'use strict';

	var activated = false;
	var events = ['pointerdown', 'keydown', 'touchstart', 'scroll', 'mousemove'];
	var timerId = null;

	function activateStyles() {
		var links = document.querySelectorAll('link[data-speedex-href]');
		for (var i = 0; i < links.length; i++) {
			var link = links[i];
			var href = link.getAttribute('data-speedex-href');
			if (href) {
				link.setAttribute('href', href);
				link.removeAttribute('data-speedex-href');
				link.setAttribute('media', 'all');
			}
		}
	}

	var dclQueue = [];
	var origDocAdd = document.addEventListener;
	var intercepting = false;

	function startInterceptingReady() {
		if (intercepting) {
			return;
		}
		intercepting = true;
		document.addEventListener = function (type, listener, options) {
			if (type === 'DOMContentLoaded' && typeof listener === 'function') {
				dclQueue.push(listener);
				return;
			}
			return origDocAdd.call(document, type, listener, options);
		};
	}

	function finishAndReplayReady() {
		if (intercepting) {
			document.addEventListener = origDocAdd;
			intercepting = false;
		}
		while (dclQueue.length) {
			var cb = dclQueue.shift();
			try {
				cb.call(document, new Event('DOMContentLoaded'));
			} catch (e) {}
		}
	}

	function activateScripts(nodes, index) {
		if (index >= nodes.length) {
			finishAndReplayReady();
			return;
		}
		var orig = nodes[index];
		var script = document.createElement('script');

		for (var a = 0; a < orig.attributes.length; a++) {
			var attr = orig.attributes[a];
			if (attr.name === 'type' || attr.name === 'data-speedex-src') {
				continue;
			}
			script.setAttribute(attr.name, attr.value);
		}

		var delayedSrc = orig.getAttribute('data-speedex-src');
		if (delayedSrc) {
			script.src = delayedSrc;
			script.async = false;
			script.onload = script.onerror = function () {
				activateScripts(nodes, index + 1);
			};
			orig.parentNode.replaceChild(script, orig);
		} else {
			script.textContent = orig.textContent;
			orig.parentNode.replaceChild(script, orig);
			activateScripts(nodes, index + 1);
		}
	}

	function run() {
		if (activated) {
			return;
		}
		activated = true;

		if (timerId !== null) {
			window.clearTimeout(timerId);
			timerId = null;
		}

		for (var i = 0; i < events.length; i++) {
			window.removeEventListener(events[i], run, { passive: true });
		}

		activateStyles();
		startInterceptingReady();
		var scripts = document.querySelectorAll('script[type="speedex/delayed-js"]');
		activateScripts(Array.prototype.slice.call(scripts), 0);
	}

	for (var i = 0; i < events.length; i++) {
		window.addEventListener(events[i], run, { passive: true, once: true });
	}

	timerId = window.setTimeout(run, 12000);
})();
