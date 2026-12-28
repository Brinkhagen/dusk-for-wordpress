( () => {
	let reported = false;
	function notify() {
		if ( reported ) return;
		reported = true;
		fetch( window.ajaxurl, {
			method: 'POST',
			body: new URLSearchParams( { action: 'dusk_doctor_fault', _ajax_nonce: duskDoctorNonce.token } )
		} ).catch( () => {} );
	}
	window.addEventListener( 'error', notify );
	window.addEventListener( 'unhandledrejection', notify );
} )();
