( function () {
	'use strict';

	const cards = document.querySelectorAll( '.hpr-admin-form > .hpr-admin-card' );

	cards.forEach( function ( card, index ) {
		const heading = card.querySelector( ':scope > .hpr-admin-card__heading' );
		if ( ! heading ) {
			return;
		}

		const originalTitle = heading.querySelector( 'h2' );
		const originalDescription = heading.querySelector( 'p' );
		const step = heading.querySelector( '.hpr-admin-step' );
		const isInitiallyOpen = index === 0;
		const buttonId = 'hpr-referral-section-toggle-' + ( index + 1 );
		const panelId = 'hpr-referral-section-panel-' + ( index + 1 );
		const button = document.createElement( 'button' );
		const copy = document.createElement( 'span' );
		const title = document.createElement( 'span' );
		const description = document.createElement( 'span' );
		const chevron = document.createElement( 'span' );
		const panel = document.createElement( 'div' );

		button.type = 'button';
		button.id = buttonId;
		button.className = 'hpr-admin-accordion__toggle';
		button.setAttribute( 'aria-controls', panelId );
		button.setAttribute( 'aria-expanded', isInitiallyOpen ? 'true' : 'false' );
		if ( step ) {
			button.appendChild( step );
		}

		copy.className = 'hpr-admin-accordion__copy';
		title.className = 'hpr-admin-accordion__title';
		title.textContent = originalTitle ? originalTitle.textContent : 'Settings';
		copy.appendChild( title );
		if ( originalDescription ) {
			description.className = 'hpr-admin-accordion__description';
			description.textContent = originalDescription.textContent;
			copy.appendChild( description );
		}
		button.appendChild( copy );

		chevron.className = 'hpr-admin-accordion__chevron';
		chevron.setAttribute( 'aria-hidden', 'true' );
		button.appendChild( chevron );

		panel.id = panelId;
		panel.className = 'hpr-admin-accordion__panel';
		panel.setAttribute( 'role', 'region' );
		panel.setAttribute( 'aria-labelledby', buttonId );
		panel.hidden = ! isInitiallyOpen;
		panel.style.maxHeight = isInitiallyOpen ? 'none' : '0px';
		panel.style.opacity = isInitiallyOpen ? '1' : '0';

		card.replaceChild( button, heading );
		while ( button.nextSibling ) {
			panel.appendChild( button.nextSibling );
		}
		card.appendChild( panel );
		card.classList.add( 'hpr-admin-accordion' );
		card.classList.toggle( 'is-open', isInitiallyOpen );

		button.addEventListener( 'click', function () {
			const shouldOpen = 'true' !== button.getAttribute( 'aria-expanded' );
			if ( shouldOpen ) {
				cards.forEach( function ( otherCard ) {
					if ( otherCard === card ) {
						return;
					}
					const otherToggle = otherCard.querySelector( '.hpr-admin-accordion__toggle' );
					if ( otherToggle && 'true' === otherToggle.getAttribute( 'aria-expanded' ) ) {
						otherToggle.click();
					}
				} );
			}
			button.setAttribute( 'aria-expanded', shouldOpen ? 'true' : 'false' );
			card.classList.toggle( 'is-open', shouldOpen );

			if ( shouldOpen ) {
				panel.hidden = false;
				panel.style.maxHeight = '0px';
				panel.style.opacity = '0';
				window.requestAnimationFrame( function () {
					panel.style.maxHeight = panel.scrollHeight + 'px';
					panel.style.opacity = '1';
				} );
			} else {
				panel.style.maxHeight = panel.scrollHeight + 'px';
				panel.style.opacity = '1';
				window.requestAnimationFrame( function () {
					panel.style.maxHeight = '0px';
					panel.style.opacity = '0';
				} );
			}
		} );

		panel.addEventListener( 'transitionend', function ( event ) {
			if ( event.target !== panel || 'max-height' !== event.propertyName ) {
				return;
			}
			if ( 'true' === button.getAttribute( 'aria-expanded' ) ) {
				panel.style.maxHeight = 'none';
			} else {
				panel.hidden = true;
			}
		} );
	} );
} )();
