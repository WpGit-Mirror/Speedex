/* Speedex Hover Link Prefetch - lightweight instant navigation helper */
(function () {
	'use strict';

	if (!document.head || !window.location || (navigator.connection && (navigator.connection.saveData || /2g/.test(navigator.connection.effectiveType || '')))) {
		return;
	}

	var prefetched = Object.create(null);
	var timer = null;
	var skipPattern = /\/(wp-admin|wp-login\.php|wp-cron\.php|xmlrpc\.php|logout|cart|checkout|my-account)\b/i;

	function isEligible(anchor) {
		if (!anchor || anchor.tagName !== 'A' || !anchor.href) {
			return false;
		}
		if (anchor.hasAttribute('download') || anchor.hasAttribute('data-no-prefetch') || anchor.target === '_blank') {
			return false;
		}
		var url;
		try {
			url = new window.URL(anchor.href, window.location.href);
		} catch (e) {
			return false;
		}
		if (url.origin !== window.location.origin || (url.protocol !== 'http:' && url.protocol !== 'https:')) {
			return false;
		}
		if (url.href === window.location.href || url.search !== '' || url.hash !== '') {
			return false;
		}
		if (skipPattern.test(url.pathname) || /\.(zip|rar|pdf|jpg|jpeg|png|webp|avif|gif|svg|mp4|mp3|json|xml)$/i.test(url.pathname)) {
			return false;
		}
		return !prefetched[url.href];
	}

	function prefetch(href) {
		if (prefetched[href]) {
			return;
		}
		prefetched[href] = true;
		var link = document.createElement('link');
		link.rel = 'prefetch';
		link.as = 'document';
		link.href = href;
		document.head.appendChild(link);
	}

	document.addEventListener('pointerover', function (event) {
		var anchor = event.target && event.target.closest ? event.target.closest('a[href]') : null;
		if (!isEligible(anchor)) {
			return;
		}
		window.clearTimeout(timer);
		timer = window.setTimeout(function () {
			prefetch(anchor.href);
		}, 65);
	}, { passive: true });

	document.addEventListener('pointerout', function () {
		window.clearTimeout(timer);
	}, { passive: true });

	document.addEventListener('touchstart', function (event) {
		var anchor = event.target && event.target.closest ? event.target.closest('a[href]') : null;
		if (isEligible(anchor)) {
			prefetch(anchor.href);
		}
	}, { passive: true });
})();
