/**
 * Copy article permalink.
 *
 * @package Pehtheme
 * @since   1.0.0
 */

document.addEventListener( 'click', async ( event ) => {
	const button = event.target.closest( '.copy-link' );

	if ( ! button ) {
		return;
	}

	const url    = button.dataset.copyUrl;
	const status = button
		.closest( '.social-share' )
		?.querySelector( '[data-copy-status]' );

	if ( ! url || ! navigator.clipboard ) {
		if ( status ) {
			status.textContent = 'Copy not supported in this browser.';
		}
		return;
	}

	try {
		await navigator.clipboard.writeText( url );

		if ( status ) {
			status.textContent = 'Link copied.';
		}

		button.classList.add( 'copied' );

		setTimeout( () => {
			button.classList.remove( 'copied' );

			if ( status ) {
				status.textContent = '';
			}
		}, 2000 );
	} catch ( error ) {
		if ( status ) {
			status.textContent = 'Failed to copy link.';
		}
	}
} );