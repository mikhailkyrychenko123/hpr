(function () {
	'use strict';

	function getStatusElement(element) {
		var container = element.closest('[data-hpr-referral], .hpr-account');
		return container ? container.querySelector('.hpr-referral__status') : null;
	}

	function showStatus(element, message) {
		var status = getStatusElement(element);
		if (status) {
			status.textContent = message;
		}
	}

	function revealShareOptions() {
		if (typeof navigator.share !== 'function') {
			return;
		}

		document.querySelectorAll('[data-hpr-share]').forEach(function (button) {
			button.hidden = false;
			var actions = button.closest('.hpr-referral__actions');
			if (actions) {
				actions.querySelectorAll('[data-hpr-share-fallback]').forEach(function (fallback) {
					fallback.hidden = true;
				});
			}
		});
	}

	function restoreShareFallback(shareButton, error) {
		if (error && 'AbortError' === error.name) {
			return;
		}

		var actions = shareButton.closest('.hpr-referral__actions');
		if (actions) {
			shareButton.hidden = true;
			actions.querySelectorAll('[data-hpr-share-fallback]').forEach(function (fallback) {
				fallback.hidden = false;
			});
		}
		showStatus(shareButton, 'Sharing is unavailable here. You can copy your invite link or use email or text message.');
	}

	if ('loading' === document.readyState) {
		document.addEventListener('DOMContentLoaded', revealShareOptions);
	} else {
		revealShareOptions();
	}

	document.addEventListener('click', function (event) {
		if (!event.target || !event.target.closest) {
			return;
		}

		var trigger = event.target.closest('[data-hpr-referral] .hpr-referral__trigger');
		if (trigger) {
			var widget = trigger.closest('[data-hpr-referral]');
			var panel = document.getElementById(trigger.getAttribute('aria-controls'));
			var isOpen = trigger.getAttribute('aria-expanded') === 'true';
			trigger.setAttribute('aria-expanded', isOpen ? 'false' : 'true');
			panel.hidden = isOpen;
			widget.classList.toggle('is-open', !isOpen);
			return;
		}

		var shareButton = event.target.closest('[data-hpr-share]');
		if (shareButton) {
			var shareData = {
				title: shareButton.getAttribute('data-hpr-share-title') || 'Share this invitation',
				text: shareButton.getAttribute('data-hpr-share-text') || '',
				url: shareButton.getAttribute('data-hpr-share-url') || ''
			};
			try {
				navigator.share(shareData).catch(function (error) { restoreShareFallback(shareButton, error); });
			} catch (error) {
				restoreShareFallback(shareButton, error);
			}
			return;
		}

		var copyButton = event.target.closest('[data-hpr-copy]');
		if (!copyButton) {
			return;
		}

		var url = copyButton.getAttribute('data-hpr-copy');
		var label = copyButton.querySelector('span') || copyButton;
		var originalLabel = label.textContent;

		function showCopiedState() {
			label.textContent = 'Link copied';
			showStatus(copyButton, 'Invite link copied to clipboard.');
			window.setTimeout(function () { label.textContent = originalLabel; }, 2200);
		}

		function fallbackCopy() {
			var field = document.createElement('textarea');
			field.value = url;
			field.setAttribute('readonly', '');
			field.style.position = 'fixed';
			field.style.top = '0';
			field.style.left = '0';
			field.style.width = '1px';
			field.style.height = '1px';
			field.style.padding = '0';
			field.style.opacity = '0';
			document.body.appendChild(field);
			field.focus();
			field.select();
			field.setSelectionRange(0, field.value.length);
			var succeeded = typeof document.execCommand === 'function' && document.execCommand('copy');
			document.body.removeChild(field);
			if (succeeded) {
				showCopiedState();
			} else {
				showStatus(copyButton, 'Copy was unavailable. Please select and copy the link above.');
			}
		}

		if (navigator.clipboard && window.isSecureContext) {
			navigator.clipboard.writeText(url).then(showCopiedState).catch(fallbackCopy);
		} else {
			fallbackCopy();
		}
	});
}());
