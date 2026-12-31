/* Tools → Errors: filters that apply when chosen, Copy as Markdown, and confirmations. */
( function () {
	var text = window.ruveloErrors || {};

	document.querySelectorAll( '.ruvelo-errors select[data-submit]' ).forEach( function ( select ) {
		select.addEventListener( 'change', function () {
			select.form.submit();
		} );
	} );

	document.querySelectorAll( '.ruvelo-errors [data-copy]' ).forEach( function ( button ) {
		button.addEventListener( 'click', function () {
			var source = document.getElementById( button.dataset.copy );
			var label = button.textContent;
			var done = function () {
				button.textContent = text.copied || label;
				setTimeout( function () {
					button.textContent = label;
				}, 1500 );
			};

			if ( navigator.clipboard && window.isSecureContext ) {
				navigator.clipboard.writeText( source.value ).then( done );
				return;
			}

			source.select();
			document.execCommand( 'copy' );
			done();
		} );
	} );

	document.querySelectorAll( '.ruvelo-errors form[data-confirm]' ).forEach( function ( form ) {
		form.addEventListener( 'submit', function ( event ) {
			var question = text[ form.dataset.confirm ];

			if ( question && ! window.confirm( question ) ) {
				event.preventDefault();
			}
		} );
	} );
} )();
