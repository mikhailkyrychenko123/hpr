(function () {
	'use strict';

	document.addEventListener('click', function (event) {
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

		var copyButton = event.target.closest('[data-hpr-copy]');
		if (!copyButton) {
			return;
		}

		var url = copyButton.getAttribute('data-hpr-copy');
		var status = copyButton.closest('[data-hpr-referral]').querySelector('.hpr-referral__status');
		var label = copyButton.querySelector('span') || copyButton;
		var originalLabel = label.textContent;

		function showCopiedState() {
			label.textContent = 'Link copied';
			status.textContent = 'Invite link copied to clipboard.';
			window.setTimeout(function () { label.textContent = originalLabel; }, 2200);
		}

		function fallbackCopy() {
			var field = document.createElement('textarea');
			field.value = url;
			field.setAttribute('readonly', '');
			field.style.position = 'absolute';
			field.style.left = '-9999px';
			document.body.appendChild(field);
			field.select();
			var succeeded = document.execCommand('copy');
			document.body.removeChild(field);
			if (succeeded) {
				showCopiedState();
			} else {
				status.textContent = 'Copy was unavailable. Please copy the link manually.';
			}
		}

		if (navigator.clipboard && window.isSecureContext) {
			navigator.clipboard.writeText(url).then(showCopiedState).catch(fallbackCopy);
		} else {
			fallbackCopy();
		}
	});
}());
